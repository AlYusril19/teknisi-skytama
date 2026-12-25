# Kebutuhan Web Teknisi untuk Web Finance

> Status: **T1–T10 selesai dikerjakan 24 Desember 2026**, dirilis di v1.29.0.
> Test: `tests/Feature/KebutuhanFinanceTest.php`. Bagian "Sekarang" di §3 menjelaskan keadaan sebelum dikerjakan (kode `f26050d`, v1.28.3).
> Kontrak yang berlaku sekarang: [`API-FINANCE-V1.md`](API-FINANCE-V1.md). Rancangan awal: [`RANCANGAN-INTEGRASI-FINANCE.md`](RANCANGAN-INTEGRASI-FINANCE.md).

## 1. Kesimpulan

API finance teknisi **sudah jadi dan bisa dipakai**; tidak perlu dibangun ulang. 26 test pembayaran, pencairan, dan API lolos.
Yang tersisa adalah celah yang bisa membuat angka finance salah atau tidak bisa dicocokkan:

| No | Prioritas | Pekerjaan | Risiko bila dibiarkan | Status |
|---|---|---|---|---|
| T1 | 🔴 Wajib | Hapus invoice tidak boleh menghilangkan pembayaran | Finance tetap menghitung uang yang sudah dibatalkan | selesai |
| T2 | 🔴 Wajib | Setiap uang punya rekening atau kas | Saldo kas dan bank di finance tidak bisa dihitung | selesai |
| T3 | 🔴 Wajib | Cegah pembayaran dan invoice tercatat ganda | Uang masuk tercatat dua kali | selesai |
| T4 | 🔴 Wajib | Jangan tagih penjualan yang ditagih gudang | Satu penjualan muncul sebagai dua tagihan | selesai |
| T5 | 🟠 Penting | Perubahan pembayaran sah terlihat di API | Angka di finance berubah tanpa penjelasan | selesai (pilihan A) |
| T6 | 🟠 Penting | Tanggal uang keluar yang benar | Reimburse masuk ke bulan yang salah | selesai |
| T7 | 🟠 Penting | Perintah `finance:cek` dan `perlu_dicek` | Data kurang lengkap baru ketahuan saat tutup buku | selesai |
| T8 | 🟠 Penting | Barang di invoice masih sama dengan gudang | Tagihan memuat penjualan yang sudah dihapus | selesai |
| T9 | 🟡 Pelengkap | Nama pelanggan disimpan di invoice | Nama pelanggan kosong di finance | selesai |
| T10 | 🟡 Pelengkap | Bukti bayar tidak publik | Bukti terbuka bagi siapa pun yang punya alamatnya | selesai untuk berkas baru |

Hal yang perlu diputuskan owner ada di §4.

## 2. Pembagian tugas antar web (keputusan owner 23–24 Desember 2026)

- Semua yang terkait teknisi ditagih dan dibayar di teknisi: laporan kerja, barang laporan, dan **semua penjualan ke mitra**,
  termasuk order katalog mitra. Bukti bayarnya juga di teknisi.
- Gudang hanya mengirim tagihan miliknya: penjualan ke customer non-mitra, order katalog tamu, dan pembelian dari supplier.
- Finance hanya membaca lewat API masing-masing web. Gaji tidak dikirim.
- Billing: data lama tidak dilengkapi; finance memakai tanggal mulai dan saldo awal sendiri.

Pembanding: `gudang-by-claude/docs/API-FINANCE-V1.md` dan `billing - by Claude/docs/API-FINANCE-V1.md`.

## 3. Pekerjaan

Prinsip: hanya menambah kolom, tabel, atau field API. Field API lama tidak berubah nama maupun arti.

### T1. Hapus invoice tidak boleh menghilangkan pembayaran 🔴

**Hasil.** Sesuai usulan. Alasan batal diisi di layar. Invoice batal tidak membawa rincian karena isinya dilepas untuk ditagih ulang.

**Sekarang.** `PenagihanController@destroy` dan `MitraLuarController@hapus` mengizinkan hapus bila semua pembayarannya batal. Foreign
key `pembayaran.penagihan_id` memakai `cascade`, jadi baris pembayaran batal ikut terhapus. Soft delete di model tidak menolong,
karena penghapusan terjadi di database. Sudah dibuktikan di DB clone: baris itu hilang dari `/uang-masuk`.

