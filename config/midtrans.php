<?php

return [
    'server_key' => env('MIDTRANS_SERVER_KEY'),
    'signature_key' => env('MIDTRANS_SIGNATURE_KEY'), // Belum dipakai: status selalu ditanyakan langsung ke Midtrans
    'is_production' => (bool) env('MIDTRANS_IS_PRODUCTION', false),
    'notification_url' => env('MIDTRANS_NOTIF_URL'),
    'qr_expiry_minutes' => (int) env('MIDTRANS_QR_EXPIRY_MINUTES', 15),

    // Harus sama dengan paket di halaman Token & harga (dashboard/pricing.blade.php).
    'packages' => [
        'starter' => ['name' => 'Paket Starter', 'tokens' => 50, 'price' => 19000],
        'popular' => ['name' => 'Paket Populer', 'tokens' => 150, 'price' => 49000],
        'developer' => ['name' => 'Paket Developer', 'tokens' => 500, 'price' => 99000],
    ],
];
