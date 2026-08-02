<?php

namespace AriyaTech\DynamicUI\Models\Tree;

use AriyaTech\DynamicUI\Concerns\SerializesToJson;
use AriyaTech\DynamicUI\Models\Table\TableColumn;
use AriyaTech\DynamicUI\Support\DevMode;
use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * Describes a hierarchical index (categories, menus, org charts) — the tree
 * counterpart of {@see \AriyaTech\DynamicUI\Models\Table\DynamicTable}.
 *
 * The rows stay FLAT. The backend keeps returning exactly the row list the index
 * endpoint already returns, each row carrying a parent key; the frontend nests them.
 * That is a deliberate trade:
 *
 *   • no recursive JsonResource, no eager-load ladder, no recursive CTE;
 *   • the existing index endpoint, its Resource, its filters and its sorting all
 *     keep working — a tree is a rendering choice, not a new data pipeline;
 *   • but the WHOLE tree is loaded at once, so serve it unpaginated
 *     (`prepareTreeQuery()` does exactly that) and don't reach for this at 100k nodes.
 *
 * Nodes render their columns with the same `display_type` dispatch a table row uses,
 * so a node can carry badges, links, booleans and an actions column.
 *
 *   return DynamicTree::make()
 *       ->add(TableColumn::text('name'))
 *       ->add(TableColumn::badge('status')->badgeColors([...]))
 *       ->add(TableColumn::actions('actions'))
 *       ->parentKey('parent_id')
 *       ->expandDepth(1)
 *       ->reorderable(route('admin.categories.move'), 'position');
 */
class DynamicTree implements Arrayable, JsonSerializable {

    use SerializesToJson;

    /** @var TableColumn[] */
    public array $columns = [];

    public string  $idKey = 'id';
    public string  $parentKey = 'parent_id';
    public ?string $positionKey = null;

    /** How many levels start open. 0 = all collapsed, -1 = expand everything. */
    public int  $defaultExpandDepth = 1;
    public bool $searchable = true;
    public bool $reorderable = false;

    public ?string $reorderUrl = null;
    public ?string $createUrl = null;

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

    /** The row key holding each node's own id. */
    public function idKey(string $key): self
    {
        $this->idKey = $key;
        return $this;
    }

    /** The row key holding the parent's id. Null/absent on a row ⇒ a root node. */
    public function parentKey(string $key): self
    {
        $this->parentKey = $key;
        return $this;
    }

    /** How many levels start expanded. 0 = all collapsed, -1 = expand everything. */
    public function expandDepth(int $depth): self
    {
        $this->defaultExpandDepth = $depth;
        return $this;
    }

    /** Show (or hide) the tree's client-side search box. */
    public function searchable(bool $searchable = true): self
    {
        $this->searchable = $searchable;
        return $this;
    }

    /**
     * Allow drag to re-order siblings and re-parent nodes.
     *
     * With a `$url`, the frontend POSTs the move there itself —
     * `{ id, parent_id, position }` — so drag-and-drop works with no extra host
     * wiring (see SearchableModel::moveTreeNode(), which applies exactly that
     * payload). Without one, the tree emits a `move` event and the host persists it.
     *
     * `$positionKey` is the column holding the sibling order. Omit it and a move
     * only ever changes the parent — siblings keep whatever order the query returns.
     */
    public function reorderable(?string $url = null, ?string $positionKey = 'position'): self
    {
        $this->reorderable = true;
        $this->reorderUrl = $url;
        $this->positionKey = $positionKey;
        return $this;
    }

    /** Link template for an "add child" action; `:id` is the parent node's id. */
    public function createUrl(?string $url): self
    {
        $this->createUrl = $url;
        return $this;
    }

    /** @return TableColumn[] */
    public function columnObjects(): array
    {
        return $this->columns;
    }

    /**
     * Column definitions as plain arrays — the shape both the frontend and the
     * filter/query layer consume. This is what lets a tree reuse TableFilter
     * verbatim: it only ever needs the column definitions, not a DynamicTable.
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
            'columns'            => $this->columnDefinitions(),
            'idKey'              => $this->idKey,
            'parentKey'          => $this->parentKey,
            'positionKey'        => $this->positionKey,
            'defaultExpandDepth' => $this->defaultExpandDepth,
            'searchable'         => $this->searchable,
            'reorderable'        => $this->reorderable,
            'reorderUrl'         => $this->reorderUrl,
            'createUrl'          => $this->createUrl,
        ];
    }
}