**Akibat.** Pembayaran dikonfirmasi → ditarik finance → dibatalkan → invoice dihapus sebelum tarikan berikutnya. Finance tidak
pernah menerima status `dibatalkan`. Invoice yang dihapus juga tidak pernah diberitahukan. Ini bertentangan dengan
`API-FINANCE-V1.md` §2, "Data tidak pernah dihapus".

**Usulan.** Hapus invoice menjadi **batal**:
- Kolom baru di `penagihan`: `deleted_at`, `dibatalkan_oleh`, `dibatalkan_at`, `alasan_batal`; model memakai `SoftDeletes`.
- Laporan kerja dilepas seperti sekarang. Baris `penjualan` (salinan barang) harus dihapus **secara eksplisit**. Dulu ikut
  cascade; bila tertinggal, barangnya dianggap sudah ditagih dan tidak bisa ditagih ulang.
- Bekukan total (`DiskonTagihan::bekukan`) sebelum isinya dilepas, supaya invoice batal tetap menampilkan nilai aslinya.
- API: `queryInvoice()` memakai `withTrashed()`, `status` baru `dibatalkan`, field `dibatalkan`. `/ringkasan` tidak menghitungnya.
- `Pembayaran::penagihan()` memakai `withTrashed()` supaya `/uang-masuk` tetap memuat data invoicenya.

**Selesai bila:** setelah invoice dihapus, `/uang-masuk/{id}` dan `/invoice/{id}` tetap ada berstatus `dibatalkan`, muncul lewat
`diubah_sejak`, dan laporan serta barangnya bisa ditagih ulang.

### T2. Setiap uang punya rekening atau kas 🔴

**Hasil.** Sesuai usulan. Kas belum punya halaman pengaturan; isinya tetap dua kas dari owner.

**Sekarang.**

| Tempat | Celah |
|---|---|
| Catat manual admin (`PembayaranController@store`) | Cara bayar boleh "Tidak dicatat"; transfer boleh tanpa rekening |
| Semua pembayaran tunai | Kas penerima tidak dicatat (`rekening_tujuan` = `null`) |
| Pencairan reimburse transfer | "Dari rekening" boleh "Tidak dicatat" |
| Pencairan reimburse tunai | Kas sumber tidak dicatat |
| Konfirmasi kiriman mitra | Uang tunai diterima tanpa memilih kas |

**Usulan.**
- Tabel baru `kas_tunai` (`nama`, `aktif`, `urutan`), isi awal **Cash Finance** dan **Kas Brankas** seperti di gudang. **Jangan**
  memasukkan kas ke `rekening_bank`: tabel itu tampil ke mitra dan di invoice sebagai tujuan transfer.
- Kolom `kas_id` (boleh kosong) di `pembayaran` dan `pencairan_reimburse`.
- Untuk data baru: cara bayar wajib; transfer wajib rekening; tunai wajib kas. Kiriman tunai dari mitra: kas dipilih admin saat
  konfirmasi. Berlaku juga di form edit pembayaran (`PengajuanPembayaran::KOLOM`).
- `sudah_dibayar` tetap tanpa kas, karena bukan uang keluar baru.
- API: field baru `kas_tujuan` (uang masuk), `kas_sumber` (uang keluar), dan endpoint `GET /kas`. `rekening_tujuan` dan
  `rekening_sumber` tidak berubah. `/ringkasan` memisahkan tunai per kas.
- Data lama tetap `null` dan ditandai lewat T7. Tidak ditebak.

**Selesai bila:** semua uang baru di API punya rekening atau kas, kecuali `sudah_dibayar`.

### T3. Cegah pencatatan ganda 🔴

**Hasil.** Sesuai usulan. Index unik dipasang oleh migration hanya bila tidak ada data ganda; bila dilewati, `finance:cek` memberi tahu. Diuji dengan kiriman ulang
berurutan, belum dengan dua proses yang benar-benar bersamaan.

