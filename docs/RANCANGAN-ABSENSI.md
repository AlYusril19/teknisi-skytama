# Rancangan: Absensi Karyawan (wajah + lokasi), terhubung ke Jadwal Shift & KPI

> Status: **disetujui pemilik 14 Desember 2026. Tahap A1–A5 SELESAI dikerjakan (belum di-commit).**
> Ditulis 14 Desember 2026, mengacu ke kode Beta-Version-1.9.9.19.
> Prinsip production (DOKUMENTASI §15): hanya menambah tabel / kolom yang boleh kosong, fitur di belakang saklar
> `absen_aktif` yang **mati secara default**, alur lama tetap jalan, route admin baru wajib `izin:...`.

## 1. Keputusan pemilik

| Hal | Keputusan |
|---|---|
| Pengenalan wajah | **Di browser HP** (gratis). Cek kedip agar tidak bisa pakai foto. Selfie tetap disimpan sebagai bukti. |
| Simpan selfie absen | **60 hari**, bisa diubah admin. Setelah itu file dihapus otomatis; catatan absen tetap ada. |
| Data wajah (pendaftaran) | Staf merekam sendiri dan menyetujui pemakaian data wajah → **admin menyetujui**. Disimpan sebagai angka ciri wajah, bukan foto. Wajib **daftar ulang tiap 90 hari**. Dihapus saat akun nonaktif / daftar ulang. |
| Area kerja | Admin mengatur titik + radius (boleh lebih dari satu). **Sementara berlaku untuk semua staf.** |
| Absen di luar area | Tetap tercatat, status **menunggu persetujuan**, admin diberi tahu. |
| Absen pulang | **Wajib.** Lupa absen pulang = pengurangan ringan (disiplin, bukan pelanggaran berat). |
| Toleransi telat | **10 menit** (diatur admin). Lewat toleransi: pengurangan **per kejadian + per menit** (keduanya diatur admin). |
| Tidak hadir (alpa) | Telat lewat **setengah shift** tanpa izin, atau tidak absen sampai shift berakhir. |
| Yang mencegah alpa | Izin telat (disetujui), izin tukar shift mendadak, izin setengah hari, atau izin lewat telepon yang dicatat admin. |
| Izin telat | Diajukan **sebelum** shift mulai. Admin memilih **tanpa potongan** atau **potongan ringan**. Ada batas per bulan (diatur admin). |
| Bonus datang lebih awal | Hanya dalam rentang menit tertentu, ada batas per bulan, ikut batas bonus KPI. |
| Bonus urgensi | Admin menandai absen staf sebagai "diminta datang lebih awal", boleh **setelah kejadian**. Default **3 poin** per kejadian, **di luar** batas bonus KPI. |
| Bobot KPI | Diatur admin (Skema KPI & Pengaturan KPI). |
| Gaji | **Tidak terpengaruh.** Hanya KPI. |
| Pengingat & teguran | **Notifikasi push dari web** (tanpa Telegram). |
| Sapaan | **Hanya di web**, dari **bank template** yang bisa diubah admin, dipilih acak sesuai kondisi. Tanpa AI. Tiap jenis bisa dimatikan. |
| Divisi Magang | Dikelola penuh oleh admin magang. Admin Skytama hanya **memantau (baca saja)**. Sapaan magang memakai bank template yang sama. |

## 2. Kondisi sekarang (yang dipakai ulang)

- **Jadwal**: `JadwalKerja` (pola mingguan + `jadwal_kerja_tanggal`), `ShiftKerja`, `PengajuanIzin` (cuti / izin / sakit),
  `RosterJadwal`. Sudah ada `JadwalKerja::catatHadir()` sebagai "pintu masuk web absensi".
- **KPI**: `HitungKpi`, `PengaturanKpi` (kunci `kpi_*`), `SkemaKpi::KOMPONEN` / `NILAI`, bonus dibatasi `kpi_bonus_maks`.
- **Disiplin**: `WorkOrderCatatan` (catatan → pengajuan alasan → putusan admin) dan GPS haversine di `DisiplinWorkOrder`.
- **Divisi Magang**: `DivisiMagang::saring / dalamLingkup / bolehKelola / kabariPengelola`, prefix route `magang-*`.
- **Notifikasi**: `PusatNotifikasi::catat` (lonceng web). Cron `schedule:run` sudah dipakai (`fsm:ingat-jadwal` dll.).

**Perubahan rancangan kecil:** `catatHadir()` menimpa jadwal di tanggal itu, padahal untuk menghitung telat jadwal rencana
harus tetap ada. Maka absensi **disimpan di tabel sendiri** dan `catatHadir()` **tidak dipanggil** (fungsinya dibiarkan).
Tampilan kalender cukup menambah penanda hadir / telat / alpa di atas jadwal.

## 3. Alur

