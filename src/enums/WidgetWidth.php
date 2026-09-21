<?php

namespace AriyaTech\DynamicUI\enums;

/**
 * How much of the dashboard's 12-column grid a widget occupies on a LARGE screen
 * (NUXT_INTEGRATION.md §12.2).
 *
 * A fraction rather than a column count, because the count is the frontend's to
 * decide: the grid is 12 columns on desktop, 6 on tablet and 1 on mobile, and a
 * backend sending `"span": 4` would be asserting a breakpoint it cannot see. A
 * fraction survives every breakpoint — `Third` is a third where thirds fit and
 * full width where they do not.
 *
 * The frontend maps each case to LITERAL Tailwind classes; a computed
 * `lg:col-span-{{ n }}` would be purged out of the stylesheet and every widget
 * would silently render full width.
 *
 * ── A raw column count is allowed too ──────────────────────────────────────
 * {@see \AriyaTech\DynamicUI\Models\Dashboard\DashboardWidget::span()}
 * takes an int 1-12 and emits it instead of a case, for the layouts a sixth
 * cannot express — a 5/7 split, or four 3-column tiles with a 12th over them.
 * The fractions stay the default because they are the ones that survive a
 * breakpoint change: a `2` is a sixth of the desktop grid and an eighth of
 * nothing on tablet, so it is the caller asserting a ratio the frontend then
 * has to reinterpret. Reach for a count when the fraction genuinely is not the
 * thing you mean.
 */
enum WidgetWidth: string {
    case Quarter      = 'quarter';
    case Third        = 'third';
    case Half         = 'half';
    case TwoThirds    = 'two_thirds';
    case ThreeQuarters = 'three_quarters';
    case Full         = 'full';

    /** Columns out of 12, for a host that lays the grid out itself. */
    public function columns(): int
    {
        return match ($this) {
            self::Quarter       => 3,
            self::Third         => 4,
            self::Half          => 6,
            self::TwoThirds     => 8,
            self::ThreeQuarters => 9,
            self::Full          => 12,
        };
    }
}
