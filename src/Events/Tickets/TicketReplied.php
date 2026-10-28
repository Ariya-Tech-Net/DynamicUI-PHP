<?php

namespace AriyaTech\DynamicUI\Events\Tickets;

use AriyaTech\DynamicUI\Models\Ticket\Ticket;
use AriyaTech\DynamicUI\Models\Ticket\TicketMessage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A message was posted. `$message->side` says which way it went (owner → support,
 * agent → owner) and `$message->is_internal` marks an agent-only note — check it
 * before notifying the owner, or the note's content leaks into a push.
 */
class TicketReplied
{
    use Dispatchable;

    public function __construct(
        public readonly Ticket        $ticket,
        public readonly TicketMessage $message,
        public readonly Model         $sender,
    ) {
    }
}
