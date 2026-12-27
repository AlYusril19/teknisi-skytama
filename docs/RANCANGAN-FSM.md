# Audit & Rancangan: Web Teknisi → Field Service Management (FSM)

Status: **rancangan, belum ada kode yang diubah.** Implementasi dimulai per fase setelah poin di bagian 9 disepakati.
Tanggal audit: 3 Desember 2026.

---

## 1. Kesimpulan singkat

**Tidak perlu web/domain baru.** FSM bisa dibangun di web teknisi ini secara aditif:

- Semua fitur FSM memakai **tabel baru**. Tabel lama (`laporan_kerja`, `galeri`, `tagihan`, `penagihan`, gaji, kendaraan, dst.) tidak diubah strukturnya, paling jauh ditambah satu kolom *nullable* `work_order_id` di `laporan_kerja`.
- Data lama tetap **berfungsi penuh**, bukan sekadar arsip: tagihan mitra, gaji, rekap, dan laporan lama tetap jalan seperti sekarang.
- Login, user, Role & Akses (RBAC yang baru dibuat), notifikasi Telegram, chat laporan, dan integrasi Gudang dipakai ulang. Kalau dibuat web baru, semua ini harus dibangun ulang dan data user harus disinkron dua arah.
- Volume data teknisi kecil (ratusan sampai ribuan laporan per tahun). Dengan indeks yang benar, MySQL + Laravel saat ini cukup cepat; tidak ada alasan performa untuk memisah sistem.

Kapan web baru **baru masuk akal** (saat ini tidak terpenuhi): butuh aplikasi mobile offline-first penuh, database GIS khusus (PostGIS) untuk ribuan titik jaringan dengan analisis spasial, atau tim terpisah yang mengelola FSM. Rancangan tabel GIS di bawah sengaja dibuat terpisah agar bisa dipindah ke PostGIS nanti tanpa mengubah modul lain.

Satu catatan teknis jangka menengah: web teknisi dan Gudang masih **Laravel 10** (dukungan keamanan resmi sudah berakhir Februari 2025), sedangkan Billing sudah Laravel 12. Upgrade ke Laravel 11/12 sebaiknya dijadwalkan sebagai pekerjaan terpisah. Upgrade ini tidak menghalangi FSM dan tidak mengubah data.

---

## 1a. Rencana disederhanakan (yang dipakai sekarang)

Permintaan: mulai dari yang sederhana dan bertahap, jangan langsung ke QC detail. Bagian 4–6 di bawah tetap disimpan sebagai **gambaran jangka panjang**. Pengerjaan mengikuti tahapan ini, dan tiap tahap dipakai dulu di lapangan sebelum lanjut.

| Tahap | Isi (versi sederhana) | Ditunda ke versi lengkap |
|---|---|---|
| **0. Fondasi** ✅ | Cari pelanggan Billing, jenis pekerjaan, audit log, role baru | – |
| **1. Work Order + Tiket** ✅ | Tiket keluhan pelanggan. Admin menulis WO (sasaran: satu/lebih pelanggan, satu desa untuk gangguan massal, atau tanpa pelanggan); teknisi siapa saja **ambil** sendiri atau **gabung**. Status: **baru → ditugaskan → dikerjakan → selesai**, plus **tertunda** dan **dibatalkan**. Dari WO selesai, teknisi membuat laporan kerja yang sudah terisi | 12 status, SLA, lokasi teknisi |
| **2. Foto & data teknis** | Foto per WO + satu form data teknis: panjang kabel, ODP & port, router/ONU (merek, SN, MAC), koordinat dari HP | Perangkat sebelum/sesudah terpisah, riwayat per field |
| **3. Riwayat pelanggan** | Halaman pelanggan Billing menampilkan semua WO + data teknis terakhirnya | – |
| **4. Peta sederhana** | Peta titik pelanggan & ODP dari data teknis | Master ODP/HTB, relasi jaringan, migrasi detail |
| **5. Persetujuan** | Admin **Setujui** atau **Minta revisi** (dengan catatan) | Checklist QC, petugas QC terpisah, skor |
| **6. Rekap kinerja** | Per teknisi: jumlah WO selesai, tepat jadwal, jumlah revisi. Data waktu ambil & luar jam kerja sudah dicatat sejak Tahap 1b; usulan rumus di bagian 11.1 | KPI berbobot, absensi, inventaris, peta (11.2) |

Keputusan yang dipakai untuk Tahap 1:
- WO selesai → teknisi membuat **laporan kerja yang sudah terisi** dari WO. Tagihan, gaji, dan approval laporan tetap lewat jalur lama. Tabel `laporan_kerja` tidak diubah; tautannya disimpan di `work_order.laporan_kerja_id`.
- Admin hanya menulis pekerjaan; teknisi yang mengambil. Penugasan langsung oleh admin tetap ada sebagai cadangan.
- Sasaran WO: pelanggan Billing (bisa banyak), desa (gangguan massal), atau tanpa pelanggan untuk jenis yang tidak wajib pelanggan.
- Billing tidak bisa dihubungi → WO tetap bisa dibuat dengan data pelanggan **isi manual** yang ditandai belum terverifikasi.

---

## 2. Hasil audit

### 2.1 Web Teknisi (proyek ini)

| Aspek | Temuan |
|---|---|
| Framework | Laravel 10, PHP 8.2, Blade + template Sneat, JS vanilla (tanpa build Vite untuk halaman admin) |
| Database | MySQL `teknisi_by_claude`, 60+ migration; perubahan terakhir sudah aditif |
| Autentikasi | Tidak ada password lokal. Login ke API Gudang (`/api/login`), token Sanctum Gudang disimpan di session, middleware `auth.api`. User dicermin ke tabel `users` (UserMirror) |
| Hak akses | RBAC: tabel `peran`, `peran_user`, service `HakAkses`, middleware `izin:` / `portal:`, helper `punyaIzin()` |
| Pekerjaan teknisi | `laporan_kerja`: satu laporan per kegiatan, `jenis_kegiatan` (mitra, pemasangan, perbaikan, migrasi, pemutusan, …), status `draft/pending/selesai`, foto di `galeri`, teknisi/helper tag, kendaraan per orang, reimburse |
| "Customer" di web ini | `laporan_kerja.customer_id` = **customer/mitra di Gudang** (B2B, ditagih per laporan). Ini **berbeda** dari pelanggan internet di Billing |
| Material | Lewat API Gudang: barang keluar = `POST /api/penjualan` (tercatat `laporan_id`), barang kembali = `POST /api/pembelian` |
| Keuangan | Tagihan mitra (rumus lama & mesin baru), penagihan, pembayaran, gaji staff, reimburse |
| Notifikasi | Telegram lewat API Gudang (`/api/send-message`, `/api/send-photo`) + NotifikasiService |
| Belum ada | Work order/tiket, penugasan, status lapangan, data teknis perangkat, GIS, QC, KPI, audit log umum |

### 2.2 API Billing (`http://127.0.0.1:8081` = folder `billing - by Claude`, Laravel 12)

Diperiksa dari kode (`routes/api.php`, `docs/API.md`, Resource) dan dicoba langsung (`GET /api/v1/customers` tanpa kredensial → `401`, berarti API hidup dan terlindungi).

| Aspek | Temuan |
|---|---|
| Base URL | `{APP_URL}/api/v1`, selalu JSON, error berformat seragam |
| Auth server-ke-server | Header `X-API-Key: <BILLING_API_KEY>`. **Default hanya baca** (semua `*.view` kecuali audit). Hak tulis ditambah lewat `BILLING_API_PERMISSIONS` di `.env` Billing |
| Auth user | `POST /auth/login` memakai **akun Gudang** yang sama → Bearer token. Login baru membatalkan token Billing sebelumnya milik user itu, jadi **tidak cocok** dipakai web teknisi atas nama user (akan menendang sesi Billing mereka) |
| Cari pelanggan | `GET /customers?search=` mencari di kode, nama KTP, alias, no. HP; filter `status`, pagination |
| Detail pelanggan | `GET /customers/{id atau CUS000012}`: id, customer_code, name, alias, phone, village, address, latitude, longitude, google_maps_url, installation_location, installation_date, status, `services[]` (service_number, paket + kecepatan, status layanan, harga). NIK/NPWP tidak pernah dikirim |
| Data jaringan | Tabel `service_connections` di Billing punya `olt, pon, onu_sn, onu_model, port, vlan, mac_address, pppoe_username`. Diakses lewat endpoint `network/*` (perlu izin jaringan) |
| ODP/HTB | **Tidak ada** di Billing |
| Tulis koordinat | Hanya lewat `PUT /customers/{id}`, yang mewajibkan semua field wajib **termasuk NIK**, padahal NIK tidak dikirim API. Akibatnya web teknisi **tidak bisa** memperbarui koordinat di Billing tanpa endpoint baru di Billing |

### 2.3 API Gudang (`http://127.0.0.1:8000`, Laravel 10)

| Aspek | Temuan |
|---|---|
| Auth | Sanctum (`auth:sanctum`), token dari login |
| Endpoint yang dipakai teknisi | `get-barang`, `get-barang-global`, `get-barang-kembali`, `get-customer`, `get-user/{id}`, `get-teknisi/{id}`, `get-helper/{id}`, `get-user-admin`, `penjualan`, `pembelian`, `get-penjualan*`, `send-message`, `send-photo` |
| Stok per teknisi | **Tidak ada.** Gudang hanya mencatat barang keluar ke laporan (penjualan) dan barang kembali (pembelian). Tidak ada konsep "barang dibawa teknisi", rusak, hilang, belum dipertanggungjawabkan |
| Absensi | Tabel `absensi` & `absensi_logs` **ada** di DB Gudang (jam masuk/pulang, koordinat, foto, status hadir/izin/sakit/alpha), tetapi **belum ada endpoint API** untuk membacanya |

---

## 3. Arsitektur yang diusulkan

```
                ┌──────────────── Web Teknisi (FSM) ────────────────┐
 Admin / Kepala │ Work Order ─ Penugasan ─ Status & Log ─ QC ─ KPI   │
 Teknisi / QC   │      │            │            │                    │
                │ Data teknis ─ Perangkat ─ GIS ─ Dokumentasi        │
                │      │                                              │
                │ laporan_kerja (lama, tetap) ── tagihan mitra/gaji   │
                └──────┬───────────────┬─────────────────┬────────────┘
                       │ X-API-Key      │ token Sanctum    │
                 ┌─────▼─────┐   ┌──────▼──────┐          │
                 │  Billing  │   │   Gudang    │◄─────────┘
                 │ pelanggan │   │ user, stok, │
                 │ & layanan │   │ absensi     │
                 └───────────┘   └─────────────┘
```

Prinsip:

1. **Billing = master pelanggan.** Web teknisi hanya menyimpan `billing_customer_id` + snapshot saat WO dibuat. Tidak ada salinan master pelanggan.
2. **Gudang = master user & stok.** Web teknisi tidak mengubah stok tanpa transaksi Gudang.
3. **Web teknisi = master data lapangan**: WO, data teknis, perangkat terpasang, titik ODP/HTB, riwayat koordinat, dokumentasi, QC, KPI.
4. Komunikasi API lewat **service layer**: `app/Services/Billing/BillingClient.php` (baru), dan pemanggilan Gudang yang selama ini tersebar di controller dipindah bertahap ke `GudangClient` ketika modul yang memakainya disentuh.
5. Semua proses multi-tabel memakai **transaksi DB**. Semua perubahan penting masuk **audit log** append-only.

### 3.1 Klien API Billing

- Konfigurasi `.env`: `BILLING_API_URL`, `BILLING_API_KEY`, `BILLING_API_TIMEOUT=5`, dibaca lewat `config/services.php`.
- `Http::withHeaders(['X-API-Key' => …])->acceptJson()->timeout(5)->retry(2, 300)`.
- Hasil pencarian di-cache singkat (60 detik). Setiap kegagalan dicatat ke `storage/logs` (tanpa API key).
- **Saat Billing mati:** pencarian menampilkan pesan jelas. WO yang sudah ada tetap bisa dibuka dan dikerjakan karena memakai snapshot. WO baru untuk pelanggan Billing bisa ditunda, atau dibuat dengan tanda "snapshot manual, belum terverifikasi" (perlu keputusan, lihat bagian 9).

---

## 4. Rancangan database (semua tabel baru)

Konvensi: nama tabel bahasa Indonesia seperti tabel lama. Kolom baru di tabel lama selalu `nullable`. Tidak ada `ON DELETE CASCADE` ke data histori. Hapus diganti status `dibatalkan`/`nonaktif`.

### 4.1 Master & konfigurasi

| Tabel | Kolom utama | Fungsi |
|---|---|---|
| `jenis_pekerjaan` | kode, nama, tingkat_kesulitan (1–5), durasi_standar_menit, bobot_kpi, perlu_qc (bool), perlu_pelanggan (bool), aktif | 9 jenis dari spesifikasi; diatur admin tanpa ubah kode |
| `qc_checklist` | jenis_pekerjaan_id (null = semua), kode, label, wajib, urutan, aktif | Butir checklist QC |
| `kpi_indikator` | kode, nama, bobot, arah (makin tinggi/rendah makin baik), parameter (JSON), aktif | Bobot KPI diatur manajemen |

### 4.2 Work Order

| Tabel | Kolom utama |
|---|---|
| `work_order` | id, **nomor** unik (`WO-2612-0001`), jenis_pekerjaan_id, prioritas (rendah/normal/tinggi/darurat), **billing_customer_id**, billing_service_id, **snapshot_pelanggan** (JSON: kode, nama, alias, HP, alamat, desa, paket, status, koordinat, waktu ambil), mitra_customer_id (Gudang, untuk pekerjaan mitra), deskripsi, jadwal_mulai, batas_selesai (SLA), diterima_at, berangkat_at, mulai_at, selesai_at, disetujui_at, **status**, hasil (berhasil/gagal/sebagian), catatan_teknisi, dibuat_oleh, laporan_kerja_id (null), timestamps |
| `work_order_teknisi` | work_order_id, user_id, peran (utama/pendamping), ditugaskan_oleh, ditugaskan_at, dilepas_at |
| `work_order_log` | work_order_id, aksi, dari_status, ke_status, user_id, catatan, data (JSON), ip, created_at. **Append-only** |

Indeks: `(status, jadwal_mulai)`, `billing_customer_id`, `nomor` unik, `(user_id)` di tabel penugasan.

**Status & transisi** (dijaga satu service `AlurWorkOrder`, bukan di controller):

```
menunggu_penugasan → ditugaskan → diterima → dalam_perjalanan → dikerjakan
dikerjakan ⇄ menunggu_material
dikerjakan → menunggu_konfirmasi → selesai
selesai → menunggu_qc → disetujui
menunggu_qc → revisi → dikerjakan
(status apa pun sebelum selesai) → dibatalkan   [hanya admin/kepala teknisi, wajib alasan]
selesai → disetujui   [jenis yang perlu_qc = false]
```

Teknisi hanya bisa menggerakkan WO yang ditugaskan kepadanya, dan hanya transisi lapangan (diterima → … → selesai). Penugasan, pembatalan, QC, dan persetujuan hanya untuk peran yang berizin.

### 4.3 Data teknis, perangkat, dan migrasi

| Tabel | Kolom utama | Catatan |
|---|---|---|
| `koneksi_pelanggan` | billing_customer_id, billing_service_id, titik_jaringan_id (ODP/HTB), port, jenis_kabel, panjang_kabel_m, redaman_dbm, catatan, **berlaku_sejak**, **berakhir_at**, work_order_id, dicatat_oleh | Satu baris per versi; versi lama ditutup (`berakhir_at`), tidak ditimpa |
| `perangkat_pelanggan` | billing_customer_id, jenis (router/onu/ont/modem/lainnya), merek, tipe, serial_number, mac_address, kondisi, **dipasang_wo_id**, dipasang_at, **dilepas_wo_id**, dilepas_at, alasan_lepas, barang_gudang_id (null) | Sebelum/sesudah = perangkat yang dilepas dan dipasang di WO yang sama |
| `lokasi_pelanggan` | billing_customer_id, latitude, longitude, alamat, sumber (billing/gps_perangkat/pilih_peta), akurasi_m, berlaku_sejak, berakhir_at, work_order_id, dicatat_oleh | Riwayat koordinat pelanggan. Koordinat awal diambil dari Billing |
| `migrasi_pelanggan` | work_order_id, lokasi_lama_id, lokasi_baru_id, koneksi_lama_id, koneksi_baru_id, kabel_tambahan_m, alasan | Menunjuk ke baris riwayat, jadi data lama tidak pernah ditimpa |
| `riwayat_perubahan` | tabel, record_id, field, nilai_lama, nilai_baru, user_id, work_order_id, created_at | Untuk koreksi data teknis di luar WO |

### 4.4 GIS jaringan

| Tabel | Kolom utama |
|---|---|
| `titik_jaringan` | jenis (odc/odp/htb/tiang/lainnya), kode unik, nama, latitude, longitude, kapasitas_port, induk_id (relasi ODC→ODP), desa, status (aktif/nonaktif), catatan |
| `titik_jaringan_riwayat` | titik_jaringan_id, latitude, longitude, data (JSON), user_id, created_at |
| `lokasi_teknisi` | user_id, work_order_id, latitude, longitude, akurasi_m, created_at. **Hanya** saat WO berstatus dalam_perjalanan/dikerjakan dan teknisi mengizinkan; dihapus otomatis setelah 30 hari |

Peta memakai **Leaflet + OpenStreetMap** (gratis, tanpa API key). Koordinat disimpan `DECIMAL(10,7)`, sama dengan absensi Gudang. Relasi pelanggan ↔ ODP/HTB diambil dari `koneksi_pelanggan` yang masih berlaku. Struktur ini bisa diekspor ke GeoJSON atau dipindah ke PostGIS nanti.

