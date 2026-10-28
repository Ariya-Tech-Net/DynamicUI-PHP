<?php

namespace AriyaTech\DynamicUI\Http\Middleware;

use AriyaTech\DynamicUI\Support\Tickets\TicketPortal;
use Closure;
use Illuminate\Http\Request;

/**
 * Pins a request to one ticket portal — `ResolveTicketPortal:customer`.
 *
 * The portal is a ROUTE property, decided where the route is registered, and the
 * controllers read it from here. It is never a request parameter: a portal in the
 * query string would let a customer's token ask the agent endpoints for every
 * ticket in the system.
 *
 * Also applies the portal's optional Gate ability, so a denied user gets a 403
 * before any controller runs.
 */
class ResolveTicketPortal
{
    public function handle(Request $request, Closure $next, string $portal)
    {
        $resolved = TicketPortal::find($portal);

        if (! $resolved)
        {
            abort(404);
        }

        if (! $resolved->allows())
        {
            abort(403);
        }

        $request->attributes->set(TicketPortal::REQUEST_ATTRIBUTE, $resolved);

        return $next($request);
    }
}
