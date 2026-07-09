<?php

namespace AriyaTech\DynamicUI\Models\Form\Inputs;

use AriyaTech\DynamicUI\Concerns\SerializesToJson;
use AriyaTech\DynamicUI\enums\DynamicInputTypes;
use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * A single dynamic form field.
 *
 * This is the base building block for every field the frontend renders. Select
 * style fields (with options / multiple selection) are represented by the
 * {@see SelectInput} subclass, so this class stays free of select specific
 * concerns and can be reused for any CRM style dynamic form.
 *
 * Build it with the named constructor or, more fluently, the type factories:
 *
 *   DynamicInput::text('first_name', 'First name')->value($user?->first_name)
 *   DynamicInput::number('price', 'Price')->optional()
 *   DynamicInput::boolean('is_active', 'Active')
 */
class DynamicInput implements Arrayable, JsonSerializable {

    use SerializesToJson;

    public function __construct(
        public string            $name,
        public string            $label,
        public ?string           $id = null,
        public DynamicInputTypes $type = DynamicInputTypes::String,
        public mixed             $value = null,
        public ?string           $placeholder = null,
        public ?bool             $required = true,
        public ?int              $colSpan = 1,
        public bool              $disabled = false,
    ) {
        $this->id = $id ?? $name;
    }

    /**
     * Serialize the field into the array shape consumed by the frontend.
     *
     * Falsy values are stripped so the payload only carries meaningful keys
     * (e.g. a non required field omits `required` instead of sending `false`).
     */
    public function toArray(): array
    {
        $data = [
            'id'          => $this->id,
            'name'        => $this->name,
            'label'       => $this->label,
            'type'        => $this->type,
            'value'       => $this->value,
            'placeholder' => $this->placeholder ?? $this->label,
            'required'    => $this->required,
            'colSpan'     => $this->colSpan,
        ];

        // Only advertise `disabled` when set, so most fields stay free of the key.
        if ($this->disabled)
        {
            $data['disabled'] = true;
        }

        return $data;
    }

    // ---------------------------------------------------------------------
    // Factory helpers — one per input type.
    // ---------------------------------------------------------------------

    public static function make(string $name, string $label): static
    {
        return new static(name: $name, label: $label);
    }

    public static function text(string $name, string $label): static
    {
        return static::make($name, $label)->type(DynamicInputTypes::String);
    }

    public static function textarea(string $name, string $label): static
    {
        return static::make($name, $label)->type(DynamicInputTypes::TextAria);
    }

    /**
     * A rich-text / WYSIWYG editor. The frontend renders a text editor (e.g.
     * TipTap/Quill) for `type: "textEditor"`; the submitted value is an HTML
     * string, so it validates as a string and is best shown back with the
     * {@see \AriyaTech\DynamicUI\Models\Show\ShowField} `html` render type.
     */
    public static function textEditor(string $name, string $label): static
    {
        return static::make($name, $label)->type(DynamicInputTypes::TextEditor);
    }

    public static function email(string $name, string $label): static
    {
        return static::make($name, $label)->type(DynamicInputTypes::Email);
    }

    public static function number(string $name, string $label): static
    {
        return static::make($name, $label)->type(DynamicInputTypes::Number);
    }

    public static function date(string $name, string $label): static
    {
        return static::make($name, $label)->type(DynamicInputTypes::Date);
    }
    public static function dateTime(string $name, string $label): static
    {
        return static::make($name, $label)->type(DynamicInputTypes::DateTime);
    }

    /** A clock-only field (HH:MM, no date) — renders an `<input type="time">`. */
    public static function time(string $name, string $label): static
    {
        return static::make($name, $label)->type(DynamicInputTypes::Time);
    }

    public static function boolean(string $name, string $label): static
    {
        return static::make($name, $label)->type(DynamicInputTypes::Boolean);
    }

    public static function color(string $name, string $label): static
    {
        return static::make($name, $label)->type(DynamicInputTypes::Color);
    }

    public static function file(string $name, string $label): static
    {
        return static::make($name, $label)->type(DynamicInputTypes::File);
    }

    /**
     * A hidden field — submitted with its value but never rendered (no label, no
     * widget). Use it to carry identifiers a row needs on submit (e.g. an
     * existing media/record id) instead of a visible, disabled input. Optional by
     * default, since a "new" row legitimately has no value yet.
     */
    public static function hidden(string $name, ?string $label = null): static
    {
        return static::make($name, $label ?? $name)->type(DynamicInputTypes::Hidden)->required(false);
    }

    // ---------------------------------------------------------------------
    // Fluent setters.
    // ---------------------------------------------------------------------

    public function type(DynamicInputTypes $type): static
    {
        $this->type = $type;
        return $this;
    }

    public function value(mixed $value): static
    {
        $this->value = $value;
        return $this;
    }

    public function placeholder(?string $placeholder): static
    {
        $this->placeholder = $placeholder;
        return $this;
    }

    public function required(bool $required = true): static
    {
        $this->required = $required;
        return $this;
    }

    public function optional(): static
    {
        $this->required = false;
        return $this;
    }

    /** Render the field read-only / non-editable (still submitted with its value). */
    public function disabled(bool $disabled = true): static
    {
        $this->disabled = $disabled;
        return $this;
    }

    public function colSpan(int $colSpan): static
    {
        $this->colSpan = $colSpan;
        return $this;
    }

    public function id(string $id): static
    {
        $this->id = $id;
        return $this;
    }

    // ---------------------------------------------------------------------
    // Validation rule derivation (so a form is one source of truth).
    // ---------------------------------------------------------------------

    /**
     * Laravel validation rules this field implies, keyed by its dot-notation
     * name. Merge these with any extra constraints (unique, min, regex, …) in a
     * FormRequest — see app/BaseClasses/README.md.
     *
     * @return array<string, array>
     */
    public function validationRules(): array
    {
        return [$this->ruleKey() => $this->baseRules()];
    }

    protected function baseRules(): array
    {
        return [$this->required ? 'required' : 'nullable', $this->typeRule()];
    }

    protected function typeRule(): string
    {
        return match ($this->type)
        {
            DynamicInputTypes::Email => 'email',
            DynamicInputTypes::Number => 'numeric',
            DynamicInputTypes::Date, DynamicInputTypes::DateTime => 'date',
            DynamicInputTypes::Time => 'date_format:H:i',
            DynamicInputTypes::Boolean => 'boolean',
            DynamicInputTypes::File => 'file',
            default => 'string',
        };
    }

    /** Convert a (possibly bracketed) field name to a validation key: foo[bar][0][baz] → foo.bar.*.baz */
    protected function ruleKey(): string
    {
        $name = str_replace('][', '.', $this->name);
        $name = str_replace(['[', ']'], ['.', ''], $name);

        return collect(explode('.', $name))
            ->map(fn(string $segment) => is_numeric($segment) ? '*' : $segment)
            ->implode('.');
    }
}
