<?php

namespace AriyaTech\DynamicUI\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;

/**
 * Validate and store what the platform settings screen submitted.
 *
 * The submission is SPARSE: `settings[key]` for the text fields and
 * `files[key]` for the uploads, carrying only what one tab holds. Each tab of
 * the form posts on its own, so a key that was not sent is left alone — which
 * is what lets the Branding tab save without wiping the platform name.
 */
class PlatformSettingsWriter
{
    /** @return array<string, array<int, mixed>> */
    public static function rules(): array
    {
        $rules = [
            'settings' => ['sometimes', 'array'],
            'files'    => ['sometimes', 'array'],
        ];

        foreach (PlatformSettingsSchema::definitions() as $definition)
        {
            // Dots ESCAPED: `theme.preset` is one key, and unescaped the
            // validator would look for `settings[theme][preset]` — find nothing,
            // and pass anything through as `nullable`.
            $key = str_replace('.', '\.', $definition['key']);

            // Every value is validated against the schema, not just shape-checked:
            // the body is JSON a client can put anything into, and these values
            // end up in every visitor's page.
            match ($definition['type'])
            {
                'email'  => $rules["settings.{$key}"] = ['nullable', 'email', 'max:255'],
                'boolean' => $rules["settings.{$key}"] = ['nullable', 'boolean'],
                'select' => $rules["settings.{$key}"] = ['nullable', 'string', Rule::in(['', ...array_keys($definition['options'] ?? [])])],

                // No SVG. An SVG is a document that can carry script, and these
                // files are served from the host's own origin to every visitor.
                'image'  => $rules["files.{$key}"] = ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,ico', 'max:4096'],

                default  => $rules["settings.{$key}"] = ['nullable', 'string', 'max:255'],
            };
        }

        // A host's own keys (§11.13), validated by its rules. After the package's:
        // a host cannot loosen a rule on one of the package's keys by redeclaring it.
        foreach (PlatformSettingsSchema::extensions() as $extension)
        {
            $rules = $rules + $extension->rules();
        }

        return $rules;
    }

    /**
     * Apply a validated payload. Returns the keys that were written, so the
     * caller can tell whether the brand needs re-fetching.
     *
     * @return array<int, string>
     */
    public static function save(array $data): array
    {
        $written = [];

        foreach ((array) ($data['settings'] ?? []) as $key => $value)
        {
            $definition = PlatformSettingsSchema::find((string) $key);

            // Unknown keys are ignored rather than stored: a key the schema does
            // not know is a key nothing reads, and storing it would let a client
            // fill the table with whatever it likes.
            if ($definition === null || $definition['type'] === 'image')
            {
                continue;
            }

            $value = is_string($value) ? trim($value) : $value;

            if ($definition['type'] === 'boolean')
            {
                PlatformSettings::put((string) $key, filter_var($value, FILTER_VALIDATE_BOOLEAN));
                $written[] = (string) $key;

                continue;
            }

            // Belt and braces for a caller that skipped rules(): a preset or a UI
            // look the package does not ship reads as "none chosen". Checked
            // against the definition's own options, so a select added to the
            // schema later is covered without another branch here.
            if ($definition['type'] === 'select' && (! is_string($value) || ! array_key_exists($value, $definition['options'] ?? [])))
            {
                $value = null;
            }

            PlatformSettings::put((string) $key, $value === '' ? null : $value);
            $written[] = (string) $key;
        }

        foreach ((array) ($data['files'] ?? []) as $key => $file)
        {
            if (! $file instanceof UploadedFile || (PlatformSettingsSchema::find((string) $key)['type'] ?? null) !== 'image')
            {
                continue;
            }

            PlatformSettings::put(
                (string) $key,
                $file->store((string) config('dynamic-ui.platform_settings.media_path', 'dynamic-ui/platform'), 'public'),
            );
            $written[] = (string) $key;
        }

        // The host's keys go to the host's store. The loops above skipped them
        // (unknown to this schema), so nothing is written twice.
        foreach (PlatformSettingsSchema::extensions() as $extension)
        {
            array_push($written, ...$extension->save((array) ($data['settings'] ?? []), (array) ($data['files'] ?? [])));
        }

        return $written;
    }
}
