<?php

namespace AriyaTech\DynamicUI\Models\Form;

use AriyaTech\DynamicUI\Concerns\SerializesToJson;
use AriyaTech\DynamicUI\enums\LucideIcons;
use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * One destination offered after a successful submit, when a form's `redirectTo`
 * is a LIST rather than a single URL. The frontend then asks the user where to
 * go instead of deciding for them — and "stay on this page" is always offered
 * alongside, so the list only needs the places worth going.
 *
 * Typical shape after saving an invoice: back to the list, on to the payment
 * page, or straight into creating another one.
 *
 *   DynamicForm::make($submitLink, [
 *       RedirectOption::make(trans('invoices::form.back_to_list'), route('invoices.index'), LucideIcons::List),
 *       RedirectOption::make(trans('invoices::form.add_payment'), route('payments.create', $invoice), LucideIcons::CreditCard),
 *       RedirectOption::make(trans('invoices::form.create_another'), route('invoices.create'), LucideIcons::Plus),
 *   ])
 *
 * Pass a plain string instead and nothing changes: the frontend navigates there
 * directly, exactly as before.
 */
class RedirectOption implements Arrayable, JsonSerializable {

    use SerializesToJson;

    public function __construct(
        public string       $name,
        public string       $url,
        public ?LucideIcons $icon = null,
    ) {
    }

    public static function make(string $name, string $url, ?LucideIcons $icon = null): self
    {
        return new self($name, $url, $icon);
    }

    public function icon(LucideIcons $icon): self
    {
        $this->icon = $icon;
        return $this;
    }

    public function toArray(): array
    {
        return array_filter([
            'name' => $this->name,
            'url'  => $this->url,
            'icon' => $this->icon?->value,
        ], fn ($v) => $v !== null);
    }
}