### 3.1 Pendaftaran wajah (sekali, ulang tiap 90 hari)
1. Staf membuka **Absensi → Daftarkan wajah**, membaca dan mencentang persetujuan pemakaian data wajah.
2. Kamera merekam 3–5 sampel wajah (dengan cek kedip). Browser menghitung angka ciri wajah (128 angka per sampel).
   Satu foto kecil disimpan **hanya** untuk admin mencocokkan saat menyetujui, lalu dihapus setelah diputuskan.
3. Admin (Skytama untuk staf, admin magang untuk magang) membandingkan foto dengan orangnya → **Setujui / Tolak**.
4. 14 hari sebelum kedaluwarsa 90 hari muncul pengingat; setelah lewat, absen tetap bisa tapi masuk **menunggu persetujuan**.

### 3.2 Absen masuk / pulang
1. Halaman absen meminta kamera + lokasi (HTTPS wajib). Tombol aktif bila ada shift hari ini
   (atau jam kantor bawaan `kpi_kantor_*` bila tanpa jadwal, saklar `absen_tanpa_jadwal`).
2. Cek kedip → ambil selfie → browser mencocokkan wajah dengan data terdaftar (jarak ciri < ambang, diatur admin).
3. Dikirim ke server: selfie (diperkecil), skor kecocokan, lat/lng, akurasi GPS, waktu perangkat. **Waktu yang dipakai
   adalah waktu server**, bukan jam HP.
4. Server menentukan:
   - **Area**: di dalam salah satu area kerja? (haversine, toleransi ditambah akurasi GPS maks. sekian meter).
   - **Wajah**: cocok / tidak cocok / belum terdaftar.
   - Semua lolos → **sah**. Ada yang gagal → **menunggu persetujuan** + admin diberi tahu (lonceng + push).
5. Status masuk dihitung dari shift: lebih awal / tepat waktu / telat (menit lewat toleransi) / alpa.
6. Absen pulang dengan cara yang sama. Pulang sebelum shift selesai dicatat "pulang cepat" (dihitung pengurangan bila
   tanpa izin, bisa dimatikan).

### 3.3 Gagal wajah / HP bermasalah
- **Absen manual**: selfie + lokasi tanpa pencocokan wajah → menunggu persetujuan.
- **Izin lewat telepon**: admin mencatat atas nama staf (jenis izin + catatan), tanpa bukti dari staf.

### 3.4 Izin terkait kehadiran (tambahan jenis di `PengajuanIzin`, alur pengajuan lama tetap)
| Jenis | Kapan diajukan | Efek |
|---|---|---|
| **Izin telat** | Sebelum shift mulai. Foto + lokasi otomatis + alasan + perkiraan jam tiba. | Admin: **tanpa potongan** atau **potongan ringan**. Dihitung ke batas per bulan. |
| **Tukar shift mendadak** | Kapan saja sebelum / saat shift. | Memakai alur tukar shift yang ada; tidak alpa di shift lama. |
| **Setengah hari** | Sebelum shift. | Batas masuk = pertengahan shift; tidak dianggap telat bila tiba sebelum itu. |
| **Lewat telepon** | Dicatat admin, bisa setelah kejadian. | Sesuai jenis izin yang dipilih admin. |

Izin telat yang belum diputuskan saat shift mulai: absen tetap dicatat; potongan menunggu putusan admin.

### 3.5 Jalannya per menit (cron, `absen:jalankan` tiap menit)
| Waktu | Tindakan | Kanal |
|---|---|---|
| H-N menit sebelum shift (default 15) | **Peringatan segera absen** (hanya bila belum absen) | Push + lonceng |
| Lewat toleransi, belum absen | **Teguran**: hubungi admin bila ada kendala, tombol "Ajukan izin telat" | Push + lonceng |
| Lewat setengah shift, belum absen & tanpa izin | Ditandai **alpa**, admin diberi tahu (ringkasan) | Lonceng admin |
| N jam setelah shift selesai, belum absen pulang | Ditandai **lupa absen pulang** | Lonceng staf |

Tiap pesan dikirim **sekali** per orang per shift (penanda di tabel absensi). Bila cron belum aktif di server,
fitur pengingat tidak jalan, tapi absen tetap jalan; halaman admin menampilkan peringatan "scheduler tidak aktif"
(memakai detak `KondisiServer` yang sudah ada).

### 3.6 Sapaan (hanya di web, tanpa notifikasi)
Ditampilkan sebagai kartu di beranda staf / halaman absen. Bank template per jenis, isian `{nama}`, `{shift}`, `{jam}`,
`{tanggal}`, `{sampai}`; dipilih acak, tidak mengulang kalimat yang sama dua kali berturut-turut.

