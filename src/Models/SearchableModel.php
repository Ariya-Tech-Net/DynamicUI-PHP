<?php

namespace AriyaTech\DynamicUI\Models;

use AriyaTech\DynamicUI\Models\Table\DynamicTable;
use AriyaTech\DynamicUI\Models\Table\TableExporter;
use AriyaTech\DynamicUI\Models\Table\TableFilter;
use AriyaTech\DynamicUI\Models\Tree\DynamicTree;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use LogicException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Base model for any resource that powers a dynamic index table.
 *
 * A concrete model declares its table once via {@see table()}; this class then
 * derives the filter-request validation rules and applies search/sort/paginate
 * to a query — all delegated to {@see TableFilter}, so the model stays declarative.
 */
abstract class SearchableModel extends Model {
    const NAME = 'name';
    const TYPE = 'type';

    const EQUAL = 'equals';
    const CONTAINS = 'contains';
    const STARTS_WITH = 'starts_with';
    const ENDS_WITH = 'ends_with';
    const HigherOrEqualThan = 'higher_or_equal_than';
    const LowerOrEqualThan = 'lower_or_equal_than';

    const ALLOWED_SEARCHES = [
        self::EQUAL             => self::EQUAL,
        self::CONTAINS          => self::CONTAINS,
        self::STARTS_WITH       => self::STARTS_WITH,
        self::ENDS_WITH         => self::ENDS_WITH,
        self::HigherOrEqualThan => self::HigherOrEqualThan,
        self::LowerOrEqualThan  => self::LowerOrEqualThan,
    ];

    /**
     * Declare the index table (columns + presentation metadata).
     *
     * Implement in each model, e.g.:
     *
     *   return DynamicTable::make()
     *       ->add(TableColumn::text('name'))
     *       ->add(TableColumn::number('price'))
     *       ->add(TableColumn::actions());
     */
    public abstract static function table(string $guard = 'admin'): DynamicTable;

    /**
     * Declare a hierarchical (tree) view of this resource — categories, menus, …
     *
     * CONCRETE on purpose, returning null: making it abstract would break every
     * existing model the moment this package is upgraded. Only models that actually
     * have a hierarchy override it.
     *
     *   public static function tree(string $guard = 'admin'): ?DynamicTree
     *   {
     *       return DynamicTree::make()
     *           ->add(TableColumn::text('name'))
     *           ->add(TableColumn::actions('actions'))
     *           ->parentKey('parent_id')
     *           ->reorderable(route('admin.categories.move'), 'position');
     *   }
     */
    public static function tree(string $guard = 'admin'): ?DynamicTree
    {
        return null;
    }

    /**
     * The JsonResource used to render an index row, e.g. CategoryResource::class.
     *
     * Override it in any model that exposes an export so the export reuses the
     * EXACT same row shape as the `index` endpoint: each table column reads its
     * cell by `display_key`, and those keys (translated labels, relation fields,
     * formatted numbers) only exist on the resource output — not on the raw
     * model. Returning null exports the raw models (legacy behaviour).
     *
     * @return class-string<JsonResource>|null
     */
    public static function indexResource(): ?string
    {
        return null;
    }

    /** Validation rules for an incoming filter/sort/paginate request. */
    public static function getFilterRequestRules(): array
    {
        // Filters may arrive as a JSON string; decode it onto the request so the
        // controller's request()->validate() validates the array form.
        $filters = request()->input('filters');
        if (is_string($filters))
        {
            $filters = json_decode($filters, true) ?: [];
            request()->merge(['filters' => $filters]);
        }

        return TableFilter::for(static::table())->validationRules((array) ($filters ?? []));
    }

    /** Apply request filters, sorting and pagination to a query. */
    public static function prepareDBQuery(Builder $query, array $filters, bool $doPaginate = true): LengthAwarePaginator|Collection
    {
        return TableFilter::for(static::table())->apply($query, $filters, $doPaginate);
    }

    // ---------------------------------------------------------------------
    // Tree view
    // ---------------------------------------------------------------------

    /** The declared tree, or a 500 if the model never declared one. */
    protected static function requireTree(): DynamicTree
    {
        $tree = static::tree();
        if (!$tree)
        {
            throw new LogicException(static::class . ' has no tree(): override it to return a DynamicTree.');
        }

        return $tree;
    }

    /** Validation rules for a tree request. Same contract as the table's, minus paging. */
    public static function getTreeFilterRequestRules(): array
    {
        $filters = request()->input('filters');
        if (is_string($filters))
        {
            $filters = json_decode($filters, true) ?: [];
            request()->merge(['filters' => $filters]);
        }

        return (new TableFilter(static::requireTree()->columnDefinitions()))
            ->validationRules((array) ($filters ?? []));
    }

