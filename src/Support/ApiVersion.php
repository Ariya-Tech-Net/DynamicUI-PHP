<?php

namespace AriyaTech\DynamicUI\Support;

use AriyaTech\DynamicUI\Http\Middleware\MarkDeprecatedPath;
use AriyaTech\DynamicUI\Http\Middleware\StampApiVersion;
use Closure;

/**
 * Versions of the package's own public API — the platform brand (§11), dynamic
 * pages (§10), the ui-settings admin API and the standalone voice route.
 *
 * A version is a path segment right after `/api`: `/api/platform` is served as
 * `/api/v1/platform`. An installed mobile app keeps calling the URLs it was
 * built against for months, so a URL must say which contract it answers, and a
 * change that would break an old build ships as a new version instead.
 *
 *  - Every version in `dynamic-ui.api.versions` is mounted, oldest first. The
 *    FIRST keeps the route names the package always had (`dynamic-ui.platform`),
 *    so a host's `route()` calls now produce versioned URLs with no change;
 *    later versions are prefixed (`v2.dynamic-ui.platform`).
 *  - The pre-versioning paths stay registered (names `legacy.*`) while
 *    `dynamic-ui.api.legacy_paths` is on, answering as the CURRENT version with
 *    `Deprecation: true` and a `Link: rel="successor-version"` header.
 *  - Every response carries `X-API-Version`.
 *
 * Ticket portals (§16) are not mounted here: their prefix is the host's own
 * route space (`customer/tickets`), which the host versions itself — put the
 * version in the portal's `prefix` (`v1/customer/tickets`).
 */
final class ApiVersion
{
    /** @return list<string> oldest first */
    public static function all(): array
    {
        $versions = array_values(array_filter(
            (array) config('dynamic-ui.api.versions', ['v1']),
            static fn ($v) => is_string($v) && preg_match('/^v\d+$/', $v),
        ));

        return $versions ?: ['v1'];
    }

    public static function current(): string
    {
        $current = (string) config('dynamic-ui.api.current', 'v1');
        $all = self::all();

        return in_array($current, $all, true) ? $current : $all[array_key_last($all)];
    }

    public static function legacyEnabled(): bool
    {
        return (bool) config('dynamic-ui.api.legacy_paths', true);
    }

    /**
     * `/api/platform` → `/api/v1/platform`; a path outside `/api` gets the
     * version as its first segment (`/brand` → `/v1/brand`).
     */
    public static function path(string $path, string $version): string
    {
        $path = '/' . ltrim(trim($path), '/');

        if ($path === '/api' || str_starts_with($path, '/api/'))
        {
            return '/api/' . $version . substr($path, 4);
        }

        return '/' . $version . $path;
    }

    /**
     * Register a group of routes once per version, then once on the legacy
     * paths. `$register` receives a path mapper, the route-name prefix and the
     * middleware to add:
     *
     *     ApiVersion::mount(function (Closure $path, string $names, array $mw) {
     *         Route::middleware(['api', ...$mw])->get($path('/api/platform'), …)
     *             ->name($names . 'dynamic-ui.platform');
     *     });
     *
     * @param Closure(Closure(string): string, string, list<string>): void $register
     */
    public static function mount(Closure $register): void
    {
        foreach (self::all() as $i => $version)
        {
            $register(
                static fn (string $path) => self::path($path, $version),
                $i === 0 ? '' : $version . '.',
                [StampApiVersion::class . ':' . $version],
            );
        }

        if (self::legacyEnabled())
        {
            $register(
                static fn (string $path) => '/' . ltrim(trim($path), '/'),
                'legacy.',
                [MarkDeprecatedPath::class],
            );
        }
    }
}
