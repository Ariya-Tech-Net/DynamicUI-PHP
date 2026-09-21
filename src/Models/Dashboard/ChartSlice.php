<?php

namespace AriyaTech\DynamicUI\Models\Dashboard;

use AriyaTech\DynamicUI\Concerns\SerializesToJson;
use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * One wedge of a donut / pie / radial {@see ChartWidget} (NUXT_INTEGRATION.md §12.3).
 *
 *   ChartSlice::make('Confirmed', 128)->color('#22c55e');
 *
 * A slice carries its OWN label and has no x position — that is what separates it
 * from a {@see ChartSeries}, whose `data` is positional against shared labels.
 * Percentages are computed by the frontend from the total of the slices sent, so
 * send raw counts and do not pre-normalise to 100.
 */
class ChartSlice implements Arrayable, JsonSerializable {

    use SerializesToJson;

    /** A hex colour. Omit to let the frontend assign one from the brand palette. */
    public ?string $color = null;
    /** Clicking the slice / its legend row navigates here. */
    public ?string $link = null;

    public function __construct(
        public string    $label,
        public int|float $value,
    ) {
    }

    public static function make(string $label, int|float $value): self
    {
        return new self($label, $value);
    }

    public function color(?string $hex): self
    {
        $this->color = $hex;
        return $this;
    }

    public function link(?string $url): self
    {
        $this->link = $url;
        return $this;
    }

    public function toArray(): array
    {
        return array_filter([
            'label' => $this->label,
            // A zero-value slice is kept: it draws no wedge but keeps its legend
            // row, which is how "0 cancelled" stays visible instead of looking
            // like a status the backend forgot to send.
            'value' => $this->value,
            'color' => $this->color,
            'link'  => $this->link,
        ], fn ($v) => $v !== null);
    }
}
