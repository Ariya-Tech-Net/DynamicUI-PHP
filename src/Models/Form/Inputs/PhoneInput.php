<?php

namespace AriyaTech\DynamicUI\Models\Form\Inputs;

use AriyaTech\DynamicUI\enums\DynamicInputTypes;

/**
 * An international phone field — country picker, per-country formatting and validation
 * (vue-tel-input on the frontend).
 *
 *   PhoneInput::make('phone', 'Phone')->defaultCountry('SY')->value($user?->phone);
 *
 * It submits the **E.164** number — `"+963931234567"` — not what the user typed.
 *
 * That distinction is the whole reason this field exists. What the user types is
 * display-formatted and country-relative (`093 123 4567`, `0093-93-123-4567`,
 * `+963 93 123 45 67`), so storing it means the same phone number lands in the column
 * in half a dozen different shapes: it can't be matched on login, can't be deduped,
 * can't be handed to an SMS gateway. E.164 is the one canonical form, and it is what
 * arrives here.
 *
 * So validate it as a canonical string, and store it as-is:
 *
 *   'phone' => ['required', 'string', 'regex:/^\+[1-9]\d{6,14}$/', Rule::unique('users')],
 */
class PhoneInput extends DynamicInput {

    /** ISO-2 country the picker opens on. */
    public string $defaultCountry = 'SY';

    public static function make(string $name, string $label): static
    {
        return parent::make($name, $label)->type(DynamicInputTypes::Phone);
    }

    public function defaultCountry(string $iso2): static
    {
        $this->defaultCountry = strtoupper($iso2);

        return $this;
    }

    public function toArray(): array
    {
        return array_merge(parent::toArray(), ['defaultCountry' => $this->defaultCountry]);
    }

    /**
     * E.164: a leading `+`, a non-zero country code, then up to 15 digits total.
     *
     * The widget already refuses an invalid number, which is exactly why the rule has
     * to exist here too — the widget shapes what a user can type, but the request body
     * is JSON and a client can post any string it likes into this key.
     */
    public function validationRules(): array
    {
        return [
            $this->ruleKey() => [
                $this->required ? 'required' : 'nullable',
                'string',
                'regex:/^\+[1-9]\d{6,14}$/',
            ],
        ];
    }
}
