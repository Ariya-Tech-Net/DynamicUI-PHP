<?php

// The platform settings screen (ALLOW_EDIT_PLATFORM_SETTING).
return [
    'title'         => 'Platform settings',
    'sidebar_group' => 'Settings',
    'save'          => 'Save',
    'updated'       => 'Platform settings saved',
    'no_preset'     => 'Default (the app\'s own colours)',
    'default_ui_theme' => 'Default look',
    'ui_themes'     => [
        'vibrant'  => 'Vibrant',
        'soft'     => 'Soft',
        'minimal'  => 'Minimal',
        'material' => 'Material',
        'laravel'  => 'Laravel',
        'shadcn'   => 'Shadcn',
        'fluent'   => 'Fluent',
    ],

    'ui_theme_descriptions' => [
        'default'  => 'The standard look — the same as Vibrant',
        'vibrant'  => 'Brand gradients, thick soft borders, tinted headers',
        'soft'     => 'Rounded and airy, gentle shadows',
        'minimal'  => 'Flat, thin borders, nothing extra',
        'material' => 'Material 3: filled fields, floating labels, pill buttons',
        'laravel'  => 'Breeze / Jetstream: crisp inputs, uppercase buttons',
        'shadcn'   => 'Zinc neutrals, hairlines, a soft focus ring',
        'fluent'   => 'Microsoft Fluent 2: underlined fields, calm and dense',
    ],

    'group_general'  => 'General',
    'group_theme'    => 'Theme',
    'group_branding' => 'Branding',
    'group_encryption' => 'Encryption',
    'group_dashboard' => 'Dashboard',

    // Keyed by the setting key with dots as underscores.
    'fields' => [
        'platform_name'       => 'Platform name',
        'contact_email'       => 'Contact email',
        'contact_phone'       => 'Contact phone',
        'contact_address'     => 'Contact address',
        'contact_hours'       => 'Support hours',
        'theme_preset'        => 'Colour preset',
        'theme_ui'            => 'Interface style',
        'branding_logo'       => 'Logo',
        'branding_logo_dark'  => 'Logo (dark mode)',
        'branding_icon'       => 'Icon / favicon',
        'branding_icon_dark'  => 'Icon / favicon (dark mode)',
        'encryption_text'       => 'Encrypt requests and responses',
        'encryption_multipart'  => 'Encrypt file uploads (uses more memory on large files)',
        'encryption_hide_paths' => 'Hide API paths from the network',
        'dashboard_server_status' => 'Show server status (CPU, memory, disk) on the dashboard',
    ],
];
