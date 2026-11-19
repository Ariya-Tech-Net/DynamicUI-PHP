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
    public ?string $uiTheme = null;
    /** @var array{url: string, interval: int}|null */
    public ?array $serverStatus = null;
    public ?string $contactEmail = null;
    public ?string $contactPhone = null;
    public ?string $contactAddress = null;
    public ?string $contactHours = null;

    /** @var array{text: bool, multipart: bool, hidePaths: bool}|null */
    public ?array $encryption = null;

    /**
     * The component looks the frontend ships (§11.11) — slug => label.
     *
     * A UI theme is not a colour: it decides the SHAPE of inputs, buttons and
     * tables (borders vs filled fields, radii, header treatment), and every one of
     * them is still painted from the brand colours above. Mirrored by
     * `UI_THEMES` in the Nuxt layer's `core/utils/uiThemes.ts`; a slug the frontend
     * does not know falls back to its default there, so the two lists must stay
     * in step.
     */
    public const UI_THEMES = [
        'vibrant'  => 'Vibrant',
        'soft'     => 'Soft',
        'minimal'  => 'Minimal',
        'material' => 'Material',
        'laravel'  => 'Laravel',
        'shadcn'   => 'Shadcn',
        'fluent'   => 'Fluent',
    ];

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

    /**
     * The component look (§11.11) — one of {@see UI_THEMES}.
     *
     * An unknown slug is DROPPED rather than sent: it normally comes from a
     * settings row, and absent already means "the frontend's default look" (§11.3)
     * — a typo should land there, not on a value the frontend has to second-guess.
     */
    public function uiTheme(?string $slug): self
    {
        $slug = is_string($slug) ? strtolower(trim($slug)) : null;
        $this->uiTheme = $slug !== null && array_key_exists($slug, self::UI_THEMES) ? $slug : null;

        return $this;
    }

    /**
     * How a visitor reaches the platform — the footer, a help page, the splash.
     *
     * Here rather than in a host endpoint of its own because it is the same kind of
     * answer as the name: per-tenant, needed before a session exists (a login
     * screen's "contact us"), and edited on the same ui-settings screen. A blank
     * value is sent as NOTHING (§11.3), so the frontend keeps its own fallback
     * instead of rendering an empty `mailto:`.
     */
    public function contactEmail(?string $email): self
    {
        $this->contactEmail = is_string($email) && trim($email) !== '' ? trim($email) : null;

        return $this;
    }

    /** A phone number, as displayed — see {@see contactEmail()}. */
    public function contactPhone(?string $phone): self
    {
        $this->contactPhone = is_string($phone) && trim($phone) !== '' ? trim($phone) : null;

        return $this;
    }

    /** A postal / street address, as displayed — see {@see contactEmail()}. */
    public function contactAddress(?string $address): self
    {
        $this->contactAddress = is_string($address) && trim($address) !== '' ? trim($address) : null;

        return $this;
    }

    /** Support opening hours, as displayed ("Sat–Thu, 9:00 – 18:00") — see {@see contactEmail()}. */
    public function contactHours(?string $hours): self
    {
        $this->contactHours = is_string($hours) && trim($hours) !== '' ? trim($hours) : null;

        return $this;
    }

    /** @return array<string, string> slug => label, for a settings picker. */
    public static function uiThemeOptions(): array
    {
        return self::UI_THEMES;
    }

    /**
     * What the frontend should encrypt (§17.9). Sent only while a key is set, so with none
     * the payload is what it always was. These are switches and hold nothing secret.
     */
    public function encryption(bool $text = true, bool $multipart = false, bool $hidePaths = false): self
    {
        $this->encryption = blank(config('dynamic-ui.encryption.private_key'))
            ? null
            : ['text' => $text, 'multipart' => $multipart, 'hidePaths' => $hidePaths];

        return $this;
    }

    /**
     * The dashboard's server-status card (§12.11): the endpoint it polls, or null to
     * leave the card off. Sent only while the ui-settings switch is on, so a frontend
     * never draws a card whose request the API would answer `enabled: false`.
     */
    public function serverStatus(?string $url, int $interval = 10): self
    {
        $this->serverStatus = is_string($url) && $url !== '' ? ['url' => $url, 'interval' => max(3, $interval)] : null;

        return $this;
    }

    public function toArray(): array
    {
        // `!== null`, never bare array_filter() — see DynamicTheme::toArray().
        return array_filter([
            'name'         => $this->name,
            'icon'         => $this->icon,
            'iconDark'     => $this->iconDark,
            'favicon'      => $this->favicon,
            'faviconDark'  => $this->faviconDark,
            'theme'        => $this->theme?->toArray(),
            'uiTheme'      => $this->uiTheme,
            'contactEmail' => $this->contactEmail,
            'contactPhone' => $this->contactPhone,
            'contactAddress' => $this->contactAddress,
            'contactHours' => $this->contactHours,
            'encryption'   => $this->encryption,
            'serverStatus' => $this->serverStatus,
        ], fn ($v) => $v !== null);
    }
}
