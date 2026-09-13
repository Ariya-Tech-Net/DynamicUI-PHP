<?php

namespace AriyaTech\DynamicUI\Http\Controllers;

use AriyaTech\DynamicUI\Contracts\PageResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The endpoint the frontend's catch-all route calls (NUXT_INTEGRATION.md §10).
 *
 *   GET /api/dynamic-page?path=/products/42
 *   → 200 { "page": { "type": "show", "schema": { … } } }
 *   → 404 { "page": null, "message": "Page not found." }
 *
 * Registered by the service provider when `dynamic-ui.pages.enabled` is true. A host
 * that wants its own middleware stack or URL can leave that off and point a route of
 * its own at this class instead.
 */
class DynamicPageController {

    public function __invoke(Request $request, PageResolver $resolver): JsonResponse
    {
        $path = $this->normalizePath((string) $request->query('path', '/'));

        $page = $resolver->resolve($path, $request);

        if ($page === null)
        {
            // A real 404, not a 200 carrying an error. The frontend distinguishes
            // "no such page" from "the request failed" by status, and showing the
            // host's 404 for a backend outage would be a lie.
            //
            // `page: null` rides along because the contract accepts either signal,
            // and a host proxy that rewrites status codes still leaves the body.
            return response()->json([
                'page'    => null,
                'message' => 'Page not found.',
            ], 404);
        }

        return response()->json(['page' => $page->toArray()]);
    }

    /**
     * Normalize the requested path to the form a resolver expects: exactly one
     * leading slash, no trailing one, no query string, and no `..` segments.
     *
     * The query value is user input — a resolver pattern is matched against it, and
     * a host resolver may well use it to build a file path or a cache key, so it is
     * cleaned here rather than at each of those call sites.
     */
    private function normalizePath(string $path): string
    {
        // Drop anything after a `?` or `#`: some clients send the whole URL.
        $path = (string) preg_replace('/[?#].*$/', '', $path);

        // A full URL rather than a path — keep only its path component.
        if (preg_match('#^https?://#i', $path))
        {
            $path = (string) parse_url($path, PHP_URL_PATH);
        }

        $path = urldecode($path);

        // Collapse repeated slashes and strip traversal segments. `//evil.host` and
        // `/a/../../etc` both reduce to something a pattern can be matched against
        // without surprising the resolver behind it.
        $segments = array_values(array_filter(
            explode('/', $path),
            static fn (string $segment): bool => $segment !== '' && $segment !== '.' && $segment !== '..',
        ));

        return '/' . implode('/', $segments);
    }
}
