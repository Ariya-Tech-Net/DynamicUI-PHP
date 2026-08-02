<?php

namespace AriyaTech\DynamicUI\Models\Form;

use AriyaTech\DynamicUI\Concerns\SerializesToJson;
use AriyaTech\DynamicUI\enums\DynamicInputTypes;
use AriyaTech\DynamicUI\Models\Form\Inputs\DynamicInput;
use AriyaTech\DynamicUI\Models\Form\Inputs\SelectInput;
use AriyaTech\DynamicUI\Models\Table\AllowedValuesSelectInput;
use AriyaTech\DynamicUI\Contracts\LanguageResolver;
use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * Groups several inputs (and/or nested containers) into one logical section.
 *
 * Containers can be collapsible, repeatable (the user can add/remove copies of
 * the whole group) and arbitrarily nested. They are the mechanism behind
 * repeatable rows such as "variety values" or "order items" in a CRM form.
 */
class DynamicInputContainer implements Arrayable, JsonSerializable {

    use SerializesToJson;

    public function __construct(
        public string  $name,
        public ?string $label = null,
        public array   $inputs = [], // Can contain both inputs AND containers
        public ?string $description = null,
        public bool    $collapsible = false,
        public bool    $defaultExpanded = true,
        public bool    $repeatable = false,
        public ?string $groupLabel = null,
    ) {
    }

    public function addInput(DynamicInput|DynamicInputContainer $input): self
    {
        $this->inputs[] = $input;
        return $this;
    }

    public function addInputs(array $inputs): self
    {
        foreach ($inputs as $input)
        {
            if ($input instanceof DynamicInput || $input instanceof DynamicInputContainer)
            {
                $this->addInput($input);
            }
        }
        return $this;
    }

    /** Dev-mode summary: flatten every nested input to {name, value, type}. */
    public function toDevArray(): array
    {
        $fields = [];
        foreach ($this->inputs as $input)
        {
            if ($input instanceof self)
            {
                $fields = array_merge($fields, $input->toDevArray());
            }
            elseif ($input instanceof Inputs\DynamicInput)
            {
                $fields[] = $input->toDevArray();
            }
        }
        return $fields;
    }

    public function toArray(): array
    {
        return [
            'type'            => 'container',
            'name'            => $this->name,
            'label'           => $this->label,
            'description'     => $this->description,
            'collapsible'     => $this->collapsible,
            'defaultExpanded' => $this->defaultExpanded,
            'repeatable'      => $this->repeatable,
            'groupLabel'      => $this->groupLabel,
            'inputs'          => collect($this->inputs)->map(function ($input)
            {
                if ($input instanceof DynamicInput || $input instanceof DynamicInputContainer)
                {
                    return $input->toArray();
                }
                return $input;
            })->toArray(),
        ];
    }

    /**
     * Merge the validation rules of every contained field/sub-container.
     * Repeatable rows collapse to a single wildcard key (e.g. values.*.field).
     *
     * @return array<string, array>
     */
    public function validationRules(): array
    {
        $rules = [];
        foreach ($this->inputs as $input)
        {
            if ($input instanceof DynamicInput || $input instanceof DynamicInputContainer)
            {
                $rules = array_merge($rules, $input->validationRules());
            }
        }

        return $rules;
    }

    /**
     * The submitted field names of every contained field/sub-container (already
     * rebased to their bracketed `group[i][field]` form for repeatables).
     *
     * @return string[]
     */
    public function formRequestNames(): array
    {
        $names = [];
        foreach ($this->inputs as $input)
        {
            if ($input instanceof DynamicInput || $input instanceof DynamicInputContainer)
            {
                $names = array_merge($names, $input->formRequestNames());
            }
        }

        return $names;
    }

    /**
     * Build the right input class for a field definition.
     *
     * A definition that is a select (either by {@see DynamicInputTypes::Select}
     * or by carrying an `allowedValues`) becomes a {@see SelectInput}; anything
     * else becomes a plain {@see DynamicInput}.
     */
    private static function makeInput(
        string                    $name,
        string                    $label,
        DynamicInputTypes         $type = DynamicInputTypes::Text,
        mixed    $value = null,
        ?string                   $placeholder = null,
        ?bool                     $required = false,
        ?AllowedValuesSelectInput $allowedValues = null,
        bool                      $multiple = false,
    ): DynamicInput {
        if ($type === DynamicInputTypes::Select || $allowedValues !== null)
        {
            return new SelectInput(
                name: $name,
                label: $label,
                allowedValues: $allowedValues,
                multiple: $multiple,
                value: $value,
                placeholder: $placeholder,
                required: $required,
            );
        }

        return new DynamicInput(
            name: $name,
            label: $label,
            type: $type,
            value: $value,
            placeholder: $placeholder,
            required: $required,
        );
    }

