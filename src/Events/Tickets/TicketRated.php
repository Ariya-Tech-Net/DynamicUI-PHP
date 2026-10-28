<?php

namespace AriyaTech\DynamicUI\Events\Tickets;

use AriyaTech\DynamicUI\Models\Ticket\Ticket;
use Illuminate\Foundation\Events\Dispatchable;

/** The owner rated the support they got (`csat_rating` 1–5, optional `csat_comment`). */
class TicketRated
{
    use Dispatchable;

    public function __construct(public readonly Ticket $ticket)
    {
    }
}
