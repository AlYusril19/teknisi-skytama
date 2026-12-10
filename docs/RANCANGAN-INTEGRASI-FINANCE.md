# Rancangan: Integrasi Data Transaksi ke Web Finance

> Status: **SELESAI DIKERJAKAN** (tahap 1–5, Beta-Version-1.9.9.14 s/d 1.9.9.18). Ditulis 10 Desember 2026, mengacu ke kode Beta-Version-1.9.9.12.
> Semua keputusan pemilik sudah lengkap (bagian 1).
> Prinsip production: hanya **menambah** kolom / tabel yang boleh kosong. Data lama tidak diubah, alur lama tetap berjalan,
> dan rumus tagihan tidak diubah.

## 1. Keputusan pemilik

| Hal | Keputusan |
|---|---|
| Arah data | **Web finance menarik data** lewat API web ini. Web ini tidak mengirim ke finance. |
| Gaji | **Tidak dikirim.** `gaji_staff`, `gaji_detail`, `item_gaji` hanya rumus untuk menghitung tagihan; tidak ada uang keluar gaji. |
| Uang masuk | Pembayaran tagihan pelanggan / mitra (`pembayaran`), termasuk mitra tidak terdaftar. |
| Diskon | **Mengurangi tagihan.** Simpan dua angka: tagihan **sebelum diskon** (sesungguhnya) dan **setelah dipotong**. |
| Uang keluar | **Reimburse**, dicairkan **sekali di akhir bulan** per teknisi. |
| Rekening teknisi | **Teknisi mengisi sendiri** di halaman profil. |
| Biaya admin bank | **Tidak ada.** Skytama tidak menanggung biaya admin, jadi tidak ada kolom biaya admin. |
| Persetujuan reimburse | Reimburse **disetujui di akhir bulan**, lalu langsung dicairkan. Tidak ada tanggal batas. |
| Rekonsiliasi | **Tidak ada tanda balik.** Pencocokan mutasi bank sepenuhnya di web finance. |
| Rentang data | **Finance yang menentukan** tanggal tarikan lewat parameter API. Web ini tidak menetapkan tanggal mulai. |
| Rekening teknisi | **Bebas**: rekening bank maupun e-wallet. |

## 2. Kondisi sekarang

### 2.1 Diskon (sudah memotong, tapi nilai aslinya tidak tersimpan)
- Diskon diisi per laporan kerja (`laporan_kerja.diskon`, persen 0–100) saat approval atau saat tagihan laporan diubah.
- `App\Services\KalkulatorTagihan` mengalikan nilainya dengan `(100 − diskon) / 100`. Hasilnya:

  | Komponen | Kena diskon? |
  |---|---|
  | Biaya Kerja | Ya, setelah markup |
  | Biaya Lembur | Ya, setelah markup |
  | Transport per orang | Ya |
  | Biaya perjalanan (jarak) | **Tidak** |
  | Penjualan barang (Gudang) | **Tidak** (bukan bagian laporan) |

- Yang disimpan di `tagihan.total_biaya` hanya nilai **setelah** diskon. Persen diskon ada di `tagihan.rincian` (`diskon_persen`),
  tapi **nilai rupiah sebelum diskon dan besar potongannya tidak disimpan**.
- `penagihan.diskon` hanya rata-rata persen dari laporan-laporannya (info), tidak dipakai menghitung.
- `Penagihan::totalNominal()` = jumlah `total_biaya` (sudah terdiskon) + penjualan barang. Artinya **nilai yang ditagih sudah benar**;
  yang kurang hanya catatan "sebelum diskon" dan "potongan".
- Total penagihan dihitung ulang setiap dibuka, tidak dibekukan. Kalau laporan diubah setelah invoice terkirim, nilai invoice lama
  ikut berubah.

