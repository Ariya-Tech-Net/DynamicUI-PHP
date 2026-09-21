<?php

namespace AriyaTech\DynamicUI\Models\Dashboard;

use AriyaTech\DynamicUI\Models\Show\Sections\TableSection;
use AriyaTech\DynamicUI\Models\Show\ShowAction;
use AriyaTech\DynamicUI\Models\Show\ShowColumn;

/**
 * A static table on a dashboard — today's appointments, the latest orders
 * (NUXT_INTEGRATION.md §12.5).
 *
 *   TableWidget::make()
 *       ->title('Upcoming appointments')
 *       ->columns([
 *           ShowColumn::make('patient', trans('dashboard.patient')),
 *           ShowColumn::make('scheduled_at', trans('dashboard.when'), ShowFieldType::DateTime),
 *           ShowColumn::badge('status', trans('common.status'), ['confirmed' => BadgeColor::Green]),
 *       ])
 *       ->rows($upcoming)
 *       ->link('/appointments', trans('common.view_all'))
 *       ->twoThirds();
 *
 * This is a {@see TableSection} in a dashboard card, NOT a new table dialect —
 * the payload under `section` is byte-for-byte the one a show page's table tab
 * sends, and the frontend renders it with the very same component. So badge
 * columns, money columns, image cells, row tints, actions columns and remote
 * sorting all work here on day one, and they cannot drift from how they behave
 * on a show page.
 *
 * For a table that FILTERS and PAGES, this is the wrong widget: that is a
 * `table` dynamic page (§10), and a dashboard should link to it rather than try
 * to embed it.
 *
 * The section's own `title`/`icon` are deliberately never set — the widget frame
 * already draws a header, and filling both renders the heading twice.
 */
class TableWidget extends DashboardWidget {

    protected TableSection $section;

    public function __construct()
    {
        $this->section = TableSection::make();
    }

    public static function make(): self
    {
        return new self();
    }

    /** @param ShowColumn[] $columns */
    public function columns(array $columns): self
    {
        $this->section->columns($columns);
        return $this;
    }

    /** @param array<int, array<string, mixed>> $rows assoc arrays keyed by column key */
    public function rows(array $rows): self
    {
        $this->section->rows($rows);
        return $this;
    }

    /** One row, optionally tinted — see {@see TableSection::row()}. */
    public function row(array $row, ?string $color = null): self
    {
        $this->section->row($row, $color);
        return $this;
    }

    /** Shown in place of the table when there are no rows. */
    public function emptyText(?string $text): self
    {
        $this->section->emptyText = $text;
        return $this;
    }

    public function action(ShowAction $action): self
    {
        $this->section->action($action);
        return $this;
    }

    /** @param string[] $keys */
    public function sortableColumns(array $keys): self
    {
        $this->section->sortableColumns($keys);
        return $this;
    }

    public function sortUrl(string $url): self
    {
        $this->section->sortUrl($url);
        return $this;
    }

    /** The underlying section, for anything the wrappers above don't cover. */
    public function section(): TableSection
    {
        return $this->section;
    }

    public function type(): string
    {
        return 'table';
    }

    protected function content(): array
    {
        return ['section' => $this->section->toArray()];
    }
}
