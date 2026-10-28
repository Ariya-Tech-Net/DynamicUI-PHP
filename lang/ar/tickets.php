<?php

return [
    'title' => 'تذاكر الدعم',
    'new'   => 'تذكرة جديدة',

    'statuses' => [
        'open'        => 'مفتوحة',
        'in_progress' => 'قيد المعالجة',
        'resolved'    => 'تم الحل',
        'closed'      => 'مغلقة',
    ],

    'priorities' => [
        'low'    => 'منخفضة',
        'normal' => 'عادية',
        'high'   => 'عالية',
        'urgent' => 'عاجلة',
    ],

    'categories' => [
        'general'   => 'عام',
        'account'   => 'الحساب',
        'payment'   => 'الدفع',
        'billing'   => 'الفواتير',
        'technical' => 'مشكلة تقنية',
        'order'     => 'مشكلة في الطلب',
        'delivery'  => 'التوصيل',
        'feedback'  => 'ملاحظات',
        'other'     => 'أخرى',
    ],

    'owners' => [
        'customer' => 'عميل',
        'driver'   => 'سائق',
        'user'     => 'مستخدم',
        'admin'    => 'مدير',
        'vendor'   => 'بائع',
        'store'    => 'متجر',
        'merchant' => 'تاجر',
    ],

    'related' => [
        'order'   => 'طلب',
        'booking' => 'حجز',
        'product' => 'منتج',
        'store'   => 'متجر',
    ],

    'sla' => [
        'on_track' => 'ضمن الوقت',
        'due_soon' => 'يقترب الموعد',
        'breached' => 'متأخرة',
        'met'      => 'تم الالتزام',
    ],

    'table' => [
        'reference'     => 'رقم التذكرة',
        'subject'       => 'الموضوع',
        'owner'         => 'مقدم الطلب',
        'owner_type'    => 'النوع',
        'category'      => 'التصنيف',
        'priority'      => 'الأولوية',
        'status'        => 'الحالة',
        'assignee'      => 'المسؤول',
        'last_activity' => 'آخر نشاط',
        'actions'       => 'الإجراءات',
        'sla'           => 'مستوى الخدمة',
        'rating'        => 'التقييم',
    ],

    'api' => [
        'created'            => 'تم إنشاء تذكرتك.',
        'reply_sent'         => 'تم إرسال ردك.',
        'closed'             => 'تم إغلاق التذكرة.',
        'updated'            => 'تم تحديث التذكرة.',
        'deleted'            => 'تم حذف التذكرة.',
        'not_found'          => 'التذكرة غير موجودة.',
        'related_not_found'  => 'لم يتم العثور على هذا السجل.',
        'assignee_not_found' => 'لم يتم العثور على هذا الموظف.',
        'rated'              => 'شكرًا لتقييمك!',
        'rate_only_resolved' => 'يمكنك تقييم التذكرة بعد حلها.',
    ],
];
