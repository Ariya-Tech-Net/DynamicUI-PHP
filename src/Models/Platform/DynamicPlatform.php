<?php

namespace AriyaTech\DynamicUI\Models\Platform;

use AriyaTech\DynamicUI\Concerns\SerializesToJson;
use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * The platform's identity and brand, served from ONE PUBLIC endpoint
 * (NUXT_INTEGRATION.md §11).
 *
 * Deliberately NOT part of the session payload (§9.6). Two reasons, and both matter:
 * the login screen has to be branded before a session exists, and branding is
 * per-TENANT where the session is per-USER — so this response is cacheable in a way
 * session data never is. Return it unauthenticated.
 *
 *   return DynamicPlatform::make(config('app.name'))
 *       ->icon($settings->logo_url)
 *       ->iconDark($settings->logo_dark_url)       // optional; see icon()
 *       ->favicon($settings->favicon_url)
 *       ->theme(DynamicTheme::make($settings->brand_color));
 *
 * Every field is optional. The frontend falls back on its own: the `--dui-*` hooks
 * resolve to a built-in palette when undefined, and the splash/sidebar already take a
 * name and logo as props. Sending nothing is a valid answer.
 */
class DynamicPlatform implements Arrayable, JsonSerializable {

    use SerializesToJson;

    public ?string $name = null;
    public ?string $icon = null;
    public ?string $iconDark = null;
    public ?string $favicon = null;
    public ?string $faviconDark = null;
    public ?DynamicTheme $theme = null;

    public static function make(?string $name = null): self
    {
        $platform = new self();
        $platform->name = $name;

        return $platform;
    }

    /**
     * The app logo — the splash mark and the sidebar brand.
     *
     * The frontend validates this before it reaches an `<img src>`: absolute http(s), a
     * base64 `data:image/…`, or a ROOT-relative path. A protocol-relative
     * `//host/x.png` is rejected, so send a full URL or one starting with `/`.
     */
    public function icon(?string $url): self
    {
        $this->icon = $url;

        return $this;
    }

    /**
     * A logo for DARK mode. Optional, and only worth sending when the light one
     * genuinely fails there.
     *
     * Which it routinely does, and not as a matter of taste: a wordmark exported
     * as dark ink on transparent is invisible on a near-black sidebar, and the
     * usual workaround — baking a white plate behind it — puts a bright rectangle
     * in the one corner of a dark panel that should be quiet. A colour can be
     * chained from light to dark by the stylesheet (§11.4); a raster logo cannot,
     * which is why this is a field rather than something the frontend derives.
     *
     * Absent ⇒ {@see icon()} is used in both modes.
     */
    public function iconDark(?string $url): self
    {
        $this->iconDark = $url;

        return $this;
    }

    /** The browser-tab icon. Same URL rules as {@see icon()}. */
    public function favicon(?string $url): self
    {
        $this->favicon = $url;

        return $this;
    }

    /**
     * A favicon for a browser in dark mode — same reasoning as {@see iconDark()}.
     *
     * The frontend swaps it with the APP's colour scheme rather than the operating
     * system's, because that is the one it can observe: the tab strip follows the
     * OS, the page follows the app, and a user running a light OS with the panel in
     * dark mode is the common case this exists for. Absent ⇒ {@see favicon()}.
     */
    public function faviconDark(?string $url): self
    {
        $this->faviconDark = $url;

        return $this;
    }

    public function theme(?DynamicTheme $theme): self
    {
        $this->theme = $theme;

        return $this;
    }

    public function toArray(): array
    {
        // `!== null`, never bare array_filter() — see DynamicTheme::toArray().
        return array_filter([
            'name'        => $this->name,
            'icon'        => $this->icon,
            'iconDark'    => $this->iconDark,
            'favicon'     => $this->favicon,
            'faviconDark' => $this->faviconDark,
            'theme'       => $this->theme?->toArray(),
        ], fn ($v) => $v !== null);
    }
}
