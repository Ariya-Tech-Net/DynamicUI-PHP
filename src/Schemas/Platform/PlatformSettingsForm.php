<?php

namespace AriyaTech\DynamicUI\Schemas\Platform;

use AriyaTech\DynamicUI\enums\FormMethods;
use AriyaTech\DynamicUI\enums\LucideIcons;
use AriyaTech\DynamicUI\Models\Form\DynamicForm;
use AriyaTech\DynamicUI\Models\Form\FormTab;
use AriyaTech\DynamicUI\Models\Form\Inputs\DynamicInput;
use AriyaTech\DynamicUI\Models\Form\Inputs\SelectInput;
use AriyaTech\DynamicUI\Models\Form\SelectInputValue;
use AriyaTech\DynamicUI\Models\Form\TabbedForm;
use AriyaTech\DynamicUI\Support\PlatformBrand;
use AriyaTech\DynamicUI\Support\PlatformSettings;
use AriyaTech\DynamicUI\Support\PlatformSettingsSchema;

/**
 * The platform settings screen: one tab per group (§7).
 *
 * Tabbed because the groups are unrelated chores — nobody renames the platform
 * and swaps the dark favicon in the same sitting. Each tab is a complete form
 * posting INDEPENDENTLY to the same endpoint, which works because a submission
 * is a sparse `settings[key]` map and the writer leaves unsent keys alone.
 *
 * Not a ResourceForm subclass: those are one form over one model, and this is
 * several forms over a key/value store.
 */
class PlatformSettingsForm
{
    private const GROUP_ICONS = [
        'general'  => LucideIcons::Settings,
        'theme'    => LucideIcons::Palette,
        'branding' => LucideIcons::Image,
        'encryption' => LucideIcons::Lock,
        'dashboard'  => LucideIcons::LayoutDashboard,
    ];

    public function __construct(private readonly string $submitUrl, private readonly ?string $redirectTo = null)
    {
    }

    public function build(): TabbedForm
    {
        $tabs = TabbedForm::make(trans('dynamic-ui::platform.title'), null, LucideIcons::SlidersHorizontal);

        foreach (PlatformSettingsSchema::grouped() as $group => $definitions)
        {
            $form = DynamicForm::make($this->submitUrl, $this->redirectTo ?? '')
                ->method(FormMethods::Put)
                ->title(trans("dynamic-ui::platform.group_{$group}"))
                ->actionButton(trans('dynamic-ui::platform.save'));

            foreach ($definitions as $definition)
            {
                $form->add($this->field($definition));
            }

            $tabs->tab(FormTab::make(
                $group,
                trans("dynamic-ui::platform.group_{$group}"),
                $form,
                self::GROUP_ICONS[$group] ?? LucideIcons::Settings,
            ));
        }

        return $tabs;
    }

    /** A translation, or `$fallback` when the key has none (trans() echoes the key back). */
    private static function translated(string $key, string $fallback): string
    {
        $text = trans($key);

        return is_string($text) && $text !== $key ? $text : $fallback;
    }

    /** An option's card line from the definition's `descriptions_lang` array, if it has one. */
    private static function description(array $definition, string $slug): ?string
    {
        if (!isset($definition['descriptions_lang']))
        {
            return null;
        }

        $key = "dynamic-ui::platform.{$definition['descriptions_lang']}.{$slug}";
        $text = trans($key);

        return is_string($text) && $text !== $key ? $text : null;
    }

    private function field(array $definition): mixed
    {
        $key = $definition['key'];
        $name = "settings[{$key}]";
        $label = trans('dynamic-ui::platform.fields.' . str_replace('.', '_', $key));
        $value = PlatformSettings::get($key);

        return match ($definition['type'])
        {
            'email'  => DynamicInput::email($name, $label)->optional()->value($value),
            'boolean' => DynamicInput::boolean($name, $label)->value((bool) ($value ?? $definition['default'] ?? false)),

            // The stored value is the slug; the label is what is shown. An empty
            // first option is "no choice" — the frontend's own palette or look —
            // worded per field through the definition's `empty` lang key.
            // `optional()`: SelectInput is REQUIRED by default, and the empty
            // "default" option is a real choice here — required, the browser
            // refused to submit the tab while either select sat on it, so the
            // Theme tab could not be saved at all unless BOTH were picked.
            // `display` draws the select as cards (the UI theme picker shows a
            // preview of each look); `descriptions_lang` gives each card its line —
            // keyed by slug, with `default` for the empty option.
            'select' => SelectInput::make($name, $label)
                ->optional()
                ->display($definition['display'] ?? 'dropdown')
                // A row of cards needs the whole width; half of it fits two.
                ->colSpan(isset($definition['display']) ? 2 : 1)
                ->value($value ?? '')
                ->staticOptions([
                    new SelectInputValue(
                        value: '',
                        text: trans('dynamic-ui::platform.' . ($definition['empty'] ?? 'no_preset')),
                        description: self::description($definition, 'default'),
                    ),
                    ...array_map(
                        // `options_lang` names a lang array that translates the
                        // labels (the UI looks); the colour presets are brand-like
                        // names and stay as declared.
                        static fn (string $slug, string $text) => new SelectInputValue(
                            value: $slug,
                            text: isset($definition['options_lang'])
                                ? self::translated("dynamic-ui::platform.{$definition['options_lang']}.{$slug}", $text)
                                : $text,
                            description: self::description($definition, $slug),
                        ),
                        array_keys($definition['options'] ?? []),
                        array_values($definition['options'] ?? []),
                    ),
                ]),

            // `files[...]`, not `settings[...]`: an upload travels as multipart,
            // and the writer takes it from there. The value is the stored file's
            // URL, so the widget previews what is live now.
            'image'  => DynamicInput::image("files[{$key}]", $label)->optional()->value(PlatformBrand::url($value)),

            default  => DynamicInput::text($name, $label)->optional()->value(is_scalar($value) ? (string) $value : null),
        };
    }
}
