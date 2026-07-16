<?php

namespace AriyaTech\DynamicUI\Models\Form\Inputs;

use AriyaTech\DynamicUI\enums\DynamicInputTypes;

/**
 * A list of single values — the classic `features[]` / `names[]` field. Submits a plain
 * ARRAY of scalars:
 *
 *   { "features": ["Fast delivery", "Cold storage", "24/7 support"] }
 *
 *   DynamicInput::list('features', __('Features'))->value($product->features);
 *   DynamicInput::list('prices', __('Prices'))->itemType(DynamicInputTypes::Number);
 *   DynamicInput::list('notes', __('Notes'))->itemType(DynamicInputTypes::TextAria)->maxItems(5);
 *
 * Not the same as {@see TagsInput}, which it superficially resembles. Tags are chips for
 * short free-text keywords typed inline (Enter/comma to commit) and they dedupe. A list
 * is a column of real input boxes — one per row — so each item can be a sentence, can be
 * edited in place afterwards, and duplicates are allowed. Keywords ⇒ tags; content ⇒ list.
 *
 * Order is data (a features list reads top-to-bottom), so the array is submitted in the
 * order shown and the rows carry move up/down controls.
 *
 * Cast it on the model — the column is JSON:
 *
 *   protected $casts = ['features' => 'array'];
 */
class ListInput extends DynamicInput {

    /** The row control. String (default), Number, Email, Url or TextAria. */
    public DynamicInputTypes $itemType = DynamicInputTypes::String;

    /** Cap on the number of rows. Null ⇒ unlimited. */
    public ?int $maxItems = null;

    /** Rows that must be filled in. */
    public int $minItems = 0;

    /** Max characters per row. */
    public int $maxLength = 255;

    /** Text on the add button; null ⇒ the frontend's translated default. */
    public ?string $addLabel = null;

    public static function make(string $name, string $label): static
    {
        return parent::make($name, $label)->type(DynamicInputTypes::ListField);
    }

    public function itemType(DynamicInputTypes $type): static
    {
        $this->itemType = $type;

        return $this;
    }

    public function maxItems(?int $max): static
    {
        $this->maxItems = $max;

        return $this;
    }

    public function minItems(int $min): static
    {
        $this->minItems = $min;

        return $this;
    }

    public function maxLength(int $maxLength): static
    {
        $this->maxLength = $maxLength;

        return $this;
    }

    public function addLabel(string $label): static
    {
        $this->addLabel = $label;

        return $this;
    }

    public function toArray(): array
    {
        return array_merge(parent::toArray(), array_filter([
            'itemType'  => $this->itemType->value,
            'maxItems'  => $this->maxItems,
            'minItems'  => $this->minItems ?: null,
            'maxLength' => $this->maxLength,
            'addLabel'  => $this->addLabel,
        ], fn ($v) => $v !== null));
    }

    /**
     * The field is an array, so the parent's one-key-one-rule assumption doesn't hold and
     * the element rules are emitted separately.
     *
     * `maxLength` is enforced PER ELEMENT on purpose. The widget caps what a user can type
     * into a row, but the value is an array in the request body — with no element rule a
     * client posts one 10MB string and it lands in the column. Same reasoning for
     * `maxItems`: the add button stops at the cap; `curl` does not.
     */
    public function validationRules(): array
    {
        $key = $this->ruleKey();

        $itemRule = match ($this->itemType)
        {
            DynamicInputTypes::Number => 'numeric',
            DynamicInputTypes::Email  => 'email',
            DynamicInputTypes::Url    => 'url',
            default                   => 'string',
        };

        $element = [$itemRule];
        if ($this->itemType !== DynamicInputTypes::Number)
        {
            $element[] = "max:{$this->maxLength}";
        }

        return [
            $key => array_filter([
                $this->required ? 'required' : 'nullable',
                'array',
                $this->minItems ? "min:{$this->minItems}" : null,
                $this->maxItems ? "max:{$this->maxItems}" : null,
            ]),
            "{$key}.*" => $element,
        ];
    }
}
