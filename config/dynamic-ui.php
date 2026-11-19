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
    | Payload encryption
    |--------------------------------------------------------------------------
    |
    | AES-256-GCM on the requests and JSON responses of clients that opt in
    | (NUXT_INTEGRATION.md §17). Unset → nothing is encrypted and the middleware is
    | not even installed. `php artisan dynamic-ui:encryption-keys` generates the pair:
    | the private key goes here, and the public key becomes the frontend's
    | NUXT_PUBLIC_DYNAMIC_UI_ENCRYPTION_PUBLIC_KEY.
    |
    | This does NOT replace HTTPS, and it is not access control: anyone can encrypt to
    | the public key, and a browser's user can always see their own traffic.
    |
    | What gets encrypted is chosen on the platform settings screen, not here (§17.9).
    |
    */

    'encryption' => [
        'private_key' => env('DYNAMIC_UI_ENCRYPTION_PRIVATE_KEY'),

        // Seconds a request stays valid, and so how long its id is remembered in the
        // cache to stop a replay (§17.8). The default cache store has to be shared by
        // every API server. Long on purpose: see EncryptedPayloads::verifyStamp().
        'replay_window' => 86400,
    ],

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
    | API versions
    |--------------------------------------------------------------------------
    |
    | The package's own public routes — the platform brand (§11), dynamic pages
    | (§10), the ui-settings admin API and the voice route — are mounted under
    | `/api/{version}/…` for every version listed here, oldest first
    | (`/api/platform` → `/api/v1/platform`). The first version keeps the route
    | names the package always had; later ones are prefixed (`v2.…`).
    |
    | `legacy_paths` keeps the pre-versioning paths answering as `current`, with
    | `Deprecation` and `Link: rel="successor-version"` headers, so a deployed
    | frontend or app keeps working while it moves. Turn it off once no
    | traffic reaches them. Ticket portals (§16) are versioned by the host:
    | put the version in the portal's `prefix`.
    |
    */

    'api' => [
        'versions'     => array_values(array_filter(array_map('trim', explode(',', (string) env('DYNAMIC_UI_API_VERSIONS', 'v1'))))),
        'current'      => env('DYNAMIC_UI_API_VERSION', 'v1'),
        'legacy_paths' => (bool) env('DYNAMIC_UI_API_LEGACY_PATHS', true),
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

        // Seconds between polls of the dashboard's server-status card (§12.11), sent
        // with its URL on the brand payload. The card is switched on in ui-settings.
        'server_status_interval' => (int) env('DYNAMIC_UI_SERVER_STATUS_INTERVAL', 10),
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
    | Support tickets (§16)
    |--------------------------------------------------------------------------
    |
    | A complete ticket system: an owner (any model — customer, driver, user,
    | vendor) raises a ticket and talks to support; an agent (whatever model the
    | host's staff are) triages, assigns, replies and writes internal notes.
    | Stored in the package's `dynamic_ui_tickets` / `dynamic_ui_ticket_messages`.
    |
    | OFF by default. Turn it on, then declare one PORTAL per audience — each is a
    | route group behind that audience's guard:
    |
    |   'portals' => [
    |       'customer' => [
    |           'role'   => 'owner',             // sees only their own tickets
    |           'guard'  => 'customers-api',     // → middleware api + auth:customers-api
    |           'prefix' => 'customer/tickets',
    |       ],
    |       'admin' => [
    |           'role'        => 'agent',        // sees every ticket
    |           'guard'       => 'admins-api',
    |           'prefix'      => 'admin/tickets',
    |           'as'          => 'admin.tickets', // route names — keep the ones your
    |                                             // permission system already gates
    |           'middleware'  => ['api', 'auth:admins-api'], // replaces the guard default
    |           'ability'     => null,           // optional Gate ability → 403
    |           'ticket_link' => '/tickets/:id', // FRONTEND path of a thread
    |           'owner_links' => ['customer' => '/customers/:id/show'],
    |       ],
    |   ],
    |
    | Every route a portal gets is listed in Support/Tickets/TicketRoutes.php.
    |
    */

    'tickets' => [

        'enabled' => env('DYNAMIC_UI_TICKETS_ENABLED', false),

        // Host the ticket routes live on (the API host). Null → any host.
        'domain' => env('DYNAMIC_UI_TICKETS_DOMAIN'),

        'portals' => [],

        // The vocabularies. Statuses are the fixed workflow (open, in_progress,
        // resolved, closed); these two are yours. Labels come from
        // `dynamic-ui::tickets.categories.*` / `.priorities.*` — publish the
        // lang files to reword them or to label a value the package has no
        // string for.
        'categories'       => ['general', 'account', 'payment', 'technical', 'other'],
        'priorities'       => ['low', 'normal', 'high', 'urgent'],
        'default_category' => 'general',
        'default_priority' => 'normal',

        // What a ticket can be ABOUT. `owned_by` (owner kind => FK column) is what
        // stops a customer linking someone else's order — an owner of an unlisted
        // kind cannot link that type at all. See ConfigTicketRelatedResolver.
        //
        //   'order' => [
        //       'model'    => App\Models\Order::class,
        //       'label'    => 'reference',
        //       'owned_by' => ['customer' => 'customer_id'],
        //       'links'    => ['admin' => '/orders/:id/show', 'customer' => '/orders/:id'],
        //   ],
        'related' => [],

        // Legacy request fields naming a related record, for clients that predate
        // `related_type` / `related_id`: ['order_id' => 'order']. Checked exactly
        // like the generic pair.
        'related_aliases' => [],

        // The agent inbox as a dynamic page (§10): `path` is the frontend URL the
        // catch-all resolves, for `portal` (default: the first agent portal).
        'page' => [
            'path'   => env('DYNAMIC_UI_TICKETS_PATH', '/tickets'),
            'portal' => env('DYNAMIC_UI_TICKETS_AGENT_PORTAL'),
            'layout' => env('DYNAMIC_UI_TICKETS_LAYOUT', 'admin'),
        ],

        // Service levels per priority, in calendar hours from opening: the team's
        // first public reply, and the resolution. Off by default. When on, the
        // inbox shows each ticket's state, and `dynamic-ui:tickets-sla` (scheduled
        // every 15 min) fires TicketSlaBreached once per breach — listen to alert
        // your agents.
        'sla' => [
            'enabled' => env('DYNAMIC_UI_TICKETS_SLA', false),
            'targets' => [
                'urgent' => ['response' => 1, 'resolution' => 8],
                'high'   => ['response' => 4, 'resolution' => 24],
                'normal' => ['response' => 24, 'resolution' => 72],
                'low'    => ['response' => 48, 'resolution' => 168],
            ],
            // "Due soon": this share of the window or less is left.
            'warning_ratio' => 0.25,
        ],

        // Satisfaction: on the first resolution TicketRatingRequested fires (ask the
        // owner however you reach them) and the owner portal accepts
        // POST {ticket}/rating {rating: 1–5, comment?}.
        'csat' => [
            'enabled' => env('DYNAMIC_UI_TICKETS_CSAT', false),
        ],

        // A host's own pre-package `tickets` / `ticket_messages`, for
        // `php artisan dynamic-ui:tickets-import` (see ImportLegacyTickets):
        //   'agent_model'     => Admin::class,
        //   'assignee_column' => 'assigned_admin_id',
        //   'related'         => ['order_id' => Order::class],
        'legacy' => [],

        'per_page'         => 15,
        'max_subject'      => 150,
        'max_body'         => 5000,
        'reference_prefix' => 'T-',
    ],

    /*
    |--------------------------------------------------------------------------
    | Voice input
    |--------------------------------------------------------------------------
    |
    | Dictation into ticket messages and any dynamic form field marked
    | `->voice()`. The frontend uses the BROWSER's speech recogniser where it can
    | (free, instant, no audio leaves the device) and, for the languages listed in
    | `server_languages`, records the audio and sends it to a transcribe endpoint
    | backed by `driver`.
    |
    | Kurdish is the reason the server path exists: browsers do not reliably
    | dictate Central Kurdish (Sorani), while Google Speech-to-Text V2 lists
    | `ckb-IQ` on its `chirp` / `chirp_2` models. With no driver set, the server
    | languages are simply shown as unavailable.
    |
    */

    'voice' => [

        'enabled' => env('DYNAMIC_UI_VOICE_ENABLED', true),

        // null | 'google' | 'openai' — or bind your own SpeechTranscriber.
        'driver' => env('DYNAMIC_UI_VOICE_DRIVER'),

        // App language code => BCP-47 tag the recogniser is asked for.
        'languages' => [
            'en' => env('DYNAMIC_UI_VOICE_LOCALE_EN', 'en-US'),
            'ar' => env('DYNAMIC_UI_VOICE_LOCALE_AR', 'ar-IQ'),
            'ku' => env('DYNAMIC_UI_VOICE_LOCALE_KU', 'ckb-IQ'),
        ],

        // Codes the browser cannot dictate → recorded and sent to the server.
        'server_languages' => array_values(array_filter(array_map('trim', explode(',', (string) env('DYNAMIC_UI_VOICE_SERVER_LANGUAGES', 'ku'))))),

        // A standalone transcribe route for voice on ordinary dynamic forms
        // (e.g. /api/voice/transcribe). Null → not registered; the ticket portals
        // mount their own behind their own guard either way.
        'route'      => env('DYNAMIC_UI_VOICE_ROUTE'),
        'middleware' => array_values(array_filter(array_map('trim', explode(',', (string) env('DYNAMIC_UI_VOICE_MIDDLEWARE', 'api,auth'))))),

        // Every call is billed by the provider — keep it throttled. "" → none.
        'throttle'    => env('DYNAMIC_UI_VOICE_THROTTLE', '20,1'),
        'max_kb'      => (int) env('DYNAMIC_UI_VOICE_MAX_KB', 10240),
        // The frontend stops recording here — under Google's ~60s sync limit.
        'max_seconds' => (int) env('DYNAMIC_UI_VOICE_MAX_SECONDS', 55),

        'google' => [
            // Service-account key: a file path or the raw JSON.
            'credentials' => env('DYNAMIC_UI_VOICE_GOOGLE_CREDENTIALS'),
            'project'     => env('DYNAMIC_UI_VOICE_GOOGLE_PROJECT'),
            // ckb-IQ is region- AND model-specific; check Google's V2 language
            // table before changing either.
            'location'    => env('DYNAMIC_UI_VOICE_GOOGLE_LOCATION', 'asia-southeast1'),
            'model'       => env('DYNAMIC_UI_VOICE_GOOGLE_MODEL', 'chirp_2'),
            'timeout'     => 30,
        ],

        'openai' => [
            'key'      => env('DYNAMIC_UI_VOICE_OPENAI_KEY'),
            // Any OpenAI-compatible transcription API.
            'base_url' => env('DYNAMIC_UI_VOICE_OPENAI_BASE_URL', 'https://api.openai.com/v1'),
            'model'    => env('DYNAMIC_UI_VOICE_OPENAI_MODEL', 'gpt-4o-transcribe'),
            // App code => ISO-639-1 hint. Unlisted codes are sent with no hint.
            'languages' => ['en' => 'en', 'ar' => 'ar'],
            'timeout'  => 30,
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
