<?php

namespace AriyaTech\DynamicUI\Models\Form;

use AriyaTech\DynamicUI\Concerns\SerializesToJson;
use AriyaTech\DynamicUI\enums\LucideIcons;
use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * One tab on a {@see TabbedForm}: a keyed, labelled, optionally icon'd
 * {@see DynamicForm}, with an optional `count` badge (e.g. the number of
 * existing records). The form-page counterpart of {@see \AriyaTech\DynamicUI\Models\Show\ShowTab}.
 */
class FormTab implements Arrayable, JsonSerializable {

    use SerializesToJson;

    public function __construct(
        public string       $key,
        public string       $label,
        public DynamicForm  $form,
        public ?LucideIcons $icon = null,
        public ?int         $count = null,
    ) {
    }

    public static function make(string $key, string $label, DynamicForm $form, ?LucideIcons $icon = null, ?int $count = null): self
    {
        return new self($key, $label, $form, $icon, $count);
    }

    /** Set the small count badge shown on the tab header. */
    public function count(?int $count): self
    {
        $this->count = $count;
        return $this;
    }

    public function toArray(): array
    {
        return array_filter([
            'key'   => $this->key,
            'label' => $this->label,
            'icon'  => $this->icon?->value,
            'count' => $this->count,
            'form'  => $this->form->toArray(),
        ], fn ($v) => $v !== null);
    }
}