**Sekarang** (dari pembacaan kode; belum diuji dengan proses bersamaan).
- `PembayaranController@store`, `PembayaranMitraController@store`, dan `MitraLuarController@bayar` memeriksa sisa tagihan lalu
  menyimpan tanpa transaksi dan kunci baris. Tombol yang tertekan dua kali saat mengangsur bisa mencatat dua pembayaran; dua kiriman
  bersamaan bisa melebihi tagihan. `PersetujuanPembayaran` sudah memakai kunci dan bisa dicontoh.
- `PembayaranTagihan::konfirmasi` dan jalur batal lama (saklar persetujuan mati) juga tanpa kunci.
- `PenagihanController@store` membuat invoice dulu, baru membaca barang dari gudang, tanpa transaksi. Respons gudang tidak dicek:
  bila gudang mati atau menjawab galat, barang bisa terlewat tanpa peringatan atau invoice kosong tertinggal.
- `penjualan.penjualan_id` tidak unik di database.

**Usulan.**
- `kunci_kirim` (uuid unik per form) di `pembayaran`; kiriman ulang mengembalikan baris yang sama. Contoh:
  `gudang-by-claude/app/Support/Pembayaran.php`.
- Bungkus dengan `DB::transaction` dan `lockForUpdate` pada baris `penagihan`, lalu hitung sisa di dalam kunci.
- Buat invoice: ambil data gudang **sebelum** transaksi, tolak dengan pesan jelas bila respons gagal, lalu simpan semuanya dalam
  satu transaksi.
- Index unik `penjualan.penjualan_id` hanya setelah dipastikan tidak ada data ganda di production.

**Selesai bila:** test dua kiriman sama menghasilkan satu baris, kiriman melebihi sisa ditolak, dan gudang mati tidak meninggalkan
invoice.

### T4. Jangan tagih penjualan yang ditagih gudang 🔴

**Hasil.** Tahap A dan B selesai.

**Sekarang.** Halaman Penagihan menampilkan semua customer gudang. `GET /api/get-penjualan-mitra/{id}` mengembalikan penjualan
customer mana pun, termasuk **non-mitra** yang tagihannya sudah ada di gudang. (Temuan B28 di `KNOWN_ISSUES.md` gudang.)

**Usulan tahap A, cukup di teknisi.** Bila customer tidak punya `mitra_id` (ada di respons `/api/get-customer`), barang gudang tidak
diikutkan di `PenagihanController@show` dan `@store`; tampilkan keterangan "Barang ditagih di web gudang". Laporan kerjanya tetap
ditagih di teknisi.

**Usulan tahap B, perlu perubahan gudang.** Ada satu kasus yang tidak tertangkap tahap A: customer non-mitra sudah membayar di gudang,
lalu dijadikan mitra. Penjualan itu tetap milik gudang. Gudang perlu menambah field, misalnya `ditagih_gudang`, di
`get-penjualan-mitra` dan teknisi melewatinya. Kerjakan di sesi gudang dengan izin owner.

**Selesai bila:** customer non-mitra hanya bisa ditagih laporan kerjanya, dan tagihan mitra tidak berubah.

#### Tahap B (selesai 24 Desember 2026, izin owner untuk G1)

- **Gudang:** `GET /api/get-penjualan-mitra/{id}` mengirim `ditagih_gudang` di tiap penjualan, dihitung dari aturan pemilik tagihan yang sudah ada.
- **Teknisi:** `PembuatanTagihan::milikGudang()` melewati penjualan bertanda itu di halaman Penagihan, pembuatan tagihan, dan Tagihan Mendatang.
  Admin melihat keterangan jumlah pembelian yang dilewati.
- Tanpa migration dan tanpa mengubah data lama; tagihan yang sudah terbit tetap. Gudang versi lama tanpa field itu = perilaku tahap A,
  jadi kedua web boleh dipasang dengan urutan bebas.

### T5. Perubahan pembayaran sah terlihat di API 🟠

**Hasil.** Pilihan A, ditambah `disetujui_oleh`. Alasan batal untuk pembayaran sah kini selalu wajib.

