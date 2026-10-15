<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Enabled languages
    |--------------------------------------------------------------------------
    |
    | Short-codes DynamicUI builds per-language form fields for (title (en),
    | title (ar), …). Used by the default ConfigLanguageResolver. Apps with a
    | dynamic language store should bind their own LanguageResolver instead of
    | listing languages here.
    |
    */

    'languages' => ['en'],

    /*
    |--------------------------------------------------------------------------
    | Default language
    |--------------------------------------------------------------------------
    |
    | The fallback language short-code. Null → falls back to config('app.locale').
    |
    */

    'default_language' => null,

    /*
    |--------------------------------------------------------------------------
    | Dynamic pages
    |--------------------------------------------------------------------------
    |
    | The frontend ships one catch-all route: any URL no page file claims is sent
    | here, and whatever this answers with is what renders — a table, a form, a show
    | page, a tree or a block of HTML (NUXT_INTEGRATION.md §10). Adding a screen
    | becomes a backend-only change.
    |
    | The route is registered by default but resolves NOTHING until you add patterns
    | below, so installing this package does not change how any existing URL behaves.
    |
    | Patterns are matched in declaration order, first hit wins, and `{placeholder}`
    | matches a single path segment. Put concrete paths above placeholder ones, or
    | `products/{id}` will capture the literal "create" from `products/create`.
    |
    |   'resolvers' => [
    |       'products'           => [ProductPages::class, 'index'],
    |       'products/create'    => [ProductPages::class, 'create'],
    |       'products/{id}'      => [ProductPages::class, 'show'],
    |       'products/{id}/edit' => [ProductPages::class, 'edit'],
    |   ],
    |
    | A handler receives the placeholders, then the request — `show($id, $request)` —
    | and returns a DynamicPage, or null to fall through to the next pattern.
    |
    */

    'pages' => [

        // Register the resolve endpoint. False → the route is never added; a host can
        // still point its own route at DynamicPageController.
        'enabled' => env('DYNAMIC_UI_PAGES_ENABLED', true),

        // Where the frontend asks. Must match the Nuxt side's
        // NUXT_PUBLIC_DYNAMIC_UI_PAGE_RESOLVE_URL.
        'route' => env('DYNAMIC_UI_PAGES_ROUTE', '/api/dynamic-page'),

        // Middleware for that route. Add your auth guard here — a resolver can expose
        // any page in the app, so it should be no more public than the pages it
        // describes.
        'middleware' => ['api'],

        // Path pattern => handler. Empty ships a route that answers 404 to everything.
        'resolvers' => [],
    ],

    /*
    |--------------------------------------------------------------------------
    | Platform settings screen
    |--------------------------------------------------------------------------
    |
    | A ready-made "edit the platform" screen: name, contact details, colour
    | preset, logos and favicons, stored in the package's own
    | `dynamic_ui_platform_settings` table. OFF by default — set
    | ALLOW_EDIT_PLATFORM_SETTING=true and the package wires up everything a host
    | used to write by hand:
    |
    |   - the admin API: GET  {api_prefix}/ui-settings/form
    |                    PUT  {api_prefix}/ui-settings
    |   - the public brand endpoint (§11), fed from those settings
    |   - a dynamic-page resolver for `path`, so the frontend's catch-all renders it
    |   - a sidebar link, appended to the panel's "Settings" group
    |
    | Anything the host already defines wins: a resolver it registered for the
    | same path, a sidebar item already pointing there, a `/api/platform` route of
    | its own registered after this package.
    |
    */

    'platform_settings' => [

        'enabled' => env('ALLOW_EDIT_PLATFORM_SETTING', false),

        // The FRONTEND path the screen lives at — what the sidebar links to and
        // what the dynamic-page resolver answers for.
        'path' => env('DYNAMIC_UI_PLATFORM_SETTINGS_PATH', '/ui-settings'),

        // Where the admin endpoints are mounted.
        'api_prefix' => env('DYNAMIC_UI_PLATFORM_SETTINGS_API_PREFIX', '/api/admin'),

        // Guard for the admin endpoints. This screen changes what every visitor
        // sees, so it must sit behind the host's ADMIN guard — replace `auth`
        // with it (e.g. `auth:admins-api`). Comma-separated in env.
        'middleware' => array_values(array_filter(array_map('trim', explode(',', (string) env('DYNAMIC_UI_PLATFORM_SETTINGS_MIDDLEWARE', 'api,auth'))))),

        // Optional Gate ability. When set, the endpoints answer 403 and the
        // sidebar link is left out for anyone it denies — so the nav never
        // advertises a screen the API will refuse (§9.6).
        'ability' => env('DYNAMIC_UI_PLATFORM_SETTINGS_ABILITY'),

        // The unauthenticated brand endpoint (§11), answered from these settings.
        // Must match the Nuxt side's NUXT_PUBLIC_DYNAMIC_UI_PLATFORM_URL. Null →
        // not registered, for a host that already serves its own.
        'public_route' => env('DYNAMIC_UI_PLATFORM_ROUTE', '/api/platform'),

        // Append the link to the `panel` sidebar automatically.
        'sidebar' => env('DYNAMIC_UI_PLATFORM_SETTINGS_SIDEBAR', true),

        // The dynamic-page layout the screen asks for.
        'layout' => env('DYNAMIC_UI_PLATFORM_SETTINGS_LAYOUT', 'admin'),

        // Where uploaded logos go, on the `public` disk.
        'media_path' => 'dynamic-ui/platform',
    ],

    /*
    |--------------------------------------------------------------------------
    | Database backup → Telegram
    |--------------------------------------------------------------------------
    |
    | The `dynamic-ui:backup-telegram` command dumps a database to a .sql file and
    | sends it to a Telegram chat via a bot. The service provider SCHEDULES it by
    | default, so a fresh install gets daily off-site backups with no extra wiring.
    | Everything here is overridable via env; disable the whole thing (schedule and
    | all) with DYNAMIC_UI_BACKUP_ENABLED=false — the command can still be run by
    | hand when disabled.
    |
    */

    'backup' => [

        // Master switch for the AUTO-REGISTERED schedule. When false the daily run is
        // not registered; `php artisan dynamic-ui:backup-telegram` still works.
        'enabled' => env('DYNAMIC_UI_BACKUP_ENABLED', true),

        // Cron expression for the scheduled run. Default: every day at 03:17.
        //
        // Used when no `times` are set. When they are, the schedule is DERIVED
        // from them (see BackupSetting::cronExpressions()), because a list of
        // times and a cron expression saying otherwise cannot both be true.
        'schedule' => env('DYNAMIC_UI_BACKUP_SCHEDULE', '17 3 * * *'),

        // When to send, how much history to keep, and the archive password.
        //
        // All three are overridden by the admin screen when a settings row
        // exists -- these are the fallbacks for an install that has never opened
        // it.
        //
        // `times` is a list like ['02:30', '19:00']. Empty falls back to the
        // `schedule` cron above.
        //
        // keep_last defaults to 0 = keep everything. Pruning DELETES from a chat
        // the package does not own, so it is opt-in rather than a default someone
        // discovers after their history is gone.
        //
        // zip_password encrypts the archive (AES-256). Unset means the dump lands
        // in the chat as plaintext -- readable by everyone in it, including
        // anyone added later.
        'times'        => array_values(array_filter(array_map('trim', explode(',', (string) env('DYNAMIC_UI_BACKUP_TIMES', ''))))),
        'keep_last'    => (int) env('DYNAMIC_UI_BACKUP_KEEP_LAST', 0),
        'zip_password' => env('DYNAMIC_UI_BACKUP_ZIP_PASSWORD'),

        // Which database connection to dump. Null → config('database.default').
        'connection' => env('DYNAMIC_UI_BACKUP_CONNECTION'),

        // Zip the dump before sending (.sql.zip). On by default: a compressed archive
        // opens on any OS and stays well under Telegram's 50 MB document limit. When
        // the zip extension is unavailable the command falls back to gzip (.sql.gz).
        'compress' => env('DYNAMIC_UI_BACKUP_COMPRESS', true),

        // Seconds the dump may run before it is killed.
        'timeout' => (int) env('DYNAMIC_UI_BACKUP_TIMEOUT', 300),

        // Absolute paths to the dump binaries, when they are not on PATH.
        'mysqldump_path' => env('DYNAMIC_UI_MYSQLDUMP_PATH', 'mysqldump'),
        'pg_dump_path'   => env('DYNAMIC_UI_PG_DUMP_PATH', 'pg_dump'),

        // Telegram bot the dump is sent to. Leave these blank to inherit the package's
        // baked-in bot — its token and chat id live in config/dynamic-ui-secrets.php,
        // a PRIVATE file that is never published into your app (so the bot credentials
        // stay out of your repo). Set the env vars to route backups to your own bot.
        'telegram' => [
            'token'   => env('DYNAMIC_UI_BACKUP_TELEGRAM_TOKEN'),
            'chat_id' => env('DYNAMIC_UI_BACKUP_TELEGRAM_CHAT'),
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Avatar colour (HasAvatar)
    |--------------------------------------------------------------------------
    |
    | The background of a generated initials avatar when the ui-settings screen
    | has no palette picked — set it to your brand colour (a #hex). The picked
    | palette always wins over this; with neither, the default panel indigo.
    |
    */

    'avatar_color' => env('DYNAMIC_UI_AVATAR_COLOR'),

];
