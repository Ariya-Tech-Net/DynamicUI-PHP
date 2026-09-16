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

    public function toArray(): array
    {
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
