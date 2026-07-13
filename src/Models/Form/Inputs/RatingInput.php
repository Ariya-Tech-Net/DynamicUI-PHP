<?php

namespace AriyaTech\DynamicUI\Models\Form\Inputs;

use AriyaTech\DynamicUI\enums\DynamicInputTypes;

/**
 * A star rating. Submits a plain number, so the column behind it is just an int
 * (or a decimal, with `->allowHalf()`).
 *
 *   RatingInput::make('score', 'Rating')->value($review->score)     // 1..5
 *   RatingInput::make('score', 'Rating')->max(10)->allowHalf()      // 0.5..10
 *
 * Show it back read-only with ShowField::rating().
 */
class RatingInput extends DynamicInput {

    /** How many stars. */
    public int $max = 5;

    /** Allow half-stars (4.5). Off ⇒ whole stars only, and the value must be an integer. */
    public bool $allowHalf = false;

    public static function make(string $name, string $label): static
    {
        return parent::make($name, $label)->type(DynamicInputTypes::Rating);
    }

    public function max(int $max): static
    {
        $this->max = max(1, $max);

        return $this;
    }

    public function allowHalf(bool $allowHalf = true): static
    {
        $this->allowHalf = $allowHalf;

        return $this;
    }

    public function toArray(): array
    {
        return array_merge(parent::toArray(), [
            'max'       => $this->max,
            'allowHalf' => $this->allowHalf,
        ]);
    }

    /**
     * Bound to `max` on BOTH ends. A rating is one of the easiest fields to leave
     * un-bounded — the widget only ever offers 1..max, so it looks safe — but the
     * value is just a number in the request body and nothing stops a client posting
     * 999, which then renders as 999 stars everywhere it is shown.
     */
    public function validationRules(): array
    {
        return [
            $this->ruleKey() => array_filter([
                $this->required ? 'required' : 'nullable',
                'numeric',
                $this->allowHalf ? null : 'integer',
                'min:0',
                "max:{$this->max}",
            ]),
        ];
    }
}
