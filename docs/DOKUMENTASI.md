# Dokumentasi Aplikasi Teknisi (Laporan Kerja, Penagihan & Gaji)

> Disusun dari pembacaan kode dan graph `graphify` (`graphify-out/graph.json`, 917 node · 1458 edge · 161 komunitas).
> Kondisi kode: branch `master` @ `cfca4b3` (Beta-Version-1.7.11) + perubahan yang belum di-commit (fitur **Kendaraan**).

---

## 1. Gambaran Umum

Aplikasi Laravel 10 untuk mengelola pekerjaan lapangan teknisi:

1. **Teknisi / helper** membuat *laporan kerja* (jam kerja, kegiatan, barang keluar/kembali, foto, kendaraan).
2. **Admin** memverifikasi laporan → sistem menghitung **tagihan** (biaya kerja, lembur, transport, barang) dan mencatat barang ke **web gudang**.
3. Admin mengelompokkan tagihan per bulan menjadi **penagihan (invoice)** untuk mitra/customer.
4. **Mitra** melihat laporan & tagihan, lalu mengunggah **bukti pembayaran**; admin menyetujui.
5. Notifikasi dikirim via **Telegram** (melalui API eksternal).

### Arsitektur: aplikasi ini adalah "klien" dari API lama

Aplikasi ini **tidak menyimpan user, customer, maupun stok barang**. Semua data itu ada di aplikasi Laravel lain ("web lama"/"web gudang") dan diakses lewat HTTP dengan token Bearer.

```mermaid
flowchart LR
    B[Browser] -->|session cookie| APP[App Teknisi<br/>Laravel 10]
    APP -->|"ApiResponse::get/post/delete<br/>Bearer api_token"| API[(Web lama / Gudang<br/>APP_URL_API)]
    APP --> DB[(MySQL lokal<br/>DB: teknisi)]
    APP --> FS[(storage/app/public<br/>foto & bukti bayar)]
    API --> TG[Telegram Bot]
```

| Disimpan di **API eksternal** | Disimpan di **DB lokal** |
|---|---|
| User (nama, role, status, id_telegram, foto) | `laporan_kerja`, `teknisi` (tag), `galeri` |
| Customer / mitra | `tagihan`, `penagihan`, `penjualan`, `pembayaran` |
| Barang, stok, penjualan & pembelian barang | `biaya` (tarif per customer), `kendaraan` |
| Pengiriman pesan/foto Telegram | `item_gaji`, `gaji_detail_default`, `gaji_staff`, `gaji_detail` |
| | `chat_laporan` (komentar laporan) |

Konfigurasi kunci di `.env`: `APP_URL_API` (base URL API eksternal), `DB_*`, `QUEUE_CONNECTION` (default `sync` → job Telegram dieksekusi langsung).

---

## 2. Struktur Kode

```
app/
├── Helpers/helpers.php          ← autoload "files" di composer.json; fungsi global + ApiResponse + BarangHelper
├── Http/
│   ├── Controllers/             ← 17 controller (lihat §4), backup/ = salinan lama, tidak dipakai route
│   └── Middleware/
│       ├── AuthWithToken.php    ← alias 'auth.api'
│       └── RoleMiddleware.php   ← alias 'role'
├── Jobs/SendTelegramNotification.php
└── Models/                      ← 18 model Eloquent (UserApi = wrapper API, bukan tabel)
resources/views/{admin,teknisi,mitra,kendaraan,auth,layouts}/
routes/web.php                   ← semua route aplikasi (api.php hanya default Sanctum)
public/sneat/                    ← template UI Sneat (vendor, bukan kode aplikasi)
```

### Node paling sentral (graphify "God Nodes")

| Node | Edge | Peran |
|---|---|---|
| `Controller` | 23 | Base class semua controller |
| `LaporanKerja` | 23 | Model inti; hampir semua fitur bergantung padanya |
| `ApiResponse` | 22 | Satu-satunya pintu ke API eksternal |
| `getTeknisi()` | 15 | Ambil nama teknisi yang di-tag (via `UserApi`) |
| `UserApi` | 15 | Ambil data user dari API, di-cache 60 detik |
| `Penagihan` | 14 | Invoice per customer |

Artinya: perubahan pada `ApiResponse`, `UserApi`, atau `LaporanKerja` berdampak ke hampir seluruh aplikasi.

---

## 3. Autentikasi & Otorisasi

