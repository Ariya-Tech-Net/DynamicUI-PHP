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
    /** @var list<\Closure(DynamicPlatform): ?DynamicPlatform> */
    private static array $extenders = [];

    /**
     * Let the host finish the payload — fill what the ui-settings screen left
     * empty from its own settings (a palette, contact details), or add to it.
     * The callback receives the platform as the screen built it and may return
     * a replacement, or null to keep the (mutated) one. Called in registration
     * order, on every request, so it reads live settings.
     *
     *     PlatformBrand::extend(fn (DynamicPlatform $p) => $p->theme(...));
     */
    public static function extend(\Closure $callback): void
    {
        self::$extenders[] = $callback;
    }

    /** For tests: drop every extender. */
    public static function flushExtenders(): void
    {
        self::$extenders = [];
    }

    public static function current(): DynamicPlatform
    {
        $platform = self::fromSettings();

        foreach (self::$extenders as $extend)
        {
            $platform = $extend($platform) ?? $platform;
        }

        return $platform;
    }

    private static function fromSettings(): DynamicPlatform
    {
        $platform = DynamicPlatform::make((string) PlatformSettings::get('platform_name', config('app.name')))
            ->icon(self::url(PlatformSettings::get('branding.logo')))
            ->iconDark(self::url(PlatformSettings::get('branding.logo_dark')))
            ->favicon(self::url(PlatformSettings::get('branding.icon')))
            ->faviconDark(self::url(PlatformSettings::get('branding.icon_dark')))
            ->contactEmail(self::text(PlatformSettings::get('contact_email')))
            ->contactPhone(self::text(PlatformSettings::get('contact_phone')))
            ->contactAddress(self::text(PlatformSettings::get('contact_address')))
            ->contactHours(self::text(PlatformSettings::get('contact_hours')))
            ->encryption(
                (bool) PlatformSettings::get('encryption.text', true),
                (bool) PlatformSettings::get('encryption.multipart', false),
                (bool) PlatformSettings::get('encryption.hide_paths', false),
            );

        $preset = PlatformSettings::get('theme.preset');

        // An unknown slug gives an EMPTY theme (DynamicTheme::preset() never
        // throws), and an empty theme is sent as nothing — "absent is not empty",
        // §11.3 — so the frontend keeps its own palette.
        $theme = is_string($preset) && $preset !== '' ? DynamicTheme::preset($preset) : null;

        // Validated inside uiTheme(): an unknown slug is sent as nothing, and the
        // frontend keeps its default look.
        $ui = PlatformSettings::get('theme.ui');

        return $platform
            ->theme($theme?->primary !== null ? $theme : null)
            ->uiTheme(is_string($ui) ? $ui : null)
            ->serverStatus(self::serverStatusUrl(), (int) config('dynamic-ui.platform_settings.server_status_interval', 10));
    }

    /** The server-status endpoint, while the ui-settings switch is on (§12.11). */
    public static function serverStatusUrl(): ?string
    {
        if (!filter_var(PlatformSettings::get('dashboard.server_status', false), FILTER_VALIDATE_BOOLEAN))
        {
            return null;
        }

        try
        {
            return route('dynamic-ui.server-status');
        }
        catch (\Throwable)
        {
            return null; // the route is not mounted (screen disabled, or no router)
        }
    }

    /**
     * The primary colour of the palette picked on the ui-settings screen, or null when
     * none is picked (or the settings table does not exist yet). Cheaper than
     * `current()` for callers that only need the colour — an avatar per table row.
     */
    public static function primaryColor(): ?string
    {
        $preset = PlatformSettings::get('theme.preset');

        return is_string($preset) && $preset !== '' ? DynamicTheme::preset($preset)->primary : null;
    }

    /** A stored setting as a string, or null for anything that is not one. */
    private static function text(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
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
