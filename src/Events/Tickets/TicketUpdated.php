<?php

namespace AriyaTech\DynamicUI\Events\Tickets;

use AriyaTech\DynamicUI\Models\Ticket\Ticket;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Status, priority, category or assignee changed.
 *
 * `$changes` is `[column => [from, to]]`, holding only what actually changed —
 * so a listener can tell "resolved" from "re-prioritised" without diffing.
 */
class TicketUpdated
{
    use Dispatchable;

    /** @param array<string, array{0: mixed, 1: mixed}> $changes */
    public function __construct(
        public readonly Ticket $ticket,
        public readonly array  $changes,
        public readonly ?Model $actor = null,
    ) {
    }
}
