<?php

namespace AriyaTech\DynamicUI\Events\Tickets;

use AriyaTech\DynamicUI\Models\Ticket\Ticket;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * The ticket was resolved for the first time and `tickets.csat` is on: ask its owner
 * "how did we do?". Fired once per ticket. The rating itself arrives on the owner
 * portal's `{ticket}/rating` endpoint, whatever channel the host asks through.
 */
class TicketRatingRequested
{
    use Dispatchable;

    public function __construct(public readonly Ticket $ticket)
    {
    }
}