    /**
     * Build a single input from a loosely-typed field definition array.
     *
     * Supported keys: name, label, type, value, placeholder, required,
     * allowedValues, multiple.
     */
    private static function makeInputFromDefinition(string $name, array $def, mixed $value = null): DynamicInput
    {
        return self::makeInput(
            name: $name,
            label: $def['label'] ?? $name,
            type: $def['type'] ?? DynamicInputTypes::Text,
            value: $value ?? $def['value'] ?? null,
            placeholder: $def['placeholder'] ?? null,
            required: $def['required'] ?? false,
            allowedValues: $def['allowedValues'] ?? null,
            multiple: $def['multiple'] ?? false,
        );
    }

    /** The base field name of a definition (object name, array `name`, or nested `key`). */
    private static function definitionName(DynamicInput|array $definition): string
    {
        return $definition instanceof DynamicInput
            ? $definition->name
            : ($definition['name'] ?? $definition['key']);
    }

    /**
     * Produce a row's field from a definition — a fluent {@see DynamicInput} /
     * {@see SelectInput} object (preferred) or a legacy array — rebased under the
     * repeatable's bracketed name and pre-filled with the row's value.
     */
    private static function rebaseDefinition(DynamicInput|array $definition, string $name, mixed $value): DynamicInput
    {
        if ($definition instanceof DynamicInput)
        {
            $field = clone $definition;          // keep the template's type/options/required/…
            $field->name = $name;
            $field->id = $name;
            if ($value !== null)
            {
                $field->value = $value;
            }
            return $field;
        }

        return self::makeInputFromDefinition($name, $definition, $value);
    }

    public static function repeatableWithTranslations(
        string  $name,
        string  $label,
        array   $regularInputs = [],
        ?string $translationFieldName = 'name',
        array   $existingData = [],
        ?string $groupLabel = null
    ): self {
        $enabledLanguages = app(LanguageResolver::class)->enabled();

        return self::repeatableWithNested(
            name: $name,
            label: $label,
            inputDefinitions: $regularInputs,
            nestedContainers: [
                [
                    'name'            => "{$translationFieldName}_translations",
                    'label'           => trans('common.translations'),
                    'collapsible'     => true,
                    'defaultExpanded' => true,
                    'inputs'          => collect($enabledLanguages)->map(function ($lang) use ($translationFieldName)
                    {
                        return [
                            'key'      => $lang,
                            'label'    => trans('common.field_in_language', [
                                'field'  => $translationFieldName,
                                'locale' => strtoupper($lang)
                            ]),
                            'type'     => DynamicInputTypes::Text,
                            'required' => true
                        ];
                    })->toArray()
                ]
            ],
            existingData: $existingData,
            groupLabel: $groupLabel
        );
    }