### 4.5 Dokumentasi

`dokumentasi_wo`: work_order_id, kategori (sebelum/proses/hasil/perangkat/odp_htb/pengukuran/persetujuan_pelanggan), path, ukuran, latitude, longitude, diunggah_oleh, created_at. Gambar dikompres seperti nota reimburse (maks 1280 px, JPEG 70). Tabel `galeri` lama tetap untuk laporan lama.

### 4.6 Quality Control

| Tabel | Kolom utama |
|---|---|
| `qc_pemeriksaan` | work_order_id, petugas_id, hasil (lulus/perlu_revisi/gagal), skor, catatan, alasan_revisi, created_at |
| `qc_pemeriksaan_item` | qc_pemeriksaan_id, qc_checklist_id, nilai (ok/tidak/na), catatan |

Petugas QC **tidak boleh** sama dengan teknisi yang ditugaskan di WO tersebut; ini dicek di backend. Setiap putaran QC disimpan, jadi jumlah revisi bisa dihitung.

### 4.7 Inventaris teknisi

| Tabel | Kolom utama |
|---|---|
| `mutasi_barang_teknisi` | user_id, barang_id (Gudang), jenis (bawa/pakai/kembali/pasang/lepas/rusak/hilang), jumlah, serial_number, work_order_id, ref_gudang (id penjualan/pembelian), status (menunggu/terkonfirmasi), catatan, dicatat_oleh, created_at |

Saldo "barang di tangan teknisi" = jumlah mutasi, sehingga bisa ditelusuri per transaksi. Pengurangan stok **tetap hanya** lewat transaksi Gudang (penjualan/pembelian) yang sudah ada, dengan referensi WO. Jenis "bawa / rusak / hilang" membutuhkan endpoint baru di Gudang (lihat bagian 9).

### 4.8 KPI

| Tabel | Kolom utama |
|---|---|
| `kpi_nilai_harian` | user_id, tanggal, kpi_indikator_id, nilai, sumber (JSON: daftar id WO/QC/mutasi/absensi yang dipakai), dihitung_at |
| `kpi_rekap` | user_id, periode (minggu/bulan), mulai, selesai, skor_total, rincian (JSON), versi_bobot |
| `kpi_penyesuaian` | user_id, periode, indikator, nilai, alasan, oleh. Penyesuaian manual tercatat terpisah, nilai otomatis tidak ditimpa |

Dihitung oleh perintah terjadwal (`php artisan kpi:hitung`) setiap malam, bukan saat halaman dibuka. Nilai dinormalisasi dengan **tingkat kesulitan** dan **durasi standar** per jenis pekerjaan. Contoh: ketepatan waktu = selesai ≤ batas_selesai; produktivitas = Σ(bobot jenis) per hari kerja. Setiap angka bisa diklik untuk melihat sumber datanya.

### 4.9 Audit log & hak akses

- `audit_log`: user_id, aksi, model, model_id, sebelum (JSON), sesudah (JSON), ip, user_agent, created_at. Ditulis lewat satu helper. Tidak ada menu hapus; hanya baca untuk Owner/GM.
- Peran baru di RBAC yang sudah ada: **Owner/Direktur, Finance/GM, Kepala Teknisi, Petugas QC** (Admin & Teknisi sudah ada).
- Izin baru, contohnya: `wo.lihat_semua`, `wo.buat`, `wo.tugaskan`, `wo.batalkan`, `wo.kerjakan`, `wo.setujui`, `qc.periksa`, `data_teknis.ubah`, `gis.kelola`, `inventaris.kelola`, `kpi.lihat`, `kpi.atur`, `audit.lihat`, `dashboard.manajemen`.

### 4.10 Kaitan dengan `laporan_kerja` (data lama)

- Kolom baru `laporan_kerja.work_order_id` (nullable). Laporan lama bernilai `NULL` dan tampil persis seperti sekarang.
- Usulan alur: saat WO mencapai **selesai**, teknisi diarahkan ke form laporan kerja yang sudah terisi dari WO (tanggal, jam, jenis, teknisi, alamat). Tagihan mitra, gaji, kendaraan, dan reimburse tetap memakai laporan kerja, jadi **rumus keuangan tidak disentuh**.
- Riwayat pelanggan menampilkan data dari WO. Laporan lama jenis pemasangan/perbaikan/migrasi tidak punya ID Billing. Laporan lama itu bisa ditautkan manual ke pelanggan Billing (opsional, fitur bantu) atau dibiarkan sebagai arsip yang tetap bisa dicari.

---

## 5. Alur kerja utama

1. **Buat WO** (admin/kepala teknisi): cari pelanggan Billing (nama/kode/HP) → pilih layanan → snapshot disimpan → pilih jenis, prioritas, jadwal, deskripsi.
2. **Tugaskan**: pilih teknisi utama + pendamping → notifikasi Telegram.
3. **Lapangan** (teknisi, tampilan HP): Terima → Berangkat → Mulai (ambil GPS) → foto sebelum → isi data teknis/perangkat/material → foto hasil → Selesai (atau Menunggu material / Menunggu konfirmasi).
4. **Laporan kerja** terisi otomatis dari WO untuk jalur tagihan/gaji yang sudah ada.
5. **QC** oleh petugas berizin: checklist → Lulus (WO disetujui) / Perlu revisi (WO kembali ke teknisi dengan alasan) / Gagal.
6. **KPI** dihitung malam hari dari WO, QC, mutasi barang, dan absensi.

---

## 6. Tahapan implementasi

Setiap fase bisa di-push ke master sendiri-sendiri, hanya menambah menu baru, dan tidak mengubah halaman lama.

| Fase | Isi | Butuh perubahan di sistem lain? |
|---|---|---|
| **0. Fondasi** | `audit_log`, `BillingClient` + config, halaman cari pelanggan Billing (baca saja), peran & izin baru, master jenis pekerjaan | API key Billing untuk web teknisi |
| **1. Work Order** | WO, penugasan, status + log, notifikasi, daftar WO teknisi, tautan ke laporan kerja | Tidak |
| **2. Data teknis & dokumentasi** | koneksi, perangkat sebelum/sesudah, riwayat perubahan, foto per kategori, halaman riwayat pelanggan | Tidak |
| **3. GIS & migrasi** | titik ODP/HTB, peta, ambil GPS, riwayat koordinat, modul migrasi | Opsional: endpoint lokasi di Billing |
| **4. QC** | checklist, pemeriksaan, revisi | Tidak |
| **5. Inventaris** | mutasi barang teknisi berreferensi WO | **Ya**: endpoint baru di Gudang |
| **6. KPI & dashboard** | perhitungan terjadwal, rekap, grafik, dashboard manajemen + filter | **Ya**: endpoint absensi di Gudang |

Setiap fase menyertakan migration aditif, validasi backend, otorisasi per endpoint, skrip uji (pola yang sama dengan uji sebelumnya: transaksi + rollback, `Http::fake` untuk Billing/Gudang), dan dokumentasi endpoint/tabel di folder `docs/`.

---

## 7. Keamanan data lama (production)

- Tidak ada `DROP`, `RENAME`, atau `NOT NULL` baru di tabel lama.
- Migration dibungkus `Schema::hasTable` / `hasColumn` agar aman dijalankan ulang.
- Menu FSM hanya muncul untuk peran yang diberi izin, sehingga bisa diuji di production oleh admin dulu sebelum dibuka ke teknisi.
- Fitur yang bergantung pada API luar dibungkus try/catch. Kalau Billing atau Gudang mati, halaman lama tetap jalan.
- Sebelum deploy tiap fase: backup DB (`mysqldump`), lalu `php artisan migrate`, lalu `php artisan view:clear`.

---

## 8. Yang tidak dikarang / masih perlu dibuat di sistem lain

| Kebutuhan | Status sekarang | Usulan |
|---|---|---|
| Baca pelanggan & layanan | **Tersedia** (`GET /customers`, `GET /customers/{id}`) | Dipakai apa adanya dengan API key baca-saja |
| Tulis koordinat / data ONU ke Billing | Tidak ada jalur aman (PUT customer wajib NIK) | Endpoint kecil baru di Billing, mis. `PATCH /customers/{id}/location`, **atau** koordinat cukup disimpan di web teknisi |
| Data ONU/OLT dari Billing (`service_connections`) | Ada, tapi di endpoint jaringan yang berizin khusus | Tambah izin `network.view` ke API key bila ingin ditampilkan di WO |
| Barang dibawa / rusak / hilang | Tidak ada di Gudang | Endpoint baru di Gudang, atau mutasi dicatat di web teknisi saja (tanpa mengubah stok) |
| Absensi untuk KPI | Tabel ada, **API tidak ada** | Endpoint baca baru di Gudang, mis. `GET /api/get-absensi?user_id=&dari=&sampai=` |

---

## 9. Keputusan yang dibutuhkan sebelum Fase 0

1. **Tempat pengembangan:** di web teknisi ini secara aditif (usulan), atau tetap ingin web baru?
2. **Kaitan WO ↔ laporan kerja:** WO selesai → laporan kerja terisi otomatis (usulan), atau WO menggantikan laporan kerja untuk pekerjaan pelanggan Billing?
3. **Pekerjaan mitra (B2B)** juga dibuat lewat WO, atau WO hanya untuk pelanggan Billing dulu?
4. **Billing di production:** apakah Billing sudah dipakai di production, dan boleh dibuatkan API key khusus web teknisi?
5. **Perubahan di Gudang & Billing** (endpoint absensi, barang dibawa teknisi, update lokasi): boleh dikerjakan di repo masing-masing, atau web teknisi dibuat tanpa mengubah sistem lain dulu?
6. **Billing tidak bisa dihubungi:** WO pelanggan baru ditunda, atau boleh dibuat dengan snapshot manual yang ditandai belum terverifikasi?

---

## 10. Progres

### Fase 0 — Fondasi (selesai, belum di-commit)

Keputusan 1 disepakati: FSM dibangun di web teknisi ini secara aditif.

| Bagian | Berkas |
|---|---|
| Migration aditif: `audit_log`, `jenis_pekerjaan` (9 jenis bawaan), role bawaan baru | `database/migrations/2026_12_08_100000_create_fsm_fondasi_tables.php` |
| Klien API Billing (timeout 5 dtk, ulang 2× bila koneksi putus, cache 60 dtk, log tanpa API key) | `app/Services/Billing/BillingClient.php`, `BillingTidakTersedia.php`, `config/services.php` (`billing`) |
| Pencatat audit (gagal mencatat tidak menggagalkan aksi; kolom rahasia disamarkan) | `app/Services/Audit.php`, `app/Models/AuditLog.php` |
| Halaman **Pelanggan Billing**: semua pelanggan langsung tampil (25 per halaman, nomor halaman), cari (nama/alias/kode/HP + status), detail + layanan; JSON `pelanggan-billing-cari` untuk form WO & tiket | `PelangganBillingController`, `resources/views/admin/fsm/pelanggan_*.blade.php` |
| Master **Jenis Pekerjaan** (tambah/ubah/nonaktifkan, tanpa hapus) | `JenisPekerjaanController`, `resources/views/admin/fsm/jenis_pekerjaan.blade.php` |
| **Audit Log** (hanya baca, filter aksi/user/tanggal). Sudah mencatat: perubahan jenis pekerjaan, buat/ubah/hapus role, atur role user | `AuditLogController`, `resources/views/admin/fsm/audit_log.blade.php`, `PeranController` |
| Izin baru `pelanggan.lihat`, `jenis_pekerjaan`, `audit.lihat`; role bawaan baru Owner/Direktur (semua izin), Finance/GM, Kepala Teknisi, Petugas QC; menu **Lapangan** | `app/Services/HakAkses.php`, `layouts/app_sneat_admin.blade.php`, `routes/web.php` |

Role **Admin tidak otomatis** mendapat izin FSM. Superadmin yang mencentang di Role & Akses, agar menu baru bisa dicoba dulu tanpa terlihat semua admin. Role Owner/GM/Kepala Teknisi/Petugas QC baru dipakai bila superadmin menetapkannya ke user.

Hasil uji (skrip, DB di-rollback, Billing dipalsukan): matriks akses 8 role sesuai izin; pencarian mengirim `X-API-Key` dan parameter yang benar; Billing mati / API key ditolak / belum dikonfigurasi → pesan jelas, tidak ada error 500; link peta non-http tidak dirender; audit mencatat hanya field yang berubah; halaman lama (approval, beranda admin) tetap 200.

**Deploy Fase 0**

1. Backup database.
2. Tambah di `.env` production:
   ```
   BILLING_API_URL=https://<alamat-billing>
   BILLING_API_KEY=<nilai BILLING_API_KEY di .env Billing; Billing saat ini hanya mendukung satu API key>
   BILLING_API_TIMEOUT=5
   ```
3. `php artisan migrate --force`
4. `php artisan config:clear` dan `php artisan view:clear`
5. Superadm### Tahap 1 — Work Order ambil-sendiri + tiket pelanggan (selesai, belum di-commit)

**Alur**

1. **Tiket** (menu Lapangan → Tiket Pelanggan): admin/CS mencatat keluhan. Pelanggan dicari dari Billing atau diisi manual; desa ikut dari data Billing. Kanal (telepon/WA/datang) dan kategori (mati, lambat, putus, dll). Bila ada ≥2 tiket terbuka dari desa yang sama, daftar tiket menampilkan peringatan **kemungkinan gangguan massal**.
2. **Work order**: admin cukup menulis pekerjaannya (jenis, prioritas, jadwal opsional, keterangan) dan memilih **sasaran**:
   - **Pelanggan**: satu atau lebih (maks. 50), dicari dari Billing dan/atau isi manual (ditandai "belum terverifikasi").
   - **Desa**: untuk gangguan satu blok (mis. kabel fiber putus). Daftar desa + jumlah pelanggan diambil dari Billing (`collection/villages`); semua pelanggan desa dianggap terdampak, tidak perlu dipilih satu per satu. Bila Billing mati, nama desa diketik.
   - **Tanpa pelanggan**: pemeliharaan, relokasi kabel, dll.
   Tiket terbuka bisa dicentang di form (atau dari daftar tiket: centang beberapa → *Buat work order*). Pelanggan dari tiket ikut masuk ke WO.
3. Setelah disimpan, WO **diumumkan** lewat Telegram ke semua teknisi & helper aktif. Admin tidak perlu memilih teknisi (tombol *Tugaskan langsung* tetap ada sebagai cadangan).
4. Teknisi, menu **Tugas** (angka merah = belum diambil, biru = tugas saya):
   - **Ambil**: teknisi pertama menjadi teknisi utama. Bila dua orang menekan bersamaan, yang kedua ditolak (dikunci di database) dan diarahkan ke **Gabung**.
   - **Gabung**: teknisi lain ikut membantu WO yang sedang berjalan (gangguan besar).
   - Hanya yang sudah ikut yang bisa **Mulai → Tunda** (wajib alasan) **→ Selesai** (wajib catatan). Ada tombol telepon/WA/peta per pelanggan.
5. Keluhan yang masuk belakangan bisa **ditautkan** ke WO yang masih berjalan (dari halaman tiket atau halaman WO).
6. WO selesai → semua tiketnya otomatis **selesai**. WO dibatalkan → tiketnya kembali **terbuka**. Tiket juga bisa **ditutup** tanpa WO (wajib catatan, mis. selesai lewat telepon) dan **dibuka kembali**.
7. Setelah selesai, teknisi menekan **Buat laporan kerja**: form laporan lama terisi (jenis, tanggal, jam, keterangan + nomor WO + kode pelanggan + hasil, alamat). Laporan masuk approval admin seperti biasa dan WO menyimpan tautannya.

**Status WO**: baru (belum diambil) → ditugaskan (sudah diambil) → dikerjakan ⇄ tertunda → selesai, atau dibatalkan. **Status tiket**: terbuka → diproses (ada WO) → selesai, atau ditutup. Semua perubahan tercatat di riwayat WO; buat/ubah/batal WO dan buat/tutup/buka tiket masuk Audit Log.

| Bagian | Berkas |
|---|---|
| Migration aditif `work_order`, `work_order_pelanggan`, `work_order_teknisi`, `work_order_log`, `tiket` | `database/migrations/2026_12_09_100000_create_work_order_tables.php` |
| Model & aturan status (ambil, gabung, tautkan tiket, batal) | `app/Models/WorkOrder*.php`, `app/Models/Tiket.php`, `app/Services/AlurWorkOrder.php` |
| Admin WO | `WorkOrderController`, `resources/views/admin/fsm/work_order_*.blade.php`, `partials/pelanggan_manual.blade.php` |
| Tiket | `TiketController`, `resources/views/admin/fsm/tiket_*.blade.php` |
| Teknisi | `TugasTeknisiController`, `resources/views/teknisi/tugas_*.blade.php`, `teknisi/partials/kartu_tugas.blade.php`, menu di `layouts/app_sneat.blade.php` |
| Laporan dari WO | `LaporanKerjaController` (`create` menerima `?wo=`, `store` menautkan), `teknisi/partials/isi_dari_work_order.blade.php`, `JenisPekerjaan::KEGIATAN_LAPORAN` |
| Daftar desa Billing (cache 10 menit) | `BillingClient::daftarDesa()` |
| Izin baru `work_order` dan `tiket` (otomatis untuk Kepala Teknisi & Owner; Admin dicentang superadmin) | `HakAkses`, `routes/web.php`, menu admin |

Catatan Billing: API Billing belum punya filter pelanggan per desa, jadi WO sasaran desa menyimpan nama desa + perkiraan jumlah pelanggan (dari `collection/villages`), bukan daftar anggotanya.

