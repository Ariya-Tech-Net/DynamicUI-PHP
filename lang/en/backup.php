<?php

// The Telegram database-backup settings screen.
return [
    'title'            => 'Database backup',
    'is_enabled'       => 'Send automatic backups',
    'telegram_token'   => 'Telegram bot token',
    'telegram_chat_id' => 'Telegram chat ID',
    'per_day'          => 'Backups per day',
    'keep_last'        => 'Backups to keep in the chat',

    // Shown in place of the stored token, which is never sent to the browser.
    'token_set'   => 'A token is saved — leave blank to keep it',
    'token_unset' => 'Using the token from the server configuration',

    'keep_last_hint' => '0 keeps every backup',

    'per_day_option' => '{1} Once a day|{2} Twice a day|[3,*] :count times a day',

    'updated' => 'Backup settings saved',
];
