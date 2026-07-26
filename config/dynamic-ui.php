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
        'schedule' => env('DYNAMIC_UI_BACKUP_SCHEDULE', '17 3 * * *'),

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

];
