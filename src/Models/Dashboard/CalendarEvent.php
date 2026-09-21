<?php

namespace AriyaTech\DynamicUI\Models\Dashboard;

use AriyaTech\DynamicUI\Concerns\SerializesToJson;
use AriyaTech\DynamicUI\enums\BadgeColor;
use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * One booked item on a {@see CalendarWidget} — an appointment, a reservation
 * (NUXT_INTEGRATION.md §12.7).
 *
 *   CalendarEvent::make($doctorId, '2026-06-20', '10:30', 'Mona N.')
 *       ->endTime('11:00')
 *       ->description('Cleaning')
 *       ->status('confirmed', BadgeColor::Green)
 *       ->link('/appointments/91/show');
 *
 * Placed by its `date`, which must be one of the widget's `days` — an event on
 * any other date is silently not rendered rather than pushed into a column it
 * does not belong to.
 */
class CalendarEvent implements Arrayable, JsonSerializable {

    use SerializesToJson;

    public ?string $endTime = null;
    /** A second line on the chip — the service, the purpose. */
    public ?string $description = null;
    public ?string $status = null;
    public ?BadgeColor $statusColor = null;
    public ?string $link = null;
    /** Overrides the resource's colour for this one chip. */
    public ?string $color = null;

    public function __construct(
        public int|string $resourceId,
        /** ISO "YYYY-MM-DD"; must be one of the widget's `days`. */
        public string     $date,
        /** "HH:MM", 24-hour. */
        public string     $startTime,
        public string     $title,
    ) {
    }

    public static function make(int|string $resourceId, string $date, string $startTime, string $title): self
    {
        return new self($resourceId, $date, $startTime, $title);
    }

    public function endTime(?string $time): self
    {
        $this->endTime = $time;
        return $this;
    }

    public function description(?string $text): self
    {
        $this->description = $text;
        return $this;
    }

    public function status(?string $status, ?BadgeColor $color = null): self
    {
        $this->status      = $status;
        $this->statusColor = $color;
        return $this;
    }

    public function link(?string $url): self
    {
        $this->link = $url;
        return $this;
    }

    public function color(?string $hex): self
    {
        $this->color = $hex;
        return $this;
    }

    public function toArray(): array
    {
        return array_filter([
            'resourceId'  => $this->resourceId,
            'date'        => $this->date,
            'startTime'   => $this->startTime,
            'endTime'     => $this->endTime,
            'title'       => $this->title,
            'description' => $this->description,
            'status'      => $this->status,
            'statusColor' => $this->statusColor?->value,
            'color'       => $this->color,
            'link'        => $this->link,
        ], fn ($v) => $v !== null);
    }
}
