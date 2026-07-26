<?php

namespace AriyaTech\DynamicUI\Models\Form\Inputs;

use AriyaTech\DynamicUI\enums\DynamicInputTypes;

/**
 * A map location picker.
 *
 * Extends {@see DynamicInput} but is special in one way: the visible widget is a
 * single map, yet it submits TWO scalar fields — a latitude and a longitude.
 * The frontend drops a draggable marker (or geolocates the user), and on submit
 * writes the chosen point back into the form under `latField` / `lngField`
 * (defaults `lat` / `lng`). So the rest of the form, the FormRequest and the DB
 * columns keep working with plain numbers — only the editing UI changes.
 *
 * The field type is forced to {@see DynamicInputTypes::Map}; callers never pass
 * it. Build it fluently:
 *
 *   MapInput::make('location', 'Location')
 *       ->latLngFields('lat', 'lng')      // which fields it submits (defaults)
 *       ->center(33.5138, 36.2765)        // initial map center (Damascus)
 *       ->coordinates($store?->lat, $store?->lng) // current marker, if any
 *       ->optional()
 *       ->colSpan(2);
 */
class MapInput extends DynamicInput {

    public function __construct(
        string  $name,
        string  $label,
        public string  $latField = 'lat',
        public string  $lngField = 'lng',
        public ?float   $defaultLat = null,
        public ?float   $defaultLng = null,
        public int      $zoom = 13,
        ?string $id = null,
        mixed   $value = null,
        ?string $placeholder = null,
        ?bool   $required = true,
        ?int    $colSpan = 2,
    ) {
        parent::__construct(
            name: $name,
            label: $label,
            id: $id,
            type: DynamicInputTypes::Map,
            value: $value,
            placeholder: $placeholder,
            required: $required,
            colSpan: $colSpan,
        );
    }

    public function toArray(): array
    {
        return array_filter(array_merge(parent::toArray(), [
            'latField'      => $this->latField,
            'lngField'      => $this->lngField,
            'zoom'          => $this->zoom,
            'defaultCenter' => ($this->defaultLat !== null && $this->defaultLng !== null)
                ? ['lat' => $this->defaultLat, 'lng' => $this->defaultLng]
                : null,
        ]), fn ($value) => $value !== null && $value !== false);
    }

    // ---------------------------------------------------------------------
    // Map-specific fluent helpers.
    // ---------------------------------------------------------------------

    /** Name the two form fields the picker writes back (latitude, longitude). */
    public function latLngFields(string $latField, string $lngField): static
    {
        $this->latField = $latField;
        $this->lngField = $lngField;
        return $this;
    }

    /** Where the map opens when there is no marker yet (e.g. the city center). */
    public function center(float $lat, float $lng): static
    {
        $this->defaultLat = $lat;
        $this->defaultLng = $lng;
        return $this;
    }

    public function zoom(int $zoom): static
    {
        $this->zoom = $zoom;
        return $this;
    }

    /**
     * Place the marker at an existing point. When either coordinate is missing
     * the value stays null, so the map opens on its {@see center()} instead.
     */
    public function coordinates(int|float|string|null $lat, int|float|string|null $lng): static
    {
        $this->value = ($lat !== null && $lng !== null)
            ? ['lat' => (float) $lat, 'lng' => (float) $lng]
            : null;

        return $this;
    }

    // ---------------------------------------------------------------------
    // Validation: one map widget → rules for BOTH the lat and lng fields.
    // ---------------------------------------------------------------------

    public function validationRules(): array
    {
        $presence = $this->required ? 'required' : 'nullable';

        return [
            $this->latField => [$presence, 'numeric', 'between:-90,90'],
            $this->lngField => [$presence, 'numeric', 'between:-180,180'],
        ];
    }

    /** One widget, two submitted fields: the lat and lng keys, not the map name. */
    public function formRequestNames(): array
    {
        return [$this->latField, $this->lngField];
    }
}