Hasil uji (45 pemeriksaan, DB di-rollback, Billing & Gudang dipalsukan): matriks akses; daftar pelanggan tanpa kata kunci + halaman 2; tiket Billing/manual, nomor `TKT-yymm-0001`, peringatan gangguan massal; WO multi-pelanggan (tanpa duplikat dengan pelanggan tiket), WO desa (nama dinormalkan, ±jumlah), penolakan desa kosong / tanpa sasaran, Billing mati; ambil, ambil kedua ditolak, gabung (tidak dobel), aksi sebelum ikut 404; tautkan tiket saat WO berjalan; WO selesai → tiket selesai; prefill & tautan laporan; WO batal → tiket terbuka; tutup/buka tiket; admin tanpa izin ditolak. Uji Fase 0 (28) tetap lolos.

Belum termasuk (tahap berikutnya): foto & data teknis di WO, riwayat pelanggan, peta, rekap kinerja. Teknisi pendamping belum otomatis tercentang sebagai tag di form laporan.

**Deploy Tahap 1** (bersama Fase 0 bila dideploy sekaligus):

1. Backup database.
2. `php artisan migrate --force` (semua tabel baru; tabel lama tidak diubah).
3. `php artisan config:clear` dan `php artisan view:clear`.
4. Superadmin: Role & Akses → centang izin **Work order** dan **Tiket** untuk role yang perlu (mis. Admin).
5. Pastikan teknisi punya ID Telegram agar menerima pengumuman WO baru.

### Tahap 1b — Prioritas: rating pelanggan, gangguan massal, urgensi (selesai, belum di-commit)

Rating pelanggan **dihitung di Billing** (skor semu 1–10, tier tinggi/sedang/rendah, dihitung harian oleh `customers:rate` di Billing). Web teknisi hanya **membaca** lewat `GET /api/v1/customer-ratings` (hak `customer-ratings.view` sudah termasuk hak baca API key bawaan) dan menyalin skornya ke tiket / WO saat dibuat, sehingga tampilan tetap ada walau Billing sedang mati.

**Aturan urutan antrean** (daftar Tugas teknisi dan daftar Work Order admin memakai urutan yang sama):

| Urutan | Aturan | Keterangan |
|---|---|---|
| 1 | **URGEN** | terdampak ≥ `FSM_AMBANG_URGEN` (bawaan 20 pelanggan) |
| 2 | **Gangguan massal**, diurutkan per **nilai blok** | sasaran desa, atau ≥ `FSM_AMBANG_MASSAL` (bawaan 5) pelanggan. Nilai blok = jumlah skor rating semua pelanggan terdampak (+ jumlah terdampak). Blok dengan banyak pelanggan bernilai tinggi diperbaiki lebih dulu |
| 3 | **Diutamakan** | saran rating tinggi yang **diterima** admin |
| 4 | Prioritas pilihan admin | darurat → tinggi → normal → rendah |
| 5 | **Urutan masuk** | waktu tiket tertua yang ditautkan, atau waktu WO dibuat (sesuai urutan admin mencatat) |

**Saran rating tinggi (perorangan)**: hanya untuk jenis **Perbaikan**. Bila ada pelanggan dengan skor ≥ `FSM_RATING_TINGGI` (bawaan 8), WO mendapat tanda *Saran prioritas*, dan admin melihat pemberitahuan di daftar WO dan tombol di detail WO:
- **Terima, utamakan** → WO naik ke urutan 3.
- **Tolak, sesuai urutan** → WO tetap di urutan masuk (5).
Keputusan dicatat di riwayat WO dan Audit Log. **Saran gugur otomatis** bila WO termasuk gangguan massal (termasuk saat tiket baru ditautkan dan jumlah terdampak melewati ambang).

**Gangguan massal**: detail WO (admin & teknisi) menampilkan daftar **"Pulihkan lebih dulu"** = 10 pelanggan dengan rating tertinggi di blok tersebut. Daftar WO admin menampilkan kartu **urutan perbaikan** antar blok, nomor 1 bertanda *Perbaiki dulu*.

**Notifikasi urgensi** (Telegram):
- WO urgen: pesan 🚨 ke semua teknisi & helper (dengan 3 pelanggan yang perlu dipulihkan dulu), dan ke admin (lewat `sendMessageAdmin`, daftar admin dari Gudang; cadangan: user lokal admin/superadmin).
- Gangguan massal (tidak urgen): pengumuman ⚠️ ke teknisi.
- Tiket terbuka dari satu desa mencapai `FSM_TIKET_MASSAL` (bawaan 3): pesan ⚠️ "kemungkinan gangguan massal" ke admin, sekali per desa per hari.

**Ambang bisa diubah di `.env`** (opsional, tanpa perlu ubah kode): `FSM_RATING_TINGGI`, `FSM_AMBANG_MASSAL`, `FSM_AMBANG_URGEN`, `FSM_TIKET_MASSAL`. Lihat `config/fsm.php`.

**Data persiapan KPI** yang mulai dicatat sekarang (belum dihitung menjadi nilai):

| Data | Kolom |
|---|---|
| Waktu WO masuk antrean | `work_order.antre_at` |
| Waktu pertama diambil | `work_order.diambil_at` |
| Menit dari antre sampai teknisi ambil / gabung | `work_order_teknisi.menit_respons` |
| Diambil di luar jam kerja (tidak ada shift aktif yang memuat jam itu, atau hari libur nasional / cuti bersama) | `work_order_teknisi.luar_jam_kerja` (`null` bila shift belum diatur) |
| Utama / pendamping | `work_order_teknisi.utama` |

| Bagian | Berkas |
|---|---|
| Migration aditif (kolom baru di tabel FSM saja) | `database/migrations/2026_12_10_100000_add_prioritas_to_fsm_tables.php` |
| Aturan prioritas, saran, blok, urgensi, data KPI | `app/Services/PrioritasWorkOrder.php`, `config/fsm.php` |
| Baca rating Billing | `BillingClient::ratingPelanggan()`, `ratingDesa()` (cache 10 menit) |
| Tampilan | `admin/fsm/partials/prioritas_wo.blade.php`, daftar & detail WO, daftar & detail tiket, `teknisi/tugas_*`, `kartu_tugas` |

Hasil uji (35 pemeriksaan baru, DB di-rollback, Billing & Gudang dipalsukan, jam dibekukan): rating tersimpan di tiket & snapshot WO; saran hanya untuk perbaikan dengan rating ≥ 8; urutan masuk memakai waktu tiket; terima / tolak / keputusan kedua ditolak / admin tanpa izin ditolak; urutan antrean lengkap (urgen → blok → diutamakan → urutan masuk); saran gugur pada 5 pelanggan; notifikasi urgen ke teknisi & admin, notifikasi tiket menumpuk hanya sekali; terdampak dihitung ulang saat tiket ditautkan; data KPI di luar jam kerja / jam shift / hari libur; Billing mati tetap aman. Uji Fase 0 (28) & Tahap 1 (48) tetap lolos. Dicoba juga ke API Billing lokal asli (rating terbaca).

**Deploy Tahap 1b**: backup DB → `php artisan migrate --force` → `php artisan config:clear` → `php artisan view:clear`. Pastikan di Billing perintah `customers:rate` sudah terjadwal (tanpa itu rating kosong dan semua WO memakai urutan masuk).

---

## 11. Persiapan tahap berikutnya: KPI teknisi, pelacakan peta, aplikasi mobile

Bagian ini **rancangan untuk didiskusikan**, belum dikerjakan.

### 11.1 KPI teknisi (disepakati 3 Des 2026, sudah dibuat: lihat Tahap 2 di bawah)

Permintaan: *nilai KPI teknisi naik bila tetap mengambil tiket walau sedang tidak ada jam kerja.* Tafsiran yang dipakai di rancangan ini (**sudah disetujui pemilik, 3 Des 2026**):

> WO yang masuk di luar jam kerja dan diambil teknisi = **bonus**, bukan dihitung terlambat. Keterlambatan mengambil hanya dihitung dari menit **di dalam jam kerja**.

Usulan komponen (nilai per bulan, 0–100):

| Komponen | Bobot usulan | Cara hitung (dari data yang sudah / akan dicatat) |
|---|---|---|
| Kecepatan ambil | 25 | Menit respons (hanya menit dalam jam kerja) dibanding target per urutan: urgen ≤ 15 mnt, massal ≤ 30, diutamakan ≤ 60, lainnya ≤ 120 |
| Penyelesaian | 35 *(dinaikkan dari 30 agar jumlah bobot = 100)* | Jumlah WO selesai × `jenis_pekerjaan.bobot_kpi` × faktor `tingkat_kesulitan` (sudah ada di master Jenis Pekerjaan) |
| Tepat jadwal | 15 | WO berjadwal yang selesai sebelum jadwal + durasi standar jenis |
| Kualitas | 25 *(dinaikkan dari 20)* | Dikurangi bila tiket pelanggan yang sama dibuka kembali ≤ 7 hari setelah WO selesai, atau laporan kerja diminta revisi |
| Bonus luar jam kerja | +10 (di luar 100, batas atas) | Tiap WO yang diambil saat `luar_jam_kerja = true`; WO urgen di luar jam kerja dihitung ganda |

Pertanyaan yang perlu dijawab sebelum KPI dibuat:
1. ~~Apakah tafsiran "bonus di luar jam kerja" di atas sudah sesuai?~~ Sudah sesuai (3 Des 2026).
2. ~~KPI hanya **penghargaan** (bonus), atau juga ada **pengurangan**?~~ **Ada pengurangan** (3 Des 2026). Usulan pengurangan (nilai tidak pernah di bawah 0):
   - Terlambat mengambil di jam kerja (lewat target kecepatan): −1 per WO, −3 bila WO urgen.
   - Tiket pelanggan yang sama dibuka kembali ≤ 7 hari setelah WO selesai: −3 per kejadian (dibagi sesuai pembagian tim, pertanyaan 3).
   - Laporan kerja diminta revisi admin: −1 per laporan.
   - Tidak dihitung sebagai pengurangan: WO yang masuk / diambil di luar jam kerja (sesuai tafsiran di atas), dan WO yang tertunda karena alasan yang disetujui admin.
3. ~~Pembagian nilai untuk kerja tim (Gabung)~~ **Disepakati (3 Des 2026):** tergantung status anggota tim.
   - Sesama **teknisi**: nilai WO dibagi rata (2 orang = 50% / 50%, 3 orang = 33% masing-masing).
   - **Helper / magang**: tidak ikut dibagi rata; mendapat persentase sendiri dari pengaturan, dan teknisi tetap mendapat bagian teknisi.
   - **Persentase diatur admin** di halaman pengaturan KPI (default per status: teknisi, helper, magang), dihitung otomatis oleh sistem.
   - **Bisa diubah per WO** oleh admin bila perlu, **wajib dengan alasan**; tercatat di riwayat WO dan Audit Log. Teknisi yang bersangkutan bisa melihat alasannya, sebagai bahan evaluasi bersama teknisi terlebih dahulu.
   - Pengurangan (pertanyaan 2) dibagi dengan persentase yang sama.
4. ~~Dipakai untuk gaji atau rapor dulu?~~ **Langsung ke gaji (3 Des 2026).** Agar aman untuk gaji yang sudah berjalan:
   - KPI masuk sebagai **item gaji tersendiri** (mis. "Insentif KPI"), tidak mengubah komponen gaji yang sudah ada.
   - Nilai rupiah per poin KPI diatur admin di pengaturan KPI; nilai 0 = KPI tidak memengaruhi gaji.
   - Tiap periode: sistem menghitung **draf**, admin memeriksa dan dapat mengoreksi (wajib alasan, tercatat di Audit Log), baru **dikunci** dan masuk ke gaji. Periode yang sudah dikunci tidak dihitung ulang.
   - Teknisi bisa melihat rincian KPI-nya (komponen, bonus, pengurangan, alasan koreksi) sebelum periode dikunci, sebagai bahan evaluasi.
   - Catatan: data respons baru tercatat sejak Tahap 1b, jadi periode pertama mungkin belum lengkap; admin bisa memilih mulai berlaku dari periode tertentu.
5. Helper (magang) ikut dinilai atau tidak. *Sebagian terjawab di nomor 3: helper/magang mendapat persentase sendiri saat Gabung. Belum diputuskan: apakah rapor helper/magang ditampilkan terpisah dari teknisi.*

Catatan: hari Minggu tidak otomatis dianggap libur; yang dianggap luar jam kerja hanya jam di luar shift aktif dan tanggal di menu Hari Libur.

### Tahap 2 — KPI teknisi untuk insentif gaji (selesai, belum di-commit)

Menu admin **Gaji → KPI Teknisi** (izin `gaji`) dan menu teknisi **KPI Saya**.

**Alur per bulan:** admin menekan *Hitung* (draf, boleh diulang) → teknisi melihat rinciannya di *KPI Saya* → admin mengoreksi bila perlu (wajib alasan, teknisi dikabari Telegram) → *Kunci untuk gaji*. Setelah dikunci, periode tidak bisa dihitung ulang / dikoreksi, porsi WO di bulan itu tidak bisa diubah, dan insentif = nilai akhir × rupiah per poin.

**Rumus** (semua angka bisa diubah di *Pengaturan KPI*, tersimpan di tabel `pengaturan` dengan awalan `kpi_`):

| Bagian | Hitungan |
|---|---|
| Kecepatan (25) | WO yang **diambil sendiri** sebagai utama: proporsi yang diambil ≤ target. Menit dihitung **hanya di dalam jam kerja** (gabungan shift aktif, hari libur dilewati). Diambil di luar jam kerja = tepat. Tidak ada data = nilai penuh |
| Penyelesaian (35) | Σ porsi × `bobot_kpi` × (`tingkat_kesulitan` / 2) WO selesai bulan itu, dibanding teknisi dengan poin tertinggi |
| Tepat jadwal (15) | WO berjadwal yang selesai ≤ jadwal + durasi standar. Tidak ada WO berjadwal = nilai penuh |
| Kualitas (25) | 25 × (1 − (tiket dibuka kembali + laporan direvisi) / WO selesai), minimal 0 |
| Bonus | +2 per ambil / gabung di luar jam kerja (WO urgen ×2), maksimal +10 |
| Pengurangan | telat ambil −1 (WO urgen −3), tiket dibuka kembali ≤ 7 hari setelah WO selesai −3 × porsi, laporan direject untuk revisi −1 |
| Nilai | 0 sampai 110, dibulatkan 2 desimal |

Catatan:
- Kesalahan yang sama berpengaruh dua kali (menurunkan komponen *dan* pengurangan langsung), sesuai usulan yang disetujui. Bila terasa terlalu berat, nilai pengurangan bisa dibuat 0 di pengaturan.
- Hanya teknisi yang punya kegiatan WO di bulan itu yang dinilai (WO dibatalkan diabaikan).
- Pendamping yang tidak pernah mengambil sendiri mendapat nilai kecepatan penuh (tidak ada data); admin bisa mengoreksi.
- Porsi kerja tim: sesama teknisi dibagi rata, role `magang` / `helper` mendapat `kpi_persen_helper` (default 50%) tanpa mengurangi bagian teknisi. Admin bisa mengganti porsi per anggota di detail work order (wajib alasan; tercatat di riwayat WO, Audit Log, dan dikabari ke teknisi).
- **Integrasi gaji:** modul penggajian bulanan (`gaji_staff` / `gaji_detail`) di aplikasi ini belum berjalan (controller kosong, tabel kosong), jadi insentif final disimpan di `kpi_nilai.insentif` per periode terkunci. Saat modul gaji bulanan dibuat, insentif tinggal diambil dari periode yang terkunci. Komponen gaji / tarif tagihan mitra yang ada **tidak diubah**.
- Data baru yang dicatat untuk KPI: Audit `laporan.reject` saat admin me-reject laporan (revisi), dan `tiket.buka` kini menyimpan nomor WO lama.

**Database (aditif):** `2026_12_11_100000_create_kpi_tables` membuat `kpi_periode`, `kpi_nilai`, dan menambah kolom nullable `porsi`, `porsi_alasan`, `porsi_oleh`, `porsi_at` di `work_order_teknisi`.

**File:** `app/Services/Kpi/HitungKpi.php`, `app/Services/Kpi/PengaturanKpi.php`, `app/Http/Controllers/KpiController.php`, `KpiSayaController.php`, `app/Models/KpiPeriode.php`, `KpiNilai.php`, views `admin/kpi/*`, `teknisi/kpi_saya.blade.php`, porsi di `admin/fsm/work_order_show.blade.php`.

**Uji:** 36 pemeriksaan (menit jam kerja & hari libur, porsi tim, telat urgen, tiket dibuka kembali, revisi, koreksi, porsi, pengaturan, hak akses, kunci, batas periode), semua lulus; uji FSM lama tetap lulus (28 + 48 + 35).

**Deploy:** backup database → `php artisan migrate --force` → `php artisan config:clear` → `php artisan view:clear`. Setelah itu buka *Pengaturan KPI*: isi *mulai berlaku periode* (disarankan bulan pertama setelah deploy) dan *rupiah per poin* (biarkan 0 bila ingin melihat rapornya dulu).

### Tahap 3 — Gangguan jaringan, KPI operator, aduan mitra (selesai, belum di-commit)

#### Pemantau gangguan (MikroTik lewat Billing)

Yang tersedia di API Billing (sudah diperiksa di kode Billing, hak `network.view` termasuk hak baca default API key):
- `GET /api/v1/network/routers`: router dengan `last_seen_at`, `last_status`.
- `GET /api/v1/network/mappings?state=offline&status=active`: layanan PPPoE yang sedang offline (Billing mem-poll `/ppp/active` tiap 5 menit). Layanan terisolir tidak termasuk.

