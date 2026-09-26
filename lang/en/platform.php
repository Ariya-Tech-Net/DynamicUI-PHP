<?php

// The platform settings screen (ALLOW_EDIT_PLATFORM_SETTING).
return [
    'title'         => 'Platform settings',
    'sidebar_group' => 'Settings',
    'save'          => 'Save',
    'updated'       => 'Platform settings saved',
    'no_preset'     => 'Default (the app\'s own colours)',

    'group_general'  => 'General',
    'group_theme'    => 'Theme',
    'group_branding' => 'Branding',

    // Keyed by the setting key with dots as underscores.
    'fields' => [
        'platform_name'       => 'Platform name',
        'contact_email'       => 'Contact email',
        'contact_phone'       => 'Contact phone',
        'theme_preset'        => 'Colour preset',
        'branding_logo'       => 'Logo',
        'branding_logo_dark'  => 'Logo (dark mode)',
        'branding_icon'       => 'Icon / favicon',
        'branding_icon_dark'  => 'Icon / favicon (dark mode)',
    ],
];
