# Rancangan: Tracking Lokasi Teknisi Selama Work Order (untuk Aplikasi Android)

> Status: **RANCANGAN, belum dikerjakan.** Dokumen ini pegangan saat aplikasi Android dikembangkan.
> Ditulis 9 Desember 2026, mengacu ke kode web Beta-Version-1.9.9.x.

## 1. Tujuan

Saat teknisi menekan **Mulai** pada sebuah work order (WO), posisinya direkam berkala sampai ia menekan
**Tunda** atau **Selesai**. Setelah itu admin bisa melihat **rute perjalanan** teknisi di peta: ke mana saja,
jam berapa, berapa jauh, dan berapa lama berhenti di tiap tempat.

Bukan tujuan: memantau teknisi di luar jam WO. Lokasi **hanya** direkam di antara Mulai dan Tunda/Selesai.

## 2. Kenapa perlu aplikasi Android (bukan web saja)

| | Web (browser) | Aplikasi Android |
|---|---|---|
| Rekam saat halaman WO terbuka & layar menyala | Bisa | Bisa |
| Rekam saat HP dikunci / pindah aplikasi | **Tidak**: browser menghentikan GPS | **Bisa**: *foreground service* |
| Hasil rute | Putus-putus | Utuh |
| Baterai | Boros karena layar harus menyala | Lebih hemat (layar boleh mati) |

Karena itu tracking yang andal dikerjakan di aplikasi Android. Web hanya **menampilkan** hasilnya
(bisa juga ikut merekam selama halaman terbuka sebagai cadangan, lihat bagian 9).

## 3. Yang sudah ada di web saat ini (acuan)

### 3.1 Login
- Web tidak punya user sendiri. Login diteruskan ke API **Gudang**: `POST {GUDANG}/api/login`
  (`email`, `password`), membalas `token` (Sanctum) dan `user`.
- Sumber: `app/Http/Controllers/LoginController.php`.
- Tabel `users` di web hanyalah salinan (*mirror*) dari Gudang (`app/Services/UserMirror.php`).
- Peran efektif: `HakAkses::peranUntuk($userId, $roleGudang)`. Teknisi = portal `teknisi` (role `staff`, `magang`).

### 3.2 Alur WO teknisi
- Aksi teknisi (`app/Services/AlurWorkOrder.php`, `AKSI_TEKNISI`):

  | Aksi | Dari status | Ke status |
  |---|---|---|
  | `mulai` | `ditugaskan`, `tertunda` | `dikerjakan` |
  | `tunda` | `ditugaskan`, `dikerjakan` | `tertunda` |
  | `selesai` | `dikerjakan` | `selesai` |

- Endpoint web: `POST /tugas/{workOrder}/aksi` (`TugasTeknisiController::aksi`). Field yang dikirim:
  - `aksi`, `catatan` (wajib untuk tunda & selesai);
  - `lat`, `lng`, `akurasi` (meter): satu titik GPS saat tombol ditekan;
  - `foto[]`: maksimal 4 foto, dikompres.
- Titik Mulai/Selesai disimpan di `work_order_log` (kolom `lat`, `lng`, `akurasi_m`, `jarak_m`), lalu dinilai oleh
  `DisiplinWorkOrder::periksaLokasi()`: jarak ke titik pelanggan dibandingkan radius `kpi_gps_radius_m`.
- Satu WO bisa dikerjakan **tim** (`work_order_teknisi`, satu teknisi `utama`). Tiap anggota tim punya rutenya sendiri.

### 3.3 Yang belum ada
- API JSON untuk aplikasi (`routes/api.php` masih kosong; semua route web memakai session).
- Tabel untuk menyimpan titik-titik rute.

## 4. Rancangan data (web)

Tabel baru, **hanya menambah**: tabel lama tidak diubah, data lama aman.

```sql
CREATE TABLE work_order_jejak (
  id            BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  work_order_id BIGINT UNSIGNED NOT NULL,
  user_id       BIGINT UNSIGNED NOT NULL,        -- teknisi (id Gudang)
  sesi          CHAR(36) NOT NULL,               -- UUID per sesi Mulai→Tunda/Selesai
  lat           DECIMAL(10,7) NOT NULL,
  lng           DECIMAL(10,7) NOT NULL,
  akurasi_m     SMALLINT UNSIGNED NULL,
  kecepatan_kmh DECIMAL(5,1) NULL,
  baterai       TINYINT UNSIGNED NULL,           -- % baterai HP (bantu baca rute putus)
  sumber        VARCHAR(10) NOT NULL DEFAULT 'android', -- android | web
  direkam_at    DATETIME NOT NULL,               -- waktu di HP saat titik diambil
  created_at    DATETIME NOT NULL,               -- waktu diterima server
  INDEX (work_order_id, user_id, direkam_at),
  UNIQUE (sesi, direkam_at)                    -- kiriman ulang tidak menggandakan titik
);
```

