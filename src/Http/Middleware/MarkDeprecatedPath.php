<?php

namespace AriyaTech\DynamicUI\Http\Middleware;

use AriyaTech\DynamicUI\Support\ApiVersion;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A pre-versioning path (`/api/platform`): served as the current version, and
 * says so — `Deprecation: true` and a `Link` to the same URL under the current
 * version, so a client log points straight at what to call instead.
 */
class MarkDeprecatedPath
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $version = ApiVersion::current();

        $response->headers->set('X-API-Version', $version);
        $response->headers->set('Deprecation', 'true');
        $response->headers->set(
            'Link',
            '<' . $request->getSchemeAndHttpHost() . ApiVersion::path($request->getPathInfo(), $version) . '>; rel="successor-version"',
            false,
        );

        return $response;
    }
}
