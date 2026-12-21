<?php

/*
 * Modul monitoring jaringan (NMS) — docs/RANCANGAN-NMS.md.
 *
 * Kredensial di sini KHUSUS baca (SNMP read-only). Web teknisi tidak pernah memakai akses write
 * router / Billing untuk monitoring. Isi di .env server, jangan di repo.
 */
return [
    // Saklar utama. Mati = menu tersembunyi, halaman menampilkan "belum aktif", scheduler tidak mengumpulkan data.
    'aktif' => (bool) env('NMS_AKTIF', false),

    // Jenis probe yang dijalankan tiap putaran (urutan penting: ping dulu, lalu SNMP).
    // Tambah probe baru = kelas baru yang mengimplementasikan App\Nms\Probe\Probe.
    'probe' => [
        App\Nms\Probe\ProbePing::class,
        App\Nms\Probe\ProbeSnmp::class,
        App\Nms\Probe\ProbeMikrotik::class,       // Tahap 1b, saklar NMS_PROBE_MIKROTIK
        App\Nms\Probe\ProbePppoe::class,          // Tahap 2, saklar NMS_PPPOE_AKTIF
        App\Nms\Probe\ProbePingPelanggan::class,  // Tahap 3, saklar NMS_PING_PELANGGAN
        App\Nms\Probe\ProbeMitra::class,          // mitra dedicated IP statis, saklar NMS_MITRA_AKTIF
    ],

    // Mitra dedicated IP statis (PTP per VLAN). Daftar dari Billing (type=dedicated, key read-only di bawah),
    // VLAN dicocokkan otomatis lewat subnet IP interface router (SNMP ipAddrTable), bisa dipilih manual.
    // Ping dari server; VLAN down / ping gagal saat router hidup = kejadian "Mitra dedicated down".
    'mitra' => [
        'aktif' => (bool) env('NMS_MITRA_AKTIF', false),
        'ping' => (bool) env('NMS_MITRA_PING', true),
        'jumlah' => (int) env('NMS_MITRA_PING_JUMLAH', 3),
        'ambang_latensi_ms' => (float) env('NMS_MITRA_AMBANG_MS', 50),
        'ambang_loss_persen' => (float) env('NMS_MITRA_AMBANG_LOSS', 10),
        'live_detik' => 300,
    ],

    // Tahap 1b: uji internet per ISP. Router induk menjalankan /ping ke target lewat jalur ISP tertentu
    // (routing-table / interface / src-address diisi per ISP di Kelola). User MikroTik KHUSUS BACA: group dengan policy read,api,test.
    'mikrotik' => [
        'aktif' => (bool) env('NMS_PROBE_MIKROTIK', false),
        'user' => env('NMS_MIKROTIK_USER'),
        'password' => env('NMS_MIKROTIK_PASSWORD'),
        'port' => (int) env('NMS_MIKROTIK_PORT', 8728),          // 8729 bila NMS_MIKROTIK_TLS=true (api-ssl)
        'tls' => (bool) env('NMS_MIKROTIK_TLS', false),
        'timeout' => (int) env('NMS_MIKROTIK_TIMEOUT', 5),        // detik koneksi & baca
        'target' => env('NMS_UJI_TARGET', '8.8.8.8'),
        'jumlah' => (int) env('NMS_UJI_JUMLAH', 3),
        // ping antar router per link (ujung A → IP ujung B lewat interface link), ikut koneksi API yang sama
        'ping_link' => (bool) env('NMS_PING_LINK', true),
        // baca daftar VLAN (/interface/vlan, hanya baca) tiap router ujung link, untuk keterangan jalur VLAN di peta
        'vlan' => (bool) env('NMS_MIKROTIK_VLAN', true),
        'vlan_menit' => 60,                                         // dibaca ulang paling sering tiap sekian menit per router
    ],

    // Notifikasi Telegram NMS: dikirim langsung lewat Bot API (scheduler tidak punya token login Gudang).
    // Aktif/nonaktif, chat tujuan & jenis kejadian diatur di halaman NMS → Kelola (tabel pengaturan, kunci nms_notif_*).
    'telegram' => [
        'bot_token' => env('NMS_TELEGRAM_BOT_TOKEN'),
        'timeout' => 10,
    ],

    // Tahap 2: bandwidth per pelanggan PPPoE dari interface dinamis <pppoe-user> (dibaca sekali bersama SNMP router).
    'pppoe' => [
        'aktif' => (bool) env('NMS_PPPOE_AKTIF', false),
        'simpan_mentah_jam' => (int) env('NMS_PPPOE_SIMPAN_MENTAH_JAM', 48),
        'simpan_jam_hari' => (int) env('NMS_PPPOE_SIMPAN_JAM_HARI', 35),
        'simpan_harian_hari' => (int) env('NMS_PPPOE_SIMPAN_HARIAN_HARI', 400),
        'live_detik' => 300,                                 // grafik live per pelanggan berhenti otomatis setelah ini
    ],

    // Peta pelanggan PPPoE per OLT → PON → ODC → ODP (docs/RANCANGAN-NMS-PETA-PELANGGAN.md). Butuh NMS_PPPOE_AKTIF.
    // ODP down = semua pelanggan dipantau offline (min pelanggan) selama sekian putaran berturut-turut (anti-kedip).
    'titik' => [
        'aktif' => (bool) env('NMS_PETA_PELANGGAN', false),
        'min_pelanggan' => (int) env('NMS_ODP_MIN_PELANGGAN', 2),
        'putaran' => (int) env('NMS_TITIK_PUTARAN', 2),
    ],

    // Tahap 3: ping kualitas per pelanggan (IP PPPoE dari Billing). Hanya indikator kualitas, bukan penentu down.
    'ping_pelanggan' => [
        'aktif' => (bool) env('NMS_PING_PELANGGAN', false),
        'jumlah' => (int) env('NMS_PING_PELANGGAN_JUMLAH', 3),
        'paralel' => (int) env('NMS_PING_PELANGGAN_PARALEL', 50),
        'maks' => (int) env('NMS_PING_PELANGGAN_MAKS', 1000),
        'ambang_latensi_ms' => (float) env('NMS_PING_PELANGGAN_AMBANG_MS', 80),
        'ambang_loss_persen' => (float) env('NMS_PING_PELANGGAN_AMBANG_LOSS', 10),
    ],

    // Nama pelanggan & IP PPPoE dari Billing lewat Klien API KHUSUS BACA (izin network.monitoring.view saja).
    // Terpisah dari BILLING_API_KEY. Kosong = PPPoE tetap tampil dengan username saja, ping pelanggan tidak jalan.
    'billing' => [
        'key' => env('NMS_BILLING_API_KEY'),
        'cache_detik' => 240,
    ],

    'ping' => [
        'jumlah' => (int) env('NMS_PING_JUMLAH', 3),       // paket per target
        'timeout' => (int) env('NMS_PING_TIMEOUT', 1),     // detik per paket
        'paralel' => (int) env('NMS_PING_PARALEL', 20),    // proses ping bersamaan
        'binary' => env('NMS_PING_BINARY'),                // kosong = cari otomatis (/usr/bin/ping, C:\Windows\System32\PING.EXE)
    ],

    // Mode live peta: trafik link & WAN ISP dibaca langsung lewat SNMP GET tiap beberapa detik selama peta dibuka.
    // Hanya untuk tampilan (tidak disimpan); status & ping tetap dari putaran 5 menit. Mati = peta seperti sebelumnya.
    'peta_live' => [
        'aktif' => (bool) env('NMS_PETA_LIVE', false),
        'interval_bawaan' => 10,                         // detik; pilihan di peta: 5 / 10 / 30 / 60
        'pilihan' => [5, 10, 30, 60],
        'henti_menit' => 15,                             // berhenti sendiri bila tidak ada aktivitas di halaman selama ini
        'timeout_ms' => (int) env('NMS_PETA_LIVE_TIMEOUT_MS', 800), // per router; router lambat dilewati
    ],

    'snmp' => [
        // Bawaan semua perangkat; tiap perangkat boleh menimpa community / versi di halaman Kelola.
        'versi' => env('NMS_SNMP_VERSI', '2c'),            // 2c | 3
        'community' => env('NMS_SNMP_COMMUNITY'),          // community READ-ONLY (v2c)
        'v3_user' => env('NMS_SNMP_V3_USER'),
        'v3_level' => env('NMS_SNMP_V3_LEVEL', 'authPriv'), // noAuthNoPriv | authNoPriv | authPriv
        'v3_auth_proto' => env('NMS_SNMP_V3_AUTH_PROTO', 'SHA'),
        'v3_auth_pass' => env('NMS_SNMP_V3_AUTH_PASS'),
        'v3_priv_proto' => env('NMS_SNMP_V3_PRIV_PROTO', 'AES'),
        'v3_priv_pass' => env('NMS_SNMP_V3_PRIV_PASS'),
        'timeout_ms' => (int) env('NMS_SNMP_TIMEOUT_MS', 1500),
        'retry' => (int) env('NMS_SNMP_RETRY', 1),
    ],

    // Batas kerja per putaran supaya server tidak berat.
    'batas_detik' => (int) env('NMS_BATAS_DETIK', 150),
    'maks_perangkat' => (int) env('NMS_MAKS_PERANGKAT', 200),
    'interval_menit' => 5,

    // Lama simpan data.
    'simpan_mentah_jam' => (int) env('NMS_SIMPAN_MENTAH_JAM', 48),
    'simpan_jam_hari' => (int) env('NMS_SIMPAN_JAM_HARI', 35),
    'simpan_harian_hari' => (int) env('NMS_SIMPAN_HARIAN_HARI', 400),

    // Ambang status.
    'ambang_latensi_ms' => (float) env('NMS_AMBANG_LATENSI_MS', 100),
    'ambang_loss_persen' => (float) env('NMS_AMBANG_LOSS', 20),
    // ISP dianggap "membawa trafik" bila trafik interface WAN-nya di atas ini (kbps, masuk + keluar).
    'ambang_trafik_isp_kbps' => (float) env('NMS_AMBANG_TRAFIK_ISP_KBPS', 64),
];
