<?php

namespace AriyaTech\DynamicUI\Support;

use AriyaTech\DynamicUI\Contracts\PageResolver;
use AriyaTech\DynamicUI\Models\Page\DynamicPage;
use Illuminate\Http\Request;

/**
 * The default {@see PageResolver}: a pattern → handler map in
 * `config('dynamic-ui.pages.resolvers')`.
 *
 *   'resolvers' => [
 *       'products'          => [ProductPages::class, 'index'],
 *       'products/create'   => [ProductPages::class, 'create'],
 *       'products/{id}'     => [ProductPages::class, 'show'],
 *       'products/{id}/edit'=> [ProductPages::class, 'edit'],
 *       'terms'             => fn () => DynamicPage::html(view('legal.terms')->render()),
 *   ],
 *
 * A handler receives the matched placeholders as its first arguments, then the
 * request: `show(string $id, Request $request)`. It returns a DynamicPage, or null
 * for "not this one after all" — a product id that doesn't exist should return null
 * so the frontend 404s, rather than rendering an empty page.
 *
 * Patterns are matched in DECLARATION ORDER, first hit wins, so put concrete paths
 * above placeholder ones: `products/create` before `products/{id}`, or the literal
 * "create" gets captured as an id.
 *
 * `{id}` matches ONE path segment, never a slash — the same rule Laravel's own
 * router uses, so `products/{id}` does not swallow `products/9/edit`.
 */
class ConfigPageResolver implements PageResolver {

    public function resolve(string $path, Request $request): ?DynamicPage
    {
        $needle = trim($path, '/');

        foreach ((array) config('dynamic-ui.pages.resolvers', []) as $pattern => $handler)
        {
            $parameters = $this->match((string) $pattern, $needle);

            if ($parameters === null)
            {
                continue;
            }

            $page = $this->call($handler, array_values($parameters), $request);

            // A handler that returns null has declined — keep looking rather than
            // 404ing immediately, so a catch-all pattern can sit below specific ones.
            if ($page instanceof DynamicPage)
            {
                return $page;
            }
        }

        return null;
    }

    /**
     * The placeholder values when `$pattern` matches `$path`, or null when it does
     * not. An empty array is a match with no placeholders — which is why this
     * returns null rather than [] for "no match".
     */
    private function match(string $pattern, string $path): ?array
    {
        $pattern = trim($pattern, '/');

        // Escape first, then re-open the placeholders: the pattern is config, but it
        // is still a string being compiled into a regex, and a stray `(` in it would
        // otherwise be a fatal error at request time rather than a typo that fails to
        // match. `[^/]+` keeps a placeholder to one segment.
        $regex = preg_quote($pattern, '#');
        $regex = preg_replace('#\\\{([a-zA-Z_][a-zA-Z0-9_]*)\\\}#', '(?P<$1>[^/]+)', $regex);

        if (! preg_match('#^' . $regex . '$#', $path, $matches))
        {
            return null;
        }

        // Named captures only — preg_match also returns them positionally, and
        // passing both would hand the handler every argument twice.
        return array_filter($matches, 'is_string', ARRAY_FILTER_USE_KEY);
    }

    /** Invoke a handler: a callable, a [class, method] pair, or an invokable class. */
    private function call(mixed $handler, array $parameters, Request $request): ?DynamicPage
    {
        if (is_string($handler) && class_exists($handler))
        {
            $handler = app($handler);
        }

        if (is_array($handler) && is_string($handler[0] ?? null) && class_exists($handler[0]))
        {
            $handler = [app($handler[0]), $handler[1]];
        }

        if (! is_callable($handler))
        {
            return null;
        }

        return $handler(...[...$parameters, $request]);
    }
}
