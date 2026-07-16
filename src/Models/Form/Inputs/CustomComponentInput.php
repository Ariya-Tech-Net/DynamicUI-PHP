<?php

namespace AriyaTech\DynamicUI\Models\Form\Inputs;

use AriyaTech\DynamicUI\enums\DynamicInputTypes;

/**
 * An escape hatch: a field the SERVER declares but the HOST renders.
 *
 *   DynamicInput::customComponent('map_area', __('Coverage'))
 *       ->component('coverage-map')
 *       ->componentProps(['zones' => $store->zones])
 *       ->value($store->area);
 *
 * The library renders nothing for it — it exposes a scoped `#custom` slot on
 * DynamicFormComponent carrying this input (its label, `component`, `componentProps`),
 * the current value, and an `update` callback. The host drops in whatever component it
 * likes and switches on `component` (or `name`):
 *
 *   <DynamicFormComponent :dynamic-form="form">
 *     <template #custom="{ input, modelValue, update }">
 *       <CoverageMap
 *         v-if="input.component === 'coverage-map'"
 *         :model-value="modelValue"
 *         v-bind="input.componentProps"
 *         @update:model-value="update" />
 *     </template>
 *   </DynamicFormComponent>
 *
 * The slot follows the form wherever it renders: a tabbed form forwards it into every tab,
 * so the snippet above is unchanged. A show page's action form is rendered by
 * DynamicShowComponent itself, so that host has no inner form to reach and puts `#custom`
 * on <DynamicShowComponent> instead.
 *
 * Two things it guarantees, which a plain host-inserted component could not:
 *
 *   • ORDER. It renders inline at its position in the server-declared input list, so a
 *     custom field sits exactly where `->add()` put it — between two normal fields if
 *     that is where the server placed it.
 *   • SUBMIT. Whatever the host reports through `update` is written to the form data
 *     under this field's `name` and submitted with the form, like any other input.
 *
 * The value can be anything JSON-serialisable — a string, a number, an array, an object.
 * The library does not interpret it; validate it in your FormRequest as the shape you
 * expect, because "anything" on the wire is still a client-supplied value.
 */
class CustomComponentInput extends DynamicInput {

    /** A free-form tag the host switches on inside its #custom slot. */
    public ?string $component = null;

    /** Arbitrary data the server attaches for the host's component. */
    public array $componentProps = [];

    public static function make(string $name, string $label): static
    {
        return parent::make($name, $label)->type(DynamicInputTypes::Custom);
    }

    public function component(string $component): static
    {
        $this->component = $component;

        return $this;
    }

    /** @param array<string, mixed> $props */
    public function componentProps(array $props): static
    {
        $this->componentProps = $props;

        return $this;
    }

    public function toArray(): array
    {
        return array_merge(parent::toArray(), array_filter([
            'component'      => $this->component,
            'componentProps' => $this->componentProps ?: null,
        ], fn ($v) => $v !== null));
    }

    /**
     * Presence only — no type rule, because the value is whatever the host component
     * produces. Add the real constraints in your FormRequest; the value is
     * client-supplied like any other, so "it can be anything" is not the same as
     * "trust it".
     */
    public function validationRules(): array
    {
        return [$this->ruleKey() => [$this->required ? 'required' : 'nullable']];
    }
}
