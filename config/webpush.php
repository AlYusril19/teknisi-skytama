<?php

/*
| Notifikasi push web (absensi tahap A4, docs/RANCANGAN-ABSENSI.md). Kunci dibuat sekali dengan `php artisan absen:vapid`
| lalu disalin ke .env. Bila kosong, push dilewati tanpa error (pesan tetap masuk lonceng web).
*/
return [
    'public_key' => env('VAPID_PUBLIC_KEY'),
    'private_key' => env('VAPID_PRIVATE_KEY'),
    // kontak pengirim untuk layanan push (mailto: atau URL situs)
    'subject' => env('VAPID_SUBJECT', env('APP_URL', 'https://localhost')),
];
