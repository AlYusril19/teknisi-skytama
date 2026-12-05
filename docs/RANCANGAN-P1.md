# Rancangan Teknis Final P1 (+ fondasi GIS P2)

> Tanggal: 5 Des 2026 · Basis kode: `master` @ `ef5f6be` (Beta 1.9.1) · Status: **DISETUJUI owner (5 Des 2026)** — dikerjakan per commit C0 → C9.
> Turunan dari [`AUDIT-OWNER-2026-12.md`](AUDIT-OWNER-2026-12.md). Setiap nomor commit di §5 dikerjakan **satu per satu** setelah owner menyetujui keputusan di §7.

---

## 1. Klarifikasi status P0

### 1.1 Kenapa ada dua keterangan yang bertentangan

Header audit ("belum ada kode yang diubah") ditulis saat audit selesai, **sebelum** owner meminta "Kerjakan P0 dulu". Setelah itu P0 dikerjakan dan diberi catatan status di bagian I, tetapi header tidak ikut diperbarui. Header sudah diperbaiki di dokumen audit.

### 1.2 Bukti

| Butir | Status | Bukti |
|---|---|---|
| P0-1 Hapus foto: cek pemilik | ✅ **Di-commit & di-push** | Commit `ef5f6be`, `app/Http/Controllers/LaporanKerjaController.php` (+12 baris di `deleteImage`) |
| P0-2 `env()` → `config('api.base_url')` | ✅ **Di-commit & di-push** | Commit `ef5f6be`: `app/Helpers/helpers.php` (3 baris), `LoginController`, `AdminBerandaController`, `MitraBerandaController`, `TeknisiBerandaController` (masing-masing 1 baris) |
| P0-3 Checklist verifikasi deploy | ✅ Dokumen di-commit · ⏳ **eksekusi di server belum** | `docs/DOKUMENTASI.md` §16.2a. Harus dicentang owner di server production (tidak ada akses dari sini) |
| P0-4 Pesan error tidak hilang otomatis | ✅ **Di-commit & di-push** | Commit `ef5f6be`: `resources/views/layouts/partials/alerts.blade.php` (class `alert-tetap` untuk warning, error, dan validasi) |

- `git rev-parse HEAD` = `git rev-parse skytama/master` = `ef5f6be82b74e5a1823da37c9d2fd0e1c1722b48`.
- `git status`: bersih sebelum dokumen ini dibuat. **Tidak ada perubahan kode yang belum di-commit.**
- Diff lengkap: `git show ef5f6be -- app resources` (inti diff dikutip di §1.3).

**Hasil uji** (skrip mandiri, transaksi DB + rollback, `Http::fake`, `Storage::fake`), dijalankan ulang pada `ef5f6be`: **10 lulus, 0 gagal**.

| # | Uji | Hasil |
|---|---|---|
| 1 | Teknisi yang tidak terlibat menghapus foto → 403, foto tetap ada | OK |
| 2 | Rekan yang di-tag menghapus foto laporan `draft` | OK |
| 3 | Pembuat menghapus foto laporan `pending` → 422, foto tetap | OK |
| 4 | Pembuat menghapus foto laporan `reject` | OK |
| 5 | ID foto tidak ada → 404 | OK |
| 6 | `ApiResponse` memakai `config('api.base_url')` (URL request terverifikasi) | OK |
| 7 | Tidak ada `env(` tersisa di `app/` | OK |
| 8–10 | Alert: sukses tanpa `alert-tetap`; warning, error, validasi dengan `alert-tetap` | OK |

Uji manual tambahan: `php artisan config:cache` → `config('api.base_url')` tetap terisi → `config:clear` dikembalikan.

### 1.3 Inti diff P0

```diff
 public function deleteImage($id) {
     $galeri = Galeri::find($id);
     if ($galeri) {
+        $laporan = LaporanKerja::with('teknisi')->find($galeri->laporan_id);
+        $userId = (string) session('user_id');
+        $terlibat = $laporan && ((string) $laporan->user_id === $userId
+            || $laporan->teknisi->contains(fn ($t) => (string) $t->teknisi_id === $userId));
+        if (! $terlibat) { return response()->json([... 'Anda tidak berhak ...'], 403); }
+        if (! in_array($laporan->status, ['draft', 'reject'], true)) { return response()->json([...], 422); }
```

```diff
-        $urlApi = env('APP_URL_API');
+        $urlApi = config('api.base_url');      // 7 tempat
```

```diff
-    <div class="alert alert-{{ $type }} alert-dismissible fade show" role="alert">
+    <div class="alert alert-{{ $type }} alert-dismissible fade show {{ $key === 'success' ? '' : 'alert-tetap' }}" role="alert">
```

### 1.4 Yang masih berupa rekomendasi (belum dikerjakan)

Semua butir P1, P2, dan P3, termasuk cek kepemilikan `LaporanKerjaController::show` (dimasukkan ke commit C1 di §5).

---

## 2. Prinsip yang mengikat semua commit P1

