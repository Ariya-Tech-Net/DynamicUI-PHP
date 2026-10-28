<?php

namespace AriyaTech\DynamicUI\Http\Resources\Tickets;

use AriyaTech\DynamicUI\Models\Ticket\Ticket;
use AriyaTech\DynamicUI\Models\Ticket\TicketMessage;
use AriyaTech\DynamicUI\Support\Tickets\TicketOptions;
use AriyaTech\DynamicUI\Support\Tickets\TicketParticipant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One timeline entry. `is_mine` is decided here, against the signed-in user, so
 * the frontend never has to compare morph types to know which side to draw a
 * bubble on — the comparison it used to do by `sender.role` broke the moment a
 * host's agents and owners were the same model.
 *
 * @mixin TicketMessage
 */
class TicketMessageResource extends JsonResource
{
    public ?Model $viewer = null;

    public function viewer(?Model $viewer): static
    {
        $this->viewer = $viewer;

        return $this;
    }

    public function toArray(Request $request): array
    {
        $meta = (array) ($this->meta ?? []);

        return [
            'id'          => $this->id,
            'side'        => $this->side,
            'body'        => $this->body,
            'is_internal' => (bool) $this->is_internal,
            'is_mine'     => $this->side !== Ticket::SIDE_SYSTEM && $this->resource->isFrom($this->viewer),
            'sender'      => $this->sender_type
                ? TicketParticipant::describe($this->relationLoaded('sender') ? $this->sender : null, $this->sender_type, $this->sender_id)
                : null,
            // A status change, rendered by the frontend in the viewer's language.
            'event'       => ($meta['event'] ?? null) === 'status' ? [
                'type'       => 'status',
                'from'       => $meta['from'] ?? null,
                'to'         => $meta['to'] ?? null,
                'from_label' => TicketOptions::statusLabel($meta['from'] ?? null),
                'to_label'   => TicketOptions::statusLabel($meta['to'] ?? null),
            ] : null,
            // How it was written, when dictated: `{language, engine}`.
            'voice'       => $meta['voice'] ?? null,
            'created_at'  => $this->created_at,
        ];
    }
}
