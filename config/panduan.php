<?php

/*
|--------------------------------------------------------------------------
| Isi halaman Panduan (/panduan)
|--------------------------------------------------------------------------
| Satu-satunya tempat isi panduan. Ubah teks di sini, tidak perlu menyentuh view.
| Dibaca oleh App\Services\Panduan.
|
| Tiap topik:
|   judul, ikon (boxicons), kelompok, ringkas
|   untuk      => siapa yang melihat topik ini:
|                 portal     : ['admin','teknisi','mitra'] (wajib)
|                 izin       : untuk portal admin, cukup punya SALAH SATU izin (kosong = semua admin)
|                 superadmin : true = hanya role superadmin (seperti menu Role & Akses)
|                 peran      : batasi ke role tertentu, mis. ['magang']
|   kata_kunci => kata lain / sinonim yang dipakai kotak cari (tidak ditampilkan)
|   langkah    => langkah bernomor. **teks** = tebal.
|   tips       => catatan singkat (opsional)
|   tautan     => tombol "Buka halamannya": [label, rute, portal?, izin?]; tampil hanya bila user berhak
|   bantuan    => pola nama route; tombol "?" di navbar halaman itu membuka topik ini
|   tur        => tur singkat di halaman asli: mulai = nama route halaman awal (atau null = halaman Panduan),
|                 langkah = [[el, teks]]. el = selektor CSS, atau '@rute:nama.route' = tautan ke route itu.
|                 Elemen yang tidak ada / tersembunyi dilewati otomatis. syarat = sama seperti di tautan.
|   syarat (tautan/tur): 'pesan' = menu Pesan boleh dipakai, 'absensi' = absensi sedang aktif.
| Lihat docs/DOKUMENTASI.md §14a.
*/