1. **Tidak ada perubahan rumus tagihan.** `LaporanKerjaAdminController@update` (Accept/Cancel), `KalkulatorTagihan`, `KendaraanLaporan::rumus` tidak disentuh.
2. **`laporan_kerja.customer_id` tetap = customer/mitra Gudang**, tetap menjadi dasar tagihan, penagihan, dan portal mitra.
3. **Alur lama tetap ada:** buat laporan manual, gabung laporan, laporan mitra, laporan project, laporan tanpa WO.
4. **Saklar** (tabel `pengaturan`, default = perilaku lama) untuk setiap perubahan perilaku yang dirasakan pengguna.
5. **Tidak ada migrasi di P1.** Semua kebutuhan P1 bisa dipenuhi tabel yang sudah ada (lihat §3). Migrasi baru pertama kali muncul di GIS (P2).
6. Setiap commit: uji otomatis + uji regresi §6 + cek browser, lalu push. Satu commit bisa di-*revert* sendiri.

---

## 3. Keputusan data: pelanggan Billing pada laporan

### 3.1 Usulan audit sebelumnya: `laporan_kerja.billing_customer_kode`

**Direvisi: kolom ini TIDAK dibuat di P1.**

| Pertimbangan | Penjelasan |
|---|---|
| Satu WO bisa punya **banyak** pelanggan (`work_order_pelanggan`) atau sasaran satu **desa** | Satu kolom di laporan tidak cukup dan akan menyimpan data yang salah/terpotong |
| Hubungan laporan ↔ WO **sudah ada**: `work_order.laporan_kerja_id` | Pelanggan laporan = pelanggan WO-nya. Tidak perlu disalin (satu sumber data) |
| Risiko tertukar dengan `customer_id` Gudang | Dihilangkan sepenuhnya karena tidak ada kolom pelanggan kedua di `laporan_kerja` |

**Akibatnya:**
- Laporan **dari WO**: pelanggan Billing terbaca lewat `work_order` → `work_order_pelanggan` (snapshot + `billing_customer_id`).
- Laporan **lama / manual tanpa WO**: tidak punya pelanggan Billing. Ini memang kondisi datanya; ditandai "Tanpa work order" di riwayat, dan tidak diminta dilengkapi.
- Jika kelak owner ingin laporan manual tanpa WO juga terhubung ke pelanggan Billing, gunakan **tabel pivot baru** `laporan_pelanggan` (laporan_id, billing_customer_id, kode, snapshot JSON). **Bukan** kolom di `laporan_kerja`, dan `customer_id` tidak pernah diganti. Ini keputusan owner K-3 (§7).

### 3.2 Identitas pelanggan Billing di tabel yang ada

| Tabel | Kolom kunci | Dipakai untuk riwayat |
|---|---|---|
| `tiket` | `billing_customer_id`, `pelanggan` (snapshot JSON berisi `kode`) | ya |
| `work_order_pelanggan` | `billing_customer_id`, `snapshot` | ya (→ WO → laporan) |
| `gangguan_jaringan` | `customer_code` | ya |
| `laporan_kerja` | — (lewat WO) | ya, bila dari WO |

---

## 4. Rancangan teknis per fitur P1

### 4.1 Draf laporan otomatis dari WO (+ tim, waktu, pelanggan)

**Masalah sekarang:** setelah WO selesai, teknisi menekan *Buat laporan*. Form terisi sebagian (jenis, tanggal, jam, keterangan, alamat) **hanya di browser**. Rekan kerja harus di-tag ulang, jam per orang tidak terbawa, dan bila halaman ditutup isiannya hilang.

**Rancangan:** service baru `app/Services/LaporanDariWorkOrder.php`.

```
LaporanDariWorkOrder::buatDraf(WorkOrder $wo, int $olehId): ?LaporanKerja
LaporanDariWorkOrder::isian(WorkOrder $wo): array   // dipakai juga oleh tombol manual (pratinjau isian)
```

| Data laporan | Sumber | Aturan |
|---|---|---|
| `user_id` (PIC) | `work_order_teknisi` | Teknisi `utama`. Bila tidak ada: yang pertama mengambil. Bila tidak ada juga: yang menekan Selesai |
| `status` | — | Selalu **`draft`**. Tidak pernah otomatis `pending` (pengiriman tetap keputusan teknisi) |
| `jenis_kegiatan` | `JenisPekerjaan::KEGIATAN_LAPORAN[jenis.kode]` | instalasi→pemasangan, perbaikan/ganti_perangkat→perbaikan, migrasi, pemutusan; selain itu `project` |
| `customer_id`, `jenis_pekerjaan_mitra` | — | **`null`** (WO = pelanggan Billing, bukan mitra Gudang). Teknisi tetap bisa mengubah jenis ke Mitra dan memilih mitra secara manual seperti biasa |
| `tanggal_kegiatan`, `jam_mulai` | Log WO | Mulai segmen kerja terakhir (aksi `mulai` terakhir sebelum `selesai`); fallback `mulai_at` |
| `jam_selesai`, `tanggal_selesai` | `selesai_at` | Lewat tengah malam didukung (aturan `tentukanTanggalSelesai`, maks `MAKS_HARI` = 7) |
| Segmen kerja sebelumnya (WO sempat ditunda) | Log WO `mulai`/`tunda` | Ditulis di keterangan: "Dikerjakan juga: 4 Des 08:10–10:30 (ditunda: menunggu material)". Draf ditandai **"Periksa jam"** (keputusan owner K-2) |
| `keterangan_kegiatan` | WO | `[WO-2612-0001] Perbaikan - Nama/kode pelanggan` + deskripsi + "Hasil: " catatan teknisi (sama dengan prefill sekarang) |
| `alamat_kegiatan` | `WorkOrder::alamatTampil()` | — |
| Tag rekan (`teknisi`) | `work_order_teknisi` selain PIC | `helper = true` bila role efektif ∈ `HitungKpi::PERAN_HELPER` (`magang`, `helper`) |
| Jam per orang (`laporan_kehadiran`) | `work_order_teknisi.created_at` | Rekan yang bergabung **setelah** jam mulai → baris `mulai = waktu gabung`, `selesai = jam selesai`, `sumber = 'wo'`. Yang ikut dari awal tidak dibuatkan baris (ikut jam laporan, aturan lama) |
| Barang, kendaraan, foto | — | Kosong, dilengkapi teknisi |
| Tautan | `work_order.laporan_kerja_id` | Diisi + log WO `laporan` ("Draf laporan #123 dibuat otomatis") |