| Jenis | Kapan muncul | Melibatkan admin |
|---|---|---|
| Sapaan pagi | Dalam rentang X menit sebelum shift (rentang diatur admin) | Tidak |
| Sapaan sakit | Setelah izin sakit **disetujui admin** | Ya (pemicu = persetujuan) |
| Sapaan izin / cuti | Setelah disetujui admin | Ya |
| Selamat bekerja kembali | Hari kerja pertama setelah sakit / izin / cuti berakhir | Tidak |
| Izin telat disetujui | Setelah putusan | Ya |
| Tepat waktu / datang lebih awal | Setelah absen masuk | Tidak |

Tiap jenis punya saklar on/off. Magang memakai bank template yang sama.

## 4. KPI

Dihitung hanya untuk hari mulai `absen_mulai` (tanggal saklar dinyalakan); periode sebelumnya tidak berubah.

**Komponen baru** (keluarga baru `kehadiran`, bisa dipasang di skema mana pun; bobot diatur admin di Skema KPI):
- `kehadiran` — Kehadiran: hari hadir ÷ hari wajib (izin yang disetujui tidak dihitung wajib).
- `ketepatan` — Ketepatan waktu: hari masuk ≤ toleransi ÷ hari hadir.

Skema lama tidak berubah sampai admin menambahkan komponen ini (total bobot tetap 100).

**Pengaturan baru** (prefix `kpi_absen_*` agar tidak tertukar dengan `kpi_kurang_telat` milik WO; semua bisa ditimpa per skema):

| Kunci | Default | Arti |
|---|---|---|
| `kpi_absen_toleransi_menit` | 10 | Toleransi telat |
| `kpi_absen_kurang_telat` | 1 | Pengurangan per kejadian telat |
| `kpi_absen_kurang_telat_menit` | 0.1 | Pengurangan per menit lewat toleransi |
| `kpi_absen_kurang_telat_ringan` | 0.5 | Pengurangan izin telat "ringan" (per kejadian) |
| `kpi_absen_kurang_alpa` | 5 | Pengurangan per hari alpa |
| `kpi_absen_kurang_lupa_pulang` | 0.5 | Lupa absen pulang |
| `kpi_absen_kurang_pulang_cepat` | 0.5 | Pulang cepat tanpa izin (0 = mati) |
| `kpi_absen_bonus_awal` | 0.5 | Bonus per hari datang lebih awal |
| `kpi_absen_awal_min` / `_maks` | 10 / 30 | Rentang menit lebih awal yang dapat bonus |
| `kpi_absen_bonus_awal_maks` | 5 | Batas bonus awal per periode (tetap di dalam `kpi_bonus_maks`) |
| `kpi_absen_bonus_urgensi` | 3 | Bonus urgensi per kejadian, **di luar** `kpi_bonus_maks` |
| `kpi_absen_maks_izin_telat` | 3 | Batas izin telat per bulan |

**Tidak ada potongan ganda:** telat absen tidak dihubungkan dengan `kpi_kurang_telat_mulai` (WO); keduanya mengukur hal
berbeda (datang kerja vs mulai WO). Bila nanti terasa dobel, bisa diatur nilainya 0.

**Pengecualian:** telat / alpa / lupa pulang dicatat sebagai catatan disiplin absen (tabel sendiri, meniru
`WorkOrderCatatan`), sehingga staf bisa mengajukan alasan dan admin mengecualikan — sama seperti catatan disiplin WO.

**Batas bonus:** perlu kolom baru di `rincian` KPI (`bonus_luar_batas`) agar bonus urgensi bisa melewati `kpi_bonus_maks`;
nilai maksimum tampilan menjadi `100 + kpi_bonus_maks + bonus urgensi`.

## 5. Divisi Magang
- Area kerja, persetujuan pendaftaran wajah, absen menunggu persetujuan, izin telat, dan catatan disiplin absen anak magang
  → diputuskan **admin magang** (`DivisiMagang::bolehKelola`), notifikasi ke `kabariPengelola`.
- Halaman `magang-absensi.*` untuk admin magang (kelola), dan halaman monitoring **baca saja** untuk admin Skytama
  (izin baru `absen.pantau_magang`).
- KPI absensi magang masuk periode `divisi = magang` (tanpa rupiah), mengikuti Tahap 7.
- Area kerja: tabel yang sama, kolom `divisi` (`skytama` / `magang` / kosong = semua). Sementara semua area berlaku untuk
  semua staf; kolom ini disiapkan agar nanti bisa dibatasi tanpa mengubah data.

## 6. Data (semua tabel baru, aditif)