```mermaid
sequenceDiagram
    participant U as User
    participant L as LoginController
    participant API as API eksternal
    participant S as Session
    U->>L: POST /login (email, password)
    L->>API: POST /api/login
    API-->>L: token + user{id,name,role,status,...}
    L->>S: simpan api_token, user_id, user_role, id_telegram, ...
    alt status != 'aktif'
        L-->>U: layouts.app_sneat_error
    else role = mitra
        L-->>U: redirect mitra.index
    else role = staff / magang
        L-->>U: redirect teknisi.index
    else role = admin / superadmin
        L-->>U: redirect admin.index
    end
```

- **`auth.api`** (`AuthWithToken`): jika `session('api_token')` kosong → redirect `/login`; jika ada, header `Authorization: Bearer` disisipkan.
- **`role:...`** (`RoleMiddleware`): cek `getUserRole()` (= `session('user_role')`) ada di daftar role, selain itu `abort(403)`.
- **Logout** hanya menghapus `api_token` dari session.
- Tidak ada tabel `users` yang dipakai untuk login; model `User` adalah sisa default Laravel.

### Peta Route per Role (`routes/web.php`)

| Role | Prefix / resource | Controller |
|---|---|---|
| publik | `/`, `/login`, `/logout` | `LoginController` |
| **mitra** | `/mitra` | `MitraBerandaController` (dashboard + profil) |
| | `/laporan-mitra` | `LaporanKerjaMitraController` |
| | `/penagihan-mitra`, `/coming-soon`, `/show-barang` | `PenagihanMitraController` |
| | `/pembayaran-mitra` | `PembayaranMitraController` |
| **staff, magang** | `/teknisi` | `TeknisiBerandaController` (dashboard + profil) |
| | `/laporan`, `/laporan-all`, `DELETE /delete-image/{id}` | `LaporanKerjaController` |
| **admin, superadmin** | `/admin` | `AdminBerandaController` |
| | `/laporan-admin` | `LaporanKerjaAdminController` |
| | `/biaya-admin` | `BiayaController` |
| | `/penagihan-admin`, `/tagihan-show/{id}` | `PenagihanController`, `PembayaranController` |
| | `/pembayaran-admin` | `PembayaranController` |
| | `/item-gaji`, `/gaji-default`, `/gaji-staff` | `ItemGajiController`, `GajiDetailDefaultController`, `GajiStaffController` |
| | `/kendaraan` *(baru)* | `KendaraanController` |
| **tanpa middleware** ⚠️ | `/chat-laporan`, `/chat-laporan/{laporan}/fetch` | `ChatLaporanController` |

---

## 4. Alur Bisnis Utama

### 4.1 Siklus Status Laporan Kerja

```mermaid
stateDiagram-v2
    [*] --> draft: teknisi simpan draft
    [*] --> pending: teknisi post
    draft --> pending: teknisi edit & post
    draft --> draft: edit
    pending --> selesai: admin approve (hitung tagihan + catat barang)
    pending --> reject: admin reject (notif Telegram ke teknisi)
    reject --> draft: teknisi perbaiki
    reject --> pending: teknisi post ulang
    selesai --> pending: admin "cancel" (hapus tagihan & barang di gudang)
```

- Teknisi hanya bisa edit/hapus saat status `draft` atau `reject` (`LaporanKerjaController::edit/destroy`).
- Laporan `selesai` yang sudah masuk `penagihan` tidak bisa di-cancel.

### 4.2 Teknisi Membuat Laporan — `LaporanKerjaController`

1. **`create`** mengambil dari API: daftar barang, barang kembali, customer, teknisi & helper yang bisa di-tag; dari DB: daftar `Kendaraan`.
2. **`store`** (validasi `validateRequest`):
   - `barang` / `barang_kembali` disimpan sebagai **JSON** `[{id, jumlah}]` di kolom laporan (belum mengurangi stok).
   - `customer_id` hanya diisi jika `jenis_kegiatan = 'mitra'`.
   - Foto → `storage/app/public/dokumentasi_foto`, dicatat di `galeri`.
   - Tag teknisi → tabel `teknisi` (`helper=false`), tag helper → `helper=true`.
   - `status` = `draft` atau `pending`.
3. **`update`** menghapus semua tag lalu membuat ulang. User yang bukan pembuat hanya boleh menyimpan sebagai `draft`.
4. **`index`** menampilkan laporan milik user *atau* yang men-tag user, urut `reject → draft → pending → selesai`, dengan jumlah chat belum dibaca. Filter `lembur` = `jam_selesai > 17:00` atau `< 05:00`.

