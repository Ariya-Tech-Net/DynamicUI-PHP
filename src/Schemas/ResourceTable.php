<?php

namespace AriyaTech\DynamicUI\Schemas;

use AriyaTech\DynamicUI\Models\Page\DynamicPage;
use AriyaTech\DynamicUI\Models\Table\DynamicTable;

/**
 * A resource's index table, as a class instead of a static method
 * (README.md Part 5).
 *
 * `SearchableModel::table()` is still the right home for a table a MODEL owns.
 * This is for the other case, which turns out to be most of them: a table whose
 * shape depends on who is asking — a different action set per guard, a column
 * only a super-admin sees, a create button gated on a permission. That lives in
 * a static model method badly, because a static method has no constructor to
 * take the guard.
 *
 *   class ServiceTable extends ResourceTable
 *   {
 *       public function __construct(private readonly string $guard = 'admin') {}
 *
 *       protected function columns(): array
 *       {
 *           return [
 *               TableColumn::text('name'),
 *               TableColumn::money('price'),
 *               TableColumn::actions('actions'),
 *           ];
 *       }
 *
 *       protected function createUrl(): ?string
 *       {
 *           return $this->guard === 'admin' ? route('nuxt_admin.services.create') : null;
 *       }
 *
 *       protected function dataUrl(): string { return route('admin.services.index'); }
 *   }
 *
 *   (new ServiceTable)->build();              // a DynamicTable
 *   (new ServiceTable)->page();               // a §10 DynamicPage, rows included
 *   (new ServiceTable)->page(cards: true);    // the same, opened as cards (§3.4)
 *
 * ── `dataUrl()` is separate from the schema, and has to be ──────────────────
 * A `table_data` payload has never carried the endpoint its ROWS come from: a
 * hand-written page supplied that by knowing its own resource. A §10 resolved
 * page cannot, which is why {@see DynamicPage::table()} takes it as an argument
 * — so {@see page()} asks for it here. A table that is only ever rendered by a
 * host page it already belongs to can leave it unimplemented and call
 * {@see build()}.
 *
 * See {@see ResourceForm} for why `build()` is final.
 */
abstract class ResourceTable {

    /**
     * The columns, in order.
     *
     * Remember that row buttons come from an ACTIONS column
     * (`TableColumn::actions()` / `->hasAction()`) filled with `ColumnAction`s —
     * not from a URL on a data column, which is the separate `linkAddress`
     * feature (§3.3).
     *
     * @return \AriyaTech\DynamicUI\Models\Table\TableColumn[]
     */
    abstract protected function columns(): array;

    // ------------------------------------------------------------------
    // Hooks
    // ------------------------------------------------------------------

    /**
     * The `index` endpoint the rows are fetched from — the one answering the §4
     * filter request. Required only by {@see page()}; see the note above.
     */
    protected function dataUrl(): ?string
    {
        return null;
    }

    /**
     * The response key the rows sit under (`"services"` for
     * `{"services": {"data": […]}}`). Null lets the frontend find the paginated
     * collection on its own, which it does correctly for a single-collection
     * response — name it when the response carries more than one.
     */
    protected function dataKey(): ?string
    {
        return null;
    }

    /** Where the header's create button goes. Null ⇒ no create button. */
    protected function createUrl(): ?string
    {
        return null;
    }

    protected function createLabel(): ?string
    {
        return null;
    }

    /** Where the export button POSTs. Null ⇒ no export. */
    protected function exportUrl(): ?string
    {
        return null;
    }

    /** Where an inline cell edit PATCHes (§3.5). Null ⇒ cells are read-only. */
    protected function editableUrl(): ?string
    {
        return null;
    }

    /** @return array{0: string, 1: string}|null `[column, 'asc'|'desc']` */
    protected function defaultSort(): ?array
    {
        return null;
    }

    protected function perPage(): ?int
    {
        return null;
    }

    /** A search box in the page header over the searchable text columns (§3.9). */
    protected function quickSearch(): bool
    {
        return false;
    }

    /** Offer "All" in the rows-per-page select, capped at this many rows (§3.8). Null ⇒ not offered. */
    protected function showAllLimit(): ?int
    {
        return null;
    }

    /** Offer the cards view alongside the rows (§3.4). */
    protected function enableCards(): bool
    {
        return false;
    }

    /** Last word before the table is returned. */
    protected function finish(DynamicTable $table): DynamicTable
    {
        return $table;
    }

    /**
     * {@see dataUrl()}, readable from outside.
     *
     * Exists for {@see ResourcePages}, which builds the §10 descriptor and so
     * needs the rows endpoint that only this class knows. The hook itself stays
     * `protected` — it is an implementation detail of the subclass, not
     * something a caller should be setting.
     */
    public function rowsUrl(): ?string
    {
        return $this->dataUrl();
    }

    /** {@see dataKey()}, readable from outside — same reason as {@see rowsUrl()}. */
    public function rowsKey(): ?string
    {
        return $this->dataKey();
    }

    // ------------------------------------------------------------------
    // Assembly
    // ------------------------------------------------------------------

    final public function build(): DynamicTable
    {
        $table = DynamicTable::make()->addMany($this->columns());

        // `createUrl()` is checked rather than passed through, because
        // DynamicTable::createUrl(null) and never calling it are not the same
        // thing everywhere downstream — and a null URL with a non-null label is a
        // button that goes nowhere.
        if ($url = $this->createUrl())
        {
            $table->createUrl($url, $this->createLabel());
        }

        if ($url = $this->exportUrl())
        {
            $table->exportUrl($url);
        }

        if ($url = $this->editableUrl())
        {
            $table->editableUrl($url);
        }

        if ($sort = $this->defaultSort())
        {
            $table->defaultSort($sort[0], $sort[1] ?? 'asc');
        }

        if ($perPage = $this->perPage())
        {
            $table->perPage($perPage);
        }

        if ($limit = $this->showAllLimit())
        {
            $table->allowShowAll($limit);
        }

        if ($this->quickSearch())
        {
            $table->quickSearch();
        }

        if ($this->enableCards())
        {
            $table->enableCards();
        }

        return $this->finish($table);
    }

    /**
     * The table as a §10 dynamic page, rows endpoint included.
     *
     * @param bool $cards open it in the cards view rather than as rows (§3.4)
     */
    final public function page(bool $cards = false): DynamicPage
    {
        $dataUrl = $this->dataUrl();

        if ($dataUrl === null)
        {
            // A dynamic page with no rows endpoint renders an empty table and no
            // error, which is a long way to debug from. Fail at the source.
            throw new \LogicException(static::class . '::dataUrl() must return the index endpoint to build a dynamic page.');
        }

        return $cards
            ? DynamicPage::cards($this->build(), $dataUrl, $this->dataKey())
            : DynamicPage::table($this->build(), $dataUrl, $this->dataKey());
    }
}
