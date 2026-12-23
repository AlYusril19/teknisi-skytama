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

- Pakai **Semantic Versioning** (semver.org): `MAJOR.MINOR.PATCH`, tanpa "Beta", tanpa angka ke-4.
  - **MAJOR** naik bila ada perubahan besar yang merombak arsitektur atau tidak kompatibel dengan versi lama:
    perombakan total tampilan, respons/kontrak API berubah sehingga web lain wajib ikut diubah, atau alur lama
    dihapus. MINOR dan PATCH kembali ke 0.
  - **MINOR** naik hanya untuk **fitur utama baru** yang berdiri sendiri dan kompatibel ke belakang: modul, menu, atau
    alur kerja yang sebelumnya tidak ada. PATCH kembali ke 0.
  - **PATCH** naik untuk perbaikan bug, peningkatan performa, tambalan keamanan, dokumentasi, dan **pengembangan
    fitur yang sudah ada**: tombol, tampilan, filter, kolom, popup, atau fungsi tambahan yang masih satu alur dengannya.
  - Cara memutuskan: "apakah ini fitur utama baru, atau lanjutan fitur yang sudah ada?" Lanjutan → PATCH, walaupun
    di `CHANGELOG.md` tertulis `### Added`. Ragu → PATCH.
- Pesan commit rilis: `vX.Y.Z: ringkasan singkat` (contoh `v1.12.0: ekspor laporan stok ke Excel`). Isi detail di
  badan commit. Commit kecil yang bukan rilis (mis. hanya docs/aturan) boleh tanpa nomor versi.
- Satu commit rilis = satu nomor versi, tidak dipakai ulang. Bila owner minta push, buat juga tag beranotasi
  `git tag -a vX.Y.Z -m "ringkasan"` dan push tag-nya (`git push <remote> vX.Y.Z`).
- Format lama ("Beta-...", "Version ...", "Version-1.9.10.x", "Billing_v0.1.x") adalah riwayat; jangan diubah.
- Versi terakhir format lama: `Version-1.9.10.12` → rilis berikutnya `v1.10.0` (angka ke-4 dihapus), lalu lanjut
  sesuai aturan di atas.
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
