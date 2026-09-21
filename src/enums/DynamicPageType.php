<?php

namespace AriyaTech\DynamicUI\enums;

/**
 * What a {@see \AriyaTech\DynamicUI\Models\Page\DynamicPage} tells the frontend to
 * render (NUXT_INTEGRATION.md §10).
 *
 * Each case maps to a schema this package already builds — a dynamic page does not
 * introduce a new payload shape, it only says WHICH of the existing ones a URL
 * resolves to, and carries it. That is what lets one frontend component render a
 * server-resolved route identically to a hand-written one.
 */
enum DynamicPageType: string {
    /** A DynamicForm (§2). */
    case Form       = 'form';
    /** A TabbedForm — several forms in tabs (§7). */
    case TabbedForm = 'tabbed_form';
    /** A DynamicShow read-only detail page (§6). */
    case Show       = 'show';
    /** A DynamicTable index (§3), rendered as rows. */
    case Table      = 'table';
    /** The SAME DynamicTable, rendered as cards instead (§3.4). */
    case Cards      = 'cards';
    /** A DynamicTree hierarchy (§8). */
    case Tree       = 'tree';
    /** A DynamicDashboard — KPI tiles plus a widget grid (§12). */
    case Dashboard  = 'dashboard';
    /** Server-authored markup. Sanitized by the frontend before rendering. */
    case Html       = 'html';

    /** Whether this type renders rows, and therefore needs a `dataUrl`. */
    public function needsRows(): bool
    {
        return in_array($this, [self::Table, self::Cards, self::Tree], true);
    }
}
