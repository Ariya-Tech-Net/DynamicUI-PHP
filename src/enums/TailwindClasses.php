<?php

namespace AriyaTech\DynamicUI\enums;
enum TailwindClasses: string {
    case TextPrimary = 'text-primary';
    case TextPrimary300 = 'text-primary-300';
    case TextPrimary500 = 'text-primary-500';
    case TextPrimary700 = 'text-primary-700';
    case TextPrimary800 = 'text-primary-800';
    case TextPrimary900 = 'text-primary-900';
    case TextSky500 = 'text-sky-500';
    case TextSuccess = 'text-green-500';
    case TextDanger = 'text-red-500';
    case TextWarning = 'text-yellow-500';
    case TextGray900 = 'text-gray-900';
    case TextGray500 = 'text-gray-500';
    case TextBlue500 = 'text-blue-500';

    case FillPrimary = 'fill-primary';
    case FillSuccess = 'fill-green-500';
    case FillDanger = 'fill-red-500';
    case FillWarning = 'fill-yellow-500';

    // ── Dark-mode counterparts ───────────────────────────────────────────────
    // Every case above is a colour for a LIGHT panel. Several are unusable on a
    // dark one — `text-gray-900` is near-black on near-black, and the deep primary
    // steps barely separate from the surface — so an action may carry a second
    // colour from this group. See dark() below and NUXT_INTEGRATION.md §3.3.
    case TextGray100 = 'text-gray-100';
    case TextGray300 = 'text-gray-300';
    case TextRed400 = 'text-red-400';
    case TextGreen400 = 'text-green-400';
    case TextYellow400 = 'text-yellow-400';
    case TextSky400 = 'text-sky-400';
    case TextBlue400 = 'text-blue-400';

    case FillRed400 = 'fill-red-400';
    case FillGreen400 = 'fill-green-400';
    case FillYellow400 = 'fill-yellow-400';

    /**
     * The colour to use on a dark panel, or null when this one already works there.
     *
     * Actions derive their dark colour from this, so an existing caller gets a
     * legible dark mode without passing anything — the mapping lives here, in one
     * place, rather than at every call site that happens to build an action.
     *
     * `primary` returns null on purpose: it is a CSS variable the frontend already
     * flips per mode, so pinning a second shade would fight the theme rather than
     * help it. The 500-level palette colours only step up one notch (500 → 400):
     * enough to clear the 4.5:1 body-text floor on a near-black surface without
     * turning a "danger" red into a pastel.
     *
     * Send the value UNPREFIXED — the frontend adds Tailwind's `dark:` variant.
     */
    public function dark(): ?self
    {
        return match ($this) {
            // Already mode-aware on the frontend.
            self::TextPrimary, self::FillPrimary => null,

            // The deep brand steps are chosen for white; on dark they close up.
            self::TextPrimary500,
            self::TextPrimary700,
            self::TextPrimary800,
            self::TextPrimary900 => self::TextPrimary300,

            self::TextGray900 => self::TextGray100,
            self::TextGray500 => self::TextGray300,

            self::TextDanger  => self::TextRed400,
            self::TextSuccess => self::TextGreen400,
            self::TextWarning => self::TextYellow400,
            self::TextSky500  => self::TextSky400,
            self::TextBlue500 => self::TextBlue400,

            self::FillDanger  => self::FillRed400,
            self::FillSuccess => self::FillGreen400,
            self::FillWarning => self::FillYellow400,

            // Already a dark-side colour, or nothing sensible to map to.
            default => null,
        };
    }
}
