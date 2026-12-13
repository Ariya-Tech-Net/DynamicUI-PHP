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

    /**
     * @param array<int, array> $columns      column definition arrays (from TableColumn::toArray)
     * @param int|null          $showAllLimit the table's "All" cap ({@see DynamicTable::allowShowAll()});
     *                                        null ⇒ `per_page: 0` is not accepted
     */
    public function __construct(private array $columns, private ?int $showAllLimit = null, private bool $quickSearch = false)
    {
    }

    public static function for(DynamicTable $table): self
    {
        return new self($table->columnDefinitions(), $table->showAllLimit, $table->quickSearch);
    }

    /** Column types a free-text search can meaningfully LIKE against (§3.9). */
    private const SEARCH_TYPES = ['string', 'text', 'email', 'url', 'phone', 'textAria', 'textEditor'];

    /** @return array<int, string> search_keys the quick search runs over */
    private function quickSearchColumns(): array
    {
        return collect($this->columns)
            ->filter(function ($column)
            {
                // `type` is still the DynamicInputTypes ENUM here — it only becomes
                // the string "string" once the definition is JSON-encoded.
                $type = $column['type'] ?? 'string';
                $type = $type instanceof \BackedEnum ? $type->value : $type;

                return ($column['searchable'] ?? false)
                    && in_array($type, self::SEARCH_TYPES, true)
                    && !empty($column['search_key']);
            })
            ->pluck('search_key')
            ->unique()
            ->values()
            ->all();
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
        // 0 means "All" (§3.8) — accepted only from a table that opted in, so an
        // ordinary index keeps rejecting it exactly as before.
        $rules['per_page'] = ['sometimes', 'nullable', 'integer', $this->showAllLimit ? 'min:0' : 'min:1'];
        $rules['current_page'] = ['sometimes', 'nullable', 'integer', 'min:1'];
        $rules['search'] = ['sometimes', 'nullable', 'string', 'max:100'];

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
        $perPage = (int) ($filters['per_page'] ?? 20);

        // `0` is "All" (§3.8): the table's cap becomes the page size, so a table
        // under the cap comes back as one page and a bigger one keeps paging at the
        // cap. Anything else below 1 — `0` from a table that did not opt in, a
        // caller that skipped validation — is the default page, never `paginate(0)`,
        // which Laravel would quietly turn into the MODEL's per-page instead.
        if ($perPage < 1)
        {
            $perPage = $perPage === 0 && $this->showAllLimit ? $this->showAllLimit : 20;
        }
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

            // Text matching is case-INSENSITIVE on every database — see lowered().
            if (strtoupper($operator) === 'LIKE')
            {
                $query->whereRaw(self::lowered($query, $column) . ' LIKE ?', [mb_strtolower($searchValue)]);
                continue;
            }

            $query->where($column, $operator, $searchValue);
        }

        // Quick search (§3.9): one term, OR-ed across the searchable text columns, in
        // its OWN where-group so it ANDs with the column filters above instead of
        // OR-ing past them. Only for a table that opted in — anywhere else `search`
        // is ignored, never half-applied. LIKE's own wildcards are escaped, so a
        // literal "50%" searches for "50%" rather than "50 followed by anything".
        // The escape character is `!` with an explicit ESCAPE clause, not the
        // backslash: SQLite has NO default LIKE escape, and `ESCAPE '\'` has to be
        // quoted differently for MySQL and SQLite — `!` reads the same everywhere.
        $search = is_string($filters['search'] ?? null) ? trim($filters['search']) : '';
        $searchColumns = $this->quickSearch ? $this->quickSearchColumns() : [];

        if ($search !== '' && $searchColumns)
        {
            $term = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower(mb_substr($search, 0, 100))) . '%';
            $idMatch = self::idMatch($query, $search);
            $query->where(function (Builder $group) use ($searchColumns, $term, $idMatch)
            {
                foreach ($searchColumns as $column)
                {
                    $group->orWhereRaw(self::lowered($group, $column) . " LIKE ? ESCAPE '!'", [$term]);
                }

                // The record's own id too: an admin pastes the id out of an address bar
                // or a log and expects the row. A UUID matches any piece of 8+ hex
                // characters ANYWHERE in it — Laravel's ordered UUIDs start with a
                // timestamp, so rows made together share their first block and only the
                // tail tells them apart. A number matches exactly.
                if ($idMatch)
                {
                    $group->orWhere(...$idMatch);
                }
            });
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
     * `[column, operator, value]` matching the model's primary key against a quick-search
     * term that looks like an id, or null. Only on an Eloquent builder (there is a model
     * to ask for its key) and only for a term shaped like that key type, so an ordinary
     * word never turns into a key comparison.
     */
    private static function idMatch($query, string $search): ?array
    {
        if (!$query instanceof Builder)
        {
            return null;
        }

        $model = $query->getModel();
        $key = $model->getQualifiedKeyName();

        if ($model->getKeyType() === 'string' && preg_match('/^[0-9a-f-]{8,36}$/i', $search) && preg_match_all('/[0-9a-f]/i', $search) >= 8)
        {
            return [$key, 'like', '%' . strtolower($search) . '%'];
        }

        if ($model->getKeyType() !== 'string' && ctype_digit($search) && strlen($search) <= 18)
        {
            return [$key, '=', (int) $search];
        }

        return null;
    }

    /**
     * The column, lower-cased, for a case-insensitive LIKE against a lower-cased term.
     *
     * A bare LIKE is NOT case-insensitive everywhere: MySQL compares a JSON column
     * (every `*_translations` field) as binary, so "hello" missed "Hello World", and
     * PostgreSQL's LIKE is case-sensitive outright. Lowering both sides answers the
     * same on all of them. PostgreSQL has no lower(json), hence the ::text cast;
     * MySQL and SQLite take the column as it is. The name is quoted by the grammar,
     * never pasted.
     */
    private static function lowered(Builder|\Illuminate\Database\Query\Builder $query, string $column): string
    {
        $base = $query instanceof Builder ? $query->getQuery() : $query;
        $wrapped = $base->getGrammar()->wrap($column);

        return $base->getConnection()->getDriverName() === 'pgsql'
            ? "LOWER(CAST({$wrapped} AS TEXT))"
            : "LOWER({$wrapped})";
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
