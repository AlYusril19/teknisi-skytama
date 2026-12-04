# Usulan Revisi: Tagihan Mitra, Lembur, Hari Libur, Kendaraan, Reimburse, Komentar Mitra

Status: **draft untuk konsultasi** — belum ada kode yang diubah untuk bagian ini.

---

## 0. Kondisi saat ini (hasil penelusuran kode)

### Cara tagihan mitra terbentuk sekarang
Saat admin klik **Accept** di `laporan-admin/create`, sistem membuat baris `tagihan` per laporan:

| Baris tagihan | Rumus sekarang (production `cfca4b3`) |
|---|---|
| Biaya Kerja | jam kerja (dibulatkan ke atas per jam) × (total gaji ÷ 26 ÷ 8) × jumlah orang |
| Biaya Lembur | jam di luar 06:00–17:00 × (tarif kerja × 2) |
| Libur nasional | dicentang manual admin → jam kerja × 2 |
| Biaya Transport | `biaya.transport` (angka statis per mitra) × jumlah orang + biaya jarak tempuh |
| Jarak tempuh | BBM `232`/km (motor) atau `667`/km (mobil) + waktu tempuh `274`/menit, angka **ditulis di kode** |
| Biaya Barang | dari penjualan barang di API gudang |

Lalu `penagihan` mengelompokkan laporan berstatus selesai per mitra → mitra membayar lewat `pembayaran`.

### Temuan penting sebelum melangkah
1. **Production belum punya fitur kendaraan.** Menu kendaraan, `kendaraan_id` di laporan, dan transport-dari-gaji adalah pekerjaan lokal yang belum pernah di-push ke `origin` (ikut di commit `1a4f423` di repo `teknisi-skytama`).
2. **Pekerjaan lokal itu belum aman dideploy apa adanya:** transport dari gaji selalu bernilai **0**, karena:
   - kolom `item_gaji.jenis` hanya menerima `tambah`/`potong`, tidak ada `transport`;
   - transport hanya dihitung kalau ada teknisi yang di-tag (kerja sendirian = 0).

   Jika dideploy, tagihan transport ke mitra **turun drastis** (hanya BBM). Ini harus dibereskan sebagai bagian dari revisi ini.
3. **Komentar laporan dihapus saat laporan di-Accept** (`$laporan->komentar()->delete()`). Ini bertabrakan dengan kebutuhan mitra mengomentari/evaluasi pekerjaan yang sudah selesai.
4. Tagihan yang sudah dibuat berupa **angka jadi (snapshot)**. Ini bagus: mengubah rumus **tidak mengubah tagihan/penagihan lama**, hanya laporan yang di-Accept setelahnya.
5. Kolom `biaya.jam_kerja` dan `biaya.jam_lembur` (tarif per mitra) sudah ada di tabel tapi **tidak dipakai** rumus.

---

## 1. Prinsip agar production tetap aman

| Prinsip | Penerapan |
|---|---|
| Hanya menambah, tidak mengubah | Tabel/kolom baru selalu `nullable` atau punya default; tidak ada `NOT NULL` baru di tabel lama, tidak ada kolom lama yang diubah tipenya/dihapus. |
| Tagihan lama tidak disentuh | Rumus baru hanya dipakai saat admin Accept laporan **setelah** fitur diaktifkan. Penagihan/pembayaran lama tetap. |
| Fallback ke aturan lama | Jika data baru belum diisi (mis. staff belum punya komponen transport), sistem memakai aturan lama (`biaya.transport`) + memberi peringatan ke admin, bukan error. |
| Saklar & tanggal berlaku | Mesin hitung baru punya saklar "aktif mulai tanggal X". Bisa dimatikan tanpa rollback kode. |
| Pratinjau sebelum Accept | Admin melihat **rincian perhitungan** sebelum klik Accept, jadi salah setting ketahuan sebelum jadi tagihan. |
| Rincian tersimpan | Kolom baru `tagihan.rincian` (JSON, nullable) menyimpan dasar perhitungan → transparan saat mitra bertanya/negosiasi. |

**Web baru / versi old?** Menurut saya **belum perlu**. Semua kebutuhan di bawah bisa dibuat aditif. Sebagai jaring pengaman, kode production sekarang tetap ada di repo `origin` (`AlYusril19/teknisi`) sehingga kapan pun bisa dipasang di domain lain (mis. `old.`) dengan database salinan.

---

## 2. Usulan per kebutuhan