Perkiraan ukuran: 1 titik per 30 detik × 2 jam ≈ 240 baris per WO per teknisi (~15 KB).
Opsional: arsipkan / ringkas titik lebih dari 6 bulan.

Hasil ringkas yang disimpan di WO (opsional, supaya daftar cepat):
`work_order_teknisi.jejak_km`, `jejak_menit_diam`, `jejak_titik`, `jejak_putus_menit`.

## 5. Rancangan API (untuk Android)

Semua route memakai prefix `/api/v1` dengan header `Authorization: Bearer {token}`.
Token didapat dari login Gudang yang diteruskan web (sama dengan login web sekarang). Web memverifikasi token ke
Gudang (`/api/get-user/{id}` / `/api/user`) lalu menyimpan hasilnya di cache beberapa menit.

| Method & path | Guna |
|---|---|
| `POST /api/v1/login` | Teruskan ke Gudang, balas `token`, `user`, `peran`. Tolak user nonaktif / bukan portal teknisi. |
| `GET /api/v1/tugas` | Daftar WO teknisi (status ditugaskan, dikerjakan, tertunda). |
| `GET /api/v1/tugas/{id}` | Detail WO: pelanggan, titik lokasi sasaran, status. |
| `POST /api/v1/tugas/{id}/aksi` | Sama dengan web: `aksi`, `catatan`, `lat`, `lng`, `akurasi`, `foto[]`. Balasan untuk `mulai` menyertakan `sesi` (UUID) dan `aturan_tracking`. |
| `POST /api/v1/tugas/{id}/jejak` | Kirim titik rute per kelompok (lihat 5.1). |
| `GET /api/v1/tugas/{id}/jejak` | (admin & teknisi itu sendiri) Titik rute untuk peta. |

Logika aksi **wajib memakai service yang sama** (`AlurWorkOrder::aksiTeknisi`, `DisiplinWorkOrder::periksaLokasi`),
jangan ditulis ulang, supaya KPI web dan Android konsisten.

### 5.1 Kirim titik: `POST /api/v1/tugas/{id}/jejak`

```json
{
  "sesi": "7f1c0c1e-6a0b-4c55-9d7e-2b3f1c1d2e3f",
  "titik": [
    { "lat": -7.4712345, "lng": 112.4412345, "akurasi": 8, "kecepatan": 32.5, "baterai": 71, "waktu": "2026-12-09T08:10:30+07:00" },
    { "lat": -7.4723456, "lng": 112.4423456, "akurasi": 6, "kecepatan": 28.0, "baterai": 71, "waktu": "2026-12-09T08:11:00+07:00" }
  ]
}
```

Aturan server:
- Maksimal 500 titik per kiriman. Titik dengan `waktu` sama dalam satu sesi diabaikan (idempoten).
- Hanya diterima bila user ada di tim WO dan sesi itu milik user tersebut.
- Waktu harus di antara Mulai sesi itu dan saat ini + 5 menit.
- Titik akurasi > 100 m disimpan tapi ditandai, lalu tidak dipakai saat menghitung jarak.
- Balasan: `{"diterima": 2, "dilewati": 0, "sesi_aktif": true}`. Bila `sesi_aktif: false` (WO sudah
  ditunda/selesai, misalnya lewat web), aplikasi **berhenti merekam**.

## 6. Perilaku aplikasi Android

### 6.1 Izin
- `ACCESS_FINE_LOCATION`, `ACCESS_BACKGROUND_LOCATION` (Android 10+), `FOREGROUND_SERVICE`,
  `FOREGROUND_SERVICE_LOCATION` (Android 14+), `POST_NOTIFICATIONS` (Android 13+).
- Jelaskan alasannya sebelum meminta izin: *"Lokasi direkam hanya selama work order berjalan."*
- Minta pengecualian optimasi baterai (terutama Xiaomi, Oppo, Vivo, Samsung) dengan panduan per merek.

### 6.2 Siklus
1. Teknisi menekan **Mulai**: kirim aksi `mulai` + satu titik GPS, terima `sesi` lalu jalankan *foreground service*.
   - Muncul notifikasi tetap: "Merekam rute WO-0123 · sejak 08:10" dengan tombol buka WO.