**Billing tidak menyimpan "sejak kapan pelanggan offline"**, hanya status sekarang. Karena itu web teknisi mencatatnya sendiri di tabel `gangguan_jaringan`:
- Perintah `php artisan fsm:pantau-jaringan` dijalankan scheduler tiap 5 menit.
- `down_at` = pertama kali terlihat offline, jadi bisa terlambat ±10 menit dari putus sebenarnya (5 menit poll Billing + 5 menit poll web teknisi). `up_at` = pertama terlihat online lagi.
- Router yang tidak terlihat > 15 menit dicatat sebagai gangguan **router** (`down_at` = `last_seen_at` dari Billing). Status pelanggan di router itu dianggap tidak pasti: tidak dibuka baru dan tidak ditutup sampai router terlihat lagi.
- Billing mati = tidak ada yang diubah (tidak ada "pulih palsu").
- Admin dikabari Telegram saat router tidak terpantau, dan saat ≥ 5 pelanggan baru down di satu router.
- Tidak ada yang ditulis ke Billing. Tidak ada perubahan di proyek Billing.

Menu **Gangguan Jaringan** (izin `tiket`, badge = belum ditindak). Operator menindak satu atau banyak baris sekaligus:
- **Buatkan tiket** (kanal "Pemantau jaringan", keluhan berisi jam down);
- **Tautkan ke work order berjalan** (untuk gangguan massal satu router: klik nama router, centang semua);
- **Bukan gangguan** (wajib alasan, mis. pelanggan mematikan modem, listrik padam).
Tiket / WO yang dibuat dari menu biasa untuk pelanggan yang sedang down otomatis tercatat sebagai tindakan. Tiket yang sudah ada sebelum gangguan terdeteksi (pelanggan menelepon duluan) dianggap ditindak di menit 0.
Bila cron belum aktif, halaman Gangguan menjalankan pemeriksaan sendiri saat dibuka (paling cepat tiap 5 menit) dan ada tombol **Periksa sekarang**.

#### Jam kantor & KPI operator

Jam kantor diatur di *Pengaturan KPI* (default Senin–Sabtu 08:00–16:00; tanggal di menu Hari Libur otomatis dilewati). Keterlambatan operator dihitung **hanya dari menit di dalam jam kantor**.

Tugas operator yang dinilai:

| Tugas | Mulai dihitung | Selesai ditindak | Target default |
|---|---|---|---|
| Pelanggan / router down | `down_at` | tiket / tautkan WO / bukan gangguan | 30 menit jam kantor |
| Tiket keluhan (telepon, WA, datang) | tiket dicatat | pertama dibuatkan / ditautkan WO, atau ditutup (`tiket.ditangani_at`) | 60 menit jam kantor |

- Gangguan yang **pulih sendiri sebelum target** tidak dinilai (bukan tugas yang terlewat).
- Tugas yang tidak ditindak sama sekali melewati target = **terlewat**, dibagi rata ke operator piket (role di pengaturan `kpi_op_peran`, default `operator`; bila tidak ada pengguna dengan role itu, dibagi ke operator yang aktif bulan itu).
- Tindakan di luar jam kantor = selalu tepat, dan mendapat bonus.

| Komponen operator | Hitungan |
|---|---|
| Kecepatan tindakan (50) | tepat / (tindakan + bagian tugas terlewat) |
| Jumlah tindakan (20) | dibanding operator dengan tindakan terbanyak |
| Kualitas (30) | 30 × (1 − (aduan mitra terbukti + tiket ditutup tanpa WO lalu dibuka kembali ≤ 7 hari) / tindakan) |
| Bonus | +1 per tindakan di luar jam kantor, maks +10 |
| Pengurangan | telat −1, terlewat −2 × bagian, aduan terbukti −5, ditutup lalu dibuka kembali −2 |

Nilai operator ada di halaman KPI periode yang sama (tabel kedua), ikut dikoreksi & dikunci bersama teknisi. Operator melihat nilainya di menu **KPI Saya** di panel admin. Kolom `kpi_nilai.kelompok` = `teknisi` | `operator`.

#### Aduan kejanggalan dari mitra

- Mitra: menu **Aduan Kejanggalan** (dan tombol *Ajukan kejanggalan* di detail tagihan). Pilih tagihan dan/atau laporan kerja miliknya sendiri, jenis kejanggalan (hitungan tagihan / pekerjaan teknisi / lainnya), dugaan (kesalahan admin / teknisi / belum tahu), dan penjelasan.
- Admin (izin `penagihan`): menu **Administrasi → Aduan Mitra**. *Tandai sedang diperiksa* → *Diterima* (pilih siapa yang salah) atau *Ditolak*; jawaban wajib dan dikirim ke mitra lewat Telegram.
- Dugaan mitra hanya petunjuk; **admin yang menentukan pelanggarnya**. Calon yang ditampilkan: teknisi di laporan terkait, pembuat tagihan, lalu semua petugas.
- Admin tidak bisa memutuskan aduan yang menyatakan dirinya sendiri bersalah (harus admin lain).
- Aduan yang diterima mengurangi KPI pelanggar menurut skema KPI-nya (Tahap 4): komponen Kualitas turun + pengurangan −5. Dihitung pada bulan aduan diputuskan.
- Koreksi angka tagihannya tetap dilakukan di menu Penagihan / laporan seperti biasa (aduan tidak mengubah tagihan otomatis).

#### Saran KPI admin (belum dibuat, menunggu keputusan)

| Usulan | Data yang dibutuhkan | Catatan |
|---|---|---|
| Kecepatan approval laporan teknisi (Accept / Reject ≤ N jam kantor) | waktu approval laporan (perlu dicatat ke Audit, saat ini belum) | Laporan yang lama tidak di-approve menunda tagihan mitra |
| Ketepatan tagihan | aduan mitra "hitungan" yang terbukti (sudah ada) | Sudah masuk lewat pengurangan aduan |
| Kecepatan keputusan saran prioritas rating tinggi | `work_order.saran_at` − `created_at` (sudah ada) | WO pelanggan rating tinggi tidak menunggu lama |
| Kecepatan menjawab aduan mitra | `aduan_mitra.diputuskan_at` − `created_at` (sudah ada) | Mitra tidak menunggu tanpa kabar |
| Kecepatan penagihan setelah laporan di-approve | tanggal tagihan vs tanggal laporan (sudah ada) | Arus kas |

Usulan saya: tambahkan bertahap ke KPI operator setelah 1–2 bulan data KPI operator yang sekarang terlihat wajar.

**Database (aditif):** `2026_12_12_100000_create_gangguan_dan_aduan_tables` membuat `gangguan_jaringan`, `aduan_mitra`, dan menambah kolom nullable `ditangani_at`, `ditangani_oleh` di `tiket`. Migrasi KPI `2026_12_11` (belum pernah di-deploy) kini juga punya kolom `kelompok`.

**Perubahan kecil pada alur lama:** role bawaan **operator** kini punya izin `tiket` dan `pelanggan.lihat` (berlaku bila tabel peran dibuat dari bawaan; bila role operator sudah diatur di menu Role & Akses, centang izin *Tiket* di sana). Audit `tiket.buka` kini juga menyimpan siapa yang menutup tiket.

**File:** `app/Services/PantauJaringan.php`, `app/Console/Commands/PantauJaringanCommand.php`, `app/Console/Kernel.php` (jadwal), `app/Services/Kpi/JamKantor.php`, `HitungKpiOperator.php`, `app/Http/Controllers/GangguanController.php`, `AduanMitraController.php`, `app/Models/GangguanJaringan.php`, `AduanMitra.php`, views `admin/fsm/gangguan_index`, `admin/aduan_index`, `admin/aduan_show`, `admin/kpi/partials/rincian_operator`, `mitra/aduan_index`.

**Uji:** 39 pemeriksaan (jam kantor, pemantau: router tidak terpantau / Billing mati / pulih, tindakan operator, tiket otomatis menindak gangguan, aduan mitra lengkap termasuk hak akses & larangan memutuskan diri sendiri, nilai KPI operator, pengaturan), semua lulus. Uji lama tetap lulus (36 + 28 + 48 + 35).

**Deploy:**
1. Backup database → `php artisan migrate --force` → `php artisan config:clear` → `php artisan view:clear`.
2. **Aktifkan cron scheduler di server web teknisi** (sebelumnya belum ada jadwal apa pun): `* * * * * cd /path/web-teknisi && php artisan schedule:run >> /dev/null 2>&1`. Tanpa cron, pemantauan hanya berjalan saat halaman Gangguan dibuka.
3. Pastikan `network:health` di Billing berjalan (jadwal Billing tiap 5 menit) dan router sudah dipetakan ke layanan pelanggan di Billing.
4. Di *Pengaturan KPI*: periksa jam kantor. Siapa yang bertugas kantor (piket) kini diatur di *Skema KPI* (Tahap 4). Di *Role & Akses*: pastikan role operator punya izin *Tiket*.

### Tahap 4 — Skema KPI: beban tanggung jawab per role / pengguna (selesai, belum di-commit)

Permintaan: KPI bisa dibebankan ke role tertentu atau diatur khusus per orang, sehingga tidak semua pengguna menanggung KPI yang sama; tiap KPI punya aturan nilai dan tanggung jawabnya sendiri.

**Konsep:**
- **Skema KPI** = paket tanggung jawab yang dinilai beserta bobotnya (jumlah 100), aturan nilai khusus, dan role yang dibebani.
- Tanggung jawab yang tersedia (`SkemaKpi::KOMPONEN`):
  - Pekerjaan lapangan: kecepatan ambil WO, penyelesaian WO, tepat jadwal, kualitas pekerjaan.
  - Tugas kantor: kecepatan tindakan gangguan & tiket, jumlah tindakan, kualitas administrasi.
  - Satu skema boleh mencampur keduanya (mis. teknisi yang juga piket kantor).
- **Skema yang berlaku** untuk seseorang: pengecualian per pengguna bila ada; selain itu skema aktif yang memuat role-nya; tanpa keduanya **tidak dinilai**. Satu role hanya boleh di satu skema aktif.
- **Pengecualian per pengguna:** ikut role / skema lain / tidak dinilai. Alasan wajib, dicatat di Audit, dan pengguna dikabari lewat Telegram.
- **Aturan nilai:** pengaturan KPI global menjadi *nilai bawaan*. Tiap skema boleh menimpa:
  - rupiah per poin;
  - bonus dan batasnya;
  - target menit (lapangan dan kantor);
  - besar tiap pengurangan.
- **Pengurangan & bonus** ikut tanggung jawab yang dimuat skema:
  - lapangan: telat ambil, dibuka kembali, revisi, bonus luar jam kerja;
  - kantor: telat menindak, tugas terlewat, tiket ditutup lalu dibuka kembali, bonus luar jam kantor;
  - aduan mitra yang terbukti selalu mengurangi.
- **Tugas kantor terlewat** dibagi rata ke semua pengguna yang skemanya memuat tugas kantor. Ini menggantikan pengaturan *Role operator piket*.
- **Pembanding "tertinggi"** (poin WO, jumlah tindakan) diambil dari sesama pengguna di skema yang sama.
- **Satu baris nilai per pengguna per periode.** `kpi_nilai.kelompok` = kode skema, ditambah `kpi_skema_id`. Bila skema seseorang berganti, baris draf ikut diperbarui saat dihitung ulang.
- **Insentif** memakai rupiah per poin skema masing-masing saat dikunci.

**Skema awal (dibuat migrasi, bisa diubah):**

| Skema | Tanggung jawab (bobot) | Role |
|---|---|---|
| Teknisi lapangan | kecepatan 25, penyelesaian 35, jadwal 15, kualitas 25 (sama seperti Tahap 2) | staff, magang |
| Operator | kecepatan tindakan 50, jumlah tindakan 20, kualitas administrasi 30 (sama seperti Tahap 3) | operator |

Admin dan superadmin **tidak dinilai** sampai dimasukkan ke skema: lewat role di skema, atau pengecualian per orang. Di Tahap 2/3 siapa pun yang punya kegiatan WO / tindakan ikut dinilai. Kedua tahap itu belum pernah di-deploy, jadi tidak ada data production yang berubah.

**Halaman:** Gaji → **Skema KPI** (izin `gaji`) memuat:
- kartu skema (ubah, hapus bila belum dipakai, selain itu nonaktifkan);
- form skema: tanggung jawab dan bobot dengan jumlah langsung terlihat, role, dan aturan nilai khusus dengan *placeholder* nilai bawaan;
- tabel **Beban KPI per pengguna**: skema yang berlaku, asalnya, dan form pengecualian.

Halaman periode KPI menampilkan satu tabel per skema, kolomnya sesuai tanggung jawab skema. Rincian nilai (admin & *KPI Saya*) memakai satu tampilan untuk semua skema.

**Database (aditif):** `2026_12_13_100000_create_kpi_skema_tables` melakukan tiga hal:
- membuat `kpi_skema` dan mengisi dua skema awal;
- membuat `kpi_skema_user` (`kpi_skema_id` nullable = tidak dinilai);
- menambah kolom nullable `kpi_skema_id` di `kpi_nilai`.

**Pengaturan yang dihapus dari global:** bobot teknisi, bobot operator, bonus maks operator, dan role operator piket. Semuanya pindah ke skema. Kunci lama di tabel `pengaturan` (bila ada) tidak dibaca lagi dan tidak mengganggu.

**File:**
- baru: `app/Services/Kpi/SkemaKpi.php`, `app/Models/KpiSkema.php`, `KpiSkemaUser.php`, `app/Http/Controllers/KpiSkemaController.php`, views `admin/kpi/skema_index`, `skema_form`;
- diubah: `HitungKpi.php` (`nilaiSkema`), `HitungKpiOperator.php` (hanya mengumpulkan data), `admin/kpi/partials/rincian` (generik), `admin/kpi/show`, `teknisi/kpi_saya`, menu Gaji;
- dihapus: `rincian_operator`.

**Uji:**
- `uji_kpi` 48 pemeriksaan. Ditambah 12 untuk skema:
  - pengecualian wajib alasan, plus audit & kabar;
  - admin tanpa skema tidak dinilai;
  - pengecualian ke skema lain;
  - bobot ≠ 100 ditolak;
  - role ganda ditolak;
  - aturan khusus (rupiah & target) dipakai;
  - satu baris per pengguna;
  - skema terpakai tidak bisa dihapus;
  - *tidak dinilai* dan *kembali ikut role*;
  - teknisi tidak bisa membuka.
- `uji_operator` 38: tugas terlewat kini dibagi ke 2 orang bertugas kantor.
- Uji lama tetap lulus (28 + 48 + 35).

**Deploy:** backup database → `php artisan migrate --force` → `php artisan view:clear` → `php artisan route:clear`. Lalu buka *Skema KPI* dan periksa:
- role mana dibebani skema mana (mis. tambahkan *admin* ke skema Operator bila admin ikut piket);
- pengecualian per orang yang diperlukan.

### Tahap 5 — Pengecualian gangguan & jadwal ulang WO (selesai, belum di-commit)

Keputusan pengguna (3 Des 2026):
- Jadwal ulang WO **langsung berlaku**. Admin dikabari dan bisa **menolak** bila disalahgunakan.
- Teknisi boleh menjadwal ulang **maksimal 2 kali per WO** (Pengaturan KPI `kpi_maks_jadwal_ulang`). Di atas itu, admin mengubah jadwal lewat halaman WO seperti biasa.
- **Foto bukti wajib** saat teknisi menyatakan pelanggan tidak di rumah.
- Gangguan yang ditandai operator *sengaja dimatikan* atau *dijadwalkan* **dihitung sebagai tindakan biasa**, seperti *bukan gangguan*, dan tidak pernah dihitung terlewat.

**1. Pengguna tanpa KPI disembunyikan**
- *Skema KPI → Beban KPI per pengguna* hanya menampilkan pengguna yang dibebani skema atau punya pengecualian.
- Tombol *Tampilkan semua* (`?semua=1`) menampilkan semua pengguna. Formulir *Bebankan KPI* dipakai untuk orang di luar daftar dan wajib alasan.
- Menu *KPI Saya* di panel admin hanya tampil bila pengguna punya skema aktif atau pernah punya nilai KPI (`SkemaKpi::dinilai()`). Bila pemeriksaan gagal, menu tetap ditampilkan.

**2. Pengecualian gangguan otomatis (pemantau)**
- `BillingClient::layananOffline()` kini meminta `network/mappings?state=offline` **tanpa** `status=active`. Dengan begitu layanan *suspended / pending* ikut terbaca lalu dikecualikan. Data yang ikut dibawa: `service_status`, `network_state`, `secret_profile`, `original_profile`, `package`. Billing tetap hanya dibaca.
- Temuan: filter `state=offline` di Billing **tetap memuat layanan terisolir** (secret disabled atau profile isolir router). Sebelum Tahap 5, pelanggan terisolir yang offline tercatat sebagai gangguan.
- Aturan pengecualian (`PantauJaringan::alasanKecuali`):
  - layanan yang bukan *active* selalu dilewati, sama dengan perilaku lama;
  - `network_state = isolated` dilewati bila `kpi_pantau_kecuali_suspend = 1` (bawaan);
  - profile PPP (`secret_profile` atau `original_profile`) ada di `kpi_pantau_kecuali_profile`;
  - paket ada di `kpi_pantau_kecuali_paket`;
  - ada pengecualian di muka yang aktif (lihat bagian 3).
- Layanan yang dikecualikan tidak dibuatkan gangguan baru. Gangguan terbuka yang belum ditindak ditandai `tindakan = dikecualikan` tanpa pelaku, sehingga tidak dinilai dan tidak terlewat.
- Bila pengecualian berakhir atau dicabut dan pelanggan masih down, gangguan lama diberi `status = berakhir` dan gangguan baru dicatat, supaya operator menindaknya lagi.