**Kapan dibuat:** di `AlurWorkOrder::aksiTeknisi('selesai')`, **setelah** transaksi status WO berhasil, dibungkus `try/catch`:

```php
if ($aksi === 'selesai' && PengaturanTagihan::get('laporan_draf_otomatis_wo') === '1') {   // saklar, default '0'
    try { LaporanDariWorkOrder::buatDraf($wo->fresh(), session('user_id')); }
    catch (\Throwable $e) { Log::warning(...); }   // gagal = WO tetap selesai, tombol manual tetap ada
}
```

**Pengaman:**
- **Tidak dobel:** dalam `DB::transaction` dengan `WorkOrder::lockForUpdate()`. Bila `laporan_kerja_id` sudah terisi → tidak membuat apa pun. Klik ganda / retry aman.
- **WO cakupan desa / tanpa pelanggan:** tetap dibuatkan draf (jenis dari WO). Pelanggan tampil dari WO saat dibuka.
- **Tidak ada efek ke admin/tagihan/KPI:** antrean admin hanya membaca `pending`, Riwayat hanya `selesai`, tagihan dibuat saat Accept. KPI "revisi" dihitung dari audit `laporan.reject`, bukan dari draf.
- **Tidak ada transaksi Gudang:** barang masih kosong; stok tetap dipotong hanya saat admin Accept (alur lama).

**Tampilan:**
- `teknisi/tugas_show`:
  - saklar aktif + draf ada → tombol **"Periksa & kirim laporan"** (ke `laporan.edit`);
  - saklar mati → tombol lama *Buat laporan kerja* (perilaku sekarang);
  - tombol manual tetap ada sebagai cadangan bila pembuatan draf gagal.
- `teknisi/laporan_kerja_index`: draf dari WO diberi badge "Dari WO-xxxx" (+ "Periksa jam" bila ada segmen tunda).
- Form edit menampilkan kartu ringkas "Pelanggan (dari WO)": nama, kode, alamat, paket, **hanya baca**.
- Pengingat: draf dari WO yang belum dikirim > 1 hari tampil di Beranda kepala teknisi (§4.4).

**Bila saklar dimatikan lagi:** draf yang sudah terbentuk tetap ada sebagai laporan draf biasa. WO berikutnya kembali memakai tombol manual.

### 4.2 Deteksi WO aktif untuk pelanggan yang sama (tiket)

**Masalah sekarang:** `TiketController@store` hanya memberi tahu WO **desa** yang aktif. Tiket dari pelanggan yang sudah punya WO perbaikan berjalan bisa berujung WO baru (dobel).

**Rancangan:**
- Endpoint baru `GET /tiket-cek-wo?pelanggan=<billing_customer_id|kode>` (izin `tiket`, throttle) → JSON daftar WO **aktif** (`WorkOrder::AKTIF`) yang memuat pelanggan itu (`work_order_pelanggan.billing_customer_id`) atau WO desa aktif di desa pelanggan. Isinya: nomor, jenis, status, teknisi, jadwal.
- `admin/fsm/tiket_create`: setelah pelanggan dipilih, panel kuning *"Pelanggan ini sudah punya pekerjaan berjalan: WO-xxxx (Perbaikan, sedang dikerjakan Budi)"* dengan pilihan radio:
  - **"Gabungkan ke WO ini"** (default bila ada) → tiket disimpan lalu ditautkan lewat alur yang **sudah ada** (`AlurWorkOrder::tautkanTiket`) → status tiket `diproses`;
  - **"Tetap catat terpisah"** (mis. keluhan berbeda) → perilaku lama.
- `store` memvalidasi ulang di server (WO masih aktif dan memang memuat pelanggan itu).
- Hal yang sama di **form Buat WO**: peringatan bila pelanggan yang dipilih sudah ada di WO aktif (tidak memblokir; admin bisa tetap membuat).
- Default kanal tiket = kanal terakhir yang dipakai admin itu (disimpan di session), bukan selalu "telepon".

**Tidak berubah:** penomoran tiket, `cekTiketMassal`, tautan gangguan (`PantauJaringan::tautkanKode`), dan cara tutup/buka tiket.

### 4.3 Riwayat pelanggan terintegrasi

**Rancangan:** service baru `app/Services/RiwayatPelanggan.php`:

```
RiwayatPelanggan::untuk(?int $billingId, ?string $kode): Collection   // diurutkan terbaru, maks 100
```

Satu daftar waktu (timeline) berisi:

