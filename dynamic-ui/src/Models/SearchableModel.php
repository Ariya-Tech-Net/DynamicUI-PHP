<?php

namespace AriyaTech\DynamicUI\Models;

use AriyaTech\DynamicUI\Models\Table\DynamicTable;
use AriyaTech\DynamicUI\Models\Table\TableExporter;
use AriyaTech\DynamicUI\Models\Table\TableFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\Response;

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
