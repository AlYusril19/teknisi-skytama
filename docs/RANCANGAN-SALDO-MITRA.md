# Saldo dan Uang Kembali Mitra

> Status: **selesai dibangun 24 Desember 2026**, di belakang saklar `saldo_mitra` (Pengaturan Umum, hanya superadmin, bawaan mati).
> Kode: `SaldoMitraLayanan`. Test: `SaldoMitraTest`.

## 1. Keputusan owner (24 Desember 2026)

| Hal | Keputusan |
|---|---|
| Tempat saldo | Di teknisi, terpisah dari saldo billing |
| Kegunaan | Membayar tagihan teknisi mitra itu sendiri, atau dicairkan |
| Persetujuan | Hanya uang keluar: pencairan dan transfer kembali disetujui superadmin. Saldo masuk tidak perlu persetujuan |
| Lebih bayar | Masuk saldo **atau** ditransfer kembali |
| Waktu pencairan | Tanggal bayar 25–30 setiap bulan. Transfer kembali boleh kapan saja (tafsiran, sudah disampaikan ke owner) |

## 2. Alur

1. **Saldo masuk**, dicatat admin:
   - pembayaran di atas sisa tagihan (catat manual atau saat menyetujui kiriman mitra): pilih kelebihannya masuk saldo atau ditransfer kembali;
   - tombol dompet di baris pembayaran = pindahkan pembayaran yang salah transfer ke saldo. Alasan wajib; status tagihan dihitung ulang.
2. **Dipakai**: tombol **Bayar dari saldo** di halaman tagihan. Batal = saldo kembali.
3. **Keluar**, di menu **Saldo Mitra**: ajukan → superadmin menyetujui / menolak → isi pembayaran (tanggal, rekening atau kas, bukti).
   Pengajuan superadmin langsung disetujui. Saldo berkurang sejak diajukan; ditolak atau dibatalkan (alasan wajib) = saldo kembali.
4. Mitra terdaftar melihat saldo dan riwayatnya di halaman **Tagihan Saya**.

## 3. Aturan data

- `pembayaran.jumlah_dibayar` tetap berarti bagian untuk tagihan; `pembayaran.kelebihan` = bagian yang masuk saldo. Uang yang diterima = jumlah keduanya (`diterima()`).
- Bayar dari saldo = baris `pembayaran` bermetode `saldo`. Bukan uang masuk; scope `uangMasuk()` membuangnya. Tidak bisa diedit, hanya dibatalkan.
- `saldo_mitra.saldo` hanya diubah lewat `SaldoMitraLayanan` dalam kunci baris dan tidak bisa minus. `finance:cek` membandingkannya dengan hasil hitung riwayat.
- Urutan kunci: pembayaran / pencairan → penagihan → saldo.
- Transfer kembali wajib menunjuk pembayaran asal dan tidak boleh melebihi kelebihannya, supaya tidak dipakai menghindari batas tanggal 25–30.
- Pembayaran yang kelebihannya sudah dipakai atau dikembalikan tidak bisa dibatalkan, dan nominalnya tidak bisa diedit.
- Mitra tetap tidak bisa mengirim nominal di atas sisa tagihan; kelebihan dicatat admin.
- Mematikan saklar menyembunyikan fitur, tidak menghapus saldo. Pembatalan pembayaran tetap mengembalikan saldo dengan benar.

## 4. Yang dikirim ke web finance

Rinciannya di [`API-FINANCE-V1.md`](API-FINANCE-V1.md).

| Kejadian | Dikirim sebagai |
|---|---|
| Mitra transfer lebih | Satu uang masuk sebesar uang yang diterima (`jumlah`), dengan `jumlah_tagihan` dan `kelebihan` |
| Uang masuk ke saldo | Bukan uang keluar |
| Saldo dipakai bayar tagihan | Bukan uang masuk. Terlihat di invoice sebagai `dibayar_dari_saldo` |
| Dicairkan / ditransfer kembali | `/uang-keluar` setelah benar-benar dibayar, satu baris per pencairan, `id` seperti `saldo-7` |
| Pencairan dibatalkan | Baris yang sama berstatus `dibatalkan` |