### 2.1 Transport per karyawan (bukan statis dari Biaya)
**Usulan:**
- Di master **Item Gaji** ditambah sifat komponen (kolom baru, default aman):

| Sifat | Arti |
|---|---|
| `dasar_tarif_jam` | ikut dihitung ke tarif per jam (Gaji Pokok, Uang Makan, ...) |
| `dasar_lembur` | ikut jadi dasar perhitungan lembur |
| `dasar_libur` | ikut dihitung saat kerja di hari libur/cuti bersama |
| `transport_harian` | **komponen transport per hari** (bukan dibagi per jam) |

- Transport tagihan = **jumlah transport harian semua orang yang ikut** (pembuat laporan + teknisi tag (+ helper, lihat pertanyaan)).
- Aturan "1x transport per mitra per hari" yang sudah ada (laporan pertama otomatis, berikutnya centang manual) **dipertahankan**.
- Fallback: staff tanpa komponen transport → pakai `biaya.transport` lama + peringatan "staff X belum punya komponen transport".
- `biaya.transport` di halaman Biaya tetap ada tapi diberi label "fallback".

### 2.2 Lembur yang bisa diatur admin
**Usulan:** halaman **Aturan Kerja & Lembur** (satu set aturan aktif, bisa diganti dengan tanggal berlaku):
- Jam kerja normal: default sekarang **06:00–17:00** / shift + 9 jam (tetap sama agar angka tidak berubah).
- Pembagi tarif per jam: default **26 × 8 = 208** (sama seperti sekarang). Opsi **173** sesuai acuan PP 35/2021.
- Tingkat lembur hari kerja (bisa ditambah baris):

| Jam lembur ke- | Pengali (default sesuai permintaan) |
|---|---|
| 1 | 1,5 × |
| 2 dst. | 2 × |

- Pembulatan jam: tetap **dibulatkan ke atas per jam** seperti sekarang (opsi per 30 menit bisa ditambahkan nanti).
- Komponen gaji mana yang masuk lembur → ditentukan oleh sifat `dasar_lembur` di 2.1.

### 2.3 Gaji karyawan tidak dibuat detail dulu
Setuju. Komponen gaji tetap di `gaji_detail_default` (per staff / per role). Struktur di atas sudah disiapkan agar nanti **absensi** tinggal membaca data yang sama (jam masuk/keluar, hari libur, tarif).

### 2.4 Hari libur / cuti bersama
**Usulan:**
- Halaman **Kalender Libur**: tanggal, nama, jenis (`libur_nasional` / `cuti_bersama`). Bisa input satu per satu atau satu tahun sekaligus.
- Saat laporan di-Accept, sistem **otomatis mendeteksi** tanggalnya libur atau tidak. Checkbox "libur nasional" yang ada sekarang tetap ada sebagai **override manual**.
- Tingkat pengali hari libur diatur sendiri (default mengikuti sistem sekarang **2 ×**; bisa dibuat bertingkat, mis. 7 jam pertama 2×, jam ke-8 3×, dst.).
- Komponen gaji yang dapat aturan libur → sifat `dasar_libur`.
- "Teknisi tetap digaji saat cuti" itu urusan **payroll/absensi** (nanti), sedangkan tagihan mitra hanya terjadi bila ada pekerjaan di hari itu.

### 2.5 Kendaraan, BBM, kendaraan pribadi, reimburse
**Kendaraan** (CRUD sudah ada di kode lokal, disempurnakan):
- Kolom tambahan: `kepemilikan` (`kantor` / `pribadi`), `tarif_penyusutan_per_km` (opsional, untuk kendaraan pribadi: ganti aus/servis).
- Angka yang sekarang ditulis di kode pindah ke **Pengaturan Perjalanan** (bisa diedit admin):

| Pengaturan | Nilai sekarang di kode |
|---|---|
| Toleransi jarak | 5% (`× 1.05`) |
| Menit tempuh per km | 1,56 |
| Biaya waktu tempuh per menit | Rp 274 |

  Kalau perlu, menit per km dibedakan untuk motor/mobil.
- Teknisi memilih kendaraan di laporan (sudah ada). Jika laporan lama tanpa kendaraan → pakai kendaraan default yang ditentukan admin (pengganti angka 232/667 lama), bukan error.