return [

    'kelompok' => [
        'mulai' => 'Mulai di sini',
        'pekerjaan' => 'Pekerjaan lapangan',
        'kehadiran' => 'Kehadiran & kinerja',
        'keuangan' => 'Keuangan',
        'mitra' => 'Layanan mitra',
        'admin' => 'Pengelolaan (admin)',
        'sistem' => 'Sistem',
        'akun' => 'Akun saya',
    ],

    // sinonim untuk kotak cari: kata yang diketik => kata lain yang ikut dicari
    'sinonim' => [
        'absen' => ['absensi', 'presensi', 'hadir', 'kehadiran', 'check in', 'masuk', 'pulang'],
        'wajah' => ['muka', 'selfie', 'face', 'kamera'],
        'laporan' => ['report', 'lapor', 'kegiatan'],
        'barang' => ['material', 'stok', 'alat', 'kabel', 'modem', 'ont'],
        'tagihan' => ['invoice', 'faktur', 'penagihan', 'bill', 'billing'],
        'bayar' => ['pembayaran', 'transfer', 'bukti bayar', 'lunas', 'angsur'],
        'reimburse' => ['bbm', 'bensin', 'nota', 'ganti uang', 'klaim', 'pencairan'],
        'tugas' => ['work order', 'wo', 'job', 'order', 'pekerjaan'],
        'gabung' => ['susulan', 'tim', 'rekan', 'serah terima', 'pengganti'],
        'pesan' => ['chat', 'komentar', 'diskusi', 'mention'],
        'rekening' => ['bank', 'e-wallet', 'dana', 'ovo', 'gopay', 'nomor rekening'],
        'profil' => ['akun', 'foto', 'password', 'kata sandi'],
        'cuti' => ['izin', 'sakit', 'libur', 'jadwal', 'shift'],
        'kpi' => ['nilai', 'kinerja', 'skor', 'poin', 'disiplin'],
        'approve' => ['approval', 'setujui', 'accept', 'terima', 'tolak', 'reject'],
        'booking' => ['pesan jasa', 'order jasa', 'jadwal teknisi', 'pasang baru'],
        'aduan' => ['komplain', 'keluhan', 'kejanggalan', 'protes'],
        'server' => ['status server', 'cron', 'disk', 'error'],
        'finance' => ['keuangan', 'integrasi', 'api finance', 'akuntansi'],
    ],

    'topik' => [

        // ================= MULAI =================
        'mulai' => [
            'judul' => 'Mengenal tampilan web',
            'ikon' => 'bx-compass',
            'kelompok' => 'mulai',
            'ringkas' => 'Menu samping, lonceng notifikasi, tombol bantuan, dan cara kembali ke halaman awal.',
            'untuk' => ['portal' => ['admin', 'teknisi', 'mitra']],
            'kata_kunci' => 'menu sidebar navigasi notifikasi lonceng awal beranda mulai baru bantuan tanda tanya',
            'langkah' => [
                'Menu ada di **sebelah kiri**. Di HP, ketuk ikon **☰** di kiri atas untuk membukanya.',
                'Menu yang tampil hanya yang boleh Anda pakai. Kalau menu yang dicari tidak ada, minta admin memeriksa hak akses akun Anda.',
                'Ikon **lonceng** di kanan atas berisi notifikasi baru. Klik **Lihat semua notifikasi** untuk riwayatnya.',
                'Ikon **?** di kanan atas membuka panduan untuk halaman yang sedang Anda buka.',
                'Klik **foto profil** di kanan atas untuk membuka profil atau keluar (logout).',
            ],
            'tips' => [
                'Bila tidak ada aktivitas beberapa menit, Anda otomatis keluar demi keamanan. Cukup login lagi.',
            ],
            'tautan' => [],
            'bantuan' => ['teknisi.index', 'mitra.index', 'notifikasi.*'],
            'tur' => [
                'mulai' => null,
                'langkah' => [
                    ['#layout-menu', 'Ini menu utama. Isinya menyesuaikan role dan hak akses Anda.'],
                    ['#menuCari', 'Ketik nama menu di sini untuk mencarinya dengan cepat.'],
                    ['#notif-toggle', 'Lonceng notifikasi: komentar, persetujuan, dan kabar penting lainnya.'],
                    ['#panduan-bantuan', 'Tombol bantuan. Di halaman mana pun, klik untuk membuka panduan halaman itu.'],
                    ['#panduan-cari', 'Ketik kata apa saja di sini untuk mencari panduan.'],
                ],
            ],
        ],

        // ================= PEKERJAAN (TEKNISI) =================
        'laporan-kerja' => [
            'judul' => 'Membuat laporan kerja',
            'ikon' => 'bx-notepad',
            'kelompok' => 'pekerjaan',
            'ringkas' => 'Mencatat pekerjaan, barang keluar & barang kembali, foto, rekan, dan kendaraan.',
            'untuk' => ['portal' => ['teknisi']],
            'kata_kunci' => 'buat laporan baru kirim draft simpan foto dokumentasi barang keluar barang kembali rekan helper kendaraan jam mulai selesai tunda break istirahat hujan beda jam ditolak reject perbaiki edit status pending selesai',
            'langkah' => [
                'Buka menu **Laporan Kerja → Laporan Kegiatan**, lalu klik **Buat Laporan**. Bila tombolnya bertuliskan **Ajukan WO**, laporan dimulai dari work order: lihat panduan **Tugas / work order**.',
                'Pilih **jenis kegiatan**. Untuk pekerjaan mitra, pilih **customer** dan **jenis pekerjaan** (perbaikan, pemasangan, migrasi, atau pemutusan).',
                'Isi **tanggal, jam mulai, dan jam selesai**. Pekerjaan lewat tengah malam tetap bisa dicatat.',
                'Bila pekerjaan sempat berhenti (istirahat, hujan, menunggu barang), klik **Tambah tunda / break**. Bisa lebih dari sekali, dan tidak dihitung sebagai jam kerja.',
                'Tambahkan **rekan** yang ikut. Rekan mengikuti jam dan tunda Anda; bila berbeda, centang **Beda jam** dan laporan baru bisa dikirim setelah rekan itu mengisi jamnya.',
                'Bila **Anda yang di-tag**, klik **Jam & barang saya** di daftar laporan untuk mengisi jam, tunda, dan barang Anda sendiri. Laporan utamanya hanya bisa diubah pembuatnya.',
                'Isi **barang keluar** (barang yang dipakai) dan **barang kembali** (barang bekas yang dibawa pulang). Stok baru berkurang setelah admin menyetujui laporan.',
                'Pilih **kendaraan** yang Anda bawa, dan kendaraan rekan (**Bersama** bila ikut kendaraan orang lain). Untuk kegiatan selain mitra boleh dikosongkan.',
                'Unggah **foto dokumentasi**.',
                'Klik **Simpan draft** bila belum selesai, atau **Kirim** agar diperiksa admin (status jadi *pending*).',
            ],
            'tips' => [
                'Laporan hanya bisa diubah saat masih **draft** atau **ditolak**. Laporan ditolak ditandai merah di menu; buka, perbaiki, lalu kirim lagi.',
                'Laporan **ditutup** berarti work order yang Anda ajukan ditolak admin. Alasannya tampil di daftar, dan laporan itu tidak bisa dikirim lagi.',
                'Satu pekerjaan cukup **satu laporan**. Tim yang datang belakangan memakai **Gabung Laporan Tim**, bukan laporan baru.',
                'Laporan tim yang sudah selesai bisa dilihat di **Riwayat Laporan**.',
            ],
            'tautan' => [
                ['Laporan saya', 'laporan.index'],
                ['Buat laporan baru', 'laporan.create'],
                ['Riwayat laporan tim', 'laporan-all.index'],
            ],
            'bantuan' => ['laporan.*', 'laporan-all.*', 'laporan-jam-saya.*'],
            'tur' => [
                'mulai' => 'laporan.index',
                'langkah' => [
                    ['@rute:laporan.index', 'Menu Laporan Kegiatan: daftar laporan milik Anda dan laporan yang menandai Anda.'],
                    ['a.btn[href$="/laporan/create"], a.btn[href$="/tugas-ajukan"]', 'Klik tombol ini untuk memulai laporan baru.'],
                    ['input[name="search"]', 'Cari laporan lama dengan kata kunci.'],
                    ['[data-bs-target="#laporanModal"]', 'Tombol Detail membuka isi laporan, foto, dan komentar.'],
                ],
            ],
        ],

        'gabung-laporan' => [
            'judul' => 'Gabung laporan tim (tim susulan / serah terima)',
            'ikon' => 'bx-group',
            'kelompok' => 'pekerjaan',
            'ringkas' => 'Datang belakangan atau menggantikan tim lain? Gabung ke laporan yang sudah ada.',
            'untuk' => ['portal' => ['teknisi']],
            'kata_kunci' => 'gabung susulan pengganti serah terima tim rekan datang belakangan jam sendiri',
            'langkah' => [
                'Buka menu **Laporan Kerja → Gabung Laporan Tim**.',
                'Pilih laporan pekerjaan yang sedang Anda bantu (laporan yang masih terbuka, paling lama 3 hari).',
                'Isi **jam mulai dan jam selesai Anda sendiri**, rekan yang datang bersama Anda, dan kendaraan.',
                'Bila Anda menggantikan tim yang pulang lebih dulu, pilih alasan **serah terima**.',
                'Simpan. Jam kerja dan KPI tiap orang dihitung dari jamnya masing-masing.',
            ],
            'tips' => [
                'Jangan membuat laporan baru untuk pekerjaan yang sama, agar barang tidak tercatat keluar dua kali.',
            ],
            'tautan' => [['Gabung laporan tim', 'laporan-gabung.index']],
            'bantuan' => ['laporan-gabung.*'],
            'tur' => [
                'mulai' => 'laporan-gabung.index',
                'langkah' => [
                    ['@rute:laporan-gabung.index', 'Menu Gabung Laporan Tim ada di dalam Laporan Kerja.'],
                    ['.card', 'Pilih laporan yang ingin Anda ikuti dari daftar ini.'],
                ],
            ],
        ],

        'tugas' => [
            'judul' => 'Tugas / work order',
            'ikon' => 'bx-task',
            'kelompok' => 'pekerjaan',
            'ringkas' => 'Mengambil tugas, mulai, tunda atau jadwal ulang, gabung, dan menyelesaikan work order.',
            'untuk' => ['portal' => ['teknisi']],
            'kata_kunci' => 'ajukan wo ditelepon client langsung dadakan tugas work order wo ambil mulai kerjakan tunda jadwal ulang selesai gabung pelanggan tidak di rumah prioritas darurat',
            'langkah' => [
                'Buka menu **Tugas**. Angka di menu = tugas Anda yang berjalan dan tugas yang belum diambil siapa pun.',
                'Pilih tugas, lalu klik **Ambil** untuk mengambilnya (atau tunggu ditugaskan admin).',
                'Saat tiba di lokasi, klik **Mulai**.',
                'Pelanggan tidak di rumah? Pilih **Jadwal ulang**: wajib foto, alasan, dan jadwal baru (maksimal 2 kali per tugas).',
                'Butuh bantuan? Teknisi lain bisa **Gabung** selama tugas berjalan.',
                'Setelah beres, klik **Selesai**. Draf laporan kerja bisa dibuat otomatis dari tugas ini.',
                'Dihubungi langsung oleh pelanggan? Klik **Ajukan WO** (bila tombolnya tampil), pilih pelanggan, lalu langsung bekerja. Admin menyetujui WO dan laporannya nanti sekaligus.',
            ],
            'tips' => [
                'Kerjakan tugas **darurat** dan **tinggi** lebih dulu; urutan daftar sudah disusun menurut prioritas.',
                'Jadwal ulang yang sah tidak dihitung telat di KPI.',
                'Lokasi terisi sendiri dari alamat pelanggan. Klik **Ubah** hanya bila pekerjaannya di tempat lain.',
                'Ajukan WO **sebelum** mulai bekerja. Jam mulai yang dimundurkan terlihat oleh admin.',
                'WO yang Anda ajukan baru dihitung di KPI setelah disetujui. Bila ditolak, laporannya ikut ditutup.',
                'Pelanggan tidak ada di daftar? Minta admin mendaftarkannya; nama tidak bisa diketik sendiri.',
            ],
            'tautan' => [['Daftar tugas', 'tugas.index']],
            'bantuan' => ['tugas.*'],
            'tur' => [
                'mulai' => 'tugas.index',
                'langkah' => [
                    ['@rute:tugas.index', 'Menu Tugas: angka merah/kuning = tugas yang menunggu Anda.'],
                    ['.card', 'Daftar tugas. Buka salah satu untuk Ambil, Mulai, Tunda, atau Selesai.'],
                ],
            ],
        ],

        // ================= KEUANGAN (TEKNISI) =================
        'reimburse' => [
            'judul' => 'Reimburse BBM',
            'ikon' => 'bx-gas-pump',
            'kelompok' => 'keuangan',
            'ringkas' => 'Mengajukan penggantian uang bensin kendaraan kantor.',
            'untuk' => ['portal' => ['teknisi']],
            'kata_kunci' => 'reimburse bbm bensin nota struk ganti uang klaim mandiri kendaraan kantor pencairan rekening ditolak',
            'langkah' => [
                'Pastikan **rekening** Anda sudah diisi di Profil → Rekening. Tanpa rekening, uang tidak bisa dicairkan.',
                'Buka menu **Reimburse BBM**, klik **Ajukan reimburse**, pilih kendaraan kantor, lalu isi nominal dan foto nota.',
                'Status awal **diajukan**. Admin akan **menyetujui** atau **menolak**.',
                'Ada pertanyaan dari admin? Balas lewat **komentar** pada reimburse itu.',
                'Reimburse yang disetujui dicairkan **sekali di akhir bulan** ke rekening Anda.',
            ],
            'tips' => [
                'Pengajuan hanya bisa diubah selama statusnya masih **diajukan**.',
                'Foto nota otomatis diperkecil, jadi tetap aman dikirim dari HP.',
            ],
            'tautan' => [
                ['Reimburse saya', 'reimburse-saya.index'],
                ['Isi rekening', 'teknisi.create', 'query' => ['menu' => 'rekening']],
            ],
            'bantuan' => ['reimburse-saya.*'],
            'tur' => [
                'mulai' => 'reimburse-saya.index',
                'langkah' => [
                    ['@rute:reimburse-saya.index', 'Menu Reimburse BBM. Angka merah = pengajuan yang ditolak.'],
                    ['[data-bs-target="#formAjukan"]', 'Klik di sini untuk mengajukan reimburse baru.'],
                    ['a[href*="menu=rekening"]', 'Rekening belum diisi? Lengkapi dulu di sini.'],
                ],
            ],
        ],

        // ================= KEHADIRAN =================
        'pic-magang' => [
            'judul' => 'Mengurus absensi & jadwal magang (PIC)',
            'ikon' => 'bx-user-check',
            'kelompok' => 'kehadiran',
            'ringkas' => 'Memeriksa absen anak magang di kantor Anda dan menjadwalkan mereka.',
            'untuk' => ['portal' => ['teknisi']],
            'syarat' => 'pic_magang',
            'kata_kunci' => 'pic magang cabang pusat absensi jadwal setujui tolak wajah izin telat kantor ambil alih minta',
            'langkah' => [
                'Buka menu **Absensi Magang Kantor**. Angka merah = yang menunggu keputusan Anda.',
                'Tab **Menunggu persetujuan**: lihat selfie, lokasi, dan alasannya, lalu setujui atau tolak.',
                'Tab **Data wajah** dan **Izin telat**: periksa pengajuan anak magang di kantor Anda.',
                'Menu **Jadwal Magang Kantor**: pilih tanggal, centang anak magang, pilih shift, lalu **Simpan jadwal**.',
                'Anak yang sudah dijadwalkan di kantor lain: PIC pusat bisa langsung mengambil alih, PIC cabang mengirim permintaan izin dulu.',
            ],
            'tips' => [
                'Absensi hanya menampilkan anak magang di kantor Anda. Absen dan jadwal Anda sendiri diatur admin magang.',
                'Anak magang baru muncul setelah dijadwalkan atau absen di kantor ini. Sebelum itu ia diurus admin magang.',
            ],
            'tautan' => [
                ['Absensi magang kantor', 'pic-absensi.index', 'portal' => 'teknisi', 'syarat' => 'pic_magang'],
                ['Jadwal magang kantor', 'pic-jadwal.index', 'portal' => 'teknisi', 'syarat' => 'pic_magang'],
            ],
            'bantuan' => ['pic-absensi.*', 'pic-jadwal.*'],
        ],

        'absensi' => [
            'judul' => 'Absensi & daftar wajah',
            'ikon' => 'bx-fingerprint',
            'kelompok' => 'kehadiran',
            'ringkas' => 'Daftar wajah sekali, lalu absen masuk & pulang dengan selfie dan lokasi.',
            'untuk' => ['portal' => ['teknisi', 'admin']],
            'kata_kunci' => 'absen absensi presensi hadir masuk pulang wajah selfie kamera lokasi gps kedip telat izin telat daftar wajah ulang 90 hari luar area',
            'langkah' => [
                'Buka menu **Absen Saya**. Menu ini muncul setelah absensi diaktifkan admin.',
                'Pertama kali: klik **Daftarkan wajah**, baca dan centang persetujuan, lalu ikuti arahan kamera (termasuk **berkedip**).',
                'Tunggu admin **menyetujui** wajah Anda.',
                'Setiap hari: buka Absen Saya, izinkan **kamera** dan **lokasi**, berkedip, lalu klik **Kirim absen masuk**.',
                'Saat pulang, lakukan hal yang sama dengan **Kirim absen pulang**. Absen pulang wajib.',
                'Akan terlambat? Klik **Ajukan izin** sebelum shift dimulai.',
            ],
            'tips' => [
                'Waktu yang dipakai adalah **waktu server**, bukan jam HP.',
                'Absen di luar area kerja tetap tercatat, tetapi menunggu persetujuan admin.',
                'Wajah wajib didaftarkan ulang tiap **90 hari**. Pengingat muncul 14 hari sebelumnya.',
                'Wajah tidak cocok atau absen ditolak? Anda bisa mengulang absen.',
            ],
            'catatan_peran' => [
                'magang' => 'Untuk peserta magang, persetujuan wajah dan absen dilakukan oleh PIC magang di kantornya, atau admin magang.',
            ],
            'tautan' => [
                ['Absen saya', 'absen-saya.index', 'portal' => 'teknisi', 'syarat' => 'absensi'],
                ['Daftarkan wajah', 'absen-saya.wajah', 'portal' => 'teknisi', 'syarat' => 'absensi'],
                ['Absen saya', 'absen-saya-admin.index', 'portal' => 'admin', 'syarat' => 'absensi'],
                ['Daftarkan wajah', 'absen-saya-admin.wajah', 'portal' => 'admin', 'syarat' => 'absensi'],
            ],
            'bantuan' => ['absen-saya.*', 'absen-saya-admin.*'],
            'tur' => [
                'mulai' => ['teknisi' => 'absen-saya.index', 'admin' => 'absen-saya-admin.index'],
                'syarat' => 'absensi',
                'langkah' => [
                    ['#btnKirim', 'Tombol kirim aktif setelah kamera mengenali wajah Anda dan Anda berkedip.'],
                    ['[data-bs-target="#formIzin"]', 'Akan terlambat? Ajukan izin di sini sebelum shift mulai.'],
                ],
            ],
        ],

        'jadwal-kpi' => [
            'judul' => 'Jadwal, cuti/izin, dan KPI saya',
            'ikon' => 'bx-calendar',
            'kelompok' => 'kehadiran',
            'ringkas' => 'Melihat jadwal shift, mengajukan cuti/izin/sakit, dan memantau nilai KPI.',
            'untuk' => ['portal' => ['teknisi', 'admin']],
            'kata_kunci' => 'jadwal shift cuti izin sakit libur ajukan bukti surat dokter kpi nilai skor kinerja poin bulan',
            'langkah' => [
                'Buka menu **Jadwal Saya** untuk melihat shift Anda per tanggal.',
                'Untuk cuti, izin, atau sakit: klik **Ajukan**, pilih jenis dan tanggal, tulis alasan, lampirkan bukti bila ada.',
                'Pengajuan yang belum diputuskan admin masih bisa **dibatalkan**.',
                'Buka menu **KPI Saya** untuk melihat nilai KPI bulan berjalan dan rinciannya.',
            ],
            'tips' => [
                'Menu Jadwal Saya muncul bila Anda sudah punya jadwal. KPI Saya muncul bila Anda termasuk orang yang dinilai.',
            ],
            'tautan' => [
                ['Jadwal saya', 'jadwal-saya.index', 'portal' => 'teknisi'],
                ['KPI saya', 'kpi-saya.index', 'portal' => 'teknisi'],
                ['Jadwal saya', 'jadwal-saya-admin.index', 'portal' => 'admin'],
                ['KPI saya', 'kpi-saya-admin.index', 'portal' => 'admin'],
            ],
            'bantuan' => ['jadwal-saya.*', 'kpi-saya.*', 'jadwal-saya-admin.*', 'kpi-saya-admin.*'],
        ],

        // ================= KOMUNIKASI & AKUN =================
        'pesan-komentar' => [
            'judul' => 'Pesan dan komentar',
            'ikon' => 'bx-chat',
            'kelompok' => 'akun',
            'ringkas' => 'Chat pribadi antar pengguna, komentar di laporan/reimburse/tugas, dan menyebut rekan.',
            'untuk' => ['portal' => ['admin', 'teknisi']],
            'kata_kunci' => 'pesan chat kirim komentar diskusi mention sebut @ lampiran foto profil rekan balas',
            'langkah' => [
                'Buka menu **Pesan**, pilih kontak, ketik pesan, lalu kirim. Anda juga bisa melampirkan file.',
                'Untuk membahas satu laporan, reimburse, atau tugas: buka **Detail** lalu tulis di kolom **komentar**.',
                'Ketik **@nama** untuk menyebut rekan; ia akan mendapat notifikasi.',
                'Klik **foto atau nama** pengirim komentar untuk melihat profil singkatnya.',
            ],
            'tips' => [
                'Komentar baru muncul di lonceng notifikasi.',
            ],
            'tautan' => [['Buka pesan', 'pesan.index', 'syarat' => 'pesan']],
            'bantuan' => ['pesan.*'],
            'tur' => [
                'mulai' => 'pesan.index',
                'syarat' => 'pesan',
                'langkah' => [
                    ['@rute:pesan.index', 'Menu Pesan. Angka merah = pesan belum dibaca.'],
                ],
            ],
        ],

        'profil-rekening' => [
            'judul' => 'Profil dan rekening',
            'ikon' => 'bx-user-circle',
            'kelompok' => 'akun',
            'ringkas' => 'Mengganti foto, melihat data akun, mengatur notifikasi, dan mengisi rekening.',
            'untuk' => ['portal' => ['admin', 'teknisi', 'mitra']],
            'kata_kunci' => 'profil akun foto ganti foto crop password kata sandi keamanan notifikasi telegram rekening bank e-wallet nomor rekening',
            'langkah' => [
                'Buka menu **Profil Akun** (atau klik foto profil di kanan atas).',
                'Klik **Ganti foto**, pilih foto, atur potongannya, lalu simpan.',
                'Tab **Keamanan** dan **Notifikasi** berisi pengaturan akun Anda.',
                'Tab **Rekening**: isi nama bank/e-wallet, nomor, dan nama pemilik. Rekening dipakai untuk mencairkan reimburse.',
            ],
            'tips' => [
                'Nama, email, dan role berasal dari sistem pusat (Gudang). Hubungi admin bila ada yang salah.',
            ],
            'tautan' => [
                ['Profil saya', 'admin.create', 'portal' => 'admin'],
                ['Rekening', 'admin.create', 'portal' => 'admin', 'query' => ['menu' => 'rekening']],
                ['Profil saya', 'teknisi.create', 'portal' => 'teknisi'],
                ['Rekening', 'teknisi.create', 'portal' => 'teknisi', 'query' => ['menu' => 'rekening']],
                ['Profil saya', 'mitra.create', 'portal' => 'mitra'],
            ],
            'bantuan' => ['admin.create', 'teknisi.create', 'mitra.create'],
        ],

        // ================= MITRA =================
        'monitoring-mitra' => [
            'judul' => 'Memantau kegiatan teknisi',
            'ikon' => 'bx-notepad',
            'kelompok' => 'mitra',
            'ringkas' => 'Melihat laporan pekerjaan untuk pelanggan Anda, per jenis pekerjaan dan status.',
            'untuk' => ['portal' => ['mitra']],
            'kata_kunci' => 'monitoring kegiatan laporan teknisi pekerjaan perbaikan pemasangan migrasi pemutusan status filter',
            'langkah' => [
                'Buka menu **Monitoring Kegiatan**.',
                'Gunakan **filter jenis pekerjaan** (perbaikan, pemasangan, migrasi, pemutusan) untuk menyaring daftar.',
                'Lihat ringkasan jumlah per jenis dan status di bagian atas.',
                'Klik salah satu laporan untuk melihat detail dan foto pekerjaannya.',
            ],
            'tautan' => [['Monitoring kegiatan', 'laporan-mitra.index']],
            'bantuan' => ['laporan-mitra.*'],
            'tur' => [
                'mulai' => 'laporan-mitra.index',
                'langkah' => [
                    ['@rute:laporan-mitra.index', 'Menu Monitoring Kegiatan.'],
                    ['form', 'Saring laporan per jenis pekerjaan atau kata kunci di sini.'],
                ],
            ],
        ],

        'booking-mitra' => [
            'judul' => 'Booking order jasa',
            'ikon' => 'bx-calendar-plus',
            'kelompok' => 'mitra',
            'ringkas' => 'Memesan jadwal teknisi untuk pelanggan Anda.',
            'untuk' => ['portal' => ['mitra']],
            'kata_kunci' => 'booking pesan jasa order teknisi jadwal pasang baru perbaikan alamat maps kontak ketersediaan',
            'langkah' => [
                'Buka menu **Booking Order Jasa**.',
                'Pilih **pelanggan** dan **jenis pekerjaan**.',
                'Pilih **jadwal** yang diinginkan. Info ketersediaan teknisi muncul otomatis di bawahnya.',
                'Isi **alamat**, link Google Maps (bila ada), dan **kontak** di lokasi.',
                'Tulis **keterangan** pekerjaan, lalu klik **Kirim booking**.',
                'Pantau statusnya di daftar booking pada halaman yang sama.',
            ],
            'tautan' => [['Booking order jasa', 'booking-mitra.index']],
            'bantuan' => ['booking-mitra.*'],
            'tur' => [
                'mulai' => 'booking-mitra.index',
                'langkah' => [
                    ['#customer_id', 'Pilih pelanggan yang akan dikerjakan.'],
                    ['#jadwal_minta', 'Pilih tanggal & jam yang diinginkan.'],
                    ['#info-ketersediaan', 'Di sini tampil apakah teknisi tersedia pada jam itu.'],
                    ['#alamat', 'Isi alamat lokasi pekerjaan.'],
                    ['#form-booking button[type="submit"]', 'Klik untuk mengirim booking.'],
                ],
            ],
        ],

        'tagihan-mitra' => [
            'judul' => 'Tagihan dan pembayaran (mitra)',
            'ikon' => 'bx-receipt',
            'kelompok' => 'mitra',
            'ringkas' => 'Melihat tagihan, rincian barang, dan mengunggah bukti pembayaran.',
            'untuk' => ['portal' => ['mitra']],
            'kata_kunci' => 'tagihan invoice sisa tagihan bayar pembayaran bukti transfer upload lunas angsur rekening tujuan barang',
            'langkah' => [
                'Buka menu **Tagihan & Pembayaran**.',
                'Klik tagihan untuk melihat rincian pekerjaan dan barang.',
                'Transfer ke rekening yang tertera, lalu klik **Bayar** / **Upload bukti**.',
                'Pilih **cara pembayaran** (transfer atau tunai), isi **nominal** (tidak boleh lebih dari sisa tagihan) dan unggah **foto bukti**.',
                'Admin akan memeriksa. Status tagihan berubah menjadi **angsur** atau **lunas**.',
            ],
            'tips' => [
                'Boleh membayar bertahap (angsur).',
                'Punya kelebihan bayar? Saldonya tampil di **Tagihan Saya**. Hubungi admin untuk memakainya atau mencairkannya.',
                'Merasa ada yang janggal di tagihan? Ajukan lewat menu **Aduan Kejanggalan**.',
            ],
            'tautan' => [
                ['Tagihan saya', 'penagihan-mitra.index'],
                ['Riwayat pembayaran', 'pembayaran-mitra.index'],
            ],
            'bantuan' => ['penagihan-mitra.*', 'pembayaran-mitra.*', 'show-barang', 'coming-soon.*'],
            'tur' => [
                'mulai' => 'penagihan-mitra.index',
                'langkah' => [
                    ['@rute:penagihan-mitra.index', 'Menu Tagihan & Pembayaran.'],
                    ['.card', 'Daftar tagihan Anda beserta sisanya.'],
                ],
            ],
        ],

        'aduan-mitra' => [
            'judul' => 'Aduan kejanggalan',
            'ikon' => 'bx-error-alt',
            'kelompok' => 'mitra',
            'ringkas' => 'Melaporkan tagihan yang janggal atau pekerjaan teknisi yang tidak sesuai.',
            'untuk' => ['portal' => ['mitra']],
            'kata_kunci' => 'aduan komplain keluhan kejanggalan protes salah hitung tagihan janggal teknisi tidak sesuai',
            'langkah' => [
                'Buka menu **Aduan Kejanggalan**.',
                'Pilih **kategori**: hitungan (tagihan janggal), pekerjaan (teknisi tidak sesuai), atau lainnya.',
                'Bila ada, tunjuk **tagihan** atau **laporan** yang dimaksud.',
                'Jelaskan masalahnya, lalu kirim.',
                'Pantau status: **baru → diproses → diterima / ditolak**, lengkap dengan alasan dari admin.',
            ],
            'tautan' => [['Aduan saya', 'aduan-mitra.index']],
            'bantuan' => ['aduan-mitra.*'],
        ],

        // ================= ADMIN =================
        'beranda-kerja' => [
            'judul' => 'Beranda Kerja & Dashboard',
            'ikon' => 'bx-list-check',
            'kelompok' => 'admin',
            'ringkas' => 'Daftar pekerjaan yang perlu ditangani hari ini, plus grafik kinerja.',
            'untuk' => ['portal' => ['admin']],
            'kata_kunci' => 'beranda kerja antrean dashboard grafik chart ringkasan periode kinerja',
            'langkah' => [
                'Buka **Beranda Kerja**: kartu-kartu berisi pekerjaan yang menunggu Anda (sesuai hak akses).',
                'Klik kartu untuk langsung ke daftar pekerjaannya.',
                'Punya akses **Dashboard**? Pilih periode untuk melihat grafik laporan, tagihan, pembayaran, dan lainnya.',
                'Klik bagian grafik untuk membuka data rinciannya.',
            ],
            'tautan' => [
                ['Beranda kerja', 'beranda-kerja'],
                ['Dashboard', 'admin.index', 'izin' => ['dashboard']],
            ],
            'bantuan' => ['beranda-kerja', 'admin.index'],
        ],

        'approval-laporan' => [
            'judul' => 'Approval laporan kerja',
            'ikon' => 'bx-check-square',
            'kelompok' => 'admin',
            'ringkas' => 'Memeriksa laporan teknisi lalu Accept, Reject, atau Cancel.',
            'untuk' => ['portal' => ['admin'], 'izin' => ['laporan.approve', 'laporan.lihat']],
            'kata_kunci' => 'wo ajuan teknisi setujui tolak wo approval approve accept reject tolak cancel batal antrean menunggu laporan shift diskon tagihan pratinjau koreksi kendaraan riwayat',
            'langkah' => [
                'Buka **Laporan Kerja → Menunggu Approval**. Angka kuning = jumlah laporan yang menunggu.',
                'Buka laporan, periksa jam, rekan, barang, foto, dan kendaraan.',
                'Bila berhak, atur **opsi tagihan** (diskon, koreksi kendaraan) dan lihat **pratinjau tagihan**.',
                'Klik **Accept**: tagihan dihitung dan barang dikirim ke Gudang.',
                'Ada yang salah? Klik **Reject** dan tulis alasannya; teknisi mendapat notifikasi untuk memperbaiki.',
                'Laporan yang sudah di-accept bisa di-**Cancel** selama belum masuk penagihan.',
                'Laporan berlabel **Diajukan teknisi** berasal dari WO buatan teknisi sendiri. Periksa tandanya, betulkan jenis pekerjaan bila keliru, lalu klik **Setujui laporan & WO**.',
                'WO ajuan yang tidak sah: klik **Tolak WO** dan tulis alasannya. WO dibatalkan dan laporannya ditutup permanen. Untuk kesalahan kecil cukup **Minta revisi**.',
            ],
            'tips' => [
                'Semua laporan (termasuk yang sudah selesai) ada di **Riwayat Laporan**.',
                'Putuskan semua WO ajuan sebelum mengunci KPI. Yang disetujui setelah periode dikunci tidak ikut terhitung.',
            ],
            'tautan' => [
                ['Menunggu approval', 'laporan-admin.create', 'izin' => ['laporan.approve']],
                ['Riwayat laporan', 'laporan-admin.index', 'izin' => ['laporan.lihat']],
            ],
            'bantuan' => ['laporan-admin.*', 'tagihan-laporan.*'],
            'tur' => [
                'mulai' => 'laporan-admin.create',
                'langkah' => [
                    ['@rute:laporan-admin.create', 'Antrean laporan yang menunggu keputusan Anda.'],
                    ['.card', 'Buka laporan dari daftar ini untuk Accept atau Reject.'],
                    ['@rute:laporan-admin.index', 'Semua laporan lama ada di Riwayat Laporan.'],
                ],
            ],
        ],

        'work-order-admin' => [
            'judul' => 'Work order & booking mitra (admin)',
            'ikon' => 'bx-briefcase-alt-2',
            'kelompok' => 'admin',
            'ringkas' => 'Membuat work order, menugaskan teknisi, menangani jadwal ulang dan booking mitra.',
            'untuk' => ['portal' => ['admin'], 'izin' => ['work_order']],
            'kata_kunci' => 'work order wo buat tugaskan teknisi batalkan jadwal ulang tolak prioritas booking mitra desa massal',
            'langkah' => [
                'Buka **Work Order**, klik **Buat**. Pilih pelanggan / desa, jenis pekerjaan, prioritas, dan jadwal.',
                'Lokasi terisi sendiri dari alamat pelanggan. Klik **Ubah** hanya bila pekerjaannya di tempat lain.',
                'Tugaskan teknisi, atau biarkan teknisi mengambil sendiri.',
                'Pantau status: belum diambil → sudah diambil → dikerjakan → selesai.',
                'Teknisi meminta **jadwal ulang**? Anda bisa **menolaknya** agar jadwal kembali semula.',
                'Yang mengerjakan bukan yang mengambil? Buka detail work order, kartu Teknisi, klik **Ganti teknisi**. Bisa juga setelah selesai, selama laporannya belum disetujui dan KPI bulan itu belum dikunci.',
                'Membatalkan work order wajib menulis alasan.',
                'Booking dari mitra masuk ke **Booking Mitra**; proses menjadi work order dari sana.',
            ],
            'tautan' => [
                ['Work order', 'work-order.index'],
                ['Booking mitra', 'booking-admin.index'],
            ],
            'bantuan' => ['work-order.*', 'booking-admin.*'],
        ],

        'tiket-gangguan' => [
            'judul' => 'Tiket pelanggan & gangguan jaringan',
            'ikon' => 'bx-support',
            'kelompok' => 'admin',
            'ringkas' => 'Mencatat keluhan pelanggan dan menindak gangguan jaringan.',
            'untuk' => ['portal' => ['admin'], 'izin' => ['tiket']],
            'kata_kunci' => 'tiket keluhan pelanggan gangguan jaringan down offline tindak pengecualian tautkan work order',
            'langkah' => [
                'Buka **Tiket Pelanggan**, klik **Buat**, cari pelanggan, lalu tulis keluhannya.',
                'Buatkan atau **tautkan work order** dari tiket. Tiket ikut selesai saat work order selesai.',
                'Buka **Gangguan Jaringan** untuk daftar perangkat yang terputus (diperiksa otomatis tiap 5 menit).',
                'Pilih **tindakan** untuk tiap gangguan, atau beri pengecualian bila memang sengaja dimatikan.',
            ],
            'tautan' => [
                ['Tiket pelanggan', 'tiket.index'],
                ['Gangguan jaringan', 'gangguan.index'],
            ],
            'bantuan' => ['tiket.*', 'gangguan.*'],
        ],

        'penagihan' => [
            'judul' => 'Tagihan & penagihan (invoice)',
            'ikon' => 'bx-receipt',
            'kelompok' => 'admin',
            'ringkas' => 'Membuat invoice dari laporan selesai dan penjualan barang, serta menangani aduan mitra.',
            'untuk' => ['portal' => ['admin'], 'izin' => ['penagihan']],
            'kata_kunci' => 'tagihan penagihan invoice generate buat tagihan sisa piutang mitra tidak terdaftar aduan mitra kejanggalan',
            'langkah' => [
                'Buka **Penagihan**. Daftar berisi customer beserta sisa tagihannya.',
                'Pilih customer dan **bulan**: tampil laporan selesai yang belum ditagih dan penjualan barang dari Gudang.',
                'Klik **Generate** untuk membuat invoice (status **baru**).',
                'Status berubah otomatis menjadi **angsur** atau **lunas** sesuai pembayaran.',
                'Salah membuat invoice? Klik ikon hapus dan tulis alasannya. Invoice menjadi **Dibatalkan**, lalu laporan dan barangnya bisa ditagih ulang. Pembayaran di dalamnya harus dibatalkan dulu.',
                'Mitra yang belum punya akun ditagih lewat menu **Mitra Tidak Terdaftar**.',
                'Aduan dari mitra ada di **Aduan Mitra**: klik **Proses**, lalu **Putuskan** dengan dugaan dan alasan.',
            ],
            'tips' => [
                'Aduan yang **diterima** mengurangi KPI pihak yang bersalah.',
                'Barang milik customer yang **bukan mitra** ditagih di web gudang. Di sini hanya laporan kerjanya.',
                'Peringatan "berbeda dengan web gudang" di rincian tagihan berarti penjualannya diubah atau dihapus di gudang setelah ditagih. Invoice tidak berubah sendiri; periksa dulu di gudang.',
            ],
            'tautan' => [
                ['Penagihan', 'penagihan-admin.index'],
                ['Aduan mitra', 'aduan.index'],
                ['Mitra tidak terdaftar', 'mitra-luar.index'],
            ],
            'bantuan' => ['penagihan-admin.*', 'penagihan-show.*', 'aduan.*', 'mitra-luar.*'],
        ],

        'pembayaran-admin' => [
            'judul' => 'Pembayaran masuk',
            'ikon' => 'bx-wallet',
            'kelompok' => 'admin',
            'ringkas' => 'Memeriksa bukti bayar dari mitra, input pembayaran manual, dan rekening tujuan.',
            'untuk' => ['portal' => ['admin'], 'izin' => ['pembayaran', 'rekening_bank']],
            'kata_kunci' => 'pembayaran bayar bukti transfer terima accept setujui cancel batal manual lunas angsur rekening bank perusahaan kas tunai cash finance brankas saldo mitra kelebihan lebih bayar salah transfer pencairan kembali',
            'langkah' => [
                'Buka **Pembayaran**. Pembayaran dari mitra berstatus **pending** perlu diperiksa.',
                'Cocokkan nominal dan foto bukti dengan mutasi rekening, lalu **Setujui** (atau **Batalkan** bila tidak sesuai).',
                'Uang tunai dari mitra: saat menyetujui, pilih **kas** yang menerima uangnya (Cash Finance atau Kas Brankas).',
                'Pembayaran yang diterima langsung mengubah tagihan jadi **angsur** atau **lunas**; mitra mendapat kabar.',
                'Pembayaran di luar sistem dicatat lewat **Catat pembayaran** di halaman Penagihan customer. Transfer wajib memilih rekening tujuan dan mengunggah bukti transfer, tunai wajib memilih kas.',
                'Membatalkan pembayaran yang sudah diterima wajib menulis alasan.',
                'Rekening tujuan transfer mitra diatur di **Rekening Bank**.',
            ],
            'tips' => [
                'Bila **Saldo mitra** aktif: pembayaran boleh melebihi sisa tagihan, lalu pilih kelebihannya **masuk saldo** atau **ditransfer kembali**.',
                'Salah transfer? Klik ikon dompet di baris pembayaran untuk memindahkannya ke saldo.',
                'Saldo dipakai lewat **Bayar dari saldo** di halaman tagihan, atau dicairkan dari menu **Saldo Mitra**. Uang keluar perlu persetujuan superadmin, dan pencairan dibayar tanggal 25–30.',
            ],
            'tautan' => [
                ['Pembayaran', 'pembayaran-admin.index', 'izin' => ['pembayaran']],
                ['Rekening bank', 'rekening-bank.index', 'izin' => ['rekening_bank']],
            ],
            'bantuan' => ['pembayaran-admin.*', 'rekening-bank.*', 'saldo-mitra.*'],
        ],

        'pencairan-reimburse' => [
            'judul' => 'Persetujuan & pencairan reimburse',
            'ikon' => 'bx-money-withdraw',
            'kelompok' => 'admin',
            'ringkas' => 'Menyetujui nota BBM, mengklaim kendaraan pribadi, dan mencairkannya di akhir bulan.',
            'untuk' => ['portal' => ['admin'], 'izin' => ['reimburse']],
            'kata_kunci' => 'reimburse pencairan cair setujui tolak nota bbm akhir bulan transfer teknisi rekening komentar kendaraan pribadi jarak penyusutan',
            'langkah' => [
                'Buka **Reimburse → Pengajuan Reimburse**.',
                'Periksa nominal dan foto nota, lalu **Setujui** atau **Tolak** (tulis alasan). Tanya jawab lewat komentar.',
                'Kendaraan **pribadi**: buka detail laporan yang sudah disetujui, periksa hitungan di **Klaim kendaraan pribadi** (nominal boleh diubah), lalu klik **Klaim**. Hasilnya langsung siap dicairkan.',
                'Di akhir bulan buka **Reimburse → Pencairan Reimburse**: reimburse yang disetujui dikumpulkan per teknisi.',
                'Bayar ke teknisi, lalu catat pencairannya: isi **tanggal bayar** sesuai hari uangnya keluar, dan pilih **rekening** (transfer) atau **kas** (tunai) yang dipakai.',
            ],
            'tips' => [
                'Klaim tidak pernah otomatis. Salah klaim? Klik **Batalkan klaim** di Pengajuan Reimburse sebelum dicairkan.',
                'Teknisi tanpa rekening ditandai; minta mereka mengisi di Profil → Rekening.',
            ],
            'tautan' => [
                ['Pengajuan reimburse', 'reimburse-admin.index'],
                ['Pencairan reimburse', 'pencairan-reimburse.index'],
            ],
            'bantuan' => ['reimburse-admin.*', 'pencairan-reimburse.*'],
        ],

        'kpi-admin' => [
            'judul' => 'KPI, catatan disiplin, dan gaji',
            'ikon' => 'bx-trophy',
            'kelompok' => 'admin',
            'ringkas' => 'Nilai KPI bulanan, skema KPI, catatan disiplin, dan data gaji.',
            'untuk' => ['portal' => ['admin'], 'izin' => ['gaji']],
            'kata_kunci' => 'kpi nilai bulanan skema pengaturan catatan disiplin pelanggaran bonus gaji item gaji staff',
            'langkah' => [
                'Buka **KPI → Nilai KPI Bulanan** untuk melihat nilai tiap orang per periode.',
                'Atur siapa dinilai dengan komponen apa di **Skema KPI**, dan bobot/batasnya di **Pengaturan KPI**.',
                'Catatan disiplin yang diajukan alasannya oleh staf ada di **Catatan Disiplin**; putuskan diterima atau tidak.',
                'Data gaji ada di menu **Gaji** (Gaji Staff, Item Gaji).',
            ],
            'tautan' => [
                ['Nilai KPI bulanan', 'kpi.index'],
                ['Catatan disiplin', 'kpi.catatan'],
                ['Skema KPI', 'kpi-skema.index'],
                ['Pengaturan KPI', 'kpi.pengaturan'],
            ],
            'bantuan' => ['kpi.*', 'kpi-skema.*', 'gaji-default.*', 'item-gaji.*', 'gaji-staff.*'],
        ],

        'performa-teknisi' => [
            'judul' => 'Performa teknisi',
            'ikon' => 'bx-tachometer',
            'kelompok' => 'admin',
            'ringkas' => 'Membandingkan lama pengerjaan tiap orang pada pekerjaan serupa, dan melihat disiplin kerjanya.',
            'untuk' => ['portal' => ['admin'], 'izin' => ['performa.lihat']],
            'kata_kunci' => 'performa disiplin telat kehadiran kecepatan lama durasi pengerjaan tarik kabel meter htb perbandingan teknisi helper magang analisis',
            'langkah' => [
                'Buka **Performa Teknisi**, lalu pilih periode, jenis pekerjaan, kasus, atau panjang kabel.',
                'Lihat kotak **uji akurasi** lebih dulu. Bila tertulis **Belum layak disimpulkan**, perpanjang periode atau longgarkan filter.',
                'Baca kolom **Dibanding rata-rata tim**. **Belum bisa dibedakan** berarti selisihnya belum meyakinkan, bukan berarti sama.',
                'Klik nama untuk melihat perbandingan dengan tiap orang dan kasus serupa yang dikerjakan orang lain.',
                'Tabel **Disiplin kerja** menilai kehadiran dan catatan disiplin work order. Klik nama untuk melihat tiap kejadiannya.',
                'Untuk laporan bulanan, klik **Rekap / PDF**, pilih bulannya, lalu **Cetak / simpan PDF**. Pilih isi **KPI saja** bila akan dibagikan ke tim.',
            ],
            'tips' => ['Halaman ini tidak terlihat oleh teknisi dan tidak memengaruhi KPI atau gaji.', 'Baca bersama kolom **Garansi**: cepat tetapi sering diulang bukan performa yang baik.'],
            'tautan' => [['Performa teknisi', 'performa.index']],
            'bantuan' => ['performa.*'],
        ],

        'absensi-admin' => [
            'judul' => 'Mengelola absensi (admin)',
            'ikon' => 'bx-fingerprint',
            'kelompok' => 'admin',
            'ringkas' => 'Menyetujui wajah & absen di luar area, mengatur area kerja, dan saklar absensi.',
            'untuk' => ['portal' => ['admin'], 'izin' => ['absen.setujui', 'absen.kelola']],
            'kata_kunci' => 'absensi admin setujui wajah tolak area kerja radius titik luar area izin telat sapaan saklar aktif',
            'langkah' => [
                'Buka **Absensi**. Angka kuning = hal yang menunggu persetujuan.',
                'Bandingkan foto **pendaftaran wajah** dengan orangnya, lalu **Setujui** atau **Tolak**.',
                'Absen **di luar area** atau wajah tidak cocok masuk antrean; periksa lalu setujui atau tolak.',
                'Pemegang izin kelola: atur **area kerja** (titik + radius), toleransi telat, dan saklar absensi.',
                'Buka cabang baru? Tambah satu area lalu pilih **Kantor cabang**. Tagihan mitra baru memakai jarak dari cabang bila saklar **Kantor cabang** di Pengaturan Tagihan dihidupkan; selama mati, jaraknya seperti biasa.',
                'Saklar hidup dan staf kadang ditugaskan absen di kantor lain: isi **Kantor tetap staf** di tab Area kerja, supaya transportnya tetap dihitung dari kantornya sendiri.',
                'Izin telat dari staf: pilih **tanpa potongan** atau **potongan ringan**.',
            ],
            'tautan' => [['Absensi', 'absensi.index']],
            'bantuan' => ['absensi.*'],
        ],

        'jadwal-admin' => [
            'judul' => 'Jadwal kerja, shift, dan hari libur',
            'ikon' => 'bx-calendar-edit',
            'kelompok' => 'admin',
            'ringkas' => 'Menyusun jadwal staf, mengatur shift, menyetujui cuti, dan mencatat hari libur.',
            'untuk' => ['portal' => ['admin'], 'izin' => ['shift', 'hari_libur']],
            'kata_kunci' => 'jadwal kerja shift pola mingguan roster cuti izin sakit setujui tolak hari libur cuti bersama ekspor impor csv periode kerja tanggal rekap',
            'langkah' => [
                'Buka **Jadwal & Jam Kerja → Jadwal Kerja**. Atur **pola mingguan** atau ubah per tanggal.',
                'Pengajuan cuti/izin/sakit staf muncul di halaman yang sama: **Setujui** atau **Tolak**.',
                'Jadwal bisa diekspor/impor lewat **CSV**.',
                'Jam masuk-pulang tiap shift diatur di **Shift Kerja**; tanggal merah di **Hari Libur**.',
                'Rentang tanggal rekap di dashboard (misalnya 27–26) diatur di **Periode Kerja**. Perubahan dari admin menunggu persetujuan superadmin / owner.',
            ],
            'tautan' => [
                ['Jadwal kerja', 'jadwal-kerja.index', 'izin' => ['shift']],
                ['Shift kerja', 'shift-kerja.index', 'izin' => ['shift']],
                ['Periode kerja', 'periode-kerja.index', 'izin' => ['shift']],
                ['Hari libur', 'hari-libur.index', 'izin' => ['hari_libur']],
            ],
            'bantuan' => ['jadwal-kerja.*', 'shift-kerja.*', 'periode-kerja.*', 'hari-libur.*'],
        ],

        'divisi-magang' => [
            'judul' => 'Divisi Magang',
            'ikon' => 'bx-group',
            'kelompok' => 'admin',
            'ringkas' => 'Mengelola jadwal, KPI, absensi, dan evaluasi peserta magang.',
            'untuk' => ['portal' => ['admin'], 'izin' => ['magang.divisi', 'magang.setujui', 'magang.user']],
            'kata_kunci' => 'magang divisi peserta jadwal magang kpi magang evaluasi persetujuan user magang',
            'langkah' => [
                'Buka grup menu **Divisi Magang**.',
                '**Ringkasan Magang** menampilkan kondisi semua peserta.',
                'Pengelola mengatur **Jadwal & Cuti**, **KPI**, **Catatan Disiplin**, dan **Absensi** magang.',
                'Tunjuk PIC tiap kantor di **Absensi → PIC kantor**. PIC mengurus absensi dan jadwal anak magang di kantornya.',
                '**Jadwal → Jadwal per kantor** menampilkan siapa ditugaskan di kantor mana dan permintaan izin antar kantor.',
                'Keputusan akhir ada di **Persetujuan & Evaluasi**.',
            ],
            'tautan' => [
                ['Ringkasan magang', 'divisi-magang.index', 'izin' => ['magang.divisi']],
                ['Persetujuan & evaluasi', 'divisi-magang.evaluasi', 'izin' => ['magang.setujui']],
                ['User magang', 'magang-user.index', 'izin' => ['magang.user']],
            ],
            'bantuan' => ['divisi-magang.*', 'magang-*', 'pantau-absensi-magang.*'],
        ],

        'status-server' => [
            'judul' => 'Status server',
            'ikon' => 'bx-server',
            'kelompok' => 'sistem',
            'ringkas' => 'Memeriksa apa yang kurang di server (PHP, penyimpanan, cron, koneksi API).',
            'untuk' => ['portal' => ['admin'], 'izin' => ['sistem.status']],
            'kata_kunci' => 'status server php ekstensi disk penyimpanan cron scheduler antrean queue api gudang billing error lambat',
            'langkah' => [
                'Buka **Sistem → Status Server**. Halaman ini hanya membaca, tidak mengubah apa pun.',
                'Perhatikan baris **Perlu diperbaiki** (merah) lebih dulu, lalu **Disarankan**.',
                'Setiap baris menyertakan **saran perintah** perbaikan untuk teknisi server.',
                'Klik **Periksa ulang** setelah perbaikan dilakukan.',
            ],
            'tautan' => [['Status server', 'status-server.index']],
            'bantuan' => ['status-server.*'],
        ],

        'integrasi-finance' => [
            'judul' => 'Integrasi web finance',
            'ikon' => 'bx-transfer-alt',
            'kelompok' => 'sistem',
            'ringkas' => 'Memberi akses API agar web finance bisa menarik data uang masuk & keluar.',
            'untuk' => ['portal' => ['admin'], 'superadmin' => true],
            'kata_kunci' => 'integrasi finance api kunci token klien cabut uang masuk uang keluar akuntansi',
            'langkah' => [
                'Buka **Sistem → Integrasi Finance**.',
                'Buat **klien** baru untuk web finance. Kunci hanya ditampilkan sekali, simpan dengan aman.',
                'Web finance menarik data pembayaran (uang masuk) dan pencairan reimburse (uang keluar) sendiri.',
                'Kunci bocor atau tidak dipakai lagi? Klik **Cabut**.',
            ],
            'tautan' => [['Integrasi finance', 'integrasi-finance.index']],
            'bantuan' => ['integrasi-finance.*'],
        ],

        'role-akses' => [
            'judul' => 'Role & hak akses',
            'ikon' => 'bx-shield-quarter',
            'kelompok' => 'sistem',
            'ringkas' => 'Mengatur role pengguna dan izin tiap role.',
            'untuk' => ['portal' => ['admin'], 'superadmin' => true],
            'kata_kunci' => 'role peran hak akses izin user pengguna menu tidak muncul',
            'langkah' => [
                'Buka **Sistem → Role & Akses**.',
                'Centang izin untuk tiap role. Perubahan langsung berlaku tanpa login ulang.',
                'Ubah role seorang pengguna di daftar pengguna.',
            ],
            'tips' => [
                'Menu seseorang tidak muncul? Hampir selalu karena izin role-nya belum dicentang.',
            ],
            'tautan' => [['Role & akses', 'peran.index']],
            'bantuan' => ['peran.*'],
        ],
    ],

    // Tanya jawab singkat. 'untuk' sama seperti topik; kosong = semua.
    'faq' => [
        [
            't' => 'Menu yang saya cari tidak ada. Kenapa?',
            'j' => 'Menu hanya tampil bila role Anda punya izinnya. Hubungi admin/superadmin untuk memeriksa hak akses.',
            'untuk' => ['portal' => ['admin', 'teknisi', 'mitra']],
        ],
        [
            't' => 'Laporan saya ditolak. Apa yang harus dilakukan?',
            'j' => 'Buka laporan yang bertanda merah, baca komentar/alasan admin, perbaiki, lalu klik Kirim lagi.',
            'untuk' => ['portal' => ['teknisi']],
        ],
        [
            't' => 'Kenapa stok barang belum berkurang setelah saya kirim laporan?',
            'j' => 'Stok baru dipotong setelah admin meng-Accept laporan Anda.',
            'untuk' => ['portal' => ['teknisi']],
        ],
        [
            't' => 'Kamera atau lokasi tidak bisa dipakai saat absen.',
            'j' => 'Izinkan akses kamera & lokasi untuk web ini di pengaturan browser, nyalakan GPS, lalu muat ulang halaman.',
            'untuk' => ['portal' => ['teknisi', 'admin']],
        ],
        [
            't' => 'Kapan reimburse saya dicairkan?',
            'j' => 'Reimburse yang disetujui dicairkan sekali di akhir bulan ke rekening di profil Anda.',
            'untuk' => ['portal' => ['teknisi']],
        ],
        [
            't' => 'Apakah boleh membayar tagihan sebagian?',
            'j' => 'Boleh. Unggah bukti sesuai nominal yang ditransfer; status tagihan menjadi angsur sampai lunas.',
            'untuk' => ['portal' => ['mitra']],
        ],
        [
            't' => 'Laporan yang sudah di-accept ternyata salah.',
            'j' => 'Klik Cancel pada laporan itu (hanya bila belum masuk penagihan); laporan kembali ke pending untuk diperbaiki.',
            'untuk' => ['portal' => ['admin'], 'izin' => ['laporan.approve']],
        ],
        [
            't' => 'Saya tiba-tiba keluar (logout) sendiri.',
            'j' => 'Demi keamanan, akun keluar otomatis bila tidak ada aktivitas beberapa menit. Login kembali saja.',
            'untuk' => ['portal' => ['admin', 'teknisi', 'mitra']],
        ],
    ],
];