### 4.3 Admin Memverifikasi Laporan — `LaporanKerjaAdminController`

- **`create`** = halaman antrean laporan `pending` (6 per halaman), termasuk flag `transport_hari_ini` (apakah sudah ada laporan selesai dengan biaya transport untuk customer + teknisi + tanggal yang sama).
- **`update`** = inti perhitungan. Ringkasannya:

```mermaid
flowchart TD
    A[update laporan] --> B{customer_id?}
    B -- ya --> C[Biaya customer wajib ada<br/>hitung biaya jarak tempuh<br/>dari jarak_tempuh + kendaraan]
    B -- tidak --> D
    C --> D[Ambil tarif gaji GajiDetailDefault<br/>per teknisi, fallback per role]
    D --> E[rumusGaji: tarif/jam = total gaji / 26 / 8<br/>lembur = 2x]
    E --> F{ada teknisi di-tag?}
    F -- ya --> G[jumlahkan tarif semua teknisi<br/>label 'Nx']
    F -- tidak --> H
    G --> H{diskon?}
    H -- ya --> I[kali (100-diskon)%]
    H -- tidak --> J
    I --> J{status}
    J -- selesai --> K[Buat Tagihan: Kerja / Lembur<br/>Transport / Barang<br/>POST /api/penjualan & /api/pembelian]
    J -- cancel --> L[POST penjualan-destroy & pembelian-destroy<br/>hapus tagihan, status → pending]
    J -- reject --> M[update status<br/>sendMessage Telegram ke teknisi]
```

**Rumus biaya** (semua dalam rupiah):

| Komponen | Rumus |
|---|---|
| Tarif kerja / jam | `(Σ item 'tambah' − Σ item 'potong') / 26 / 8` |
| Tarif lembur / jam | `tarif kerja × 2` |
| Jam normal | 06:00 s/d 17:00, atau `shift + 9 jam` jika `shift` diisi |
| Biaya kerja | `ceil(jam dalam jam normal) × tarif kerja` (×2 jika `libur_nasional`) |
| Biaya lembur | `ceil(jam di luar jam normal) × tarif lembur` |
| Jarak tempuh | `jarak = biaya.jarak_tempuh × 1.05`; `BBM = (harga_bbm / konsumsi_bbm) × jarak × 2`; `durasi = jarak × 1.56`; `biaya durasi = 274 × durasi × 2`; total dikali jumlah kendaraan |
| Transport mitra | Otomatis untuk laporan **pertama** hari itu (customer+teknisi+tanggal sama); berikutnya hanya jika admin mencentang `transport_mitra` |
| Biaya barang | `Σ harga_jual × jumlah` dari `GET /api/get-penjualan/{laporan}` |

Jika `POST /api/penjualan` gagal (mis. stok kurang), tagihan yang sudah dibuat dihapus dan proses dibatalkan. Setelah sukses, komentar laporan (`chat_laporan`) dihapus dan link WhatsApp ringkasan laporan dikirim ke view.

### 4.4 Penagihan (Invoice) — `PenagihanController`

- **`index`**: per customer (dari API), hitung **sisa tagihan** = `Σ tagihan laporan + Σ penjualan − Σ pembayaran (selain cancel)` untuk penagihan yang belum `lunas`.
- **`show`**: untuk bulan/tahun terpilih, tampilkan laporan `selesai` yang **belum** punya `penagihan_id` + penjualan barang dari API yang belum tercatat.
- **`store` (generate)**: buat `Penagihan` status `baru`, diskon = rata-rata diskon laporan, set `penagihan_id` pada laporan, dan salin penjualan barang API ke tabel `penjualan`.
- Nomor invoice: `getInv($id)` = `customer_id + user_id + yymm(tanggal_tagihan) + id`.

### 4.5 Pembayaran

```mermaid
sequenceDiagram
    participant M as Mitra
    participant PM as PembayaranMitraController
    participant A as Admin
    participant PA as PembayaranController
    M->>PM: store (nominal + foto bukti)
    PM->>PM: validasi ≤ sisa tagihan
    PM->>PM: Pembayaran status=pending
    PM-->>A: Telegram: pesan + foto bukti (sendMessageAdmin/sendPhotoAdmin)
    A->>PA: update action=accept
    PA->>PA: status=transfer, penagihan → angsur / lunas
    PA-->>M: Telegram: "Tagihan disetujui"
    Note over A,PA: action=cancel → pembayaran cancel,<br/>penagihan kembali baru/angsur
```

