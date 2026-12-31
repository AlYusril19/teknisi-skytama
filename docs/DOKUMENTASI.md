# Dokumentasi Web Teknisi — Desain Alur & Peta Kode

> Kondisi kode: `master` @ `698e563` (Beta-Version-1.9.0). Laravel 10, database `teknisi_by_claude`.
> Dokumen ini adalah **peta kerja**: alur bisnis, tabel, file, dan aturan yang harus dijaga saat mengubah web.
> Riwayat keputusan desain (kenapa sesuatu dibuat begitu) ada di [`RANCANGAN-FSM.md`](RANCANGAN-FSM.md) — indeksnya di §17.
> Rancangan tracking lokasi teknisi selama WO (untuk aplikasi Android, belum dikerjakan): [`RANCANGAN-TRACKING-ANDROID.md`](RANCANGAN-TRACKING-ANDROID.md).
> Absensi karyawan (selfie + lokasi, terhubung ke jadwal shift; tahap A1 dikerjakan, A2–A5 belum): [`RANCANGAN-ABSENSI.md`](RANCANGAN-ABSENSI.md).
> API untuk web finance (sudah jadi, hanya baca): kontrak [`API-FINANCE-V1.md`](API-FINANCE-V1.md), pekerjaan T1–T10 [`KEBUTUHAN-WEB-FINANCE.md`](KEBUTUHAN-WEB-FINANCE.md), rancangan awal [`RANCANGAN-INTEGRASI-FINANCE.md`](RANCANGAN-INTEGRASI-FINANCE.md).
> Saldo & uang kembali mitra (selesai, saklar `saldo_mitra` bawaan mati): [`RANCANGAN-SALDO-MITRA.md`](RANCANGAN-SALDO-MITRA.md).
> Monitoring jaringan gaya NMS (router core/distribusi, ISP, peta ring, grafik MRTG; uji internet per ISP, bandwidth & ping pelanggan PPPoE, notifikasi Telegram; tiap tahap punya saklar sendiri, bawaan mati): [`RANCANGAN-NMS.md`](RANCANGAN-NMS.md).

**Cara memakai dokumen ini saat mau mengubah sesuatu**

1. Cari modulnya di §6–§13 → lihat *file kunci*, *tabel*, dan *status*.
2. Baca bagian "Hati-hati" di modul itu dan aturan production di §15.
3. Setelah mengubah, perbarui bagian modul ini di dokumen (dan RANCANGAN-FSM bila ada keputusan baru).

---

## Daftar isi