| Jenis | Query | Tautan |
|---|---|---|
| Tiket | `tiket.billing_customer_id = id` atau `pelanggan->kode = kode` | `tiket.show` (izin `tiket`) |
| Work order | `work_order_pelanggan.billing_customer_id = id` + WO desa di desa pelanggan (ditandai "gangguan massal") | `work-order.show` (izin `work_order`) |
| Laporan kerja | Lewat `work_order.laporan_kerja_id` dari WO di atas | `laporan-admin.show` (izin `laporan.lihat`) |
| Gangguan | `gangguan_jaringan.customer_code = kode` (beserta tindakan) | `gangguan.index` terfilter (izin `tiket`) |

- `admin/fsm/pelanggan_show` mendapat tab **Riwayat** di samping data Billing. Data Billing tetap di tab pertama, tanpa perubahan.
- Tiap baris hanya tampil bila user punya izin modulnya. Tautan tidak pernah membuka halaman yang ditolak middleware.
- Billing mati → tab Riwayat **tetap tampil** (data lokal) memakai kode dari URL.
- Hanya baca. Tidak ada migrasi.

### 4.4 Beranda antrean berdasarkan role & izin

**Masalah sekarang:** `/admin` (izin `dashboard`) berisi sapaan, jumlah laporan, dan grafik jam kerja. Operator, kepala teknisi, dan QC tidak punya beranda.

**Rancangan:**
- Route baru `GET /beranda-kerja` → `BerandaKerjaController@index`, middleware `portal:admin` **tanpa izin khusus**.
- Service `app/Services/AntreanKerja.php` menghasilkan kartu. Tiap kartu dihitung hanya bila user punya izinnya, dan tiap hitungan dibungkus `try/catch` (tabel belum ada / error = kartu disembunyikan).

| Kartu | Izin | Hitungan | Tautan ke daftar terfilter |
|---|---|---|---|
| Tiket belum ditangani | tiket | `tiket.status = terbuka` | `tiket.index?status=terbuka` |
| Gangguan belum ditindak | tiket | sama dengan badge sidebar | `gangguan.index` |
| WO belum diambil | work_order | `status = baru` (urgen ditandai merah) | `work-order.index?status=baru` |
| WO sedang berjalan | work_order | `ditugaskan`, `dikerjakan` | `work-order.index?status=berjalan` |
| WO tertunda / jadwal ulang perlu dicek | work_order | `tertunda` + jadwal ulang belum ditinjau | `work-order.index?status=tertunda` |
| Laporan menunggu approval | laporan.approve | `laporan_kerja.status = pending` | `laporan-admin.create` |
| Laporan dikembalikan untuk revisi | laporan.lihat | `status = reject` | `laporan-admin.index?status=reject` *(filter baru, hanya baca)* |
| Draf laporan dari WO belum dikirim > 1 hari | work_order | draf yang tertaut WO | `work-order.index?laporan=draf` |
| Aduan mitra terbuka | penagihan | sama dengan badge | `aduan.index` |
| Reimburse menunggu | reimburse | `reimburse.status = diajukan` | `reimburse-admin.index` |
| Pembayaran menunggu konfirmasi | pembayaran | `pembayaran.status = pending` | `pembayaran-admin.index` |

- Tidak ada grafik. Kartu bernilai 0 tampil abu-abu ("Tidak ada").
- Dashboard keuangan lama `/admin` **tidak diubah** dan tetap ada untuk izin `dashboard`. Di beranda baru ada tautan "Ringkasan keuangan".
- **Halaman awal setelah login** (`HakAkses::halamanAwal`) hanya berubah bila saklar `beranda_kerja_awal = 1` (keputusan owner K-4). Bila saklar mati, beranda baru tetap bisa dibuka dari menu teratas "Beranda Kerja".
- Filter daftar yang belum ada (`status=berjalan`, `laporan=draf`, `status=reject`) ditambahkan sebagai parameter query opsional. Tanpa parameter, daftar tampil seperti sekarang.

### 4.5 Panel approval

**Kondisi sekarang (sudah baik, dipertahankan):** satu halaman antrean (6 per halaman) berisi garis waktu tim, barang keluar/kembali, kendaraan & koreksi, foto (modal), tagihan live, pratinjau tagihan, komentar.

**Perubahan kecil:**

| Perubahan | Rincian | Dampak ke logika |
|---|---|---|
| Label **Accept → "Setujui"**, **Reject → "Minta revisi"** | `value` tombol tetap `selesai` / `reject` | Tidak ada; controller menerima nilai yang sama |
| Catatan revisi | Klik "Minta revisi" → modal isian catatan. Catatan **disimpan sebagai komentar laporan** (`chat_laporan`, sudah ada) dan ikut dikirim di pesan Telegram ke teknisi | Tidak ada kolom baru. Wajib (K-5). Catatan: saat Accept, kode lama menghapus komentar laporan (`komentar()->delete()`), jadi catatan revisi **juga** disimpan di audit `laporan.reject` agar riwayatnya tidak hilang |
| Kartu "Data pekerjaan" | Bila laporan tertaut WO: nomor WO, jenis, prioritas, pelanggan (nama, kode, paket, alamat), tiket terkait, catatan hasil teknisi | Hanya baca |
| Tautan "Lihat detail lengkap" | Ke `laporan-admin.show` di tab baru | — |

**Tidak berubah:** pilihan shift, opsi tagihan, koreksi kendaraan, rumus, transaksi Gudang, Cancel.

