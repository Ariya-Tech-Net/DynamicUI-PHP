<?php

namespace AriyaTech\DynamicUI\Support;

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
 * Types: string | email | select | image.
 */
class PlatformSettingsSchema
{
    /** @return array<int, array{key: string, group: string, type: string, default?: mixed, options?: array<string, string>}> */
    public static function definitions(): array
    {
        return [
            ['key' => 'platform_name', 'group' => 'general', 'type' => 'string', 'default' => config('app.name')],
            ['key' => 'contact_email', 'group' => 'general', 'type' => 'email'],
            ['key' => 'contact_phone', 'group' => 'general', 'type' => 'string'],

            // '' = no preset: the frontend's own palette (or its configured
            // default preset) applies. The list comes from DynamicTheme, so a
            // preset added there appears here with no second edit.
            ['key' => 'theme.preset', 'group' => 'theme', 'type' => 'select', 'default' => '', 'options' => DynamicTheme::presetOptions()],

            ['key' => 'branding.logo',      'group' => 'branding', 'type' => 'image'],
            ['key' => 'branding.logo_dark', 'group' => 'branding', 'type' => 'image'],
            ['key' => 'branding.icon',      'group' => 'branding', 'type' => 'image'],
            ['key' => 'branding.icon_dark', 'group' => 'branding', 'type' => 'image'],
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
        return $key === 'platform_name'
            || str_starts_with($key, 'theme.')
            || str_starts_with($key, 'branding.');
    }
}
