<?php

namespace AriyaTech\DynamicUI\Support\Tickets;

use AriyaTech\DynamicUI\Events\Tickets\TicketOpened;
use AriyaTech\DynamicUI\Events\Tickets\TicketRated;
use AriyaTech\DynamicUI\Events\Tickets\TicketRatingRequested;
use AriyaTech\DynamicUI\Events\Tickets\TicketReplied;
use AriyaTech\DynamicUI\Events\Tickets\TicketUpdated;
use AriyaTech\DynamicUI\Models\Ticket\Ticket;
use AriyaTech\DynamicUI\Models\Ticket\TicketMessage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Opening tickets, posting to them and moving them through the workflow — the one
 * place those rules live, shared by every owner and agent portal (and by a host
 * that opens a ticket from its own code, e.g. on a failed payment).
 *
 * The workflow:
 *   - an owner replying to a resolved/closed ticket REOPENS it;
 *   - an agent's first public reply to an open ticket moves it to in_progress;
 *   - an internal note never changes the status — the owner did not see anything;
 *   - every status change leaves a `system` entry on the timeline, so both sides
 *     can see when (and by whom) a ticket was resolved.
 *
 * With `tickets.sla` on it also keeps the service-level timestamps (TicketSla):
 * deadlines on open (moved by a re-prioritisation before the first reply), the
 * first agent reply, resolution, and a fresh resolution window on reopen. With
 * `tickets.csat` on, the first resolution asks the owner for a rating.
 *
 * Events fire AFTER the transaction commits, so a queued listener never looks the
 * ticket up before it exists.
 */
class TicketService
{
    /**
     * @param array{subject: string, body: string, category?: ?string, priority?: ?string, meta?: ?array} $data
     */
    public function open(Model $owner, array $data, ?TicketPortal $portal = null, ?Model $related = null): Ticket
    {
        [$ticket, $message] = DB::transaction(function () use ($owner, $data, $portal, $related) {
            $ticket = new Ticket([
                'portal'          => $portal?->key,
                'subject'         => $data['subject'],
                'category'        => $data['category'] ?? TicketOptions::defaultCategory(),
                'priority'        => $data['priority'] ?? TicketOptions::defaultPriority(),
                'status'          => Ticket::STATUS_OPEN,
                'last_message_at' => now(),
                'last_reply_side' => Ticket::SIDE_OWNER,
            ]);
            $ticket->ticketable()->associate($owner);
            TicketSla::setDeadlines($ticket, now());

            if ($related)
            {
                $ticket->related()->associate($related);
            }

            $ticket->save();

            $message = $this->post($ticket, $owner, Ticket::SIDE_OWNER, $data['body'], false, $data['meta'] ?? null);

            return [$ticket, $message];
        });

        TicketOpened::dispatch($ticket, $owner);
        TicketReplied::dispatch($ticket, $message, $owner);

        return $ticket;
    }

    /** Post a message from either side, advancing the status as described above. */
    public function reply(Ticket $ticket, Model $sender, string $side, string $body, bool $internal = false, ?array $meta = null): TicketMessage
    {
        // Only agents write internal notes. Enforced here as well as at the endpoint:
        // an owner-side note would be a message its own author can never see.
        $internal = $internal && $side === Ticket::SIDE_AGENT;

        $changes = [];

        $message = DB::transaction(function () use ($ticket, $sender, $side, $body, $internal, $meta, &$changes) {
            $message = $this->post($ticket, $sender, $side, $body, $internal, $meta);

            if ($internal)
            {
                return $message;
            }

            $next = match (true) {
                $side === Ticket::SIDE_OWNER && $ticket->isClosed()                     => Ticket::STATUS_OPEN,
                $side === Ticket::SIDE_AGENT && $ticket->status === Ticket::STATUS_OPEN => Ticket::STATUS_IN_PROGRESS,
                default                                                                  => null,
            };

            $ticket->forceFill([
                'last_message_at' => now(),
                'last_reply_side' => $side,
            ]);

            // The first PUBLIC agent reply keeps the response promise.
            if ($side === Ticket::SIDE_AGENT && ! $ticket->first_responded_at)
            {
                $ticket->first_responded_at = now();
            }

            if ($next)
            {
                $changes = $this->applyStatus($ticket, $next, $sender);
            }

            $ticket->save();

            return $message;
        });

        TicketReplied::dispatch($ticket, $message, $sender);

        if ($changes)
        {
            TicketUpdated::dispatch($ticket, $changes, $sender);
            $this->requestRatingIfResolved($ticket, $changes);
        }

        return $message;
    }

    /** Close the ticket — by its owner ("this is sorted") or by support. */
    public function close(Ticket $ticket, ?Model $actor = null): Ticket
    {
        return $this->update($ticket, ['status' => Ticket::STATUS_CLOSED], $actor);
    }