### 4.6 Form laporan teknisi untuk HP

**Prinsip: tampilan saja.** Nama field, nilai yang disimpan, validasi, dan controller **tidak berubah**.

- Form dibagi menjadi kartu bernomor:
  1. **Pekerjaan** — jenis, mitra (hanya bila jenis = Mitra), jenis pekerjaan mitra, alamat, keterangan;
  2. **Waktu & tim** — tanggal, jam, rekan, "Beda jam";
  3. **Barang** — keluar/kembali;
  4. **Kendaraan & nota BBM**;
  5. **Foto**.
- Kartu 3–4 bisa dilipat. Kartu yang sudah terisi menampilkan ringkasan satu baris ("2 barang keluar").
- Tombol **Simpan draf** / **Kirim** menempel di bawah layar (sticky) pada lebar HP.
- Input tanggal/jam memakai `type="date"`/`"time"` bawaan HP. Select panjang memakai select2 dengan pencarian (sudah dimuat).
- "Jenis kegiatan" + "Jenis pekerjaan mitra" **tidak digabung di P1**. Hanya urutan dan teks bantuannya yang dirapikan, karena penggabungan memengaruhi nilai `jenis_kegiatan = mitra` yang dipakai rumus tagihan (keputusan owner K-6, dibahas terpisah).
- Pengujian khusus: payload POST sebelum dan sesudah untuk isian yang sama harus **identik** (§6).

### 4.7 Pendukung P1

| Butir | Rancangan |
|---|---|
| Cek kepemilikan `LaporanKerjaController::show` (portal teknisi) | Hanya pembuat / rekan yang di-tag / gabung. Selain itu redirect ke daftar dengan pesan. Admin tetap lewat `laporan-admin.show` |
| Cache & timeout Gudang | `ApiResponse`: `timeout(15)`, `connectTimeout(5)`. Helper baru `ApiResponse::customers()` + `UserApi` daftar user: cache 5 menit. Hanya untuk **baca daftar**; transaksi barang tidak pernah di-cache. Gagal → pesan ramah, halaman tetap terbuka |
| Komponen UI & bahasa | Partial `layouts/partials/judul` (judul + breadcrumb), `badge_status`, `konfirmasi` (modal), `kosong` (empty state). Menu teknisi/mitra: History→Riwayat, Account Settings→Akun Saya. Diterapkan bertahap per halaman yang sedang disentuh, bukan seluruh aplikasi sekaligus |
| PHPUnit | `phpunit.xml` memakai DB `teknisi_by_claude_test` (dibuat terpisah, **tidak pernah** DB production). Skrip uji mandiri yang ada dipindahkan ke `tests/Feature` bertahap |

---

## 5. Urutan commit implementasi

Setiap commit dikerjakan, diuji, dan di-push sendiri. Lanjut ke commit berikutnya setelah owner memberi tanda lanjut (atau sesuai kesepakatan).