- Admin juga bisa input **pembayaran manual** (`PembayaranController::store`, status `manual`), lalu notifikasi ke semua admin.
- Status `penagihan`: `baru` → `angsur` → `lunas` (`tanggal_lunas` diisi).
- Hapus pembayaran pada tagihan lunas hanya untuk `superadmin`.

### 4.6 Gaji & Tarif

- **`ItemGaji`**: master komponen gaji (`jenis`: `tambah`/`potong`; kolom baru `metode`: `tetap`/`per_jam`/`per_pekerjaan`).
- **`GajiDetailDefault`**: item gaji yang berlaku untuk **teknisi tertentu** (`teknisi_id`, status "custom") atau **per role** (`role`, status "default"). Dipakai `rumusGaji` saat approve laporan.
- **`GajiStaff` / `GajiDetail`**: rekap gaji per periode (controller masih minimal).
- **`Biaya`** (`BiayaController`): tarif per customer (`jam_kerja`, `jam_lembur`, `kabel`, `transport`, `jarak_tempuh`). Wajib ada sebelum laporan mitra bisa di-approve.
- **`Kendaraan`** *(baru)*: `konsumsi_bbm` (km/l) dan `harga_bbm` dipakai rumus jarak tempuh; laporan menyimpan `kendaraan_id`.

### 4.7 Dashboard & Profil

- `AdminBerandaController::index`: jumlah laporan pending, pembayaran pending, perbandingan jam kerja per user bulan ini vs bulan lalu.
- `TeknisiBerandaController::index`: jam kerja & lembur bulan ini vs lalu, laporan reject.
- `MitraBerandaController::index`: penagihan berstatus `baru`/`angsur`.
- Ketiganya punya `create/store` untuk **edit profil**: `PUT /api/user/update`; jika `id_telegram` diisi, diuji dulu dengan `testTelegramId()`.

### 4.8 Chat Laporan

`ChatLaporanController` menyimpan komentar per laporan (`chat_laporan`). `fetch` menandai pesan lawan bicara sebagai `is_read`. Jumlah belum dibaca ditampilkan di daftar laporan teknisi & antrean admin.

---

## 5. Referensi Helper (`app/Helpers/helpers.php`)

| Fungsi | Kegunaan |
|---|---|
| `getUserRole()` | `session('user_role')` |
| `ApiResponse::get/post/delete($endpoint, $data, $token)` | HTTP ke `APP_URL_API` dengan token session |
| `BarangHelper::processBarang($list)` | JSON `[{id,jumlah}]` → tambah `nama`, `satuan` dari `/api/get-barang-global` |
| `BarangHelper::getBarangKeluarView / getBarangKembaliView` | Format data penjualan/pembelian API untuk view |
| `formatTime`, `formatRupiah`, `formatDuration` | Format tampilan |
| `getCustomerId($userId)`, `getMitraId($custId)` | Pemetaan user mitra ↔ customer (via `/api/get-customer`) |
| `getTeknisi($laporan)`, `getHelper($laporan)` | Nama teknisi/helper yang di-tag |
| `getInv($id)` | Nomor invoice |
| `sendMessage`, `sendMessageAdmin`, `sendPhoto`, `sendPhotoAdmin` | Dispatch `SendTelegramNotification` |
| `testTelegramId($chatId)` | Kirim pesan uji |

### Endpoint API eksternal yang dipakai

`/api/login`, `/api/user/update`, `/api/get-user/{id}`, `/api/get-username/{name}`, `/api/get-user-admin`, `/api/get-customer`, `/api/get-teknisi/{id}`, `/api/get-helper/{id}`, `/api/get-barang`, `/api/get-barang-kembali`, `/api/get-barang-global`, `/api/penjualan`, `/api/pembelian`, `/api/penjualan-destroy`, `/api/pembelian-destroy`, `/api/get-penjualan/{laporan}`, `/api/get-pembelian/{laporan}`, `/api/get-penjualan-mitra/{customer}?bulan&tahun`, `/api/get-penjualan-by-id/{id}`, `/api/send-message`, `/api/send-photo`.

---

## 6. Model Data