    /**
     * Change any of status / priority / category / assignee.
     *
     * `assignee` takes a model, or null to unassign; leave the key out to keep the
     * current one. Values are trusted here — validate them at the endpoint.
     *
     * @param array{status?: string, priority?: string, category?: string, assignee?: ?Model} $changes
     */
    public function update(Ticket $ticket, array $changes, ?Model $actor = null): Ticket
    {
        $applied = DB::transaction(function () use ($ticket, $changes, $actor) {
            $applied = [];

            if (isset($changes['status']) && $changes['status'] !== $ticket->status)
            {
                $applied += $this->applyStatus($ticket, $changes['status'], $actor);
            }

            foreach (['priority', 'category'] as $column)
            {
                if (isset($changes[$column]) && $changes[$column] !== $ticket->{$column})
                {
                    $applied[$column] = [$ticket->{$column}, $changes[$column]];
                    $ticket->{$column} = $changes[$column];
                }
            }

            // A new priority before anyone answered: the promise follows it.
            if (isset($applied['priority']) && ! $ticket->first_responded_at)
            {
                TicketSla::setDeadlines($ticket);
            }

            if (array_key_exists('assignee', $changes))
            {
                $assignee = $changes['assignee'];
                $before = $ticket->assignee_id !== null ? [$ticket->assignee_type, $ticket->assignee_id] : null;
                $after = $assignee ? [$assignee->getMorphClass(), (string) $assignee->getKey()] : null;

                if ($before !== $after)
                {
                    $applied['assignee'] = [$before, $after];
                    $assignee ? $ticket->assignee()->associate($assignee) : $ticket->assignee()->dissociate();
                }
            }

            if ($applied)
            {
                $ticket->save();
            }

            return $applied;
        });

        if ($applied)
        {
            TicketUpdated::dispatch($ticket, $applied, $actor);
            $this->requestRatingIfResolved($ticket, $applied);
        }

        return $ticket;
    }

    /**
     * The owner's rating (`tickets.csat`). Only on a resolved/closed ticket — the
     * endpoint refuses otherwise; re-rating replaces the earlier answer.
     */
    public function rate(Ticket $ticket, int $rating, ?string $comment = null): Ticket
    {
        $ticket->forceFill([
            'csat_rating'  => max(1, min(5, $rating)),
            'csat_comment' => $comment !== null && trim($comment) !== '' ? trim($comment) : null,
            'csat_at'      => now(),
        ])->save();

        TicketRated::dispatch($ticket);

        return $ticket;
    }

    /** Ask once, on the FIRST resolution, and only when CSAT is on. */
    private function requestRatingIfResolved(Ticket $ticket, array $changes): void
    {
        $to = $changes['status'][1] ?? null;

        if (! config('dynamic-ui.tickets.csat.enabled', false)
            || ! in_array($to, Ticket::CLOSED_STATUSES, true)
            || $ticket->csat_requested_at
            || $ticket->csat_rating)
        {
            return;
        }

        $ticket->forceFill(['csat_requested_at' => now()])->saveQuietly();
        TicketRatingRequested::dispatch($ticket);
    }

    public function delete(Ticket $ticket): void
    {
        // Messages go with it via the cascading foreign key.
        $ticket->delete();
    }

    /**
     * Set the status (unsaved) and record it on the timeline. Returns the change
     * in TicketUpdated's `[column => [from, to]]` form.
     */
    private function applyStatus(Ticket $ticket, string $status, ?Model $actor): array
    {
        $from = $ticket->status;

        $ticket->status = $status;
        $ticket->closed_at = in_array($status, Ticket::CLOSED_STATUSES, true) ? ($ticket->closed_at ?? now()) : null;
        TicketSla::statusChanged($ticket, (string) $from, $status);

        $entry = new TicketMessage([
            'side'        => Ticket::SIDE_SYSTEM,
            // The frontend renders this from `meta`, in the viewer's language; the
            // body is a plain-English fallback for exports and mail templates.
            'body'        => "Status changed from {$from} to {$status}",
            'is_internal' => false,
            'meta'        => ['event' => 'status', 'from' => $from, 'to' => $status],
        ]);
        $entry->ticket()->associate($ticket);

        if ($actor)
        {
            $entry->sender()->associate($actor);
        }

        $entry->save();

        return ['status' => [$from, $status]];
    }

    private function post(Ticket $ticket, Model $sender, string $side, string $body, bool $internal, ?array $meta): TicketMessage
    {
        $message = new TicketMessage([
            'side'        => $side,
            'body'        => $body,
            'is_internal' => $internal,
            'meta'        => $meta ?: null,
        ]);
        $message->ticket()->associate($ticket);
        $message->sender()->associate($sender);
        $message->save();

        return $message;
    }
}