**Reimburse teknisi** (tabel baru `reimbursement`):
- Diajukan teknisi pada laporan: jenis (parkir, tol, BBM pribadi, material, lain-lain), nominal, foto bukti, keterangan.
- Admin menyetujui/menolak (seperti alur Accept tagihan sekarang).
- Yang disetujui masuk tagihan mitra sebagai baris `Reimburse: <jenis>`, sekaligus tercatat sebagai hak penggantian teknisi (berguna untuk modul gaji/absensi nanti).
- Opsi: tandai reimburse "tidak ditagihkan ke mitra" (ditanggung kantor).

### 2.6 Komentar dari mitra
**Di Daftar Kegiatan (laporan):**
- Memakai chat yang sudah ada, tetapi dengan **dua saluran**: `internal` (admin ↔ teknisi) dan `mitra` (mitra ↔ teknisi/admin). Komentar lama otomatis masuk `internal` (data aman).
- Mitra hanya melihat saluran `mitra`, jadi diskusi internal (alasan reject, catatan biaya) tidak terlihat oleh mitra.
- Komentar **tidak lagi dihapus** saat laporan di-Accept (minimal saluran mitra), karena evaluasi justru terjadi setelah pekerjaan selesai.

**Di Daftar Tagihan (penagihan):**
- Thread negosiasi per penagihan. Mitra bisa menandai baris tagihan tertentu yang dipersoalkan.
- Hasil negosiasi dieksekusi admin lewat **diskon penagihan yang sudah ada** (alur pembayaran tidak berubah), dan tercatat di thread.
- Notifikasi lonceng + Telegram ke admin saat mitra berkomentar.

---

## 3. Urutan pengerjaan yang saya sarankan

| Fase | Isi | Risiko ke production |
|---|---|---|
| 0 | Perbaiki bug transport=0 di kode lokal, cek ulang commit `1a4f423`, backup DB production sebelum deploy | wajib sebelum deploy apa pun |
| 1 | Master: sifat item gaji, aturan kerja & lembur, kalender libur, pengaturan perjalanan, kendaraan kantor/pribadi + **mesin hitung baru dengan pratinjau & saklar** | rendah (aditif + fallback) |
| 2 | Reimburse teknisi → tagihan mitra | rendah (tabel baru) |
| 3 | Komentar mitra: saluran mitra di kegiatan + thread negosiasi tagihan | rendah (kolom baru default `internal`) |

Setiap fase bisa di-push terpisah dan langsung dipakai.

---

## 4. Keputusan

**Sudah diputuskan (2026-12-03):**
- Dasar tagihan tenaga kerja: **biaya gaji + markup %** (global, bisa ditimpa per mitra).
- Transport: **semua orang yang ikut** ditagihkan, termasuk helper (sesuai komponen transport masing-masing).
- Komentar mitra: **dipisah** saluran Internal dan Mitra.
- Reimburse: **boleh menyusul** selama laporan belum masuk penagihan.

**Masih terbuka (dengan default bila tidak dijawab):**
- Pembagi tarif per jam: default **208** (26×8, angka tidak berubah dari sekarang).
- Pengali hari libur: default **2× rata** (sama seperti sekarang), bisa dibuat bertingkat dari halaman pengaturan.
- Kendaraan default untuk laporan tanpa kendaraan: default memakai tarif lama (motor Rp232/km).
- Markup awal: default **0%** sehingga angka tagihan tidak berubah sampai admin mengisinya.

### Daftar pertanyaan awal
1. **Dasar tagihan tenaga kerja ke mitra**: tetap sebesar biaya gaji (seperti sekarang), atau gaji + markup %, atau tarif per jam khusus per mitra (kolom `biaya.jam_kerja`/`jam_lembur` yang sudah ada)?
2. **Transport helper/magang**: ikut ditagihkan atau tidak?
3. **Pembagi tarif per jam**: tetap 208 (26×8, angka tidak berubah) atau 173 (acuan PP 35/2021)?
4. **Pengali hari libur**: tetap 2× rata, atau bertingkat?
5. **Reimburse**: wajib diajukan sebelum laporan di-Accept, atau boleh menyusul selama laporan belum masuk penagihan?
6. **Saluran komentar mitra**: dipisah internal/mitra (saran saya), atau satu thread untuk semua?
7. Laporan lama tanpa kendaraan: kendaraan default apa yang dipakai?

---

## 5. Status pengerjaan

### Fase 0: selesai
Rumus lama dikembalikan persis seperti production: transport dari `biaya.transport` × jumlah orang, BBM 232/667 per km.
Jika laporan memilih kendaraan, BBM dihitung dari data kendaraan tersebut.