**Sekarang.** Sejak v1.28.0 nominal, tanggal, cara bayar, dan rekening pembayaran sah bisa diubah lewat `PersetujuanPembayaran`. API hanya
mengirim nilai terakhir. Finance melihat angka berubah tanpa tahu siapa, kapan, dan mengapa, termasuk pada bulan yang sudah
ditutup. Di gudang, baris pembayaran tidak bisa diubah: salah catat berarti batal lalu catat baru.

**Usulan.** Pilih salah satu (§4 no. 2):
- **A (disarankan):** alur edit tetap. API menambah field `perubahan`: daftar `{pada, oleh, alasan, sebelum, sesudah}` dari
  `pengajuan_pembayaran` berstatus `disetujui` dan jenis `edit`. Tidak perlu tabel baru.
- **B:** nominal, tanggal, cara bayar, dan rekening tidak bisa diedit; harus batal lalu catat baru.

Tambahan: saat saklar `pembayaran_perlu_persetujuan` mati, alasan batal masih opsional. Wajibkan untuk pembayaran yang sudah sah.

### T6. Tanggal uang keluar yang benar 🟠

**Hasil.** Sesuai usulan.

**Sekarang.** `/uang-keluar` dan `/ringkasan` menyaring dengan `dicairkan_at`, yaitu saat admin menekan tombol. Transfer 31 Desember yang
dicatat 2 Januari masuk Januari. `waktu_transfer` boleh kosong, dan pencairan tunai tidak punya tanggal bayar.

**Usulan.**
- Kolom `tanggal_bayar` di `pencairan_reimburse`, wajib untuk data baru, bawaan hari ini.
- API menambah field `tanggal_bayar`; untuk data lama = tanggal `waktu_transfer`, atau `dicairkan_at` bila kosong.
- Arti `dari`/`sampai` di `/uang-keluar` berubah ke tanggal ini. Aman selama finance belum memakainya; tulis di kontrak.
- `tanggal_bayar` di `PembayaranController@store` dan `PembayaranMitraController@store` tidak boleh setelah hari ini. Form mitra tidak
  terdaftar sudah begitu.

### T7. Perintah `finance:cek` dan `perlu_dicek` 🟠

**Hasil.** Sesuai usulan. `finance:cek` juga memeriksa penjualan yang tercatat di lebih dari satu tagihan.

Billing sudah punya keduanya; ikuti namanya supaya finance memperlakukan semua web sama.
- `php artisan finance:cek --dari= --sampai=` (hanya baca): total, selisih dengan `/ringkasan`, status invoice yang tidak sesuai
  pembayarannya, lebih bayar, pembayaran mirip ganda, dan baris yang perlu dicek.
- Field `perlu_dicek` di uang masuk dan keluar: `rekening_tujuan_kosong`, `kas_kosong`, `sumber_kosong`, `metode_tidak_dikenal`.
- `sisa` di API dipotong di angka 0, jadi lebih bayar tidak terlihat. Tambahkan field `lebih_bayar` di invoice.

### T8. Barang di invoice masih sama dengan gudang 🟠

**Hasil.** Sesuai usulan. Hanya admin yang melihat peringatannya. Bila gudang tidak bisa dibaca, tampil "tidak bisa dibandingkan", bukan "hilang".

**Sekarang.** Teknisi menyimpan salinan `penjualan_id`, nilai, dan tanggal saat invoice dibuat. Gudang tidak tahu penjualan itu sudah
ditagih, jadi masih bisa menghapusnya. Invoice teknisi tidak ikut berubah.

**Usulan.** Halaman detail invoice membandingkan salinan dengan `GET /api/get-penjualan-by-ids`, lalu menampilkan peringatan bila hilang atau
nilainya berbeda. Jangan mengubah invoice secara otomatis. Pencegahan di sisi gudang adalah pekerjaan terpisah.

### T9. Nama pelanggan disimpan di invoice 🟡

**Hasil.** Sesuai usulan.

Nama mitra di API diambil dari cache 7 hari yang terisi saat admin membuka halaman tagihan. Setelah cache kosong, `nama` = `null`.
Usulan: kolom `pelanggan_nama` dan `pelanggan_mitra_id` di `penagihan`, diisi saat invoice dibuat; cache dipakai untuk data lama.

### T10. Bukti bayar tidak publik 🟡

