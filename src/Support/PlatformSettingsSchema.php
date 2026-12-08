<?php

namespace AriyaTech\DynamicUI\Support;

use AriyaTech\DynamicUI\Contracts\PlatformSettingsExtension;
use AriyaTech\DynamicUI\Models\Platform\DynamicPlatform;
use AriyaTech\DynamicUI\Models\Platform\DynamicTheme;

/**
 * Every field on the platform settings screen: its tab, editor type and
 * default. The form, the validation, the writer and the brand endpoint are all
 * derived from this list, so adding a setting is one line here.
 *
 * Ported from the first host that wrote this screen by hand (the dental
 * clinic's PlatformSettings module), minus what was specific to it. Two of its
 * lessons are kept on purpose:
 *
 *  - the colour PRESET is the only colour control. That host also showed the
 *    four raw colours, and they silently won over the preset — picking a theme
 *    saved and repainted nothing. The raw colours are gone here rather than
 *    hidden: a preset is a pair the package has checked reads in both modes
 *    (§11.8), a hand-typed colour is not.
 *  - dark-mode logos are separate fields. A raster logo cannot be derived from
 *    its light counterpart, and dark ink on transparent vanishes on a dark
 *    sidebar (§11.9).
 *
 * Types: string | email | select | image | boolean. A `select` names the lang key of its
 * empty first option in `empty` ("no preset" and "default look" read differently).
 */
class PlatformSettingsSchema
{
    /** @var array<int, PlatformSettingsExtension> */
    private static array $extensions = [];

    /**
     * Put a host's own settings on this screen (§11.13): new tabs, or fields
     * merged into one of the package's. Call from a service provider's boot().
     */
    public static function extend(PlatformSettingsExtension $extension): void
    {
        self::$extensions[] = $extension;
    }

    /** @return array<int, PlatformSettingsExtension> */
    public static function extensions(): array
    {
        return self::$extensions;
    }

    /** Drop every registered extension (tests; a long-lived worker re-booting the app). */
    public static function flushExtensions(): void
    {
        self::$extensions = [];
    }

    /** @return array<int, array{key: string, group: string, type: string, default?: mixed, options?: array<string, string>, empty?: string, options_lang?: string, descriptions_lang?: string, display?: string}> */
    public static function definitions(): array
    {
        return [
            ...self::encryptionDefinitions(),
            ['key' => 'platform_name', 'group' => 'general', 'type' => 'string', 'default' => config('app.name')],
            ['key' => 'contact_email', 'group' => 'general', 'type' => 'email'],
            ['key' => 'contact_phone', 'group' => 'general', 'type' => 'string'],
            ['key' => 'contact_address', 'group' => 'general', 'type' => 'string'],
            ['key' => 'contact_hours', 'group' => 'general', 'type' => 'string'],

            // '' = no preset: the frontend's own palette (or its configured
            // default preset) applies. The list comes from DynamicTheme, so a
            // preset added there appears here with no second edit.
            ['key' => 'theme.preset', 'group' => 'theme', 'type' => 'select', 'default' => '', 'options' => DynamicTheme::presetOptions(), 'empty' => 'no_preset'],

            // The component LOOK — inputs, buttons, tables (§11.11). Independent of
            // the colour preset above: any look is painted in any palette. '' =
            // the frontend's default look.
            ['key' => 'theme.ui', 'group' => 'theme', 'type' => 'select', 'default' => '', 'options' => DynamicPlatform::uiThemeOptions(), 'empty' => 'default_ui_theme', 'options_lang' => 'ui_themes', 'descriptions_lang' => 'ui_theme_descriptions', 'display' => 'ui-theme'],

            ['key' => 'branding.logo',      'group' => 'branding', 'type' => 'image'],
            ['key' => 'branding.logo_dark', 'group' => 'branding', 'type' => 'image'],
            ['key' => 'branding.icon',      'group' => 'branding', 'type' => 'image'],
            ['key' => 'branding.icon_dark', 'group' => 'branding', 'type' => 'image'],

            // The admin dashboard's server-status card (§12.11). Off by default: CPU,
            // memory and disk of the API host are not every tenant's business, and
            // the card polls. On, the brand payload names the endpoint it reads.
            ['key' => 'dashboard.server_status', 'group' => 'dashboard', 'type' => 'boolean', 'default' => false],
        ];
    }

    /**
     * The encryption switches (§17.9). Only while a key is set: without one they could
     * do nothing, and a tab of switches that do nothing would mislead whoever flips them.
     *
     * @return array<int, array<string, mixed>>
     */
    private static function encryptionDefinitions(): array
    {
        if (blank(config('dynamic-ui.encryption.private_key')))
        {
            return [];
        }

        return [
            ['key' => 'encryption.text',       'group' => 'encryption', 'type' => 'boolean', 'default' => true],
            ['key' => 'encryption.multipart',  'group' => 'encryption', 'type' => 'boolean', 'default' => false],
            ['key' => 'encryption.hide_paths', 'group' => 'encryption', 'type' => 'boolean', 'default' => false],
        ];
    }

    public static function find(string $key): ?array
    {
        foreach (self::definitions() as $definition)
        {
            if ($definition['key'] === $key)
            {
                return $definition;
            }
        }

        return null;
    }

    /** @return array<string, array<int, array>> group => definitions, in declaration order */
    public static function grouped(): array
    {
        $groups = [];

        foreach (self::definitions() as $definition)
        {
            $groups[$definition['group']][] = $definition;
        }

        return $groups;
    }

    /** Whether saving `$key` changes what the §11 brand endpoint answers. */
    public static function isBrand(string $key): bool
    {
        foreach (self::$extensions as $extension)
        {
            if ($extension->isBrand($key))
            {
                return true;
            }
        }

        return $key === 'platform_name'
            || str_starts_with($key, 'theme.')
            || str_starts_with($key, 'encryption.')
            || str_starts_with($key, 'branding.')
            || str_starts_with($key, 'dashboard.');
    }
}