### Fase 1: selesai (mesin baru masih NONAKTIF)

**Dibuat**
- Tabel baru (aditif, aman): `pengaturan`, `hari_libur`, kolom sifat di `item_gaji`, kolom `kepemilikan` / `menit_per_km` / `penyusutan_per_km` di `kendaraan`, `markup_persen` di `biaya`, dan `rincian` (json) di `tagihan`.
- `App\Services\PengaturanTagihan`: semua nilai punya default, jadi tabel yang kosong atau belum dimigrasi tidak membuat error.
- `App\Services\KalkulatorTagihan`: mesin hitung baru. Fitur:
  - tingkat lembur (mis. 1,5× lalu 2×);
  - kalender libur;
  - transport per orang dari item gaji "uang transport harian", dengan fallback ke `biaya.transport` disertai peringatan;
  - markup global atau per mitra;
  - perjalanan memakai data kendaraan, termasuk penyusutan kendaraan pribadi.
- Halaman **Biaya → Pengaturan Tagihan** (superadmin): saklar mesin + tanggal mulai, pembagi jam, jam normal, markup, tingkat lembur/libur, parameter perjalanan.
- Halaman **Biaya → Hari Libur** (admin): tambah per tanggal atau rentang (cuti bersama), ubah, hapus.
- Menu **Biaya → Kendaraan** kini tampil di sidebar. Form kendaraan, item gaji, dan biaya mendapat kolom baru.
- Halaman approval laporan:
  - tombol **Tagihan** (pratinjau rincian sebelum Accept, tidak menyimpan apa pun);
  - centang LibNas otomatis jika tanggal ada di kalender libur. Admin tetap bisa menghapus centangnya.

**Hasil uji (DB `teknisi_by_claude`, semua di-rollback)**
- Setelan mesin baru disamakan dengan rumus lama (lembur & libur 2× rata, markup 0) lalu dibandingkan pada 16 laporan mitra × 4 skenario (biasa, shift, LibNas, diskon + mobil + 2 kendaraan). Hasilnya: 62 dari 64 sama persis.
- 2 skenario LibNas berbeda karena bug rumus lama: laporan di luar jam normal menghasilkan baris negatif, mis. "Biaya Lembur −627.500". Totalnya tetap sama, tetapi mesin baru tidak membuat baris negatif.
- Halaman baru dan form lama yang diubah tampil normal (200). Validasi menolak input salah, dan pratinjau menampilkan peringatan.

**Langkah deploy ke production**
1. `git pull` lalu `php artisan migrate`. Isinya hanya tabel/kolom baru; data lama tidak disentuh.
2. `php artisan view:clear` (opsional `php artisan config:cache` dan `route:cache` jika biasa dipakai).
3. Tidak ada yang berubah bagi pengguna sampai superadmin mengaktifkan saklar di Pengaturan Tagihan. Sebelum mengaktifkan:
   - isi kalender Hari Libur;
   - tandai item gaji transport (centang "uang transport harian");
   - coba tombol **Tagihan** pada beberapa laporan pending.
4. Jika ada masalah setelah aktif, matikan saklar. Accept kembali ke rumus lama, dan tagihan yang sudah dibuat tidak berubah.

### Berikutnya
- Fase 2: reimburse teknisi ke mitra (persetujuan admin, boleh menyusul selama laporan belum masuk penagihan).
- Fase 3: komentar mitra, dengan kanal terpisah dari komentar internal dan negosiasi di penagihan. Komentar tidak lagi dihapus saat Accept untuk kanal mitra.

### Tambahan: kegiatan lewat hari (tanggal selesai)

**Perubahan data dan form**
- Kolom baru `laporan_kerja.tanggal_selesai` (nullable).
- Form teknisi (buat/edit) punya isian **Tanggal Selesai**. Isian ini terisi otomatis: sama dengan tanggal kegiatan, atau besoknya jika jam selesai ≤ jam mulai. Maksimal 7 hari.
- Jika dikosongkan, berlaku aturan lama: jam selesai ≤ jam mulai berarti selesai keesokan harinya.

**Cara hitung**
- Durasi dihitung dari tanggal + jam yang sebenarnya, di rumus lama maupun mesin baru.
- Jam normal = jam kerja hari pertama:
  - tanpa shift: 06:00–17:00;
  - dengan shift: 06:00 sampai jam masuk + 9 jam.