| Tabel | Isi pokok |
|---|---|
| `absen_area` | nama, lat, lng, radius_m, divisi (nullable), aktif |
| `absen_wajah` | user_id, ciri (JSON terenkripsi), foto_cek (sementara), status menunggu/disetujui/ditolak, disetujui_oleh, berlaku_sampai, persetujuan_at |
| `absensi` | user_id, tanggal, shift (rencana mulai/selesai), masuk_at, pulang_at, status (lebih_awal/tepat/telat/alpa/izin), menit_telat, menit_awal, urgensi (bool + oleh), lokasi & foto & skor wajah masuk/pulang, sah_masuk/sah_pulang, status persetujuan, penanda pesan terkirim (ingat/tegur), divisi |
| `absen_catatan` | catatan disiplin absen (telat / alpa / lupa pulang / pulang cepat) dengan alur alasan → putusan, seperti `WorkOrderCatatan` |
| `absen_sapaan` | jenis, teks, aktif |
| `push_langganan` | user_id, endpoint, kunci p256dh/auth, perangkat, terakhir_dipakai |
| `pengajuan_izin` | **kolom baru** nullable: `jenis` menambah nilai `telat` / `setengah_hari`, `jam_tiba`, `lat`, `lng`, `putusan_potongan` (tanpa/ringan), `dicatat_admin` |

Pengaturan non-KPI (saklar, 60 hari selfie, ambang wajah, rentang sapaan, menit pengingat) disimpan di tabel `pengaturan`
dengan prefix `absen_*`.

## 7. Teknis & ketergantungan

- **Pengenalan wajah**: library `@vladmandic/face-api` + model (~6 MB) **di-host sendiri** di `public/vendor/face-api`
  (tidak memanggil server luar). Kecocokan dihitung ulang di server dari angka ciri yang dikirim, jadi angka skor dari HP
  tidak dipercaya begitu saja. Keterbatasan: orang yang paham teknis tetap bisa memalsukan kiriman; selfie disimpan
  untuk pemeriksaan.
- **Notifikasi push**: perlu paket composer **`minishlink/web-push`** (paket baru) dan kunci VAPID di `.env`
  (`VAPID_PUBLIC_KEY`, `VAPID_PRIVATE_KEY`, dibuat sekali dengan perintah artisan). Perlu `manifest.json` + service worker
  di `public/`. Di iPhone, web harus "Tambah ke Layar Utama" dulu (iOS 16.4+). Bila paket / kunci belum ada, push
  dilewati tanpa error dan pesan tetap masuk lonceng web.
- **Cron**: `schedule:run` tiap menit harus aktif di server produksi (sudah dipakai fitur lain; cek detak scheduler).
- **Fake GPS**: tidak bisa dideteksi dari browser. Diperkecil dengan akurasi GPS, selfie berlatar tempat, dan pola
  koordinat yang persis sama berulang ditandai untuk admin.
- **Privasi (UU PDP)**: persetujuan tertulis saat daftar wajah; ciri wajah terenkripsi (`Crypt`); selfie dihapus setelah
  60 hari oleh `absen:bersihkan` (harian); hanya admin berizin yang bisa melihat selfie.
- **Izin akses baru** (grup "Absensi"): `absen.kelola` (area, sapaan, pengaturan), `absen.setujui` (wajah, absen menunggu,
  izin telat, catatan), `absen.urgensi`, `absen.pantau_magang`. Diberikan ke peran admin lewat migrasi.

## 8. Tahapan pengerjaan

| Tahap | Isi | Bisa dipakai setelahnya |
|---|---|---|
| **A1** | Tabel & pengaturan, area kerja, halaman absen masuk/pulang (selfie + GPS + cek kedip, **tanpa** pencocokan wajah), status dari shift, absen menunggu persetujuan, absen manual, rekap admin, pemisahan magang + monitoring | Absensi jalan, saklar mati default |
| **A2** | Pendaftaran wajah + persetujuan + pencocokan, daftar ulang 90 hari, pembersihan selfie 60 hari | Wajah aktif |
| **A3** | Izin telat / setengah hari / telepon, catatan disiplin absen (alasan → putusan), tanda urgensi | Alur izin lengkap |
| **A4** | Notifikasi push + runner per menit (peringatan, teguran, alpa, lupa pulang) + sapaan web dengan bank template | Pengingat & sapaan |
| **A5** | KPI: komponen kehadiran & ketepatan, pengurangan, bonus awal & urgensi, tampilan di KPI saya / admin | KPI ikut absensi |

Tiap tahap diuji dengan skrip di DB clone + `php artisan test`, lalu menunggu perintah commit dari pemilik.

## 9. Langkah deploy (ringkas, rinci di tiap tahap)
1. `composer install` (paket `minishlink/web-push`, tahap A4).
2. `php artisan migrate`.
3. `php artisan absen:vapid` sekali → isi kunci ke `.env` produksi (tahap A4).
4. Pastikan cron `* * * * * php artisan schedule:run` aktif.
5. Admin: isi area kerja → atur pengaturan → nyalakan saklar `absen_aktif`.

## 9a. Hasil tahap A1 (yang sudah ada di kode)

