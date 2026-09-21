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
        // slug => [label, the four LIGHT colours, then the four DARK ones].
        //
        // The eight original slugs are unchanged. v1.10.0 shipped them and a
        // tenant may already have one stored, so they keep their names and gain
        // a label; `light-blue` and `crimson` are the two additions that bring
        // the set to ten. The LABEL is what a picker shows, which is why it can
        // read "Forest Green" while the stored value stays `emerald` — the
        // display name can change without migrating a settings column.
        'panel'      => ['label' => 'Indigo Panel', 'primary' => '#4f46e5', 'light' => '#818cf8', 'deep' => '#3730a3', 'secondary' => '#06b6d4',
                         'darkPrimary' => '#818cf8', 'darkLight' => '#a5b4fc', 'darkDeep' => '#6366f1', 'darkSecondary' => '#22d3ee'],
        'light-blue' => ['label' => 'Light Blue',   'primary' => '#0284c7', 'light' => '#38bdf8', 'deep' => '#075985', 'secondary' => '#14b8a6',
                         'darkPrimary' => '#38bdf8', 'darkLight' => '#7dd3fc', 'darkDeep' => '#0ea5e9', 'darkSecondary' => '#2dd4bf'],
        'blue'       => ['label' => 'Deep Ocean',   'primary' => '#2563eb', 'light' => '#60a5fa', 'deep' => '#1d4ed8', 'secondary' => '#0891b2',
                         'darkPrimary' => '#60a5fa', 'darkLight' => '#93c5fd', 'darkDeep' => '#3b82f6', 'darkSecondary' => '#22d3ee'],
        'emerald'    => ['label' => 'Forest Green', 'primary' => '#059669', 'light' => '#34d399', 'deep' => '#047857', 'secondary' => '#65a30d',
                         'darkPrimary' => '#34d399', 'darkLight' => '#6ee7b7', 'darkDeep' => '#10b981', 'darkSecondary' => '#a3e635'],
        'teal'       => ['label' => 'Mint',         'primary' => '#0d9488', 'light' => '#2dd4bf', 'deep' => '#115e59', 'secondary' => '#0ea5e9',
                         'darkPrimary' => '#2dd4bf', 'darkLight' => '#5eead4', 'darkDeep' => '#14b8a6', 'darkSecondary' => '#38bdf8'],
        'amber'      => ['label' => 'Sunset',       'primary' => '#b45309', 'light' => '#f59e0b', 'deep' => '#92400e', 'secondary' => '#ea580c',
                         'darkPrimary' => '#fbbf24', 'darkLight' => '#fcd34d', 'darkDeep' => '#f59e0b', 'darkSecondary' => '#fb923c'],
        'crimson'    => ['label' => 'Crimson',      'primary' => '#dc2626', 'light' => '#f87171', 'deep' => '#991b1b', 'secondary' => '#f59e0b',
                         'darkPrimary' => '#f87171', 'darkLight' => '#fca5a5', 'darkDeep' => '#ef4444', 'darkSecondary' => '#fbbf24'],
        'rose'       => ['label' => 'Rose',         'primary' => '#e11d48', 'light' => '#fb7185', 'deep' => '#9f1239', 'secondary' => '#d946ef',
                         'darkPrimary' => '#fb7185', 'darkLight' => '#fda4af', 'darkDeep' => '#f43f5e', 'darkSecondary' => '#e879f9'],
        'violet'     => ['label' => 'Plum',         'primary' => '#7c3aed', 'light' => '#a78bfa', 'deep' => '#5b21b6', 'secondary' => '#ec4899',
                         'darkPrimary' => '#a78bfa', 'darkLight' => '#c4b5fd', 'darkDeep' => '#8b5cf6', 'darkSecondary' => '#f472b6'],
        'slate'      => ['label' => 'Graphite',     'primary' => '#475569', 'light' => '#94a3b8', 'deep' => '#1e293b', 'secondary' => '#0ea5e9',
                         'darkPrimary' => '#94a3b8', 'darkLight' => '#cbd5e1', 'darkDeep' => '#64748b', 'darkSecondary' => '#38bdf8'],
    ];

    public ?string $primary = null;
    public ?string $primaryLight = null;
    public ?string $primaryDark = null;
    /**
     * The accent beside the brand — a secondary action, a chart's second series,
     * a highlight that must not be the primary.
     *
     * Optional like every other shade, and omitted when unset so the frontend's
     * own fallback resolves (11.3). It feeds `--dui-secondary`, which the
     * stylesheet chains into `--c-secondary` exactly as it does the primary.
     */
    public ?string $secondary = null;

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
            ->secondary($preset['secondary'])
            ->dark(
                self::make($preset['darkPrimary'])
                    ->light($preset['darkLight'])
                    ->deep($preset['darkDeep'])
                    ->secondary($preset['darkSecondary'])
            );
    }

    /** The preset slugs a settings screen can offer. */
    public static function presetNames(): array
    {
        return array_keys(self::PRESETS);
    }

    /**
     * The presets as SELECT options — `['light-blue' => 'Light Blue', ...]`.
     *
     * This is what a settings picker renders: the slug is stored, the label is
     * shown. Keeping them separate is what lets a display name change without
     * migrating a settings column.
     *
     * @return array<string, string>
     */
    public static function presetOptions(): array
    {
        return array_map(static fn (array $preset) => $preset['label'], self::PRESETS);
    }

    /**
     * One preset's label plus its four LIGHT colours — enough to draw a swatch
     * in a picker without instantiating the theme.
     *
     * @return array{label: string, primary: string, light: string, deep: string, secondary: string}|null
     */
    public static function presetSwatch(string $name): ?array
    {
        $preset = self::PRESETS[strtolower($name)] ?? null;

        if ($preset === null)
        {
            return null;
        }

        return [
            'label'     => $preset['label'],
            'primary'   => $preset['primary'],
            'light'     => $preset['light'],
            'deep'      => $preset['deep'],
            'secondary' => $preset['secondary'],
        ];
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

    /** The accent colour beside the brand. */
    public function secondary(?string $hex): self
    {
        $this->secondary = $hex;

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
            'secondary'    => $this->secondary,
            'dark'         => $this->dark?->toArray(),
        ], fn ($v) => $v !== null);
    }
}