### 2.2 Uang masuk (`pembayaran`)
- Kolom yang sudah ada: `penagihan_id`, `customer_id`, `tanggal_bayar`, `tanggal_konfirmasi` (tanggal saja), `jumlah_dibayar`,
  `status`, `metode`, `bank_id` (rekening tujuan), `nama_pengirim`, `bukti_bayar`, `catatan`.
- Celah:
  1. **Hapus permanen.** `PembayaranController::destroy` menghapus baris tanpa jejak, dan mengubah status semua pembayaran lain
     pada tagihan itu menjadi `angsur`.
  2. **Data pencocokan mutasi kurang:** tidak ada nomor referensi, bank / rekening pengirim, jam transfer, siapa yang
     mengonfirmasi, dan jam konfirmasi.
  3. **`status` mencampur dua hal:** `pending`, `manual`, `transfer`, `cancel`, `angsur`.

### 2.3 Uang keluar (`reimburse`)
- Status hanya `diajukan` → `disetujui` / `ditolak`. **Belum ada tahap pencairan.**
- Keputusan yang sudah disetujui bisa dibatalkan admin tanpa jejak nilai lama, selain komentar.
- Profil teknisi (data Gudang) tidak menyimpan rekening bank.

## 3. Perubahan data (semua tabel / kolom baru, boleh kosong)

### 3.1 Tagihan sebelum & sesudah diskon

**`tagihan`** (baris tagihan per laporan), tambah:

| Kolom | Tipe | Isi |
|---|---|---|
| `total_sebelum_diskon` | decimal(15,0) null | Nilai baris bila tanpa diskon |
| `potongan_diskon` | decimal(15,0) null | `total_sebelum_diskon − total_biaya` (0 bila tanpa diskon) |

- `total_biaya` **tetap** berarti nilai yang ditagihkan (setelah diskon). Semua kode lama yang menjumlahkan `total_biaya` tidak berubah.
- `KalkulatorTagihan` cukup **mengembalikan juga** nilai sebelum faktor diskon untuk tiap baris. Rumus dan hasil `total_biaya`
  tetap sama. Setiap tempat yang membuat atau mengubah baris tagihan ikut mengisi dua kolom ini, termasuk saat tagihan laporan
  diubah admin (`TagihanLaporanController`) dan tagihan mitra luar.
- Baris lama (null) diisi **sekali** lewat perintah artisan, **setelah cadangan database**:
  - **Biaya Kerja / Lembur:** `total_biaya ÷ (1 − diskon_persen/100)`.
  - **Biaya Transport:** `transport_orang` sebelum diskon + `perjalanan.total` (keduanya ada di `rincian`).
  - Diskon 100% atau rincian tidak lengkap: dibiarkan null dan ditandai, tidak ditebak.
  - Baris tanpa diskon: `total_sebelum_diskon = total_biaya`, `potongan_diskon = 0`.

**`penagihan`** (invoice), tambah angka yang **dibekukan saat invoice dibuat**:

| Kolom | Tipe | Isi |
|---|---|---|
| `total_sebelum_diskon` | decimal(15,0) null | Jumlah `tagihan.total_sebelum_diskon` + penjualan barang |
| `total_diskon` | decimal(15,0) null | Jumlah `tagihan.potongan_diskon` |
| `total_tagihan` | decimal(15,0) null | Yang harus dibayar = `total_sebelum_diskon − total_diskon` (= rumus sekarang) |
| `lunas_at` | datetime null | Pengganti `tanggal_lunas` (teks); kolom lama tetap diisi |

- Bila laporan dalam invoice diubah setelah invoice dibuat, angka dibekukan ulang dan perubahannya dicatat di `audit_log`
  (nilai lama → baru). Finance melihat perubahan itu lewat `diubah_at`.
- Invoice lama: diisi lewat perintah artisan yang sama, atau dihitung saat ditarik API dengan tanda `"total_dibekukan": false`.

### 3.2 `pembayaran` (uang masuk): tambah kolom

