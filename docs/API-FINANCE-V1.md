# API Finance v1: panduan untuk tim web finance

API ini **hanya baca**. Web finance menarik data tagihan (invoice), uang masuk (pembayaran tagihan), dan uang keluar
(pencairan reimburse, dan saldo mitra yang dicairkan atau ditransfer kembali) dari web laporan teknisi. Tidak ada endpoint tulis. Gaji tidak dikirim. Tidak ada biaya admin bank.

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
- Data **tidak pernah dihapus**. Invoice, pembayaran, dan pencairan yang dibatalkan tetap dikirim dengan status `dibatalkan`.
- Field baru bisa ditambahkan sewaktu-waktu. Abaikan field yang tidak dikenal.
- Nilai yang tidak tercatat (data lama sebelum fitur ada) dikirim `null`.

## 3. Daftar & sinkronisasi bertahap

Endpoint daftar (`/invoice`, `/uang-masuk`, `/uang-keluar`) menerima parameter:

| Parameter | Isi |
|---|---|
| `dari`, `sampai` | Rentang **tanggal transaksi** `YYYY-MM-DD`: tanggal invoice / tanggal bayar. Uang keluar memakai `tanggal_bayar`, bukan waktu pencatatannya |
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
| `status` | `belum_dibayar` / `diangsur` / `lunas` / `dibatalkan` (`status_asli` = nilai di web teknisi) |
| `dibatalkan` | `{oleh_id, oleh, pada, alasan}`, `null` bila tidak batal |
| `pelanggan` | `{jenis: mitra / mitra_tidak_terdaftar, id, mitra_id, nama}`. Nama disimpan saat invoice dibuat; invoice lama bisa `null` (§6) |
| `total_sebelum_diskon` | Nilai sebelum diskon (`null` bila data lama tidak bisa dihitung) |
| `total_diskon` | Besar potongan diskon |
| `total_tagihan` | Yang harus dibayar (= sebelum diskon − diskon) |
| `total_dibekukan` | `true` = angka dibekukan saat invoice dibuat / diubah; `false` = invoice lama, dihitung saat ditarik |
| `terbayar`, `menunggu_konfirmasi`, `sisa` | Pembayaran sah, yang masih menunggu konfirmasi admin, dan sisa tagihan |
| `dibayar_dari_saldo` | Bagian dari `terbayar` yang diambil dari saldo mitra. Bukan uang masuk baru, jadi tidak ada di `/uang-masuk` maupun di daftar `pembayaran` rinci |
| `lebih_bayar` | Kelebihan pembayaran sah di atas total tagihan (`sisa` tidak pernah minus) |
| `lunas_at`, `dibuat_at`, `diubah_at` | |

