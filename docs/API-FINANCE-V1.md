# API Finance v1: panduan untuk tim web finance

API ini **hanya baca**. Web finance menarik data tagihan (invoice), uang masuk (pembayaran tagihan), dan uang keluar
(pencairan reimburse) dari web laporan teknisi. Tidak ada endpoint tulis. Gaji tidak dikirim. Tidak ada biaya admin bank.

## 1. Akses

- Alamat dasar: `https://<domain-web-teknisi>/api/finance/v1`
- Token dibuat superadmin di **Pengaturan → Integrasi Finance**. Token hanya ditampilkan sekali; simpan di server finance.
  Token bisa dicabut kapan saja (respons berubah menjadi `401`).
- Kirim di setiap permintaan:

  ```
  Authorization: Bearer <token>
  Accept: application/json
  ```

- Wajib HTTPS di production. Bila token diberi daftar IP, permintaan dari IP lain ditolak `403`.
- Batas **120 permintaan per menit per token** (`429` bila lewat; ulangi setelah header `Retry-After`).
- Setiap tarikan dicatat (waktu, token, endpoint, jumlah baris, IP) dan bisa dilihat superadmin.

| Kode | Arti |
|---|---|
| 200 | Berhasil |
| 401 | Token tidak ada / salah / dicabut / kedaluwarsa |
| 403 | Bukan HTTPS, atau IP tidak diizinkan |
| 404 | Data tidak ditemukan |
| 422 | Parameter salah (isi `errors` per parameter) |
| 429 | Terlalu banyak permintaan |

Semua pesan galat berbentuk `{"pesan": "..."}` (atau format validasi Laravel `{"message", "errors"}` untuk 422).

## 2. Format umum

- Uang: **rupiah bulat (integer)**. Tidak ada desimal.
- Waktu: ISO-8601 zona Asia/Jakarta, mis. `2026-12-10T09:14:00+07:00`. Tanggal saja: `2026-12-10`.
- Data **tidak pernah dihapus**. Pembayaran / pencairan yang dibatalkan tetap dikirim dengan status `dibatalkan`.
- Nilai yang tidak tercatat (data lama sebelum fitur ada) dikirim `null`.

## 3. Daftar & sinkronisasi bertahap

Endpoint daftar (`/invoice`, `/uang-masuk`, `/uang-keluar`) menerima parameter:

| Parameter | Isi |
|---|---|
| `dari`, `sampai` | Rentang **tanggal transaksi** `YYYY-MM-DD`: tanggal invoice / tanggal bayar / tanggal cair |
| `diubah_sejak` | Waktu ISO-8601: hanya data yang dibuat / berubah sejak waktu ini |
| `per_halaman` | 1–500, bawaan 100 |
| `kursor` | Nilai `kursor_berikut` dari halaman sebelumnya |

Tanpa parameter tanggal, API mengembalikan semua data dari awal, per halaman. Urutan selalu `diubah_at` lalu `id`.

```json
{ "data": [ ... ], "kursor_berikut": "eyJ1IjoiMjAyNi0xMi0xMCAxMDowMjoxMSIsImkiOjE1MzJ9" }
```

`kursor_berikut: null` = halaman terakhir.

**Cara sinkron yang disarankan:**
1. Tarikan awal: panggil tanpa `diubah_sejak` (atau dengan `dari` sesuai kebutuhan finance), ikuti `kursor_berikut` sampai `null`.
2. Simpan waktu mulai tarikan. Tarikan berikutnya pakai `diubah_sejak=<waktu itu dikurangi beberapa menit>`.
3. Perbarui data di finance berdasarkan `id` (upsert). Baris yang sama bisa datang lagi bila berubah (mis. dibatalkan).

Invoice ikut dianggap "berubah" saat pembayarannya berubah (terbayar / sisa berubah).

## 4. Endpoint

### `GET /invoice`
Tagihan (penagihan) ke mitra terdaftar maupun mitra tidak terdaftar. Tambah `?rinci=1` untuk menyertakan rincian baris & daftar pembayaran.

| Field | Isi |
|---|---|
| `id`, `nomor` | Id & nomor invoice |
| `tanggal`, `jatuh_tempo` | Tanggal invoice & jatuh tempo |
| `status` | `belum_dibayar` / `diangsur` / `lunas` (`status_asli` = nilai di web teknisi) |
| `pelanggan` | `{jenis: mitra / mitra_tidak_terdaftar, id, nama}` (nama mitra terdaftar bisa `null` bila belum tersalin dari Billing) |
| `total_sebelum_diskon` | Nilai sebelum diskon (`null` bila data lama tidak bisa dihitung) |
| `total_diskon` | Besar potongan diskon |
| `total_tagihan` | Yang harus dibayar (= sebelum diskon − diskon) |
| `total_dibekukan` | `true` = angka dibekukan saat invoice dibuat / diubah; `false` = invoice lama, dihitung saat ditarik |
| `terbayar`, `menunggu_konfirmasi`, `sisa` | Pembayaran sah, yang masih menunggu konfirmasi admin, dan sisa tagihan |
| `lunas_at`, `dibuat_at`, `diubah_at` | |