| Kolom | Tipe | Guna |
|---|---|---|
| `nomor_referensi` | varchar(64) null | No. referensi / berita transfer seperti di mutasi bank |
| `bank_pengirim` | varchar(60) null | Mis. BCA, BRI, DANA |
| `rekening_pengirim` | varchar(40) null | Boleh sebagian, mis. `****1234` |
| `waktu_transfer` | datetime null | Jam transfer menurut bukti / mutasi |
| `dikonfirmasi_oleh` | bigint null | id user admin |
| `dikonfirmasi_at` | datetime null | Waktu konfirmasi lengkap (`tanggal_konfirmasi` lama tetap diisi) |
| `dibatalkan_oleh`, `dibatalkan_at`, `alasan_batal` | null | Pengganti hapus permanen |
| `deleted_at` | timestamp null | *Soft delete*: baris tidak pernah benar-benar hilang |

Uang masuk bersih = `jumlah_dibayar`, karena tidak ada biaya admin.

Perubahan alur:
- **Hapus diganti batal.** Tombol hapus mengisi `dibatalkan_*` + `status = cancel`. Baris tetap muncul di API sebagai *dibatalkan*.
- Hapus baris yang mengubah status semua pembayaran menjadi `angsur`. Status tagihan dihitung dari total pembayaran sah.
- Pembayaran yang sudah dikonfirmasi tidak boleh diubah nominalnya. Koreksi = batalkan, lalu input ulang.
- Form konfirmasi admin & form bayar mitra mendapat isian opsional: nomor referensi, bank / rekening pengirim, jam transfer.

### 3.3 Rekening teknisi (diisi sendiri di profil)

Tabel baru **`rekening_user`**:

| Kolom | Tipe | Isi |
|---|---|---|
| `user_id` | bigint, unik | Teknisi (id Gudang) |
| `nama_bank` | varchar(60) | Bebas: bank (BRI, BCA, …) atau e-wallet (DANA, OVO, GoPay, …), diketik teknisi |
| `nomor_rekening` | text | **Disimpan terenkripsi** (cast enkripsi seperti pesan pribadi) |
| `atas_nama` | varchar(100) | Nama pemilik rekening |
| `diubah_at` | datetime | Kapan terakhir diubah |
| timestamps | | |

- Halaman profil mendapat tab baru **Rekening** (di sebelah Account / Notification / Security), untuk portal teknisi.
  Admin juga bisa memakainya bila suatu saat menerima pencairan.
- Tampilan di halaman lain disamarkan (`BRI ****8812 a.n. BUDI`). Nomor lengkap hanya terlihat oleh pemiliknya dan admin
  berizin `reimburse` saat pencairan.
- Setiap perubahan rekening:
  - tercatat di `audit_log`;
  - teknisi mendapat notifikasi "rekening Anda diubah" (antisipasi akun disalahgunakan);
  - perubahan dalam 2 hari sebelum pencairan diberi tanda peringatan untuk admin.
- Tanda "New" di tab Rekening bila teknisi belum mengisi (sama seperti tab lain), plus pengingat menjelang akhir bulan bila ada
  reimburse disetujui tapi rekening kosong.

### 3.4 Pencairan reimburse akhir bulan

Tabel baru **`pencairan_reimburse`**: satu baris = satu transfer ke satu teknisi untuk satu periode.

| Kolom | Tipe | Isi |
|---|---|---|
| `id` | bigint | |
| `periode` | char(7) | `2026-12` |
| `user_id` | bigint | Teknisi |
| `jumlah_reimburse` | int | Banyaknya pengajuan yang dicairkan |
| `total` | decimal(15,0) | Jumlah `nominal_disetujui` |
| `rekening_sumber_id` | bigint null | Rekening perusahaan (`rekening_bank`) |
| `bank_tujuan`, `rekening_tujuan` (terenkripsi), `atas_nama_tujuan` | | **Salinan** rekening teknisi saat dicairkan, tidak ikut berubah bila profil diubah |
| `metode` | varchar(20) | `transfer` / `tunai` |
| `nomor_referensi` | varchar(64) null | Dari mutasi bank |
| `waktu_transfer` | datetime null | |
| `bukti_transfer` | varchar null | Foto bukti, dikompres |
| `status` | varchar | `draf` → `dicairkan` / `dibatalkan` |
| `dicairkan_oleh`, `dicairkan_at` | null | |
| `dibatalkan_oleh`, `dibatalkan_at`, `alasan_batal` | null | |
| timestamps | | |

