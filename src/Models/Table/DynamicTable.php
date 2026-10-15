<?php

namespace AriyaTech\DynamicUI\Models\Table;

use AriyaTech\DynamicUI\Concerns\SerializesToJson;
use AriyaTech\DynamicUI\Support\DevMode;
use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * Describes a whole index table: its columns plus presentation metadata
 * (default sort + page size). Returned from a model's `table()` method and
 * shipped to the frontend, and consumed server-side by {@see TableFilter} to
 * validate and apply request filters.
 *
 * Build it fluently:
 *
 *   return DynamicTable::make()
 *       ->add(TableColumn::text('name'))
 *       ->add(TableColumn::number('price'))
 *       ->add(TableColumn::actions())
 *       ->defaultSort('created_at', 'desc')
 *       ->perPage(25);
 */
class DynamicTable implements Arrayable, JsonSerializable {

    use SerializesToJson;

    /** @var TableColumn[] */
    public array $columns = [];

    public ?string $defaultSortColumn = 'created_at';
    public string  $defaultSortDirection = 'desc';
    public int     $perPage = 20;
    /** "All" in the rows-per-page select, capped at this many rows. Null ⇒ not offered. */
    public ?int    $showAllLimit = null;
    /** A search box in the page header, searching the searchable text columns (§3.9). */
    public bool    $quickSearch = false;
    public bool    $enableExport = false;
    public ?string $exportUrl = null;
    public bool    $enableCards = false;

    /** The page header's create button — the backend already knows if/where. */
    public ?string $createUrl = null;
    public ?string $createButtonTitle = null;

    /** Inline cell editing. */
    public bool    $editable = false;
    public ?string $editableUrl = null;

    /** @param TableColumn[] $columns */
    public function __construct(array $columns = [])
    {
        $this->addMany($columns);
    }

    public static function make(array $columns = []): self
    {
        return new self($columns);
    }

    public function add(TableColumn $column): self
    {
        $this->columns[] = $column;
        return $this;
    }

    /** @param TableColumn[] $columns */
    public function addMany(array $columns): self
    {
        foreach ($columns as $column)
        {
            if ($column instanceof TableColumn)
            {
                $this->add($column);
            }
        }
        return $this;
    }

    public function defaultSort(?string $column, string $direction = 'asc'): self
    {
        $this->defaultSortColumn = $column;
        $this->defaultSortDirection = $direction;
        return $this;
    }

    public function perPage(int $perPage): self
    {
        $this->perPage = $perPage;
        return $this;
    }

    /**
     * Offer "All" in the paginator's rows-per-page select (§3.8).
     *
     * The frontend sends `per_page: 0` for it, and {@see TableFilter} answers with
     * up to `$limit` rows on one page. OPT-IN, and capped, on purpose: an index
     * endpoint that has never heard of `0` validates `per_page` as `min:1` and would
     * 422, and an uncapped "All" on a table that grows is one click away from a
     * request that returns the whole database. Past the cap the table simply keeps
     * paging, `$limit` rows at a time — the paginator knows the cap and shows the
     * pages rather than pretending everything fit.
     *
     *   ->allowShowAll()        // up to 1000 rows
     *   ->allowShowAll(5000)
     */
    public function allowShowAll(?int $limit = 1000): self
    {
        $this->showAllLimit = $limit !== null && $limit > 0 ? $limit : null;
        return $this;
    }

    /**
     * A search box in the page header (§3.9): one input, OR-ed across every
     * `searchable` TEXT column (string, email, phone, url, textarea), sent as
     * `search` and applied by {@see TableFilter}.
     *
     * OPT-IN for the same reason as {@see allowShowAll()}: a box the frontend shows is
     * a promise the endpoint keeps, and an index that does not run through
     * TableFilter would silently ignore `search` — a search box that filters nothing.
     */
    public function quickSearch(bool $enable = true): self
    {
        $this->quickSearch = $enable;
        return $this;
    }

    /** Show an "export to Excel" button on the table (downloads an .xlsx). */
    public function enableExport(bool $enable = true): self
    {
        $this->enableExport = $enable;
        return $this;
    }

