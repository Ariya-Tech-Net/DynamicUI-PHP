<?php

namespace AriyaTech\DynamicUI\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** `X-API-Version: <version>` on a versioned package route's response. */
class StampApiVersion
{
    public function handle(Request $request, Closure $next, string $version): Response
    {
        $response = $next($request);
        $response->headers->set('X-API-Version', $version);

        return $response;
    }
}