2. Selama service hidup, pakai `FusedLocationProviderClient`:
   - `Priority.PRIORITY_HIGH_ACCURACY`, interval 30 detik, interval tercepat 10 detik;
   - `setMinUpdateDistanceMeters(25)`: titik tidak bertambah selama diam.
3. Titik disimpan dulu ke database lokal (Room), lalu dikirim per kelompok **setiap 60 detik**
   atau setiap 20 titik. Gagal kirim (sinyal hilang) → dicoba lagi dengan *WorkManager*, tanpa data hilang.
4. **Tunda / Selesai**: kirim sisa titik lalu aksi, kemudian hentikan service.
5. Batas aman:
   - service berhenti sendiri setelah **12 jam**;
   - service berhenti bila server membalas `sesi_aktif: false`;
   - service berhenti saat logout.
6. HP mati / aplikasi dipaksa berhenti: saat dibuka lagi dan WO masih `dikerjakan`, tawarkan "Lanjutkan merekam rute".

### 6.3 Hemat baterai & data
- Diam (kecepatan < 1 km/jam selama 3 menit): interval naik ke 2 menit. Bergerak lagi: kembali 30 detik.
- Ukuran 1 titik ≈ 120 byte JSON. 2 jam ≈ 30 KB. Kiriman dikompres gzip.

## 7. Tampilan hasil (web)

Di halaman WO admin (`resources/views/admin/fsm/work_order_show.blade.php`) dan halaman tugas teknisi:
- **Peta (usulan Leaflet + OpenStreetMap: gratis, tanpa API key; belum ada di web, perlu ditambahkan)**:
  - garis rute per teknisi (warna berbeda);
  - penanda Mulai (hijau), Selesai (merah) dan lokasi pelanggan;
  - lingkaran di tempat berhenti lebih dari 5 menit ("berhenti 12 menit, 08:40–08:52").
- Bagian rute yang putus lebih dari 3 menit (tanpa titik) digambar **garis putus-putus abu-abu** dengan
  keterangan "tidak ada data 08:55–09:20"; jangan disambung lurus seolah-olah lewat sana.
- Ringkasan: total jarak (km), lama di perjalanan, lama di lokasi pelanggan, lama berhenti di tempat lain, waktu tanpa data.
- Penggeser waktu (opsional): putar ulang posisi teknisi menit per menit.

Perhitungan:
- Jarak memakai rumus haversine antar titik berakurasi ≤ 50 m.
- Lompatan tidak wajar (kecepatan > 150 km/jam antar 2 titik) dibuang.

## 8. Privasi & aturan

- Rekam **hanya** di antara Mulai dan Tunda/Selesai. Tidak ada tracking di luar WO.
- Teknisi selalu tahu sedang direkam: notifikasi tetap di Android, dan teks "lokasi sedang direkam" di web.
- Yang bisa melihat rute:
  - teknisi itu sendiri;
  - admin yang punya izin `work_order` (`HakAkses::punya('work_order')`).
  - Rute teknisi lain dalam satu tim tidak saling terlihat kecuali oleh admin.
- Masa simpan disarankan 6–12 bulan (setel di pengaturan), lalu dihapus atau diringkas otomatis.
- Sampaikan ke teknisi lewat pengumuman / SOP sebelum diaktifkan.
- Fitur diberi saklar di pengaturan (mis. `tracking_wo_aktif`), default **mati**, supaya bisa diuji bertahap.

## 9. Tahapan pengerjaan yang disarankan

1. **Web, dasar:**
   - migration `work_order_jejak`;
   - endpoint `POST/GET jejak` (sementara memakai session web);
   - perekam di halaman tugas web (`navigator.geolocation.watchPosition`) selama halaman terbuka;
   - peta rute di halaman WO.
   - Sudah berguna walau rute putus-putus, dan sekaligus menguji tampilan.
2. **API v1 + token:**
   - login, daftar tugas, aksi, jejak;
   - tes fitur seperti `tests/Feature/LaporanDariWorkOrderTest.php`.
3. **Aplikasi Android:**
   - login, daftar & detail tugas, tombol aksi + kamera;
   - foreground service tracking;
   - antrean offline.
4. **Penyempurnaan:**
   - ringkasan di daftar WO dan KPI (mis. "tiba di lokasi X menit setelah Mulai");
   - pembersihan data lama.

## 10. Hal yang perlu diputuskan pemilik

- Interval rekam (usulan 30 detik / 25 meter) dan masa simpan data (usulan 6 bulan).
- Apakah rute ikut dinilai di KPI, atau hanya untuk dilihat?
- Apakah teknisi boleh melihat rute rekan satu tim?
- Android minimal yang didukung (usulan Android 8 / API 26).
