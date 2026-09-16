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
 */
class DynamicTheme implements Arrayable, JsonSerializable {

    use SerializesToJson;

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
