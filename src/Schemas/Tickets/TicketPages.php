<?php

namespace AriyaTech\DynamicUI\Schemas\Tickets;

use AriyaTech\DynamicUI\enums\LucideIcons;
use AriyaTech\DynamicUI\Models\Page\DynamicPage;
use AriyaTech\DynamicUI\Support\Tickets\TicketPortal;

/**
 * §10 resolver for the agent inbox — registered by the service provider under
 * `dynamic-ui.tickets.page.path` when tickets are enabled and an agent portal
 * exists. The thread itself is not a dynamic page: it is a conversation, rendered
 * by the frontend's `<DuiTicketThread>`, not a schema.
 */
class TicketPages
{
    public function index(): ?DynamicPage
    {
        $portal = TicketPortal::defaultAgent();

        // Declining (null → 404) rather than describing a table whose rows the API
        // would refuse — the resolve route's middleware may be looser than the
        // portal's.
        if (! $portal || ! $portal->allows())
        {
            return null;
        }

        return DynamicPage::table(TicketTable::build($portal), $portal->route('index'), 'tickets')
            ->title(trans('dynamic-ui::tickets.title'))
            ->icon(LucideIcons::LifeBuoy)
            ->layout(config('dynamic-ui.tickets.page.layout') ?: null);
    }
}
