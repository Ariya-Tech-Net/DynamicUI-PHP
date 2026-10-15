<?php

namespace AriyaTech\DynamicUI\Models\Form\Inputs;

use AriyaTech\DynamicUI\enums\DynamicInputTypes;
use AriyaTech\DynamicUI\Models\Form\SelectInputValue;
use AriyaTech\DynamicUI\Models\Table\AllowedValuesSelectInput;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\In;
use LogicException;

/**
 * A select / dropdown field.
 *
 * Extends {@see DynamicInput} and adds the two concerns that only make sense
 * for selects: the list of selectable options ({@see AllowedValuesSelectInput})
 * and whether multiple values can be picked at once.
 *
 * The field type is forced to {@see DynamicInputTypes::Select}; callers never
 * need to pass it explicitly.
 */
class SelectInput extends DynamicInput {

    public function __construct(
        string                           $name,
        string                           $label,
        public ?AllowedValuesSelectInput $allowedValues = null,
        public bool                      $multiple = false,
        ?string                          $id = null,
        mixed                            $value = null,
        ?string                          $placeholder = null,
        ?bool                            $required = true,
        ?int                             $colSpan = 1,
    ) {
        parent::__construct(
            name: $name,
            label: $label,
            id: $id,
            type: DynamicInputTypes::Select,
            value: $value,
            placeholder: $placeholder,
            required: $required,
            colSpan: $colSpan,
        );
    }

    /**
     * The filter applies to THIS class's keys only — never to the inherited payload.
     *
     * It used to wrap the whole `array_merge`, so a falsy-filter ran over everything
     * {@see DynamicInput::toArray()} had deliberately chosen to always emit. The one
     * that mattered is `value`: a select whose stored value is `"0"` — the first case
     * of every status enum — lost it, so the edit form reopened with nothing selected
     * over a row that plainly had a value. `required: false` and an empty placeholder
     * went the same way.
     *
     * The base class already decides what it emits; this method has no business
     * second-guessing it.
     */
    public function toArray(): array
    {
        return array_merge(parent::toArray(), array_filter([
            // Absent means "single", so there is no reason to spend a key on false.
            'multiple'      => $this->multiple ?: null,
            'allowedValues' => $this->allowedValues,
            // Absent means the dropdown — the only display before 1.20.0.
            'display'       => $this->display !== 'dropdown' ? $this->display : null,
        ], fn ($v) => $v !== null));
    }

    // ---------------------------------------------------------------------
    // Display — how a single-choice select is drawn (NUXT_INTEGRATION.md §2.2).
    // ---------------------------------------------------------------------

    /**
     * `dropdown` — the usual select. `cards` — every option on screen as a card
     * (name + description), for a short list where the choice deserves to be seen:
     * a plan, a layout, a mode. `ui-theme` — cards that also draw a preview of each
     * UI theme; the settings screen's theme picker.
     */
    public const DISPLAYS = ['dropdown', 'cards', 'ui-theme'];

    public string $display = 'dropdown';

    /**
     * Unknown names fall back to the dropdown instead of reaching the frontend, which
     * has no widget for them. Cards only apply to a single choice from STATIC options
     * — a searched or multiple select stays a dropdown whatever this says.
     */
    public function display(string $display): static
    {
        $display = strtolower(trim($display));
        $this->display = in_array($display, self::DISPLAYS, true) ? $display : 'dropdown';
        return $this;
    }

    /** Shorthand for `display('cards')`. */
    public function cards(): static
    {
        return $this->display('cards');
    }

    // ---------------------------------------------------------------------
    // Select-specific fluent helpers.
    // ---------------------------------------------------------------------

    /** Set the option source directly. */
    public function options(?AllowedValuesSelectInput $allowedValues): static
    {
        $this->allowedValues = $allowedValues;
        return $this;
    }

    /**
     * Fixed, hard-coded options.
     *
     * @param SelectInputValue[] $options
     */
    public function staticOptions(array $options): static
    {
        $this->allowedValues = AllowedValuesSelectInput::static($options);
        return $this;
    }

    /** Options fetched/searched from an endpoint by the frontend. */
    public function fromTable(string $searchUrl, string $options = ''): static
    {
        $this->allowedValues = AllowedValuesSelectInput::table($searchUrl, $options);
        return $this;
    }

    /**
     * Cascade this select off another input's value (e.g. country → city).
     *
     * Requires a table-backed source ({@see fromTable()}): when the input
     * identified by `$inputId` changes, the frontend re-queries this select's
     * `search_url`, sending the other input's current value as the `$param`
     * query parameter (defaults to `$inputId`). Chain it to depend on several
     * inputs.
     *
     *   SelectInput::make('city', 'City')
     *       ->fromTable(route('admin.locations.searchCities'))
     *       ->dependsOn('country', 'country_id');
     */
    public function dependsOn(string $inputId, ?string $param = null): static
    {
        if (! $this->allowedValues || $this->allowedValues->type !== 'table')
        {
            throw new LogicException('SelectInput::dependsOn() requires a table-backed select; call fromTable() first.');
        }

        $this->allowedValues->dependsOn($inputId, $param);
        return $this;
    }

    public function multiple(bool $multiple = true): static
    {
        $this->multiple = $multiple;
        return $this;
    }

    /**
     * A multi-select validates as an array of allowed options; a single select
     * validates as one allowed option.
     */
    public function validationRules(): array
    {
        $key = $this->ruleKey();
        $presence = $this->required ? 'required' : 'nullable';
        $option = $this->optionRule();

        if ($this->multiple)
        {
            return [
                $key     => [$presence, 'array'],
                "$key.*" => array_filter(['string', $option]),
            ];
        }

        return [$key => array_filter([$presence, 'string', $option])];
    }

    /** Rule::in(...) for static option sets; null for table-backed (remote) options. */
    private function optionRule(): ?In
    {
        if ($this->allowedValues && $this->allowedValues->type === 'static')
        {
            return Rule::in(collect($this->allowedValues->options)->pluck('value')->all());
        }

        return null;
    }
}
