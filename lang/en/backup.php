<?php

// The Telegram database-backup settings screen.
return [
    'title'            => 'Database backup',
    'is_enabled'       => 'Send automatic backups',
    'telegram_token'   => 'Telegram bot token',
    'telegram_chat_id' => 'Telegram chat ID',
    'times'            => 'Send at',
    'zip_password'     => 'Archive password',
    'keep_last'        => 'Backups to keep in the chat',

    // Shown in place of the stored secrets, which are never sent to the browser.
    'token_set'      => 'A token is saved - leave blank to keep it',
    'token_unset'    => 'Using the token from the server configuration',
    'password_set'   => 'A password is saved - leave blank to keep it, "-" to remove it',
    'password_unset' => 'No password - the dump is sent unencrypted',

    'times_hint'     => 'e.g. 2:30 am, 7:00 pm, 8pm',
    'keep_last_hint' => '0 keeps every backup',

    'updated' => 'Backup settings saved',
];
