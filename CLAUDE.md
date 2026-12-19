# Panduan Agent AI — Web Teknisi

Web ini **production** (port dev 8080, DB clone `teknisi_by_claude`). Jangan membaca seluruh kode;
mulai dari dokumen di bawah, lalu buka hanya file yang ditunjuk.

1. [docs/DOKUMENTASI.md](docs/DOKUMENTASI.md) — peta utama. Penting:
   §2 struktur kode, §3 login/role/izin, §4 peta route, §15 **aturan production**, §16 scheduler & pengujian,
   §18 risiko terbuka.
2. Desain modul besar: `docs/RANCANGAN-*.md` (indeks di DOKUMENTASI §17).

## Aturan singkat

- Ikuti DOKUMENTASI §15: perubahan DB aditif, fitur baru di belakang saklar dengan default = perilaku lama,
  route admin baru wajib `izin:...`.
- Uji hanya di DB clone `*_by_claude`; jangan sentuh DB asli. Jangan tampilkan isi `.env` atau token.
  Jangan commit kecuali diminta owner.
- Jalankan `php artisan test` sebelum menyatakan selesai, dan sebutkan jumlah test yang lulus.

## Commit & versi (bila owner minta commit)

- Web ini sudah lama production: **jangan pakai kata "Beta"** di pesan commit atau nomor versi baru.
- Format pesan commit rilis: `Version-x.y.z.w (ringkasan singkat)`, melanjutkan nomor terakhir
  (commit terakhir yang masih ber-Beta: `Beta-Version-1.9.10.9` → berikutnya `Version-1.9.10.10`).
- Penyebutan "Beta 1.9.x" di docs lama adalah riwayat; biarkan, jangan diubah.
- Push ke branch `master` (remote `skytama`, github teknisi-skytama).

## Ketergantungan ke Web Gudang

User, barang/stok, customer, dan Telegram berasal dari API Web Gudang
(`config('api.base_url')` = env `APP_URL_API`, dipanggil lewat `ApiResponse` di `app/Helpers/helpers.php`;
batch penjualan lewat `App\Services\PenjualanGudang`).

- Kontrak endpoint: `C:\xampp\htdocs\gudang-by-claude\docs\API.md`.
- Endpoint mana dipakai siapa: `C:\xampp\htdocs\gudang-by-claude\docs\CODE_MAP.md` §4.
- Aturan gudang v1.7 yang berlaku untuk teknisi (token akun nonaktif 401, mitra tidak boleh tulis stok,
  kirim ulang `penjualan`/`pembelian` aman): DOKUMENTASI §1.

Bila fitur teknisi butuh perubahan di API gudang, jangan ubah respons endpoint lama. Tambah endpoint baru di
gudang, atau minta persetujuan owner dulu (lihat `gudang-by-claude/CLAUDE.md` §2).
