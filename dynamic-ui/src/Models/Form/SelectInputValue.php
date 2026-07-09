<?php

namespace AriyaTech\DynamicUI\Models\Form;

class SelectInputValue {

    public string $value;
    public string $text;
    public ?array $value_translations;
    public ?string $selectedValue;

    public function __construct(string $value, string $text, ?array $value_translations = [], ?string $selectedValue = null)
    {
        $this->text = $text;
        $this->value = $value;
        $this->value_translations = $value_translations;
        $this->selectedValue = $selectedValue;
    }

    public function toArray(): array
    {
        return array_filter([
            'text'               => $this->text,
            'value'              => $this->value,
            'value_translations' => $this->value_translations,
            'is_selected'        => $this->selectedValue == $this->value,
        ]);
    }
}