**Hasil.** Sesuai usulan untuk bukti bayar dan bukti pencairan. **Sisa:** berkas lama masih di disk publik, jadi alamat lamanya tetap terbuka; memindahkannya
perlu izin owner. Foto nota reimburse tidak termasuk pekerjaan ini dan masih publik.

`bukti_bayar` dan `bukti_pencairan` disimpan di disk `public`, jadi bisa dibuka tanpa login oleh siapa pun yang tahu alamatnya.
Batas 10 menit di API finance tidak melindungi alamat aslinya. Usulan: berkas baru di disk `local`, dibuka lewat rute yang memeriksa
izin; berkas lama tetap bisa dibaca. `FinanceController@berkas` perlu membaca kedua disk.

## 4. Keputusan owner (24 Desember 2026)

1. **Ongkir order katalog mitra:** dinonaktifkan dulu (dikerjakan di gudang v1.15). **Rencana:** nanti ongkir masuk ke tagihan teknisi sebagai baris
   "Ongkir" di invoice, nilainya dari field baru API gudang (`docs/RANCANGAN_PEMBAYARAN.md` §15 di gudang). Belum dikerjakan.
2. **Edit pembayaran sah:** pilihan A (T5).
3. **Uang kembali ke mitra:** perlu dibuat, masuk saldo seperti cashback / revenue, dan dicairkan dengan cara yang sama. **Selesai**, di belakang
   saklar `saldo_mitra`: [`RANCANGAN-SALDO-MITRA.md`](RANCANGAN-SALDO-MITRA.md).
4. **Daftar kas:** sama dengan gudang, yaitu Cash Finance dan Kas Brankas.

## 5. Urutan pengerjaan

1. T1 dan T3: menjaga data yang sudah ada, tidak menunggu keputusan.
2. T4 (tahap A, lalu tahap B bersama gudang).
3. T2 dan T6: satu migration dan form yang sama, setelah keputusan no. 4.
4. T5, T7, T8.
5. T9 dan T10.

Finance sebaiknya mulai menarik data produksi setelah T1–T4 terpasang.

Tiap tahap: migration baru (nama setelah `2027_01_14_100000`), test, perbarui `API-FINANCE-V1.md`, `DOKUMENTASI.md`, dan `config/panduan.php` bila
layar berubah. Commit hanya bila diminta owner.

Test dijalankan **berurutan**, bukan beberapa proses sekaligus: semuanya memakai satu database `teknisi_by_claude_test`.

```bash
php artisan test --filter="ApiFinanceTest|PembayaranFinanceTest|PencairanReimburseTest|PersetujuanPembayaranTest"
```

## 6. Pemeriksaan saat dipasang di production

- Cadangkan database, lalu jalankan `php artisan migrate --force` segera setelah kode baru terpasang. Halaman tagihan, pembayaran, dan pencairan
  membutuhkan kolom barunya.
- Jalankan `php artisan finance:cek --dari=<tanggal mulai finance>` dan bereskan galatnya sebelum finance menarik data.
- `TrustProxies` belum diisi. Bila HTTPS berakhir di proxy, API menjawab `403` dan daftar IP memeriksa IP proxy. Isi proxy tepercaya;
  jangan langsung mematikan `FINANCE_API_WAJIB_HTTPS`.
- Pasang gudang v1.15.0 agar pembagian tagihan di §2 berlaku.
- Finance mencocokkan rekening antar web dengan **bank + nomor rekening**, bukan `id`. Samakan penulisan nomor di teknisi, gudang, billing.
- Token dibuat superadmin di **Pengaturan → Integrasi Finance** setelah web finance siap.

## 7. Dokumen lama yang perlu dibetulkan

Sudah dibetulkan: bagian atas `DOKUMENTASI.md` dan `API-FINANCE-V1.md` §2.

## 8. Yang sudah baik, tidak perlu diubah

Token terpisah dan bisa dicabut, batas permintaan, log tarikan, kursor, status `menunggu` yang dipisah dari uang sah, diskon sebelum dan
sesudah, total invoice dibekukan, laporan terkunci setelah masuk invoice (kecuali mitra tidak terdaftar yang belum membayar), dan
pencairan reimburse yang tidak pernah dihapus.