    /**
     * Fetch the tree's rows: filtered and sorted like the table, but NEVER paginated.
     *
     * The frontend nests these flat rows by their parent key, so it needs the whole
     * set — a paginated tree would silently drop children whose parent sits on
     * another page (they'd be re-rooted, and the hierarchy would be a lie).
     */
    public static function prepareTreeQuery(Builder $query, array $filters = []): Collection
    {
        return (new TableFilter(static::requireTree()->columnDefinitions()))
            ->apply($query, $filters, false);
    }

    /** Validation rules for the move payload a reorderable tree POSTs. */
    public static function getTreeMoveRequestRules(): array
    {
        $table = (new static())->getTable();

        return [
            'id'        => ['required', "exists:{$table},id"],
            'parent_id' => ['present', 'nullable', "exists:{$table},id"],
            'position'  => ['required', 'integer', 'min:0'],
        ];
    }

    /**
     * Apply the `{ id, parent_id, position }` payload a reorderable tree POSTs to
     * its `reorderUrl`: re-parent the node and resequence its new siblings.
     *
     * Guards the cycle server-side. The frontend already refuses to drop a node into
     * its own subtree, but this endpoint is reachable without the UI — and a node
     * made its own ancestor detaches that whole branch from every root, so the
     * subtree simply vanishes from the tree with no error anywhere.
     *
     * Resequencing is a whole-sibling-list rewrite inside a transaction rather than
     * a clever +1/-1 shift: it is O(siblings), it self-heals gaps and duplicate
     * positions left by earlier writes, and it cannot interleave with a concurrent
     * move to produce two nodes at the same index.
     */
    public static function moveTreeNode(array $move): void
    {
        $tree = static::requireTree();

        $parentKey   = $tree->parentKey;
        $positionKey = $tree->positionKey;

        /** @var static $node */
        $node     = static::query()->findOrFail($move['id']);
        $parentId = $move['parent_id'] ?? null;
        $position = max(0, (int) ($move['position'] ?? 0));

        if ($parentId !== null && static::wouldCycle($node, $parentId, $parentKey))
        {
            throw new HttpException(422, 'Cannot move a node into its own descendant.');
        }

        DB::transaction(function () use ($node, $parentId, $position, $parentKey, $positionKey) {
            $node->{$parentKey} = $parentId;

            if (!$positionKey)
            {
                $node->save();
                return;
            }

            // Every sibling under the destination parent, EXCEPT the node itself —
            // which may or may not already be among them (a within-parent reorder).
            $siblings = static::query()
                ->when($parentId === null,
                    fn (Builder $q) => $q->whereNull($parentKey),
                    fn (Builder $q) => $q->where($parentKey, $parentId))
                ->whereKeyNot($node->getKey())
                ->orderBy($positionKey)
                ->orderBy($node->getKeyName())
                ->get()
                ->all();

            array_splice($siblings, min($position, count($siblings)), 0, [$node]);

            foreach ($siblings as $index => $sibling)
            {
                $sibling->{$parentKey} = $parentId;
                $sibling->{$positionKey} = $index;
                $sibling->save();
            }
        });
    }

    /** Is `$parentId` the node itself, or one of its descendants? */
    protected static function wouldCycle(self $node, mixed $parentId, string $parentKey): bool
    {
        if ((string) $parentId === (string) $node->getKey())
        {
            return true;
        }

        // Climb from the proposed parent to the root. If we meet the node on the way
        // up, the node is an ancestor of its own new parent — a cycle.
        $seen    = [];
        $current = static::query()->find($parentId);

        while ($current)
        {
            $currentKey = (string) $current->getKey();

            // Pre-existing cycle in the data: stop rather than loop forever.
            if (isset($seen[$currentKey]))
            {
                return true;
            }
            $seen[$currentKey] = true;

            if ($currentKey === (string) $node->getKey())
            {
                return true;
            }

            $next = $current->{$parentKey};
            $current = $next === null ? null : static::query()->find($next);
        }

        return false;
    }

    /**
     * Stream the table (filtered + sorted, NO pagination) as an `.xlsx` download.
     *
     * The rows are run through the model's {@see indexResource()} (or the
     * explicitly passed `$resource`) so the export sees the same shaped row the
     * `index` endpoint returns — letting every column's `display_key` resolve
     * against the resource output instead of the raw model. When no resource is
     * available the raw models are exported.
     *
     * @param Builder     $query    base query (e.g. with eager loads), filtered like the index
     * @param array       $filters  the validated filter/sort request payload
     * @param string|null $resource index JsonResource class; defaults to {@see indexResource()}
     */
    public static function exportTable(Builder $query, array $filters, string $filename = 'export.xlsx', ?string $resource = null): Response
    {
        $table = static::table();

        // Export every matching row — never paginate (this used to default to a
        // single page, so only the first 20 rows were exported).
        $rows = TableFilter::for($table)->apply($query, $filters, false);

        $resource ??= static::indexResource();
        if ($resource)
        {
            $rows = $resource::collection($rows)->resolve(request());
        }

        return TableExporter::download($table, $rows, $filename);
    }
}
