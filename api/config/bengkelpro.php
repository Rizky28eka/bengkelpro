<?php

return [
    // Token akses berumur pendek; token pembaruan lebih panjang dan sekali pakai (diputar tiap pembaruan).
    'access_ttl_minutes' => (int) env('ACCESS_TOKEN_TTL_MINUTES', 15),
    'refresh_ttl_days' => (int) env('REFRESH_TOKEN_TTL_DAYS', 30),
    'login_max_attempts' => (int) env('LOGIN_MAX_ATTEMPTS', 5),

    // Alamat WebSocket yang dipakai peramban (di balik proxy berbeda dari alamat internal).
    'realtime_public' => [
        'host' => env('REVERB_PUBLIC_HOST', env('REVERB_HOST')),
        'port' => (int) env('REVERB_PUBLIC_PORT', env('REVERB_PORT', 443)),
        'scheme' => env('REVERB_PUBLIC_SCHEME', env('REVERB_SCHEME', 'https')),
    ],

    // Demo publik: tombol masuk per peran, data direset tiap malam, aksi akun dimatikan.
    'demo' => (bool) env('DEMO_MODE', false),

    // Kanal pesan ke pelanggan: off (bawaan) atau log (pengembangan). WhatsApp menyusul (T4.1).
    'messenger' => env('MESSENGER_DRIVER', 'off'),
    // Webhook WhatsApp (gaya Cloud API). Rahasia kosong berarti webhook menolak semua permintaan.
    'whatsapp' => [
        'app_secret' => (string) env('WHATSAPP_APP_SECRET', ''),
        'verify_token' => (string) env('WHATSAPP_VERIFY_TOKEN', ''),
    ],
    // Interval pengingat servis otomatis setelah order selesai.
    'reminder_interval_days' => (int) env('REMINDER_INTERVAL_DAYS', 90),
    'reminder_interval_km' => (int) env('REMINDER_INTERVAL_KM', 3000),

    // Penyimpanan objek privat (foto inspeksi, tanda tangan). Bawaan: disk lokal; ganti ke disk s3/R2 bila ada.
    'storage_disk' => env('OBJECT_STORAGE_DISK', 'local'),
    'file_url_minutes' => (int) env('FILE_URL_MINUTES', 10),
];
