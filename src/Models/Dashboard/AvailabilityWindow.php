<?php

namespace AriyaTech\DynamicUI\Models\Dashboard;

use AriyaTech\DynamicUI\Concerns\SerializesToJson;
use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * A RECURRING weekly window when a {@see CalendarResource} is available
 * (NUXT_INTEGRATION.md §12.7).
 *
 *   AvailabilityWindow::make($doctorId, 6, '09:00', '15:00');   // every Saturday
 *
 * Matched to a column by `dayOfWeek`, NOT by a date — that is the whole
 * difference from a {@see CalendarEvent}. `0 = Sunday` through `6 = Saturday`,
 * the same numbering PHP's `date("w")` and JavaScript's `Date#getDay()` both
 * use, so neither side has to convert.
 *
 * Several windows on one day are fine (a morning and an evening shift); they are
 * drawn as separate bands.
 */
class AvailabilityWindow implements Arrayable, JsonSerializable {

    use SerializesToJson;

    public function __construct(
        public int|string $resourceId,
        /** 0 = Sunday through 6 = Saturday. */
        public int        $dayOfWeek,
        /** "HH:MM", 24-hour. */
        public string     $startTime,
        public string     $endTime,
    ) {
    }

    public static function make(int|string $resourceId, int $dayOfWeek, string $startTime, string $endTime): self
    {
        return new self($resourceId, $dayOfWeek, $startTime, $endTime);
    }

    public function toArray(): array
    {
        return [
            'resourceId' => $this->resourceId,
            // Emitted even when it is 0 (Sunday) — the one value a bare
            // array_filter() would have silently deleted, turning every Sunday
            // shift in the system into no shift at all.
            'dayOfWeek'  => $this->dayOfWeek,
            'startTime'  => $this->startTime,
            'endTime'    => $this->endTime,
        ];
    }
}
