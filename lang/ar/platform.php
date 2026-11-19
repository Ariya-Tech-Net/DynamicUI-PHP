<?php

// شاشة إعدادات المنصة (ALLOW_EDIT_PLATFORM_SETTING).
return [
    'title'         => 'إعدادات المنصة',
    'sidebar_group' => 'الإعدادات',
    'save'          => 'حفظ',
    'updated'       => 'تم حفظ إعدادات المنصة',
    'no_preset'     => 'الافتراضي (ألوان التطبيق نفسه)',
    'default_ui_theme' => 'المظهر الافتراضي',
    'ui_themes'     => [
        'vibrant'  => 'حيوي',
        'soft'     => 'ناعم',
        'minimal'  => 'بسيط',
        'material' => 'ماتريال',
        'laravel'  => 'لارافيل',
        'shadcn'   => 'شادسي إن',
        'fluent'   => 'فلونت',
    ],

    'ui_theme_descriptions' => [
        'default'  => 'المظهر القياسي — مطابق لـ«حيوي»',
        'vibrant'  => 'تدرّجات بلون الهوية، حدود ناعمة سميكة، رؤوس ملوّنة',
        'soft'     => 'زوايا دائرية ومساحات مريحة وظلال خفيفة',
        'minimal'  => 'مسطّح بحدود رفيعة ودون أي زخرفة',
        'material' => 'ماتريال 3: حقول معبّأة، عناوين عائمة، أزرار دائرية',
        'laravel'  => 'بريز / جيت ستريم: حقول واضحة وأزرار بأحرف كبيرة',
        'shadcn'   => 'ألوان محايدة، خطوط رفيعة، إطار تركيز ناعم',
        'fluent'   => 'مايكروسوفت فلونت 2: حقول بخط سفلي، هادئ ومكثّف',
    ],

    'group_general'  => 'عام',
    'group_theme'    => 'المظهر',
    'group_branding' => 'الهوية',

    'group_encryption' => 'التشفير',
    'group_dashboard' => 'لوحة التحكم',

    'fields' => [
        'encryption_text'       => 'تشفير الطلبات والاستجابات',
        'encryption_multipart'  => 'تشفير رفع الملفات (يستخدم ذاكرة أكبر مع الملفات الكبيرة)',
        'encryption_hide_paths' => 'إخفاء مسارات الواجهة البرمجية عن الشبكة',
        'dashboard_server_status' => 'إظهار حالة الخادم (المعالج، الذاكرة، القرص) في لوحة التحكم',
        'platform_name'       => 'اسم المنصة',
        'contact_email'       => 'البريد الإلكتروني للتواصل',
        'contact_phone'       => 'هاتف التواصل',
        'contact_address'     => 'العنوان',
        'contact_hours'       => 'ساعات الدعم',
        'theme_preset'        => 'نمط الألوان',
        'theme_ui'            => 'نمط الواجهة',
        'branding_logo'       => 'الشعار',
        'branding_logo_dark'  => 'الشعار (الوضع الداكن)',
        'branding_icon'       => 'الأيقونة / أيقونة المتصفح',
        'branding_icon_dark'  => 'الأيقونة / أيقونة المتصفح (الوضع الداكن)',
    ],
];
