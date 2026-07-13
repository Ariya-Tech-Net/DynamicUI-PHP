<?php

namespace AriyaTech\DynamicUI\Models\Form\Inputs;

use AriyaTech\DynamicUI\enums\DynamicInputTypes;
use Illuminate\Validation\Rule;

/**
 * A drag-sortable list. The user arranges the rows; the field submits the ORDER.
 *
 *   OrderableListInput::make('order', 'Category order')
 *       ->fromModels(Category::orderBy('position')->get(), label: 'name')
 *
 * Submitted payload — an array of `{ id, index }`, index 0-based:
 *
 *   "order": [ {"id": 7, "index": 0}, {"id": 3, "index": 1}, {"id": 9, "index": 2} ]
 *
 * The position is sent EXPLICITLY rather than implied by array order, because array
 * order is not a thing to bet a sort column on: it survives neither a PHP associative
 * array nor a queue round-trip reliably. Reading `$row['index']` always means what it
 * says.
 *
 * Persisting it is then a loop, and nothing more:
 *
 *   foreach ($request->validated()['order'] as $row) {
 *       Category::whereKey($row['id'])->update(['position' => $row['index']]);
 *   }
 */
class OrderableListInput extends DynamicInput {

    /** @var array<int, array{id: string|int, label: string, description?: string, image?: string}> */
    public array $items = [];

    public static function make(string $name, string $label): static
    {
        return parent::make($name, $label)->type(DynamicInputTypes::OrderableList);
    }

    /**
     * The rows to sort.
     *
     * @param iterable<array{id: string|int, label: string, description?: string, image?: string}> $items
     */
    public function items(iterable $items): static
    {
        $this->items = collect($items)->values()->all();

        return $this;
    }

    /**
     * Build the rows from models — the common case.
     *
     * The list order IS the models' order, so sort the query by your position column
     * and the list opens in its saved arrangement.
     *
     * @param iterable     $models
     * @param string       $label       attribute to show as the row's label
     * @param string|null  $description optional attribute for the second line
     * @param string|null  $image       optional attribute holding a thumbnail URL
     */
    public function fromModels(iterable $models, string $label = 'name', ?string $description = null, ?string $image = null): static
    {
        return $this->items(
            collect($models)->map(fn ($model) => array_filter([
                'id'          => $model->getKey(),
                'label'       => (string) data_get($model, $label),
                'description' => $description ? (string) data_get($model, $description) : null,
                'image'       => $image ? data_get($model, $image) : null,
            ], fn ($value) => $value !== null))->all(),
        );
    }

    public function toArray(): array
    {
        return array_merge(parent::toArray(), ['items' => $this->items]);
    }

    /**
     * One field, but the submitted value is a list of pairs — so the parent's
     * one-key-one-rule assumption doesn't hold and we emit the nested keys
     * ourselves (same reason MapInput overrides this).
     *
     * Ids are constrained to the items we actually offered: without `Rule::in`, a
     * client could post any id at all and a naive `update()` loop would happily
     * write a position onto a row it was never allowed to touch.
     */
    public function validationRules(): array
    {
        $key = $this->ruleKey();
        $ids = array_column($this->items, 'id');

        return [
            $key            => [$this->required ? 'required' : 'nullable', 'array'],
            "{$key}.*.id"    => ['required', $ids ? Rule::in($ids) : 'string'],
            "{$key}.*.index" => ['required', 'integer', 'min:0'],
        ];
    }
}