    /**
     * A repeatable group of rows, each with flat fields plus optional nested
     * sub-containers.
     *
     * @param array<int, DynamicInput|array> $inputDefinitions flat fields per row.
     *        Prefer fluent objects — DynamicInput::number('price','Price')->optional(),
     *        SelectInput::make('status','Status')->staticOptions([...]) — but loose
     *        arrays (['name'=>..,'type'=>..,'required'=>..,'allowedValues'=>..]) still work.
     * @param array<int, array> $nestedContainers each: ['name','label', 'inputs' => (DynamicInput|array)[]]
     *        where a nested object/array's name/`key` is the field key within the group.
     * @param array<int, array> $existingData one entry per row (edit mode), keyed by field name.
     */
    public static function repeatableWithNested(
        string  $name,
        string  $label,
        array   $inputDefinitions,
        array   $nestedContainers = [],
        array   $existingData = [],
        ?string $groupLabel = null,
        ?string $description = null
    ): self {
        $container = new self(
            name: $name,
            label: $label,
            description: $description,
            collapsible: false,
            defaultExpanded: true,
            repeatable: true,
            groupLabel: $groupLabel ?? $label
        );

        // No existing data: render a single empty template row (index 0).
        $rows = empty($existingData) ? [0 => []] : $existingData;

        foreach ($rows as $index => $data)
        {
            $itemContainer = new self(
                name: "{$name}[{$index}]",
                label: null, // No label for individual items
                collapsible: false,
                defaultExpanded: true,
                repeatable: false
            );

            // Regular inputs for this row.
            foreach ($inputDefinitions as $inputDef)
            {
                $fieldName = self::definitionName($inputDef);
                $itemContainer->addInput(
                    self::rebaseDefinition($inputDef, "{$name}[{$index}][{$fieldName}]", $data[$fieldName] ?? null)
                );
            }

            // Nested containers (e.g. translations) for this row.
            foreach ($nestedContainers as $nestedDef)
            {
                $nestedContainer = new self(
                    name: "{$name}[{$index}][{$nestedDef['name']}]",
                    label: $nestedDef['label'] ?? null,
                    collapsible: $nestedDef['collapsible'] ?? true,
                    defaultExpanded: $nestedDef['defaultExpanded'] ?? true,
                    repeatable: false
                );

                $nestedData = $data[$nestedDef['name']] ?? [];

                foreach ($nestedDef['inputs'] as $nestedInputDef)
                {
                    $key = self::definitionName($nestedInputDef);
                    $nestedContainer->addInput(
                        self::rebaseDefinition(
                            $nestedInputDef,
                            "{$name}[{$index}][{$nestedDef['name']}][{$key}]",
                            $nestedData[$key] ?? null
                        )
                    );
                }

                $itemContainer->addInput($nestedContainer);
            }

            $container->addInput($itemContainer);
        }

        return $container;
    }

    /**
     * Object-native repeatable: each row is an explicit list of fluent
     * field / sub-container objects that already carry their own value().
     * No parallel `existingData` map — the value comes straight from the inputs.
     * Field/group names are rebased to `name[rowIndex][field]`.
     *
     * For "create" pass a single template row of empty fields, e.g.
     *   rows: $model?->values?->map(fn ($v) => [
     *       DynamicInput::boolean('is_shown', 'Shown')->value((bool) $v->is_shown),
     *       SelectInput::make('status', 'Status')->value($v->status)->staticOptions([...]),
     *       (new DynamicInputContainer('value_translations', trans('common.translations')))->addInputs(
     *           $languages->map(fn ($lang) => DynamicInput::text($lang, "Value ($lang)")
     *               ->value($v->value_translations[$lang] ?? null))->toArray()
     *       ),
     *   ])->toArray() ?: [[ ...one empty template row... ]],
     *
     * @param array<int, array<int, DynamicInput|DynamicInputContainer>> $rows
     */
    public static function repeatableRows(
        string  $name,
        string  $label,
        array   $rows,
        ?string $groupLabel = null,
        ?string $description = null,
    ): self {
        $container = new self(
            name: $name,
            label: $label,
            description: $description,
            collapsible: false,
            defaultExpanded: true,
            repeatable: true,
            groupLabel: $groupLabel ?? $label,
        );

        foreach (array_values($rows) as $index => $rowFields)
        {
            $itemContainer = new self(name: "{$name}[{$index}]", label: null, repeatable: false);
            foreach ($rowFields as $field)
            {
                if ($field instanceof DynamicInput || $field instanceof self)
                {
                    $itemContainer->addInput(self::rebaseForRow($field, "{$name}[{$index}]"));
                }
            }
            $container->addInput($itemContainer);
        }

        return $container;
    }

    /**
     * Clone a field or sub-container, rebasing its name under a row prefix
     * (and recursing into a sub-container's own inputs). Values are preserved.
     */
    private static function rebaseForRow(DynamicInput|self $node, string $rowPrefix): DynamicInput|self
    {
        if ($node instanceof DynamicInput)
        {
            $field = clone $node;
            $field->name = "{$rowPrefix}[{$node->name}]";
            $field->id = $field->name;
            return $field;
        }

        $prefix = "{$rowPrefix}[{$node->name}]";
        $sub = new self(
            name: $prefix,
            label: $node->label,
            description: $node->description,
            collapsible: $node->collapsible,
            defaultExpanded: $node->defaultExpanded,
            repeatable: $node->repeatable, // preserve nested repeatables (e.g. a per-language list inside a repeatable row)
            groupLabel: $node->groupLabel,
        );
        foreach ($node->inputs as $inner)
        {
            if ($inner instanceof DynamicInput || $inner instanceof self)
            {
                $sub->addInput(self::rebaseForRow($inner, $prefix));
            }
        }

        return $sub;
    }
}