- **Data**: migrasi `2027_01_05_100000_create_absensi_tables` (tabel `absen_area`, `absensi`; izin `absen.kelola`, `absen.setujui`,
  `absen.pantau_magang` ditambahkan ke role admin). Model `App\Models\Absensi`, `App\Models\AbsenArea`.
- **Logika**: `App\Services\Absensi` — pengaturan `absen_*` (saklar `absen_aktif` default mati; `absen_mulai` terisi otomatis saat
  pertama dinyalakan), `keadaan()` (masuk / pulang / selesai / tunggu), `statusMasuk()`, `cekArea()`, `catat()`, `putuskan()`,
  `rekapHari()`, `rekapBulan()`.
- **Halaman staf**: Absen Saya (`absen-saya.*` portal teknisi, `absen-saya-admin.*` portal admin), menu muncul hanya bila saklar aktif
  dan orangnya wajib absen (punya jadwal kerja).
- **Halaman admin**: Absensi (`absensi.*`: harian, bulanan, menunggu persetujuan, area kerja, pengaturan),
  Absensi Magang (`magang-absensi.*`, admin magang), Pantau Absensi Magang (`pantau-absensi-magang.*`, hanya baca).
  Foto selfie disimpan di disk `local` (`storage/app/absensi/...`), dibuka lewat `absensi.foto` dengan cek hak akses.
- **Perbedaan dari rancangan awal**:
  - **Cek kedip dipindah ke A2**, bersama library pengenalan wajah (butuh file model yang diunduh; minta izin pemilik dulu).
  - Toleransi telat disimpan sebagai `absen_toleransi_menit` (pengaturan absensi), bukan `kpi_absen_toleransi_menit`; A5 memakai nilai ini.
  - Pengaturan absensi (toleransi dll.) berlaku global, termasuk magang. Admin magang mengelola area khusus magang & persetujuan.
  - Status tidak hadir / lupa pulang dihitung saat rekap dibuka (belum disimpan); runner per menit menyusul di A4.
- **Uji**: `tests/Feature/AbsensiTest.php` (6 test).
- **Deploy A1**: `php artisan migrate` → admin menambah area kerja di Absensi → Pengaturan → nyalakan saklar. HTTPS wajib untuk kamera & GPS.

## 9b. Hasil tahap A2 (wajah, daftar ulang, pembersihan selfie)

- **Library**: `@vladmandic/face-api` 1.7.15 (MIT), diunduh dengan izin pemilik 14 Desember 2026, di-host sendiri di
  `public/vendor/face-api/` (`face-api.js` + model `tiny_face_detector`, `face_landmark_68`, `face_recognition`; ±8 MB).
  Pembantu browser: `resources/views/teknisi/partials/absen_wajah_js.blade.php` (`AbsenWajah.muat / tungguKedip / ciri`).
- **Data**: migrasi `2027_01_06_100000_create_absen_wajah_table` — tabel `absen_wajah` (ciri `encrypted:array`, foto cek sementara,
  status menunggu / disetujui / ditolak / diganti / dihapus, `berlaku_sampai`) dan kolom `absensi.{masuk,pulang}_wajah`,
  `_wajah_jarak`, `_kedip` (nullable).
- **Logika**: `App\Services\AbsenWajah` — `cocokkan()` (jarak Euclid terkecil ke sampel terdaftar, dihitung di server; ciri terdaftar
  tidak pernah dikirim ke browser), `daftar()`, `putuskan()`, `hapus()`, `statusPengguna()`, `bersihkan()`.
  `Absensi::catat()` menambah alasan menunggu: wajah tidak cocok / belum terdaftar / kedaluwarsa / tidak terdeteksi / tanpa cek kedip.
- **Pengaturan baru** (tab Pengaturan): `absen_wajah_aktif` (default mati = perilaku A1), `absen_wajah_ambang` (0,5),
  `absen_wajah_berlaku_hari` (90), `absen_wajah_ingat_hari` (14), `absen_foto_simpan_hari` (60).
- **Halaman**: staf — Daftarkan wajah (`absen-saya.wajah`, `absen-saya-admin.wajah`), pengingat daftar ulang di Absen Saya;
  admin — tab **Data wajah** (setujui / tolak, hapus data wajah) di `absensi.*` dan `magang-absensi.*` (pantau magang hanya baca);
  foto cek lewat `absensi.foto-wajah`. Badge menu Absensi ikut menghitung pendaftaran wajah yang menunggu.
- **Pembersihan**: perintah `absen:bersihkan`, dijadwalkan harian 02:45 — hapus file selfie lebih tua dari `absen_foto_simpan_hari`
  (kolom foto dikosongkan, catatan absen tetap) dan data wajah akun nonaktif.
- **Batas yang diketahui**: cek kedip dan ciri wajah dihitung di browser, jadi orang yang paham teknis bisa memalsukan kiriman.
  Selfie tetap disimpan sebagai bukti, dan wajah yang tidak cocok tetap masuk antrian persetujuan. HP tanpa WebGL / browser lama =
  absen tetap bisa, tetapi menunggu persetujuan.
