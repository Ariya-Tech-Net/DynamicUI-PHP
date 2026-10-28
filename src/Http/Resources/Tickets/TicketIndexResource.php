<?php

namespace AriyaTech\DynamicUI\Http\Resources\Tickets;

use AriyaTech\DynamicUI\enums\LucideIcons;
use AriyaTech\DynamicUI\enums\TailwindClasses;
use AriyaTech\DynamicUI\Models\Table\ColumnAction;
use AriyaTech\DynamicUI\Models\Ticket\Ticket;
use AriyaTech\DynamicUI\Support\Tickets\TicketOptions;
use AriyaTech\DynamicUI\Support\Tickets\TicketParticipant;
use AriyaTech\DynamicUI\Support\Tickets\TicketPortal;
use AriyaTech\DynamicUI\Support\Tickets\TicketSla;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One row of the agent inbox table. Keys match the `display_key`s of
 * {@see \AriyaTech\DynamicUI\Schemas\Tickets\TicketTable}, which is what lets an
 * export reuse this resource and get the same cells.
 *
 * @mixin Ticket
 */
class TicketIndexResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $portal = $request->attributes->get(TicketPortal::REQUEST_ATTRIBUTE) ?? TicketPortal::defaultAgent();
        $ownerName = TicketParticipant::name($this->relationLoaded('ticketable') ? $this->ticketable : null);
        $ownerUrl = $portal?->ownerUrl($this->resource);
        $ticketUrl = $portal?->ticketUrl($this->resource);

        return [
            'id'               => $this->id,
            'reference'        => $this->reference,
            'subject'          => $this->subject,
            // A link to the requester when the portal knows where their page is;
            // plain text otherwise, rather than a link into nowhere.
            'owner_name'       => $ownerUrl
                ? [ColumnAction::linkAction($ownerUrl, null, $ownerName, TailwindClasses::TextPrimary800)]
                : $ownerName,
            'owner_type_label' => TicketParticipant::kindLabel($this->ticketable_type),
            'category_label'   => TicketOptions::categoryLabel($this->category),
            'priority_label'   => TicketOptions::priorityLabel($this->priority),
            'status_label'     => TicketOptions::statusLabel($this->status),
            'assignee_name'    => TicketParticipant::name($this->relationLoaded('assignee') ? $this->assignee : null),
            'sla'              => TicketSla::enabled() ? TicketSla::state($this->resource) : null,
            'sla_label'        => TicketSla::enabled() ? TicketSla::label(TicketSla::state($this->resource)) : null,
            'csat_rating'      => $this->csat_rating,
            'awaiting'         => $this->last_reply_side === Ticket::SIDE_OWNER && ! $this->resource->isClosed(),
            'last_message_at'  => $this->last_message_at,
            'created_at'       => $this->created_at,
            'actions'          => array_values(array_filter([
                $ticketUrl ? ColumnAction::linkAction($ticketUrl, LucideIcons::Eye) : null,
                // Delete is support's — never on an owner's own list.
                $portal?->isAgent() ? (new ColumnAction(
                    link: $portal->route('destroy', ['ticket' => $this->id]),
                    emitName: ColumnAction::deleteButtonClickedEventName,
                    iconName: LucideIcons::Trash2,
                    tailwindClasses: TailwindClasses::TextDanger,
                ))->toArray() : null,
            ])),
        ];
    }
}
