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

];