- **Uji**: `tests/Feature/AbsenWajahTest.php` (5 test).
- **Deploy A2**: `php artisan migrate` → pastikan `public/vendor/face-api/` ikut ter-deploy → cron `schedule:run` berjalan →
  admin menyalakan *Pencocokan wajah* di Absensi → Pengaturan → staf mendaftarkan wajah → admin menyetujui di tab Data wajah.

### Penyempurnaan A2 (setelah uji di HP)
- Panggung kamera ala aplikasi pendaftaran wajah: oval pemandu, petunjuk besar di atas video, cincin progres, umpan balik posisi
  (dekatkan / jauhkan / ke tengah / terlalu gelap), getar tiap langkah.
- Pendaftaran berlangkah otomatis: lurus -> toleh kiri -> toleh kanan -> kedip (kedip tak terbaca 10 detik = cukup dengan toleh).
- Absen: cek gerak = kedip **atau** toleh, lalu selfie diambil otomatis saat wajah lurus; tombol manual muncul setelah 20 detik.
- Rekam ulang hanya bila belum terdaftar, ditolak / dihapus admin, atau masa daftar ulang (`statusPengguna()['boleh_daftar']`,
  juga dicek di server).
- Kecepatan: model dimuat & dipanaskan saat halaman dibuka, pelacakan memakai gambar 160 px, frame terpilih langsung menghitung
  ciri (tanpa deteksi kedua), flag `WEBGL_USE_SHAPES_UNIFORMS` (uji laptop: muat pertama 23 -> 6 dtk, berikutnya 3,3 -> 1,3 dtk;
  per frame ±30 ms), file model di-cache browser 30 hari (`public/vendor/face-api/.htaccess`, Apache).

## 9c. Hasil tahap A3 (izin, catatan disiplin, urgensi)

- **Data**: migrasi `2027_01_07_100000_create_absen_izin_catatan_tables` — tabel `absen_izin`, `absen_catatan`, kolom
  `absensi.izin_id`, `urgensi`, `urgensi_oleh`, `urgensi_at`, `urgensi_catatan`; izin `absen.urgensi` untuk role admin.
- **Perbedaan dari rancangan**: izin telat / setengah hari memakai **tabel sendiri `absen_izin`**, bukan kolom baru di
  `pengajuan_izin`, karena izin yang disetujui di sana membuat seharian dianggap libur di jadwal. Izin tukar shift mendadak
  tetap memakai alur tukar shift yang ada (jadwal berubah, jadi tidak dianggap tidak hadir di shift lama). Izin telat
  **tanpa foto** (lokasi diambil otomatis bila diizinkan).
- **Logika**: `App\Services\IzinAbsen` (ajukan sebelum shift mulai, batas `absen_maks_izin_telat` per bulan = 3, putuskan
  tanpa potongan / potongan ringan / tolak, izin lewat telepon oleh admin, batal oleh staf) dan `App\Services\CatatanAbsen`
  (sinkron catatan telat / tidak hadir / lupa pulang / pulang cepat, alasan -> putusan, urgensi).
  `Absensi::statusMasuk()` menerima izin: telat = tidak pernah "tidak hadir" karena telat; setengah hari = batas masuk
  pertengahan shift. Izin menunggu pun sudah mencegah tidak hadir; status dihitung ulang saat izin diputuskan.
- **Catatan disiplin**: dibuat saat absen, saat absen / izin diputuskan, dan tiap jam oleh `absen:catatan` (menit ke-5).
  Izin tanpa potongan = catatan telat otomatis dikecualikan; potongan ringan = bobot ringan. KPI-nya di tahap A5.
- **Halaman**: Absen Saya — kartu Catatan disiplin (ajukan alasan) dan Izin telat / setengah hari; admin — tab **Izin telat**
  (putuskan, catat izin lewat telepon, riwayat) dan **Catatan disiplin** (putuskan alasan, daftar per bulan), tombol
  tandai / hapus urgensi di tab Harian. Magang: diputuskan admin magang; pantau magang hanya baca.
- **Uji**: `tests/Feature/AbsenIzinTest.php` (5 test).
- **Deploy A3**: `php artisan migrate`; cron `schedule:run` aktif agar catatan tidak hadir / lupa pulang muncul tiap jam.

## 9d. Hasil tahap A4 (push, pengingat per menit, sapaan)

