<?php

namespace AriyaTech\DynamicUI\Events\Tickets;

use AriyaTech\DynamicUI\Models\Ticket\Ticket;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * An owner raised a ticket. Listen to notify support — the package sends nothing
 * itself, because only the host knows who its agents are and how they are reached.
 */
class TicketOpened
{
    use Dispatchable;

    public function __construct(
        public readonly Ticket $ticket,
        public readonly Model  $owner,
    ) {
    }
}
