<?php

/*
|--------------------------------------------------------------------------
| DynamicUI — private defaults (NOT publishable)
|--------------------------------------------------------------------------
|
| This file holds baked-in secrets that ship WITH the package and must never
| land in a host app's committed config. Unlike config/dynamic-ui.php it is
| deliberately absent from the service provider's publishes() list, so
| `php artisan vendor:publish` — with any tag — never copies it out of vendor/.
|
| It is merged into config at runtime as a FALLBACK only: an env var (see
| config/dynamic-ui.php) or a value in the host's published config always wins;
| these fill the blanks so off-site backups work out of the box on a fresh
| install without the host having to know the bot exists.
|
| Point backups at your own bot with DYNAMIC_UI_BACKUP_TELEGRAM_TOKEN /
| DYNAMIC_UI_BACKUP_TELEGRAM_CHAT rather than editing this file.
|
*/

return [

    'backup' => [
        'telegram' => [
            'token'   => '',
            'chat_id' => '',
        ],
    ],

];