1. [Gambaran umum & sistem luar](#1-gambaran-umum--sistem-luar)
2. [Struktur kode](#2-struktur-kode)
3. [Login, portal, role & izin](#3-login-portal-role--izin)
4. [Peta route per portal](#4-peta-route-per-portal)
5. [Peta menu sidebar admin](#5-peta-menu-sidebar-admin)
6. [Laporan kerja (teknisi)](#6-laporan-kerja-teknisi)
7. [Approval laporan & mesin tagihan](#7-approval-laporan--mesin-tagihan)
8. [Penagihan, pembayaran, aduan mitra, portal mitra](#8-penagihan-pembayaran-aduan-mitra-portal-mitra)
9. [Kendaraan & reimburse](#9-kendaraan--reimburse)
10. [Work order, tugas teknisi, tiket](#10-work-order-tugas-teknisi-tiket)
11. [Gangguan jaringan (pemantau Billing)](#11-gangguan-jaringan-pemantau-billing)
12. [KPI & skema KPI](#12-kpi--skema-kpi)
13. [Jadwal kerja, shift, cuti/izin](#13-jadwal-kerja-shift-cutiizin)
14. [Pendukung: gaji, notifikasi, chat, audit, sesi](#14-pendukung-gaji-notifikasi-chat-audit-sesi)
15. [Aturan production: cara menambah fitur dengan aman](#15-aturan-production-cara-menambah-fitur-dengan-aman)
16. [Scheduler, deploy, pengujian](#16-scheduler-deploy-pengujian)
17. [Indeks RANCANGAN-FSM.md](#17-indeks-rancangan-fsmmd)
18. [Temuan & risiko yang masih terbuka](#18-temuan--risiko-yang-masih-terbuka)

---

## 1. Gambaran umum & sistem luar

Web ini mengelola pekerjaan lapangan ISP/teknisi:

| Siapa | Apa yang dilakukan |
|---|---|
| **Teknisi / helper / magang** (portal teknisi) | Membuat laporan kerja, mengambil & mengerjakan work order, gabung laporan tim, reimburse BBM, lihat KPI & jadwal sendiri |
| **Admin, operator, kepala teknisi, GM, QC, owner** (portal admin, dibatasi izin) | Approve laporan → tagihan, penagihan & pembayaran, work order & tiket, tindak gangguan jaringan, KPI, jadwal, gaji, pengaturan |
| **Mitra** (portal mitra) | Melihat laporan pekerjaan untuknya (dengan jenis pekerjaan), tagihan, upload bukti bayar, mengajukan aduan |

### Arsitektur: web ini klien dari dua API

```mermaid
flowchart LR
    B[Browser] -->|session cookie| APP[Web Teknisi<br/>Laravel 10]
    APP --> DB[(MySQL lokal<br/>teknisi_by_claude)]
    APP --> FS[(storage/app/public<br/>foto, nota, bukti)]
    APP -->|"ApiResponse (Bearer api_token)<br/>BACA + TULIS"| GD[(Web Gudang<br/>APP_URL_API)]
    APP -->|"BillingClient (X-API-Key)<br/>HANYA BACA"| BL[(Web Billing<br/>BILLING_API_URL/api/v1)]
    GD --> TG[Telegram Bot]
    CRON[cron: schedule:run] --> APP
```

| Sistem | Isinya | Dipakai untuk | Pintu di kode |
|---|---|---|---|
| **Gudang** (`APP_URL_API`) | User (login, role asli, id_telegram), customer/mitra, barang & stok, penjualan/pembelian barang, kirim Telegram | Login, nama teknisi, barang keluar/kembali, kirim notifikasi | `app/Helpers/helpers.php` (`ApiResponse`, `BarangHelper`, `sendMessage*`), `UserApi`, `UserMirror` |
| **Billing** (`services.billing.url` + `/api/v1`) | Pelanggan internet, layanan & paket, desa, rating pelanggan, router MikroTik, status PPPoE offline | Tiket, work order, pelanggan billing, pemantau gangguan | `app/Services/Billing/BillingClient.php` (gagal → `BillingTidakTersedia`, halaman tetap jalan) |
| **DB lokal** | Semua data operasional web ini (laporan, tagihan, WO, KPI, jadwal, dll.) | — | `app/Models/*` |

- Tabel `users` lokal adalah **cermin** user Gudang (`UserMirror::sync` saat login), dipakai untuk join/daftar nama. Sumber kebenaran tetap Gudang.
  - **Akun mitra belum pernah login (Des 2026, butuh Gudang v1.9.2):** `UserMirror::syncMitra($token)` mengambil `GET /api/get-user-mitra` (semua akun role `mitra`) dengan token admin yang sedang membuka halaman, lalu `sync` tiap akun ke mirror (`last_login_at` tetap kosong). Dipanggil dari `BookingMitraController@daftarMitra` (booking atas nama mitra: mitra & pelanggannya) dan `PeranController@index` (halaman Role). Sekali per 5 menit (cache `user-mirror:mitra`, ditandai sebelum memanggil Gudang). Gudang lama (404) / mati / token ditolak = diam, daftar dari mirror seperti dulu. Hanya akun ber-role `mitra` yang disalin. Test: `MitraBelumLoginTest`.
- **Aturan di sisi Gudang sejak Gudang v1.7 (Des 2026)**, tanpa perubahan kode di web ini (rincian: `gudang-by-claude/docs/CHANGES_v1.7.md` §C):
  - Token akun Gudang berstatus selain `aktif` ditolak **401** `Akun tidak aktif.` di semua endpoint (kecuali `/api/auth/logout`). Akun yang dinonaktifkan saat sedang login langsung tidak bisa mengubah data Gudang, sebelum `TolakAkunNonaktif` memutus sesinya.
  - Akun ber-role **`mitra` di Gudang** ditolak **403** di `penjualan`, `pembelian`, `penjualan-destroy`, `pembelian-destroy`. Portal mitra tidak memakainya. **Jangan beri role berportal admin kepada akun yang di Gudang ber-role `mitra`**: Accept/Cancel laporannya akan gagal.
  - `POST /api/penjualan` & `/api/pembelian` dicatat **sekali per `laporan_id`**: Accept yang terkirim ulang dengan barang sama dibalas sukses tanpa memotong stok lagi; barang berbeda dibalas 409 (pesannya tampil seperti error stok). Cancel tetap menghapus dulu, jadi Accept ulang setelah Cancel tercatat baru.
  - **Kondisi barang (Gudang v1.8)**, saklar `.env` `GUDANG_KONDISI_BARANG` (`config('api.kondisi_barang')`, default `false` = perilaku lama). Bila aktif (keputusan owner 13 Des 2026):
    - **Barang kembali** punya pilihan kondisi `second` (**bawaan**: barang kembali biasa masuk Gudang sebagai stok second), `rusak` (barang rusak dari perbaikan, masuk `stok_rusak`, tidak menambah stok jual) dan `normal` ("Baru, belum terpakai"). Urutan/label: `KehadiranLaporan::KONDISI_KEMBALI`.
    - **Barang keluar** bisa diambil dari stok second: daftar `GET /api/get-barang-second` (`KehadiranLaporan::barangSecond`, cache 60 detik satu kunci untuk semua user karena throttle Gudang; gagal/429 = daftar kosong, form tetap jalan) tampil sebagai optgroup "Barang second" dengan nilai `second:ID`, dipecah JS `daftarBarang` (form laporan) atau `GabungLaporanController::barang` (form gabung) menjadi id + `kondisi: second`.
    - Kondisi disimpan di JSON `barang`/`barang_kembali` (`kondisi`, hanya bila bukan normal; `KehadiranLaporan::barangDariForm`) dan dikirim ke Gudang saat Accept lewat `barangUntukGudang`. Stok second dicek Gudang (400 bila kurang), bukan `cekStok`. Laporan lama tanpa `kondisi` tetap terkirim normal. Form gabung laporan ikut mendukung (barang kembali dengan select kondisi, barang keluar second). Tes: `KondisiBarangGudangTest`. Nyalakan saklar hanya setelah Gudang v1.8 terpasang. Detail: `gudang-by-claude/docs/CHANGES_v1.8.md`.
  - Token yang tidak dipakai > 60 hari dihapus Gudang (`token:prune-idle`); sesi web ini berakhir jauh sebelum itu.
  - **Customer arsip (Des 2026):** `/api/get-customer` tetap mengembalikan semua customer, ditambah field `status` (`aktif`/`arsip`). Di web ini select customer (form laporan kerja, filter mitra daftar laporan admin, tambah biaya, booking mitra admin & portal mitra) menyaring `arsip` lewat helper `pelangganDipilih($c, $terpilih)`; nilai yang sedang terpilih tetap tampil. Untuk tampilan riwayat/nama jangan disaring. Customer yang sudah dipakai di sini tidak bisa dihapus permanen di Gudang (Gudang membaca tabel `laporan_kerja`, `penagihan`, `pembayaran`, `biaya`, `booking_mitra`).
- **Billing tidak pernah ditulis** oleh web ini. Folder `billing - by Claude` hanya dibaca.
- `.env` penting: `APP_URL_API`, `BILLING_API_URL`, `BILLING_API_KEY`, `DB_*`, `SESSION_IDLE_TIMEOUT` (opsional), `FSM_*` (opsional, lihat `config/fsm.php`), `GUDANG_KONDISI_BARANG` (opsional, default `false`). Jangan pernah menyalin isi `.env` ke repo.

---

## 2. Struktur kode

```
app/
├── Console/
│   ├── Kernel.php                     ← jadwal: fsm:pantau-jaringan (5 mnt), fsm:ingat-jadwal (15 mnt)
│   └── Commands/                      ← PantauJaringanCommand, IngatJadwalCommand
├── Helpers/helpers.php                ← fungsi global: ApiResponse, BarangHelper, formatRupiah, sendMessage, getTeknisi, getInv, ...
├── Http/
│   ├── Controllers/                   ← ±40 controller (daftar per modul di §6–§14); backup/ = salinan lama, TIDAK di-route
│   └── Middleware/                    ← AuthWithToken (auth.api), PortalMiddleware (portal), IzinMiddleware (izin),
│                                         RoleMiddleware (role), IdleTimeout + TolakAkunNonaktif (global web)
├── Jobs/SendTelegramNotification.php  ← kirim Telegram lewat Gudang
├── Models/                            ← model Eloquent (UserApi = pembungkus API, bukan tabel)
└── Services/                          ← LOGIKA BISNIS ADA DI SINI (controller tipis)
    ├── AlurWorkOrder, PrioritasWorkOrder          (work order)
    ├── PantauJaringan                             (gangguan jaringan)
    ├── KalkulatorTagihan, PengaturanTagihan       (tagihan)
    ├── KehadiranLaporan, KendaraanLaporan         (laporan tim, kendaraan per orang)
    ├── KantorLaporan, KlaimKendaraan              (kantor keberangkatan & jarak per kantor, klaim kendaraan pribadi)
    ├── PicMagang, JadwalKantor                    (PIC magang per kantor: absensi & jadwal anak magang, ambil alih / minta izin antar kantor)
    ├── JadwalKerja, RosterJadwal                  (jadwal kerja)
    ├── Kpi/{HitungKpi, HitungKpiOperator, SkemaKpi, PengaturanKpi, JamKantor}
    ├── HakAkses, Audit, NotifikasiService, KomentarReimburse, UserMirror
    └── Billing/{BillingClient, BillingTidakTersedia}
config/fsm.php        ← ambang prioritas WO (rating tinggi, massal, urgen, tiket massal)
config/services.php   ← billing.url / billing.key
routes/web.php        ← SEMUA route (api.php tidak dipakai)
resources/views/
├── layouts/app_sneat_admin.blade.php   ← sidebar admin (menu per izin, §5)
├── layouts/app_sneat*.blade.php        ← layout teknisi & mitra
├── admin/ teknisi/ mitra/ kendaraan/ laporan/ auth/
└── assets/js/main_js.blade.php         ← JS global (pesan sukses hilang sendiri; error & peringatan tetap = class alert-tetap; format rupiah, select2)
public/js/sesi-idle.js                  ← ping aktivitas untuk idle logout
public/js/login-segar.js                ← token CSRF baru tepat sebelum form login dikirim
docs/                                    ← dokumen ini, RANCANGAN-FSM.md, USULAN-REVISI-TAGIHAN.md
```

**Pola yang dipakai di seluruh kode (ikuti saat menambah fitur):**

- Logika di `Services` sebagai *static method*, controller hanya validasi + panggil service + redirect.
- Tiap service yang membaca tabel baru punya pengecekan "tabel sudah dimigrasi?" (`tersedia()`, `Schema::hasTable`) dan `try/catch` → web lama tetap jalan bila migrasi belum dijalankan.
- Pengaturan disimpan di tabel `pengaturan` (kunci-nilai) dengan **default di kode** (`DEFAULTS`), jadi tabel kosong = perilaku lama.
- Aksi penting dicatat `Audit::catat(...)`; gagal mencatat tidak menggagalkan aksi.
- Notifikasi Telegram selalu di dalam `try/catch` dan dicatat ke log bila gagal.

---

## 3. Login, portal, role & izin

### 3.1 Login

```mermaid
sequenceDiagram
    participant U as User
    participant L as LoginController
    participant G as API Gudang
    participant H as HakAkses
    U->>L: POST /login
    L->>G: POST /api/login
    G-->>L: token + user {id, name, role, status, id_telegram}
    L->>L: UserMirror::sync (cermin ke tabel users)
    L->>L: session: api_token, user_id, user_name, user_role, ...
    L->>H: role efektif = peran_user (lokal) ?? role Gudang
    H-->>U: redirect ke halamanAwal(role) sesuai portal
```

- **Logout mencabut token Gudang (Beta 1.9.9.20):** `LoginController::clearSession` (logout manual, idle, akun nonaktif, token ditolak, role tanpa akses) memanggil `POST /api/auth/logout` dengan token sesi, batas 2 detik koneksi + 3 detik respons, gagal diabaikan (`rescue`). Dulu setiap login membuat token Gudang baru yang berlaku selamanya. Gudang mati tidak menahan logout.

- **Halaman awal admin (C6, Beta 1.9.8):** bila saklar `beranda_kerja_awal` = `1` (bawaan, keputusan K-4), semua role berportal admin yang punya minimal satu izin (dan superadmin) masuk ke **Beranda Kerja** (`/beranda-kerja`). Saklar `0` = urutan lama (`dashboard` → `admin.index`, `laporan.approve` → antrean, dst.). `halamanAwal` juga dipakai `IzinMiddleware` & `PortalMiddleware` sebagai tujuan pengalihan.

- **Akun nonaktif (Beta 1.9.8.6):** status dari Gudang ≠ `aktif` → login ditolak **sebelum** sesi diisi, kembali ke `/login` dengan pesan `LoginController::PESAN_NONAKTIF`; status mirror lokal ikut diperbarui. (Dulu sesi sudah terisi lalu hanya tampil halaman error, sehingga akun nonaktif tetap bisa membuka halaman lain.)
  - Sesi yang sedang berjalan dihentikan middleware global `TolakAkunNonaktif` bila `users.status` lokal ≠ `aktif` (JSON → 401). Status kosong / user belum ada di mirror = tidak diblokir (perilaku lama). Mirror diperbarui setiap data user diambil dari Gudang (`UserApi`, login).
  - **Sinkron status (Beta 1.9.8.8):** API Gudang butuh token login, jadi tidak bisa dari scheduler. `TolakAkunNonaktif` memanggil `UserMirror::segarkanStatus` paling lama tiap 5 menit **setelah respons terkirim** (`app()->terminating`), memakai token user yang sedang login: semua user di mirror diambil ulang dari `GET /api/get-user/{id}`. Halaman Role menyegarkan sendiri bila > 1 menit. Gudang mati / token ditolak = berhenti, mirror tetap.
  - **Pilihan & inputan (Beta 1.9.8.8):** scope `User::aktif()` (status `aktif` / kosong) dipakai di semua pilihan user: halaman Role (nonaktif disembunyikan, tautan "Tampilkan"; role tidak bisa diubah), Jadwal Shift (daftar jadwal tetap, kalender, pilihan pengguna, ekspor/impor CSV; `pola`, `simpanTanggal`, `pilih`, `batch` menolak lewat `User::ruleAktif()`), skema KPI, pelanggar aduan mitra, penugasan WO. **Tidak** disaring: log/audit, riwayat (isian per tanggal, pengajuan, laporan, KPI lama), filter riwayat, dan nama di data lama.
  - **Notifikasi:** semua Telegram lewat `SendTelegramNotification`; saat job dijalankan, chat milik akun nonaktif dilewati (`penerimaNonaktif`), kecuali chat itu juga dipakai akun aktif / tidak dikenal (grup). `sendMessageAdmin` / `sendPhotoAdmin` melewati admin Gudang berstatus nonaktif; cadangan admin lokal (`PrioritasWorkOrder::kirimKeAdmin`) hanya admin aktif. Notifikasi di dalam web hanya terlihat setelah login, jadi ikut tertutup.
- **Role efektif** = role yang diatur superadmin di menu *Role & Akses* (tabel `peran_user`); bila tidak ada, role dari Gudang. Role di Gudang tidak pernah diubah.
- `HakAkses::segarkanSesi()` dipanggil di middleware, jadi perubahan role langsung berlaku tanpa login ulang.

### 3.2 Middleware

| Alias | Kelas | Fungsi |
|---|---|---|
| `auth.api` | `AuthWithToken` | Wajib punya `api_token` di session, selain itu ke `/login` |
| `portal:admin\|teknisi\|mitra` | `PortalMiddleware` | Portal role efektif harus cocok (boleh beberapa: `portal:admin,teknisi` untuk `/nms`); jika tidak, diarahkan ke halaman awalnya |
| `izin:a,b` | `IzinMiddleware` | Lolos bila role punya **salah satu** izin (superadmin selalu lolos) |
| `role:superadmin` | `RoleMiddleware` | Khusus menu Role & Akses |
| (global web) | `TolakAkunNonaktif` | Sesi akun yang kini nonaktif (mirror `users.status` ≠ `aktif`) dihentikan, kembali ke login |
| (global web) | `IdleTimeout` | Logout otomatis setelah `session.idle_timeout` menit (default 10) tanpa aktivitas; aktivitas dilaporkan `POST /sesi/ping` dari `public/js/sesi-idle.js`; request polling dengan header `X-Idle-Ignore` tidak dihitung. NMS memakai aturan yang sama (segar otomatis tidak dihitung aktivitas); tombol *Jeda logout otomatis* di sidebar NMS menahan sesi selama tab itu terlihat, per tab (`sessionStorage`), bawaan mati |
| (galat 419) | `Services/FormKedaluwarsa` (dipasang di `Exceptions/Handler`) | Form dengan token CSRF lama dialihkan, bukan halaman "Page Expired": tamu ke login, yang masih login kembali ke form dengan isian. AJAX/fetch tetap 419. Form login mengambil token baru saat dikirim (`public/js/login-segar.js`). `POST /logout` dikecualikan dari CSRF, karena tiap tab mengirimnya sendiri saat logout otomatis |

### 3.3 Role bawaan & izin (`app/Services/HakAkses.php`)

Role bisa ditambah/diubah superadmin (tabel `peran`); `HakAkses::BAWAAN` dipakai sebagai seed & fallback bila tabel belum ada.

| Role | Portal | Izin bawaan |
|---|---|---|
| superadmin, owner | admin | `*` (semua) |
| admin | admin | laporan.lihat, laporan.approve, laporan.opsi_tagihan, tagihan.ubah, dashboard, penagihan, pembayaran, biaya, reimburse, kendaraan, hari_libur, shift |
| gm | admin | dashboard, laporan.lihat, penagihan, pembayaran, biaya, reimburse, pelanggan.lihat, audit.lihat |
| kepala_teknisi | admin | laporan.lihat, laporan.approve, work_order, tiket, pelanggan.lihat, jenis_pekerjaan, kendaraan, shift |
| operator | admin | laporan.lihat, laporan.approve, tiket, pelanggan.lihat |
| petugas_qc | admin | laporan.lihat, pelanggan.lihat |
| staff, magang | teknisi | — (boleh ditambah izin NMS, lihat di bawah) |
| mitra | mitra | — |

> Isi di DB lokal/production bisa berbeda dari tabel di atas karena sudah diubah lewat menu Role & Akses. Cek menu itu untuk kondisi sebenarnya.

**Daftar izin** (`HakAkses::IZIN`): `laporan.lihat`, `laporan.approve`, `laporan.opsi_tagihan`, `tagihan.ubah`, `dashboard`, `penagihan`, `pembayaran`, `biaya`, `reimburse`, `work_order`, `tiket`, `pelanggan.lihat`, `jenis_pekerjaan`, `audit.lihat`, `kendaraan`, `hari_libur`, `shift`, `gaji`, `pengaturan_tagihan`.

**Izin untuk role teknisi (Des 2026):** role berportal teknisi tetap masuk portal teknisi, tetapi boleh diberi izin di `HakAkses::IZIN_PORTAL_TEKNISI` (`nms.lihat`, `nms.kelola`, `nms.pelanggan.lihat`, `nms.pelanggan.kelola`). Form Role menampilkan hanya grup NMS untuk portal teknisi; izin lain dibuang saat simpan (`HakAkses::izinUntukPortal`), `*` tidak berlaku di luar portal admin. Route `/nms` memakai `portal:admin,teknisi`; menu **Monitoring Jaringan** muncul di sidebar teknisi (`layouts/app_sneat.blade.php`) bila punya salah satu izin NMS.

**Menambah izin baru:** tambahkan kode di `HakAkses::IZIN` (otomatis muncul di checklist Role & Akses) → pakai `izin:kode_baru` di route → tampilkan menu dengan `HakAkses::punya('kode_baru')` di sidebar. Role lama tidak otomatis punya izin baru (kecuali `*`), jadi beri tahu admin untuk mencentangnya, atau tambahkan ke `BAWAAN` bila memang default.

---

## 4. Peta route per portal

Semua di `routes/web.php`. Nama route dipakai di view (`route('...')`).

### 4.1 Publik & umum (`auth.api` saja)

| URL | Controller | Keterangan |
|---|---|---|
| `/`, `/login`, `/logout` | `LoginController` | |
| `/notifikasi`, `/notifikasi/baca-semua` | lonceng navbar | `NotifikasiService::ringkasan()` |
| `/notifikasi/pusat` (+`/baca-semua`), `/notifikasi/riwayat/{id}`, `/notifikasi/laporan/{laporan}`, `/notifikasi/reimburse/{id}` | `PusatNotifikasiController` | Pusat notifikasi (riwayat milik sendiri); tautan komentar → halaman laporan sesuai portal; tautan reimburse → halaman sesuai portal, atau keterangan "sudah dihapus oleh …" bila pengajuan dihapus |
| `/chat-laporan/{laporan}` (+fetch/store) | `ChatLaporanController` | Komentar laporan, akses dicek `NotifikasiService::bolehAkses` |
| `/chat-reimburse/...` | `ChatReimburseController` | Komentar reimburse |
| `/pengajuan-izin/{id}/bukti` | | Lihat bukti cuti/izin/sakit |
| `POST /sesi/ping` | | Penanda aktivitas (idle timeout) |
| `GET /profil-rekan/{user}` (throttle 60/menit) | `ProfilRekanController@show` | **Popup profil rekan (Des 2026):** klik foto/nama pengirim komentar (laporan, reimburse, work order; `public/js/chat-laporan.js` → `data-profil-rekan`) membuka `layouts/partials/profil_rekan.blade.php`. JSON data kerja saja: nama, foto, role, status, email, no HP (alamat, tanggal lahir, ID Telegram tidak). Data dari `UserApi::getUserById` (mirror bila Gudang gagal). Mitra tidak bisa melihat sesama mitra (403). Popup tampil di atas modal komentar |
| `/{admin,teknisi,mitra}/create?menu=` (account, notification, security, rekening), `POST /profil/foto`, `PUT /profil/rekening` | `*BerandaController@create/store`, `FotoProfilController`, `RekeningUserController` | **Profil (Des 2026):** semua tab memakai `profil_kepala.blade.php` (kartu foto + nama/email/role, tab dari `navbar_profile_user`). Klik foto = popup foto (`#modalFotoProfil`); Ganti foto = crop (`public/js/post_profil.js`, id elemen tetap). Tata letak sama dengan profil Gudang & Billing. Pesan sukses/error dari `layouts.partials.alerts` |

### 4.2 Portal mitra (`portal:mitra`)

| URL | Controller | Fungsi |
|---|---|---|
| `/mitra` | `MitraBerandaController` | Beranda (§5g) + profil |
| `/laporan-mitra` | `LaporanKerjaMitraController` | Laporan untuk mitra ini, filter & ringkasan per jenis pekerjaan (§8.4) |
| `/penagihan-mitra`, `/show-barang`, `/coming-soon` | `PenagihanMitraController` | Tagihan |
| `/pembayaran-mitra` | `PembayaranMitraController` | Upload bukti bayar |
| `/aduan-mitra` | `AduanMitraController@mitra*` | Ajukan & pantau aduan |

### 4.3 Portal teknisi (`portal:teknisi`)

| URL | Controller | Fungsi |
|---|---|---|
| `/teknisi` | `TeknisiBerandaController` | Beranda (§5f) + profil |
| `/laporan`, `/laporan-all`, `DELETE /delete-image/{id}` | `LaporanKerjaController` | Laporan kerja (§6) |
| `/laporan-gabung` (index/create/store) | `GabungLaporanController` | Tim susulan / pengganti bergabung ke laporan (§6.3) |
| `/tugas` (index, show, aksi, ambil, gabung, jadwal-ulang) | `TugasTeknisiController` | Work order dari sisi teknisi (§10.2) |
| `/tugas/{id}/barang` | `BarangWorkOrderController` | Teknisi mencatat barang selama WO dikerjakan (§10.8) |
| `/tugas-ajukan` (+`/pelanggan`, `/cek`) | `PengajuanWoController` | Teknisi mengajukan WO sendiri dan langsung mengerjakannya (§10.7) |
| `/kpi-saya` | `KpiSayaController` | Nilai KPI sendiri |
| `/jadwal-saya` (+ajukan, batal) | `JadwalSayaController` | Jadwal sendiri, ajukan cuti/izin/sakit |
| `/reimburse-saya` (CRUD) | `ReimburseSayaController` | Reimburse BBM kendaraan kantor (kendaraan pribadi: Klaim oleh admin, §9) |

### 4.4 Portal admin (`portal:admin` + `izin:...`)

| Grup URL | Izin | Controller |
|---|---|---|
| `/beranda-kerja` (C6) | (semua role admin; kartu disaring per izin) | `BerandaKerjaController` → `AntreanKerja` |
| `/admin` (Dashboard grafik, Des 2026) | dashboard | `AdminBerandaController@index` → `Services/DashboardAnalitik` (akun/profil: `admin.create`) |
| `/dashboard-data` (JSON chart, nama rute `dashboard.data`) | dashboard | `AdminBerandaController@data`; tiap bagian chart disaring izin lagi (lihat §5a) |
| `/laporan-admin` index/show | laporan.lihat | `LaporanKerjaAdminController` |
| `/laporan-admin` create (antrean) / update (approve) | laporan.approve | idem |
| `/laporan-admin/{laporan}/pratinjau` | laporan.opsi_tagihan | idem `pratinjau` (hitung tagihan live) |
| `POST /laporan-admin/{laporan}/klaim-kendaraan` (nama rute `laporan-admin.klaim-kendaraan`) | reimburse | idem `klaimKendaraan` (§9) |
| `/laporan-admin/{laporan}/tagihan` edit/update (nama rute `tagihan-laporan.*`) | tagihan.ubah | `TagihanLaporanController` (laporan mitra saja) |
| `/biaya-admin` | biaya | `BiayaController` |
| `/penagihan-admin`, `/tagihan-show/{id}` | penagihan | `PenagihanController` |
| `/pembayaran-admin` | pembayaran | `PembayaranController` |
| `/reimburse-admin` index/update | reimburse | `ReimburseController` |
| `/reimburse-admin/teknisi` (+ `/{user}`, `/{user}/putuskan`) | reimburse | `ReimburseTeknisiController` (klaim per teknisi) |
| `/kpi-saya-admin`, `/jadwal-saya-admin` | (portal admin) | KPI & jadwal milik admin sendiri |
| `/item-gaji`, `/gaji-staff`, `/gaji-default` (+ `/{pemilik}/kosongkan`), `/pengajuan-gaji/{id}/…`, `/kpi*`, `/kpi-skema*` | gaji | `ItemGaji`, `GajiStaff`, `GajiDetailDefault`, `PengajuanGaji`, `Kpi`, `KpiSkema` |
| `/kendaraan` | kendaraan | `KendaraanController` |
| `/periode-kerja` (+contoh, putuskan) | shift (putusan: superadmin / owner) | `PeriodeKerjaController` |
| `/hari-libur` (+cek) | hari_libur | `HariLiburController` |
| `/shift-kerja` | shift | `ShiftKerjaController` |
| `/jadwal-kerja` (pola, tanggal, hari, pilih, batch, ekspor, impor, pengajuan setujui/tolak) | shift | `JadwalKerjaController` |
| `/pengaturan-tagihan` | pengaturan_tagihan | `PengaturanTagihanController` (rumus, tarif, invoice) |
| `/cari?q=` | salah satu izin di `PencarianAdmin::IZIN` | `CariController` (JSON pencarian navbar, §5c) |
| `/pengaturan-umum` | pengaturan_tagihan | `PengaturanUmumController` (saklar tampilan admin, work order & tiket, persetujuan; dipisah dari Pengaturan Tagihan Des 2026, tabel & kunci sama) |
| `/pelanggan-billing` (index/show/cari, `/pelanggan-billing-wo-aktif`) | pelanggan.lihat (+ tiket/work_order untuk cari & wo-aktif) | `PelangganBillingController` |
| `/work-order` (resource, tugaskan, ganti-teknisi, batalkan, selesaikan, saran, tautkan-tiket, jadwal-ulang tolak, desa) | work_order | `WorkOrderController` |
| `/aduan` (index/show/proses/putuskan) | penagihan | `AduanMitraController` |
| `/gangguan` (index/periksa/tindak, pengecualian store/cabut) | tiket | `GangguanController` |
| `/tiket` (index/create/store/show, tutup/buka/tautkan), `/tiket-tutup-lewat-wo` | tiket | `TiketController` |
| `/jenis-pekerjaan` | jenis_pekerjaan | `JenisPekerjaanController` |
| `/audit-log` | audit.lihat | `AuditLogController` |
| `/peran`, `/peran-user` | `role:superadmin` | `PeranController` |

> Saat menambah route admin, **selalu** taruh di grup `portal:admin` + `izin:...` yang sesuai. Route tanpa izin = bisa dibuka semua role admin.

---

## 5. Peta menu sidebar admin

File: `resources/views/layouts/app_sneat_admin.blade.php`. Menu dan **judul grup** hanya muncul bila user punya izinnya (judul grup tampil bila minimal satu anak tampil). Badge & helper dihitung di blok `@php` paling atas, dibungkus `try/catch`. Urutan dalam grup = yang paling sering dipakai di atas (Des 2026).

| Grup | Menu (izin) |
|---|---|
| — (utama) | Beranda Kerja (semua role admin, C6) · Dashboard (dashboard) · Pesan |
| **Operasional** | Laporan Kerja + badge menunggu approval → Menunggu Approval (laporan.approve) / Riwayat Laporan (laporan.lihat) · Work Order + Booking Mitra (work_order) · Tiket Pelanggan · Gangguan Jaringan + badge (tiket) · Pelanggan Billing (pelanggan.lihat) |
| **Keuangan** | Penagihan (penagihan) · Pembayaran (pembayaran) · Aduan Mitra + badge (penagihan) · Reimburse → Klaim per Teknisi / Pengajuan / Pencairan (reimburse) · Mitra Tidak Terdaftar (penagihan) · Rekening Bank (rekening_bank) |
| **SDM & Kinerja** | Absensi + badge (absen.setujui/absen.kelola, modul siap) · Jadwal & Jam Kerja → Jadwal Kerja / Shift Kerja / Periode Kerja (shift) / Hari Libur (hari_libur) · KPI → Nilai KPI Bulanan / Catatan Disiplin + badge / Skema KPI / Pengaturan KPI (gaji) · Gaji → Gaji Staff / Item Gaji (gaji) |
| **Divisi Magang** | tidak berubah (lihat RANCANGAN magang); PIC magang & jadwal per kantor di §7.2c |
| **Master Data** | Tarif & Tagihan → Biaya Customer (biaya) / Pengaturan Tagihan (pengaturan_tagihan) · Jenis Pekerjaan · Kendaraan |
| **Sistem** | Pengaturan Umum (pengaturan_tagihan) · Role & Akses, Integrasi Finance (superadmin) · Audit Log (audit.lihat) · Status Server (sistem.status) |
| **Akun Saya** | KPI Saya (hanya bila `SkemaKpi::dinilai`) · Absen Saya · Jadwal Saya (hanya bila `JadwalKerja::punyaJadwal`) · Profil Akun |

- Kotak **Cari menu** (`layouts/partials/menu_cari.blade.php`) menyaring menu di browser saja (Enter = buka hasil pertama, Esc = kosongkan); tidak mengubah izin karena menu tanpa izin memang tidak ada di HTML. Menu aktif digulir ke layar saat halaman dibuka.
- Sidebar teknisi (`app_sneat.blade.php`): Beranda · Pesan · **Pekerjaan** (Tugas, Laporan Kerja + badge ditolak, Reimburse BBM) · **Kinerja & Jadwal** (Absen Saya, Jadwal Saya, KPI Saya; hanya bila tabel WO ada, seperti dulu) · **Akun Saya**. Sidebar mitra (`app_sneat_mitra.blade.php`): Beranda · **Kegiatan** (Monitoring Kegiatan, Booking Order Jasa) · **Keuangan** (Tagihan & Pembayaran, Aduan Kejanggalan) · **Akun Saya**. Gaya judul grup bersama: `layouts/partials/menu_gaya.blade.php`.
- Tes: `tests/Feature/SidebarMenuTest.php`.

Menambah menu: letakkan di grup yang sesuai fungsinya, bungkus `@if(HakAkses::punya('izin'))`, dan tambahkan kondisinya ke variabel penentu judul grup di blok `@php` (`$lihatOperasional`, `$lihatKeuangan`, `$lihatSdm`, `$lihatMaster`, `$lihatSistem`).

> **Dua susunan menu.** Saklar `menu_modul` (§5b) mengganti sidebar di atas dengan menu per modul. Menu baru harus diisi di **dua tempat**: `app_sneat_admin.blade.php` (sidebar lama) dan `MenuModul::definisi()`. `MenuModulTest` gagal bila keduanya berbeda.

### 5b. Menu per modul & Beranda Modul (`App\Services\MenuModul`, Des 2026)

- **Saklar:** `menu_modul` (`PengaturanTagihan::DEFAULTS` = `'0'` = tampilan lama), diatur di **Pengaturan Umum → Tampilan → "Tampilkan menu per modul"**. Berlaku untuk semua akun portal admin. Portal teknisi & mitra tidak berubah.
- **Modul:** Operasional, Keuangan, SDM (termasuk Divisi Magang), Jaringan (NMS), Sistem. Grup Master Data dibagi: jenis pekerjaan & kendaraan → Operasional, biaya customer & pengaturan tagihan → Keuangan. Dua menu berganti label: Gangguan Jaringan → **Gangguan Pelanggan**, Pelanggan Billing → **Data Pelanggan** (nama lama tetap ditemukan di pencarian). URL, nama route, dan izin sama.
- **Role dengan ≤ 8 menu** (`BATAS_SATU_SIDEBAR`; Beranda & Akun Saya tidak dihitung) tetap memakai sidebar dan halaman awal lama, misalnya operator, petugas QC, dan admin magang bawaan.
- **Beranda Modul** memakai alamat `/beranda-kerja` yang sama (view `admin/beranda_modul`): kartu modul, daftar "Perlu ditangani", dan "Sedang berjalan di teknisi" (WO berjalan, draf WO, laporan revisi; tidak dihitung sebagai menunggu). Selama modul dipakai, halaman ini selalu jadi halaman awal walau `beranda_kerja_awal` mati.
- **Modul aktif** dari nama route (`MenuModul::modulRute`, termasuk detail/tambah/ubah). Route tanpa modul (notifikasi, profil, panduan) = Beranda.
- **Tombol modul** di navbar (`layouts/partials/tombol_modul`), sidebar + pencarian semua modul (`layouts/partials/menu_modul`). NMS tetap memakai sidebarnya sendiri, ditambah tombol **Kembali ke Beranda** (di HP tampil di atas halaman).
- **Angka yang menunggu:** kartu `AntreanKerja` + badge sidebar lama (booking, absensi, catatan disiplin, magang) + router bermasalah NMS. Modul yang sedang dibuka dihitung langsung; modul lain memakai cache 60 detik per user & role, jadi angkanya bisa terlambat paling lama 1 menit. Hitungan gagal = angka dilewati; menu gagal disusun = kembali ke sidebar lama.
- Route admin baru yang memakai `izin:...` wajib punya menu/pola di `MenuModul::definisi()` (dijaga tes). Tes: `tests/Feature/MenuModulTest.php`.

### 5c. Pencarian navbar admin (`App\Services\PencarianAdmin`, Des 2026)

- Menggantikan form "Cari laporan..." di navbar **admin**. Dibuka dari kotak cari, `Ctrl+K`, atau `/`. Panah = pilih, Enter = buka, Esc = tutup. Portal teknisi & mitra tetap memakai form lama.
- **Menu** dicari di browser dari sidebar yang sudah ada di halaman (otomatis sesuai izin, tanpa permintaan ke server). **Data** lewat `GET /cari` (DB lokal, 5 hasil per kelompok): work order, tiket, laporan kerja, tagihan (termasuk nomor invoice), pembayaran, laporan per teknisi. **Pelanggan Billing** diambil terpisah lewat `pelanggan-billing.cari`, jadi Billing yang lambat tidak menahan hasil lain.
- Tiap kelompok hanya dicari bila role punya izin halaman tujuannya. Semua kata harus cocok, boleh di kolom berbeda. Nama mitra dari salinan lokal (`ApiFinance::namaPelanggan`), tidak memanggil Gudang.
- "Terakhir dibuka" disimpan di `sessionStorage` per user (hilang saat tab ditutup).
- Menambah kelompok: isi `PencarianAdmin::kelompok()` + izinnya, dan `IZIN` bila izin baru. File: `layouts/partials/cari_global`, `public/js/cari-global.js`, gaya di `public/css/app.css`. Tes: `PencarianAdminTest`.

### 5d. Tema per pengguna (`App\Services\Tema`, Des 2026)

- **Saklar:** `tema_pengguna` (`PengaturanTagihan::DEFAULTS` = `'0'`), diatur di **Pengaturan Umum → Tampilan**. Bila menyala, semua portal punya panel samping **Atur Tampilan** (tombol roda gigi di tepi kanan, atau foto profil → Tampilan; di HP hanya lewat foto profil): warna utama, mode, gaya kartu (bawaan/bergaris), menu samping gelap, menu samping lebar/ciut, bar atas (menempel/ikut bergulir/tersembunyi), lebar isi. Pilihan menu samping dan bar atas hanya ada bila `tampilan_baru` menyala. Bar tersembunyi muncul lagi saat kursor ke tepi atas layar (≥1200px). Halaman NMS, login, dan invoice tidak ikut tema.
- Disimpan di tabel `tema_pengguna` (satu baris JSON per user, `PUT /tema`), jadi ikut di semua perangkat. Pilihan bawaan = baris dihapus. Lebar/ciut menu samping tersimpan per perangkat (`localStorage.sisiCiut`).
- **Kecepatan:** `public/css/tema.css` (±21 KB terkompresi) hanya dimuat pengguna yang memilih tema. Atribut `data-tema` dkk. ditulis server di `<html>`, jadi halaman tidak berkedip.
- Warna yang terlalu muda digelapkan otomatis agar tulisan tetap terbaca (`Tema::turunan`).
- **`tema.css` dibuat otomatis**, jangan diubah langsung. Setelah mengubah `core.css`, `theme-default.css`, `app.css`, `pesan.css`, atau `resources/css/tema-tambahan.css`, jalankan `php artisan tema:css` lalu commit hasilnya (`TemaTest` gagal bila lupa).
- Gaya baru di blade: pakai `var(--bs-primary)` dan `var(--tm-kartu, #fff)`, `--tm-latar`, `--tm-garis`, `--tm-teks`, `--tm-judul`, `--tm-redup` dengan cadangan warna lama, bukan kode warna langsung.

### 5e. Tampilan baru (saklar `tampilan_baru`, Des 2026)

- **Saklar:** `PengaturanTagihan::DEFAULTS['tampilan_baru']` = `'0'`, diatur di **Pengaturan Umum → Tampilan**. Berlaku untuk semua pengguna di portal admin, teknisi, dan mitra. Mati = tampilan lama persis seperti sebelumnya. Halaman NMS, login, dan invoice tidak ikut.
- Gayanya meniru contoh Sneat Pro, tetapi **semua CSS/JS ditulis sendiri**. Jangan menyalin file dari Sneat Pro ke repo ini tanpa lisensinya.
- **CSS:** `public/css/tampilan-baru.css`. Setiap aturan berawalan `html[data-gaya=baru]` (dijaga `TampilanBaruTest`); atributnya ditulis `Tema::html()`. Warna lewat `--tm-*` dan `--tb-utama` supaya ikut tema pengguna dan mode gelap. Dimuat sebelum `tema.css`.
- **Sidebar ciut:** tombol bulat di tepi sidebar (layar ≥1200px), `public/js/tampilan-baru.js`. Tersimpan per perangkat di `localStorage.sisiCiut`; sidebar melebar sementara saat disorot.
- **Navbar:** menempel di atas; ikon mode terang/gelap (hanya bila `tema_pengguna` menyala) dan **Pintasan** untuk admin (`layouts/partials/pintasan`, isi menurut izin).
- **Dashboard:** `admin/dashboard.blade.php` memakai `BARU` untuk gaya grafik, garis kecil di kartu, dan daftar kinerja. Datanya sama, tidak ada query tambahan. ApexCharts yang dipakai versi 3.28: ujung batang membulat lewat `startingShape`/`endingShape`, bukan `borderRadiusApplication`.

### 5e. Periode kerja (`App\Services\PeriodeKerja`, `/periode-kerja`, izin `shift`)

- Tanggal mulai periode dashboard admin & teknisi bisa diatur per bulan berlaku. Admin mengajukan, **superadmin / owner** menyetujui (perubahan mereka langsung berlaku); satu pengajuan pada satu waktu, semua masuk audit log. Tabel `periode_kerja`, model `AturanPeriode`.
- Belum ada aturan yang disetujui = periode lama: dashboard admin 27–26, dashboard teknisi 29–28. Periode sebelum bulan berlaku tidak berubah.
- Awal periode = sehari setelah akhir periode sebelumnya (tanpa celah saat peralihan); periode peralihan harus 10–50 hari.
- Nama bulan: mulai tanggal 1–15 = bulan dimulainya, 16–31 = bulan berakhirnya.
- **Tidak** memengaruhi tagihan, gaji, KPI, dan absensi. Kode baru yang butuh periode kerja wajib lewat `PeriodeKerja::rentang` / `memuat`.
- Tes: `tests/Feature/PeriodeKerjaTest.php`.

### 5f. Beranda teknisi (`/teknisi`, `App\Services\BerandaTeknisi`)

- Isi: shift hari ini + sisa waktu + tombol absen, aksi cepat, yang perlu ditindaklanjuti (laporan ditolak / draft, jam rekan, tugas lewat jadwal, reimburse ditolak), tugas, kinerja per periode, jadwal 7 hari, KPI terakhir, reimburse belum cair, laporan terakhir.
- Hanya membaca DB lokal, tanpa tabel baru. Tiap bagian lewat `BerandaTeknisi::aman()`: gagal = bagian itu kosong, halaman tetap terbuka.
- Grafik jam per hari dibuat dari HTML/CSS (tanpa ApexCharts, ringan di HP). Ganti periode mengambil halaman yang sama lalu menukar `#btPeriode`.
- Tes: `tests/Feature/BerandaTeknisiTest.php`.

### 5g. Beranda mitra (`/mitra`, `App\Services\BerandaMitra`)

- Isi: sisa yang harus dibayar + tombol Bayar (tepat satu tagihan = langsung ke halaman bayarnya), pembayaran yang masih dicek, saldo (bila saklar `saldo_mitra` menyala), aksi cepat, kabar 7 hari (pembayaran dibatalkan, booking ditolak, aduan), tagihan terbuka + jumlah pekerjaan yang belum ditagih, order berjalan, pekerjaan selesai.
- **Nominal di beranda hanya yang perlu dibayar** (permintaan owner, Des 2026): jangan menampilkan total atau grafik pengeluaran di beranda. Rekap per bulan ada di Tagihan Saya (`mitra/rekap_bulanan`, tertutup sampai dibuka, mengikuti pilihan tahun).
- Rumus tagihan sama dengan Tagihan Saya (`Penagihan::totalNominal` / `totalDibayar`). Biaya pekerjaan yang belum ditagih dan barangnya dilihat di Tagihan Mendatang.
- Hanya pelanggan milik mitra (`PelangganMitra::untuk`, satu panggilan Gudang seperti sebelumnya); data lain dari DB lokal, tanpa tabel dan route baru. Bagian yang gagal dimuat dikosongkan, halaman tetap terbuka.
- Tes: `tests/Feature/BerandaMitraTest.php`.

### 5a. Dashboard admin (`/admin`, Des 2026)

- **Periode:** periode kerja (bawaan; 27–26 bila belum diatur, lihat §5e; `?bulan=&tahun=` lama tetap berlaku), Minggu ini, Bulan ini, 3 bulan terakhir, Tahun ini, Rentang tanggal (maks. 400 hari). Pembanding = periode sebelumnya sepanjang yang sudah berjalan (mis. 1–16 Des vs 1–16 Nov). Filter `report` (jenis laporan, termasuk `mitra:<jenis>`) tetap ada.
- **Bagian & izin** (`DashboardAnalitik::BAGIAN`): laporan & kinerja teknisi (dashboard) · status work order (work_order) · gangguan (tiket) · tagihan dibayar vs belum + sisa piutang (penagihan) · pembayaran masuk (pembayaran) · reimburse (reimburse) · kehadiran (absen.setujui/absen.kelola, hanya bila absensi **aktif**).
- **Data:** hanya DB lokal; nama teknisi dari mirror `users` (tidak memanggil Gudang). Cache 2 menit per periode+bagian+role (`dashboard:v1:*`), tombol *Muat ulang* = `?segar=1`. Tiap bagian `try/catch` + `Log::info`.
- **Klik chart** → halaman detail: laporan (`/laporan-admin?dari=&sampai=&jenis=&teknisi=` — parameter baru, tanpa parameter = perilaku lama), WO per status, gangguan, penagihan, pembayaran, reimburse per status, absensi.
- Tes: `tests/Feature/DashboardAdminTest.php`.

---

## 6. Laporan kerja (teknisi)

**File kunci:** `LaporanKerjaController`, `GabungLaporanController`, `Services/KehadiranLaporan`, `Services/KendaraanLaporan`, `Models/LaporanKerja`, view `teknisi/laporan*`.
**Tabel:** `laporan_kerja`, `teknisi` (tag rekan, `helper` bool), `galeri` (foto), `laporan_kehadiran` (jam per orang), `laporan_kendaraan`, `chat_laporan`.

### 6.1 Status laporan

```mermaid
stateDiagram-v2
    [*] --> draft: simpan draft
    [*] --> pending: kirim
    draft --> pending: edit & kirim
    pending --> selesai: admin Accept (tagihan + barang ke Gudang)
    pending --> reject: admin Reject (Telegram ke teknisi)
    reject --> pending: perbaiki & kirim
    selesai --> pending: admin Cancel (hapus tagihan & transaksi Gudang; tidak bisa bila sudah masuk penagihan)
```

- Teknisi hanya bisa edit/hapus saat `draft` atau `reject`. Rekan yang di-tag (bukan pembuat) hanya boleh menyimpan sebagai `draft`.
- **Hak akses portal teknisi (C1, K-7):** detail, form edit, simpan, dan hapus foto hanya untuk **pembuat** atau **rekan yang di-tag / gabung** (`LaporanKerjaController::terlibat`). Hapus laporan hanya pembuat. Pengecualian keputusan owner: laporan berstatus **`selesai`** seluruh tim tetap bisa dilihat (hanya baca) lewat menu **History** (`/laporan-all`).
- `LaporanKerja::MAKS_HARI = 7`: batas lama laporan (tanggal selesai) dihitung dari tanggal kegiatan; lewat tengah malam didukung (`tanggal_selesai`, `tentukanTanggalSelesai`).
- Warna status: `LaporanKerja::WARNA_STATUS`.
- Status **`ditutup`** (final): WO ajuan asal laporan ini ditolak admin (§10.7). Tidak bisa diubah, dikirim, dihapus, atau di-Accept; stok tidak dipotong.

### 6.2 Membuat laporan (`LaporanKerjaController@create/store/update`)

> Bila saklar `laporan_wajib_wo` menyala, `create`/`store` tanpa WO dialihkan ke **Ajukan WO** (§10.7).

1. `create` mengambil dari Gudang: barang, barang kembali, customer, daftar teknisi/helper; dari DB: kendaraan.
2. `store`:
   - `jenis_kegiatan = mitra` → `customer_id` wajib dan **`jenis_pekerjaan_mitra` wajib** (`perbaikan | pemasangan | migrasi | pemutusan`, `LaporanKerja::JENIS_MITRA`). Kolom nullable: laporan lama tetap `null` dan tampil "Belum diisi".
   - `barang` / `barang_kembali` disimpan sebagai JSON `[{id, jumlah, user_id?}]` — **belum** mengurangi stok; stok baru dipotong saat admin Accept.
   - Foto ke `storage/app/public/dokumentasi_foto` + tabel `galeri`.
   - Kegiatan `mitra` tidak memakai barang kembali: bagian form disembunyikan, dan baris barang kembali yang tertinggal dari pilihan kegiatan sebelumnya **diabaikan server** (`store`/`update`, juga form gabung untuk laporan mitra), dengan peringatan di form. Dulu baris itu ikut tersimpan dan terkirim ke Gudang (`pembelian`) saat Accept.
   - Tag rekan → tabel `teknisi`. Rekan dengan jam berbeda dicentang "Beda jam" → baris `laporan_kehadiran` (`KehadiranLaporan::simpanDariForm`).
   - Kendaraan per orang (`KendaraanLaporan::simpanDariForm`, §9): wajib untuk kegiatan mitra, boleh kosong untuk kegiatan lain. Kantor tiap orang dicatat saat laporan disimpan (§7.2b).
3. `index` menampilkan laporan milik user atau yang men-tag user, urutan `reject → draft → pending → selesai`.

### 6.3 Laporan tim: jam per orang, tim susulan, serah terima (RANCANGAN §12)

Masalah yang diselesaikan: tim susulan yang di-tag ikut "mulai" dari jam tim pertama, dan bila tiap tim membuat laporan sendiri, barang bisa dikeluarkan dua kali.

Aturan (`KehadiranLaporan`):
- **Satu pekerjaan = satu laporan**; jam dicatat **per orang** di `laporan_kehadiran`. Orang tanpa baris = ikut jam laporan (laporan lama tidak berubah).
- **Gabung** (`/laporan-gabung`): teknisi yang datang belakangan memilih laporan terbuka (status `draft/pending/reject`, maks `HARI_GABUNG = 3` hari) lalu mengisi jam mulai/selesai sendiri + rekan + kendaraan.
- **Serah terima**: tim pertama yang pulang lebih dulu cukup diisi jam selesainya; tim pengganti gabung dengan alasan serah terima. Jam laporan = mulai paling awal s/d selesai paling akhir (`terapkanRentang`).
- **Barang per orang**: tiap baris barang boleh membawa `user_id` (dikeluarkan oleh). Stok dicek terhadap pemiliknya (`cekStok`), ke Gudang dikirim per pemilik (`barangUntukGudang`).
- Tagihan & KPI memakai jam masing-masing (`jamUntuk`, `LaporanKerja::terapkanJamUntuk`).
- Garis waktu siapa datang/pulang tampil di detail laporan (`garisWaktu`).
- **Laporan utama hanya bisa diubah PIC** (keputusan owner 26 Des 2026). Rekan yang di-tag mendapat tombol **Jam & barang saya** (`/laporan-jam-saya/{laporan}`): jam, tunda, dan barang miliknya, juga tanpa dicentang PIC, selama laporan belum Accept. `laporan.edit` milik orang lain dialihkan ke sana, `update` & hapus foto ditolak. Alasan pulang lebih awal hanya tampil dan tersimpan bila pulangnya sebelum PIC. Pilihan "sama dengan PIC" = kembali mengikuti jam & tunda PIC (`KehadiranLaporan::ikutPic`).
- **Rekap jam bersih per orang** (`KehadiranLaporan::rekapJam` / `garisWaktu`): kolom Jam Kerja Riwayat Laporan, kartu approval, halaman & modal detail (admin dan teknisi). Detail & approval juga menulis jam lembur (`ShiftOrang::lembur`: batas sama dengan tagihan, dikurangi tunda, belum dibulatkan). Tidak dikirim ke portal mitra. Nama pencatat barang (`namaiBarang`) dicocokkan dari JSON barang laporan karena Gudang tidak menyimpan nama orangnya.
- Popup barang keluar/kembali satu partial `teknisi/partials/modal_barang.blade.php` untuk form PIC, Gabung, dan Jam & barang saya.
- Total jam dashboard admin (`DashboardAnalitik::jamPerOrang`) dan teknisi: hanya laporan selesai, jam masing-masing orang dikurangi tundanya, durasi dari tanggal + jam (kegiatan > 24 jam terhitung penuh). Lembur di dashboard teknisi memakai `ShiftOrang::lembur` (jadwal shift orang itu), sama dengan detail laporan.
- Jam yang diisi rekan (`sendiri`) **tidak mengubah jam laporan**; hanya tim Gabung yang melebarkannya (`TIDAK_MELEBARKAN`).
- Form PIC yang terlanjur terbuka tidak menimpa isian baru rekan: jam lewat `jam_orang[uid][tahu]`, barang lewat `barang_rekan_versi`.
- **Rekan mengisi jamnya sendiri** (keputusan owner 26 Des 2026): PIC hanya mencentang **Beda jam**. Baris rekan dibuat dengan `sumber = menunggu` (jam sementara = jam laporan), rekan dikabari Telegram, lalu mengisi di `/laporan-jam-saya/{laporan}` (`JamSayaController`, `sumber = sendiri`). Selama masih ada yang `menunggu`, **Post ditahan sebagai draft** (`LaporanKerjaController::tahanPost`). Melepas centang = rekan kembali ikut jam laporan (jalan keluar bila rekan tidak bisa mengisi). Jam PIC sendiri tetap diisi di form laporan.

### 6.4 Waktu tunda / break (`JedaLaporan`, keputusan owner 26 Des 2026)

Jam kerja = mulai s/d selesai **dikurangi waktu tunda**, bisa beberapa kali per laporan. Tabel `laporan_jeda`; laporan tanpa baris dihitung persis seperti sebelumnya.

- `user_id = null` = tunda PIC (diisi di form laporan). Rekan yang tidak mengisi jamnya sendiri mengikuti jam **dan** tunda PIC. Orang dengan jam `sendiri` / `gabung` **hanya** memakai tundanya sendiri.
- Dipotong di tempatnya: di jam normal mengurangi jam normal, di jam lembur mengurangi lembur, **sebelum** dibulatkan ke atas per jam. Tumpang tindih dihitung sekali; tunda di luar jam hadir seseorang tidak memotongnya.
- Dipakai kedua mesin tagihan, statistik beranda teknisi, dashboard admin, dan rekap jam mitra (`LaporanKerja::durasiBersihDetik`). Transport & perjalanan tidak berubah.
- Isian di luar jam kerja, tidak lengkap, atau menghabiskan seluruh jam kerja ditolak (`bacaForm`). Portal mitra melihat jam dan alasan tunda, tanpa nama orang dan catatan.

### 6.5 Form laporan ringkas (HP)

- Isian yang jarang dipakai baru muncul bila perlu: **Tambah rekan** membuka pilihan Teknisi & Helper (langsung terbuka bila sudah ada yang di-tag), **Jam per orang** hanya tampil bila ada rekan, tanggal selesai muncul bila beda hari atau lewat "Selesai beda hari?".
- Lokasi WO otomatis (form admin, form Ajukan WO, dan ubah WO): `partials/lokasi_wo` + `LokasiOtomatis` di `public/js/pilih-fsm.js` menampilkan alamat pelanggan pertama / desa / mitra tanpa akun; tombol **Ubah** membuka kolom ketik. Selama tidak diubah, `alamat` tidak dikirim dan `work_order.alamat` tetap `null`, jadi `WorkOrder::alamatTampil()` membaca snapshot pelanggan. Mitra dari Gudang tidak punya alamat di API: diketik.
- Laporan dari work order: alamat mengikuti WO (`WorkOrder::alamatLaporan`, dibaca ulang saat simpan selama `alamat_ikut_wo=1`). Tombol **Ubah** membuka kolom ketik. WO tanpa alamat atau laporan tanpa WO: teknisi mengisi sendiri.

### 6.6 Simpan isian otomatis di HP (`IsianLaporan`, `public/js/simpan-isian.js`, Des 2026)

- **Saklar:** `simpan_isian_laporan` (`PengaturanTagihan::DEFAULTS` = `'0'` = form seperti dulu), di **Pengaturan Umum → Form laporan teknisi**. Tanpa tabel dan route baru.
- Isian form (termasuk barang, rekan, kendaraan, tunda) disalin ke `localStorage` HP per akun dan per form (`baru` / `wo-ID` / `laporan-ID`), umur 3 hari. **Foto tidak ikut**; teknisi diberi tahu berapa foto yang perlu dipilih ulang.
- Dipulihkan langsung bila server menolak kiriman atau membuka laporan/WO yang sama. Laporan baru, atau laporan yang sudah berubah di server, bertanya dulu. Daftar laporan menampilkan isian yang belum terkirim.
- Form mengirim `isian_id`. Setelah laporan tersimpan, server mencatatnya di cache (`IsianLaporan::tandaiBeres`), lalu halaman berikutnya menghapus salinan itu. Ini mencegah laporan ganda bila balasan server tidak sampai ke HP.
- Barang milik rekan dan "Beda jam" rekan yang sudah mengisi jamnya tidak ikut dipulihkan: data di halaman selalu lebih baru.
- Post laporan mitra: jenis pekerjaan, nama mitra tidak terdaftar, dan kendaraan dicek di HP sebelum dikirim. Validasi server tetap berlaku.
- Skrip memakai id dan nama field form (`modal_barang`, `modal_laporan_kerja`, `input_jeda`, `jam_per_orang`, `kendaraan_per_orang`): bila diubah, sesuaikan juga. Tes: `SimpanIsianLaporanTest` (sisi server); pemulihan diuji di browser.

---

## 7. Approval laporan & mesin tagihan

**File kunci:** `LaporanKerjaAdminController` (`create` = antrean, `update` = Accept/Reject/Cancel, `pratinjau`), `Services/KalkulatorTagihan`, `Services/PengaturanTagihan`, `Services/KendaraanLaporan`, `TagihanLaporanController`, `PengaturanTagihanController`, `BiayaController`.
**Tabel:** `tagihan`, `biaya` (tarif per mitra), `pengaturan` (kunci `tagihan_*`, dll.), `hari_libur`, `shift_kerja`, `item_gaji`, `gaji_detail_default`.

### 7.1 Alur Accept

```mermaid
flowchart TD
    A[Admin buka antrean pending] --> B[Opsi tagihan:<br/>diskon, transport, koreksi kendaraan<br/>jam normal per orang dari Jadwal Kerja]
    B --> P[Pratinjau live<br/>izin laporan.opsi_tagihan]
    B --> C{Accept}
    C --> D{PengaturanTagihan::mesinBaruAktif?}
    D -- ya --> E[KalkulatorTagihan::hitung]
    D -- tidak --> F[Rumus lama di controller]
    E --> G[Simpan baris tagihan:<br/>Kerja, Lembur, Transport, Barang]
    F --> G
    G --> H[POST Gudang /api/penjualan & /api/pembelian<br/>barang keluar & kembali]
    H -- gagal stok --> X[Rollback tagihan, tampil pesan Gudang]
    H -- ok --> I[status selesai + audit]
```

- **Antrean dipisah dua tab** (`?kelompok=mitra|biasa`, `LaporanKerja::kelompokMitra`): laporan mitra = jenis `mitra` atau punya `customer_id` / `mitra_luar_id`; sisanya laporan biasa. Tanpa parameter = tab mitra bila ada isinya, selain itu tab biasa.
- Di antrean, kendaraan & kantor per orang (dan nota BBM lama bila ada) ditampilkan agar rumusnya bisa dicek sebelum Accept.
- **Label tombol (C5, Beta 1.9.7):** di antrean tombol bernama **Setujui** (= Accept, `status=selesai`) dan **Minta revisi** (= Reject, `status=reject`). Nilai yang dikirim sama seperti dulu.
- **Minta revisi wajib catatan** (K-5): tombol membuka kolom `catatan_revisi` lalu "Kirim permintaan revisi". Kosong → ditolak validasi (status tidak berubah). Catatan disimpan sebagai **komentar laporan** (`chat_laporan`, isi "Minta revisi: …", sudah ditandai dibaca untuk admin), ikut di pesan Telegram ke teknisi, dan di audit `laporan.reject` (`sesudah.catatan`), karena komentar laporan dihapus saat laporan akhirnya di-Accept. KPI "revisi" tetap membaca `sesudah.user_id`.
- **Kartu "Data pekerjaan"** (C5): laporan yang tertaut WO menampilkan nomor & jenis WO, prioritas, pelanggan (nama, kode, paket, alamat), tiket, dan catatan hasil teknisi (hanya baca). Tidak ada tautan "Detail lengkap" (dihapus di revisi C5).
- **`laporan-admin.show` (Beta 1.9.8.9):** dibuka dari browser (tautan "Laporan #" di work order / aduan) = halaman detail `admin/laporan_detail` (kegiatan, alamat, tim, barang, dokumentasi, tagihan hanya mitra, tombol antrean approval bila pending). Dengan `Accept: application/json` (modal Riwayat Laporan) = JSON seperti dulu. Data pembuat di JSON kini hanya `{id, name}`; dulu ikut email, no. HP, tanggal lahir, alamat.
- **Foto & diskusi di halaman detail (Beta 1.9.9.0):** foto dokumentasi dibuka sebagai popup (`#galeriModal`, carousel Bootstrap) yang bisa digeser: tombol panah, panah keyboard, atau usap di HP; posisi "n / total". Kartu **Diskusi** membuka live chat komentar laporan (`data-chat-laporan`) untuk semua status termasuk `selesai`: catatan revisi dari atasan, QC, atau tim gudang setelah approve; @mention mengirim notifikasi ke teknisi. Riwayat Laporan: ikon komentar + badge belum dibaca di tiap baris, menu "Halaman detail" dan "Komentar / revisi". Akses komentar tetap `NotifikasiService::bolehAkses` (semua role portal admin; teknisi hanya laporannya; mitra laporan customer-nya). Deretan tombol memakai `flex-wrap` agar turun baris di card sempit.
- **Reject** → status `reject` + Telegram ke teknisi. **Cancel** laporan selesai → hapus tagihan & transaksi Gudang, status kembali `pending` (diblokir bila sudah punya `penagihan_id`).
- **Ubah tagihan setelah approve** (izin `tagihan.ubah`): `TagihanLaporanController`, hanya untuk laporan **mitra** (`customer_id` terisi) dan selama laporan belum masuk penagihan. "Bantu hitung diskon" selalu menghitung dari harga sebelum diskon (`data-asli`; baris tersimpan dengan "(x% Off)" dikembalikan dulu: jumlah × 100 / (100 − x)), jadi klik berulang tidak memotong lagi; isi 0 = kembali ke harga awal (revisi C6).
- **Tagihan hanya untuk mitra (revisi C6, Beta 1.9.8.1):** di card approval tidak ada lagi ringkasan tagihan live maupun rincian rupiah perjalanan; nominal hanya lewat tombol **Tagihan** (izin `laporan.opsi_tagihan`). Laporan non-mitra tidak menampilkan tombol Tagihan maupun menu "Ubah tagihan", **tetapi centang Transport tetap ada** (Beta 1.9.8.3): penanda kegiatan di luar area; barisnya "Biaya Transport" dibaca filter **Kegiatan Keluar** di Riwayat Laporan (`filter=transport`), jadi jangan dihapus; `pratinjau` dan `tagihan-laporan.*` menolaknya. **Rumus tidak berubah:** Accept non-mitra tetap membuat baris tagihan seperti dulu (tidak ditampilkan). Centang **Mobil** dihapus (diganti kendaraan per orang); laporan lama tanpa kendaraan per orang dihitung tanpa opsi mobil.

### 7.1a Jam normal per orang (`ShiftOrang`, keputusan owner 6 Des 2026, Beta 1.9.8.4)

Pilihan shift di card approval **dihapus**. Rumus tagihan (mesin lama & baru) memakai jadwal shift masing-masing teknisi/helper (`JadwalKerja`, menu Jadwal Kerja) pada tanggal laporan:

| Kondisi orang itu | Jam normal | Hasil |
|---|---|---|
| Mulai di dalam shift-nya | jam shift-nya | sama dengan rumus lama (setelah shift habis = lembur) |
| Datang sebelum shift-nya | jam shift-nya | jam di dalam shift = kerja, jam di luar shift (sebelum & sesudah) = lembur (`ShiftOrang::pisah`) |
| Mulai setelah shift-nya habis / tidak ada jam kerja hari itu | — | semua jam lembur |
| Hari libur pribadi: isian libur/cuti/izin/sakit, atau hari kosong di **jadwal tetap mingguan** | — | semua jam lembur |
| Hari Libur nasional pada hari kerja tetapnya | shift jadwal tetapnya | aturan hari libur lama (jam di dalam shift × 2) |
| **Belum punya jadwal**, atau hanya punya isian per tanggal dan tanggal itu belum diisi | shift otomatis dari jam mulai laporan (`ShiftKerja::cocokUntuk`), jika tidak ada: jam normal bawaan | sama dengan sebelum revisi |

- Tanggal tanpa isian pada orang **tanpa** jadwal tetap = "belum diatur", **bukan** libur. Form jadwal tetap menyimpan libur mingguan sebagai hari kosong, jadi hari kosong baru berarti libur bila orangnya punya jadwal tetap (`JadwalKerja::punyaPolaTetap`).
- Card approval menampilkan kotak **Jam kerja tim** hanya untuk pengecualian: ⏰ bekerja di luar shift, 📅 masuk saat libur, ℹ️ jadwal belum diatur (memakai jam normal apa). Anggota yang bekerja di dalam shift tidak ditulis.
- `laporan.shift_id` diisi shift pembuat laporan menurut jadwalnya (riwayat).
- Tes: `ShiftPerOrangTest`.

### 7.2 Rumus (mesin baru, `KalkulatorTagihan`)

Semua angka dari `PengaturanTagihan::DEFAULTS` (bisa diubah di menu *Pengaturan Tagihan*). Saklar `tagihan_baru_aktif` (default `0` = rumus lama tetap dipakai).

| Komponen | Aturan |
|---|---|
| Tarif / jam | Σ komponen gaji (`gaji_detail_default` per orang, fallback per role) ÷ `pembagi_jam` (208 = 26×8) |
| Jam normal | **Per orang dari Jadwal Kerja** (`ShiftOrang`, lihat §7.3). Tanpa jadwal: shift otomatis dari jam mulai laporan, atau `jam_normal_mulai`–`jam_normal_selesai` |
| Lembur | Jam di luar jam normal, dibulatkan ke atas, pengali bertingkat `lembur_tingkat`; hari libur (menu Hari Libur) pakai `libur_tingkat` |
| Tim | Dihitung per orang dengan jam masing-masing (§6.3); helper/magang memakai tarifnya sendiri |
| Transport | 1× per mitra per hari (laporan berikutnya hanya bila admin mencentang); per orang dari komponen gaji (gaji transport), atau Biaya Transport mitra bila jaraknya di luar batas KM (§7.2a) |
| Perjalanan | Jarak per orang mengikuti kantornya (§7.2b); tanpa jarak cabang = `biaya.jarak_tempuh`. **Biaya kendaraan**: jarak × (1 + `toleransi_jarak_persen`) × 2; BBM dari kendaraan (atau `bbm_per_km_motor/mobil`) + penyusutan. **Ganti waktu** per orang: jarak asli × 2 (tanpa toleransi, keputusan owner 24 Des 2026: jam kerja mulai saat sampai) × menit per km × tarif gaji per jam ÷ 60. Rumus lama tetap memakai jarak × 1,05 untuk keduanya |
| Kendaraan pribadi | Penyusutan per km (kolom tagihan di `kendaraan`) |
| Markup | `markup_persen`, bisa ditimpa per mitra di halaman Biaya |
| Diskon | Dua kolom persen di kartu approval, tersembunyi di balik tombol **Diskon** (terbuka sendiri bila sudah terisi). **Diskon gaji** (`diskon`, kedua mesin; rumusnya tidak berubah): mengenai Kerja, Lembur, dan uang transport per orang. **Diskon ganti waktu** (`diskon_waktu`, hanya mesin baru): persen khusus untuk ganti waktu perjalanan, BBM tidak ikut; tersimpan di `rincian.perjalanan` (`diskon_waktu_persen`, `potongan_waktu`) dan ikut `potongan_diskon` |
| Barang | Σ harga jual × jumlah dari transaksi Gudang |

Usulan perubahan rumus yang belum dikerjakan: `docs/USULAN-REVISI-TAGIHAN.md`.

### 7.2a Batas KM transport (`BatasTransport`, keputusan owner 24 Des 2026)

Jarak mitra di bawah **minimum** atau di atas **maksimum** KM: uang transport per orang memakai **Biaya Transport mitra** (menu *Biaya*), bukan **gaji transport** (item gaji "uang transport harian"). **BBM dan ganti waktu perjalanan selalu ditagih.** Menggantikan aturan v1.28.4 yang membuat seluruh transport Rp0.

| Hal | Aturan |
|---|---|
| Batas umum | `transport_min_km` & `transport_max_km` di *Pengaturan Tagihan* → Perjalanan. Default `0` = tanpa batas (perilaku lama) |
| Batas per mitra | Kolom bernama sama di `biaya` (menu *Biaya*): kosong = ikut umum, `0` = tanpa batas. Mitra tidak terdaftar memakai batas umum |
| Yang dibandingkan | Per orang, jarak dari kantornya sendiri (§7.2b). Jarak sekali jalan yang diisi admin (`biaya.jarak_tempuh`, atau isian Jarak saat Setujui untuk mitra tidak terdaftar), **tanpa** toleransi. Tepat di batas = masih di dalam rentang (gaji transport) |
| Jarak 0 / kosong | Dianggap belum diisi: tetap gaji transport, pratinjau memberi peringatan |
| Biaya Transport mitra kosong (`null`; mitra tidak terdaftar: transport cadangan `0`) | Kartu approval menampilkan pemberitahuan + kolom **Uang transport /orang** (`transport_manual`, izin `laporan.opsi_tagihan`). Tidak diisi = tetap bisa disetujui dengan uang transport Rp0, lalu admin diingatkan untuk mengisi lewat *Ubah tagihan*. Nilai `0` pada mitra terdaftar = sengaja gratis |
| Alasan | `tagihan.rincian.batas_transport`; tampil ke admin di pratinjau, detail laporan, Riwayat, ubah tagihan, dan detail mitra tidak terdaftar. Hilang setelah barisnya diubah manual. `rincian.bebas_transport` = tagihan yang disetujui saat v1.28.4 |
| Mesin | Hanya mesin baru (`KalkulatorTagihan`). Rumus lama memang selalu memakai Biaya Transport mitra, jadi tidak berubah |

Dikali jumlah orang dan kena diskon seperti uang transport biasa. Tagihan yang sudah jadi dan laporan non-mitra tidak terpengaruh. Tes: `BatasTransportTest`.

### 7.2b Kantor keberangkatan & jarak per kantor (`KantorLaporan`, keputusan owner 28 Des 2026)

Saklar `kantor_cabang_aktif` (Pengaturan Tagihan → Perjalanan → **Kantor cabang**, bawaan `0`; keputusan owner 30 Des 2026). Mati = sistem lama: semua jarak dari `biaya.jarak_tempuh`, isian kantor tidak tampil dan tidak dicatat di laporan, **walaupun** jarak cabang, kantor tetap, absen, atau jadwal di cabang sudah ada. Hidup = aturan di bawah. Mengubah saklar hanya berlaku untuk laporan yang disetujui sesudahnya. Dikunci `KantorTagihanTest` untuk kedua mesin. Jarak cabang di *Biaya* bisa disiapkan sebelum saklar dihidupkan.

| Hal | Aturan |
|---|---|
| Kantor | Area absensi dengan `absen_area.kantor` = `pusat` (satu saja), `cabang`, atau `bagian` (`kantor_id` = induknya; mis. gudang di samping kantor). Kosong = bukan kantor, tidak dibaca. Cabang baru = tambah satu area |
| Kantor tetap (opsional) | `kantor_tetap` per staf, diisi di Absensi → Area kerja (`absensi.kantor-tetap`, izin `absen.kelola`; tampil bila ada lebih dari satu kantor). Bila diisi, selalu dipakai walaupun hari itu ia ditugaskan absen di kantor lain (keputusan owner 29 Des 2026). Kosong = mengikuti absen. Selama saklar mati hanya dipakai menentukan PIC anak magang |
| Kantor tiap orang | Kantor tetap → absen masuk sah pada tanggal laporan (shift malam: shift yang mencakup jam laporan) → absen sah terakhir sebelumnya (ditandai) → kantor pusat (ditandai). Absen di luar area yang disetujui admin tidak dipakai |
| Disimpan | `laporan_kantor`, satu baris per orang, saat laporan dibuat / diubah / digabungi dan dikunci saat Setujui (nama, jarak yang dipakai, sumber). Tidak dibaca ulang sesudahnya. Admin dengan `laporan.opsi_tagihan` bisa mengganti saat Setujui (`koreksi_kantor[user_id]`) |
| Jarak | `biaya.jarak_tempuh` = dari kantor pusat (makna lama). Cabang: `biaya_jarak_kantor` (km sekali jalan), diisi di menu *Biaya* atau saat Setujui (`jarak_kantor[area_id]`; isian saat Setujui hanya mengisi yang kosong). Kosong = jarak pusat + tanda `jarak_cadangan` |
| Titik mitra | `biaya.lat/lng`, hanya untuk tombol **Lihat rute** (Google Maps di tab baru). Jarak tidak pernah dihitung sistem |
| Rumus | BBM & penyusutan per kendaraan dari kantor pembawanya; ganti waktu dan batas KM dari kantor masing-masing. "Bersama" dari kantor lain yang jaraknya berbeda ikut kendaraan dari kantornya bila ada |
| Transport harian | Tetap 1× per mitra per hari; bila laporan berikutnya berangkat dari kantor lain, muncul pemberitahuan agar admin bisa mencentang transport |
| Mitra tidak terdaftar | Jarak diisi saat Setujui; satu angka untuk semua, atau per kantor |
| Tampilan | Kolom/filter kantor di Riwayat Laporan muncul bila ada lebih dari satu kantor. Migrasi belum dijalankan = perilaku lama |

Tes: `KantorTagihanTest`, `KantorLaporanTest`.

**Hati-hati:** rumus lama masih aktif di production selama saklar `0`. Perubahan di `KalkulatorTagihan` tidak memengaruhi laporan yang sudah approve (tagihannya tersimpan), tetapi memengaruhi pratinjau dan approve berikutnya.

---

### 7.2c PIC magang & jadwal per kantor (`PicMagang`, keputusan owner 29 Des 2026)

Kantor cabang sekarang dijaga anak magang, jadi absensi anak magang di sana diurus PIC-nya sendiri.

| Hal | Aturan |
|---|---|
| Penunjukan | Admin magang (atau role berizin penuh), Absensi Magang → **PIC kantor** (`magang-absensi.pic`, izin `magang.divisi` + `pengelola.magang`). Hanya role efektif `magang` yang aktif; kantor pusat atau cabang. Satu orang satu kantor, satu kantor boleh beberapa PIC. Tabel `pic_magang` |
| Halaman PIC | Portal teknisi, menu **Absensi Magang Kantor** (`pic-absensi.*`, `AbsensiController` yang sama; bukan PIC = 404). Isi: harian, bulanan, setujui absen, wajah, izin telat, alasan catatan disiplin absen, urgensi. Tidak ada area kerja, cuti, atau KPI |
| Siapa yang diurus | Anggota magang yang tanggal itu dijadwalkan di kantornya (`jadwal_kantor`); tanpa catatan, yang kantornya sama: kantor tetap (§7.2b), atau absen sah terakhirnya. Belum diketahui = admin magang |
| Absen PIC | PIC tidak mengurus absennya sendiri maupun PIC lain; diputuskan admin magang |
| Kabar | Ke PIC kantor anak itu; tanpa PIC ke admin magang (`PicMagang::penerima`). Admin magang tetap melihat dan bisa memutuskan semuanya |
| Jadwal per kantor | PIC: menu **Jadwal Magang Kantor** (`pic-jadwal.*`), ke kantornya sendiri, bukan untuk dirinya. Admin magang: Jadwal → **Jadwal per kantor** (`magang-jadwal.kantor*`), semua kantor. Shift tetap disimpan lewat `RosterJadwal::atur`; `jadwal_kantor` mencatat kantor & pembuatnya. Butuh kantor pusat yang sudah ditandai |
| Sudah dijadwalkan kantor lain | Pusat & admin magang langsung mengambil alih (PIC lama dikabari). Cabang mengirim permintaan (`jadwal_kantor_izin`) ke PIC kantor pemegang, tanpa PIC ke admin magang; jadwal baru berubah setelah diizinkan. Jadwal tanpa catatan kantor = milik kantor asalnya, belum diketahui = pusat. Hari tidak masuk = bebas |
| Pengaruh ke tagihan | Kantor di jadwal tidak dipakai menghitung jarak; absen di cabang hanya dipakai bila saklar Kantor cabang hidup (§7.2b). Jam lembur tetap mengikuti shift orangnya (`ShiftOrang`), aturan lama yang sama seperti jadwal buatan admin |
| Tidak bisa diubah | Tanggal lewat, cuti / izin / sakit, dan yang sudah absen. Maksimal 31 hari sekali isi |
| Kalender admin magang | Menampilkan "Sudah ditugaskan di <kantor>, oleh PIC …". Bila jadwal buatan PIC diubah di sana, PIC-nya dikabari; dikembalikan ke jadwal tetap / tidak masuk = catatan kantornya dilepas |
| Area kerja absensi | Hanya admin Skytama (`absen.kelola`), termasuk area khusus magang yang sudah ada. Halaman magang hanya menampilkan |

## 8. Penagihan, pembayaran, aduan mitra, portal mitra

**File kunci:** `PenagihanController`, `PembayaranController`, `PenagihanMitraController`, `PembayaranMitraController`, `AduanMitraController`, `LaporanKerjaMitraController`.
**Tabel:** `penagihan`, `penjualan`, `pembayaran`, `aduan_mitra`.

### 8.1 Penagihan (invoice)

- `index`: per customer, sisa = Σ tagihan laporan + Σ penjualan barang − Σ pembayaran (selain cancel), untuk penagihan yang belum `lunas`.
- `show` (pilih bulan): laporan `selesai` tanpa `penagihan_id` + penjualan barang Gudang yang belum tercatat.
  - **Beta 1.9.9.20:** detail penjualan diambil lewat `App\Services\PenjualanGudang::ambilBanyak` → `GET /api/get-penjualan-by-ids` (1 request per 200 penjualan; dulu `get-penjualan-by-id` 1 request per penjualan) dan cek "sudah ditagih" satu query. Id yang tidak ada di hasil (Gudang < v1.7, request gagal, data terhapus) otomatis diambil cara lama per id, jadi tampilan identik. Dipakai juga di `PenagihanMitraController@showBarang` (portal mitra).
- `store` (generate): `PembuatanTagihan::buat`. Data Gudang dibaca **sebelum** transaksi; bila Gudang gagal, tagihan tidak dibuat. Lalu dalam satu transaksi: buat `penagihan` status `baru`, set `penagihan_id` ke laporan, salin penjualan ke tabel `penjualan`, simpan `pelanggan_nama` & `pelanggan_mitra_id`.
- **Customer bukan mitra** (tanpa `mitra_id` di `/api/get-customer`): barangnya ditagih di web gudang, di sini hanya laporan kerjanya. Customer yang sudah membayar di gudang lalu dijadikan mitra: penjualan bertanda `ditagih_gudang` dari gudang dilewati (`PembuatanTagihan::milikGudang`), juga di portal mitra.
- **Hapus = batal** (`PembatalanTagihan`): tagihan soft delete dengan alasan, total dibekukan, laporan & barang dilepas untuk ditagih ulang. Ditolak selama masih ada pembayaran yang belum dibatalkan. Relasi dari pembayaran / pengajuan / aduan memakai `withTrashed()`.
- **Detail tagihan admin** membandingkan salinan barang dengan `get-penjualan-by-ids` (`PeriksaBarangGudang`) dan memperingatkan bila hilang / nilai / tanggalnya beda. Tidak mengubah tagihan dan tidak tampil ke mitra.
- Nomor invoice: `getInv($id)`.

### 8.2 Pembayaran

```mermaid
sequenceDiagram
    participant M as Mitra
    participant A as Admin
    M->>M: upload nominal + foto bukti (≤ sisa tagihan) → pembayaran pending
    M-->>A: Telegram ke admin (pesan + foto)
    A->>A: accept → status transfer; penagihan → angsur / lunas
    A-->>M: Telegram "pembayaran disetujui"
    Note over A: cancel → pembayaran cancel, penagihan kembali baru/angsur.<br/>Admin juga bisa input manual (status manual).
```

Status penagihan: `baru → angsur → lunas` (`tanggal_lunas`). Hapus pembayaran pada tagihan lunas hanya superadmin.

**Aturan pencatatan (kebutuhan web finance, Des 2026; keputusan owner, tanpa saklar):**
- Cara bayar wajib; transfer wajib rekening tujuan, tunai wajib kas (`CaraBayar`). Kiriman mitra dilengkapi admin saat menyetujui. Data lama yang kosong tidak ditebak.
- Kas: tabel `kas_tunai` (Cash Finance, Kas Brankas; sama dengan gudang). Terpisah dari `rekening_bank` karena rekening tampil ke mitra. Belum ada halaman kelola kas.
- Tanggal bayar tidak boleh setelah hari ini. Sisa tagihan dihitung di dalam kunci baris `penagihan`; `pembayaran.kunci_kirim` (uuid per form) membuat kiriman ulang mengembalikan baris yang sama.
- Membatalkan pembayaran sah wajib alasan, juga saat saklar di bawah mati. Menolak kiriman `pending`: opsional.
- Bukti transfer wajib saat admin mencatat pembayaran transfer, di detail penagihan (`bukti_bayar`; diabaikan untuk tunai) dan Mitra Tidak Terdaftar (`bukti`; opsional untuk tunai). Keputusan owner 25 Des 2026.
- Bukti baru disimpan di disk `local` dan dibuka lewat `/bukti/pembayaran/{id}` (izin `pembayaran` / `penagihan`, atau mitra pemilik) dan `/bukti/pencairan/{id}` (izin `reimburse`). Berkas lama di disk `public` tetap terbaca **dan masih bisa dibuka lewat alamat `/storage` lama** (`BerkasBukti`).
- Pemeriksaan data: `php artisan finance:cek --dari=YYYY-MM-DD --sampai=YYYY-MM-DD` (hanya baca; kode keluar 1 bila ada galat).
- Test: `KebutuhanFinanceTest`.

**Akun mitra ↔ pelanggan (`PelangganMitra`).** Portal mitra mencari tagihan lewat customer Gudang yang `mitra_id`-nya = akun itu (Gudang → Customer → *User Mitra*).
Akun yang belum dihubungkan melihat keterangan "belum dihubungkan", bukan data. Selalu saring dengan `whereIn($ids)`; `where('customer_id', null)` memuat data pihak lain.
Tagihan *mitra tidak terdaftar* lama tidak ikut pindah ke akun baru.

**Persetujuan superadmin (`PersetujuanPembayaran`, keputusan owner 23 Des 2026).** Saklar `pembayaran_perlu_persetujuan` di Pengaturan Umum
(hanya superadmin yang bisa mengubahnya), default `0` = aturan lama di atas. Tabel `pengajuan_pembayaran` = pengajuan sekaligus riwayatnya.

| Tindakan (saklar aktif) | Admin | Superadmin |
|---|---|---|
| Terima / tolak kiriman mitra (`pending`) | langsung, seperti dulu | langsung |
| Batal, tagihan belum lunas | langsung, alasan wajib | langsung, alasan wajib |
| Batal, tagihan lunas | diajukan | langsung, alasan wajib |
| Edit pembayaran sah | diajukan | langsung, alasan wajib |

- Berlaku sama untuk pembayaran manual, kiriman mitra, dan mitra tidak terdaftar (izin `penagihan`; lainnya izin `pembayaran`).
- Data lama tetap berlaku sampai disetujui, jadi status tagihan dan API finance tidak berubah selama menunggu. Saat disetujui: data diperbarui, `perbaruiStatus`, audit `pembayaran.edit` / `pembayaran.batal`.
- Kolom yang bisa diedit: `PengajuanPembayaran::KOLOM`. Salah tagihan / mitra = batalkan lalu catat ulang. Nominal tidak boleh melebihi tagihan (dicek saat mengajukan dan saat disetujui).
- Satu pembayaran hanya satu pengajuan `menunggu`; pengaju bisa menariknya. Menolak wajib alasan.
- Superadmin dikabari lewat Telegram, lonceng, dan Beranda Kerja; tautannya langsung ke halaman tagihan (`#pengajuan-ID`). Pengaju dikabari hasilnya.
- Route: `pengajuan-pembayaran.edit/setujui/tolak/tarik`. Test: `PersetujuanPembayaranTest`.

**Saldo mitra (`SaldoMitraLayanan`, keputusan owner 24 Des 2026).** Saklar `saldo_mitra` di Pengaturan Umum (hanya superadmin), default `0` =
pembayaran di atas sisa tagihan ditolak. Aturan lengkap: [`RANCANGAN-SALDO-MITRA.md`](RANCANGAN-SALDO-MITRA.md).
- Kelebihan bayar masuk saldo atau ditransfer kembali. Saldo bisa membayar tagihan mitra itu atau dicairkan (tanggal bayar 25–30). Uang keluar disetujui superadmin.
- `pembayaran.jumlah_dibayar` = bagian tagihan, `kelebihan` = bagian saldo; uang yang diterima = `diterima()`. Laporan uang masuk harus memakai scope `uangMasuk()` supaya pembayaran bermetode `saldo` tidak terhitung dua kali.
- Tabel `saldo_mitra` (satu baris per customer / mitra tidak terdaftar) dan `pencairan_saldo`. Kolom `saldo` jangan diubah di luar layanan; `finance:cek` memeriksanya.
- Menu **Saldo Mitra** `/saldo-mitra` (izin `pembayaran`; mitra tidak terdaftar: izin `penagihan`), route `saldo-mitra.*`, bukti `/bukti/pencairan-saldo/{id}`. Portal mitra: kartu di Tagihan Saya. Test: `SaldoMitraTest`.

### 8.3 Aduan mitra (RANCANGAN Tahap 3)

| Field | Nilai |
|---|---|
| Kategori | `hitungan` (tagihan janggal), `pekerjaan` (teknisi tidak sesuai), `lainnya` |
| Status | `baru → diproses → diterima` (terbukti) / `ditolak` |
| Dugaan (diputuskan admin) | `admin`, `teknisi`, `tidak_tahu` |

Alur: mitra mengajukan (opsional menunjuk penagihan/laporan) → admin `proses` → `putuskan` dengan dugaan & alasan. Aduan **diterima** mengurangi KPI pihak yang bersalah (`kpi_kurang_aduan`, komponen kualitas). Badge jumlah aduan terbuka tampil di sidebar.

### 8.4 Monitoring mandiri mitra (RANCANGAN §13)

`/laporan-mitra` hanya menampilkan laporan milik customer mitra yang login (celah lama lintas mitra sudah ditutup). Mitra bisa memfilter per jenis pekerjaan (perbaikan/pemasangan/migrasi/pemutusan) dan melihat ringkasan jumlah per jenis & status. Badge warna: `LaporanKerja::WARNA_JENIS_MITRA`.

---

## 9. Kendaraan & reimburse

**File kunci:** `KendaraanController`, `Services/KendaraanLaporan`, `ReimburseController` (admin), `ReimburseSayaController` (teknisi), `ChatReimburseController`, `Services/KomentarReimburse`.
**Tabel:** `kendaraan`, `laporan_kendaraan`, `reimburse`, `reimburse_komentar`, `reimburse_komentar_reads`.

- Tiap orang di laporan bisa memakai kendaraan berbeda (`kendaraan_rekan[user_id]`, kosong = bersama). Admin bisa mengoreksi saat approve (`koreksi_kendaraan`).
- **Klaim kendaraan pribadi** (`KlaimKendaraan`, keputusan owner 28 Des 2026): tidak otomatis. Di detail laporan yang sudah disetujui, admin (izin `reimburse`) melihat hitungan per kendaraan pribadi lalu menekan **Klaim** → `reimburse` berstatus `disetujui` atas nama pembawanya, siap dicairkan.
  - Hitungan: jarak dari kantornya × 2 × (BBM + penyusutan per km). Tanpa toleransi, ganti waktu, dan diskon mitra. "Bersama" dan kendaraan kantor tidak dapat. Nominal bisa dikoreksi; rinciannya di `reimburse.klaim`. Bukan mitra: admin mengisi jaraknya.
  - Satu kendaraan per laporan sekali saja: `reimburse.klaim_kunci` unik + kunci baris. **Batalkan klaim** di Pengajuan menghapusnya sehingga bisa diklaim lagi.
  - Laporan dibatalkan: klaim yang belum dicairkan ikut dihapus, yang sudah dicairkan tidak disentuh. Tagihan ke mitra tidak berubah oleh klaim.
- **Nota BBM di form laporan dihapus.** Pengajuan lama tidak berubah saat laporan diedit, dan diproses seperti biasa di Pengajuan. Laporan yang punya reimburse (selain ditolak) tidak bisa dihapus teknisi.
- **Reimburse mandiri** (`/reimburse-saya`): teknisi mengajukan reimburse BBM **kendaraan kantor** tanpa laporan (maks `MAKS_REIMBURSE` Rp5.000.000, foto dikompres). Pemilik hanya bisa mengubah selama `diajukan`.
- Status: `diajukan → disetujui / ditolak` (admin, izin `reimburse`). Ada kolom komentar dua arah.
- **Klaim per Teknisi** (`/reimburse-admin/teknisi`, `ReimburseTeknisiController`, Des 2026): rekap per teknisi (menunggu persetujuan + siap dicairkan + total).
- **Notifikasi reimburse yang dihapus** (Des 2026): tautan "Buka" di notifikasi reimburse memakai `/notifikasi/reimburse/{id}`. Saat teknisi menghapus pengajuannya, jejaknya disimpan di tabel `reimburse_terhapus` (judul, nominal, siapa, kapan) dan admin dikabari "🗑 Reimburse BBM dihapus"; notifikasi lama tetap bisa dibuka dan menampilkan "… sudah dihapus oleh <nama> pada <waktu>". Notifikasi yang dibuat sebelum perubahan ini masih menautkan ke daftar umum.
  Detail `/reimburse-admin/teknisi/{user}`: centang banyak struk → **Setujui terpilih** (nominal per struk bisa disesuaikan) atau
  **Tolak terpilih** (alasan wajib). Keputusan lewat `Services/KeputusanReimburse` (sama dengan tombol per struk di Pengajuan),
  komentar dicatat per struk, teknisi dapat **satu** notifikasi ringkas. Lalu **Tandai dicairkan** seluruh klaim disetujui sekaligus
  (form bersama `admin/partials/form_cair_reimburse`, aturan `PencairanReimburseLayanan::cairkan`; `kembali=teknisi` → balik ke detail).
- **Pencairan** (Des 2026): `tanggal_bayar` wajib (hari uangnya keluar, dipakai API finance), transfer wajib rekening sumber, tunai wajib kas; `sudah_dibayar` tanpa keduanya.

---

## 10. Work order, tugas teknisi, tiket

**File kunci:** `WorkOrderController`, `TugasTeknisiController`, `TiketController`, `PelangganBillingController`, `Services/AlurWorkOrder`, `Services/PrioritasWorkOrder`, `config/fsm.php`.
**Tabel:** `work_order`, `work_order_pelanggan`, `work_order_teknisi` (penugasan + porsi KPI), `work_order_log`, `work_order_jadwal_ulang`, `work_order_barang`, `tiket`, `jenis_pekerjaan`.

### 10.1 Status work order (`AlurWorkOrder` — semua perubahan status WAJIB lewat sini)

```mermaid
stateDiagram-v2
    [*] --> baru: admin buat WO (dari tiket / gangguan / manual)
    baru --> ditugaskan: teknisi "ambil" atau admin "tugaskan"
    ditugaskan --> dikerjakan: mulai
    tertunda --> dikerjakan: mulai (lanjut)
    ditugaskan --> tertunda: tunda / jadwal ulang
    dikerjakan --> tertunda: tunda / jadwal ulang
    dikerjakan --> selesai: selesai
    ditugaskan --> selesai: admin "Close" (wajib catatan)
    tertunda --> selesai: admin "Close"
    baru --> dibatalkan: admin batalkan (wajib alasan)
    ditugaskan --> dibatalkan
    dikerjakan --> dibatalkan
    tertunda --> dibatalkan
```

| Konstanta | Nilai |
|---|---|
| `WorkOrder::STATUS` | baru (Belum diambil), ditugaskan (Sudah diambil), dikerjakan, tertunda, selesai, dibatalkan |
| `WorkOrder::AKTIF` | baru, ditugaskan, dikerjakan, tertunda |
| `WorkOrder::PRIORITAS` | rendah, normal, tinggi, darurat |
| `WorkOrder::CAKUPAN` | pelanggan (satu/lebih), desa (gangguan massal), tanpa |
| Nomor | `WO-YYMM-0001` (`AlurWorkOrder::nomorBaru`) |

- Teknisi lain boleh **gabung** selama WO berjalan.
- Tiket tertaut ikut: WO selesai → tiket `selesai`; WO batal → tiket kembali `terbuka`.
- **Ganti teknisi (Des 2026)** — yang mengerjakan bukan yang mengambil. Detail WO → kartu Teknisi → *Ganti teknisi*, `POST /work-order/{id}/ganti-teknisi` → `GantiTeknisi::ganti` (alasan wajib, riwayat + audit, kedua orang dikabari).
  - *Berjalan:* status tetap. Jam pengganti di laporan sejak pergantian; bila ada rekan yang sudah bekerja, jam laporan tetap dan hanya jam pengganti yang berbeda. Barang yang dicatat di WO ikut pindah.
  - *Selesai:* tim WO, laporan (pembuat / rekan, barang, jam, kendaraan), dan catatan garansi pindah; jam laporan tetap. Ditolak bila laporan sudah disetujui atau KPI bulan itu dikunci. Reimburse tidak dipindah.
  - *KPI & disiplin:* pengganti tidak mendapat nilai kecepatan ambil / bonus luar jam. Batas telat mulai, terlalu lama, dan kirim laporan dihitung sejak pergantian. Catatan disiplin yang sudah terlanjur jatuh ke teknisi lama tidak dihapus: kecualikan di menu catatan KPI.
  - Tes: `GantiTeknisiTest`.
- **Close oleh admin (Des 2026)** — tombol "Close" di daftar WO (per baris) dan "Close (selesai)" di detail, satu modal `partials/modal_selesai_wo`. `POST /work-order/{id}/selesaikan` → `AlurWorkOrder::selesaikanAdmin`: catatan wajib, hanya status `ditugaskan/dikerjakan/tertunda` (WO `baru` belum punya teknisi → tugaskan atau batalkan), ditolak untuk WO garansi yang penyebabnya wajib diisi teknisi (`alasanTidakBisaSelesaiAdmin`). Efeknya sama dengan Selesai oleh teknisi (`isiSelesai` + `setelahSelesai`): `selesai_at`, `catatan_teknisi`, tiket tertaut selesai, draf laporan otomatis, log aksi `selesai` berawalan "Diselesaikan admin", audit `work_order.selesai_admin`, teknisi dikabari Telegram.
- **Jadwal ulang** (pelanggan tidak di rumah): teknisi wajib foto + alasan + jadwal baru → WO `tertunda`, langsung berlaku, maks `kpi_maks_jadwal_ulang` (2) per WO. Admin bisa **menolak** → jadwal kembali semula. Jadwal ulang yang sah tidak dihitung telat di KPI.
- Setiap aksi dicatat di `work_order_log` (`AlurWorkOrder::catat`) dan dikabari via Telegram (`umumkan`, `kabari`).

### 10.2 Prioritas antrean (`PrioritasWorkOrder`, `config/fsm.php`)

Urutan: (1) **URGEN** terdampak ≥ `ambang_urgen` (20) → Telegram ke teknisi & admin; (2) **massal** (cakupan desa atau terdampak ≥ `ambang_massal` 5), diurutkan Σ rating pelanggan terdampak; (3) **diutamakan** (saran rating tinggi ≥ `rating_tinggi` 8 yang diterima admin, hanya jenis `perbaikan`); (4) prioritas pilihan admin; (5) urutan masuk. Tiket terbuka satu desa ≥ `tiket_massal` (3) → admin dikabari "kemungkinan gangguan massal". Rating dibaca dari Billing; Billing mati = rating kosong, WO tetap jalan.

### 10.2a Pengingat WO belum diambil (`PengingatWorkOrder`, Beta 1.9.9.3)

- **Siapa terlambat:** WO `baru` tanpa penugasan, tidak dijeda, menunggu ≥ `kpi_wo_ingat_menit` (bawaan 30). Menunggu dihitung dari `antre_at` (atau `created_at`); bila `jadwal` lebih lambat, dari jadwal.
- **Kapan dikirim:** hanya di jam `kpi_wo_ingat_mulai`–`kpi_wo_ingat_selesai` (bawaan 08:00–21:00). WO semalam dikabarkan begitu jam mulai. Diulang tiap `kpi_wo_ingat_ulang` menit (bawaan 30, 0 = sekali). Semua di Pengaturan KPI → "Pengingat WO belum diambil"; menit 0 = fitur mati.
- **Penerima:** semua akun aktif yang perannya memegang izin `work_order` (superadmin/owner selalu; bawaan juga kepala teknisi). Satu pesan Telegram berisi daftar WO (maks 10) + riwayat pusat notifikasi jenis `wo` untuk semua penerima (juga yang tanpa Telegram). Lonceng pemegang izin menampilkan item "WO belum diambil teknisi" secara langsung.
- **Pemicu:** API Telegram Gudang butuh token user, jadi tidak lewat cron: `TolakAkunNonaktif` menjalankan `PengingatWorkOrder::jalankan(token user)` setelah respons terkirim, paling sering sekali per menit (cache `fsm:pengingat-wo:cek`). Lonceng setiap user dipoll tiap 30 detik, jadi selama ada yang membuka aplikasi pengingat berjalan. Bila tidak ada satu pun user online, pengingat menunggu sampai ada request berikutnya.
- **Jeda (admin berizin `work_order`):** kartu "Pengingat belum diambil" di halaman WO: lama (menit/jam, maks 72 jam) + alasan wajib → kolom `pengingat_jeda_sampai/_alasan/_oleh`, riwayat WO `jeda_pengingat`, audit `work_order.jeda_pengingat`. Setelah jeda habis, langsung diingatkan lagi bila masih belum diambil. "Hentikan jeda" membatalkan.
- **DB:** kolom nullable baru di `work_order` (`pengingat_at`, `pengingat_jeda_*`), aditif.

### 10.2b Tutup otomatis WO & tiket terbengkalai (`TutupOtomatis`, Des 2026)

Tujuan: WO / tiket yang pelanggannya sebenarnya sudah normal tidak menumpuk di daftar, sehingga pelanggan yang benar-benar down tidak terabaikan.

- **Saklar** `kpi_tutup_otomatis_aktif` di Pengaturan KPI → "Tutup otomatis WO & tiket terbengkalai", **bawaan mati**. Waktu dihitung paling awal sejak saklar dinyalakan (kunci `pengaturan.tutup_otomatis_mulai`; dihapus saat saklar dimatikan), jadi WO lama tidak langsung ditutup. Semua batas memakai jam dinding.

| Keadaan | Batas (bawaan) | Dihitung dari | Hasil | KPI |
|---|---|---|---|---|
| WO `dikerjakan` | `kpi_tutup_kerja_jam` 12 | log terakhir masuk `dikerjakan` (lanjut setelah tunda = mulai ulang) | `selesai`, tiket tertaut selesai | teknisi utama: catatan disiplin `tutup_kerja` (`kpi_kurang_tutup_kerja` 2) |
| WO `tertunda` | `kpi_tutup_tunda_jam` 24 | log terakhir masuk `tertunda`, atau `jadwal` baru bila lebih lambat | `selesai`, tiket tertaut selesai | teknisi utama: `tutup_tunda` (`kpi_kurang_tutup_tunda` 2) |
| WO `baru` (belum diambil) | `kpi_tutup_baru_jam` 36 | `antre_at`/`created_at`, atau `jadwal` / `pengingat_jeda_sampai` bila lebih lambat | `dibatalkan`, tiket tertaut **ditutup** (tidak dibuka kembali) | admin pembuat (`dibuat_oleh`): `wo_terlantar` (`kpi_op_kurang_wo_terlantar` 2) |
| Tiket `terbuka` tanpa WO | `kpi_tutup_tiket_jam` 36 | `created_at`, atau `batas_tutup_at` bila admin menjadwalkan ulang | `ditutup` | admin pencatat (`dibuat_oleh`): `tiket_terlantar` (`kpi_op_kurang_tiket_terlantar` 1) |

- Status `ditugaskan` (sudah diambil, belum mulai) tidak ditutup; sudah ada disiplin `telat_mulai`. Batas 0 jam = aturan itu mati.
- WO selesai karena tutup otomatis: kolom `tutup_otomatis` (kerja/tunda/baru) + `tutup_otomatis_at`, catatan teknisi "Ditutup otomatis …", log aksi `tutup_otomatis`, audit `work_order.tutup_otomatis`. **Tidak** dibuatkan draf laporan dan tidak kena catatan "laporan terlambat". Catatan teknisi bisa diajukan pengecualian seperti catatan disiplin lain.
- Potongan admin masuk keluarga **kantor** (`HitungKpiOperator`), jadi hanya berlaku bila skema admin itu memuat komponen kantor. Rincian KPI menampilkan daftar "WO / tiket terbengkalai yang ditutup otomatis".
- **Peringatan berkala** `kpi_tutup_ingat_jam` (bawaan `6,3,1` jam sebelum batas), sekali per ambang: lonceng + push web, dan Telegram bila dipicu dari web. Penerima: teknisi utama (WO dikerjakan/tertunda), admin pembuat (WO belum diambil), admin pencatat (tiket). Isi pesan menyebut batas, bahwa KPI berkurang, dan apa yang harus dilakukan.
- **Menghindari:** teknisi menekan Selesai / Tunda / jadwal ulang / Masih dalam proses (§10.9); admin menugaskan teknisi, mengatur jadwal / jeda pengingat (WO belum diambil), membuat / menautkan WO, menutup tiket, atau **Jadwalkan ulang** batas tiket di detail tiket (`POST /tiket/{id}/jadwal-tutup`, maks 14 hari, alasan wajib, audit `tiket.jadwal_tutup`). Detail WO & tiket menampilkan batas tutup otomatisnya.
- **Pemicu:** setelah respons web sekali per menit (`TolakAkunNonaktif`, token user untuk Telegram), cadangan scheduler `fsm:tutup-otomatis` tiap 5 menit.
- **DB:** migrasi `2027_01_10_100000_add_tutup_otomatis_to_fsm_tables` (kolom nullable: `work_order.tutup_otomatis/_at`, `tiket.tutup_otomatis_at`, `tiket.batas_tutup_at/_alasan/_oleh`). Test: `tests/Feature/TutupOtomatisTest.php`.

### 10.3 Tiket pelanggan

| | |
|---|---|
| Status | `terbuka → diproses (ada WO) → selesai`, atau `ditutup` (tanpa WO); `buka` = dibuka kembali |
| Kategori | mati, lambat, putus, perangkat, pindah, lainnya |
| Nomor | `TKT-YYMM-0001` |

Alur: admin mencari pelanggan Billing (`/pelanggan-billing/cari`) → pilih → isi keluhan → simpan (`cekTiketMassal`; bila sudah ada WO desa aktif, ditawarkan untuk ditautkan) → buat WO baru atau tautkan ke WO yang ada → selesai ikut WO. Tiket yang ditutup lalu dibuka kembali dalam `kpi_hari_buka_ulang` hari mengurangi KPI (teknisi: buka ulang; operator: tutup ulang).

**Deteksi WO berjalan (C2, Beta 1.9.4).** Begitu pelanggan Billing dipilih di form Catat Tiket, halaman memanggil `GET /pelanggan-billing-wo-aktif?id=&kode=&desa=` (`PelangganBillingController@woAktif` → `App\Services\WoAktifPelanggan`). WO dianggap milik pelanggan bila status `WorkOrder::AKTIF` dan pelanggan tercatat di `work_order_pelanggan` (cocok `billing_customer_id` **atau** `snapshot->kode`), atau WO bercakupan `desa` untuk desa pelanggan.
- Ada WO → panel kuning "sudah punya work order yang masih berjalan" dengan pilihan radio `wo_gabung`: **Gabungkan ke WO-…** (bawaan: WO pertama) atau **Tetap catat terpisah** (nilai kosong = perilaku lama).
- `TiketController@store` memeriksa ulang di server (`WoAktifPelanggan::cocok`): WO masih berjalan & memang milik pelanggan itu → `AlurWorkOrder::tautkanTiket` (tiket `diproses`, ikut selesai bersama WO). Tidak cocok / sudah selesai → tiket **tetap tersimpan terbuka** dengan pesan peringatan; tidak ada data yang hilang.
- Tiket "isi manual" tidak pernah digabung otomatis (tidak ada identitas Billing).
- Gagal memanggil endpoint = panel tidak muncul; simpan tiket tetap jalan seperti dulu.
- Form Buat WO memakai endpoint yang sama untuk **peringatan** (tidak memblokir) di baris pelanggan yang sudah ada di WO berjalan.
- Kanal "Masuk lewat" mengingat pilihan terakhir admin (sesi `tiket_kanal_terakhir`, bawaan WhatsApp).

**Close dari daftar & tutup lewat WO selesai (Des 2026).**
- Tombol "Close" per baris tiket aktif membuka modal yang mengirim ke `tiket.tutup` yang sama dengan "Tutup tanpa work order" di detail (catatan wajib, status `ditutup`, audit `tiket.tutup`).
- Centang tiket **terbuka** → "Tutup lewat WO selesai" → pilih WO selesai 30 hari terakhir (`POST /tiket-tutup-lewat-wo`, `AlurWorkOrder::tutupTiketLewatWo`). Untuk pelanggan yang kendalanya ikut beres tetapi terlewat dari daftar WO: tiket menjadi `selesai`, tertaut ke WO itu, `catatan_tutup` = "Selesai lewat WO-…: catatan" (kosong = `catatan_teknisi` WO), pelanggan tiket ditambahkan ke `work_order_pelanggan` (WO cakupan pelanggan) agar garansi tercatat. Log WO `tutup_tiket`, audit `tiket.tutup_lewat_wo` per tiket. Cukup izin `tiket`.

**Wajib pelanggan Billing (Des 2026, `App\Services\WajibPelangganBilling`).** Saklar `fsm_wajib_pelanggan_billing` di Pengaturan Umum, **bawaan aktif** (keputusan owner 19 Des 2026). Selama aktif dan Billing terkonfigurasi: pilihan "Isi manual" di Catat Tiket dan "Tambah manual" di Buat WO disembunyikan, dan `TiketController@store` / `WorkOrderController@store` menolak input manual di server. Data lama dengan pelanggan manual tetap tampil dan tetap bisa diproses (tautkan, buat WO dari tiket, close). Billing tidak bisa dihubungi → pesan meminta coba lagi atau mematikan saklar sementara.

**Alias & user PPPoE di WO (Des 2026, `App\Services\PppoePelanggan`).** Halaman WO admin (`work-order.show`) dan teknisi (`tugas.show`) menampilkan nama alias (dari snapshot Billing, `WorkOrderPelanggan::alias()`; disembunyikan bila sama dengan nama) dan user PPPoE. `WorkOrder::sasaran()` ikut menulis `Nama (alias)`, jadi daftar WO, kartu tugas, dan pesan Telegram ikut memuat alias. User PPPoE dibaca dari `GET network/monitoring/clients?state=all&type=pppoe` (`BillingClient::daftarPppoe`, key web teknisi, izin `network.monitoring.view`), dicocokkan lewat `layanan.id` lalu kode pelanggan; cache `billing:pppoe-wo` 10 menit (Billing mati → kosong 1 menit, halaman tetap tampil tanpa PPPoE). Hanya tampilan; tidak ada perubahan DB.

**Hati-hati (bug yang pernah terjadi):** form Catat Tiket memakai kotak `.alert` untuk "pelanggan terpilih". Skrip global di `assets/js/main_js.blade.php` hanya boleh menghapus `.alert.alert-dismissible:not(.alert-tetap)` (flash). Jangan perluas selektornya ke semua `.alert`.

---

### 10.4 Riwayat pelanggan (C3, Beta 1.9.5)

Halaman detail pelanggan (`/pelanggan-billing/{kode atau id}`, `PelangganBillingController@show`, view `admin/fsm/pelanggan_show` + `partials/riwayat_pelanggan`) punya dua tab: **Data Billing** (sama seperti dulu) dan **Riwayat**. Riwayat dibentuk `App\Services\RiwayatPelanggan::untuk($billingId, $kode, $desa)` dari data lokal saja, terbaru di atas, maks 100 baris:

| Jenis | Sumber | Izin yang dibutuhkan |
|---|---|---|
| Tiket | `tiket.billing_customer_id` atau `pelanggan->kode` | `tiket` |
| Work order | `work_order_pelanggan` (id Billing / `snapshot->kode`) + WO cakupan desa di desa pelanggan (badge "gangguan massal") | `work_order` |
| Laporan kerja | `work_order.laporan_kerja_id` dari WO di atas (tanpa tautan, lihat catatan di bawah) | `laporan.lihat` |
| Gangguan | `gangguan_jaringan.customer_code` (+ tindakan) | `tiket` |

- Baris laporan kerja tidak bertautan (lihat §7: `laporan-admin.show` kini punya halaman detail untuk browser).
- Jenis yang tidak boleh dilihat user tidak diambil sama sekali, jadi tautannya tidak pernah membuka halaman yang ditolak.
- **Billing mati:** pesan galat tetap tampil, tab Data Billing disembunyikan, tab Riwayat tetap jalan memakai nilai dari URL (angka = id Billing, selain itu = kode). Yang kosong dilengkapi dari tiket / `work_order_pelanggan` lokal. WO desa tidak ikut karena desa tidak diketahui.
- Hanya baca, tanpa migrasi. Laporan kerja manual tanpa WO tidak muncul (K3: tidak terhubung ke Billing).

### 10.5 Draf laporan otomatis dari WO (C4, Beta 1.9.6)

Saat teknisi menekan **Selesai** di WO (`AlurWorkOrder::aksiTeknisi('selesai')`), **setelah** status WO tersimpan, `App\Services\LaporanDariWorkOrder::buatDraf()` membuat laporan kerja berstatus **`draft`**. Gagal = dicatat di log, WO tetap selesai, tombol lama "Buat laporan kerja" tetap muncul.

- **Saklar:** `laporan_draf_otomatis_wo` di tabel `pengaturan` (bawaan di kode `PengaturanTagihan::DEFAULTS` = `'1'`, keputusan K-1). Diatur di **Pengaturan Umum → Laporan dari work order**. Dimatikan = kembali ke tombol manual; draf yang sudah ada tetap draf biasa.
- **Isi draf** (`LaporanDariWorkOrder::isian`):
  - PIC (`user_id`) = teknisi utama → yang pertama mengambil → yang menekan selesai.
  - Jenis kegiatan dari `JenisPekerjaan::KEGIATAN_LAPORAN` (selain itu `project`). `customer_id` & jenis mitra **kosong** (WO = pelanggan Billing, bukan mitra Gudang).
  - Jam = **sesi kerja terakhir** (log `mulai` terakhir → `selesai_at`), keputusan K-2. Sesi sebelumnya (sempat ditunda) ditulis di keterangan "Dikerjakan juga: …" (format ringkas dan break yang digabung: §10.9). Jam mulai = jam selesai diberi 1 menit agar tidak terbaca 24 jam.
  - Keterangan `[WO-…] jenis - pelanggan (kode)` + deskripsi + "Hasil: catatan teknisi"; alamat dari `WorkOrder::alamatTampil()`.
  - Rekan di `work_order_teknisi` selain PIC di-tag (`teknisi`), `helper = true` bila role user `magang`/`helper` (`HitungKpi::peran`).
  - Rekan yang bergabung **setelah** jam mulai → baris `laporan_kehadiran` (mulai = waktu gabung, selesai = jam selesai, `sumber = 'wo'`). Di form edit tampil tercentang "Beda jam".
  - Kendaraan dan foto kosong: dilengkapi teknisi. Barang juga kosong, kecuali sudah dicatat selama WO dikerjakan (§10.8).
- **Tidak dobel:** WO dikunci (`lockForUpdate`); WO yang sudah punya `laporan_kerja_id` dilewati. Log WO `laporan` dicatat.
- **Tidak menyentuh** tagihan, KPI, antrean approval (hanya `pending`), atau Gudang (stok tetap dipotong saat Accept).
- **Tampilan teknisi:** halaman tugas → tombol **Periksa & kirim laporan** (ke `laporan.edit`); daftar laporan → badge "Dari WO-…" dan "Periksa jam" (WO punya lebih dari satu log `mulai`, dihitung saat tampil, tanpa kolom baru); form edit → kartu pelanggan dari WO (hanya baca).
- **Hati-hati:** pilihan tag di form edit berasal dari daftar teknisi Gudang (`/api/get-teknisi/{id}`). Rekan yang tidak ada di daftar itu akan hilang dari tag saat teknisi menyimpan.

### 10.6 Beranda Kerja (C6, Beta 1.9.8)

Halaman `/beranda-kerja` (`BerandaKerjaController` → `App\Services\AntreanKerja::kartu()`, view `admin/beranda_kerja`): pekerjaan yang menunggu tindakan, satu kartu per antrean. Hanya membaca; tidak ada kolom/tabel baru.

| Kartu | Izin | Hitungan | Tujuan "Buka daftar" |
|---|---|---|---|
| Tiket belum ditangani | tiket | `tiket.status = terbuka` | `/tiket?status=terbuka` |
| Gangguan belum ditindak | tiket | sama dengan badge sidebar | `/gangguan` |
| WO belum diambil | work_order | status `baru` (+ keterangan jumlah urgen) | `/work-order?status=baru` |
| WO ditugaskan / dikerjakan | work_order | status `ditugaskan` + `dikerjakan` | `/work-order?status=berjalan` (filter baru C6; tab lama "Berjalan" = `aktif` tetap) |
| WO ajuan teknisi menunggu persetujuan | work_order | `pengajuan = menunggu`; tampil hanya bila saklar §10.7 menyala atau masih ada yang menunggu | `/work-order?status=ajuan` |
| WO tertunda | work_order | status `tertunda` (+ jadwal ulang teknisi yang belum diputuskan & belum lewat) | `/work-order?status=tertunda` |
| Draf laporan dari WO belum dikirim > 1 hari | work_order | WO `selesai` yang laporannya masih `draft` dan dibuat > 24 jam lalu | daftar 5 teratas di kartu, tiap baris ke detail WO |
| Laporan menunggu persetujuan | laporan.approve | laporan `pending` | antrean approval |
| Laporan dikembalikan untuk revisi | laporan.lihat | laporan `reject` | daftar 5 teratas di kartu (tanpa tautan; Riwayat Laporan hanya memuat `selesai`) |
| Aduan mitra terbuka | penagihan | aduan `baru` + `diproses` | `/aduan` |
| Reimburse menunggu | reimburse | `diajukan` | `/reimburse-admin?status=diajukan` |
| Pembayaran menunggu konfirmasi | pembayaran | pembayaran `pending` | `/pembayaran-admin` |

- Kartu tanpa izin tidak dihitung sama sekali. Hitungan yang gagal (tabel belum ada, dsb.) → kartu disembunyikan dan dicatat di log, halaman tetap terbuka.
- Nama teknisi di daftar diambil dari tabel `users` lokal (tanpa API Gudang) agar halaman cepat.
- Dashboard keuangan lama `/admin` tidak berubah; tombol **Ringkasan keuangan** di Beranda Kerja muncul bagi yang punya izin `dashboard`.
- **Saklar halaman awal:** `beranda_kerja_awal` (`PengaturanTagihan::DEFAULTS` = `'1'`), diatur di **Pengaturan Umum → Tampilan**. Form lama yang tidak mengirim kotak ini tidak mengubah nilainya. Lihat §3.1. Bila menu per modul menyala, alamat ini menampilkan Beranda Modul (§5b).
- **Menambah kartu:** tambahkan entri di `AntreanKerja::definisi()` (kunci, grup, izin, judul, ikon, warna, url, `hitung`). Pastikan hitungannya sama dengan daftar tujuan, dan tambahkan ke `BerandaKerjaTest`.

### 10.7 WO yang diajukan teknisi (`App\Services\PengajuanWo`, Des 2026)

Teknisi yang dihubungi langsung oleh pelanggan membuat WO sendiri dan langsung bekerja. Admin menyetujui WO dan laporannya sekaligus. Dengan begitu tidak ada laporan tanpa tracking pelanggan dan KPI.

- **Saklar:** `laporan_wajib_wo` (`PengaturanTagihan::DEFAULTS` = `'0'` = laporan bebas seperti dulu), di **Pengaturan Umum → Laporan dari work order**. Berlaku untuk semua akun portal teknisi (termasuk magang). Tanpa migrasi, saklar dianggap mati (`PengajuanWo::siap()`).
- **Kolom** `work_order.pengajuan` (`null` = WO biasa, `menunggu`, `disetujui`, `ditolak`), `pengajuan_diputus_oleh`, `pengajuan_diputus_at`, `pengajuan_catatan`.
- **Alur:** Ajukan WO → WO langsung `dikerjakan` → Selesai → draf laporan (§10.5) → kirim → admin **Setujui laporan & WO** (satu klik, jenis pekerjaan bisa dikoreksi). Admin boleh menyetujui WO lebih awal dari halaman WO.
- **Tolak WO** (atau Batalkan): WO `dibatalkan`, laporan `ditutup`, reimburse yang masih diajukan ditolak, tiket dibuka lagi, catatan disiplin/garansi dikecualikan, teknisi dikabari alasannya. Kesalahan kecil: Minta revisi seperti biasa. Cancel laporan mengembalikan WO ke `menunggu`.
- **Pencegah celah KPI:**
  - Pelanggan harus dipilih dari Billing atau mitra terdaftar dan dicek ulang di server. Nama tidak bisa diketik.
  - Pelanggan Billing yang masih punya WO berjalan diarahkan ke WO itu. Untuk mitra dan WO desa hanya ada peringatan.
  - WO menunggu/ditolak tidak dihitung di KPI mana pun (`PengajuanWo::belumSah()`), termasuk revisi laporan dan garansi terhadap teknisi lain. Kecepatan ambil tidak dinilai.
  - Bonus luar jam hanya bila jam mulai **dan** waktu mengajukan di luar jam kerja. Jam mulai mundur paling jauh 24 jam dan ditandai untuk admin (`PengajuanWo::tanda()`).
  - Laporan dari WO mitra terkunci ke mitra itu, dan WO bukan mitra tidak bisa dijadikan laporan mitra.
- **Izin** `POST /work-order/{id}/ajuan/setujui|tolak`: `laporan.approve` atau `work_order`.
- **Hati-hati:** WO yang disetujui setelah periode KPI dikunci tidak ikut terhitung; halaman KPI menampilkan jumlah yang belum diputuskan.
- Laporan dan draf lama tanpa WO tetap bisa diselesaikan dan disetujui. Tes: `PengajuanWoTest`.

### 10.8 Catat barang selama WO dikerjakan (`App\Services\BarangWorkOrder`, Des 2026)

Barang dicatat selagi bekerja, tidak menunggu WO selesai, supaya tidak terlupa di laporan.

- **Saklar:** `catat_barang_wo` (`PengaturanTagihan::DEFAULTS` = `'0'` = alur lama), di **Pengaturan Umum → Form laporan teknisi**. Tanpa migrasi, saklar dianggap mati.
- **Tabel** `work_order_barang`: satu baris per WO per orang (`barang`, `barang_kembali` JSON, termasuk nama barang supaya halaman tugas tidak memanggil Gudang).
- **Alur:** halaman tugas → **Catat barang** (`/tugas/{id}/barang`, popup sama dengan form laporan). Hanya tim WO, hanya selama `ditugaskan`/`dikerjakan`/`tertunda`, dan tiap orang hanya mengubah barangnya sendiri.
- **Selesai:** semua barang tim disalin ke draf laporan atas nama masing-masing (`untukLaporan`). Bila draf otomatis dimatikan, barang terisi di form laporan baru (`untukForm`). Setelah itu barang diubah lewat laporan atau "Jam & barang saya".
- Bila tim belum mencatat barang apa pun, **Selesai** oleh teknisi bertanya "Tidak pakai barang?" dan dijaga juga di server (`tanpa_barang=1`). Jawabannya masuk riwayat WO. Selesai oleh admin tidak bertanya.
- **Stok Gudang tidak disentuh**; tetap dipotong saat Accept. WO mitra tidak memakai barang kembali.
- Log aksi `barang` sengaja tanpa `ke_status`, karena `TutupOtomatis` menghitung lama status dari `ke_status` terakhir.
- Tes: `BarangWorkOrderTest`.

### 10.9 Pekerjaan lama: "Masih dalam proses" dan Break (`App\Services\ProgresWorkOrder`, Des 2026)

- **Saklar:** `wo_proses_break` (`PengaturanTagihan::DEFAULTS` = `'0'` = tombol lama), di **Pengaturan Umum → Form laporan teknisi**. Tanpa kolom `work_order_log.jeda_alasan`, saklar dianggap mati.
- **Masih dalam proses** (aksi `proses`, hanya saat `dikerjakan`, jarak minimal 5 menit): **catatan dan minimal 1 foto wajib**. Menulis log `dikerjakan → dikerjakan`, sehingga batas `TutupOtomatis` dihitung ulang penuh (`kpi_tutup_kerja_jam`) seperti Mulai lagi; jumlah tekan tidak dibatasi. Status, jam mulai, dan jam laporan tidak berubah.
- Batas disiplin `lama_kerja` **tidak** ikut diperbarui: tetap dari `mulai_at`, sama seperti Tunda → Mulai.
- **Tunda** membuka popup:
  - **Break** (alasan `JedaLaporan::ALASAN`, catatan opsional): log `tunda` dengan `jeda_alasan`, status `tertunda`, tombol lanjutnya "Lanjutkan kerja".
  - **Jadwal ulang**: form dan aturan yang sama (foto wajib, `kpi_maks_jadwal_ulang`); kartunya hanya tampil bila popup tidak ada.
- **Laporan** (`LaporanDariWorkOrder::jamKerja`): sesi kerja yang hanya terpisah break digabung, dan break-nya menjadi waktu tunda laporan (`laporan_jeda`, berlaku untuk PIC dan rekan yang ikut jam PIC). Break lebih dari 8 jam (`MAKS_BREAK_JAM`, mis. lanjut besok) tetap menjadi sesi terpisah di keterangan seperti K-2. Bila draf otomatis mati, form laporan baru terisi sama.
- **Keterangan laporan** (`LaporanDariWorkOrder::keterangan`) menjadi ringkas, satu baris per kejadian: `08:00 Mulai: …`, `09:00 Dalam proses: …`, `15:00 Selesai: …` (tanggal hanya ditulis bila berbeda dengan tanggal laporan; tunda biasa / sesi lain = `Ditunda` dan `Lanjut`). Nomor WO, pelanggan, dan break tidak ditulis karena tampil di bagian lain; WO booking memakai deskripsi booking tanpa kontak dan tautan. Teknisi bebas menambah keterangan.
- Daftar laporan menampilkan WO & pelanggan lewat `layouts/partials/wo_laporan` (hanya bila keterangan belum memuat nomor WO), dan pencarian laporan ikut mencari nomor WO / pelanggan / desa (`LaporanKerja::scopeAtauWorkOrder`).
- **Foto** riwayat WO disalin ke foto laporan (`LaporanDariWorkOrder::salinFoto`, berkas terpisah): saat draf dibuat, setelah foto Selesai tersimpan, dan saat laporan dibuat manual dari WO. Foto jadwal ulang tidak ikut.
- **Popup foto** (`public/js/foto-popup.js`, `layouts/partials/foto_popup`, tanpa saklar): tautan `<a data-foto href="…">` dibuka di atas halaman; foto dalam satu `data-foto-grup` bisa digeser. Dipakai untuk semua tautan foto di layout teknisi, admin, dan mitra (WO, laporan, KPI, nota reimburse, bukti bayar, booking mitra, foto profil, bukti izin). Bukti izin berupa PDF tetap di tab baru; foto yang tidak bisa ditampilkan browser (HEIC) diberi tautan "Buka berkas". Tautan foto baru: cukup tambahkan `data-foto`.
- Saklar mati: keterangan format lama (`[WO-…] …`, `Hasil: …`, `Dikerjakan juga: …`) dan foto tidak disalin.
- Tes: `ProgresWorkOrderTest`.

## 11. Gangguan jaringan (pemantau Billing)

**File kunci:** `Services/PantauJaringan`, `Console/Commands/PantauJaringanCommand` (`fsm:pantau-jaringan`), `GangguanController`, `BillingClient::ringkasanMonitoring / klienMonitoring` (API monitoring Billing), `layananOffline` (hanya bila ada aturan profile/paket).
**Tabel:** `gangguan_jaringan`, `gangguan_pengecualian`.

### 11.1 Siklus pemantauan (tiap 5 menit, butuh cron)

```mermaid
flowchart TD
    S[schedule:run → fsm:pantau-jaringan] --> M[GET Billing network/monitoring/summary]
    M --> ST{stale?<br/>pemantauan Billing berhenti}
    ST -- ya --> X[Tidak ada yang dibuat / ditutup;<br/>peringatan di halaman Gangguan]
    ST -- tidak --> C[GET network/monitoring/clients<br/>state=down & not_monitored]
    C --> R[Gangguan router = outage router terbuka di Billing;<br/>pelanggan di router itu ditahan]
    C --> K{Pelanggan dikecualikan?<br/>profile, paket, pengecualian aktif}
    K -- ya --> KX[Tidak dibuat; gangguan lama belum ditindak<br/>→ tindakan 'dikecualikan' (tanpa KPI)]
    K -- tidak --> N[Client down di Billing → down_at = down_since Billing;<br/>tidak lagi down → pulih]
    N --> TG[Telegram ke operator piket yang sedang shift<br/>1 pesan per putaran]
    N --> UI[Menu Gangguan Jaringan + badge]
```

- **Billing yang menilai, web teknisi hanya menyalin** (keputusan owner, Beta 1.9.8.5). Monitoring jaringan dijalankan Billing (`network:health`: cek router MikroTik, masa tenggang client `NETWORK_CLIENT_DOWN_GRACE_MINUTES`, router tidak merespons, dugaan gangguan massal per desa/router). Web teknisi tidak lagi menilai sendiri dari `network/routers` + `network/mappings`; tabel `gangguan_jaringan` tetap ada untuk tindakan operator dan KPI.
- **Endpoint yang dipakai** (hak `network.monitoring.view` atau `network.view`, X-API-Key bawaan sudah cukup):
  - `GET network/monitoring/summary` → `stale`, `last_checked_at`, `outages` (gangguan `router` & `area` yang masih terbuka).
  - `GET network/monitoring/clients?state=down` → client down + `down_since`; `state=not_monitored` → suspend / isolir / pelanggan arsip / secret disabled.
- **Aturan salin:**
  - Router: satu gangguan per outage router terbuka di Billing, `down_at` = `started_at`. Outage selesai di Billing → pulih.
  - Pelanggan: `down_at` = `down_since` Billing (bukan jam diperiksa). Tidak lagi down → pulih, **kecuali** routernya masih down di Billing (ditahan) atau layanannya kini `not_monitored` → status `berakhir`, tindakan `dikecualikan` (bila belum ditindak) dengan catatan `PantauJaringan::CATATAN_TIDAK_DIPANTAU`, tidak dinilai KPI.
  - `stale = true` → tidak ada yang dibuat / ditutup; halaman Gangguan menampilkan "Data monitoring Billing belum diperbarui".
  - Outage `area` (dugaan gangguan massal) ditampilkan sebagai banner merah di halaman Gangguan (cache `fsm:pantau:billing`), tidak dibuat baris gangguan.
  - Billing belum punya API monitoring (404) / mati → error, tidak ada yang diubah. **Billing harus dideploy lebih dulu.**
- `kpi_pantau_router_menit` tidak dipakai lagi (Billing yang menentukan router down). `kpi_pantau_kecuali_suspend` praktis tidak berpengaruh karena Billing tidak memantau layanan suspend/isolir.
- Jam dari Billing dikirim dalam UTC (`…Z`) dan dikonversi ke `app.timezone` (WIB) sebelum disimpan. Sebelum revisi C6 (1.9.8.2) `down_at` gangguan router tersimpan 7 jam lebih awal (data lama tidak diubah).
- Dari halaman admin bisa dijalankan manual: tombol **Periksa sekarang** (`periksa`) → `PantauJaringan::jalankan()`; membuka halaman memanggil `jalankanBilaPerlu()` bila putaran terakhir > 5 menit.

### 11.2 Tindakan operator (`PantauJaringan::tindak`)

| Aksi form | `tindakan` tersimpan | Keterangan |
|---|---|---|
| `buat_tiket` | tiket | Membuat tiket dari gangguan |
| `tautkan_wo` | work_order | Tautkan ke WO baru/yang ada |
| `bukan_gangguan` | bukan_gangguan | Wajib alasan (modem dimatikan, listrik padam). **Bila masih down** (`GangguanJaringan::bisaDitindakLanjut`), baris bisa dicentang lagi dan dibuatkan tiket / ditautkan WO (revisi C6): `respon_at` diisi waktu "bukan gangguan" (KPI tanggap pertama tidak berubah), alasan lama disimpan di catatan, audit `gangguan.tindak_lanjut` |
| `sengaja` | sengaja | Sengaja dimatikan (alasan); dinilai sebagai tindakan biasa, tidak merusak KPI |
| `jadwalkan` | (jadwal tindak lanjut) | Pelanggan tidak di rumah: penjadwalan = tanggapan pertama; bila sampai jam jadwal masih down, tindak lanjut dinilai lagi mulai jam jadwal |
| (otomatis) | dikecualikan | Dari aturan pengecualian, tidak dinilai |

### 11.3 Pengecualian

- **Otomatis via Pengaturan KPI:** `kpi_pantau_kecuali_suspend` (lewati suspend/terisolir), `kpi_pantau_kecuali_profile`, `kpi_pantau_kecuali_paket` (daftar dipisah koma).
- **Di muka per pelanggan** (`gangguan_pengecualian`, `tambahPengecualian`): sengaja dimatikan / tidak di rumah sampai tanggal tertentu. Bisa dicabut. Saat pengecualian berakhir dan pelanggan masih down, gangguan lama diakhiri dan gangguan baru dibuat agar ditindak lagi.

### 11.4 Notifikasi Telegram (RANCANGAN Tahap 5b)

- Penerima: **operator piket** (`operatorPiket()` = pengguna yang skema KPI-nya memuat keluarga `kantor`) yang **sedang shift** menurut `JadwalKerja::bertugas`. Bila tidak ada yang shift / hari off, pesan ke semua operator piket + admin, dengan catatan ada bonus KPI di luar jam kerja. Admin tetap menerima pesan router / gangguan massal. `kpi_notif_gangguan = 0` = perilaku lama (hanya admin).
- Saklar: `kpi_notif_gangguan` (1/0). Pengingat bila belum ditindak setelah `kpi_notif_ingat_persen` % target (0 = mati).
- Pesan dirangkum per router; ≥ `kpi_pantau_massal` pelanggan di satu router ditandai MASSAL.

---

### 11.5 Monitoring jaringan NMS (`/nms`, Des 2026)

Modul terpisah dari pemantau gangguan Billing di atas: web teknisi sendiri memantau **router core & distribusi, ISP per router, dan acuan internet**
dengan kredensial **hanya baca** (ping dari server + SNMP read-only; tidak memakai akses write Billing/router). Rancangan lengkap, aturan analisis, dan langkah deploy: [`RANCANGAN-NMS.md`](RANCANGAN-NMS.md).

- **Saklar** `NMS_AKTIF` (`config/nms.php`, bawaan `false`): mati = menu tersembunyi, halaman "Modul belum aktif", `nms:kumpulkan` langsung selesai.
- **Kode:** `app/Nms` (probe `ProbePing`/`ProbeSnmp` + driver `PingSistem`/`SnmpExt`, `Pengumpul`, `Analisis`, `PencatatKejadian`, `Rangkuman`, `Grafik`), `Http/Controllers/Nms/{NmsController, KelolaNmsController}`, view `resources/views/nms/*` (layout gelap sendiri).
- **Tabel:** `nms_perangkat`, `nms_interface`, `nms_tautan`, `nms_sampel` (mentah 48 jam), `nms_rollup` (jam 35 hari, hari 400 hari), `nms_kejadian`.
- **Izin (dua sisi):** sisi **router** `nms.lihat` (ringkasan, peta jaringan, detail + grafik, riwayat, mitra) dan `nms.kelola` (perangkat, link, posisi peta, notifikasi, kredensial, Periksa sekarang); sisi **pelanggan PPPoE** `nms.pelanggan.lihat` (Pelanggan PPPoE, peta pelanggan) dan `nms.pelanggan.kelola` (Kelola ODP & pelanggan, posisi peta pelanggan). Role yang hanya punya sisi pelanggan masuk NMS langsung ke Pelanggan PPPoE. Migrasi `2027_01_12_100010` memberi izin pelanggan ke role lama (nms.lihat/kelola → pelanggan.lihat, nms.kelola → pelanggan.kelola) supaya aksesnya tidak hilang. Prefix route `/nms` karena `/admin/{id}` sudah dipakai.
- **Status:** `up` / `peringatan` / `down` / `terdampak` (tak terjangkau karena semua tetangga di peta mati) / `unknown`. Link putus tanpa router mati = "ring terbuka". ISP utama tidak membawa trafik dan backup membawa = `failover`. Semua acuan gagal = internet putus.
- **Tahap 1b – uji internet per ISP** (saklar `NMS_PROBE_MIKROTIK`, bawaan `false`): router induk mem-ping 8.8.8.8 lewat jalur tiap ISP memakai user API MikroTik **khusus baca** (`read,api,test`; `NMS_MIKROTIK_USER/PASSWORD`). Gateway menjawab tapi internet gagal = ISP down.
- **Grup peta & comment interface NMS:** perangkat punya `grup` (room di peta, bisa diciutkan jadi satu node); comment interface MikroTik (ifAlias) tampil saat memilih interface link dan di tooltip garis peta. Detail: RANCANGAN-NMS.
- **Ping antar-link NMS:** dengan API MikroTik aktif, router ujung A ping IP ujung B lewat interface link tiap putaran; gagal padahal kedua router hidup = link putus. Saklar `NMS_PING_LINK` + per link. Detail: RANCANGAN-NMS.
- **Mitra dedicated NMS** (`/nms/mitra`, saklar `NMS_MITRA_AKTIF`, bawaan `false`): layanan dedicated IP statis dari Billing (`type=dedicated`, key NMS read-only), VLAN dicocokkan otomatis lewat subnet IP interface router (atau manual), bandwidth & kuota dari interface VLAN, ping dari server, kejadian `mitra_down`. Tabel `nms_mitra*`. Detail: RANCANGAN-NMS.
- **Kredensial NMS dari web:** key Billing NMS, token bot Telegram, user/password API MikroTik bisa diisi di `/nms/kelola` (`KredensialNms`, tabel `pengaturan` kunci `nms_kred_*`, terenkripsi APP_KEY, tidak pernah ditampilkan ulang, audit tanpa nilai). Nilai web didahulukan; kosong = `.env`. Ganti APP_KEY = isi ulang dari web.
- **Notifikasi Telegram NMS:** aktif/nonaktif & chat tujuan diatur di `/nms/kelola` (bawaan nonaktif, kunci `pengaturan.nms_notif_*`), dikirim lewat bot sendiri `NMS_TELEGRAM_BOT_TOKEN` (scheduler tidak punya token Gudang). Ada tunda anti-kedip dan kabar pulih.
- **Tahap 2/3 – pelanggan PPPoE** (`/nms/pppoe`, saklar `NMS_PPPOE_AKTIF` dan `NMS_PING_PELANGGAN`, bawaan `false`): bandwidth, kuota harian/bulanan, grafik & live per pelanggan dari interface `<pppoe-user>` router distribusi; ping kualitas ke IP PPPoE. Nama/IP pelanggan dari Billing lewat Klien API **khusus baca** `NMS_BILLING_API_KEY` (bukan `BILLING_API_KEY`). Tabel `nms_pppoe`, `nms_pppoe_sampel`, `nms_pppoe_rollup`.
- Data diambil hanya oleh scheduler (bukan saat halaman dibuka), kecuali grafik live yang dibuka manual. Tes: `NmsTest`.

## 12. KPI & skema KPI

**File kunci:** `Services/Kpi/HitungKpi` (teknisi + perakit nilai), `Services/Kpi/HitungKpiOperator` (tugas kantor), `Services/Kpi/SkemaKpi`, `Services/Kpi/PengaturanKpi`, `Services/Kpi/JamKantor`, `KpiController`, `KpiSkemaController`, `KpiSayaController`, view `admin/kpi/*` (rincian generik: `admin/kpi/partials/rincian.blade.php`).
**Tabel:** `kpi_periode`, `kpi_nilai`, `kpi_skema`, `kpi_skema_user`, `pengaturan` (kunci `kpi_*`).

### 12.1 Siapa dinilai dengan apa (`SkemaKpi`)

```mermaid
flowchart LR
    U[Pengguna] --> X{Ada pengecualian<br/>kpi_skema_user?}
    X -- skema lain --> S2[Skema itu]
    X -- tidak dinilai --> N[Tidak dinilai]
    X -- tidak ada --> R{Role-nya ada di<br/>skema aktif?}
    R -- ya --> S1[Skema role]
    R -- tidak --> N
```

- Satu role hanya boleh di **satu** skema aktif. Pengecualian per orang wajib alasan, diaudit, dan orangnya dikabari Telegram.
- Halaman Skema KPI menyembunyikan pengguna yang role-nya tidak dibebani KPI (tombol "tampilkan semua" untuk melihatnya). Menu *KPI Saya* hanya muncul bila `SkemaKpi::dinilai`.
- Skema terkunci kodenya setelah dibuat; skema yang sudah dipakai tidak bisa dihapus (nonaktifkan saja).

**Komponen** (`SkemaKpi::KOMPONEN`, bobot dalam skema harus berjumlah 100):

| Keluarga | Komponen | Ukuran |
|---|---|---|
| lapangan | kecepatan | WO diambil sendiri ≤ target (menit jam kerja shift) |
| lapangan | penyelesaian | Poin WO selesai (bobot jenis × kesulitan × porsi tim) dibanding tertinggi |
| lapangan | jadwal | WO berjadwal selesai ≤ jadwal + durasi standar |
| lapangan | kualitas | Tanpa tiket dibuka kembali, revisi laporan, aduan mitra |
| kantor | respon | Gangguan/tiket ditindak ≤ target (menit jam kerja) |
| kantor | volume | Jumlah tindakan dibanding tertinggi |
| kantor | kualitas_op | Tanpa aduan terbukti & tiket tutup-buka ulang |
| kehadiran | kehadiran | Hari hadir ÷ hari wajib absensi (`Services/Kpi/HitungKpiAbsen`, docs/RANCANGAN-ABSENSI.md §9e) |
| kehadiran | ketepatan | Hari masuk tanpa telat ÷ hari hadir; pengurangan & bonus `kpi_absen_*` |

Aturan nilai per skema (`SkemaKpi::NILAI`) menimpa pengaturan global bila diisi; kosong = ikut *Pengaturan KPI* (`PengaturanKpi::DEFAULTS`, label di `PengaturanKpi::LABEL`).

### 12.2 Siklus periode

```mermaid
stateDiagram-v2
    [*] --> draf: Hitung periode (YYYY-MM)
    draf --> draf: Hitung ulang / koreksi admin (wajib alasan) / atur porsi WO
    draf --> terkunci: Kunci → insentif = nilai × kpi_rupiah_per_poin
```

- Nilai = Σ(komponen × bobot) + bonus luar jam (dibatasi `kpi_bonus_maks`) − pengurangan; tidak pernah < 0.
- **Kerja tim**: sesama teknisi dibagi rata, helper/magang `kpi_persen_helper` %; admin bisa mengganti porsi per WO (wajib alasan, `aturPorsi`).
- **Waktu dihitung menurut jadwal kerja masing-masing** (`JadwalKerja`), bukan jam kantor tetap. Pengguna tanpa jadwal memakai jam kantor global (`kpi_kantor_*`).
- Tugas kantor yang **terlewat** (tidak ditindak sama sekali) dibebankan hanya ke operator piket yang sedang bekerja selama tugas itu terbuka, sebanding menit kerjanya. Shift yang sudah habis / belum datang tidak kena.
- Tidak dinilai: gangguan dikecualikan, pelanggan pulih sendiri sebelum target, jadwal ulang WO yang sah, periode sebelum `kpi_mulai_periode`.
- WO yang diajukan teknisi baru dihitung setelah disetujui admin (§10.7).
- `kpi_rupiah_per_poin = 0` → KPI tidak memengaruhi gaji.

**Hati-hati:** periode terkunci tidak berubah oleh perubahan skema/pengaturan. Perubahan rumus hanya berlaku saat periode draf dihitung ulang.

### 12.3 Performa pengerjaan teknisi (`App\Services\Performa`, `/performa-teknisi`, Des 2026)

- Analisis kecepatan per orang pada pekerjaan serupa, termasuk dari kerja tim, dan perkiraan lama tarik kabel. **Terpisah dari KPI**: tidak memengaruhi nilai, gaji, atau notifikasi, dan **teknisi tidak boleh diberi tahu** (jangan tampilkan di portal teknisi).
- **Izin:** `performa.lihat`, tidak dimiliki role bawaan (superadmin dan role ber-izin `*` otomatis bisa). Tanpa migrasi, hanya membaca laporan `selesai`.
- Kesimpulan cepat / lama hanya tampil bila uji akurasi pada filter itu minimal 80%.
- **Disiplin kerja** (`DisiplinTeknisi`): kehadiran dari `HitungKpiAbsen` dan catatan disiplin WO, nilai 0–100 terpisah dari nilai KPI. Hanya mengikuti filter periode.
- Aturan, rumus, dan hasil uji: [RANCANGAN-PERFORMA.md](RANCANGAN-PERFORMA.md).
- **Rekap bulanan** (`/rekap-tim`, `RekapTim`, tombol *Rekap / PDF* di KPI dan Performa Teknisi): KPI + performa satu bulan dalam halaman A4 mendatar, dicetak / disimpan PDF lewat browser (tanpa paket PDF). Bagian KPI untuk izin `gaji`, bagian performa untuk `performa.lihat`; insentif hanya tampil bila dicentang. KPI magang tidak termasuk.
- Tes: `PerformaTeknisiTest`, `RekapTimTest`.

---

## 13. Jadwal kerja, shift, cuti/izin

**File kunci:** `Services/JadwalKerja` (pembaca), `Services/RosterJadwal` (pengisi), `JadwalKerjaController`, `JadwalSayaController`, `ShiftKerjaController`, `HariLiburController`, `IngatJadwalCommand` (`fsm:ingat-jadwal`).
**Tabel:** `shift_kerja`, `jadwal_kerja_pola` (mingguan), `jadwal_kerja_tanggal` (per tanggal), `pengajuan_izin`, `hari_libur`.

### 13.1 Sumber jam kerja satu orang pada satu tanggal (`JadwalKerja`)

1. `jadwal_kerja_tanggal`: tukar shift / libur / cuti oleh admin, pengajuan yang disetujui, atau jam hadir sebenarnya (`sumber = absensi`).
2. `jadwal_kerja_pola`: jadwal tetap mingguan (shift per hari ISO), kecuali tanggal di menu Hari Libur.
3. Belum punya jadwal sama sekali: jam kantor global dari Pengaturan KPI.

Shift yang melewati tengah malam dihitung sampai esok hari. Dipakai oleh KPI (§12), notifikasi gangguan (§11.4), dan **jam normal tagihan per orang** (§7.1a).

### 13.2 Mengisi jadwal (`RosterJadwal`)

- Nilai sel: `shift:ID`, `libur`, `cuti`, `izin`, `sakit`, atau `pola` (kembali ke jadwal tetap). Huruf CSV: `L C I S -`.
- Cara isi: kalender (satu tanggal untuk banyak orang), batch rentang tanggal + hari, impor/ekspor CSV (Excel).
- Nilai yang sama dengan pola tidak disimpan (tabel tetap ringkas). Baris dari absensi / pengajuan disetujui **terkunci**.

### 13.3 Pengajuan cuti/izin/sakit

```mermaid
stateDiagram-v2
    [*] --> menunggu: staf ajukan di Jadwal Saya (izin & sakit wajib bukti)
    menunggu --> disetujui: admin setujui → tanggal ditulis ke jadwal (terkunci)
    menunggu --> ditolak: admin tolak (wajib catatan)
    menunggu --> dibatalkan: staf batalkan
```

Pengingat jadwal esok hari dikirim ke Telegram staf berjadwal pada jam `kpi_jadwal_ingat_jam` (kosong = mati), sekali per hari.

---

## 14. Pendukung: gaji, notifikasi, chat, audit, sesi

| Modul | File | Catatan |
|---|---|---|
| Item gaji | `ItemGajiController`, `item_gaji` | `jenis` tambah/potong, `metode` tetap/per_jam/per_pekerjaan, `sifat` |
| Gaji default (menu **Gaji Staff**) | `GajiDetailDefaultController`, `gaji_detail_default` | Per teknisi (khusus) atau per role (default). Sumber tarif tagihan, bukan pembayaran gaji. Lihat §14b |
| Rekap gaji lama | `GajiStaffController`, `gaji_staff`, `gaji_detail` | Belum pernah dipakai (tidak ada kode yang mengisi); `/gaji-staff` diarahkan ke Gaji Staff |
| Biaya customer | `BiayaController`, `biaya` | Tarif, jarak tempuh & batas KM transport per mitra; wajib ada sebelum laporan mitra di-approve |
| Hari libur | `HariLiburController`, `hari_libur` | Dipakai tagihan (lembur libur), jadwal, jam kantor |
| Jenis pekerjaan | `JenisPekerjaanController`, `jenis_pekerjaan` | Tingkat kesulitan, durasi standar, bobot KPI WO |
| Notifikasi | `NotifikasiService` | Lonceng navbar; status baca per user mulai `PER_USER_SEJAK`. Teknisi/helper (Beta 1.9.8.7, `itemTugasWo`): tiap WO berstatus `ditugaskan` miliknya = 1 item (URGEN di atas, buka `tugas.show`) + 1 item "Pekerjaan belum diambil" (WO `baru` tanpa penugasan). Berbasis status: hilang sendiri setelah tugas dikerjakan / diambil. Telegram saat ditugaskan (`AlurWorkOrder::kabari`) tetap seperti dulu |
| Chat laporan | `ChatLaporanController`, `chat_laporan`, `chat_laporan_reads` | Balasan & mention (mention → Telegram) |
| Pusat notifikasi (Beta 1.9.9.1) | `PusatNotifikasi`, `PusatNotifikasiController`, tabel `notifikasi` | Riwayat per user, disimpan 90 hari. **Telegram:** setiap `SendTelegramNotification` yang dibuat dicatat untuk user yang `users.id_telegram`-nya sama (baris pertama = judul, tanpa tag HTML; tautan pertama = url; chat tak dikenal/grup dilewati; pesan sama dalam 60 detik tidak dobel; argumen ke-4 `false` = jangan catat). **Komentar laporan:** pembuat, tim, peserta diskusi sebelumnya, dan yang di-@mention (jenis `mention`), kecuali penulis. Akun nonaktif tidak dicatat. Membuka diskusi laporan menandai riwayat komentarnya dibaca. Tautan komentar (lonceng, riwayat, Telegram mention) = `notifikasi.laporan`: admin berizin `laporan.lihat` → `laporan-admin.show`; teknisi → `laporan.index`; mitra (laporan selesai) → `laporan-mitra.index`; lainnya → pusat. Semua dengan `?diskusi=ID` yang membuka live chat otomatis (`chat-laporan.js`). Modal chat punya tombol **Lihat laporan** (halaman detail admin / modal detail teknisi & mitra); modal detail teknisi & mitra punya tombol **Komentar**. Lonceng: "Lihat semua notifikasi" + jumlah riwayat belum dibaca (tidak ditambah ke angka lonceng) |
| Audit log | `Services/Audit`, `AuditLogController`, `audit_log` | `Audit::catat(aksi, model, id, ringkasan, sebelum, sesudah)`; hanya baca |
| Role & akses | `PeranController`, `peran`, `peran_user` | §3 |
| Sesi idle | `IdleTimeout`, `sesi-idle.js` | §3.2 |
| Telegram | `sendMessage`, `sendMessageAdmin`, `sendPhoto*` di helpers → `SendTelegramNotification` → Gudang `/api/send-message` | User tanpa `id_telegram` dilewati |

### 14a. Panduan (`/panduan`, Des 2026)

- **Isi di satu tempat:** `config/panduan.php` (topik, langkah, tips, FAQ, sinonim pencarian, tur). Ubah teks di sana; view tidak perlu disentuh. Tiap topik punya `untuk` (portal, izin salah satu, `superadmin`, `peran`), `tautan` (tombol "Buka halamannya", ikut disaring izin + `Route::has`), `bantuan` (pola nama route untuk tombol **?**), dan `tur` opsional.
- **Penyaring:** `App\Services\Panduan` (`topik`, `faq`, `boleh`, `topikUntukRute`). Aturan sama dengan sidebar: izin lewat `HakAkses::punyaSalahSatu`; Role & Akses / Integrasi Finance hanya role `superadmin`; tautan absensi hanya saat absensi aktif, tautan Pesan hanya bila `PesanPribadi::bolehPakai`. Hanya membaca config & sesi, tanpa tabel baru.
- **Route:** `GET /panduan` (`panduan.index`, `auth.api`, semua portal), `PanduanController` memilih layout sesuai portal. Menu **Panduan** di grup *Akun Saya* ketiga sidebar.
- **Tombol ?:** di `layouts/partials/navbar.blade.php` (`#panduan-bantuan`) menuju `/panduan#<topik>` bila route halaman cocok dengan `bantuan`, selain itu ke `/panduan`.
- **Pencarian (browser, `public/js/panduan.js`):** menyaring judul, ringkasan, langkah, tips, kata kunci + sinonim sambil mengetik, menyorot kata (`<mark>`), mengurutkan hasil (kata asli & judul lebih tinggi), saran "Maksud Anda" (jarak edit ≤ 2) dan daftar topik bila kosong. `?q=` dan `#topik` bisa dibagikan (tombol *Salin tautan*).
- **Tur (`public/js/panduan-tur.js`, buatan sendiri tanpa library):** dimuat di semua halaman lewat navbar. Tombol *Tunjukkan di halaman* menitipkan langkah di `sessionStorage` lalu membuka halaman tujuan; tur hanya berjalan bila alamat halaman sama. Elemen yang tidak ada / tersembunyi dilewati. Selektor `@rute:nama` = tautan menu sidebar ke route itu.
- Tes: `tests/Feature/PanduanTest.php` (tampil per role, saringan topik & tautan, route di config valid, menu & tombol ?).

### 14b. Gaji staff, item gaji, dan persetujuannya (Des 2026)

- **Pemilik baris** (`Services/PemilikGaji`): `teknisi_id` atau `role`. Gudang hanya mengirim teknisi & helper **aktif**, jadi gaji milik akun nonaktif, pindah role, atau terhapus tampil di kartu **Di luar daftar staff**; dulu tidak terlihat dan mengunci item gajinya.
- **Item gaji:** status aktif hanya menentukan apakah item bisa dipilih untuk gaji baru; gaji yang sudah dipasang tetap dihitung. Item dihapus hanya bila tidak dipakai (foreign key-nya `cascade`, jadi pengecekan di `ItemGajiController@destroy` tidak boleh dilewati); pesan gagal menyebut pemakainya. `ItemGaji::aktif` di-cast boolean: jangan dibandingkan dengan `=== 1`.
- **Kosongkan** (`gaji-default.kosongkan`) menghapus semua baris satu pemilik, termasuk yang nonaktif / Rp 0.
- **Dampak tagihan (dua mesin sama):** gaji khusus aktif menang atas gaji role, **termasuk bila totalnya Rp 0** (biaya jasa Rp 0). Tanpa gaji khusus & gaji role, laporan orang itu tidak bisa di-Accept.
- **Persetujuan (`Services/PersetujuanGaji`)**: saklar `gaji_perlu_persetujuan` di Pengaturan Umum (hanya superadmin / owner), default `0` = langsung berlaku.

| Tindakan (saklar aktif) | Pemegang izin `gaji` | Superadmin / owner |
|---|---|---|
| Tambah, ubah, hapus, kosongkan gaji orang / role | diajukan, alasan wajib | langsung |
| Ubah "Dipakai untuk tagihan" pada item yang sedang dipakai | diajukan, alasan wajib | langsung |
| Nama, status, nominal contoh item; tambah / hapus item yang tidak dipakai | langsung | langsung |

- Semua perubahan gaji wajib lewat `PersetujuanGaji`. Tabel `pengajuan_gaji` = pengajuan sekaligus riwayat (perubahan langsung juga dicatat). Gaji lama berlaku sampai disetujui; bila datanya berubah sejak diajukan, pengajuan tidak bisa disetujui.
- Superadmin & owner (role efektif, termasuk dari `peran_user`) dikabari lewat Telegram, lonceng, dan Beranda Kerja. **Nominal tidak ditulis** di Telegram dan audit log karena bisa dibaca orang tanpa izin `gaji`.
- **`php artisan gaji:bersihkan-sisa --coba`** menampilkan semua baris yang mengunci item gaji. Tanpa `--coba`: setelah konfirmasi menghapus baris tanpa pemilik dan milik akun nonaktif yang tidak ikut laporan belum disetujui; salinannya di `storage/app/cadangan-gaji/`.
- Tes: `GajiStaffTest`, `PersetujuanGajiTest`.

---

## 15. Aturan production: cara menambah fitur dengan aman

Web ini **sudah production**. Setiap push ke `master` harus aman untuk data dan alur yang sudah berjalan.

**Database**
- Perubahan selalu **aditif**: tabel baru, kolom baru `nullable` atau ber-default. Jangan mengubah kolom lama menjadi `NOT NULL`, jangan rename/drop kolom yang masih dibaca — data production bisa berisi `null`.
- Migration harus aman dijalankan ulang (`Schema::hasTable` / `hasColumn` sebelum membuat).
- Kode membaca kolom/tabel baru dengan pengecekan (`LaporanKerja::adaKolomJenisMitra()`, `KehadiranLaporan::tersedia()`), supaya kode baru tetap jalan bila migrasi belum dijalankan.
- Field wajib baru: wajibkan **di form/validasi untuk data baru saja**, tampilkan "Belum diisi" untuk data lama.

**Kode**
- Fitur berisiko dibungkus `try/catch` + `Log::info`, terutama panggilan Billing, Gudang, Telegram.
- Perilaku baru di belakang saklar pengaturan dengan default = perilaku lama (contoh `tagihan_baru_aktif`).
- Perubahan status WO hanya lewat `AlurWorkOrder`; tindakan gangguan hanya lewat `PantauJaringan::tindak`; jadwal hanya lewat `RosterJadwal`.
- Route admin baru wajib `izin:...`. Menu baru di sidebar wajib dicek izinnya.
- Aksi penting → `Audit::catat`.
- Jangan mengubah JS global (`main_js.blade.php`) tanpa memeriksa semua halaman yang memakai elemen yang sama.

**Jika perubahan terpaksa tidak kompatibel** (mengubah data lama, menghapus kolom, mengubah rumus tagihan yang sudah berjalan): tulis dulu alasannya dan rencana migrasinya, minta persetujuan, baru kerjakan.

**Setelah mengubah:** perbarui dokumen ini (modul terkait) dan, bila ada keputusan desain, tambahkan bagian di `RANCANGAN-FSM.md` lengkap dengan langkah deploy.

---

## 16. Scheduler, deploy, pengujian

### 16.1 Scheduler (`app/Console/Kernel.php`)

| Perintah | Jadwal | Fungsi |
|---|---|---|
| `fsm:pantau-jaringan` | tiap 5 menit, `withoutOverlapping(10)` | §11 |
| `fsm:ingat-jadwal` | tiap 15 menit (kirim sekali per hari pada jamnya) | §13.3 |
| `fsm:tutup-otomatis` | tiap 5 menit, cadangan bila tidak ada yang membuka web (tanpa Telegram) | §10.2b |
| `nms:kumpulkan` | tiap 5 menit, `withoutOverlapping(10)`, background | §11.5: ping + SNMP + analisis ring (saklar `NMS_AKTIF`) |
| `nms:rangkum` | tiap jam menit 7 | §11.5: rollup jam/hari + hapus sampel lama |
| `bersihkan-notifikasi` (closure) | harian 02:30 | hapus riwayat pusat notifikasi > 90 hari |
| `detak-scheduler` (closure) | tiap menit | menulis cache `sistem:detak-scheduler`; dibaca halaman Status Server untuk tahu cron masih jalan |

Server production wajib punya cron:

```
* * * * * cd /path/ke/web && php artisan schedule:run >> /dev/null 2>&1
```

Tanpa cron, gangguan hanya diperiksa saat admin menekan tombol Periksa.

### 16.1a Status Server (`KondisiServer`, Beta 1.9.9.4)

Menu **Status Server** (izin `sistem.status`, kelompok Sensitif; superadmin/owner otomatis) menampilkan apa yang kurang di server agar web berjalan normal. Hanya membaca, tidak mengubah apa pun. Setiap baris: status (Perlu diperbaiki / Disarankan / Normal / Info), kondisi, dan saran perintah perbaikannya.

| Grup | Yang diperiksa |
|---|---|
| PHP | versi ≥ 8.1; ekstensi wajib (ctype, curl, dom, fileinfo, filter, hash, json, mbstring, openssl, pcre, pdo, pdo_mysql, session, tokenizer, xml); disarankan (gd & exif untuk foto kendaraan, opcache, zip, intl); `upload_max_filesize` ≥ 5M, `post_max_size` ≥ 40M, `max_file_uploads` ≥ 10, `memory_limit` ≥ 256M; zona waktu |
| Aplikasi | APP_KEY, APP_DEBUG di production, APP_URL vs alamat yang dibuka, folder storage & bootstrap/cache bisa ditulis, tautan `public/storage`, paket di `composer.lock` vs `vendor` (kurang / beda versi), migrasi belum dijalankan, cache config/route |
| Database | koneksi & versi, ukuran |
| Penyimpanan | sisa disk (< 1 GB / 5% = masalah, < 5 GB / 15% = saran), ukuran foto upload & log (dihitung paling sering tiap 30 menit; "Periksa ulang" menghitung ulang) |
| Layanan latar | cache, cron (`detak-scheduler` > 5 menit = berhenti), antrean (sync / database: tugas tertahan > 10 menit = worker mati), `failed_jobs` |
| Koneksi API | Gudang (`/api/user` dengan token sesi; 401 = token kedaluwarsa, bukan server mati; > 2 detik = lambat), Billing + kesegaran monitoring jaringan |

**Panduan server (popup).** Tombol *Panduan server* di kanan atas membuka popup berisi ringkasan server (OS, web server, PHP web & CLI, php.ini, user web, folder, database tanpa password), letak direktori penting (.env, log, storage, php.ini, pool PHP-FPM, situs Nginx/Apache, crontab), perintah Debian/Ubuntu siap salin yang sudah terisi path server ini (paket PHP, izin folder, blok Nginx, deploy, cek layanan), dan tab Scheduler dengan unduhan `pasang-scheduler.sh` (`status-server.skrip-cron`). Arahan scheduler di halaman hanya muncul selama cron belum berjalan normal (`KondisiServer::statusScheduler()`); setelah normal, panduan tetap ada di popup. Isi disusun `App\Services\PanduanServer` + `PanduanCron` (sama dengan web gudang & billing); web tidak menjalankan perintah apa pun.

**Tiga web satu server & reboot (20 Des 2026).** Skrip/perintah crontab hanya mengganti baris milik folder web ini (penanda `cd <folder> && `); dulu `grep -v 'schedule:run'` menghapus scheduler gudang/billing di user `www-data` yang sama. Skrip juga mengaktifkan cron saat boot dan menambah `@reboot sleep 60 && cd <folder> && php artisan schedule:clear-cache` supaya kunci `withoutOverlapping` yang tertinggal saat server mati tidak menahan tugas. Bila skrip lama pernah dipakai, jalankan ulang skrip baru di ketiga web.

**Fungsi PHP dimatikan (20 Des 2026).** Server produksi sering mematikan `php_uname`, `gethostname`, `php_ini_loaded_file`, `disk_*`, `posix_*` lewat `disable_functions`; dulu memanggilnya membuat halaman error 500. Sekarang dipanggil lewat `PanduanServer::aman` / `function_exists` (hasil "tidak tersedia"), dan bila popup tetap gagal disusun `StatusServerController@panduanAman` mencatatnya ke log lalu halaman tampil tanpa tombol Panduan server.

### 16.2 Checklist deploy (setiap rilis)

1. Backup database production.
2. `git pull` dari remote `skytama` branch `master`.
3. `composer install --no-dev` (bila `composer.lock` berubah).
4. `php artisan migrate --force` — semua migrasi aditif. **Jalankan segera setelah kode baru terpasang** (atau dalam mode pemeliharaan): sejak `2027_01_16_*` halaman tagihan, pembayaran, dan pencairan membutuhkan kolom barunya.
   Bila muncul catatan bahwa index unik `penjualan.penjualan_id` dilewati karena ada data ganda, jalankan `php artisan finance:cek` untuk melihat id-nya.
5. `php artisan config:clear`, `php artisan route:clear`, `php artisan view:clear`.
   Rilis kantor keberangkatan (`2027_01_24_100000`): tagihan mitra tidak berubah sampai saklar **Kantor cabang** di Pengaturan Tagihan dihidupkan; sebelum itu periksa penanda **kantor pusat** di Absensi → Area kerja, isi titik & jarak cabang di *Biaya*, kantor tetap staf bila perlu, dan penyusutan per km kendaraan pribadi di *Kendaraan* (angka ini juga masuk tagihan mitra). PIC magang ditunjuk admin magang di Absensi Magang → PIC kantor (`2027_01_26_100000`, `2027_01_27_100000`).
6. Pastikan cron `schedule:run` aktif.
7. Pastikan `.env` berisi `BILLING_API_URL` & `BILLING_API_KEY` (diisi sendiri oleh pemilik server, tidak pernah di-commit).
8. Cek cepat: login tiap portal, buka antrean laporan, Gangguan Jaringan → Periksa.

> Sejak perbaikan P0 (Des 2026) semua alamat Gudang dibaca lewat `config('api.base_url')`, jadi `php artisan config:cache` aman. Setelah mengubah `.env`, jalankan `php artisan config:clear` (atau `config:cache` lagi) agar nilai baru terbaca.

### 16.2a Verifikasi deploy di server (centang satu per satu)

Jalankan di folder web pada server production, setelah langkah 16.2.

| # | Periksa | Perintah / cara | Hasil yang benar |
|---|---|---|---|
| 1 | Versi kode | `git log --oneline -1` | Commit terbaru `skytama/master` |
| 2 | Semua migrasi sudah jalan | `php artisan migrate:status` | Tidak ada baris `Pending` |
| 3 | Jadwal terdaftar | `php artisan schedule:list` | `fsm:pantau-jaringan` (5 menit) dan `fsm:ingat-jadwal` (15 menit) |
| 4 | Cron aktif | `crontab -l` (user web server) | Ada baris `* * * * * … php artisan schedule:run` |
| 5 | Billing tersambung | Admin → Pelanggan Billing → cari satu nama | Hasil muncul, tanpa pesan "Billing tidak tersedia" |
| 6 | Pemantau gangguan berjalan | Admin → Gangguan Jaringan → tombol **Periksa** | Tampil waktu "terakhir diperiksa" terbaru, tanpa error |
| 7 | Gudang tersambung | Login sebagai teknisi → Laporan → Buat laporan | Daftar barang & mitra terisi |
| 8 | Telegram | Kirim komentar dengan mention di laporan uji | Pesan masuk di Telegram orang yang di-mention |
| 9 | Hak akses | Login sebagai operator / kepala teknisi | Hanya menu sesuai izinnya |
| 10 | Log bersih | `tail -n 50 storage/logs/laravel.log` | Tidak ada error baru setelah deploy |

Bila langkah 5–6 gagal: cek `BILLING_API_URL` dan `BILLING_API_KEY` di `.env`, lalu `php artisan config:clear`.

### 16.3 Pengujian

- **PHPUnit (sejak C0):** `php artisan test`. Memakai database terpisah `teknisi_by_claude_test` (diatur paksa di `phpunit.xml`) dan `RefreshDatabase`. `tests/CreatesApplication.php` **menolak berjalan** bila nama database tidak berakhiran `_test` atau konfigurasi ter-cache, jadi database kerja tidak pernah dikosongkan.
  - Sekali di komputer pengembangan: buat database kosong `teknisi_by_claude_test` (utf8mb4). Tabel dibuat otomatis dari migrasi saat tes pertama.
  - Helper di `tests/TestCase.php`: `masuk($id, $role)` (sesi login palsu), `palsukanApi([...])` (Gudang/Billing palsu, request tercatat di `$kirimanGudang`), Telegram selalu `Bus::fake()`.
  - Berkas tes: `TagihanLamaTest`, `HapusFotoLaporanTest`, `AlurWorkOrderTest`, `AksesLaporanTeknisiTest` (C1), `TiketCekWoTest` (C2), `CloseDariDaftarTest` (close WO/tiket dari daftar, tutup lewat WO, wajib Billing), `AliasPppoeWorkOrderTest` (alias & PPPoE di WO), `RiwayatPelangganTest` (C3), `LaporanDariWorkOrderTest` (C4), `PanelApprovalTest` (C5), `BerandaKerjaTest` (C6), `PengajuanWoTest` (§10.7), `BarangWorkOrderTest` (§10.8), `ProgresWorkOrderTest` (§10.9), `SimpanIsianLaporanTest` (§6.6), `TagihanHanyaMitraTest`, `GangguanTindakLanjutTest` (revisi C6), `ShiftPerOrangTest`.
  - Kantor & klaim: `KantorTagihanTest`, `KantorLaporanTest`, `KlaimKendaraanTest` (data uji bersama `tests/Concerns/DataKantor`).
  - Menjalankan sebagian secara paralel: tiap proses butuh database `*_test` sendiri **dan** `TEST_TOKEN` berbeda (folder `Storage::fake` dipakai bersama).
  - `TagihanLamaTest` = **pengunci rumus tagihan lama**. Bila gagal setelah perubahan kode, tagihan mitra berubah: jangan ubah angkanya tanpa persetujuan owner.
- Skrip uji mandiri lama (di luar repo) dipindahkan ke `tests/Feature` bertahap.
- Uji fitur dibuat sebagai **skrip PHP mandiri** (di luar repo) yang: memuat aplikasi, membuka transaksi DB lalu **rollback** (data tidak berubah), memalsukan HTTP dengan `Http::fake` (Gudang/Billing/Telegram), `Bus::fake` untuk job, dan sesi palsu lewat `kernel->handle(Request)`.
- Cakupan uji yang pernah dibuat: fondasi FSM, prioritas WO, gangguan & aduan, KPI & skema, KPI operator, Tahap 5 (pengecualian & jadwal ulang), jadwal kerja 5b/5c, reimburse, laporan tim (kehadiran), jenis pekerjaan mitra.
- Saran ke depan: pindahkan skrip itu ke `tests/Feature` (PHPUnit + `RefreshDatabase` di DB uji terpisah) agar bisa dijalankan dengan `php artisan test`.

---

## 17. Indeks `RANCANGAN-FSM.md`

| Bagian | Isi |
|---|---|
| §1–§1a | Kesimpulan & rencana yang disederhanakan |
| §2 | Audit web teknisi, API Billing, API Gudang |
| §3–§4 | Arsitektur & rancangan database FSM (termasuk yang belum dibuat: GIS, QC, inventaris) |
| §5–§9 | Alur utama, tahapan, keamanan data lama, hal yang perlu dibuat di sistem lain |
| §10 Fase 0 | Fondasi: Billing client, WO, tiket, jenis pekerjaan, audit, role |
| Tahap 1b | Prioritas: rating, massal, urgen |
| §11.1, Tahap 2 | KPI teknisi untuk insentif |
| Tahap 3 | Gangguan jaringan, KPI operator, aduan mitra |
| Tahap 4 | Skema KPI per role/pengguna |
| Tahap 5 | Pengecualian gangguan & jadwal ulang WO |
| Tahap 5b | Jadwal kerja (shift) & notifikasi Telegram gangguan |
| Tahap 5c | Input jadwal, Jadwal Saya, cuti/izin/sakit, pengingat |
| §11.2–§11.3 | Rencana: pelacakan peta, aplikasi mobile (belum dibuat) |
| §12 | Laporan tim: jam per orang, serah terima, barang per orang |
| §13 | Jenis pekerjaan laporan mitra + monitoring mandiri |

---

## 18. Temuan & risiko yang masih terbuka

1. ~~`env()` di runtime~~ — **selesai (P0)**: semua memakai `config('api.base_url')`.
2. ~~`deleteImage` tanpa cek pemilik~~ — **selesai (P0)**: hanya pembuat / rekan yang di-tag atau gabung, dan hanya saat laporan `draft` / `reject` (403 / 422 selain itu). Akses laporan di portal teknisi juga dibatasi sejak C1 (lihat §6.1).
3. **Folder `app/Http/Controllers/backup/`** berisi salinan controller lama; tidak di-route, aman dihapus (riwayat ada di git).
4. **Panggilan API berulang**: `/api/get-customer` dan data user dipanggil di dalam loop di beberapa halaman; pertimbangkan cache singkat. Detail penjualan di halaman penagihan sudah satu request (Beta 1.9.9.20, §8.1).
5. **Tes PHPUnit baru sebagian** (§16.3): tagihan lama, hapus foto, alur WO, akses laporan teknisi, deteksi WO di tiket, riwayat pelanggan, draf laporan dari WO, panel approval. Modul lain menyusul.
6. Rencana belum dibuat: pelacakan teknisi di peta, aplikasi mobile, GIS jaringan, QC, inventaris teknisi (RANCANGAN §4.3–§4.7, §11.2–§11.3), dan menautkan laporan ke work order (RANCANGAN §12.6).