| Commit | Tujuan & ruang lingkup | File | Migrasi | Risiko regresi | Uji otomatis | Uji manual | Kriteria terima | Rollback |
|---|---|---|---|---|---|---|---|---|
| **C0** Fondasi PHPUnit | Uji otomatis bisa dijalankan `php artisan test` di DB uji terpisah | `phpunit.xml`, `tests/Feature/*` (tagihan lama, hapus foto, WO alur), `tests/TestCase.php` | Tidak (DB uji lokal) | Nol (tidak menyentuh kode aplikasi) | `php artisan test` hijau | — | Test berjalan tanpa menyentuh DB `teknisi_by_claude` | `git revert` |
| **C1** Keamanan baca laporan teknisi | `show`, `edit`, `update` laporan hanya untuk yang terlibat. **Keputusan owner saat C1:** laporan `selesai` tim tetap terbuka (hanya baca) lewat menu History | `LaporanKerjaController@show/edit/update` | Tidak | Teknisi yang dulu bisa membuka laporan orang lain kini ditolak (disengaja) | Uji 403/redirect, pemilik & rekan boleh | Buka laporan sendiri & rekan | Orang lain tidak bisa membuka | `git revert` |
| **C2** Deteksi WO aktif di tiket | §4.2. **Dikerjakan:** endpoint ditaruh di `PelangganBillingController@woAktif` (`/pelanggan-billing-wo-aktif`) agar bisa dipakai form tiket **dan** form WO; logika di `App\Services\WoAktifPelanggan` | `TiketController@store`, `PelangganBillingController@woAktif`, `WoAktifPelanggan`, `routes/web.php` (1 route), `tiket_create`, `work_order_create` | Tidak | Simpan tiket lama tetap jalan bila panel diabaikan | Ada WO aktif → tawaran muncul; "gabungkan" → tiket `diproses` & tertaut; "terpisah" → perilaku lama; WO desa tetap terdeteksi | Catat 2 tiket pelanggan sama | Tidak ada WO dobel tanpa disengaja | `git revert` (tiket yang sudah ditautkan tetap valid) |
| **C3** Riwayat pelanggan | §4.3. **Dikerjakan:** tab Riwayat; Billing mati → id/kode dari URL dilengkapi dari data lokal | `RiwayatPelanggan` (baru), `PelangganBillingController@show`, `pelanggan_show` | Tidak | Hanya baca | Tiket/WO/laporan/gangguan muncul; izin menyaring; Billing mati tetap tampil | Cari pelanggan uji | Histori dalam 1 halaman | `git revert` |
| **C4** Draf laporan dari WO | §4.1. **Dikerjakan:** saklar default `1` (K-1); tanda "Periksa jam" dihitung dari log WO saat tampil (tanpa kolom baru) | `LaporanDariWorkOrder` (baru), `AlurWorkOrder::aksiTeknisi`, `PengaturanTagihan::DEFAULTS` (+`laporan_draf_otomatis_wo`='0'), `tugas_show`, `laporan_kerja_index`, form edit (kartu pelanggan), halaman Pengaturan (saklar) | **Tidak** (kunci pengaturan baru, default di kode) | Saklar mati = perilaku sekarang. Saklar hidup: risiko draf salah jam → ditandai "Periksa jam", tetap draf | Saklar 0 → tidak ada draf; saklar 1 → 1 draf, PIC benar, rekan ter-tag, helper benar, jam per orang untuk yang gabung belakangan, idempoten (2× panggil = 1 draf), error service tidak menggagalkan WO selesai, antrean admin tidak berubah | Uji alur WO → selesai → periksa → kirim → approve di browser | Teknisi hanya melengkapi barang/foto | Matikan saklar (instan) atau `git revert`; draf yang sudah ada tetap draf biasa |
| **C5** Panel approval | §4.5. **Dikerjakan:** catatan revisi lewat kolom lipat (bukan modal) di kartu laporan; `TagihanLamaTest` reject kini mengirim catatan | `admin_laporan_kerja_update`, `LaporanKerjaAdminController@create` (eager-load WO) & `@update` (simpan catatan revisi ke `chat_laporan` + Telegram) | Tidak | Nilai tombol sama; risiko hanya di tampilan | Setujui & minta revisi menghasilkan status/tagihan/transaksi Gudang identik dengan sebelumnya; catatan tersimpan sebagai komentar | Approve 1 laporan mitra & 1 non-mitra | Approval tanpa pindah halaman | `git revert` |
| **C6** Beranda kerja | §4.4. **Dikerjakan:** kartu "laporan revisi" & "draf WO > 1 hari" menampilkan daftar 5 teratas di kartu (bukan filter baru di Riwayat Laporan, yang hanya memuat `selesai`); filter baru hanya `work-order?status=berjalan` | `BerandaKerjaController`, `AntreanKerja` (baru), view `admin/beranda_kerja`, `routes/web.php`, sidebar (menu teratas), filter opsional di index WO/tiket/laporan, `HakAkses::halamanAwal` (di balik saklar `beranda_kerja_awal`) | Tidak | Saklar mati = login tetap ke halaman lama | Tiap role hanya melihat kartu sesuai izin; angka kartu = jumlah di daftar tujuan; tabel hilang → kartu disembunyikan | Login 5 role | Admin tahu pekerjaan hari ini dalam 1 layar | Matikan saklar / `git revert` |
| **C7** Form laporan HP | §4.6 | `teknisi/laporan_kerja_form` (+ CSS kecil) | Tidak | **Sedang:** form inti teknisi | Payload POST sebelum/sesudah identik (create, edit, dari WO, mitra, dengan barang per orang, beda jam, reimburse) | HP Android nyata (Chrome) & desktop | Laporan bisa dikirim di HP tanpa zoom | `git revert` (tanpa data terdampak) |
| **C8** Gudang: timeout & cache baca | §4.7 | `app/Helpers/helpers.php`, `UserApi`, controller yang memanggil `/api/get-customer` di loop | Tidak | Data mitra baru tampil dengan jeda ≤ 5 menit | Gudang mati → pesan ramah (bukan 500); transaksi barang tidak di-cache | Buka antrean, penagihan | Halaman tidak 500 saat Gudang lambat | `git revert` |
| **C9** Komponen UI & bahasa (tahap 1) | §4.7 | `layouts/partials/{judul,badge_status,konfirmasi,kosong}`, layout teknisi & mitra (label menu), halaman yang disentuh C2–C7 | Tidak | Tampilan | Render semua halaman yang disentuh per role tanpa error | Cek visual desktop & HP | Tidak ada istilah Inggris di menu | `git revert` |

Urutan ini mendahulukan yang paling aman dan paling berguna. C4 (draf otomatis) baru dikerjakan setelah riwayat & deteksi WO jalan, supaya data pelanggan sudah terlihat konsisten saat draf mulai dipakai.

---

## 6. Daftar pengujian regresi (dijalankan setiap commit)

**Otomatis** (transaksi + rollback / DB uji, `Http::fake` Gudang-Billing-Telegram):

