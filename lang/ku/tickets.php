<?php

return [
    'title' => 'تیکێتەکانی پاڵپشتی',
    'new'   => 'تیکێتی نوێ',

    'statuses' => [
        'open'        => 'کراوە',
        'in_progress' => 'لە کاردایە',
        'resolved'    => 'چارەسەرکرا',
        'closed'      => 'داخراو',
    ],

    'priorities' => [
        'low'    => 'نزم',
        'normal' => 'ئاسایی',
        'high'   => 'بەرز',
        'urgent' => 'بەپەلە',
    ],

    'categories' => [
        'general'   => 'گشتی',
        'account'   => 'هەژمار',
        'payment'   => 'پارەدان',
        'billing'   => 'پسوولە',
        'technical' => 'کێشەی تەکنیکی',
        'order'     => 'کێشەی داواکاری',
        'delivery'  => 'گەیاندن',
        'feedback'  => 'ڕاوبۆچوون',
        'other'     => 'هی تر',
    ],

    'owners' => [
        'customer' => 'کڕیار',
        'driver'   => 'شۆفێر',
        'user'     => 'بەکارهێنەر',
        'admin'    => 'بەڕێوەبەر',
        'vendor'   => 'فرۆشیار',
        'store'    => 'فرۆشگا',
        'merchant' => 'بازرگان',
    ],

    'related' => [
        'order'   => 'داواکاری',
        'booking' => 'نۆرەگرتن',
        'product' => 'بەرهەم',
        'store'   => 'فرۆشگا',
    ],

    'sla' => [
        'on_track' => 'لە کاتی خۆیدا',
        'due_soon' => 'کات نزیکە',
        'breached' => 'دواکەوتوو',
        'met'      => 'جێبەجێکرا',
    ],

    'table' => [
        'reference'     => 'ژمارەی تیکێت',
        'subject'       => 'بابەت',
        'owner'         => 'نێرەر',
        'owner_type'    => 'جۆر',
        'category'      => 'پۆل',
        'priority'      => 'گرنگی',
        'status'        => 'دۆخ',
        'assignee'      => 'بەرپرس',
        'last_activity' => 'دوایین چالاکی',
        'actions'       => 'کردارەکان',
        'sla'           => 'ئاستی خزمەتگوزاری',
        'rating'        => 'هەڵسەنگاندن',
    ],

    'api' => [
        'created'            => 'تیکێتەکەت دروست کرا.',
        'reply_sent'         => 'وەڵامەکەت نێردرا.',
        'closed'             => 'تیکێتەکە داخرا.',
        'updated'            => 'تیکێت نوێ کرایەوە.',
        'deleted'            => 'تیکێت سڕایەوە.',
        'not_found'          => 'تیکێت نەدۆزرایەوە.',
        'related_not_found'  => 'ئەو تۆمارە نەدۆزرایەوە.',
        'assignee_not_found' => 'ئەو کارمەندە نەدۆزرایەوە.',
        'rated'              => 'سوپاس بۆ هەڵسەنگاندنەکەت!',
        'rate_only_resolved' => 'دوای چارەسەرکردنی تیکێتەکە دەتوانیت هەڵیسەنگێنیت.',
    ],
];