**`reimburse`**, tambah `pencairan_id` (bigint null). Status mendapat nilai baru **`dicairkan`**; nilai lama tetap berlaku.

Alur akhir bulan, admin berizin `reimburse`:
1. Di akhir bulan admin menyetujui reimburse seperti biasa, lalu membuka menu **Pencairan Reimburse** → pilih periode.
   Web menyusun **draf per teknisi**:
   - isinya semua reimburse `disetujui` yang belum dicairkan (tanpa tanggal batas);
   - setiap draf menampilkan total, daftar pengajuan, dan rekening teknisi (salinan).
   - Teknisi tanpa rekening ditandai merah dan bisa dicairkan **tunai**.
2. Admin mentransfer di bank, lalu mengisi nomor referensi, waktu transfer, bukti → **Tandai dicairkan**.
   - Semua reimburse di draf itu menjadi `dicairkan` dan terkunci.
   - Teknisi mendapat notifikasi: "Reimburse Desember Rp 425.000 sudah ditransfer ke BRI ****8812".
3. Reimburse yang disetujui setelah draf dicairkan (terlambat) otomatis masuk draf periode berikutnya.
4. Koreksi: **Batalkan pencairan** dengan alasan. Reimburse kembali `disetujui`, baris pencairan tetap ada sebagai `dibatalkan`,
   dan finance melihat pembatalan itu.

Aturan tambahan:
- Reimburse `dicairkan` tidak bisa dibatalkan keputusannya maupun dihapus teknisi.
- Mengubah atau membatalkan keputusan reimburse yang sudah masuk draf: draf disusun ulang.
- Reimburse lama yang sudah disetujui sebelum fitur ini ikut ke draf periode pertama, **kecuali** sudah dibayar di luar sistem.
  Untuk itu ada tombol **Tandai sudah dibayar sebelumnya** (tanpa transfer baru), supaya tidak dibayar dua kali.

### 3.5 Jejak perubahan
Konfirmasi atau pembatalan pembayaran, perubahan diskon / total invoice, perubahan rekening, dan pencairan dicatat di `audit_log`
yang sudah ada (`App\Services\Audit`).

## 4. API untuk web finance

### 4.1 Akses
- Prefix `/api/finance/v1/`, **hanya baca** (GET). Finance tidak menulis apa pun ke web ini.
- **Token khusus integrasi** (Sanctum, sudah terpasang):
  - dibuat superadmin di Pengaturan → Integrasi Finance;
  - ditampilkan sekali, disimpan ter-hash, bisa dicabut;
  - tidak bergantung pada login Gudang.
- Opsional: allowlist IP server finance. Wajib HTTPS. Batas 120 request/menit **per token**.
- Setiap tarikan dicatat (waktu, token, endpoint, jumlah baris).

### 4.2 Sinkronisasi bertahap

```
GET /api/finance/v1/uang-masuk?diubah_sejak=2026-12-10T08:00:00+07:00&per_halaman=200&kursor=...
```

- Urutan `updated_at, id`, paginasi kursor.
- **Rentang tanggal ditentukan finance.** Setiap endpoint daftar menerima `dari` & `sampai` (tanggal transaksi: tanggal bayar,
  tanggal invoice, atau tanggal cair) dan/atau `diubah_sejak` (untuk menarik perubahan). Tanpa parameter tanggal, API
  mengembalikan semua data dari awal, per halaman.
- Baris yang dibatalkan **tetap dikirim** dengan statusnya.
- Uang dalam rupiah bulat (integer). Waktu ISO-8601 zona Asia/Jakarta.

