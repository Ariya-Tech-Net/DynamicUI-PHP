<?php

namespace AriyaTech\DynamicUI\Events\Tickets;

use AriyaTech\DynamicUI\Models\Ticket\Ticket;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A ticket missed a deadline — `$kind` is `response` (nobody answered in time) or
 * `resolution`. Fired once per ticket per kind by `dynamic-ui:tickets-sla`; listen to
 * alert your agents.
 */
class TicketSlaBreached
{
    use Dispatchable;

    public function __construct(
        public readonly Ticket $ticket,
        public readonly string $kind,
    ) {
    }
}