- **Paket**: `minishlink/web-push` ^10.0 (MIT; terpasang v10.0.1 + 5 paket pendukung `web-token/*`, `spomky-labs/*`).
- **Data**: migrasi `2027_01_08_100000_create_absen_push_sapaan_tables` — `push_langganan` (per perangkat, endpoint unik),
  `absen_kirim` (penanda pesan sekali per orang per tanggal shift; dibersihkan `absen:bersihkan` setelah 14 hari),
  `absen_sapaan` (diisi 15 kalimat contoh). Penanda kirim memakai tabel sendiri, bukan kolom di `absensi`, karena pesan
  ingat / tegur / tidak hadir terjadi saat baris absensi belum ada.
- **Push**: `App\Services\PushWeb` — `catat()` = lonceng + push (dipakai semua notifikasi absensi: menunggu persetujuan,
  izin, catatan, wajah), `kirim()` lewati diam-diam bila kunci / tabel / paket belum ada, langganan kedaluwarsa dihapus.
  Kunci di `config/webpush.php` (`VAPID_PUBLIC_KEY`, `VAPID_PRIVATE_KEY`, opsional `VAPID_SUBJECT`), dibuat dengan
  `php artisan absen:vapid` (hanya menampilkan; disalin sendiri ke `.env`). Staf mengaktifkan di Absen Saya
  (kartu "Notifikasi pengingat absen", tombol Kirim uji). `public/sw.js` (tanpa cache halaman), `public/manifest.json`,
  ikon `public/img/pwa-192.png` / `pwa-512.png`; layout memuat manifest + apple-touch-icon (iPhone: Tambah ke Layar Utama).
- **Runner**: `App\Services\PengingatAbsen` lewat `absen:jalankan` tiap menit — ingat (`absen_ingat_menit` = 15, 0 = mati),
  tegur (`absen_tegur_aktif`), tidak hadir (catatan + ringkasan ke admin), lupa pulang (catatan + lonceng staf). Izin telat /
  setengah hari (menunggu pun) = tidak diingatkan / ditegur. Tanggal kemarin ikut diperiksa (shift lewat tengah malam).
  Halaman admin menampilkan peringatan bila cron tidak berdetak 5 menit.
- **Sapaan**: `App\Services\SapaanAbsen` — kartu di Absen Saya; urutan: sakit / izin berjalan → kembali bekerja →
  awal / tepat (4 jam setelah absen) → izin telat disetujui → pagi (`absen_sapaan_pagi_menit` = 60). Kalimat tetap sepanjang
  hari, besoknya tidak mengulang kalimat terakhir. Saklar per jenis `absen_sapaan_*` dan bank kalimat di tab **Sapaan**
  (izin `absen.kelola`). Sapaan hanya di halaman Absen Saya (belum di beranda).
- **Perbaikan A1**: batas permintaan absen (`throttle`) kini per pengguna (`RateLimiter` `absen-*` di
  `RouteServiceProvider`). Sebelumnya dihitung per IP, jadi semua staf di satu jaringan kantor berbagi 12 absen / menit.
- **Uji**: `tests/Feature/AbsenPengingatTest.php` (7 test). Pengiriman asli diuji manual: enkripsi + tanda tangan VAPID jalan.
- **Catatan Windows (laptop dev)**: OpenSSL XAMPP butuh `OPENSSL_CONF` untuk kunci EC. Apache sudah mengaturnya
  (`httpd-xampp.conf`); untuk CLI (`absen:vapid`, scheduler) set dulu
  `$env:OPENSSL_CONF="C:\xampp\php\extras\ssl\openssl.cnf"`. Server Linux tidak perlu.
- **Deploy A4**: `composer install`, `php artisan migrate`, `php artisan absen:vapid` → salin ke `.env` →
  `php artisan config:cache`, cron `schedule:run` tiap menit. Situs wajib https agar push jalan.

## 9e. Hasil tahap A5 (KPI kehadiran)

- **Tanpa migrasi.** Keluarga tanggung jawab baru `kehadiran` di `SkemaKpi` dengan komponen `kehadiran` dan `ketepatan`.
  Skema lama tidak berubah sampai admin memberi bobot pada komponen ini (total tetap 100). Pengurangan & bonus absensi hanya
  berlaku untuk skema yang memuat keluarga ini.
- **Hitungan**: `App\Services\Kpi\HitungKpiAbsen` (dipanggil `HitungKpi::hitung`).
  - Hari wajib / hadir / tidak hadir dari `Absensi::rekapBulan` (sejak `absen_mulai`; izin telat / setengah hari / cuti / sakit
    disetujui tidak wajib). Absen yang masih menunggu persetujuan dihitung hadir.
  - kehadiran = (wajib − tidak hadir) ÷ wajib; ketepatan = (hadir − telat) ÷ hadir. Telat = lewat `kpi_absen_toleransi_menit`.
  - Catatan disiplin absen yang dikecualikan admin tidak dihitung; izin telat "tanpa potongan" bukan telat, "potongan ringan"
    = `kpi_absen_kurang_telat_ringan`.
  - Bonus datang awal (`kpi_absen_awal_min`–`_maks` menit, maks `kpi_absen_bonus_awal_maks`) masuk batas `kpi_bonus_maks`.
    Bonus urgensi di luar batas: `rincian.bonus_luar_batas`; batas nilai & koreksi = 100 + `kpi_bonus_maks` + bonus urgensi.