    /**
     * Point the table's export button at a download endpoint. Setting a URL
     * implicitly enables export (`enableExport`); passing null clears both.
     */
    public function exportUrl(?string $url): self
    {
        $this->exportUrl = $url;
        $this->enableExport = $url !== null;
        return $this;
    }

    /**
     * Show the page header's "create" button, driven by the SCHEMA rather than by
     * each page hand-wiring it.
     *
     * The backend already knows whether this resource can be created and where the
     * create screen lives — so it says so, and PageTitle renders the button. Pass a
     * `$url` and the button navigates there; omit it and the button only emits
     * `addButtonClicked` (for a host that opens a modal instead of routing).
     *
     *   ->createUrl(route('nuxt_admin.products.create'), __('Add product'))
     *   ->createButton(__('Add product'))            // emit-only, no navigation
     */
    public function createUrl(?string $url, ?string $label = null): self
    {
        $this->createUrl = $url;
        $this->createButtonTitle = $label ?? $this->createButtonTitle ?? 'Create';

        return $this;
    }

    /** Show the create button without a URL — the host handles `addButtonClicked`. */
    public function createButton(string $label = 'Create'): self
    {
        $this->createButtonTitle = $label;

        return $this;
    }

    /**
     * Offer this resource as CARDS as well as rows, so the frontend can show a
     * table ⇄ cards toggle.
     *
     * There is no second schema and no second endpoint: cards render from these
     * same columns, re-slotted via TableColumn::cardTitle()/cardImage()/… — which
     * is why filtering, sorting, pagination, export and row actions keep working
     * untouched. Columns with no slot fall into the card body, so this flag alone
     * already produces usable cards.
     */
    public function enableCards(bool $enable = true): self
    {
        $this->enableCards = $enable;
        return $this;
    }

    /**
     * Turn on inline cell editing. Columns opt in individually with
     * {@see TableColumn::editable()}; this is the endpoint they commit to.
     *
     * A committed cell POSTs exactly:
     *
     *   { "id": <row id>, "column": <the column's search_key>, "value": <the new value> }
     *
     * The frontend picks the EDITOR from the column's `type` — the same field the
     * filter modal already uses to choose its control — so a `select` column edits
     * through a dropdown of its own `allowed_values`, a `date` through a date picker.
     * An editable column therefore needs no metadata beyond the flag.
     *
     * Validate the value server-side against that column: the payload is JSON, and
     * `column` is a client-supplied string. Never write it straight into an
     * `update([$column => $value])` — that is a mass-assignment hole wide enough to
     * set any column on the row.
     */
    public function editableUrl(?string $url): self
    {
        $this->editableUrl = $url;
        $this->editable = $url !== null;
        return $this;
    }

    /** Visible data columns (shown in the table, excluding the actions column). */
    public function exportableColumns(): array
    {
        // `has_action` alone is not "not data". A PRIMARY column rendered as a link to
        // its show page (§3.3.2) carries has_action too, and dropping it took the
        // export's identifying column with it — a sheet of orders with no order number.
        //
        // A *pure* actions column is the one with no `search_key`: `actions()` never
        // sets one, while a real data column always has it (that is what it filters and
        // sorts by). So that, not the flag, is what distinguishes them.
        return collect($this->columns)
            ->filter(fn (TableColumn $column) => $column->show_in_table
                && (!$column->has_action || $column->search_key !== null))
            ->values()
            ->all();
    }

    /** @return TableColumn[] */
    public function columnObjects(): array
    {
        return $this->columns;
    }

    /**
     * Column definitions as plain arrays — the shape the filter/query layer and
     * the frontend table renderer both consume.
     *
     * @return array<int, array>
     */
    public function columnDefinitions(): array
    {
        return array_map(fn (TableColumn $column) => $column->toArray(), $this->columns);
    }

