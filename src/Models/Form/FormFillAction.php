<?php

namespace AriyaTech\DynamicUI\Models\Form;

use AriyaTech\DynamicUI\Concerns\SerializesToJson;
use AriyaTech\DynamicUI\enums\FormMethods;
use AriyaTech\DynamicUI\enums\LucideIcons;
use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * A button beside a form's submit that sends the form's CURRENT values to `url` and
 * fills the form with what the endpoint answers — nothing is saved (§2.18).
 *
 * The case it exists for is translation: the admin fills the Arabic, presses
 * "Translate", and the endpoint answers with the other languages:
 *
 *   DynamicForm::make($submitLink, '/products')
 *       ->fillAction(FormFillAction::translate(route('admin.products.translate')))
 *
 * The endpoint receives the same nested body the submit sends (minus files) and
 * answers `{ "data": { … }, "message": "…" }`, `data` shaped like the request —
 * `{"name_translations": {"en": "…"}}` — or flat (`{"name_translations[en]": "…"}`).
 * The frontend writes only into fields the form has; anything else is ignored.
 */
class FormFillAction implements Arrayable, JsonSerializable {

    use SerializesToJson;

    public function __construct(
        public string       $label,
        public string       $url,
        public ?LucideIcons $icon = null,
        public ?FormMethods $method = null,
    ) {
    }

    public static function make(string $label, string $url, ?LucideIcons $icon = null): self
    {
        return new self($label, $url, $icon);
    }

    /** The common case, with the package's own "Translate" label and icon. */
    public static function translate(string $url, ?string $label = null): self
    {
        return new self($label ?? trans('dynamic-ui::form.translate'), $url, LucideIcons::Languages);
    }

    public function icon(LucideIcons $icon): self
    {
        $this->icon = $icon;
        return $this;
    }

    /** POST unless set. GET is not offered: the values travel in the body. */
    public function method(FormMethods $method): self
    {
        $this->method = $method;
        return $this;
    }

    public function toArray(): array
    {
        return array_filter([
            'label'  => $this->label,
            'url'    => $this->url,
            'icon'   => $this->icon?->value,
            // Omitted for POST, the frontend's default.
            'method' => $this->method && $this->method !== FormMethods::Post ? $this->method->value : null,
        ], fn ($v) => $v !== null);
    }
}