```mermaid
erDiagram
    PENAGIHAN ||--o{ LAPORAN_KERJA : "penagihan_id"
    PENAGIHAN ||--o{ PEMBAYARAN : "penagihan_id"
    PENAGIHAN ||--o{ PENJUALAN : "penagihan_id"
    LAPORAN_KERJA ||--o{ TAGIHAN : "laporan_id"
    LAPORAN_KERJA ||--o{ GALERI : "laporan_id"
    LAPORAN_KERJA ||--o{ TEKNISI : "laporan_id (tag)"
    LAPORAN_KERJA ||--o{ CHAT_LAPORAN : "laporan_id"
    KENDARAAN ||--o{ LAPORAN_KERJA : "kendaraan_id"
    ITEM_GAJI ||--o{ GAJI_DETAIL_DEFAULT : "item_gaji_id"
    ITEM_GAJI ||--o{ GAJI_DETAIL : "item_gaji_id"
    GAJI_STAFF ||--o{ GAJI_DETAIL : "gaji_staff_id"
    LAPORAN_KERJA {
        int user_id "user API"
        int customer_id "customer API"
        date tanggal_kegiatan
        time jam_mulai
        time jam_selesai
        string jenis_kegiatan
        json barang
        json barang_kembali
        enum status "draft|pending|reject|selesai"
        decimal diskon
        time shift
    }
    TAGIHAN { string nama_biaya decimal total_biaya }
    PENAGIHAN { int customer_id date tanggal_tagihan date tanggal_lunas string status "baru|angsur|lunas" }
    PEMBAYARAN { decimal jumlah_dibayar string status "pending|manual|transfer|cancel" string bukti_bayar }
    BIAYA { int customer_id decimal jarak_tempuh decimal transport }
    KENDARAAN { decimal konsumsi_bbm decimal harga_bbm bool aktif }
```

Catatan: `LaporanKerja::boot()` menghapus file foto galeri saat laporan dihapus. `Saldo`, `Topup` ada model & migrasi tetapi tidak dipakai controller.

---

## 7. Temuan & Risiko (perlu ditinjau)

1. **Bug pada perubahan yang belum di-commit — `rumusGaji()`** (`app/Http/Controllers/LaporanKerjaAdminController.php:539`): `biayaTransport` dikembalikan sebagai *Collection* (`$gaji->where('jenis','transport')`), bukan angka. Saat laporan punya teknisi tag, baris `$biayaTransport *= $jumlahTeknisi` (`:294`) dan `$biayaTransport += $biayaJarakTempuh` (`:313`) akan melempar `TypeError`. Selain itu enum `jenis` hanya `tambah`/`potong`, jadi koleksi ini selalu kosong.
2. **Kendaraan null**: jika customer punya `jarak_tempuh` tetapi laporan tidak memilih kendaraan, `$laporan->kendaraan->konsumsi_bbm` (`:239`) error; `konsumsi_bbm = 0` menyebabkan pembagian nol.
3. **Route `/chat-laporan` tanpa middleware** `auth.api` — bisa diakses tanpa login.
4. **Otorisasi berbasis kepemilikan** lemah: `deleteImage` tidak memeriksa pemilik laporan; `LaporanKerjaController::show` dapat membuka laporan siapa pun.
5. **`env()` dipanggil di runtime** (`ApiResponse`, `LoginController`) — akan bernilai `null` setelah `php artisan config:cache`. Sebaiknya lewat `config('services.api.url')`.
6. **Panggilan API berulang / N+1**: `/api/get-customer` dan `UserApi::getUserById` dipanggil per laporan dalam loop; `processBarang` memanggil `/api/get-barang-global` setiap kali dipanggil.
7. **Folder `app/Http/Controllers/backup/`** berisi kelas dengan nama sama (`LaporanKerjaAdminController`) — tidak di-route, tetapi berisiko bentrok autoload; lebih aman dihapus (riwayat ada di git).
8. **Tes** hampir tidak ada (hanya `ExampleTest`), sehingga rumus biaya belum terlindungi tes.

---

## 8. Menjalankan Proyek

```powershell
composer install
```
```powershell
copy .env.example .env; php artisan key:generate
```
```powershell
php artisan migrate
```
```powershell
php artisan storage:link
```
```powershell
php artisan serve
```

Pastikan API eksternal berjalan di `APP_URL_API` (default `http://127.0.0.1:8000`) — jalankan app ini di port lain (mis. `php artisan serve --port=8001`) atau lewat XAMPP (`http://localhost/teknisi/public`).

### Menggunakan graph graphify

- `graphify-out/graph.html` — visualisasi interaktif (buka di browser).
- `graphify-out/GRAPH_REPORT.md` — ringkasan komunitas & god nodes.
- Pertanyaan: `graphify query "bagaimana tagihan transport dihitung?"`
- Perbarui setelah mengubah kode: `graphify update` (folder `public/` sengaja dikeluarkan dari graph karena berisi template Sneat).
