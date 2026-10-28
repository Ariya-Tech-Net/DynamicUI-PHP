<?php

namespace AriyaTech\DynamicUI\Console\Commands;

use AriyaTech\DynamicUI\Support\Tickets\TicketSla;
use Illuminate\Console\Command;

/**
 * Announce tickets past their response or resolution deadline (TicketSlaBreached),
 * once per ticket per kind. Scheduled every 15 minutes by the service provider when
 * `dynamic-ui.tickets.sla.enabled` is on.
 */
class CheckTicketSla extends Command
{
    protected $signature = 'dynamic-ui:tickets-sla';

    protected $description = 'Announce support tickets that broke their SLA';

    public function handle(): int
    {
        if (! TicketSla::enabled())
        {
            $this->line('Ticket SLA is off (dynamic-ui.tickets.sla.enabled).');

            return self::SUCCESS;
        }

        $this->info('Announced ' . TicketSla::announceBreaches() . ' SLA breach(es).');

        return self::SUCCESS;
    }
}