    /**
     * Warn, in DEBUG ONLY, about a table no row can leave.
     *
     * Since v1.8.0 `ColumnAction::generateActions()` emits no show button, because the
     * row's PRIMARY cell is meant to be the link to its detail page (§3.3.2). A table
     * that never linked its primary column therefore has no route to the show page at
     * all — and the failure is silent: the rows render, the buttons render, the detail
     * page is simply unreachable. That is the kind of thing found in QA weeks later,
     * so it is worth a log line at the moment the schema is built.
     *
     * The signal is in the schema: a linked primary column carries `has_action` AND a
     * `search_key` (it is a real data column that happens to render as a link), while a
     * pure actions column has `has_action` and no `search_key`. So "has an actions
     * column, has no linked column" is exactly the broken shape.
     *
     * Gated on `app.debug`, not on {@see DevMode} — that is a `dev-mode` REQUEST HEADER
     * which reshapes the payload for Postman, so a warning behind it would only ever
     * appear to someone who already went looking. Never fires in production.
     *
     * A resource that genuinely has no detail page will trip this; pass
     * `withView: true` or ignore it — it is a hint, not an error, and it logs once per
     * table shape per process.
     *
     * It errs toward silence: a table whose only linked column is RELATIONAL (a
     * `branch_id` pointing at the branch's page, with the row's own name left plain)
     * reads as fine here, because the schema cannot tell "links to its own show page"
     * from "links to a related one". A missed hint beats a false alarm on every table
     * that legitimately has no detail page.
     */
    private function warnIfShowPageUnreachable(): void
    {
        if (!function_exists('config') || !config('app.debug'))
        {
            return;
        }

        $columns = collect($this->columns);

        $hasActionsColumn = $columns->contains(fn (TableColumn $c) => $c->has_action && $c->search_key === null);
        $hasLinkedColumn  = $columns->contains(fn (TableColumn $c) => $c->has_action && $c->search_key !== null);

        if (!$hasActionsColumn || $hasLinkedColumn)
        {
            return;
        }

        // Once per distinct table shape: `table()` is called on every index request, and
        // a dynamic page can resolve several tables in one, so an ungated log would
        // repeat the same line all day.
        static $warned = [];
        $key = md5(implode('|', $columns->map(fn (TableColumn $c) => (string) $c->search_key)->all()));

        if (isset($warned[$key]))
        {
            return;
        }
        $warned[$key] = true;

        $names = $columns->map(fn (TableColumn $c) => $c->search_key)->filter()->take(4)->implode(', ');

        if (class_exists(\Illuminate\Support\Facades\Log::class))
        {
            \Illuminate\Support\Facades\Log::warning(
                '[dynamic-ui] This table has an actions column but no column linking to a show page, '
                . 'and generateActions() no longer emits a show button (v1.8.0) — its rows may have no '
                . 'route to their detail page. Link the primary column with ->hasAction() plus a labelled '
                . 'ColumnAction::showAction() in the Resource (NUXT_INTEGRATION.md §3.3.2), or pass '
                . 'withView: true. Columns: ' . $names
            );
        }
    }

    public function toArray(): array
    {
        $this->warnIfShowPageUnreachable();

        if (DevMode::isActive())
        {
            return array_map(fn (TableColumn $c) => [
                'name' => $c->search_key,
                'type' => $c->display_type->value,
            ], array_filter($this->columns, fn (TableColumn $c) => !$c->has_action));
        }

        return [
            'columns'     => $this->columnDefinitions(),
            'defaultSort' => [
                'column'    => $this->defaultSortColumn,
                'direction' => $this->defaultSortDirection,
            ],
            'perPage'      => $this->perPage,
            'showAllLimit' => $this->showAllLimit,
            'quickSearch'  => $this->quickSearch,
            'searchable'   => collect($this->columns)->contains(fn (TableColumn $column) => $column->searchable),
            'enableExport' => $this->enableExport,
            'exportUrl'    => $this->exportUrl,
            'enableCards'  => $this->enableCards,
            'createUrl'         => $this->createUrl,
            'createButtonTitle' => $this->createButtonTitle,

            'editable'    => $this->editable,
            'editableUrl' => $this->editableUrl,
        ];
    }
}
