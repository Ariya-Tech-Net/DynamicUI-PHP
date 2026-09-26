<?php

namespace AriyaTech\DynamicUI\Support;

use AriyaTech\DynamicUI\Models\Platform\DynamicPlatform;
use AriyaTech\DynamicUI\Models\Platform\DynamicTheme;
use Illuminate\Support\Facades\Storage;

/**
 * The §11 brand payload, answered from the platform settings screen.
 */
class PlatformBrand
{
    public static function current(): DynamicPlatform
    {
        $platform = DynamicPlatform::make((string) PlatformSettings::get('platform_name', config('app.name')))
            ->icon(self::url(PlatformSettings::get('branding.logo')))
            ->iconDark(self::url(PlatformSettings::get('branding.logo_dark')))
            ->favicon(self::url(PlatformSettings::get('branding.icon')))
            ->faviconDark(self::url(PlatformSettings::get('branding.icon_dark')));

        $preset = PlatformSettings::get('theme.preset');

        // An unknown slug gives an EMPTY theme (DynamicTheme::preset() never
        // throws), and an empty theme is sent as nothing — "absent is not empty",
        // §11.3 — so the frontend keeps its own palette.
        $theme = is_string($preset) && $preset !== '' ? DynamicTheme::preset($preset) : null;

        return $platform->theme($theme?->primary !== null ? $theme : null);
    }

    /**
     * An ABSOLUTE url for a stored upload.
     *
     * Root-relative will not do: the frontend is on another origin, and
     * `/storage/...` resolves against whichever portal is asking — which has no
     * such file. The brand endpoint is also fetched before a session exists, so a
     * broken logo is the first thing a visitor sees. Needs `storage:link`.
     */
    public static function url(mixed $path): ?string
    {
        if (! is_string($path) || trim($path) === '')
        {
            return null;
        }

        $path = trim($path);

        if (preg_match('#^(https?://|data:image/)#i', $path))
        {
            return $path;
        }

        return Storage::disk('public')->url(ltrim($path, '/'));
    }
}