| # | Alur lama yang dijaga | Yang diperiksa |
|---|---|---|
| R1 | Teknisi buat laporan manual (non-mitra & mitra) → draft → kirim | Baris `laporan_kerja`, `teknisi`, `galeri`, `laporan_kehadiran` sama dengan sebelum |
| R2 | Admin Accept laporan mitra | Baris `tagihan` (nama & nominal) **identik** dengan versi sebelum commit; panggilan Gudang `/api/penjualan` & `/api/pembelian` sama |
| R3 | Admin Reject → teknisi perbaiki → kirim ulang | Status & audit `laporan.reject` |
| R4 | Admin Cancel laporan selesai (belum ditagih) | Tagihan terhapus, transaksi Gudang dibatalkan, status `pending` |
| R5 | Penagihan generate + pembayaran mitra + konfirmasi admin | Sisa tagihan, status `baru/angsur/lunas` |
| R6 | Portal mitra | Hanya laporan milik customer sendiri; filter jenis pekerjaan |
| R7 | Gabung laporan tim | Jam per orang, barang per pemilik |
| R8 | WO: ambil → mulai → tunda → mulai → selesai; tiket tertaut ikut selesai; batal → tiket terbuka | Status, log |
| R9 | Gangguan: tindak (5 aksi) | `tindakan` tersimpan, KPI tidak dihitung untuk dikecualikan |
| R10 | KPI hitung periode uji | Nilai sama sebelum/sesudah (kecuali commit yang memang mengubah KPI — tidak ada di P1) |
| R11 | Hak akses | Tiap role: halaman yang diizinkan 200, yang tidak 403/redirect |
| R12 | Login & halaman awal | Per portal, dengan saklar beranda mati dan hidup |

**Manual** (browser, sebelum push):
- login 5 role admin + teknisi + mitra;
- satu siklus tiket → WO → selesai → laporan → approve → penagihan;
- tampilan HP (lebar 375 px) untuk halaman teknisi.

---

## 7. Keputusan yang membutuhkan persetujuan owner

> **Keputusan final owner (5 Des 2026)** — berlaku di atas kolom "Usulan saya":
>
> | Kode | Keputusan final | Akibat pada implementasi |
> |---|---|---|
> | K-1 | Draf laporan otomatis **langsung aktif** | C4: saklar `laporan_draf_otomatis_wo` tetap dibuat (untuk rollback cepat), default **`1`**. Draf tetap `draft` sampai teknisi memeriksa & mengirim |
> | K-2 | Jam laporan = **segmen kerja**, tanpa waktu jeda | Sesuai usulan (a) |
> | K-3 | Laporan manual tanpa WO belum terhubung ke Billing | Sesuai usulan (a); tidak ada tabel/kolom baru |
> | K-4 | Beranda Kerja **langsung jadi halaman awal admin** | C6: saklar `beranda_kerja_awal` default **`1`**. Dashboard keuangan lama `/admin` tetap ada dan dapat dibuka dari menu |
> | K-5 | Catatan "Minta revisi" wajib | Sesuai usulan (a) |
> | K-6 | Penyederhanaan jenis laporan hanya tampilan; struktur & nilai DB tetap | Sesuai usulan (a) |
> | K-7 | Teknisi hanya melihat laporan sendiri & yang melibatkannya | Sesuai usulan (a) |
> | K-8 | Cache baca Gudang 5 menit | Sesuai usulan (a) |
> | K-9 | Database uji terpisah dari database operasional | Dikerjakan di C0 |
>
> Aturan kerja: satu commit pada satu waktu → uji otomatis & manual → push → laporan ke owner → **menunggu persetujuan owner** sebelum commit berikutnya. GIS tidak dimulai sebelum P1 selesai dan diuji dalam operasional.

| Kode | Keputusan | Pilihan | Usulan saya |
|---|---|---|---|
| **K-1** | Aktifkan draf laporan otomatis dari WO setelah C4? | (a) langsung aktif · (b) aktif untuk uji 2 minggu dengan beberapa teknisi dulu | (b) — saklar global; uji dengan WO dari tim kecil |
| **K-2** | WO yang sempat ditunda lintas waktu: jam laporan pakai apa? | (a) segmen kerja terakhir + segmen lain di keterangan · (b) mulai pertama s/d selesai (termasuk jeda) | (a). Pilihan (b) bisa menagihkan waktu jeda ke mitra |
| **K-3** | Laporan manual **tanpa WO** perlu dihubungkan ke pelanggan Billing? | (a) tidak, cukup lewat WO · (b) ya, tabel pivot `laporan_pelanggan` (P2) | (a) untuk sekarang. Dorong pekerjaan pelanggan lewat WO |
| **K-4** | Halaman awal admin setelah login | (a) tetap seperti sekarang + menu "Beranda Kerja" · (b) Beranda Kerja jadi halaman awal semua role admin | (a) dulu 1–2 minggu, lalu (b) |
| **K-5** | Catatan "Minta revisi" | (a) wajib · (b) opsional | (a). Teknisi perlu tahu apa yang harus diperbaiki |
| **K-6** | Menyederhanakan "Jenis kegiatan" + "Jenis pekerjaan mitra" | (a) tidak di P1 (hanya tampilan) · (b) dibahas sebagai perubahan tersendiri bersama dampak tagihan | (a) |
| **K-7** | Teknisi tidak bisa lagi membuka laporan teknisi lain (C1) | (a) setuju · (b) boleh hanya-baca untuk kepala teknisi (sudah lewat panel admin) | (a) |
| **K-8** | Cache data mitra & user Gudang 5 menit | (a) setuju · (b) waktu lain | (a) |
| **K-9** | Dibuatkan DB uji `teknisi_by_claude_test` di komputer pengembangan | (a) setuju | (a) |

---

## 8. Fondasi GIS (P2) — rancangan data yang disempurnakan

Tidak dikerjakan di P1. Dicatat di sini agar keputusan P1 tidak menghalangi GIS.

### 8.1 Tabel (semua baru, aditif)

