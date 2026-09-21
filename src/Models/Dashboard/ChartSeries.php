<?php

namespace AriyaTech\DynamicUI\Models\Dashboard;

use AriyaTech\DynamicUI\Concerns\SerializesToJson;
use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * One plotted line/bar set on a cartesian {@see ChartWidget} (NUXT_INTEGRATION.md §12.3).
 *
 *   ChartSeries::make('Revenue', [1200, 1840, 1610])->color('#f04888');
 *
 * `data` is POSITIONAL against the widget's `labels` — index 0 is the first label.
 * A series shorter than the labels is padded with nulls by the frontend (a gap in
 * the line, which is the honest rendering of "no data yet for that month"); a
 * longer one is truncated. Both are quiet on purpose: a partial series is the
 * normal state of a current-month bucket, not an error worth blanking the chart
 * over.
 */
class ChartSeries implements Arrayable, JsonSerializable {

    use SerializesToJson;

    /** A hex colour. Omit to let the frontend assign one from the brand palette. */
    public ?string $color = null;
    /** Draw this series as a dashed line (a target, a forecast, last year). */
    public ?bool $dashed = null;

    /** @param array<int, int|float|null> $data */
    public function __construct(
        public string $name,
        public array  $data = [],
    ) {
    }

    /** @param array<int, int|float|null> $data */
    public static function make(string $name, array $data = []): self
    {
        return new self($name, array_values($data));
    }

    /** A hex colour (`#rrggbb`). The frontend validates it and drops anything else. */
    public function color(?string $hex): self
    {
        $this->color = $hex;
        return $this;
    }

    public function dashed(bool $dashed = true): self
    {
        $this->dashed = $dashed;
        return $this;
    }

    public function toArray(): array
    {
        return array_filter([
            'name'   => $this->name,
            // Never dropped, even when empty: an absent `data` would make the
            // frontend treat the series as malformed and skip it, where an empty
            // one legitimately draws nothing and keeps its legend entry.
            'data'   => array_values($this->data),
            'color'  => $this->color,
            'dashed' => $this->dashed,
        ], fn ($v) => $v !== null);
    }
}