Invoice `dibatalkan`: `total_tagihan` tetap nilai aslinya, `sisa` = 0, dan tidak dihitung di `/ringkasan`. Rinciannya kosong karena laporan
dan barangnya dilepas untuk ditagih ulang di invoice lain. Pembayarannya selalu sudah dibatalkan lebih dulu.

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
  "kas_tujuan": null,
  "pengirim": { "nama": "BUDI SANTOSO", "bank": "BRI", "rekening": "****8812" },
  "nomor_referensi": "TRF20261210ABC",
  "tanggal_bayar": "2026-12-10",
  "waktu_transfer": "2026-12-10T09:14:00+07:00",
  "jumlah": 1750000,
  "jumlah_tagihan": 1750000,
  "kelebihan": 0,
  "catatan": null,
  "dikonfirmasi": { "oleh_id": 3, "oleh": "Andi", "pada": "2026-12-10T10:02:11+07:00" },
  "dibatalkan": null,
  "perubahan": [],
  "perlu_dicek": [],
  "ada_bukti": true,
  "diubah_at": "2026-12-10T10:02:11+07:00"
}
```

`metode`: `transfer` / `tunai` / `null` (data lama tidak mencatat). `rekening_tujuan` = rekening perusahaan yang dipilih.
`kas_tujuan` = `{id, nama}` kas penerima uang tunai. Data baru yang sudah dikonfirmasi selalu punya salah satunya.

`jumlah` = uang yang benar-benar diterima; cocokkan nilai ini dengan mutasi bank. `jumlah_tagihan` = bagian yang membayar invoice, `kelebihan` =
bagian yang masuk saldo mitra (utang perusahaan ke mitra). `jumlah` = `jumlah_tagihan` + `kelebihan`. Pembagiannya bisa berubah bila
admin memindahkan pembayaran salah transfer ke saldo; `jumlah` tetap.

**`perubahan`**: riwayat edit pembayaran sah, terlama dulu; `[]` bila tidak pernah diedit. Hanya edit yang sudah disetujui, dan hanya kolom yang
berubah. Nilai di baris utama selalu yang terbaru.

```json
"perubahan": [{
  "pada": "2026-12-20T09:00:00+07:00", "oleh": "Andi", "disetujui_oleh": "Super", "alasan": "salah ketik",
  "sebelum": { "jumlah": 1000000, "rekening_tujuan_id": 1 },
  "sesudah": { "jumlah": 1750000, "rekening_tujuan_id": 2 }
}]
```

Nama kolom di `sebelum` / `sesudah`: `jumlah`, `tanggal_bayar`, `metode`, `rekening_tujuan_id`, `kas_tujuan_id`, `nomor_referensi`, `waktu_transfer`,
`pengirim_nama`, `pengirim_bank`, `pengirim_rekening`.

**`perlu_dicek`** (uang masuk dan uang keluar): kode data yang kurang lengkap; `[]` bila lengkap. Barisnya tetap uang sah dan tetap dihitung.

| Kode | Arti |
|---|---|
| `metode_tidak_dikenal` | Cara bayar tidak dicatat |
| `rekening_tujuan_kosong` | Uang masuk lewat transfer tanpa rekening tujuan |
| `kas_kosong` | Uang masuk tunai tanpa kas |
| `sumber_kosong` | Uang keluar tanpa rekening / kas sumber |

### `GET /uang-keluar`
Satu baris = satu kali uang keluar. `jenis` membedakan sumbernya:

| `jenis` | Arti | `id` |
|---|---|---|
| `pencairan_reimburse` | Reimburse satu teknisi untuk satu periode | angka, mis. `15` |
| `pencairan_saldo` | Saldo mitra dicairkan (dibayar tanggal 25–30) | teks, mis. `"saldo-7"` |
| `transfer_kembali` | Kelebihan bayar mitra ditransfer kembali | teks, mis. `"saldo-8"` |

Simpan `id` sebagai **teks**. Saldo mitra baru muncul setelah uangnya benar-benar dibayar, bukan saat diajukan atau disetujui. `dari`/`sampai` memakai
`tanggal_bayar` (sejak Desember 2026; sebelumnya waktu pencairan dicatat).

| Field | Isi |
|---|---|
| `periode` | `YYYY-MM`. Saldo mitra: bulan `tanggal_bayar` |
| `tanggal_bayar` | Tanggal uang keluar. Data lama: tanggal `waktu_transfer`, atau tanggal pencairan dicatat bila kosong |
| `status` | `dicairkan` / `dibatalkan` |
| `metode` | `transfer` / `tunai` / `sudah_dibayar` (reimburse lama yang dibayar di luar sistem sebelum fitur ada: **bukan** uang keluar baru, jangan dicocokkan ke mutasi) |
| `penerima` | `{id, nama, jenis, bank, rekening, atas_nama}`: rekening penerima saat dicairkan (nomor lengkap). `jenis`: `teknisi` / `mitra` / `mitra_tidak_terdaftar`; untuk mitra, `id` sama dengan `pelanggan.id` |
| `rekening_sumber` | Rekening perusahaan sumber transfer (`null` bila tidak dicatat / tunai) |
| `kas_sumber` | `{id, nama}` kas sumber uang tunai (`null` bila transfer / tidak dicatat) |
| `perlu_dicek` | Lihat `/uang-masuk` |
| `total`, `jumlah_reimburse`, `rincian[]` | Untuk saldo mitra `rincian` = `[]`. Rincian reimburse: `reimburse_id, jenis, tanggal_beli, nominal_diajukan, nominal_disetujui, laporan_id` |
| `dicairkan`, `dibatalkan` | `{oleh_id, oleh, pada}` (+ `alasan` untuk pembatalan) |

Pencairan yang dibatalkan tetap ada; reimburse-nya akan muncul lagi di pencairan baru dengan `id` berbeda.

### `GET /rekening`
Rekening perusahaan (`id, bank, kode_bank, nomor, atas_nama, cabang, aktif, diubah_at`). Tanpa paginasi.

### `GET /kas`
Kas tunai perusahaan: Cash Finance dan Kas Brankas. Tanpa paginasi. Web gudang mengirim kas yang sama lewat `/rekening` (`id` seperti `kas-1`,
`jenis: tunai`), jadi cocokkan antar web dengan **nama kas**, bukan `id`.

### `GET /ringkasan?dari=YYYY-MM-DD&sampai=YYYY-MM-DD`
Ringkasan periode: invoice terbit yang tidak dibatalkan (sebelum diskon, diskon, tagihan), uang masuk sah per rekening tujuan,
uang keluar (reimburse dan saldo mitra yang dicairkan, tanpa `sudah_dibayar`) per rekening sumber. Uang tunai dipisah di `per_kas`; `kas_id: null` = kasnya tidak dicatat.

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
- Invoice yang dihapus sebelum Desember 2026 benar-benar hilang beserta pembayaran batalnya. Sejak itu, menghapus invoice = membatalkan.
- Pembayaran dan pencairan lama tanpa cara bayar, rekening, atau kas tidak ditebak: ditandai di `perlu_dicek`.
- Nama pelanggan di invoice lama diambil dari salinan daftar customer yang tersimpan saat admin membuka halaman tagihan / pembayaran;
  bila belum tersalin, `nama` bernilai `null` (gunakan `pelanggan.id`).