### `GET /uang-masuk`
Pembayaran tagihan. `dari`/`sampai` memakai tanggal bayar.

| `status` | Arti | `status_asli` |
|---|---|---|
| `menunggu` | Dikirim mitra, belum dicek admin. **Belum uang masuk sah.** | `pending` |
| `dikonfirmasi` | Uang masuk sah | `transfer`, `manual`, `angsur`, `lunas` |
| `dibatalkan` | Batal (lihat `dibatalkan.alasan`) | `cancel` |

```json
{
  "id": 1532,
  "status": "dikonfirmasi",
  "status_asli": "transfer",
  "metode": "transfer",
  "invoice": { "id": 210, "nomor": "120512612210", "total_sebelum_diskon": 1950000, "total_diskon": 200000, "total_tagihan": 1750000, "sisa": 0 },
  "pelanggan": { "jenis": "mitra", "id": 12, "mitra_id": 701, "nama": "CV Maju Jaya" },
  "rekening_tujuan": { "id": 1, "bank": "BCA", "kode_bank": "bca", "nomor": "1234567890", "atas_nama": "PT Skytama" },
  "pengirim": { "nama": "BUDI SANTOSO", "bank": "BRI", "rekening": "****8812" },
  "nomor_referensi": "TRF20261210ABC",
  "tanggal_bayar": "2026-12-10",
  "waktu_transfer": "2026-12-10T09:14:00+07:00",
  "jumlah": 1750000,
  "catatan": null,
  "dikonfirmasi": { "oleh_id": 3, "oleh": "Andi", "pada": "2026-12-10T10:02:11+07:00" },
  "dibatalkan": null,
  "ada_bukti": true,
  "diubah_at": "2026-12-10T10:02:11+07:00"
}
```

`metode`: `transfer` / `tunai` / `null` (data lama tidak mencatat). `rekening_tujuan` = rekening perusahaan yang dipilih.

### `GET /uang-keluar`
Pencairan reimburse teknisi: satu baris = satu transfer ke satu teknisi untuk satu periode. `dari`/`sampai` memakai tanggal cair.

| Field | Isi |
|---|---|
| `periode` | `YYYY-MM` |
| `status` | `dicairkan` / `dibatalkan` |
| `metode` | `transfer` / `tunai` / `sudah_dibayar` (reimburse lama yang dibayar di luar sistem sebelum fitur ada: **bukan** uang keluar baru, jangan dicocokkan ke mutasi) |
| `penerima` | `{id, nama, bank, rekening, atas_nama}`: salinan rekening teknisi saat dicairkan (nomor lengkap) |
| `rekening_sumber` | Rekening perusahaan sumber transfer (`null` bila tidak dicatat / tunai) |
| `total`, `jumlah_reimburse`, `rincian[]` | Rincian: `reimburse_id, jenis, tanggal_beli, nominal_diajukan, nominal_disetujui, laporan_id` |
| `dicairkan`, `dibatalkan` | `{oleh_id, oleh, pada}` (+ `alasan` untuk pembatalan) |

Pencairan yang dibatalkan tetap ada; reimburse-nya akan muncul lagi di pencairan baru dengan `id` berbeda.

### `GET /rekening`
Rekening perusahaan (`id, bank, kode_bank, nomor, atas_nama, cabang, aktif, diubah_at`). Tanpa paginasi.

### `GET /ringkasan?dari=YYYY-MM-DD&sampai=YYYY-MM-DD`
Ringkasan periode: invoice terbit (sebelum diskon, diskon, tagihan), uang masuk sah per rekening tujuan,
uang keluar (dicairkan, tanpa `sudah_dibayar`) per rekening sumber.

### `GET /invoice/{id}`, `GET /uang-masuk/{id}`, `GET /uang-keluar/{id}`
Satu data dalam bentuk lengkap (`{"data": {...}}`). Uang masuk & uang keluar menyertakan `url_bukti` (dan `url_nota` per reimburse)
berupa **URL bertanda tangan yang berlaku 10 menit**: buka langsung tanpa header token; minta detail lagi bila sudah kedaluwarsa.

## 5. Rekonsiliasi dengan mutasi bank

Pencocokan sepenuhnya di web finance; web teknisi tidak menerima tanda balik. Gunakan `nomor_referensi`, `waktu_transfer`,
`jumlah`, `rekening_tujuan` / `rekening_sumber`, dan data `pengirim` / `penerima`. Semua isian referensi bersifat opsional,
jadi data lama dan sebagian data baru bisa `null`.

## 6. Catatan data lama

- Pembayaran yang dulu sudah dihapus permanen (sebelum Beta-Version-1.9.9.15) tidak bisa dikembalikan; cek silang tarikan awal
  dengan mutasi bank.
- Invoice lama: `total_sebelum_diskon` bisa `null` bila tidak bisa dihitung ulang.
- Nama mitra terdaftar diambil dari salinan data Billing yang tersimpan saat admin membuka halaman tagihan / pembayaran;
  bila belum tersalin, `nama` bernilai `null` (gunakan `pelanggan.id`).