### 4.3 Endpoint

| Endpoint | Isi |
|---|---|
| `GET /invoice` | Penagihan: nomor, pelanggan / mitra, **total sebelum diskon, total diskon, total tagihan**, terbayar, sisa, status, jatuh tempo, rincian baris |
| `GET /uang-masuk` | Pembayaran tagihan (contoh 4.4) |
| `GET /uang-keluar` | Pencairan reimburse per teknisi per periode, beserta daftar reimburse di dalamnya (contoh 4.4) |
| `GET /rekening` | Rekening perusahaan (`rekening_bank`) |
| `GET /ringkasan?dari=&sampai=` | Tagihan terbit (sebelum diskon, diskon, setelah diskon), uang masuk, uang keluar, per rekening |
| `GET /{jenis}/{id}` | Satu data + URL bukti / nota (URL bertanda tangan, berlaku 10 menit) |

### 4.4 Contoh

`GET /uang-masuk`:

```json
{
  "data": [
    {
      "id": 1532,
      "status": "dikonfirmasi",
      "status_asli": "transfer",
      "metode": "transfer",
      "invoice": { "id": 210, "nomor": "120512612210", "total_sebelum_diskon": 1950000, "total_diskon": 200000, "total_tagihan": 1750000, "sisa": 0 },
      "pelanggan": { "jenis": "mitra", "id": 12, "nama": "CV Maju Jaya" },
      "rekening_tujuan": { "id": 1, "bank": "BCA", "nomor": "1234567890", "atas_nama": "PT Skytama" },
      "pengirim": { "nama": "BUDI SANTOSO", "bank": "BRI", "rekening": "****8812" },
      "nomor_referensi": "TRF20261210ABC",
      "tanggal_bayar": "2026-12-10",
      "waktu_transfer": "2026-12-10T09:14:00+07:00",
      "jumlah": 1750000,
      "dikonfirmasi": { "oleh": "Andi", "pada": "2026-12-10T10:02:11+07:00" },
      "dibatalkan": null,
      "diubah_at": "2026-12-10T10:02:11+07:00"
    }
  ],
  "kursor_berikut": "eyJ1IjoiMjAyNi0xMi0xMFQxMDowMjoxMSIsImkiOjE1MzJ9"
}
```

`GET /uang-keluar`:

```json
{
  "data": [
    {
      "id": 88,
      "jenis": "pencairan_reimburse",
      "periode": "2026-12",
      "status": "dicairkan",
      "penerima": { "id": 501, "nama": "Budi Teknisi", "bank": "BRI", "rekening": "002201008812501", "atas_nama": "BUDI SANTOSO" },
      "rekening_sumber": { "id": 1, "bank": "BCA", "nomor": "1234567890" },
      "metode": "transfer",
      "nomor_referensi": "TRF20261231XYZ",
      "waktu_transfer": "2026-12-31T15:20:00+07:00",
      "total": 425000,
      "rincian": [
        { "reimburse_id": 301, "jenis": "bbm", "tanggal_beli": "2026-12-03", "nominal_diajukan": 150000, "nominal_disetujui": 150000, "laporan_id": 9120 },
        { "reimburse_id": 317, "jenis": "bbm", "tanggal_beli": "2026-12-15", "nominal_diajukan": 300000, "nominal_disetujui": 275000, "laporan_id": null }
      ],
      "dicairkan": { "oleh": "Andi", "pada": "2026-12-31T15:25:02+07:00" },
      "dibatalkan": null,
      "diubah_at": "2026-12-31T15:25:02+07:00"
    }
  ],
  "kursor_berikut": null
}
```

Status uang masuk untuk finance diturunkan dari kolom lama tanpa mengubah data:

| `status_asli` | `status` di API |
|---|---|
| `pending` | `menunggu` |
| `manual`, `transfer`, `angsur`, `lunas` | `dikonfirmasi` |
| `cancel` / baris soft delete | `dibatalkan` |

