<?php

namespace AriyaTech\DynamicUI\Support\Tickets;

use AriyaTech\DynamicUI\enums\BadgeColor;
use AriyaTech\DynamicUI\Events\Tickets\TicketSlaBreached;
use AriyaTech\DynamicUI\Models\Ticket\Ticket;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Service levels for tickets (`dynamic-ui.tickets.sla`, opt-in) — the two promises
 * a ticket carries from the moment it opens, per priority:
 *
 *   response   — the team's first public reply, within N hours
 *   resolution — resolved or closed, within M hours
 *
 * TicketService keeps the timestamps right on every path (open, reply, triage,
 * close, reopen); this class owns the arithmetic and the "where does it stand"
 * answer the inbox shows. Hours are calendar hours.
 */
final class TicketSla
{
    public const MET      = 'met';
    public const ON_TRACK = 'on_track';
    public const DUE_SOON = 'due_soon';
    public const BREACHED = 'breached';
    public const STATES   = [self::ON_TRACK, self::DUE_SOON, self::BREACHED, self::MET];

    public static function enabled(): bool
    {
        return (bool) config('dynamic-ui.tickets.sla.enabled', false);
    }

    /** @return array{response: int|float, resolution: int|float} hours */
    public static function targets(?string $priority): array
    {
        $targets = (array) config('dynamic-ui.tickets.sla.targets', []);

        return $targets[$priority] ?? $targets['normal'] ?? ['response' => 24, 'resolution' => 72];
    }

    /** Set both deadlines from `$from` (unsaved). */
    public static function setDeadlines(Ticket $ticket, ?Carbon $from = null): void
    {
        if (! self::enabled())
        {
            return;
        }

        $from ??= $ticket->created_at ?? now();
        $targets = self::targets($ticket->priority);

        $ticket->first_response_due_at = $from->copy()->addMinutes((int) round($targets['response'] * 60));
        $ticket->resolution_due_at = $from->copy()->addMinutes((int) round($targets['resolution'] * 60));
    }

    /** Status moved (unsaved): resolved stamps `resolved_at`; reopened owes a fresh resolution window. */
    public static function statusChanged(Ticket $ticket, string $from, string $to): void
    {
        $closed = in_array($to, Ticket::CLOSED_STATUSES, true);
        $wasClosed = in_array($from, Ticket::CLOSED_STATUSES, true);

        if ($closed && ! $ticket->resolved_at)
        {
            $ticket->resolved_at = now();
        }
        elseif (! $closed && $wasClosed)
        {
            $ticket->resolved_at = null;

            if (self::enabled())
            {
                $ticket->resolution_due_at = now()->addMinutes((int) round(self::targets($ticket->priority)['resolution'] * 60));
                $ticket->sla_alerted = array_values(array_diff((array) $ticket->sla_alerted, ['resolution']));
            }
        }
    }

    /** Where a ticket stands against its deadlines right now, or null when it has none. */
    public static function state(Ticket $ticket): ?string
    {
        if (! $ticket->first_response_due_at && ! $ticket->resolution_due_at)
        {
            return null;
        }

        $now = now();
        $responseLate = $ticket->first_response_due_at && ($ticket->first_responded_at ?? $now)->gt($ticket->first_response_due_at);
        $resolutionLate = $ticket->resolution_due_at && ($ticket->resolved_at ?? $now)->gt($ticket->resolution_due_at);

        if ($responseLate || $resolutionLate)
        {
            return self::BREACHED;
        }

        if ($ticket->resolved_at)
        {
            return self::MET;
        }

        // The deadline still open: the first reply's, else the resolution's.
        $due = $ticket->first_responded_at ? $ticket->resolution_due_at : $ticket->first_response_due_at;
        $hours = self::targets($ticket->priority)[$ticket->first_responded_at ? 'resolution' : 'response'];
        $ratio = (float) config('dynamic-ui.tickets.sla.warning_ratio', 0.25);

        if ($due && $now->diffInMinutes($due, false) <= $hours * 60 * $ratio)
        {
            return self::DUE_SOON;
        }

        return self::ON_TRACK;
    }

    public static function label(?string $state): ?string
    {
        if (! $state)
        {
            return null;
        }

        $key = "dynamic-ui::tickets.sla.{$state}";
        $label = trans($key);

        return is_string($label) && $label !== $key ? $label : Str::headline($state);
    }

    public static function color(?string $state): BadgeColor
    {
        return match ($state) {
            self::BREACHED => BadgeColor::Red,
            self::DUE_SOON => BadgeColor::Amber,
            self::MET      => BadgeColor::Green,
            default        => BadgeColor::Blue,
        };
    }

    /** @return array<string, BadgeColor> label → colour, for the table's badge column */
    public static function labelColors(): array
    {
        $map = [];
        foreach (self::STATES as $state)
        {
            $map[self::label($state)] = self::color($state);
        }

        return $map;
    }

    /**
     * Announce breaches nobody was told about yet — at most once per ticket per kind
     * (`response`, `resolution`). Fires {@see TicketSlaBreached}; the host listens and
     * alerts its agents, since only it knows who they are. Returns how many fired.
     */
    public static function announceBreaches(): int
    {
        if (! self::enabled())
        {
            return 0;
        }

        $now = now();
        $fired = 0;

        Ticket::query()
            ->whereNotIn('status', Ticket::CLOSED_STATUSES)
            ->where(fn ($q) => $q
                ->where(fn ($r) => $r->whereNull('first_responded_at')->where('first_response_due_at', '<', $now))
                ->orWhere('resolution_due_at', '<', $now))
            ->orderBy('id')
            ->chunkById(200, function ($tickets) use ($now, &$fired) {
                foreach ($tickets as $ticket)
                {
                    $late = array_keys(array_filter([
                        'response'   => ! $ticket->first_responded_at && $ticket->first_response_due_at?->lt($now),
                        'resolution' => (bool) $ticket->resolution_due_at?->lt($now),
                    ]));

                    foreach ($late as $kind)
                    {
                        $alerted = (array) $ticket->sla_alerted;
                        if (in_array($kind, $alerted, true))
                        {
                            continue;
                        }

                        // Recorded BEFORE dispatching: a listener that throws must not
                        // turn the next run into a second alert for the same breach.
                        $ticket->forceFill(['sla_alerted' => [...$alerted, $kind]])->saveQuietly();
                        TicketSlaBreached::dispatch($ticket, $kind);
                        $fired++;
                    }
                }
            });

        return $fired;
    }

    /** The `sla` block of a ticket resource, or null when SLA is off. */
    public static function describe(Ticket $ticket): ?array
    {
        if (! self::enabled())
        {
            return null;
        }

        $state = self::state($ticket);

        return [
            'state'                 => $state,
            'state_label'           => self::label($state),
            'color'                 => self::color($state)->toArray(),
            'first_response_due_at' => $ticket->first_response_due_at,
            'resolution_due_at'     => $ticket->resolution_due_at,
            'first_responded_at'    => $ticket->first_responded_at,
            'resolved_at'           => $ticket->resolved_at,
        ];
    }
}
