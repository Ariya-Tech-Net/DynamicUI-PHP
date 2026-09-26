<?php

namespace AriyaTech\DynamicUI\Support;

use AriyaTech\DynamicUI\Models\Platform\PlatformSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Cached read/write access to `dynamic_ui_platform_settings`.
 *
 * Reads come from ONE cached key → value map, because the brand endpoint is hit
 * on every app start by every visitor (§11.2) and a query per request for data
 * that changes a few times a year is waste.
 *
 * Reads never throw. This is reached from the public brand endpoint and from
 * the sidebar, and a settings lookup must never be why a page cannot render —
 * least of all during `migrate`, before the table exists. A failure reads as
 * "nothing saved", and every caller already has a default for that.
 */
class PlatformSettings
{
    public const CACHE_KEY = 'dynamic-ui.platform_settings';

    /** @return array<string, mixed> */
    public static function all(): array
    {
        // No static memo in front of this: under Octane a static outlives the
        // request, and a worker would keep serving the brand from before another
        // worker's save.
        //
        // Not `rememberForever()`: the "no table yet" answer must NOT be cached.
        // An empty map cached before `migrate` ran would outlive the migration,
        // and every save after it would be invisible until someone cleared the
        // cache. So the table is checked on a miss only, and its absence is
        // returned without being stored.
        try
        {
            $cached = Cache::get(self::CACHE_KEY);

            if (is_array($cached))
            {
                return $cached;
            }

            if (! Schema::hasTable((new PlatformSetting())->getTable()))
            {
                return [];
            }

            $map = PlatformSetting::query()->pluck('value', 'key')->all();
            Cache::forever(self::CACHE_KEY, $map);

            return $map;
        }
        catch (Throwable)
        {
            return [];
        }
    }

    /**
     * The saved value, else the schema's default, else `$default`.
     *
     * A saved NULL counts as unset — clearing a field in the form stores null, and
     * that has to mean "back to the default", not "a platform named nothing".
     */
    public static function get(string $key, mixed $default = null): mixed
    {
        $value = self::all()[$key] ?? null;

        if ($value !== null && $value !== '')
        {
            return $value;
        }

        return PlatformSettingsSchema::find($key)['default'] ?? $default;
    }

    public static function put(string $key, mixed $value): void
    {
        PlatformSetting::query()->updateOrCreate(['key' => $key], ['value' => $value]);

        self::flush();
    }

    public static function flush(): void
    {
        try
        {
            Cache::forget(self::CACHE_KEY);
        }
        catch (Throwable)
        {
            // A cache store that is down must not fail a save that already landed.
        }
    }
}
