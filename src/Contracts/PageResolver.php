<?php

namespace AriyaTech\DynamicUI\Contracts;

use AriyaTech\DynamicUI\Models\Page\DynamicPage;
use Illuminate\Http\Request;

/**
 * Turns a frontend URL into the page that should render there
 * (NUXT_INTEGRATION.md §10).
 *
 * The default binding is {@see \AriyaTech\DynamicUI\Support\ConfigPageResolver},
 * which reads a pattern → handler map out of `config('dynamic-ui.pages.resolvers')`.
 * An app whose routes live in the database (a CMS, a per-tenant menu) binds its own
 * instead — the provider uses `bindIf`, so a host binding registered first wins:
 *
 *   $this->app->bind(PageResolver::class, DatabasePageResolver::class);
 */
interface PageResolver {

    /**
     * The page at `$path`, or null when there is none.
     *
     * `$path` is the SPA path with any locale prefix already stripped — `/products/42`,
     * never `/ar/products/42` — so a resolver never has to know the frontend's i18n
     * strategy. It always starts with a slash.
     *
     * Returning null produces a 404, which is the whole point of the endpoint: the
     * frontend asks before showing its own 404, so "no page" must be expressible
     * without throwing. Throw only for real failures.
     */
    public function resolve(string $path, Request $request): ?DynamicPage;
}
