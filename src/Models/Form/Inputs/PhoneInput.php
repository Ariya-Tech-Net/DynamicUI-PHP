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

    /**
     * ISO-2 codes never offered in the picker, whatever the rest of the schema says.
     *
     * Applied at serialisation, so it cannot be forgotten: an allow-list built from a
     * database table, a `->onlyCountries()` call that happens to include one of these,
     * or a caller passing them to `->preferredCountries()` are all filtered out on the
     * way to the frontend. The frontend component enforces the same list independently —
     * two layers, because either one alone is a single forgotten line away from putting
     * the entry back on screen.
     */
    public const EXCLUDED_COUNTRIES = ['IL'];

    /** ISO-2 country the picker opens on. */
    public string $defaultCountry = 'SY';

    /** Restrict the picker to these ISO-2 codes. Empty ⇒ every country. */
    public array $onlyCountries = [];

    /** Pinned to the top of the list. */
    public array $preferredCountries = [];

    /** Removed from the list (on top of {@see EXCLUDED_COUNTRIES}). */
    public array $ignoredCountries = [];

    public static function make(string $name, string $label): static
    {
        return parent::make($name, $label)->type(DynamicInputTypes::Phone);
    }

    public function defaultCountry(string $iso2): static
    {
        $this->defaultCountry = strtoupper($iso2);

        return $this;
    }

    /**
     * The countries the picker offers — typically driven from your own settings table:
     *
     *   PhoneInput::make('phone', 'Phone')
     *       ->onlyCountries(Country::where('enabled', true)->pluck('iso2')->all());
     *
     * @param string[] $iso2 ISO-2 codes
     */
    public function onlyCountries(array $iso2): static
    {
        $this->onlyCountries = $this->normalise($iso2);

        return $this;
    }

    /** @param string[] $iso2 */
    public function preferredCountries(array $iso2): static
    {
        $this->preferredCountries = $this->normalise($iso2);

        return $this;
    }

    /** @param string[] $iso2 */
    public function ignoredCountries(array $iso2): static
    {
        $this->ignoredCountries = $this->normalise($iso2);

        return $this;
    }

    /** Upper-case, de-duplicate, and drop anything on the excluded list. */
    private function normalise(array $iso2): array
    {
        return array_values(array_unique(array_filter(
            array_map(static fn ($code) => strtoupper(trim((string) $code)), $iso2),
            static fn (string $code) => $code !== '' && !in_array($code, self::EXCLUDED_COUNTRIES, true),
        )));
    }

    public function toArray(): array
    {
        return array_merge(parent::toArray(), [
            'defaultCountry' => in_array($this->defaultCountry, self::EXCLUDED_COUNTRIES, true)
                ? 'SY'                       // never open the picker on an excluded country
                : $this->defaultCountry,
            'onlyCountries'      => $this->onlyCountries,
            'preferredCountries' => $this->preferredCountries,
            // The exclusions ride along in the ignore list too, so the frontend gets them
            // even if it were ever pointed at a component that didn't hard-code them.
            'ignoredCountries'   => array_values(array_unique(array_merge(
                $this->ignoredCountries,
                self::EXCLUDED_COUNTRIES,
            ))),
        ]);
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