- Semua jam setelah batas itu dihitung lembur, termasuk jam di hari berikutnya.

**Hasil uji**
- 28 laporan yang ada: durasinya sama persis dengan aturan lama.
- Perbandingan rumus lama vs mesin baru: hasilnya tetap sama seperti sebelumnya.
- Laporan yang lewat hari diberi label "(+N hari)" di daftar laporan dan di halaman approval, serta keterangan tanggal selesai di pesan WhatsApp.

**Deploy:** `php artisan migrate`.

### Tambahan: aturan Shift Kerja

**Data dan menu**
- Tabel baru `shift_kerja`, serta kolom `laporan_kerja.shift_id` (nullable). Kolom lama `laporan_kerja.shift` tidak disentuh.
- Menu **Biaya → Shift Kerja**: admin mengatur nama, jam masuk, dan jam pulang tiap shift. Jam pulang < jam masuk berarti shift lewat tengah malam (mis. 22:00–07:00).
- Shift yang sudah dipakai laporan hanya dinonaktifkan, tidak dihapus, supaya riwayat tetap terbaca.

**Di halaman approval**
- Input jam masuk diganti pilihan shift.
- Pilihan otomatis disarankan dari jam mulai laporan. Jika shift tumpang tindih, dipilih yang jam masuknya paling dekat; admin tetap bisa mengganti.
- Shift yang dipakai disimpan di laporan saat Accept.

**Cara hitung** (rumus lama dan mesin baru)
- Jam di dalam shift = normal. Jam setelah shift berakhir = lembur, termasuk yang masuk hari berikutnya.
- Kerja dini hari (mis. 01:00) di shift malam dihitung sebagai lanjutan shift semalam.
- Mulai kerja sebelum jam masuk shift: seluruhnya lembur. Ini sama dengan aturan 06:00 sebelumnya.
- Tanpa shift: tetap 06:00–17:00, jadi hasilnya identik dengan sebelumnya.

**Uji:** 16 laporan × 7 skenario (termasuk Shift 1/2/3) menghasilkan angka rumus lama = mesin baru, kecuali 2 bug LibNas lama yang sudah diketahui.

**Deploy:** `php artisan migrate`, lalu isi shift di menu Shift Kerja. Selama belum ada shift, approval berjalan seperti biasa ("Tanpa shift").

## 6. Role & hak akses (RBAC)

- Role sekarang diatur di web teknisi, lewat menu **Role & Akses**. Menu ini hanya untuk superadmin. Role di gudang tidak berubah.
- Tabel baru:
  - `peran`: kode, nama, portal admin/teknisi/mitra, dan izin dalam JSON.
  - `peran_user`: override role per user. Jika user tidak punya override, role-nya ikut role dari gudang.
- Role bawaan dibuat otomatis oleh migration, sehingga akses lama tidak berubah:
  - superadmin: semua akses;
  - admin: semua akses kecuali Gaji dan Pengaturan Tagihan;
  - operator: lihat dan approve laporan (tetap pilih shift), tanpa opsi tagihan seperti diskon, kendaraan, LibNas dan transport;
  - staff/magang: portal teknisi;
  - mitra: portal mitra.
- Superadmin bisa membuat role baru dengan checklist izin. Portal role bawaan dikunci.
- **Ubah tagihan setelah approve:** admin membuka menu ⋮ → "Ubah tagihan" di Riwayat Laporan (izin `tagihan.ubah`).
  - Bisa mengedit, menghapus, atau menambah baris, dan mengisi diskon.
  - Setiap perubahan dicatat (siapa dan kapan).
  - Tagihan terkunci setelah laporan masuk penagihan.
- Perubahan role berlaku langsung, tanpa perlu login ulang.
- Jika role user tidak dikenal, login ditolak dengan pesan "hubungi superadmin".

**Deploy:** `php artisan migrate`, lalu `php artisan view:clear`. Jika tabel `peran` belum ada, sistem otomatis memakai daftar bawaan, sehingga web tidak error.

## 7. Kendaraan per orang & reimburse BBM

- **Teknisi menginput kendaraan** di laporan, khusus kegiatan mitra:
  - pelapor memilih kendaraannya (wajib saat laporan di-post, selama master kendaraan aktif sudah ada; draft boleh kosong);
  - setiap teknisi/helper yang di-tag memilih **Bersama** (ikut kendaraan rekan) atau kendaraan yang dibawa sendiri, baik **kantor** maupun **mandiri** (kepemilikan pribadi di menu Kendaraan).