**3. Sengaja dimatikan / dijadwalkan / pengecualian di muka**
- Tindakan baru di halaman Gangguan:
  - **Sengaja dimatikan:** alasan wajib, *sampai* opsional (≤ 90 hari). Bila *sampai* diisi, dibuat pengecualian di muka dan gangguan menyimpan `pengecualian_id`.
  - **Jadwalkan (pelanggan tidak di rumah):** alasan dan jam tindak lanjut wajib (≤ 30 hari). Disimpan di `jadwal_at`, `jadwal_alasan`, `respon_at`, `respon_oleh`, sementara `tindakan` tetap kosong. Gangguan pindah ke tab *Dijadwalkan* dan kembali ke *Perlu tindakan* saat jadwal tiba.
- Tab **Pengecualian**: tambah atau cabut pengecualian per kode pelanggan (jenis *sengaja dimatikan* atau *tidak di rumah*, alasan wajib, mulai / sampai). Gangguan terbuka pelanggan itu langsung dikecualikan.
- Semua tindakan dicatat di Audit: `gangguan.sengaja`, `gangguan.jadwal`, `gangguan.pengecualian`, `gangguan.pengecualian_cabut`.
- KPI operator (`HitungKpiOperator`):
  - penjadwalan = tanggapan pertama, dinilai dari `down_at`;
  - bila saat `jadwal_at` pelanggan masih down, tindak lanjutnya dinilai lagi **mulai jam jadwal**; bila tidak ditindak, dihitung terlewat;
  - *dikecualikan* tidak dinilai.
- Rincian KPI menampilkan daftar gangguan sengaja / dijadwalkan / dikecualikan beserta alasannya (`kecuali_op_daftar`).
- Hitungan *Perlu tindakan* di menu samping tidak memuat yang sedang menunggu jadwal.

**4. Jadwal ulang WO (pelanggan tidak di rumah)**
- Halaman tugas teknisi menampilkan formulir *Pelanggan tidak di rumah?* untuk WO berstatus ditugaskan / dikerjakan / tertunda. Isinya: jadwal baru (≤ 30 hari), foto bukti (wajib, disimpan di `storage/app/public/jadwal_ulang`), dan alasan.
- `AlurWorkOrder::jadwalUlang` mengubah WO:
  - status menjadi `tertunda`, `jadwal` diganti jadwal baru;
  - `jadwal_awal` menyimpan jadwal pertama, `jadwal_ulang` bertambah 1;
  - baris baru di `work_order_jadwal_ulang`;
  - catatan di log WO, Audit `work_order.jadwal_ulang`, dan Telegram ke admin (`PrioritasWorkOrder::kirimKeAdmin`).
  Teknisi melanjutkan dengan *Mulai kerjakan* seperti biasa.
- Admin melihat foto dan alasan di halaman WO. Tombol **Tolak** (alasan wajib) bekerja seperti ini:
  - bila jadwal ulang itu yang sedang berlaku, jadwal WO kembali ke jadwal sebelumnya;
  - teknisi dikabari, log dan Audit `work_order.tolak_jadwal_ulang` dicatat;
  - penolakan ditolak bila periode KPI WO sudah dikunci.
- KPI teknisi: *tepat jadwal* memakai `jadwal` terbaru, yaitu jadwal baru bila berlaku atau jadwal lama bila ditolak. Kecepatan ambil tidak berubah. Rincian KPI menampilkan lencana *jadwal ulang N×* per WO dan daftar jadwal ulang beserta statusnya.

**Database (aditif, migrasi `2026_12_14_100000_create_tahap5_pengecualian_tables`):**
- `gangguan_jaringan` + kolom nullable `jadwal_at`, `jadwal_alasan`, `respon_at`, `respon_oleh`, `pengecualian_id`;
- tabel baru `gangguan_pengecualian`;
- `work_order` + `jadwal_ulang` (default 0) dan `jadwal_awal` (nullable);
- tabel baru `work_order_jadwal_ulang`.

Pengaturan baru di tabel `pengaturan` (punya nilai bawaan, tidak wajib diisi): `kpi_pantau_kecuali_suspend` (1), `kpi_pantau_kecuali_profile`, `kpi_pantau_kecuali_paket`, `kpi_maks_jadwal_ulang` (2).

**File:**
- baru:
  - `app/Models/GangguanPengecualian.php`, `WorkOrderJadwalUlang.php`;
  - views `admin/fsm/gangguan_pengecualian`, `admin/fsm/partials/gangguan_tab`;
  - migrasi di atas.
- diubah:
  - `PantauJaringan`, `BillingClient::layananOffline`, `GangguanController`, `GangguanJaringan`;
  - `HitungKpiOperator`, `HitungKpi` (data jadwal ulang + rincian), `PengaturanKpi`, `SkemaKpi::dinilai`, `KpiSkemaController@index`;
  - `AlurWorkOrder` (`jadwalUlang`, `tolakJadwalUlang`), `TugasTeknisiController`, `WorkOrderController`, `WorkOrder`;
  - views `gangguan_index`, `work_order_show`, `teknisi/tugas_show`, `kpi/skema_index`, `kpi/pengaturan`, `kpi/partials/rincian`, layout admin (menu KPI Saya + hitungan gangguan);
  - `routes/web.php`: `gangguan.pengecualian.store`, `gangguan.pengecualian.cabut`, `tugas.jadwal-ulang`, `work-order.jadwal-ulang.tolak`.

**Uji:**
- `uji_tahap5` 51 pemeriksaan lulus;
- uji lama tetap lulus: `uji_fsm0` 28, `uji_fsm2` 48, `uji_fsm3` 35, `uji_kpi` 48, `uji_operator` 38.

**Langkah deploy:**
1. Backup database production.
2. `git pull` di server.
3. `php artisan migrate --force` (aditif: dua tabel baru, kolom nullable / berdefault).
4. Pastikan `php artisan storage:link` sudah pernah dijalankan (dipakai juga oleh foto laporan) agar foto jadwal ulang tampil.
5. `php artisan view:clear` dan `php artisan route:clear` (juga `config:clear` bila memakai cache konfigurasi).
6. Buka *Pengaturan KPI → Pemantau jaringan*: isi profile PPP / paket yang dikecualikan (pisahkan dengan koma), periksa *Lewati pelanggan suspend / terisolir*, dan batas jadwal ulang WO. Klik **Simpan** sekali, karena formulir menyimpan semua kunci.
7. Buka *Gangguan Jaringan* → **Periksa sekarang**. Pesan hasil menyebut berapa yang dikecualikan. Gangguan terisolir yang sudah tercatat sebelum deploy dan belum ditindak otomatis ditandai *dikecualikan* pada putaran ini.
8. Bila periode KPI berjalan (draf) sudah dihitung, **Hitung ulang** agar aturan baru berlaku. Periode yang terkunci tidak berubah.

Catatan: antara `git pull` dan `migrate`, pemantau cron bisa gagal satu putaran. Kegagalannya tertangkap try/catch dan dicatat di log, tanpa mengubah data. Halaman yang memuat jadwal ulang tetap tampil walau tabelnya belum ada.

### Tahap 5b — Jadwal kerja (shift) & notifikasi Telegram gangguan (selesai, belum di-commit)

**Keputusan pengguna:**
- Shift operator dibangun sebagai **pondasi jadwal kerja umum**, karena kelak web absensi akan terhubung ke semua KPI.
- Bila tidak ada operator yang sedang shift atau hari off, gangguan tetap dikirim ke **semua operator piket dan admin**. Yang menangani mendapat bonus KPI di luar jam kerja.
- Pengingat dikirim saat **70% target**.

**1. Pondasi jadwal kerja (`App\Services\JadwalKerja`)**
- Urutan sumber jam kerja pada satu tanggal:
  1. `jadwal_kerja_tanggal`: tukar shift, libur, cuti, izin, atau sakit dari admin, atau jam hadir sebenarnya dari web absensi (`sumber = absensi`);
  2. `jadwal_kerja_pola`: jadwal tetap mingguan (shift dari menu Shift Kerja per hari), kecuali tanggal di menu Hari Libur;
  3. pengguna tanpa jadwal sama sekali memakai jam kantor bawaan di Pengaturan KPI, seperti sebelumnya.
- Fungsi yang tersedia: `menit`, `menitGabungan`, `dalam`, `bertugas`, `label`, `rentang`. Shift yang melewati tengah malam ikut dihitung.
- Pintu untuk web absensi: `JadwalKerja::catatHadir($userId, $mulai, $selesai, $referensi)`. Jam hadir dari absensi menimpa jadwal admin di tanggal itu dan tidak bisa ditimpa atau dihapus admin. Nanti cukup dibuatkan endpoint API yang memanggil fungsi ini.
- Halaman **Jadwal Kerja** (menu Biaya → Jadwal Kerja, di bawah Shift Kerja, izin `shift`):
  - jadwal tetap mingguan per orang; operator piket tampil lebih dulu;
  - per tanggal: tukar shift, libur, cuti, atau jam khusus, termasuk jam yang melewati tengah malam;
  - badge "sedang bekerja".
  - Semua perubahan dicatat di Audit (`jadwal_kerja.*`).

**2. KPI operator menurut shift masing-masing (`HitungKpiOperator`)**
- Telat menindak dihitung dari menit di dalam jam kerja **pelaku**. Contoh: gangguan muncul 10 menit sebelum operator pagi pulang, lalu ditindak 20 menit setelah ia masuk esok pagi = 30 menit.
- Menindak di luar shift sendiri mendapat bonus `kpi_op_bonus_luar_kantor` (dibatasi bonus maksimal skema).
- Tugas terlewat hanya terjadi bila gabungan jam kerja operator piket selama tugas terbuka melebihi target. Bebannya dibagi **sebanding menit kerja** tiap operator di rentang itu. Shift yang sudah habis atau belum datang tidak kena, dan tugas yang muncul saat tidak ada yang shift tidak terlewat sampai ada yang bekerja.
- Tanpa data jadwal, semua sama persis dengan perilaku lama (jam kantor global, dibagi rata). Uji lama lulus tanpa perubahan.
- Rincian KPI menampilkan jadwal kerja pelaku.

**3. Notifikasi Telegram gangguan (`PantauJaringan::kabari`)**
- Tiap putaran pemantau (5 menit) mengirim **satu pesan ringkas** berisi:
  - router tidak terpantau;
  - pelanggan baru down, dikelompokkan per router (bertanda MASSAL bila ≥ ambang, maksimal 12 baris);
  - gangguan yang jadwal tindak lanjutnya tiba;
  - link halaman Gangguan.
- Penerima:
  - operator piket (skema KPI bertugas kantor) yang **sedang shift**;
  - bila tidak ada yang shift atau hari off: semua operator piket **dan** admin, dengan catatan bonus KPI di luar jam kerja.
- **Pengingat** dikirim sekali per gangguan saat gangguan belum ditindak dan jam kerja operator sudah mencapai `kpi_notif_ingat_persen`% target (bawaan 70%). Penjadwalan ulang mereset pengingat.
- Admin tetap menerima pesan router down / gangguan massal seperti sebelumnya, kecuali saat sudah menerima ringkasan lengkap (di luar shift).
- Tanda `dikabari_at` / `diingatkan_at` di `gangguan_jaringan` mencegah pesan berulang.
- Pengaturan baru: `kpi_notif_gangguan` (1; 0 = perilaku lama, hanya admin) dan `kpi_notif_ingat_persen` (70; 0 = tanpa pengingat).

**Database (aditif, migrasi `2026_12_16_100000_create_jadwal_kerja_tables`):**
- tabel baru `jadwal_kerja_pola` dan `jadwal_kerja_tanggal`;
- `gangguan_jaringan` + kolom nullable `dikabari_at` dan `diingatkan_at`.

**File:**
- baru:
  - `app/Services/JadwalKerja.php`, `app/Models/JadwalKerjaPola.php`, `JadwalKerjaTanggal.php`;
  - `app/Http/Controllers/JadwalKerjaController.php`, view `admin/admin_jadwal_kerja`;
  - migrasi di atas.
- diubah:
  - `HitungKpiOperator`, `HitungKpi` (label jadwal di rincian), `JamKantor::rentangHari`;
  - `PantauJaringan` (notifikasi, `operatorPiket`), `PengaturanKpi`;
  - views `kpi/pengaturan`, `kpi/partials/rincian`, layout admin (menu Jadwal Kerja);
  - `routes/web.php` (`jadwal-kerja.*`).

**Uji:**
- `uji_jadwal` 32 pemeriksaan lulus;
- `uji_tahap5` 51 lulus;
- uji lama tetap lulus: `uji_fsm0` 28, `uji_fsm2` 48, `uji_fsm3` 35, `uji_kpi` 48, `uji_operator` 38.

**Langkah deploy (setelah langkah Tahap 5):**
1. Backup database, lalu `git pull`.
2. `php artisan migrate --force`.
3. `php artisan view:clear` dan `php artisan route:clear`.
4. Pastikan cron scheduler aktif (`* * * * * php artisan schedule:run`). Notifikasi berjalan bersama pemantau tiap 5 menit.
5. Di *Skema KPI*, pastikan operator yang piket dibebani skema bertugas kantor dan punya ID Telegram.
6. Buka *Jadwal Kerja*: isi jadwal tetap tiap operator. Selama belum diisi, operator itu tetap dinilai dengan jam kantor bawaan.
7. *Pengaturan KPI → Notifikasi gangguan*: periksa lalu klik **Simpan** sekali.
8. Hitung ulang KPI periode draf bila perlu.

Catatan: pada putaran pertama setelah deploy, gangguan lama (≤ 14 hari) yang belum ditindak dan sudah lewat 70% target dikirim sebagai **satu** pesan pengingat gabungan.

### Tahap 5c — Input jadwal mudah, Jadwal Saya, pengajuan cuti/izin/sakit, pengingat (selesai, belum di-commit)

**Admin: menu Jadwal Kerja, kini dalam bentuk tab**
- **Kalender**: kalender bulanan. Tiap tanggal menampilkan jumlah staf per shift dan yang libur/cuti.
  - Klik tanggal untuk membuka jendela berisi semua staf berjadwal, masing-masing dengan pilihan *ikut jadwal tetap / shift / libur / cuti / izin / sakit*.
  - Tersedia tombol "isi semua" dan ringkasan jumlah per shift yang langsung berubah saat diisi.
  - Di bawah kalender ada tabel *roster* (orang × tanggal) berisi kode shift.
- **Jadwal tetap**: jadwal mingguan per orang, seperti sebelumnya.
- **Batch & Excel**:
  - Batch: pilih beberapa staf, rentang tanggal (paling lama 3 bulan), hari (Sen–Min), lalu shift atau status.
  - **Excel (CSV)**: unduh templat bulanan yang sudah berisi jadwal efektif, isi di Excel, lalu unggah kembali.
    - Format: pemisah `;` dan UTF-8 BOM.
    - Kode isian: nomor atau nama shift, `L`/`C`/`I`/`S`, dan `-` untuk ikut jadwal tetap. Sel kosong berarti tidak diubah.
    - Staf dicocokkan lewat user_id, atau lewat nama bila user_id tidak cocok.
    - Galat dilaporkan per baris.
    - Pemisah `,` dan tab juga dikenali.
    - Format CSV dipilih agar tidak perlu menambah library composer di produksi.
- **Pengajuan**: daftar pengajuan cuti, izin, dan sakit beserta buktinya. Admin bisa **Setujui** (catatan opsional) atau **Tolak** (alasan wajib).
- **Per tanggal**: form dan daftar lama.
- Nilai yang sama dengan jadwal tetap tidak disimpan, supaya tabel tetap ringkas. Tanggal yang berasal dari **absensi** atau **pengajuan yang disetujui** terkunci dan dilewati.
- Setiap perubahan dicatat di Audit (`jadwal_kerja.hari/batch/impor/pengajuan_*`). Staf yang jadwalnya berubah dalam 14 hari ke depan menerima **satu** pesan Telegram berisi ringkasan perubahan.
- Staf yang belum berjadwal bisa diisi lewat batch; tampil badge peringatan bahwa hari di luar isian dianggap libur.

**Staf: menu Jadwal Saya** (portal teknisi `/jadwal-saya`, portal admin `/jadwal-saya-admin`)
- Menu hanya tampil bagi pengguna yang terdaftar di Jadwal Kerja.
- Kalender bulanan dengan jadwal sendiri disorot. Klik tanggal untuk melihat siapa saja yang masuk dan di shift apa. Status cuti/izin/sakit dan catatan milik rekan **disamarkan** menjadi "Tidak masuk".
- **Pengajuan cuti / izin / sakit**:
  - **Izin dan sakit wajib bukti** (foto atau PDF, maks 5 MB). Bukti disimpan **privat** di `storage/app/pengajuan_izin` (tidak lewat link publik) dan hanya bisa dibuka pemilik dan pemegang izin `shift`.
  - Pengajuan yang tumpang tindih ditolak. Satu pengajuan paling lama 31 hari, mundur paling jauh 7 hari.
  - Admin dikabari lewat Telegram. Pengaju bisa membatalkan selama status masih menunggu.
  - Bila disetujui, setiap tanggal tercatat di jadwal dengan status cuti/izin/sakit, sumber `pengajuan`, referensi `PJ-{id}`. Tanggal itu tidak dihitung jam kerja di KPI dan staf dikabari.

**Pengingat H-1**
- Command `fsm:ingat-jadwal`, dijadwalkan tiap 15 menit. Setelah jam yang diatur di *Pengaturan KPI → Pengingat jadwal kerja* (bawaan 18:00; kosong = mati), command mengirim sekali per hari ke setiap staf yang besok masuk: shift dan jamnya.