| Tabel | Kolom inti |
|---|---|
| `titik_jaringan` | id, jenis (`pop`, `olt`, `odc`, `odp`, `htb`, `tiang`, `router`, `switch`, `lainnya` — string, bukan enum DB), kode (unique), nama, latitude, longitude (`DECIMAL(10,7)`), kapasitas_port, induk_id (nullable, hierarki upstream), desa, status (`aktif`, `nonaktif`, `rusak`), catatan, timestamps |
| `titik_jaringan_riwayat` | titik_jaringan_id, data_sebelum JSON, data_sesudah JSON, user_id, alasan, created_at |
| `titik_jaringan_port` | id, titik_jaringan_id, nomor, status_manual (`normal`, `rusak`, `nonaktif`), dipesan_work_order_id (nullable), dipesan_sampai (nullable), catatan, timestamps · **unique (titik_jaringan_id, nomor)** |
| `koneksi_pelanggan` | id, billing_customer_id, billing_service_id, kode_pelanggan, titik_jaringan_id, port_id, **port_aktif_id (nullable, UNIQUE)**, **layanan_aktif_id (nullable, UNIQUE)**, jenis_kabel, panjang_kabel_m, redaman_dbm, berlaku_sejak, berakhir_at (nullable), work_order_id, dicatat_oleh, alasan_berakhir |
| `lokasi_pelanggan` | billing_customer_id, latitude, longitude, sumber (`billing`, `gps_teknisi`, `pilih_peta`), akurasi_m, berlaku_sejak, berakhir_at, work_order_id, dicatat_oleh |

### 8.2 Mencegah satu port dipakai dua pelanggan

Dijaga **di tiga lapis**:

1. **Database:** `koneksi_pelanggan.port_aktif_id` UNIQUE. Kolom ini berisi `port_id` selama koneksi aktif, dan **dikosongkan (NULL)** saat koneksi diakhiri. MySQL mengizinkan banyak NULL pada unique index, jadi histori boleh banyak, tetapi koneksi **aktif** per port hanya satu. Pola yang sama untuk `layanan_aktif_id` (satu layanan Billing hanya aktif di satu port).
2. **Transaksi:** service `KoneksiJaringan::sambungkan()` berjalan dalam `DB::transaction` dengan `titik_jaringan_port::lockForUpdate()` pada port tujuan. Isinya: cek status port (bukan rusak/nonaktif), cek reservasi (kosong, kedaluwarsa, atau milik WO yang sama), akhiri koneksi lama pelanggan (`berakhir_at`, `port_aktif_id = NULL`, `layanan_aktif_id = NULL`), lalu buat koneksi baru. Bila dua teknisi bersamaan memilih port yang sama, yang kedua gagal di unique index → pesan "Port baru saja dipakai, pilih port lain".
3. **Aplikasi:** status "terpakai" **tidak disimpan** di tabel port. Status dihitung dari ada/tidaknya koneksi aktif, jadi tidak ada dua sumber kebenaran yang bisa berbeda.

**Reservasi:** admin boleh memesan port saat membuat WO pemasangan/migrasi (`dipesan_work_order_id`, `dipesan_sampai` default jadwal + 2 hari). Port yang dipesan tidak ditawarkan ke WO lain. Reservasi gugur otomatis saat kedaluwarsa, saat WO batal, atau saat koneksi dibuat.

**Histori:** koneksi tidak pernah di-update selain menutup versi (`berakhir_at`, `alasan_berakhir`). Perubahan status port & titik dicatat di `titik_jaringan_riwayat` / `audit_log`. Migrasi pelanggan = tutup versi lama + buka versi baru dalam satu transaksi.

### 8.3 Simulasi = rekomendasi awal, bukan keputusan

| Langkah | Aturan |
|---|---|
| 1. Kandidat | ODP/HTB `aktif` dengan **port bebas** (status normal, tanpa koneksi aktif, tanpa reservasi WO lain) |
| 2. Jarak | Haversine garis lurus dari koordinat pelanggan (Billing / lokasi terbaru). Ditampilkan sebagai **"± X m garis lurus — kabel sebenarnya biasanya lebih panjang"** dan perkiraan panjang kabel = jarak × faktor (default 1,3, bisa diatur) |
| 3. Saring | Dalam radius maksimal (default 300 m, bisa diatur). Lewat radius → "Tidak ada ODP dalam jangkauan, perlu survei" |
| 4. Urutan | Port bebas > 1 lebih dulu dari ODP yang tinggal 1 port; lalu jarak; ODP dengan induk (ODC) yang statusnya bermasalah diberi peringatan |
| 5. Tampilan | Maks 3 kandidat: kode ODP, "N port tersedia dari M", jarak, induk ODC, daftar pelanggan terhubung, peringatan (hampir penuh / induk bermasalah / koordinat pelanggan belum akurat) |
| 6. Keputusan | **Tidak menyimpan apa pun.** Admin boleh memesan port dari hasil simulasi (reservasi, bukan koneksi). **Koneksi hanya dibuat oleh teknisi saat menyelesaikan WO pemasangan/migrasi**, setelah memilih ODP & port dan mengisi hasil ukur (redaman, panjang kabel) di lokasi. Server memvalidasi ulang semua aturan §8.2 |

Semua tabel GIS dibuat aditif dan terpisah dari tabel lama, tanpa PostGIS. Leaflet dipakai dari aset yang sama dengan Billing.
