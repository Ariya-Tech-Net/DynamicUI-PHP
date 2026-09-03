<?php

namespace AriyaTech\DynamicUI\Models\Form\Inputs;

use AriyaTech\DynamicUI\enums\DynamicInputTypes;

/**
 * A hex colour picker.
 *
 *   ColorInput::make('brand_color', 'Brand colour')->value($product->brand_color)
 *   ColorInput::make('brand_color', 'Brand colour')->allowClear(false) // force a value
 *
 * `allowClear` defaults to true: the frontend shows a "Clear" control that submits
 * `null` instead of forcing a hex fallback, so a colour stays truly optional even
 * when picked once and later removed.
 */
class ColorInput extends DynamicInput {

    public bool $allowClear = true;

    public static function make(string $name, string $label): static
    {
        return parent::make($name, $label)->type(DynamicInputTypes::Color);
    }

    public function allowClear(bool $allowClear = true): static
    {
        $this->allowClear = $allowClear;

        return $this;
    }

    public function toArray(): array
    {
        return array_merge(parent::toArray(), [
            'allowClear' => $this->allowClear,
        ]);
    }

    /**
     * `allowClear` makes `null` a legitimate value regardless of `required` — a
     * required-but-clearable colour still needs to accept the clear button's
     * `null`, or the button would submit a value the field itself rejects.
     */
    public function validationRules(): array
    {
        return [
            $this->ruleKey() => array_filter([
                $this->allowClear || !$this->required ? 'nullable' : 'required',
                'string',
                'regex:/^#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/',
            ]),
        ];
    }
}