**Database (aditif):** tabel baru `pengajuan_izin`, migrasi `2026_12_17_100000_create_pengajuan_izin_table`. Tidak ada kolom lama yang diubah.

**File**
- baru:
  - `app/Services/RosterJadwal.php`
  - `app/Http/Controllers/JadwalSayaController.php`
  - `app/Models/PengajuanIzin.php`
  - `app/Console/Commands/IngatJadwalCommand.php`
  - `resources/views/teknisi/jadwal_saya.blade.php`
  - migrasi di atas
- diubah:
  - `JadwalKerjaController` (hari, batch, ekspor, impor, setujui/tolak)
  - `JadwalKerja` (anggota, rincianHari, nilaiPola)
  - view `admin/admin_jadwal_kerja` (tab)
  - `routes/web.php`
  - `app/Console/Kernel.php`
  - `PengaturanKpi` + view `kpi/pengaturan` (`kpi_jadwal_ingat_jam`)
  - layout teknisi & admin (menu Jadwal Saya)

**Uji**
- `uji_jadwal2`: 47 pemeriksaan lulus.
- Uji lama lulus: `uji_fsm0` 28, `uji_fsm2` 48, `uji_fsm3` 35, `uji_kpi` 48, `uji_operator` 38, `uji_tahap5` 51, `uji_jadwal` 32. Pada `uji_jadwal`, halaman default kini tab Kalender, dan jumlah audit dihitung selisih karena DB lokal sudah berisi data.

**Revisi 5c-2 (permintaan pengguna)**
- **Mode isi cepat di kalender** (bawaan):
  1. Centang staf. Ada pencarian dan tombol "pilih semua", dan staf yang belum berjadwal juga bisa dipilih.
  2. Pilih shift atau status.
  3. Klik tanggal-tanggal di kalender. Tersedia juga pilihan cepat: semua tanggal, Sen–Jum, Sab–Min, atau klik nama hari untuk memilih satu kolom.
  4. Klik **Simpan**; semua kombinasi staf × tanggal tersimpan sekaligus.
  - Rute `POST /jadwal-kerja/pilih` (`jadwal-kerja.pilih`), memakai `RosterJadwal::isiTanggal`.
  - Mode "Lihat / atur per tanggal" (jendela per tanggal) tetap tersedia.
- **Notifikasi Telegram hanya bila admin mencentang** 📨 di setiap form: kalender, isi cepat, batch, impor, dan setujui/tolak pengajuan. Bawaannya **tidak dikirim**.
  - Bila dicentang, hanya **perubahan** jadwal yang sudah ada yang dikabari, misalnya tukar shift atau berubah jadi libur.
  - Isian baru pada tanggal yang sebelumnya kosong tidak dikabari. "Kosong" berarti belum ada isian per tanggal dan tidak ada jadwal tetap di hari itu.
  - Pesan sukses memberi tahu admin apakah notifikasi dikirim, dan ke berapa staf.
- Pengingat H-1 tetap mengikuti jam di Pengaturan KPI; kosongkan untuk mematikan. Kabar pengajuan baru tetap dikirim ke admin.
- Uji `uji_jadwal2`: 51 lulus. Uji lama tetap lulus.
**Langkah deploy (setelah Tahap 5 & 5b)**
1. Backup database, lalu `git pull`.
2. `php artisan migrate --force`.
3. `php artisan view:clear`, lalu `php artisan route:clear`.
4. Pastikan cron `* * * * * php artisan schedule:run` aktif. Pengingat ikut berjalan otomatis.
5. Pastikan folder `storage/app` bisa ditulis web server (untuk bukti). `storage:link` **tidak** diperlukan.
6. *Pengaturan KPI*: periksa jam pengingat jadwal, lalu **Simpan** sekali.
7. Pastikan staf yang dijadwalkan punya ID Telegram agar menerima pengingat dan kabar persetujuan.

### 11.2 Pelacakan teknisi di peta

Tujuan: melihat posisi teknisi, dan menghitung **teknisi mana yang seharusnya paling cepat mengambil** sebuah tiket (terdekat dan sedang tidak menangani pekerjaan).

Rancangan data (tabel baru, aditif):
- `lokasi_teknisi`: user_id, latitude, longitude, akurasi (m), sumber (web/aplikasi), baterai, dicatat_at. Disimpan 30 hari lalu dirangkum.
- Posisi dikirim tiap 1–5 menit **hanya saat jam kerja atau saat sedang memegang WO**, dengan persetujuan teknisi (data lokasi = data pribadi).

Perhitungan "seharusnya paling cepat":
1. Titik WO: koordinat pelanggan (sudah tersimpan di snapshot dari Billing) atau titik tengah desa.
2. Kandidat: teknisi yang posisinya ≤ 15 menit terakhir dan tidak sedang `dikerjakan`.
3. Jarak garis lurus (haversine) dulu; jarak jalan sungguhan butuh layanan rute (OSRM dipasang sendiri = gratis, Google = berbayar).
4. Saat WO dibuat, sistem mencatat 3 kandidat terdekat. Data ini bisa dipakai untuk saran "kabari teknisi terdekat dulu", dan sebagai informasi KPI (siapa yang terdekat vs siapa yang mengambil). Usulan: **tidak** langsung jadi pengurang nilai, karena jarak saja tidak menjelaskan kondisi lapangan.

Batasan versi web: browser hanya bisa membaca lokasi **saat halaman terbuka**. Pelacakan yang terus berjalan di latar belakang membutuhkan aplikasi mobile.

### 11.3 Kesiapan aplikasi mobile

Logika inti sudah dipisah dari halaman (`AlurWorkOrder`, `PrioritasWorkOrder`, `BillingClient`), sehingga aplikasi mobile cukup memakai API yang memanggil service yang sama.

| Kebutuhan | Rencana |
|---|---|
| Login | Token per perangkat (Laravel Sanctum) setelah login ke Gudang seperti web; bisa dicabut admin |
| Endpoint teknisi | `GET /api/v1/tugas` (tersedia / saya / lain, urutan sama), `GET /api/v1/tugas/{id}`, `POST .../ambil`, `.../gabung`, `.../aksi`, `POST .../foto` |
| Lokasi | `POST /api/v1/lokasi` (kumpulan titik sekaligus agar hemat baterai & kuota) |
| Notifikasi | Push (Firebase Cloud Messaging) untuk WO baru / urgen; Telegram tetap sebagai cadangan |
| Offline | Aksi mulai / selesai / foto disimpan di HP saat sinyal hilang, dikirim saat online (perlu id unik per aksi agar tidak dobel) |

Usulan urutan: (1) rapor KPI sederhana di web dari data yang sudah dicatat → (2) API + aplikasi mobile ringan (daftar tugas, ambil, aksi, foto, kirim lokasi) → (3) peta teknisi & saran teknisi terdekat → (4) KPI lengkap memakai data lokasi. Alternatif lebih murah untuk langkah 2: PWA (web yang bisa dipasang di HP), tetapi pelacakan latar belakangnya terbatas.

## 12. Laporan tim: jam per orang, serah terima, barang per orang (selesai, belum di-commit)

Masalah yang dilaporkan:
- (a) Tim susulan yang di-tag ikut mendapat jam mulai tim pertama, sehingga jam kerja dan lembur mereka salah.
- (b) Bila tiap tim membuat laporan sendiri, Accept sering gagal di barang keluar dengan pesan "cek stok barang".
- (c) Tim pertama undur diri karena lembur terlalu lama, lalu digantikan tim berikutnya.

### 12.1 Temuan (b): stok Gudang bersifat global

Dugaan awal: Gudang memeriksa stok milik pembuat laporan (`user_id`). Dugaan ini **tidak terbukti**. Kode Gudang lokal (`C:\xampp\htdocs\gudang`, commit `5f63ad6`, 2026-09-03) dan tabel `gudang_skytama.barang` menunjukkan:
- `PenjualanController@storeApi` hanya mencatat `user_id`. Stok yang diperiksa adalah `barang.stok`, yaitu stok **global** per barang. Tidak ada stok per teknisi.
- `destroyApi` (reject) dan `getPenjualanApi` hanya membaca **satu** penjualan per `laporan_id` (`->first()`). Jika satu laporan dikirim sebagai beberapa penjualan, reject hanya mengembalikan stok penjualan pertama, sehingga stok menjadi selisih.

Penyebab paling mungkin: barang yang sama tercatat di dua laporan untuk pekerjaan yang sama, sehingga stok global sudah habis terpakai, atau stok di Gudang memang belum diperbarui. Pesan lama tidak menyebut barang mana yang kurang. Bila Gudang production berbeda dari salinan lokal, temuan ini perlu dicek ulang di server.

### 12.2 Keputusan pengguna (3 Des 2026)

| Topik | Keputusan |
|---|---|
| Tagihan ke mitra | **Per orang-jam.** Tiap anggota ditagih dari jam hadirnya sendiri (jam normal/lembur dan tingkat lembur dihitung per orang). |
| Siapa yang mengisi | PIC pembuat laporan cukup men-tag rekan. Bila jam seseorang berbeda, PIC memilih **Beda jam**. Pihak yang bergabung belakangan (tim susulan/pengganti) mengisi jam dan barangnya **sendiri** (cukup satu PIC per tim). Personal = orang itu sendiri. |
| Barang | Satu laporan, satu kiriman penjualan ke Gudang (format API lama). Tiap baris barang mencatat **siapa yang mengeluarkan** (`user_id`) sebagai catatan evaluasi Gudang. Stok dicek sebelum Accept dan pesan Gudang ditampilkan apa adanya. |
| Jam tumpang tindih saat serah terima | **Ditagih penuh**: setiap orang ditagih sesuai jam hadirnya, termasuk jam ketika dua tim sama-sama hadir. |
| Tautan WO (`work_order_teknisi`) | **Ditunda** agar tidak bentrok dengan pekerjaan KPI. Lihat 12.6. |
| UI/UX | Harus lebih ringkas untuk tim lapangan: jam per orang cukup satu sakelar, gabung laporan cukup satu halaman. |

### 12.3 Data (aditif)

Tabel baru `laporan_kehadiran`: `laporan_id`, `user_id`, `mulai`, `selesai` (datetime), `alasan_keluar`, `sumber` (`form` / `gabung` / `otomatis`), `diinput_oleh`, unik `(laporan_id, user_id)`.
- Tidak ada baris = orang itu ikut jam laporan. Laporan lama tidak berubah sama sekali.
- Tabel `teknisi` tidak diubah, karena form edit menghapus lalu membuat ulang tag sehingga kolom tambahan di sana akan hilang.
- Barang: JSON `barang` / `barang_kembali` boleh memuat `user_id` per baris. Baris tanpa `user_id` = pembuat laporan, jadi JSON lama tetap terbaca. Data yang dikirim ke Gudang tetap hanya `id` dan `jumlah`.

### 12.4 Alur

1. **PIC membuat laporan** seperti biasa dan men-tag rekan. Bagian **Jam per orang** di form menampilkan PIC dan semua yang di-tag. Sakelar *Beda jam* membuka isian datang, pulang, dan alasan pulang lebih awal; isinya terisi awal dengan jam laporan. Bila jam seseorang melebihi jam laporan, orang lain dikunci di jam yang diisi PIC (`sumber = otomatis`), lalu jam laporan melebar.
2. **Tim susulan/pengganti** membuka menu *Laporan → Gabung Laporan Tim* (atau tombol **Gabung** di daftar laporan). Daftar memuat laporan orang lain berstatus draft, pending, atau reject dalam 3 hari terakhir. Isiannya: tanggal dan jam datang, jam pulang (lewat tengah malam otomatis +1 hari), centang *Kami menggantikan tim sebelumnya* beserta alasan, rekan setim, kendaraan (laporan mitra), serta barang keluar/kembali. Saat disimpan:
   - semua orang yang sudah ada dikunci di jamnya sekarang;
   - alasan serah terima dicatat pada yang pulang paling lambat 1 jam sebelum tim baru datang;
   - penggabung dan rekannya di-tag dengan jam mereka sendiri;
   - barang ditambahkan atas nama penggabung;
   - jam laporan melebar dari mulai paling awal sampai selesai paling akhir;
   - PIC dikabari lewat Telegram.
   Laporan yang sudah di-Accept tidak bisa digabungi.
3. **Approval admin** menampilkan garis waktu tim (jam tiap orang, label *gabung*, alasan pulang lebih awal) dan keterangan "oleh …" pada barang milik anggota lain.
4. **Accept**:
   - Stok dicek lebih dulu lewat `/api/get-barang-global`, dengan jumlah semua baris semua orang ditotal per barang. Bila kurang, Accept dibatalkan dengan pesan nama barang, jumlah diminta, stok Gudang, dan siapa yang mengeluarkan. Bila data stok gagal diambil, pengecekan dilewati dan Gudang tetap memeriksa.
   - Penjualan tetap dikirim satu kali per laporan dengan payload lama.
   - Bila Gudang menolak, tagihan dibatalkan seperti sebelumnya dan pesan asli Gudang ikut ditampilkan.
   - Pesan WA menyertakan "[oleh …]".
5. **Tagihan** (mesin baru `KalkulatorTagihan` dan rumus lama `hitungTagihanLama`): jam normal/lembur dihitung per orang dari jamnya sendiri (shift, tingkat lembur, dan libur per orang). Untuk laporan tanpa jam khusus hasilnya sama persis dengan sebelumnya, dan sudah diuji: Σ(jam dibulatkan × tarif tiap orang) = jam dibulatkan × Σ tarif. Rincian mesin baru memuat `jam_normal`, `jam_lembur`, dan `jam_hadir` per orang.
6. **Statistik jam kerja/lembur** (beranda teknisi dan grafik jam per user di beranda admin) memakai jam masing-masing orang.

File: `app/Services/KehadiranLaporan.php`, `app/Models/LaporanKehadiran.php`, `app/Http/Controllers/GabungLaporanController.php`, `resources/views/teknisi/partials/jam_per_orang.blade.php`, `resources/views/teknisi/laporan_gabung_{index,form}.blade.php`, `resources/views/admin/partials/garis_waktu_tim.blade.php`. File yang diubah: `LaporanKerjaController` (store/update), `LaporanKerjaAdminController` (cek stok, pesan Gudang, rumus per orang, garis waktu), `KalkulatorTagihan`, `LaporanKerja` (relasi `kehadiran`, `terapkanJamUntuk`), `TeknisiBerandaController`, `AdminBerandaController`, `BarangHelper::processBarang` (kunci `oleh`), view form/modal edit, view approval, menu teknisi, `routes/web.php`.

### 12.5 Batasan

- Jam per orang dari sakelar *Beda jam* maksimal 24 jam per orang dan ditempatkan di sekitar tanggal laporan. Untuk kehadiran beda tanggal pada laporan multi-hari, gunakan halaman Gabung karena tanggalnya diisi eksplisit.
- Catatan "dikeluarkan oleh" baru tersimpan di Web Teknisi. Gudang hanya menerima `user_id` PIC per penjualan. Agar tim Gudang bisa melihatnya di Gudang, API Gudang perlu menerima `user_id` per baris (perubahan di sistem Gudang, belum dikerjakan).
- Mengisi ulang Gabung oleh orang yang sama akan **menambah** barang lagi. Form sudah memberi peringatan.

### 12.6 Ditunda: tautan ke Work Order

`work_order_teknisi.created_at` sudah mencatat waktu gabung ke WO. Usulan berikutnya, dikerjakan setelah sesi KPI selesai agar tidak bentrok: kolom nullable `keluar_at` dan `alasan_keluar` di `work_order_teknisi`, diisi dari `laporan_kehadiran` saat laporan bertaut WO (`work_order.laporan_kerja_id`), lalu dipakai untuk porsi KPI.

### 12.7 Langkah deploy

1. Backup database production.
2. `git pull` di server.
3. `php artisan migrate --force`. Aditif: hanya membuat tabel `laporan_kehadiran`.
4. `php artisan view:clear` dan `php artisan route:clear` (juga `config:clear` bila memakai cache konfigurasi).
5. Uji singkat:
   - buat laporan draft dengan satu rekan *Beda jam*, lalu cek garis waktu di halaman approval;
   - dari akun teknisi lain, buka *Gabung Laporan Tim* dan gabung ke laporan tersebut;
   - Accept laporan yang membawa barang dan pastikan penjualan tercatat di Gudang.
6. Beri tahu tim lapangan:
   - satu pekerjaan = satu laporan;
   - tim susulan/pengganti memakai **Gabung**, bukan membuat laporan baru;
   - PIC cukup men-tag rekan, lalu memakai *Beda jam* bila jam rekan berbeda.

Aman saat transisi: sebelum `migrate`, `KehadiranLaporan::tersedia()` bernilai false. Form tetap tersimpan (jam per orang dilewati), menu Gabung menampilkan pesan "belum aktif", dan tagihan memakai jam laporan. Kesalahan simpan jam per orang ditangkap try/catch dan tidak menggagalkan simpan laporan.

## 13. Jenis pekerjaan laporan mitra + monitoring mandiri portal mitra (selesai, belum di-commit)

Permintaan: laporan untuk mitra diberi jenis **perbaikan / pemasangan / migrasi / pemutusan**, dan mitra bisa memantau sendiri pengerjaannya.

### 13.1 Keputusan pengguna (4 Des 2026)

- Jenis pekerjaan **wajib saat laporan mitra dikirim** (status pending). Draft boleh kosong. Admin bisa mengoreksi jenisnya saat approval.
- Database: **kolom baru nullable**. Laporan lama dibiarkan kosong dan tampil "Belum ditentukan" (tidak diisi otomatis).
- Mitra **hanya melihat laporan yang sudah selesai** (disetujui admin), seperti sebelumnya. Status draft/pending tidak ditampilkan.
- Sebagian besar isi monitoring sudah ada (jam kerja & tim, foto, barang, biaya, aduan). Yang ditambahkan: **riwayat per jenis pekerjaan & per bulan**, ditambah status tagihan per pekerjaan.
- Work Order tidak dipakai untuk monitoring mitra karena WO belum terhubung ke pelanggan mitra (`customer_id` Gudang).

