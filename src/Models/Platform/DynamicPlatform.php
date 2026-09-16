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
    public ?string $favicon = null;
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

    /** The browser-tab icon. Same URL rules as {@see icon()}. */
    public function favicon(?string $url): self
    {
        $this->favicon = $url;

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
            'name'    => $this->name,
            'icon'    => $this->icon,
            'favicon' => $this->favicon,
            'theme'   => $this->theme?->toArray(),
        ], fn ($v) => $v !== null);
    }
}
