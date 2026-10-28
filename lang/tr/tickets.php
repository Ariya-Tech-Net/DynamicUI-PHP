<?php

return [
    'title' => 'Destek talepleri',
    'new'   => 'Yeni talep',

    'statuses' => [
        'open'        => 'Açık',
        'in_progress' => 'İşlemde',
        'resolved'    => 'Çözüldü',
        'closed'      => 'Kapalı',
    ],

    'priorities' => [
        'low'    => 'Düşük',
        'normal' => 'Normal',
        'high'   => 'Yüksek',
        'urgent' => 'Acil',
    ],

    'categories' => [
        'general'   => 'Genel',
        'account'   => 'Hesap',
        'payment'   => 'Ödeme',
        'billing'   => 'Faturalandırma',
        'technical' => 'Teknik sorun',
        'order'     => 'Sipariş sorunu',
        'delivery'  => 'Teslimat',
        'feedback'  => 'Geri bildirim',
        'other'     => 'Diğer',
    ],

    'owners' => [
        'customer' => 'Müşteri',
        'driver'   => 'Sürücü',
        'user'     => 'Kullanıcı',
        'admin'    => 'Yönetici',
        'vendor'   => 'Satıcı',
        'store'    => 'Mağaza',
        'merchant' => 'Tüccar',
    ],

    'related' => [
        'order'   => 'Sipariş',
        'booking' => 'Rezervasyon',
        'product' => 'Ürün',
        'store'   => 'Mağaza',
    ],

    'sla' => [
        'on_track' => 'Zamanında',
        'due_soon' => 'Süre doluyor',
        'breached' => 'Süre aşıldı',
        'met'      => 'Karşılandı',
    ],

    'table' => [
        'reference'     => 'Talep no',
        'subject'       => 'Konu',
        'owner'         => 'Talep eden',
        'owner_type'    => 'Tür',
        'category'      => 'Kategori',
        'priority'      => 'Öncelik',
        'status'        => 'Durum',
        'assignee'      => 'Atanan',
        'last_activity' => 'Son etkinlik',
        'actions'       => 'İşlemler',
        'sla'           => 'SLA',
        'rating'        => 'Puan',
    ],

    'api' => [
        'created'            => 'Talebiniz oluşturuldu.',
        'reply_sent'         => 'Yanıtınız gönderildi.',
        'closed'             => 'Talep kapatıldı.',
        'updated'            => 'Talep güncellendi.',
        'deleted'            => 'Talep silindi.',
        'not_found'          => 'Talep bulunamadı.',
        'related_not_found'  => 'Bu kayıt bulunamadı.',
        'assignee_not_found' => 'Bu temsilci bulunamadı.',
        'rated'              => 'Geri bildiriminiz için teşekkürler!',
        'rate_only_resolved' => 'Bir talebi çözüldükten sonra puanlayabilirsiniz.',
    ],
];