### 13.2 Database (aditif)

Migrasi `2026_12_19_100000_add_jenis_pekerjaan_mitra_to_laporan_kerja_table`:
- kolom `laporan_kerja.jenis_pekerjaan_mitra` varchar(20) **nullable**, setelah `jenis_kegiatan`;
- indeks `(customer_id, jenis_pekerjaan_mitra)`.

Tidak memakai master `jenis_pekerjaan` (milik Work Order/KPI) supaya bobot KPI tidak ikut terbawa ke laporan mitra. `jenis_kegiatan` tetap `mitra` seperti sebelumnya, sehingga semua alur lama (tagihan, kendaraan, penagihan) tidak berubah.

### 13.3 Perubahan

- **Form teknisi** (`teknisi/laporan_kerja_form`, `LaporanKerjaController`):
  - pilihan *Jenis Pekerjaan* muncul bila Kegiatan = Mitra;
  - validasi `required` bila mitra + pending, nilainya harus salah satu dari empat jenis;
  - untuk laporan non-mitra, nilai jenis mitra selalu disimpan null.
- **Approval admin** (`admin_laporan_kerja_update`, `LaporanKerjaAdminController@update`):
  - lencana jenis di judul kartu;
  - pilihan koreksi jenis (kosong = biarkan isian teknisi);
  - nilai ini dikeluarkan dari `$request->all()` agar tidak ikut tersimpan lewat jalur reject.
- **Daftar laporan admin**: kolom Jenis menampilkan lencana, dan ada filter *Semua Jenis Mitra / per jenis / Belum ditentukan* (`?jenis_mitra=`). **Sejak 27 Des 2026** diganti filter *Jenis Pekerjaan* (`?pekerjaan=`) yang mencakup laporan biasa dan mitra (`LaporanKerja::scopeJenisPekerjaan`), ditambah *Biasa / Mitra* (`?kelompok=`). Tautan lama `?jenis_mitra=` tetap berlaku. Tombol **Kunci** menyimpan pilihan filter di cookie `kunci_filter_laporan` (per perangkat dan user, 1 tahun); kotak cari mencari di dalam filter itu. Tautan dashboard (tanggal, jenis, teknisi) mengabaikan kunci. Tes: `FilterJenisPekerjaanTest`.
- **Rekap dashboard admin** (`AdminBerandaController`): pilihan *Jenis Report* bertambah *Migrasi*, *Mitra (semua)*, dan *Mitra · Perbaikan/Pemasangan/Migrasi/Pemutusan/Belum ditentukan* (`report=mitra:<jenis>`). Filter lama tidak berubah.
- **Portal mitra** (`LaporanKerjaMitraController`, `mitra_laporan_kerja_index`), menu "Monitoring & Daftar Kegiatan":
  - kartu **Monitoring Pekerjaan {tahun}**: jumlah pekerjaan selesai per jenis, total pekerjaan, total jam kerja, dan tabel bulan × jenis. Angka bisa diklik untuk menyaring daftar. Rekap dibungkus try/catch;
  - filter **jenis** dan **bulan** (`?jenis=`, `?bulan=YYYY-MM`, `?tahun=`);
  - kolom **Jenis** dan **Tagihan** (baru/angsur/lunas dengan tautan ke tagihan, atau "Belum ditagih");
  - detail modal menampilkan jenis pekerjaan dan tombol **Ajukan aduan** yang langsung memilih laporan itu (`/aduan-mitra?laporan=ID`);
  - lencana jenis juga tampil di rincian tagihan (`mitra_penagihan_show`) dan di pilihan laporan pada form aduan.

### 13.4 Hak akses (celah lama ikut ditutup)

Ditemukan dan diperbaiki: mitra bisa membuka data mitra lain dengan menebak ID.
- `GET /laporan-mitra/{id}` kini hanya untuk laporan **selesai** milik pelanggan mitra (`getCustomerId(session('user_id'))`), selain itu 404. JSON hanya berisi field yang perlu: nama teknisi saja (tanpa email/telepon/ID Telegram/user_id), foto, barang (harga jual), serta nama dan total biaya (tanpa `rincian`).
- `GET /penagihan-mitra/{id}` dan `GET /show-barang?penagihan_id=` juga dicek kepemilikannya (404).
- Beranda mitra: `where(status baru)->orWhere(status angsur)` tanpa kurung ikut memuat tagihan "angsur" milik pelanggan lain. Kini memakai `whereIn`.

Tidak pernah ditampilkan ke mitra: nilai KPI, porsi, catatan internal admin, dan biaya modal.

### 13.5 Aman saat transisi

`LaporanKerja::adaKolomJenisMitra()` bernilai false sebelum `migrate`. Selama itu, simpan laporan dan koreksi admin melewati kolom baru, filter jenis diabaikan, dan rekap mitra kosong (try/catch). Alur lama tetap jalan.

### 13.6 Uji

Skrip `uji_jenis_mitra.php` (scratchpad sesi ini): **45 pemeriksaan lulus**. Cakupannya: skema nullable; validasi wajib saat kirim, draft boleh kosong, jenis tidak dikenal ditolak, non-mitra jadi null; edit; koreksi admin; filter admin dan rekap; monitoring dan filter mitra; JSON tanpa data internal; **hak akses** (mitra A ↔ B pada detail laporan, tagihan, dan barang tagihan; laporan belum selesai; teknisi ke portal mitra).

### 13.7 Langkah deploy

1. Backup database production.
2. `git pull`.
3. `php artisan migrate --force`. Aditif: hanya menambah satu kolom nullable dan satu indeks di `laporan_kerja`.
4. `php artisan view:clear` dan `php artisan route:clear`.
5. Uji singkat:
   - teknisi membuat laporan Mitra, lalu Kirim tanpa jenis → harus diminta memilih jenis;
   - admin membuka approval, mengoreksi jenis, lalu Accept;
   - masuk sebagai mitra → *Monitoring & Daftar Kegiatan* → cek kartu monitoring dan filter.
6. Beri tahu teknisi: laporan Mitra sekarang wajib memilih jenis pekerjaan. Laporan mitra lama akan tampil "Belum ditentukan"; admin bisa mengisinya bila laporan itu diproses ulang.

### 13.8 Perbaikan: komentar di portal mitra (7 Des 2026)

Tombol **Komentar** di detail laporan mitra tidak berfungsi karena halaman `mitra/mitra_laporan_kerja_index` memakai layout `app_sneat_blank`, yang tidak memuat modul komentar (`layouts/partials/chat_laporan`). Modul itu kini dimuat di `@section('js')` halaman tersebut. Hak akses tidak berubah: `NotifikasiService::bolehAkses` membatasi mitra pada laporan milik pelanggannya. Uji `uji_jenis_mitra.php` kini 50 pemeriksaan: mitra bisa membaca dan mengirim komentar di laporan sendiri, dan mendapat 403 di laporan mitra lain. Deploy: cukup `php artisan view:clear`.

## 14. Booking order jasa dari portal mitra (selesai, Beta-Version-1.9.9.2)

Mitra memesan pekerjaan teknisi dari portal. Admin menerimanya, lalu booking itu menjadi Work Order biasa.

### 14.1 Keputusan pengguna (7 Des 2026)

- **Alur:** booking → admin terima atau tolak → saat diterima, **sekali klik menjadi Work Order** → teknisi mengambil WO seperti biasa (masuk KPI seperti WO lain) → laporan dari WO otomatis berjenis Mitra → **booking selesai saat laporan disetujui admin**.
- **Jam dari mitra hanya permintaan.** Admin menetapkan jadwal pasti saat menerima. Jadwal itu boleh berbeda dari permintaan, untuk mengantisipasi bentrok dengan kegiatan utama. Halaman proses menampilkan WO aktif lain di tanggal yang sama.
- **Isi form:** jenis pekerjaan, permintaan tanggal & jam, alamat, dan deskripsi (wajib); kontak di lokasi (nama + HP), maksimal 3 foto, dan titik lokasi berupa link Maps atau koordinat (opsional).
- **Notifikasi:** admin menerima Telegram saat ada booking baru atau booking dibatalkan. Mitra menerima Telegram saat booking diterima (berikut jadwalnya, ditandai bila digeser), ditolak (berikut alasannya), dan selesai.
- **Pembatalan:** mitra bisa membatalkan selama status masih *menunggu*. Setelah diproses, perubahan dilakukan lewat admin.

### 14.2 Database (aditif)

Migrasi `2026_12_21_100000_create_booking_mitra_table`, berisi **tabel baru** `booking_mitra` dengan kolom:
- `nomor` BKM-yymm-nnnn;
- `mitra_id`, `mitra_nama`, `customer_id`;
- `jenis_pekerjaan`;
- `jadwal_minta`, `jadwal_setuju`;
- `alamat`, `link_maps`, `kontak_nama`, `kontak_hp`, `deskripsi`, `foto` (json);
- `status` (menunggu/diterima/ditolak/dibatalkan/selesai);
- `tanggapan` (teks admin untuk mitra);
- `work_order_id`, `diproses_oleh`/`_at`, `selesai_at`.

**Tabel `work_order` tidak diubah.** Tautan cukup lewat `booking_mitra.work_order_id`. Foto disimpan di disk `public`, folder `booking_mitra/`, sama seperti foto dokumentasi laporan.

### 14.3 Perubahan

- **Baru:**
  - `App\Models\BookingMitra` (status tampil mengikuti kemajuan WO, link Maps aman);
  - `App\Services\BookingMitraService` (`terima`, `tolak`, `batal`, `selesaiDariLaporan`, notifikasi);
  - `BookingMitraController`;
  - view `mitra/booking_index`, `admin/booking_mitra_index`, `admin/booking_mitra_show`.
- **Rute:**
  - portal mitra: `booking-mitra.index|store|batal` (store dibatasi `throttle:10,1`);
  - admin, di dalam grup `izin:work_order`: `booking-admin.index|show|terima|tolak`.
- **Menu:** "Booking Order Jasa" di portal mitra; "Booking Mitra" dengan lencana jumlah *menunggu* di menu Operasional admin.
- **Terima** (`BookingMitraService::terima`):
  - membuat WO dengan cakupan *pelanggan* (pelanggan mitra diisi manual: nama, HP kontak, alamat);
  - jenis WO memetakan perbaikan→`perbaikan`, pemasangan→`instalasi`, migrasi→`migrasi`, pemutusan→`pemutusan` (bisa diganti admin);
  - jadwal = jadwal disetujui; deskripsi memuat nomor booking, kontak, dan lokasi;
  - lalu `PrioritasWorkOrder::hitung` dan `AlurWorkOrder::umumkan` seperti WO baru. Proses dikunci (`lockForUpdate`) agar tidak membuat WO ganda.
- **Form laporan dari WO** (`teknisi/partials/isi_dari_work_order`): bila WO berasal dari booking, form terisi Kegiatan = Mitra, pelanggan, dan jenis pekerjaan booking.
- **Approval laporan** (`LaporanKerjaAdminController@update`, status selesai) memanggil `BookingMitraService::selesaiDariLaporan`, yang dibungkus try/catch dan tidak pernah menggagalkan approval.
- **Status yang dilihat mitra** selama diterima: *menunggu teknisi → teknisi sudah ditentukan → sedang dikerjakan → selesai dikerjakan, menunggu verifikasi → selesai*. Nama teknisi, jadwal disetujui beserta permintaan awal, dan tanggapan admin ikut tampil.

### 14.4 Hak akses

- Mitra hanya melihat dan membatalkan booking untuk pelanggan miliknya (`getCustomerId`); booking mitra lain → 404.
- Pelanggan di form dibatasi pada milik mitra (validasi `Rule::in`).
- Halaman admin memakai izin `work_order`.
- Teknisi tidak bisa membuka portal booking.

### 14.5 Aman saat transisi

Sebelum `migrate`, `BookingMitra::tersedia()` bernilai false:
- halaman booking mitra mengalihkan ke beranda dengan pesan "belum aktif";
- menu admin tidak menampilkan lencana;
- form laporan dari WO dan approval tetap berjalan seperti biasa.

### 14.6 Uji

Skrip `uji_booking.php` (scratchpad sesi ini): **43 pemeriksaan lulus**. Cakupan:
- validasi: jenis wajib, pelanggan milik mitra lain, jadwal lampau, link `javascript:`, lebih dari 3 foto;
- simpan dan foto;
- Telegram admin dan mitra;
- hak akses: mitra A ↔ B, teknisi, mitra ke admin;
- batal: hanya saat menunggu;
- tolak: wajib alasan;
- terima: WO dibuat dengan jadwal admin, terima dua kali ditolak;
- status mengikuti WO;
- prefill form laporan dari WO;
- booking selesai saat laporan disetujui, dan approval laporan biasa tetap jalan.

### 14.7 Langkah deploy

1. Backup database production.
2. `git pull`.
3. `php artisan migrate --force`. Aditif: hanya membuat tabel `booking_mitra`.
4. `php artisan view:clear` dan `php artisan route:clear`.
5. Pastikan `php artisan storage:link` sudah ada, karena foto lampiran memakai `/storage` seperti foto laporan.
6. Pastikan worker antrean/Telegram berjalan seperti biasa.
7. Uji singkat:
   - mitra membuat booking;
   - admin *Booking Mitra* → Terima dengan jam digeser → cek WO dan pesan Telegram mitra;
   - teknisi mengambil WO → selesai → *Buat laporan* (form terisi Mitra) → admin Accept → booking menjadi Selesai di portal mitra.
8. Beri tahu mitra bahwa menu **Booking Order Jasa** sudah tersedia, dan bahwa jam yang dipilih masih berupa permintaan.

### 14.8 Perbaikan: mitra menerima notifikasi yang bukan untuknya (7 Des 2026)

Ada dua sebab.

1. **Riwayat Telegram dicatat per ID Telegram.**
   - Masalah: `PusatNotifikasi::catatTelegram` mencatat setiap pesan ke *semua* akun yang memakai `id_telegram` itu. Di data lokal, mitra *Figur* (id 7) memakai ID Telegram yang sama dengan staff (id 2) dan superadmin (id 6). Akibatnya mitra menerima "Pekerjaan baru, siapa yang bisa ambil?", "Booking baru dari mitra lain", "Aduan … kesalahan Anda", dan sebagainya.
   - Perbaikan:
     - `sendMessage($pesan, $chatId, $untukUser = null)` kini bisa menyebut penerima. Kunci `untuk_user` hanya dipakai untuk riwayat dan dibuang sebelum dikirim ke API Gudang (`SendTelegramNotification::handle`).
     - `PusatNotifikasi::penerimaTelegram`: bila penerima disebut, hanya akun itu yang dicatat (dan hanya jika memang pemilik chat tersebut). Bila tidak disebut dan chat dipakai beberapa akun, akun portal mitra dilewati selama ada akun internal. Chat yang hanya dimiliki satu akun dicatat seperti dulu.
     - Pengirim yang tahu penerimanya kini menyebutkannya: `HitungKpi::kabari` (KPI dan aduan) dan `BookingMitraService::kabariMitra`.
2. **Lonceng komentar mitra mencakup laporan yang belum disetujui.**
   - Masalah: `NotifikasiService::laporanTerlihat` untuk mitra memuat semua laporan pelanggannya, termasuk draft, pending, dan reject. Diskusi revisi internal antara admin dan teknisi jadi ikut muncul.
   - Perbaikan: untuk mitra kini hanya laporan berstatus **selesai**, sama dengan yang bisa dibuka di portal mitra. Ini juga berlaku untuk akses modal komentar (`bolehAkses`).

Uji `uji_notif_mitra.php`: 12 pemeriksaan lulus. Uji `uji_jenis_mitra` (50), `uji_booking` (43), dan `uji_form_laporan` (29) tetap lulus.

Catatan: perbaikan ini tidak menghapus riwayat salah alamat yang **sudah tercatat** di tabel `notifikasi`. Pembersihannya perlu diputuskan terpisah. Langkah deploy: cukup `git pull`; tidak ada migrasi.

### 14.9 Keterangan ketersediaan teknisi di halaman booking mitra (7 Des 2026)

Permintaan: mitra melihat apakah teknisi sedang kosong, ada jadwal WO, atau sedang ada kerjaan. Mitra **tetap bisa order**; keputusan jadwal tetap di admin.

- `BookingMitraService::ketersediaan(?Carbon $waktu)` mengembalikan status `kosong` / `jadwal` / `sibuk` + judul, pesan, daftar jam.
  - **sibuk** ("Teknisi sedang ada kerjaan"): ada WO berstatus `dikerjakan`, dan waktu yang dicek adalah sekarang atau ≤ 2 jam dari sekarang.
  - **jadwal** ("Teknisi sedang ada jadwal WO"): ada WO `baru`/`ditugaskan`/`tertunda` terjadwal di tanggal itu. Kuning bila ada yang ≤ 2 jam (`JARAK_BENTROK`) dari jam permintaan, biru bila hari sama tapi jam jauh ("kemungkinan masih bisa").
  - **kosong** ("Teknisi sedang kosong, kemungkinan bisa order jasa").
  - Galat apa pun → "belum bisa dicek, silakan tetap order" (try/catch, tidak menggagalkan halaman).
