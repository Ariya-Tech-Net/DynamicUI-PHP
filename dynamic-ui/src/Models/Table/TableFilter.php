<?php

namespace AriyaTech\DynamicUI\Models\Table;

use AriyaTech\DynamicUI\enums\DynamicInputTypes;
use AriyaTech\DynamicUI\Models\SearchableModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * Turns a {@see DynamicTable}'s column definitions plus an incoming request
 * payload into (a) validation rules for the filter request and (b) an applied,
 * sorted, paginated query.
 *
 * This is the search/sort/paginate engine that used to live inline in
 * {@see SearchableModel}; it is extracted here so the model stays thin and the
 * behaviour is reusable and testable on its own.
 */
class TableFilter {

    /** @param array<int, array> $columns column definition arrays (from TableColumn::toArray) */
    public function __construct(private array $columns)
    {
    }

    public static function for(DynamicTable $table): self
    {
        return new self($table->columnDefinitions());
    }

    /**
     * Validation rules for an incoming filter request (filters, sorting, paging).
     *
     * Pure: the caller passes the filter rows the client sent (already decoded
     * from a possible JSON string) so this method has no dependency on the
     * global request and is unit-testable.
     *
     * @param array<int, array|object> $requestedFilters
     */
    public function validationRules(array $requestedFilters = []): array
    {
        $rules = ['filters' => ['nullable', 'array']];

        foreach ($requestedFilters as $key => $filter)
        {
            $filter = (array) $filter;
            $definition = collect($this->columns)->firstWhere('search_key', $filter['column'] ?? null);

            if (!$definition)
            {
                $rules["filters.$key.column"] = ['in:']; // unknown column → reject the row
                continue;
            }

            $rules["filters.$key.column"] = ['in:' . $definition['search_key']];
            $rules["filters.$key.method"] = ['in:' . implode(',', $definition['allowedSearchMethods'])];
            $rules["filters.$key.value"] = $this->valueRules($definition);
        }

        $sortableColumns = collect($this->columns)
            ->filter(fn ($column) => $column['sortable'])
            ->pluck('search_key')
            ->unique()
            ->values()
            ->all();

        $rules['sort_column'] = ['sometimes', 'nullable', 'string', Rule::in($sortableColumns)];
        $rules['sort_direction'] = ['sometimes', 'nullable', 'string', 'in:asc,desc'];
        $rules['per_page'] = ['sometimes', 'nullable', 'integer', 'min:1'];
        $rules['current_page'] = ['sometimes', 'nullable', 'integer', 'min:1'];

        return $rules;
    }

    /**
     * Rules for one filter's `value`, derived from the column type. Select values
     * are additionally constrained to the column's allowed option set.
     */
    private function valueRules(array $definition): array
    {
        $rules = ['nullable', $this->ruleForType($definition['type'] ?? null)];

        if (($definition['type'] ?? null) === DynamicInputTypes::Select && isset($definition['allowed_values']))
        {
            $allowed = $definition['allowed_values'];
            if ($allowed->type === 'static')
            {
                $rules[] = Rule::in(collect($allowed->options)->pluck('value')->all());
            }
            elseif ($allowed->type === 'table')
            {
                [$table, $column] = $this->parseTableReference($allowed->options);
                if ($table)
                {
                    $rules[] = Rule::exists($table, $column);
                }
            }
        }

        return $rules;
    }

    private function ruleForType(?DynamicInputTypes $type): string
    {
        return match ($type) {
            DynamicInputTypes::Number   => 'numeric',
            DynamicInputTypes::Boolean  => 'boolean',
            DynamicInputTypes::Date,
            DynamicInputTypes::DateTime => 'date',
            default                     => 'string',
        };
    }

    /** Parse an AllowedValuesSelectInput "table,column" hint into [table, column]. */
    private function parseTableReference($options): array
    {
        if (!is_string($options) || $options === '')
        {
            return [null, 'id'];
        }
        $parts = explode(',', $options);
        return [$parts[0] ?: null, $parts[1] ?? 'id'];
    }

    /**
     * Apply the request filters, sorting and pagination to the given query.
     */
    public function apply(Builder $query, array $filters, bool $paginate = true): LengthAwarePaginator|Collection
    {
        $sortColumn = $filters['sort_column'] ?? 'id';
        $sortDirection = $filters['sort_direction'] ?? 'asc';
        $perPage = $filters['per_page'] ?? 20;
        $filtersArray = $filters['filters'] ?? [];

        $allowedColumns = collect($this->columns)->pluck('search_key')->toArray();

        foreach ($filtersArray as $filter)
        {
            $filter = (array) $filter;
            if (!$filter['column'] || !in_array($filter['column'], $allowedColumns))
            {
                continue;
            }

            $column = $filter['column'];
            $method = $filter['method'] ?? SearchableModel::EQUAL;
            $value = $filter['value'] ?? null;

            // Skip empty values so we never add a meaningless where clause.
            if (is_null($value) || $value === '')
            {
                continue;
            }

            [$operator, $searchValue] = $this->operatorAndValue($method, $value);

            if ($operator === 'like' && !str_contains($searchValue, '%'))
            {
                $searchValue = "%{$searchValue}%";
            }

            $query->where($column, $operator, $searchValue);
        }

        if (!in_array($sortColumn, $allowedColumns))
        {
            $sortColumn = 'id'; // default fallback
        }

        $query->orderBy($sortColumn, $sortDirection);

        return $paginate
            ? $query->paginate($perPage, pageName: 'current_page')
            : $query->get();
    }

    /**
     * Map a search method + keyword to a SQL operator and formatted value.
     */
    private function operatorAndValue(string $searchMethod, string $keyword): array
    {
        return match ($searchMethod)
        {
            SearchableModel::CONTAINS         => ['LIKE', "%{$keyword}%"],
            SearchableModel::STARTS_WITH      => ['LIKE', "{$keyword}%"],
            SearchableModel::ENDS_WITH        => ['LIKE', "%{$keyword}"],
            SearchableModel::HigherOrEqualThan => ['>=', "{$keyword}"],
            SearchableModel::LowerOrEqualThan  => ['<=', "{$keyword}"],
            default                           => ['=', $keyword],
        };
    }
}
