<?php

namespace AriyaTech\DynamicUI\Contracts;

use AriyaTech\DynamicUI\enums\LucideIcons;

/**
 * A host's own settings on the package's ui-settings screen (§11.13).
 *
 * The screen is the one place an operator styles and configures the product, and
 * `ALLOW_EDIT_PLATFORM_SETTING` switches all of it off at once. Settings a host
 * keeps in its OWN store (an app's home page, a mobile version gate, a palette
 * for a student app) belong behind that same switch, so the host registers them
 * here instead of building a second screen:
 *
 *     PlatformSettingsSchema::extend(new MySettingsExtension());
 *
 * The package renders, validates and routes; the host keeps the storage. Nothing
 * a host registers is written by the package's own writer — it only ever stores
 * keys of its own schema — so `save()` is the host's one write path.
 *
 * A tab whose `group` is one of the package's own (`general`, `theme`,
 * `branding`, `dashboard`, …) is MERGED into it: the host's fields follow the
 * package's in that tab, and one Save sends both. Any other group becomes a new
 * tab, after the package's, in the order given.
 */
interface PlatformSettingsExtension
{
    /**
     * The host's tabs and fields.
     *
     * Field names follow the screen's convention: `settings[key]` for a value,
     * `files[key]` for an upload (sent as multipart). `label` and `icon` are read
     * only for a NEW tab; a merged one keeps the package's.
     *
     * @return array<int, array{group: string, label?: string, icon?: LucideIcons|null, fields: array<int, mixed>}>
     */
    public function tabs(): array;

    /**
     * Validation for the host's keys, Laravel-style, with dotted keys ESCAPED
     * (`settings.home\.hero_title`) — unescaped, the validator looks for a nested
     * `settings[home][hero_title]` and lets anything through.
     *
     * Declare a rule for EVERY key, even a permissive `['nullable', 'string']`: Laravel
     * drops a `settings.*` key with no rule of its own from the validated data
     * (`exclude_unvalidated_array_keys`), so save() would never see it — and the
     * save would still answer 200.
     *
     * @return array<string, mixed>
     */
    public function rules(): array;

    /**
     * Store the host's part of a validated submission.
     *
     * Receives the whole validated `settings` / `files` maps — the package's keys
     * included — and must pick out its own and ignore the rest.
     *
     * @param  array<string, mixed>  $settings
     * @param  array<string, mixed>  $files
     * @return array<int, string> the keys written
     */
    public function save(array $settings, array $files): array;

    /**
     * Whether saving `$key` changes the §11 brand payload (a host that fills the
     * brand from its own settings through `PlatformBrand::extend()`). A true answer
     * makes the save response carry `refresh: "platform"`, so the panel repaints.
     */
    public function isBrand(string $key): bool;
}
