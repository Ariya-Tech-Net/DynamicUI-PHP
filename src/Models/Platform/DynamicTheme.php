<?php

namespace AriyaTech\DynamicUI\Models\Platform;

use AriyaTech\DynamicUI\Concerns\SerializesToJson;
use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * The brand colours half of {@see DynamicPlatform} (NUXT_INTEGRATION.md §11).
 *
 * One HEX per shade. The frontend maps each onto the two representations its stylesheet
 * needs — RGB channels for `--dui-primary*` (so Tailwind's `/opacity` works) and the hex
 * itself for `--dui-svg-primary` / `--dui-color-primary*` — so this side stores exactly
 * what a colour picker produces and nothing else.
 *
 * EVERY shade is optional, and omitting one is meaningful: the frontend emits no CSS
 * declaration for it, which lets the stylesheet's own fallback resolve. Sending an empty
 * string instead would NOT do the same thing, so unset shades must stay unset.
 *
 *   DynamicTheme::make('#f04888')
 *       ->light('#f472a6')
 *       ->deep('#be2864')
 *       ->dark(DynamicTheme::make('#ff6aa4'));
 *
 * Or start from one of the shipped presets and adjust:
 *
 *   DynamicTheme::preset('emerald')->dark(DynamicTheme::make('#34d399'));
 */
class DynamicTheme implements Arrayable, JsonSerializable {

    use SerializesToJson;

    /**
     * The shipped presets, each a complete light brand PLUS its dark-mode shades
     * (NUXT_INTEGRATION.md §11.8).
     *
     * `panel` is the package's DEFAULT PANEL THEME — the neutral indigo the frontend
     * paints when a platform response carries no colours at all, so a tenant that
     * has never opened a branding screen still gets a coherent panel in both modes
     * instead of the library's legacy gold.
     *
     * They live here as well as in the frontend so a backend can OFFER them: a
     * settings screen that lets an admin pick "emerald" needs the hexes to draw the
     * swatch, and re-typing them alongside the frontend's copy is how the two drift.
     *
     * @var array<string, array<string, string>>
     */
    public const PRESETS = [
        'panel'   => ['primary' => '#4f46e5', 'light' => '#818cf8', 'deep' => '#3730a3', 'darkPrimary' => '#818cf8', 'darkLight' => '#a5b4fc', 'darkDeep' => '#6366f1'],
        'emerald' => ['primary' => '#059669', 'light' => '#34d399', 'deep' => '#047857', 'darkPrimary' => '#34d399', 'darkLight' => '#6ee7b7', 'darkDeep' => '#10b981'],
        'blue'    => ['primary' => '#2563eb', 'light' => '#60a5fa', 'deep' => '#1d4ed8', 'darkPrimary' => '#60a5fa', 'darkLight' => '#93c5fd', 'darkDeep' => '#3b82f6'],
        'violet'  => ['primary' => '#7c3aed', 'light' => '#a78bfa', 'deep' => '#5b21b6', 'darkPrimary' => '#a78bfa', 'darkLight' => '#c4b5fd', 'darkDeep' => '#8b5cf6'],
        'rose'    => ['primary' => '#e11d48', 'light' => '#fb7185', 'deep' => '#9f1239', 'darkPrimary' => '#fb7185', 'darkLight' => '#fda4af', 'darkDeep' => '#f43f5e'],
        'amber'   => ['primary' => '#b45309', 'light' => '#f59e0b', 'deep' => '#92400e', 'darkPrimary' => '#fbbf24', 'darkLight' => '#fcd34d', 'darkDeep' => '#f59e0b'],
        'slate'   => ['primary' => '#475569', 'light' => '#94a3b8', 'deep' => '#1e293b', 'darkPrimary' => '#94a3b8', 'darkLight' => '#cbd5e1', 'darkDeep' => '#64748b'],
        'teal'    => ['primary' => '#0d9488', 'light' => '#2dd4bf', 'deep' => '#115e59', 'darkPrimary' => '#2dd4bf', 'darkLight' => '#5eead4', 'darkDeep' => '#14b8a6'],
    ];

    public ?string $primary = null;
    public ?string $primaryLight = null;
    public ?string $primaryDark = null;

    /**
     * Dark-mode overrides. Set these ONLY to diverge from the light brand — the
     * stylesheet already chains `--dui-dark-primary` → `--dui-primary` → its built-in
     * fallback, so one light brand themes both modes on its own.
     */
    public ?DynamicTheme $dark = null;

    public static function make(?string $primary = null): self
    {
        $theme = new self();
        $theme->primary = $primary;

        return $theme;
    }

    /**
     * One of {@see PRESETS}, complete with its dark-mode shades.
     *
     * A preset DOES carry `dark`, unlike a hand-built theme, and that is the point:
     * a mid-tone brand picked to read on white panels is usually too dark to read on
     * a near-black one. The light-only chain is the right default for a tenant who
     * chose one colour; a preset is the package asserting a PAIR that works in both
     * modes.
     *
     * An unknown name returns an EMPTY theme rather than throwing — a preset name
     * normally arrives from a settings row, and a typo there should leave the app on
     * its built-in palette, not 500 the public branding endpoint.
     */
    public static function preset(string $name): self
    {
        $preset = self::PRESETS[strtolower($name)] ?? null;

        if ($preset === null)
        {
            return new self();
        }

        return self::make($preset['primary'])
            ->light($preset['light'])
            ->deep($preset['deep'])
            ->dark(
                self::make($preset['darkPrimary'])
                    ->light($preset['darkLight'])
                    ->deep($preset['darkDeep'])
            );
    }

    /** The preset names a settings screen can offer. */
    public static function presetNames(): array
    {
        return array_keys(self::PRESETS);
    }

    /** The lighter shade (hover states, muted accents). */
    public function light(?string $hex): self
    {
        $this->primaryLight = $hex;

        return $this;
    }

    /** The deeper shade. Named `deep()`, not `dark()`, which is the MODE below. */
    public function deep(?string $hex): self
    {
        $this->primaryDark = $hex;

        return $this;
    }

    public function dark(?DynamicTheme $theme): self
    {
        $this->dark = $theme;

        return $this;
    }

    public function toArray(): array
    {
        // Filtered on `!== null`, never bare array_filter(): "#000000" is a perfectly
        // ordinary brand colour and is not falsy-safe, and an unset shade must be
        // ABSENT rather than empty for the frontend's fallback to resolve.
        return array_filter([
            'primary'      => $this->primary,
            'primaryLight' => $this->primaryLight,
            'primaryDark'  => $this->primaryDark,
            'dark'         => $this->dark?->toArray(),
        ], fn ($v) => $v !== null);
    }
}
