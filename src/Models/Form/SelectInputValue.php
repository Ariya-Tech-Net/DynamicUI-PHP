<?php

namespace AriyaTech\DynamicUI\Models\Form;

class SelectInputValue {

    public string $value;
    public string $text;
    public ?array $value_translations;
    public ?string $selectedValue;
    /** One line under the option's name — shown by a select rendered as cards (§2.2). */
    public ?string $description;

    public function __construct(string $value, string $text, ?array $value_translations = [], ?string $selectedValue = null, ?string $description = null)
    {
        $this->text = $text;
        $this->value = $value;
        $this->value_translations = $value_translations;
        $this->selectedValue = $selectedValue;
        $this->description = $description;
    }

    /**
     * Filtered on `!== null`, NOT on falsiness.
     *
     * `array_filter()` with no callback drops every falsy value, and an option's two
     * load-bearing fields are exactly the ones that are commonly falsy: a status option
     * valued `"0"` shipped with no `value` at all, and an option LABELLED "0" (a
     * quantity, a floor, a rating) shipped with no `text`. Both are well-formed JSON
     * with the data quietly missing — nothing raises, the dropdown just renders wrong.
     *
     * The two keys that should still vanish when empty say so explicitly:
     * `value_translations` because an empty map means "none", and `is_selected` because
     * nothing reads it (the frontend decides selection by `value === selectedValue`,
     * §2.2) and a `false` on every option of every select is payload with no reader.
     */
    public function toArray(): array
    {
        return array_filter([
            'text'               => $this->text,
            'value'              => $this->value,
            'value_translations' => $this->value_translations ?: null,
            'is_selected'        => ($this->selectedValue == $this->value) ?: null,
            'description'        => $this->description ?: null,
        ], fn ($v) => $v !== null);
    }
}