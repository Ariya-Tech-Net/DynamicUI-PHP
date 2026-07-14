<?php

namespace AriyaTech\DynamicUI\Models\Form\Inputs;

use AriyaTech\DynamicUI\enums\DynamicInputTypes;

/**
 * A slider. Submits a plain number — the same value a `number` input would submit,
 * just with a nicer way to pick it.
 *
 *   RangeInput::make('discount', 'Discount %')->bounds(0, 100)->step(5)->unit('%')
 *   RangeInput::make('weight', 'Weight')->bounds(0.5, 20)->step(0.5)->unit('kg')
 *
 * Use it when the bounds are meaningful and the exact digit is not — a percentage,
 * a radius, a priority. When the user needs to type an exact figure, keep `number`.
 */
class RangeInput extends DynamicInput {

    public float $min = 0;
    public float $max = 100;
    public float $stepSize = 1;

    /** Suffix shown beside the value ("%", "kg", "km"). Display only. */
    public ?string $unit = null;

    public static function make(string $name, string $label): static
    {
        return parent::make($name, $label)->type(DynamicInputTypes::Range);
    }

    /**
     * The slider's bounds.
     *
     * Named `bounds()`, not `range()`: PHP forbids an instance method and an inherited
     * STATIC method sharing a name, and `DynamicInput::range()` is the factory that
     * makes every input type reachable from one place. The factory wins the name.
     */
    public function bounds(float $min, float $max): static
    {
        $this->min = $min;
        $this->max = $max;

        return $this;
    }

    /** Named `step()` on the frontend; `stepSize` here so it can't collide with a base setter. */
    public function step(float $step): static
    {
        $this->stepSize = $step > 0 ? $step : 1;

        return $this;
    }

    public function unit(?string $unit): static
    {
        $this->unit = $unit;

        return $this;
    }

    public function toArray(): array
    {
        return array_merge(parent::toArray(), array_filter([
            'min'  => $this->min,
            'max'  => $this->max,
            'step' => $this->stepSize,
            'unit' => $this->unit,
        ], fn ($value) => $value !== null));
    }

    /**
     * Bounded on both ends. The slider can only ever produce a value inside
     * [min, max], which makes it feel self-validating — but it submits a bare number
     * and a client is free to post anything at all, so the bounds have to exist
     * server-side too or they aren't bounds.
     */
    public function validationRules(): array
    {
        return [
            $this->ruleKey() => [
                $this->required ? 'required' : 'nullable',
                'numeric',
                "min:{$this->min}",
                "max:{$this->max}",
            ],
        ];
    }
}