- **Pengaturan**: 12 kunci `kpi_absen_*` (tabel §4) di Pengaturan KPI (grup "Kehadiran / absensi") dan bisa ditimpa per skema.
- **Perbedaan dari rancangan**: `kpi_absen_maks_izin_telat` tidak dibuat; batas izin telat tetap `absen_maks_izin_telat`
  (pengaturan absensi, tahap A3). Tidak ada kolom baru di `rincian` (JSON): cukup kunci `bonus_luar_batas`,
  `hitungan_absen`, `absen_daftar`.
- **Tampilan**: rincian KPI (admin & KPI Saya) menampilkan dasar kehadiran / ketepatan, pengurangan absensi, bonus urgensi,
  dan daftar catatan absensi bulan itu.
- **Uji**: `tests/Feature/AbsenKpiTest.php` (3 test).
- **Deploy A5**: tidak ada langkah tambahan. Untuk memakai: Skema KPI → beri bobot Kehadiran / Ketepatan waktu → hitung ulang
  periode draf.

## 9f. Tambahan: arahkan ke Absen Saya saat buka web

Permintaan pemilik 15 Desember 2026: staf yang membuka web saat jam kerja dan belum absen masuk diarahkan dulu ke Absen Saya.

- Middleware `ArahkanAbsen` (grup `web`) + service `ArahAbsen`.
- Berlaku bila semua terpenuhi: absensi aktif; saklar `absen_arahkan` = 1 (bawaan 1, hanya terasa bila `absen_aktif` dinyalakan); pengguna portal teknisi/admin wajib absen; `Absensi::keadaan` = `masuk` (absen masuk sudah dibuka dan belum dilakukan); belum ada izin telat/setengah hari (menunggu/disetujui) untuk shift itu.
- Hanya halaman HTML biasa (GET, bukan ajax/JSON, `Sec-Fetch-Dest` dokumen, respons 200 `text/html` tanpa `Content-Disposition`). Gambar, unduhan, dan halaman Absen Saya sendiri tidak dialihkan.
- Di Absen Saya muncul kotak "Anda belum absen masuk..." dengan tombol **Lewati dulu** (`POST absen-saya[-admin].lewati`): tidak dialihkan lagi untuk shift itu selama sesi login, lalu dibuka halaman yang tadi dituju. Shift berikutnya dialihkan lagi.
- Setelah absen masuk muncul tombol **Lanjut ke halaman tadi**.
- Hasil cek disimpan cache 60 detik per pengguna (`absen:arah:{uid}`), dihapus saat absen atau mengajukan izin. Galat apa pun = tidak dialihkan (dicatat di log).
- Tanpa migrasi. Test: `tests/Feature/AbsenArahkanTest.php`.

## 9g. Tambahan: absen ulang (wajah tidak cocok / ditolak)

Permintaan pemilik 16 Desember 2026: absen yang gagal karena kendala kamera atau sistem bisa diulang.

- Absen masuk/pulang yang **menunggu persetujuan** (mis. wajah tidak cocok, tanpa kedip, lokasi lemah) bisa diulang staf.
  - `Absensi::keadaan` memberi kunci baru `ulang` = `masuk` | `pulang` | null.
  - Absen Saya menampilkan kotak "Absen ... menunggu persetujuan admin (alasan)" dengan tombol **Absen masuk/pulang ulang** (`?ulang=masuk|pulang`).
  - Masuk ulang hanya sebelum shift selesai dan selama belum absen pulang. Pulang ulang sampai batas absen pulang.
- Absen yang **ditolak admin** langsung bisa diulang, dengan alasan penolakan ditampilkan. Sebelumnya hanya berlaku untuk masuk; sekarang pulang juga.
- Percobaan baru menggantikan yang lama di baris yang sama. Jam, lokasi, wajah, dan status dihitung ulang dari percobaan baru (jadi bisa menjadi telat). Keputusan admin sebelumnya dikosongkan, dan selfie lama dihapus.
- Absen yang sudah sah tidak bisa diulang.
- Tanpa migrasi. Test: `AbsenWajahTest::test_absen_wajah_tidak_cocok_atau_ditolak_bisa_diulang`, `test_absen_masuk_ditolak_admin_bisa_diulang`.

## 10. Hal yang masih terbuka (tidak menghalangi tahap A1)
- Ambang kecocokan wajah awal (usul 0.5; dikalibrasi setelah uji di HP staf).
- Apakah admin & operator kantor juga wajib absen? Usul: wajib bagi semua yang punya jadwal shift; pengecualian per orang
  lewat saklar di halaman pengguna.
