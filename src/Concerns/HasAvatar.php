<?php

namespace AriyaTech\DynamicUI\Concerns;

use AriyaTech\DynamicUI\Models\Platform\DynamicTheme;
use AriyaTech\DynamicUI\Support\PlatformBrand;
use Illuminate\Support\Str;

/**
 * Always-displayable avatars for the people in a system (admins, customers,
 * drivers…). With an uploaded image it returns that image's public URL; without one
 * it builds a self-contained SVG "initials" avatar as a data URI — so a row never
 * shows a broken image, with no external avatar service and no default asset that
 * has to exist on disk.
 *
 * The initials sit on the platform's OWN colour, so the avatars change with the
 * brand: the palette picked on the ui-settings screen first, then the host's
 * configured brand colour (`dynamic-ui.avatar_color`), then the package's default
 * panel colour — the same order the frontend paints the panel in (§11.3). Hard-coding
 * a hex here was how a panel switched to emerald still showed a column of pink
 * avatars.
 *
 *   class Customer extends Model {
 *       use HasAvatar;
 *       public function getAvatarUrlAttribute(): string {
 *           return $this->avatarUrl($this->avatar, $this->name);
 *       }
 *   }
 */
trait HasAvatar {

    /**
     * Resolve a working avatar URL from a stored value + a display name.
     *
     * @param string|null $stored raw stored path/URL (relative paths resolve against the public disk)
     * @param string|null $name   used to build the initials fallback
     */
    protected function avatarUrl(?string $stored, ?string $name): string
    {
        if ($stored)
        {
            // Absolute URLs / data URIs are used as-is; bare paths become public URLs.
            return Str::startsWith($stored, ['http://', 'https://', 'data:'])
                ? $stored
                : asset(Str::startsWith($stored, ['build/', 'storage/']) ? $stored : 'storage/' . ltrim($stored, '/'));
        }

        return self::initialsAvatar($name);
    }

    /** A standalone SVG avatar (data URI) showing up to two initials from the name. */
    protected static function initialsAvatar(?string $name): string
    {
        $words = array_values(array_filter(preg_split('/\s+/u', trim((string) $name)) ?: []));

        $initials = '';
        foreach (array_slice($words, 0, 2) as $word)
        {
            $initials .= mb_strtoupper(mb_substr($word, 0, 1));
        }
        $initials = $initials !== '' ? $initials : '?';

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="128" height="128" viewBox="0 0 128 128">'
            . '<rect width="128" height="128" rx="64" fill="' . self::avatarColor() . '"/>'
            . '<text x="64" y="64" dy=".36em" text-anchor="middle" font-family="Arial, Helvetica, sans-serif" '
            . 'font-size="56" font-weight="600" fill="#ffffff">' . htmlspecialchars($initials, ENT_QUOTES) . '</text>'
            . '</svg>';

        return 'data:image/svg+xml;base64,' . base64_encode($svg);
    }

    /**
     * The initials' background — ALWAYS a validated hex, because it is written into
     * SVG markup: a config value or a stored setting is text anyone with access to
     * either can put anything into, and an unvalidated one is an attribute injection.
     */
    protected static function avatarColor(): string
    {
        $hex = '/^#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/';

        foreach ([PlatformBrand::primaryColor(), config('dynamic-ui.avatar_color')] as $candidate)
        {
            if (is_string($candidate) && preg_match($hex, $candidate))
            {
                return $candidate;
            }
        }

        return DynamicTheme::PRESETS['panel']['primary'];
    }
}