### 4.5 Rekonsiliasi
Tidak ada endpoint tulis. Pencocokan dengan mutasi bank dilakukan di web finance memakai `nomor_referensi`, `waktu_transfer`,
`jumlah`, rekening tujuan / sumber, dan data pengirim / penerima dari API. Karena pembayaran dan pencairan **tidak pernah dihapus**
(hanya dibatalkan), finance selalu bisa menelusuri perubahan lewat `diubah_at`.

## 5. Data lama

- Kolom baru null untuk data lama. API tetap mengirimnya; kolom yang tidak ada dikirim `null`.
- **Pembayaran yang dulu sudah terhapus permanen tidak bisa dikembalikan.** Histori sebelum fitur aktif bisa tidak lengkap.
  Finance memilih sendiri tanggal awal tarikan; sebaiknya tarikan awal dicek silang dengan mutasi bank.
- Pengisian `total_sebelum_diskon` untuk tagihan lama memakai perintah artisan, **setelah cadangan database**:
  - bisa diulang dengan aman;
  - hanya mengisi kolom yang masih null;
  - mencetak ringkasan (berapa baris terisi, berapa ditandai tidak bisa dihitung).

## 6. Yang tidak diubah

- Rumus tagihan (`KalkulatorTagihan`), gaji dan KPI. `total_biaya` tetap nilai yang ditagihkan.
- Data Gudang (tetap baca-saja).
- Alur mitra membayar dan admin mengonfirmasi. Hanya bertambah isian opsional.

## 7. Tahapan pengerjaan

Setiap tahap: satu commit, tes otomatis + manual, aman untuk data production, cadangan sebelum perintah pengisian data.

1. ✅ **Diskon tercatat** (selesai, Beta-Version-1.9.9.14). Kode: `App\Services\DiskonTagihan`, hook di model `Tagihan` & `Penjualan`,
   perintah `php artisan finance:isi-diskon-tagihan [--coba]`. Baris lama yang diubah manual saat berdiskon memakai nilai
   `rincian.manual.sebelum` (nilai sebelum admin memotong). kolom `tagihan` + `penagihan`, kalkulator mengembalikan nilai sebelum diskon, pembekuan total invoice,
   perintah artisan pengisi data lama.
2. ✅ **Uang masuk rapi** (selesai, Beta-Version-1.9.9.15). Kolom `pembayaran` (referensi, bank / rekening pengirim, jam transfer,
   `dikonfirmasi_*`, `dibatalkan_*`, `alasan_batal`, `deleted_at`), aturan di `App\Services\PembayaranTagihan`:
   - hapus (admin, mitra, mitra luar) = batal, baris & bukti bayar tetap disimpan; model memakai soft delete sebagai pengaman;
   - status tagihan dihitung dari pembayaran **sah** (bukan `pending` / `cancel`); status pembayaran lain tidak lagi ditimpa `angsur`;
   - pembayaran `pending` tidak ikut dihitung lunas: dulu menyetujui satu angsuran saat angsuran lain masih menunggu bisa langsung "lunas";
   - isian opsional di form bayar mitra, catat manual admin, mitra tidak terdaftar, dan modal konfirmasi admin (admin bisa melengkapi);
   - audit log: `pembayaran.catat_manual`, `pembayaran.kirim_mitra`, `pembayaran.konfirmasi`, `pembayaran.batal`,
     `pembayaran.batal_mitra`, `mitra_luar.batal_bayar`.
   - Catatan: menghapus penagihan yang hanya punya pembayaran batal masih ikut menghapus baris itu (FK `cascade` di database).
