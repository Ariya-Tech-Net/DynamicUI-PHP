<?php

namespace AriyaTech\DynamicUI\Models\Dashboard;

/**
 * A week grid of RESOURCES against DAYS — who is available when, and what is
 * booked against them (NUXT_INTEGRATION.md §12.7).
 *
 *   CalendarWidget::make(['2026-06-20', '2026-06-21'])   // the week's ISO dates
 *       ->title('This week')
 *       ->resources(
 *           CalendarResource::make(1, 'Dr. Sara Ahmed')->color('#3b82f6')->hint('Orthodontics'),
 *       )
 *       ->availability(AvailabilityWindow::make(1, 6, '09:00', '15:00'))
 *       ->events(
 *           CalendarEvent::make(1, '2026-06-20', '10:30', 'Mona N.')
 *               ->endTime('11:00')->description('Cleaning')->status('confirmed'),
 *       );
 *
 * Generic on purpose. It started life as a doctor-schedule grid, but nothing
 * here is clinical — a resource is any bookable thing (a room, a vehicle, a
 * staff member) and an event is anything with a day and a time. Naming it after
 * the first use case would have made the second one fork it.
 *
 * Two different axes carry the two payloads, and mixing them up is the easy
 * mistake: AVAILABILITY repeats weekly and is matched to a column by
 * `dayOfWeek` (0 = Sunday), while an EVENT is a one-off matched by its `date`.
 * An event whose `date` is not one of `days` is not rendered.
 */
class CalendarWidget extends DashboardWidget {

    /** @var array<int, string> the ISO dates rendered as columns, in order */
    public array $days = [];
    /** @var CalendarResource[] */
    public array $resources = [];
    /** @var AvailabilityWindow[] */
    public array $windows = [];
    /** @var CalendarEvent[] */
    public array $events = [];

    /** @param array<int, string> $days ISO "YYYY-MM-DD", in display order */
    public function __construct(array $days = [])
    {
        $this->days = array_values($days);
    }

    /** @param array<int, string> $days */
    public static function make(array $days = []): self
    {
        return new self($days);
    }

    /** @param array<int, string> $days */
    public function days(array $days): self
    {
        $this->days = array_values($days);
        return $this;
    }

    public function resources(CalendarResource ...$resources): self
    {
        array_push($this->resources, ...$resources);
        return $this;
    }

    public function availability(AvailabilityWindow ...$windows): self
    {
        array_push($this->windows, ...$windows);
        return $this;
    }

    public function events(CalendarEvent ...$events): self
    {
        array_push($this->events, ...$events);
        return $this;
    }

    public function type(): string
    {
        return 'calendar';
    }

    protected function content(): array
    {
        return [
            // All four are emitted even when empty. The frontend renders its empty
            // state from `resources`/`days` being empty, and an ABSENT key would be
            // indistinguishable from a backend that forgot to send it — which is the
            // difference between "no one is on this week" and a bug.
            'days'         => $this->days,
            'resources'    => array_map(fn (CalendarResource $r) => $r->toArray(), $this->resources),
            'availability' => array_map(fn (AvailabilityWindow $w) => $w->toArray(), $this->windows),
            'events'       => array_map(fn (CalendarEvent $e) => $e->toArray(), $this->events),
        ];
    }
}