- Portal mitra `/booking-mitra`: kotak "Saat ini: …" di atas halaman; di bawah isian tanggal & jam muncul keterangan untuk jam yang dipilih (JSON `GET /booking-mitra/ketersediaan?waktu=…`, rute `booking-mitra.ketersediaan`, `throttle:60,1`, grup `portal:mitra`).
- Yang dibuka ke mitra hanya jam dan status — tanpa nomor WO, alamat, pelanggan, atau nama teknisi.
- Validasi dan alur simpan booking tidak berubah (tidak ada blokir).
- Uji: `uji_ketersediaan.php` 17 lulus; `uji_booking` 43 dan `uji_notif_mitra` 12 tetap lulus.
- Deploy: `git pull` saja (tanpa migrasi), lalu `php artisan route:clear` bila rute di-cache dan `php artisan view:clear`.

## 15. Garansi perbaikan & disiplin status WO (selesai, belum di-commit)

Kasus: teknisi mengambil WO lalu berangkat, tetapi tidak memperbarui status saat di lokasi; "Mulai" dan "Selesai" baru ditekan sekaligus (menit yang sama) ketika diminta laporan. Pelanggan yang mengeluh lagi beberapa hari setelah perbaikan juga belum terdeteksi.

### 15.1 Keputusan pengguna (7 Des 2026)
- Garansi: **potong KPI kecuali dikecualikan**. Keluhan berulang dalam masa garansi otomatis dianggap kelalaian teknisi WO lama. Teknisi WO baru mengisi penyebab saat Selesai; penyebab selain kelalaian (alam, pihak lain, pelanggan, jaringan, lainnya) wajib alasan + foto bukti dan menunggu keputusan admin.
- Disiplin status, semua dipilih: batas waktu + pengingat, lokasi GPS saat Mulai/Selesai, deteksi status sekaligus, batas kirim laporan.
- WO yang alamatnya diisi manual oleh admin (bukan pelanggan): isian opsional **Titik lokasi** (koordinat atau tautan Google Maps). Tanpa titik, GPS hanya dicatat dan tidak dibandingkan.

### 15.2 Database (aditif, migrasi `2026_12_23_100000_create_disiplin_work_order_tables`)
- Tabel baru `work_order_catatan`: satu catatan per WO × teknisi × jenis (garansi, telat_mulai, lama_kerja, sekaligus, lokasi, laporan), bobot, status `aktif | diajukan | dikecualikan`, penyebab, alasan, bukti, siapa mengajukan dan memutus.
- `work_order`: `lat`, `lng` (titik manual), `garansi_dari_id`, `garansi_penyebab` (semua nullable).
- `work_order_log`: `lat`, `lng`, `akurasi_m`, `jarak_m` (nullable).
- `jenis_pekerjaan.garansi` (default 1). Migrasi mematikannya untuk nama berisi instalasi, pasang, pemutusan, putus, dismantle, migrasi, relokasi, pindah. Admin bisa mengubahnya di Jenis Pekerjaan.

### 15.3 Alur
- **Peringatan saat buat tiket / WO**: memilih pelanggan memunculkan kotak kuning "Masa garansi" berisi WO lama, tanggal selesai, H+, sisa hari, teknisi, dan catatan teknisi (dari `pelanggan-billing-wo-aktif`).
- **Penandaan otomatis**: setiap pelanggan yang masuk WO, lewat jalur pembuatan WO mana pun, dicek (hook `WorkOrderPelanggan::created`). WO perbaikan baru ≤ `kpi_garansi_hari` (14) hari setelah WO selesai untuk pelanggan yang sama membuat catatan "garansi" bagi setiap teknisi WO lama, dengan bobot = porsi KPI-nya. Riwayat kedua WO ikut mencatat.
- **Teknisi WO garansi**: halaman tugas menampilkan banner WO lama. Saat Selesai, teknisi wajib memilih penyebab. Kelalaian membuat catatan tetap aktif; penyebab lain wajib alasan (≥ 10 huruf) + foto, catatan menjadi "diajukan", dan admin dikabari.
- **GPS**: tombol Mulai / Selesai mengambil lokasi browser (paling lama 12 detik; tanpa lokasi tetap terkirim). Lokasi disimpan di riwayat WO. Jarak dihitung ke titik manual WO atau ke koordinat pelanggan. Bila tanpa GPS, atau jarak dikurangi akurasi melebihi `kpi_gps_radius_m` (500 m), tercatat "lokasi".
- **Status sekaligus**: jika Mulai → Selesai kurang dari `kpi_sekaligus_menit` (5 menit), tercatat "sekaligus".
- **Batas waktu** (dicek sekali per menit setelah respons web, seperti pengingat WO):
  - diambil tapi belum Mulai: `kpi_batas_mulai_menit` (120 menit kerja, dihitung dari waktu ambil atau jadwal);
  - dikerjakan terlalu lama: `kpi_batas_kerja_persen` (200%) × durasi standar jenis;
  - laporan belum dikirim setelah Selesai: `kpi_batas_laporan_jam` (24 jam dinding).
  Saat batas tercapai, teknisi menerima pengingat Telegram + pusat notifikasi sekali. Saat batas × (1 + `kpi_batas_toleransi_persen` 50%) tercapai, catatan dibuat dan admin dikabari.
- **Pengecualian**: teknisi mengajukan dari kartu "Catatan KPI di work order ini" (alasan + foto; untuk garansi foto wajib). Admin memutuskan di menu KPI → **Catatan disiplin** (`/kpi-catatan`, izin gaji atau work_order) atau di detail WO: Kecualikan, Tolak (wajib alasan), dengan opsi kabari teknisi lewat Telegram.
- **KPI**: catatan yang tidak dikecualikan dan dibuat dalam periode mengurangi poin: jumlah bobot × `kpi_kurang_*` (garansi 3, sekaligus 2, lainnya 1). Garansi juga masuk pembilang komponen kualitas. Tiket buka-ulang untuk WO yang sudah punya catatan garansi tidak dihitung dua kali. Rincian KPI menampilkan daftar catatannya. Nilai pengurangan bisa di-override per skema.
- Kejadian sebelum fitur dipasang tidak dinilai: tanggal mulai disimpan di `pengaturan.disiplin_wo_mulai` saat pemeriksaan pertama.

### 15.4 Aman saat transisi
- Semua pemeriksaan dibungkus try/catch. Kegagalan GPS, sekaligus, atau penyebab tidak membatalkan aksi teknisi.
- Tanpa migrasi, `DisiplinWorkOrder::siap()` bernilai false: fitur diam dan halaman lama tetap jalan.
- Semua batas bisa dimatikan dengan nilai 0 di Pengaturan KPI.

### 15.5 Uji
`uji_disiplin.php` (scratchpad): 58/58 OK, mencakup peringatan JSON, penandaan + bobot, jenis tanpa garansi, idempoten, penyebab wajib/bukti, GPS dekat/jauh/tanpa GPS, titik manual, sekaligus, pengingat → catatan setelah toleransi, berlaku-sejak, pengajuan/putusan + audit, integrasi KPI, dan render halaman.

Uji lama `uji_jadwal2` 51/51 OK, setelah data pengajuan_izin lokal dibersihkan di dalam transaksi uji. Kegagalan lain di uji lama berasal dari data lokal dan commit sebelumnya, bukan dari fitur ini:
- peran admin kini punya izin work_order, jenis_pekerjaan, gaji;
- sudah ada WO dan tiket Desember asli;
- draf laporan otomatis (1.9.6);
- endpoint monitoring Billing baru (1.9.8.5) yang belum dikenal Http::fake di uji lama.

### 15.6 Langkah deploy
1. `php artisan migrate` (aditif).
2. `php artisan view:clear && php artisan route:clear`.
3. `php artisan storage:link` (bila belum): foto bukti disimpan di disk public `bukti_kpi/`.
4. Pastikan situs memakai **HTTPS**: browser hanya memberi lokasi GPS di HTTPS.
5. Periksa penanda "Masuk garansi perbaikan" di menu Jenis Pekerjaan.
6. Buka Pengaturan KPI, periksa angka garansi dan disiplin, lalu simpan sekali.
7. Hitung ulang KPI periode draf bila perlu.

## 16. Divisi Magang: jadwal, cuti, KPI & catatan disiplin terpisah (selesai, belum di-commit)

Tujuan: manajemen anak magang tidak mengganggu manajemen Skytama. Tim magang mengolah jadwal dan KPI-nya sendiri. Admin Skytama tetap memeriksa laporan kerja anak magang seperti biasa dan hanya menerima info kasus garansi untuk evaluasi divisi.

### 16.1 Keputusan pengguna (8 Des 2026)
- Admin Skytama menyetujui **penunjukan admin magang**, bukan setiap perubahan jadwal.
- Magang punya dua sisi, masing-masing dengan fitur terbatas yang khusus untuk magang:
  - **magang teknisi**: role `magang`, portal teknisi;
  - **admin magang**: role baru `magang_admin`, portal admin.
- Pengecualian catatan disiplin / garansi anak magang diputus **admin magang**.
- KPI magang berupa **nilai saja**, tanpa rupiah insentif.

### 16.2 Database (migrasi `2026_12_24_100000_create_divisi_magang`)
- Tabel baru `magang_pengelola`: user_id unik, status `menunggu | disetujui | ditolak | dicabut`, catatan pengajuan, siapa yang memutus.
- `kpi_periode.divisi`, default `skytama`. Unik `periode` diganti unik `(periode, divisi)`, sehingga satu bulan bisa punya periode Skytama dan periode magang. Data lama otomatis `skytama`; tidak ada data yang hilang.
- Role `magang_admin` (portal admin, izin `magang.divisi`) ditambahkan bila belum ada.
- Role `admin` mendapat izin baru `magang.setujui`. Superadmin bisa mengubahnya di Peran & Izin.

### 16.3 Anggota & hak akses
- **Anggota divisi magang** = pengguna dengan role efektif `magang` atau `magang_admin`. Role efektif = role dari Peran & Izin, atau role Gudang bila tidak diatur. Lihat `DivisiMagang::anggota()`.
- Izin baru di kelompok "Divisi magang":
  - `magang.divisi`: kelola divisi; untuk admin magang;
  - `magang.setujui`: menyetujui admin magang dan menerima evaluasi; untuk admin Skytama.
- Admin magang baru bisa mengelola setelah penunjukannya disetujui (middleware `pengelola.magang`). Sebelum itu, halaman Divisi Magang hanya berisi tombol "Ajukan persetujuan". Role berizin penuh (superadmin / owner) tidak perlu persetujuan.
- Halaman awal admin magang: `/divisi-magang`.

### 16.4 Alur
- **Penunjukan**: admin magang mengajukan diri dari halaman Divisi Magang. Admin Skytama dikabari (notifikasi + Telegram), lalu memutus di Divisi Magang → **Persetujuan & Evaluasi** (`/divisi-magang-evaluasi`): Setujui, Tolak (wajib alasan), atau Cabut (wajib alasan). Admin magang dikabari hasilnya.
- **Jadwal & cuti**:
  - Controller dan tampilan Jadwal Kerja dipakai dua lingkup:
    - Skytama (`jadwal-kerja.*`) tanpa anggota magang;
    - Divisi Magang (`/magang/jadwal`, rute `magang-jadwal.*`) hanya anggota magang.
  - Setiap aksi (jadwal tetap, per tanggal, kalender, isi cepat, batch, CSV, pengajuan) menolak orang di luar lingkup.
  - Pengajuan cuti / izin / sakit dan bukti menyusul dari anak magang dikabarkan ke admin magang, bukan ke admin Skytama.
  - Kalender di Jadwal Saya hanya menampilkan rekan satu divisi.
  - Shift Kerja, hari libur, dan batas bukti menyusul tetap diatur admin Skytama.
- **KPI**:
  - `HitungKpi::hitung($periode, $oleh, 'skytama' | 'magang')`. KPI Skytama tidak lagi menilai anggota magang.
  - KPI magang (`/magang/kpi`, rute `magang-kpi.*`) memakai skema dan pengaturan perusahaan, tetapi rupiah insentif selalu 0.
  - Admin magang menghitung, mengoreksi, dan mengunci periode magang sendiri. Kedua divisi tidak bisa membuka periode milik divisi lain.
- **Catatan disiplin & garansi**:
  - `/kpi-catatan` (Skytama) tanpa anggota magang. `/magang/catatan` hanya anggota magang, diputus admin magang. Di detail WO, catatan anak magang tidak punya tombol putus Skytama.
  - Notifikasi catatan baru, pengajuan pengecualian, dan pengingat runner untuk anak magang dikirim ke admin magang.
- **Garansi untuk evaluasi**: bila pekerjaan anak magang dikeluhkan lagi dalam masa garansi, admin Skytama (izin `magang.setujui`) dan admin magang dikabari. Kasusnya tercantum di halaman Persetujuan & Evaluasi beserta ringkasan per bulan.
- Tanpa admin magang yang disetujui, kabar untuk admin magang dialihkan ke admin Skytama (evaluator) agar tidak hilang.

### 16.5 Perubahan perilaku lama
- Anak magang (role `magang`) **tidak lagi** masuk KPI Skytama, jadwal Skytama, pengajuan cuti Skytama, dan catatan disiplin Skytama. Mereka pindah ke Divisi Magang.
- Porsi kerja tim tidak berubah: anak magang tetap mendapat persen helper di WO tim.

### 16.6 Uji
- `uji_magang.php` (scratchpad): 59/59 OK.
- Uji lain tetap lulus: `uji_disiplin` 58/58, `uji_jadwal2` 51/51.
- `uji_kpi` sengaja berbeda pada satu butir: user magang tidak lagi dinilai di KPI Skytama. Dengan pemisahan dimatikan, hasilnya sama dengan sebelum perubahan ini.

### 16.7 Langkah deploy
1. `php artisan migrate`.
2. `php artisan route:clear && php artisan view:clear`.
3. Superadmin memberi role **Admin magang** ke anak magang sisi admin di Peran & Izin. Anak magang sisi teknisi tetap ber-role Magang.
4. Admin magang login, lalu mengajukan diri di menu Divisi Magang.
5. Admin Skytama menyetujui di Divisi Magang → Persetujuan & Evaluasi.
6. Bila sudah ada KPI Skytama bulan berjalan dalam status draf, hitung ulang agar anak magang keluar dari daftar Skytama. Lalu admin magang menghitung KPI magang.

## 17. Booking manual oleh admin & tim tambahan Work Order (8 Des 2026, Beta-Version-1.9.9.5)

### 17.1 Booking dicatat admin (mitra minta lewat telepon)
- Admin (izin `work_order`) → Booking Mitra → **Catat booking (via telepon)** (`GET /booking-admin/buat`, `POST /booking-admin`).
  Pilih mitra aktif → pelanggan milik mitra itu (Gudang `/api/get-customer`, dikelompokkan per `mitra_id`) → isian sama dengan portal mitra.
- Validasi sama dengan portal mitra (dipakai bersama: `aturanBooking()`), ditambah: pelanggan harus milik mitra yang dipilih; akun bukan mitra ditolak.
- Tersimpan berstatus `menunggu` atas nama mitra; admin diarahkan ke halaman proses untuk menetapkan jadwal & menerima (alur lama). Mitra dikabari via Telegram, booking tampil di portal mitra dengan label "dicatat admin" dan tetap bisa dibatalkan selama menunggu.
- DB aditif: `booking_mitra.dibuat_oleh` (nullable) lewat `2026_12_27_110000_add_dibuat_oleh_to_booking_mitra_table.php`. Sebelum migrate, booking manual tetap tersimpan, hanya tanpa penanda (`BookingMitra::adaKolomDibuatOleh()`).

### 17.2 Tim tambahan di WO yang sedang berjalan
- **Perintah admin**: halaman WO → kartu Teknisi → **Tambah tim (perintah gabung)** (`POST /work-order/{wo}/tambah-tim`), saat status ditugaskan / dikerjakan / tertunda dan sudah ada tim.
  `AlurWorkOrder::tambahTim()` menambah pendamping tanpa mengganti tim lama (beda dengan "Tugaskan langsung" yang mengganti tim dan hanya sebelum dikerjakan). Status WO tidak berubah; log `tambah_tim`; hanya teknisi baru yang dikabari.
- **Permintaan teknisi**: anggota tim melihat kartu **Butuh tim tambahan?** di detail tugas (`POST /tugas/{wo}/minta-bantuan`, `throttle:10,1`).
  Isi kendala (wajib) dan opsional pilih teknisi tertentu; kosong = semua teknisi & helper aktif di luar tim. Admin selalu dikabari. Log `minta_bantuan`; jeda 10 menit per teknisi per WO.
  Ini hanya permintaan: teknisi lain bergabung sendiri lewat tombol **Gabung membantu** (alur lama), atau admin memakai perintah gabung.
- Tampilan: WO yang sedang minta bantuan (24 jam terakhir) tampil paling atas di "Sedang dikerjakan teknisi lain" dengan tanda merah; detail tugas & detail admin menampilkan kendalanya.
- Tidak ada perubahan tabel untuk fitur ini (memakai `work_order_teknisi` dan `work_order_log`). Pendamping tambahan ikut perhitungan porsi KPI seperti pendamping biasa.

### 17.3 Uji
- `uji_tim_manual.php` 39 lulus (akses, kepemilikan pelanggan, label, notifikasi tepat sasaran, tidak dobel, jeda, alur Gabung lama).
- Tetap lulus: `uji_booking` 43, `uji_ketersediaan` 17, `uji_notif_mitra` 12, `uji_jenis_mitra` 50; `php artisan test` AlurWorkOrder, LaporanDariWorkOrder, NotifikasiTugasWo, PengingatWorkOrder, TiketCekWo: 27 lulus.

### 17.4 Deploy
1. `git pull`
2. `php artisan migrate` (menambah kolom `booking_mitra.dibuat_oleh`; aman bila tabel booking belum ada — dilewati)
3. `php artisan route:clear` dan `php artisan view:clear`
