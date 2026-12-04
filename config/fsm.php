<?php

/*
| Aturan prioritas work order (lihat docs/RANCANGAN-FSM.md bagian 11).
| Rating pelanggan (1–10) dibaca dari Billing: GET /api/v1/customer-ratings.
*/
return [
    // Skor rating ≥ ini = pelanggan rating tinggi → admin mendapat saran "jadikan prioritas utama".
    'rating_tinggi' => (int) env('FSM_RATING_TINGGI', 8),

    // Saran rating hanya untuk jenis pekerjaan ini (gangguan).
    'jenis_saran_rating' => ['perbaikan'],

    // Pelanggan terdampak ≥ ini (atau sasaran desa) = gangguan massal: saran rating perorangan gugur,
    // urutan memakai peringkat blok.
    'ambang_massal' => (int) env('FSM_AMBANG_MASSAL', 5),

    // Pelanggan terdampak ≥ ini = URGEN: notifikasi Telegram ke teknisi & admin.
    'ambang_urgen' => (int) env('FSM_AMBANG_URGEN', 20),

    // Tiket terbuka dari satu desa mencapai angka ini = notifikasi "kemungkinan gangguan massal" ke admin.
    'tiket_massal' => (int) env('FSM_TIKET_MASSAL', 3),

    // Maksimal pelanggan yang dibaca ratingnya per desa (per halaman 100).
    'maks_rating_desa' => 500,
];
