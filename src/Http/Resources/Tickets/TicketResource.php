<?php

namespace AriyaTech\DynamicUI\Http\Resources\Tickets;

use AriyaTech\DynamicUI\Contracts\TicketRelatedResolver;
use AriyaTech\DynamicUI\Models\Ticket\Ticket;
use AriyaTech\DynamicUI\Models\Ticket\TicketMessage;
use AriyaTech\DynamicUI\Support\Tickets\TicketOptions;
use AriyaTech\DynamicUI\Support\Tickets\TicketParticipant;
use AriyaTech\DynamicUI\Support\Tickets\TicketPortal;
use AriyaTech\DynamicUI\Support\Tickets\TicketSla;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A ticket as one portal sees it.
 *
 * The same ticket renders differently per audience, and the difference is decided
 * HERE rather than left to the frontend: an owner's portal never receives internal
 * notes or the assignee, and `permissions` says which controls to draw. A frontend
 * that hid a note it had been sent would still have sent it to the customer.
 *
 * @mixin Ticket
 */
class TicketResource extends JsonResource
{
    public ?TicketPortal $portal = null;
    public ?Model $viewer = null;

    public static function for(Ticket $ticket, TicketPortal $portal, ?Model $viewer): static
    {
        $resource = new static($ticket);
        $resource->portal = $portal;
        $resource->viewer = $viewer;

        return $resource;
    }

    public function toArray(Request $request): array
    {
        $portal = $this->portal ?? TicketPortal::defaultAgent();
        $agent = (bool) $portal?->isAgent();
        $resolver = app(TicketRelatedResolver::class);
        $related = $this->related_id && $this->relationLoaded('related') ? $this->related : null;

        $data = [
            'id'             => $this->id,
            'reference'      => $this->reference,
            'subject'        => $this->subject,
            'category'       => $this->category,
            'category_label' => TicketOptions::categoryLabel($this->category),
            'priority'       => $this->priority,
            'priority_label' => TicketOptions::priorityLabel($this->priority),
            'status'         => $this->status,
            'status_label'   => TicketOptions::statusLabel($this->status),
            'is_closed'      => $this->resource->isClosed(),
            // Whose turn it is: the owner wrote last → waiting on support.
            'awaiting'       => match ($this->last_reply_side) {
                Ticket::SIDE_OWNER => Ticket::SIDE_AGENT,
                Ticket::SIDE_AGENT => Ticket::SIDE_OWNER,
                default            => null,
            },
            'owner'          => [
                ...(TicketParticipant::describe($this->relationLoaded('ticketable') ? $this->ticketable : null, $this->ticketable_type, $this->ticketable_id) ?? []),
                'url' => $agent ? $portal->ownerUrl($this->resource) : null,
            ],
            'related'        => $this->related_id ? [
                'type'  => $related ? $resolver->typeOf($related) : null,
                'id'    => (string) $this->related_id,
                'label' => $related ? $resolver->label($related) : null,
                'url'   => $related && $portal ? $resolver->url($related, $portal) : null,
            ] : null,
            'messages_count' => $this->whenCounted('messages'),
            'latest_message' => $this->latestMessageFor($agent),
            'messages'       => $this->when(
                $this->relationLoaded('messages'),
                fn () => $this->messages
                    ->when(! $agent, fn ($messages) => $messages->reject(fn (TicketMessage $m) => $m->is_internal))
                    ->values()
                    ->map(fn (TicketMessage $m) => (new TicketMessageResource($m))->viewer($this->viewer)->toArray($request)),
            ),
            // `tickets.csat`: the owner's rating. Shown to both sides; only the owner rates.
            'csat'           => config('dynamic-ui.tickets.csat.enabled', false) ? [
                'rating'    => $this->csat_rating,
                'comment'   => $this->csat_comment,
                'rated_at'  => $this->csat_at,
                'can_rate'  => ! $agent && $this->resource->isClosed(),
            ] : null,
            'permissions'    => [
                'can_reply'    => true,
                'can_close'    => ! $agent && ! $this->resource->isClosed(),
                'can_update'   => $agent,
                'can_delete'   => $agent,
                'can_internal' => $agent,
            ],
            // The one SLA fact an owner sees: when support promised a first reply
            // ("we'll get back to you by …"), while that promise is still open.
            'reply_expected_by' => TicketSla::enabled() && ! $this->first_responded_at && ! $this->resource->isClosed()
                ? $this->first_response_due_at
                : null,
            'last_message_at' => $this->last_message_at,
            'closed_at'       => $this->closed_at,
            'created_at'      => $this->created_at,
        ];

        if ($agent)
        {
            // The ticket's ORIGIN portal (column), not $this->portal (the viewer's).
            $data['portal'] = $this->resource->portal;
            // Service levels are support's own business — agents only.
            $data['sla'] = TicketSla::describe($this->resource);
            $data['assignee'] = $this->assignee_id ? [
                ...(TicketParticipant::describe($this->relationLoaded('assignee') ? $this->assignee : null, $this->assignee_type, $this->assignee_id) ?? []),
                'is_me' => $this->resource->isAssignedTo($this->viewer),
            ] : null;
        }

        return $data;
    }

    /** The inbox preview — only from the owner-safe relation on an owner portal. */
    private function latestMessageFor(bool $agent): mixed
    {
        $relation = $agent ? 'latestMessage' : 'latestPublicMessage';

        if (! $this->relationLoaded($relation))
        {
            return new \Illuminate\Http\Resources\MissingValue();
        }

        $message = $this->getRelation($relation);

        return $message ? (new TicketMessageResource($message))->viewer($this->viewer) : null;
    }
}