3. ✅ **Rekening teknisi** (selesai, Beta-Version-1.9.9.16). Tabel `rekening_user` (nomor terenkripsi `TeksTerenkripsi`,
   disembunyikan dari JSON), model `App\Models\RekeningUser` (`label()` tersamar, `baruDiubah()` untuk peringatan pencairan),
   tab **Rekening** di profil portal teknisi & admin (`PUT /profil/rekening`, mitra ditolak), tanda "New" untuk teknisi yang belum mengisi.
   - Audit log `rekening_user.isi` / `rekening_user.ubah` dengan nomor tersamar (nilai lama → baru).
   - Pemilik akun diberi tahu setiap kali rekening disimpan / diubah (Telegram, atau pusat notifikasi bila belum ada ID Telegram).
   - Pengingat: banner di tab Rekening & halaman Reimburse bila ada reimburse disetujui bulan ini tapi rekening kosong,
     plus `php artisan finance:ingat-rekening [--coba]` terjadwal tiap tanggal 25 jam 08:00.
   - Admin melihat nomor lengkap saat pencairan menyusul di tahap 4.
4. ✅ **Pencairan reimburse akhir bulan** (selesai, Beta-Version-1.9.9.17). Tabel `pencairan_reimburse` + `reimburse.pencairan_id`,
   status reimburse baru `dicairkan`, menu admin **Pencairan Reimburse** (`/pencairan-reimburse`, izin `reimburse`),
   aturan di `App\Services\PencairanReimburseLayanan`.
   - **Draf tidak disimpan** (kolom status hanya `dicairkan` / `dibatalkan`): dihitung langsung dari reimburse `disetujui` yang belum
     dicairkan, tanpa tanggal batas. Mengubah / membatalkan keputusan reimburse otomatis menyusun ulang draf; reimburse yang
     disetujui terlambat masuk draf periode berikutnya. Bila draf berubah sejak halaman dibuka, "Tandai dicairkan" ditolak.
   - Cara: `transfer` (wajib rekening teknisi; salinan bank / nomor terenkripsi / atas nama), `tunai`, atau `sudah_dibayar`
     (reimburse lama yang dibayar di luar sistem, wajib catatan, tanpa notifikasi). Kolom `rincian` menyimpan salinan daftar
     reimburse sehingga tetap terbaca walau pencairan dibatalkan.
   - Batalkan pencairan wajib alasan; baris tetap ada sebagai `dibatalkan`, reimburse kembali `disetujui`.
   - Reimburse `dicairkan` terkunci: tidak bisa dibatalkan keputusannya oleh admin, tidak bisa diubah / dihapus teknisi
     atau lewat form laporan (`Reimburse::TERKUNCI`). Teknisi melihat "Dicairkan … ke BRI ****8812".
   - Notifikasi teknisi saat dicairkan / dibatalkan; audit log `pencairan_reimburse.cairkan` / `.batal`;
     tanda "rekening baru diubah" (2 hari) di draf.
5. ✅ **API finance v1** (selesai, Beta-Version-1.9.9.18). Panduan untuk tim finance: `docs/API-FINANCE-V1.md`.
   - Token: model `KlienIntegrasi` + Sanctum (ter-hash, kemampuan `finance:baca`), dibuat / dicabut superadmin di
     **Pengaturan → Integrasi Finance**, allowlist IP opsional, middleware `token.finance`, HTTPS wajib di production
     (`FINANCE_API_WAJIB_HTTPS`), batas 120/menit per token (`throttle:finance`). Tarikan dicatat di `log_api_finance`.
   - Endpoint `/invoice`, `/uang-masuk`, `/uang-keluar`, `/rekening`, `/ringkasan`, `/{jenis}/{id}` + `/berkas` (URL bertanda tangan
     10 menit). Bentuk data di `App\Services\ApiFinance`; kursor `updated_at, id`; filter `dari`/`sampai`/`diubah_sejak`.
   - Pelengkap: nama pelanggan mitra disalin ke cache saat `/api/get-customer` Billing dipanggil halaman admin (API tidak punya
     sesi Gudang); invoice ikut berubah `updated_at` saat pembayarannya disimpan.

## 8. Keputusan

Semua keputusan sudah lengkap (bagian 1). Pengerjaan bisa dimulai dari tahap 1.