- **Rumus perjalanan** = jumlah biaya setiap kendaraan yang berangkat:
  - rumus lama: per kendaraan sama persis dengan rumus lama (jarak × 1,05; waktu 1,56/1,76 menit/km × Rp274; BBM dari data kendaraan atau Rp232/Rp667 per km);
  - mesin baru: angka dari Pengaturan Tagihan, ditambah menit/km dan penyusutan per kendaraan.
- **Halaman approval:**
  - input "jumlah kendaraan" dan centang "Mobil" hilang untuk laporan baru;
  - sebagai gantinya tampil siapa naik apa, rincian rumus per kendaraan, dan totalnya;
  - admin dengan izin opsi tagihan bisa mengoreksi kendaraan per orang (dicatat siapa dan sebelumnya apa); operator hanya melihat.
- **Laporan lama** (dibuat sebelum update) tetap memakai input lama (jumlah kendaraan + mobil).
- **Reimburse BBM:**
  - jika kendaraan mandiri, teknisi bisa mengisi nominal dan foto nota di laporan;
  - foto dikompres di browser lalu di server (maks 1280 px, JPEG 70%, sekitar 2 MB menjadi sekitar 250 KB);
  - admin menyetujui atau menolak di menu Administrasi → **Reimburse** (izin `reimburse`; nominal bisa disesuaikan, penolakan wajib diberi catatan);
  - reimburse dibayar kantor ke teknisi dan **tidak** masuk tagihan mitra, karena BBM sudah dihitung di biaya perjalanan;
  - belum terhubung ke modul gaji (rekap per teknisi tersedia di halaman Reimburse).
- **Tabel baru:** `laporan_kendaraan` dan `reimburse`, plus kolom `laporan_kerja.kendaraan_per_orang` (default false).

**Deploy:** `php artisan migrate`, lalu `php artisan view:clear`. Pastikan `php artisan storage:link` sudah ada, karena nota disimpan di `storage/app/public/nota_reimburse`.

## 8. LibNas otomatis, ganti waktu perjalanan per orang, live update

- **LibNas otomatis:** centang LibNas di halaman approval dihapus.
  - Tarif hari libur dipakai otomatis jika tanggal kegiatan laporan mitra terdaftar di menu **Hari Libur**; badge namanya tampil di kartu.
  - Hari Minggu tidak otomatis; tambahkan di menu Hari Libur jika perlu.
  - Berlaku untuk rumus lama dan mesin baru.
- **Ganti waktu perjalanan** (dulu tarif tetap Rp274/menit per kendaraan; sekarang per orang yang ikut, termasuk yang "Bersama"):
  - rumus: tarif gaji per jam ÷ 60 × menit perjalanan pulang-pergi;
  - menit perjalanan = menit/km kendaraan yang dinaiki × km pp; yang "Bersama" memakai kendaraan pelapor;
  - tarif per jam pada rumus lama = gaji (tambah − potong) ÷ 26 ÷ 8, sama dengan tarif Biaya Kerja; pada mesin baru = komponen "dasar tarif jam" ÷ pembagi;
  - biaya kendaraan (BBM, ditambah penyusutan mandiri di mesin baru) tetap per kendaraan;
  - laporan lama: semua orang dianggap naik kendaraan laporan, dan BBM dikali "jumlah kendaraan";
  - pengaturan "Biaya waktu tempuh Rp/menit" tidak dipakai lagi.
  - Contoh (jarak 30 km, Beat, 3 orang): sebelumnya Rp40.929 per kendaraan; sekarang BBM Rp14.000 + waktu Rp44.415.
- **Live update di halaman approval:**
  - setiap pilihan berubah (koreksi kendaraan, shift, diskon, transport, jumlah kendaraan/mobil untuk laporan lama), ringkasan tagihan dan rumus perjalanan di kartu langsung dihitung ulang;
  - tombol "Tagihan" menampilkan rincian lengkap;
  - perhitungan memakai rumus yang **sedang aktif**, jadi angka yang tampil sama dengan yang tersimpan saat Accept;
  - rumus lama dipindah ke `LaporanKerjaAdminController::hitungTagihanLama()` tanpa mengubah logika jam, lembur, diskon, dan transport.

**Deploy:** tidak ada migration baru; cukup `php artisan view:clear`. File JS memakai versi `filemtime`, jadi cache browser otomatis diperbarui.
