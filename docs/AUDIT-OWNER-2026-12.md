# Audit Owner — Web Teknisi Skytama (Field Service Management)

> Tanggal: 5 Des 2026 · Kode yang diaudit: `master` @ `698e563` (Beta 1.9.0).
> Status: audit ditulis **tanpa mengubah kode**. Setelah ditinjau, **P0 dikerjakan** di commit `ef5f6be` (Beta 1.9.1); P0-3 tinggal dieksekusi di server. P1–P3 masih rekomendasi; rancangan teknis final P1 ada di [`RANCANGAN-P1.md`](RANCANGAN-P1.md). Usulan kolom `billing_customer_kode` direvisi di sana (§3): tidak dibuat.
> Dokumen ini menjawab permintaan audit owner (bagian A–K). Setelah ditinjau, setiap butir P0/P1 dikerjakan sebagai perubahan kecil yang terpisah.

## Cara audit dilakukan (dan batasannya)

| Yang diperiksa | Cara |
|---|---|
| Status fitur | Git (`master` lokal = `skytama/master` = `698e563`), daftar migrasi, isi tabel DB lokal, kode Billing (hanya dibaca) |
| Alur kerja | Membaca route, controller, service, dan form tiap halaman; menghitung langkah, perpindahan halaman, dan isian manual per skenario |
| Risiko teknis | Pencarian di kode: `env()`, cache API, otorisasi, queue, scheduler, middleware |

**Yang belum bisa saya pastikan:**

1. **Kondisi server production.** Saya tidak punya akses ke server, jadi tidak tahu apakah 1.9.0 sudah di-deploy (migrasi dijalankan, cron aktif, `.env` Billing terisi). Owner perlu memeriksa langkah deploy di commit `698e563`.
2. **Uji coba dengan pengguna nyata belum dilakukan.** Jumlah langkah dan waktu di bagian C dihitung dari kode, bukan dari pengamatan admin atau teknisi yang sebenarnya.
3. **DB lokal hampir kosong untuk modul baru:** 0 work order, 0 tiket, 0 gangguan, 0 periode KPI. Artinya modul FSM **belum pernah dipakai dalam operasional nyata**. Ini temuan penting untuk strategi transisi.

---

## A. Executive Summary

**Kesimpulan owner:** fondasi web sudah kuat dan aman untuk 500 pelanggan, tetapi **tampilannya sudah lebih besar dari kebiasaan kerja tim**. Modul baru (WO, tiket, gangguan, KPI, jadwal) dibangun dengan aturan yang matang, tetapi belum dipakai, dan ada tiga celah alur yang akan membuat admin dan teknisi mengisi data dua kali.

**Yang sudah baik (pertahankan)**

- Satu login, satu aplikasi, role & izin bisa diatur sendiri tanpa programmer.
- Data pelanggan diambil dari Billing, tidak diketik ulang (tiket, WO).
- Perubahan database selama ini aditif dan aman untuk data lama. Saklar mesin tagihan baru masih **mati**, jadi rumus tagihan lama tidak berubah.
- WO yang selesai sudah bisa membuat laporan kerja dengan jenis, tanggal, jam, keterangan, dan alamat terisi otomatis.

**Masalah utama dari sudut pandang owner**

1. **WO → laporan belum "satu alur".** Teknisi masih harus menekan "Buat laporan", lalu men-tag ulang rekan yang sudah tercatat di WO. Pelanggan Billing di WO tidak terbawa ke laporan, karena laporan hanya mengenal "mitra" (customer Gudang). Akibatnya histori pelanggan terpecah.
2. **Histori pelanggan tidak ada di satu tempat.** Halaman detail pelanggan hanya menampilkan data Billing. Tiket, WO, gangguan, dan laporan untuk pelanggan itu tidak terlihat di sana.
3. **Dashboard admin tidak berorientasi pekerjaan.** Isinya sapaan, jumlah laporan, dan grafik jam kerja. Antrean pekerjaan (tiket terbuka, WO belum diambil, laporan menunggu, gangguan) tersebar di 5 menu. Operator dan kepala teknisi bahkan tidak punya dashboard (izin `dashboard` hanya untuk keuangan).
4. **Istilah teknis & campuran bahasa:** "Account Settings", "History", "Welcome", "Hours", "PPPoE", "Profile PPP" muncul di menu dan pengaturan. Form laporan punya dua pilihan jenis yang mirip ("Jenis kegiatan" berisi *Mitra*, lalu "Jenis pekerjaan mitra").
5. **GIS, port ODP, simulasi, QC, dan inventaris belum ada sama sekali** — baru rancangan di `RANCANGAN-FSM.md` §4.3–§4.7. Skenario 8–9 (cek kapasitas ODP, simulasi migrasi) **tidak bisa dijalankan** hari ini.
6. **Beberapa risiko teknis lama belum ditutup:** hapus foto tanpa cek pemilik, `env()` di runtime (menghalangi `config:cache`), panggilan API Gudang berulang di loop.

**Rekomendasi inti:** jangan menambah modul besar dulu. Urutannya:

1. **P0** — tutup risiko keamanan, pastikan deploy 1.9.0 benar.
2. **P1** — rapikan tiga alur inti agar benar-benar satu alur: tiket → WO → laporan → approval; ditambah dashboard "pekerjaan hari ini" dan histori pelanggan.
3. **P2** — GIS dasar (ODP, port, peta), dikerjakan setelah tim terbiasa memakai WO.

---

## B. Existing System Audit

Status diverifikasi dari kode & migrasi. "Dipakai" = ada data di DB lokal; status production tidak diketahui.

| Modul | Status kode | Dipakai? | Catatan |
|---|---|---|---|
| Login, role & izin, idle logout | ✅ Selesai | Ya | Role efektif lokal, Gudang tidak diubah |
| Laporan kerja teknisi (lama) | ✅ Selesai | Ya (31 laporan) | Jenis: pemasangan, perbaikan, pemutusan, migrasi, project, mitra |
| Laporan tim (jam per orang, gabung, barang per orang) | ✅ Selesai | Hampir belum (1 baris) | |
| Jenis pekerjaan laporan mitra + monitoring mitra | ✅ Selesai | Kolom baru | Laporan lama "Belum diisi" |
| Approval + tagihan (rumus lama) | ✅ Selesai | Ya | Mesin baru `KalkulatorTagihan` ada, **saklar mati** |
| Penagihan, pembayaran, portal mitra, aduan mitra | ✅ Selesai | Ya (aduan: baru) | |
| Kendaraan & reimburse (laporan & mandiri) | ✅ Selesai | Baru | |
| Work order + prioritas + jadwal ulang | ✅ Selesai | **Belum (0 WO)** | |
| Tiket pelanggan | ✅ Selesai | **Belum (0 tiket)** | |
| Pelanggan Billing (cari, detail) | ✅ Selesai | — | Detail tanpa histori internal |
| Gangguan jaringan (pantau Billing tiap 5 menit) | ✅ Selesai | **Belum (0 gangguan)** | Butuh cron + `BILLING_API_KEY` di server |
| Notifikasi Telegram gangguan per shift | ✅ Selesai | — | |
| KPI teknisi & operator + skema | ✅ Selesai | **Belum (0 periode)** | `rupiah_per_poin` default 0 = tidak memengaruhi gaji |
| Jadwal kerja, shift, cuti/izin | ✅ Selesai | **Belum (0 pola)** | |
| Integrasi absensi | 🟡 Kait disiapkan | — | `JadwalKerja::catatHadir` belum dipanggil sistem absensi |
| WO → laporan kerja | 🟡 Sebagian | — | Prefill ada; tim & pelanggan tidak terbawa; tidak otomatis draf |
| QC per jenis pekerjaan | ❌ Belum | — | Role `petugas_qc` hanya bisa melihat |
| GIS (`titik_jaringan`, `koneksi_pelanggan`, `lokasi_pelanggan`, peta) | ❌ Belum | — | **Hanya rancangan.** Billing sudah punya `latitude/longitude` pelanggan |
| Port ODP, topologi jalur, simulasi | ❌ Belum | — | Belum ada di rancangan juga (port & jalur) |
| Inventaris teknisi / material | ❌ Belum | — | Stok tetap di Gudang |
| Monitoring LibreNMS, remote router | ❌ Belum | — | Monitoring saat ini = status PPPoE dari Billing |
| Dashboard owner | ❌ Belum | — | Dashboard sekarang = keuangan + jam kerja |
| Tes otomatis (PHPUnit) | ❌ Belum | — | Uji selama ini memakai skrip mandiri di luar repo |

**Jawaban singkat pertanyaan owner §3**

| # | Pertanyaan | Jawaban |
|---|---|---|
| 1 | Struktur cocok untuk ISP ±500 pelanggan? | **Ya** untuk backend (MySQL, Laravel, satu server). Yang perlu dirapikan adalah alur dan tampilan, bukan arsitektur |
| 2 | Menu terlalu banyak? | **Untuk admin penuh, ya**: ±24 menu. Untuk operator/kepala teknisi sudah tersaring izin. Bisa diringkas lewat dashboard antrean + pengaturan dikumpulkan |
| 3 | Admin umum paham tanpa istilah teknis? | **Sebagian.** Tiket & WO cukup jelas; gangguan dan pengaturan KPI/tagihan memakai istilah teknis |
| 4 | Alur admin terlalu panjang? | Tiket → WO 2 halaman (wajar). Yang panjang: mencari "apa yang harus dikerjakan sekarang" (5 menu) |
| 5 | Input berulang? | **Ya:** tag tim di laporan dari WO; pelanggan WO tidak terbawa ke laporan; jenis kegiatan vs jenis mitra |
| 6 | WO, tiket, laporan, approval terhubung sederhana? | Tiket↔WO **ya**. WO→laporan **sebagian**. Laporan→approval **ya** |
| 7 | Teknisi mudah pakai di HP? | Layout Sneat responsif, tetapi form laporan panjang (±15 bagian isian) |
| 8 | GIS cukup sebagai fondasi? | Rancangan tabel layak, tetapi **belum dibuat**, dan belum mencakup port & jalur |
| 9 | GIS perlu ubah struktur atau tambah tabel? | **Cukup tambah tabel** (semua baru, aditif). Tidak perlu PostGIS |
| 10 | Tampilan antarhalaman konsisten? | **Belum:** tanpa breadcrumb, badge status beda per modul, campur Inggris–Indonesia, view lama vs `admin/fsm/*` beda gaya |
| 11 | Transisi menyulitkan? | Risiko utama: modul baru belum dipakai, lalu dibuka sekaligus. Perlu dibuka bertahap per role |
| 12 | Fitur yang belum diperlukan? | Topologi jalur lengkap, remote router, LibreNMS, inventaris per teknisi, KPI→gaji. Tunda sampai WO & tiket berjalan stabil |

---

## C. Business Process Review (skenario tugas nyata)

Dihitung dari kode: **L** = langkah/klik bermakna, **H** = perpindahan halaman, **I** = isian manual.

| # | Skenario | Alur hari ini | L / H / I | Masalah | Usulan |
|---|---|---|---|---|---|
| 1 | Admin catat keluhan | Tiket → Catat → cari & pilih pelanggan → kanal → kategori → keluhan → Simpan | 7 / 2 / 3 | Hanya mendeteksi WO **desa** yang aktif. WO aktif untuk **pelanggan yang sama** tidak ditawarkan | Saat pelanggan dipilih: tampilkan "WO aktif untuk pelanggan ini" + tombol *Gabungkan ke WO ini*. Kanal default "WhatsApp" |
| 2 | Admin buat WO | Tiket → *Buat work order* (tiket terbawa) → jenis, cakupan, prioritas, jadwal, deskripsi → Simpan | 6 / 2 / 3–5 | Wajar. Cakupan "pelanggan/desa/tanpa" membingungkan admin umum | Cakupan otomatis "pelanggan" bila dari tiket. Prioritas default dari saran sistem |
| 3 | Teknisi ambil | Tugas → buka WO → Ambil | 3 / 2 / 0 | Baik | — |
| 4 | Teknisi selesaikan | Mulai → Selesai (+catatan) | 2 / 0 / 1 | Baik | — |
| 5 | Teknisi kirim laporan | *Buat laporan* → form terisi sebagian → tag rekan **lagi**, pilih mitra (jika mitra), barang, kendaraan, foto → Kirim | 8–12 / 1 / 5–8 | Tim WO tidak ter-tag; pelanggan Billing hilang; laporan tidak otomatis jadi draf | **Draf laporan otomatis saat WO selesai** (tim ter-tag, jam dari log WO, pelanggan tersimpan). Teknisi cukup melengkapi barang & foto |
| 6 | Admin approval | Daftar Kegiatan (antrean kartu) → pilih shift/opsi → Accept / Reject | 3–4 / 1 / 1–3 | Satu halaman, sudah baik. "Reject" bermakna minta revisi tetapi labelnya keras; foto & rincian tagihan tersebar | Label **"Minta revisi"** (wajib catatan). Panel ringkas: foto, barang, rincian tagihan, data WO dalam satu kartu |
| 7 | Cari histori pelanggan | Pelanggan Billing → cari → detail (data Billing saja). Tiket/WO harus dicari manual di menu masing-masing | 6+ / 4 / 2 | **Tidak ada histori gabungan** | Tab **Riwayat** di detail pelanggan: tiket, WO, gangguan, laporan (via WO) |
| 8 | Cek kapasitas ODP | — | tidak bisa | Belum ada GIS | P2 |
| 9 | Simulasi migrasi | — | tidak bisa | Belum ada GIS | P2 |
| 10 | Operator tangani pelanggan offline | Gangguan Jaringan → centang → pilih tindakan → Simpan | 4 / 1 / 1 | Alur cepat. Istilah ("PPPoE", "router tidak terpantau") teknis | Ganti label ke bahasa awam, sediakan "?" penjelasan |
| 11 | Owner lihat rekap KPI | KPI → Nilai KPI Bulanan → periode → rincian | 3 / 2 / 0 | KPI belum pernah dihitung. Tidak ada ringkasan owner | Dashboard owner (P2) setelah KPI dijalankan 1–2 bulan |

**Input dobel yang ditemukan**

1. Rekan kerja: tercatat di WO (`work_order_teknisi`), lalu di-tag ulang di laporan.
2. Pelanggan: dipilih di tiket/WO (Billing), lalu di laporan hanya ada "mitra" (Gudang) → keterkaitan pelanggan hilang.
3. Jenis pekerjaan: WO punya `jenis_pekerjaan`, laporan punya `jenis_kegiatan`, dan laporan mitra punya `jenis_pekerjaan_mitra` (tiga konsep untuk hal yang mirip).

> Catatan penting: *mitra* (perusahaan yang ditagih, dari Gudang) dan *pelanggan* (rumah pelanggan internet, dari Billing) adalah dua hal berbeda. Laporan untuk mitra harus tetap memakai customer Gudang karena tagihan bergantung padanya. Pelanggan Billing cukup **ditambahkan** sebagai kolom terpisah (nullable), tanpa mengganti `customer_id`.

---

## D. UX/UI Audit

### D.1 Inventaris halaman per role (ringkas)

| Role | Halaman harian | Halaman kadang-kadang | Catatan |
|---|---|---|---|
| **Owner / superadmin** | Dashboard, Penagihan, KPI | Semua pengaturan, Role & Akses, Audit | Belum ada ringkasan strategis |
| **GM / Finance** | Dashboard, Penagihan, Pembayaran, Reimburse | Biaya, Audit | Halaman sudah sesuai |
| **Admin** | Daftar Kegiatan (approval), Penagihan, Pembayaran | Kendaraan, Hari libur, Shift, Gaji | Halaman awal = dashboard grafik, bukan antrean |
| **Operator** | Gangguan Jaringan, Tiket, Daftar Kegiatan | Pelanggan Billing | Tanpa dashboard; halaman awal = antrean laporan |
| **Kepala teknisi** | Work Order, Tiket, Daftar Kegiatan | Jenis pekerjaan, Shift, Kendaraan | Tanpa dashboard |
| **Petugas QC** | Riwayat Laporan | Pelanggan | Tidak punya tindakan QC |
| **Teknisi** | Tugas, Laporan Kegiatan, Gabung Laporan | KPI Saya, Jadwal Saya, Reimburse, History | Menu "History" & "Account Settings" berbahasa Inggris |
| **Mitra** | Monitoring & Daftar Kegiatan, Daftar Tagihan | Aduan, Pembayaran | Sudah sederhana |

Detail per halaman (tujuan, tindakan utama, field, ketergantungan) ada di [`DOKUMENTASI.md`](DOKUMENTASI.md) §4–§13. Lampiran 1 berisi rekomendasi per halaman.

### D.2 Temuan konsistensi

| Komponen | Temuan | Standar usulan |
|---|---|---|
| Bahasa | Campur: Welcome, Hours, History, Account Settings, Submit, Action | Semua Bahasa Indonesia: Beranda, Riwayat, Akun Saya, Simpan, Aksi |
| Breadcrumb | Tidak ada di halaman mana pun | Judul halaman + breadcrumb 1 baris (partial `layouts/partials/judul`) |
| Badge status | Tiap model punya warna sendiri (`WARNA`, `badge()`, `badgeStatus()`), istilah beda ("reject" vs "Ditolak") | Satu peta warna: menunggu=warning, berjalan=info, selesai=success, ditolak/batal=secondary/danger. Label tampil selalu Bahasa Indonesia |
| Tombol bahaya | Sebagian memakai `confirm()` bawaan browser, sebagian modal | Satu komponen konfirmasi (modal) dengan teks akibatnya |
| Tabel & filter | View lama tanpa filter; view `admin/fsm/*` punya filter | Partial filter + pencarian standar di atas tabel |
| Empty state | Sering tabel kosong tanpa teks | "Belum ada …" + tombol tindakan utama |
| Field wajib | Tidak konsisten ditandai | Tanda `*` merah + teks bantuan di bawah field tidak umum |
| Error | Pesan validasi Laravel kadang memakai nama field mentah | Atribut validasi berbahasa Indonesia (sudah dipakai di modul baru; terapkan ke modul lama) |
| Alert | Flash alert hilang 3,5 detik (pesan error ikut hilang sebelum terbaca) | Sukses hilang otomatis; **error tetap** sampai ditutup |

### D.3 Halaman yang perlu disederhanakan

| Halaman | Masalah | Rekomendasi |
|---|---|---|
| `teknisi/laporan_kerja_form` (481 baris, ±15 bagian isian) | Panjang di HP, jenis ganda | Kelompokkan: **Pekerjaan** → **Tim & waktu** → **Barang** → **Kendaraan & nota** → **Foto**. Bagian yang tidak relevan dilipat. Gabungkan "Jenis kegiatan" + "Jenis pekerjaan mitra" menjadi jenis pekerjaan + pilihan "Ditagihkan ke mitra?" (data lama tetap terbaca) |
| `admin/dashboard` | Grafik jam kerja, tidak ada antrean | Ganti dengan kartu antrean (bagian §6 permintaan owner); grafik dipindah ke laporan |
| `admin/admin_jadwal_kerja` (20 isian) | Banyak mode dalam satu halaman | Tab: Kalender · Jadwal tetap · Pengajuan |
| `admin/admin_pengaturan_tagihan`, Pengaturan KPI | Banyak angka teknis | Pertahankan, tambah penjelasan & contoh hitungan per kelompok. Kunci untuk superadmin/owner saja |
| Gangguan Jaringan | Istilah "PPPoE", "profile", "router tidak terpantau" | "Pelanggan putus", "Paket internet", "Perangkat pusat tidak terbaca" + tooltip istilah teknis |

### D.4 Usulan navigasi admin (disederhanakan dari usulan owner)

Prinsip: **pekerjaan harian di atas, pengaturan di bawah**, menu disaring izin seperti sekarang. Tidak ada menu "Jaringan" sebelum GIS ada (menu kosong membingungkan).

```
Beranda (antrean pekerjaan)
OPERASIONAL     Tiket Pelanggan · Work Order · Approval Laporan · Riwayat Laporan · Gangguan Jaringan · Pelanggan
JARINGAN (P2)   Peta & ODP          ← muncul setelah GIS dibuat
KEUANGAN & MITRA Penagihan · Pembayaran · Reimburse · Aduan Mitra
MANAJEMEN       KPI · Jadwal Kerja · Gaji
PENGATURAN      Tarif & Tagihan · Jenis Pekerjaan · Kendaraan · Shift & Hari Libur · Role & Akses · Audit Log
AKUN SAYA       KPI Saya · Jadwal Saya · Profil
```

Perubahan dari sidebar sekarang: "Laporan Kerja › Daftar Kegiatan" diganti namanya menjadi **Approval Laporan** (istilah tindakan), Shift & Hari Libur pindah ke Pengaturan, dan Gaji bergabung ke Manajemen. Semua URL tetap sama, jadi bookmark lama tetap jalan.

---

## E. Admin Usability Review

**Bisakah admin umum memakai aplikasi tanpa pengetahuan teknis?**

- **Ya** untuk: catat tiket, buat WO dari tiket, approval laporan, penagihan, pembayaran.
- **Perlu pendampingan** untuk: gangguan jaringan (istilah jaringan), pengaturan KPI & tagihan (angka dan rumus), jadwal kerja (banyak mode).
- **Belum memungkinkan** untuk: urusan ODP & kapasitas, karena fiturnya belum ada.

**Perbaikan yang paling berdampak untuk admin umum**

1. Beranda berisi **"Yang perlu dikerjakan sekarang"**, dengan angka yang bisa diklik.
2. Label dan pesan dalam bahasa awam + ikon "?" pada istilah teknis (komponen `bantuan`).
3. Default yang masuk akal: kanal tiket, cakupan WO, prioritas dari saran sistem, tanggal hari ini.
4. Rekomendasi otomatis yang sudah ada (saran prioritas, WO desa aktif) diperluas ke **WO aktif pelanggan yang sama**.
5. Pengaturan berisiko (tagihan, KPI, role) hanya untuk owner/superadmin. Admin harian tidak perlu melihatnya.

---

## F. GIS Architecture Review

### F.1 Kondisi

- **Belum ada satu tabel atau halaman GIS pun** di web teknisi. Yang ada hanya rancangan `RANCANGAN-FSM.md` §4.3–§4.4: `titik_jaringan`, `titik_jaringan_riwayat`, `koneksi_pelanggan` (berversi), dan `lokasi_pelanggan` (berversi).
- Billing sudah menyimpan `customers.latitude/longitude` dan memakai Leaflet di modul penagihan lapangan. Koordinat awal pelanggan **bisa dibaca dari Billing**, tidak perlu diketik ulang.

### F.2 Penilaian rancangan

| Bagian | Penilaian | Tindakan |
|---|---|---|
| `titik_jaringan` (jenis, kode, koordinat, kapasitas_port, induk_id) | Dasar bagus. Kurang: jenis POP/OLT/router/switch, status rusak | **Pertahankan**, perluas enum `jenis` (pakai string, bukan enum DB) |
| `induk_id` sebagai topologi | Cukup untuk "ODP ini di bawah ODC mana" (upstream sederhana). **Tidak cukup** untuk jalur kabel | Pertahankan untuk hierarki. Jalur fisik di tabel terpisah (P3) |
| `titik_jaringan_riwayat` | Bagus untuk audit pemindahan titik | Pertahankan |
| `koneksi_pelanggan` berversi (berlaku_sejak/berakhir_at) | Bagus: migrasi pelanggan = tutup versi lama, buka versi baru; histori tidak hilang | Pertahankan, **ganti kolom `port` teks dengan `port_id`** |
| `lokasi_pelanggan` berversi | Bagus | Pertahankan; sumber awal = Billing |
| Port per ODP | **Belum ada** | **Tambah** `titik_jaringan_port` (lihat F.3) |
| Jalur kabel / topologi | Belum ada | **Tunda ke P3**. Untuk 500 pelanggan, hierarki ODC→ODP + port sudah menjawab 90% kebutuhan harian |
| Leaflet + OSM, MySQL `DECIMAL(10,7)` | Tepat untuk skala ini | **Jangan pindah ke PostGIS** |

### F.3 Tambahan tabel yang diusulkan (semua baru, aditif)

| Tabel | Kolom inti | Aturan |
|---|---|---|
| `titik_jaringan_port` | titik_jaringan_id, nomor, status (`tersedia`, `terpakai`, `dipesan`, `rusak`, `nonaktif`), catatan | Unik (titik, nomor). Dibuat otomatis sebanyak `kapasitas_port` |
| `koneksi_pelanggan.port_id` | FK ke port | Unique index pada kombinasi (port_id, koneksi aktif) → **satu port tidak bisa dipakai dua pelanggan**. Diimplementasikan dengan kolom `aktif_port_id` (nullable, unique) yang dikosongkan saat versi ditutup |
| `jalur_jaringan` *(P3)* | dari_titik_id, ke_titik_id, jenis_kabel, panjang_estimasi_m, panjang_aktual_m, geometri (GeoJSON teks), status | Riwayat lewat audit log. Terpisah dari koneksi pelanggan |

### F.4 Pengalaman GIS minimal (P2)

Satu halaman **Peta & ODP**:
- peta + panel detail di kanan;
- layer ODC/ODP/pelanggan bisa dinyalakan/dimatikan, pelanggan di-cluster;
- pencarian ODP/pelanggan.

Klik ODP menampilkan: "ODP-001 — 3 port tersedia dari 8", daftar pelanggan per port, induk (ODC), dan riwayat. **Simulasi** = pilih pelanggan → sistem mengusulkan ODP terdekat yang masih punya port (jarak garis lurus), dengan peringatan "penuh / tersisa 1 port". Simulasi tidak menyimpan apa pun. Koneksi baru disimpan lewat WO pemasangan/migrasi oleh teknisi (pilih ODP & port di form selesai WO), sehingga data jaringan terisi dari pekerjaan lapangan, bukan input admin terpisah.

---

## G. Transition Strategy

Modul FSM belum dipakai, jadi ini kesempatan memperkenalkannya **bertahap** tanpa mengganggu alur lama.

| Tahap | Siapa | Apa yang dibuka | Alur lama |
|---|---|---|---|
| 0 | Owner | Pastikan deploy 1.9.0 (migrasi, cron, `.env` Billing). Hitung 1 periode KPI sebagai uji (tidak dikunci, `rupiah_per_poin = 0`) | Tidak berubah |
| 1 (2 minggu) | 1 operator + 1 kepala teknisi + 2 teknisi | Tiket & WO untuk **perbaikan** saja. Laporan tetap boleh dibuat cara lama | Laporan lama tetap jalan |
| 2 | Semua teknisi | WO untuk perbaikan & pemasangan; draf laporan otomatis dari WO | Laporan manual tetap ada untuk project & pekerjaan tanpa WO |
| 3 | Operator | Gangguan jaringan + notifikasi Telegram, jadwal shift operator | — |
| 4 | Owner | KPI dikunci bulanan; baru setelah itu pertimbangkan `rupiah_per_poin > 0` | — |
| 5 | Admin jaringan | GIS (P2) | — |

**Yang tidak boleh rusak:** login Gudang, laporan lama (bisa dicari & dibuka), tagihan & pembayaran lama, portal mitra, transaksi barang Gudang, role & izin yang sudah diatur.

**Mekanisme:**
- **Saklar per fitur** di tabel `pengaturan` (pola yang sudah dipakai `tagihan_baru_aktif`), misalnya `laporan_draf_otomatis_wo`, `beranda_antrean`.
- **Izin per role** untuk membuka modul secara bertahap.
- **Penanda data lama**: "Belum diisi" atau "Data lama", tanpa memaksa melengkapi.
- **Panduan singkat 1 halaman per role** (PDF/halaman bantuan) untuk tiap tahap.

---

## H. Technical Risk Review

| # | Risiko | Bukti | Dampak | Prioritas |
|---|---|---|---|---|
| 1 | **Hapus foto tanpa cek pemilik** | `LaporanKerjaController::deleteImage` hanya `Galeri::find($id)` lalu hapus | Teknisi mana pun bisa menghapus foto laporan orang lain (bukti pekerjaan) dengan menebak ID | **P0** |
| 2 | `env('APP_URL_API')` di runtime | `helpers.php` (3×), `LoginController`, `AdminBerandaController`, `MitraBerandaController`, `TeknisiBerandaController` | Bila `config:cache` dijalankan, login & semua panggilan Gudang **mati**. `config/api.php` sudah ada, tinggal dipakai | **P0** |
| 3 | Deploy 1.9.0 belum terverifikasi | Tidak ada akses server | Modul gangguan & pengingat tidak jalan tanpa cron; Billing tanpa key | **P0** (cek owner) |
| 4 | Panggilan Gudang berulang | `/api/get-customer` dipanggil di 17 tempat, data user di 43 tempat; sebagian dalam loop | Halaman lambat saat data bertambah; Gudang terbebani | P1 (cache 5–10 menit untuk customer & daftar user) |
| 5 | Queue `sync` | `.env.example` `QUEUE_CONNECTION=sync` | Kirim Telegram menahan request; bila Telegram/Gudang lambat, halaman ikut lambat | P2 (pindah ke `database` queue + worker/cron) |
| 6 | Tidak ada tes PHPUnit | `tests/` kerangka bawaan | Regresi rumus tagihan & alur WO hanya ketahuan manual | P1 (pindahkan skrip uji ke `tests/Feature`, DB uji terpisah) |
| 7 | Folder `Controllers/backup/` | 3 file salinan | Bingung saat membaca kode | P2 (hapus, riwayat di git) |
| 8 | Laravel 10 | `composer.json` `^10.10`; dukungan keamanan Laravel 10 sudah berakhir | Tidak dapat patch keamanan | **Pekerjaan terpisah** (lihat bawah) |
| 9 | Akses lintas role | Route admin sudah memakai `izin:`; portal dipisah middleware; laporan mitra sudah dibatasi per customer | Umumnya baik. Celah: `LaporanKerjaController::show` (portal teknisi) membuka laporan **siapa pun** berdasarkan ID, tanpa cek pembuat/rekan | P1 (cek kepemilikan, hanya-baca) |
| 10 | Error Billing/Gudang | Billing dibungkus `BillingTidakTersedia`; Gudang (`ApiResponse`) tidak punya timeout/penanganan seragam | Gudang mati → halaman error 500 | P1 (timeout + pesan ramah di `ApiResponse`) |

**Upgrade Laravel (terpisah dari UX/GIS):** rencana sendiri, yaitu 10 → 11 → 12 dengan Rector di branch khusus, uji regresi penuh, dan PHP server ≥ 8.2. Jangan dicampur dengan pekerjaan P0–P2.

---

## I. Prioritas Perbaikan

### P0 — kritis (kecil, aman, segera)

> **Status 5 Des 2026: P0-1, P0-2, P0-4 selesai dan diuji (10/10). P0-3 = checklist di `DOKUMENTASI.md` §16.2a, tinggal dicentang owner di server.**

1. Cek kepemilikan sebelum menghapus foto: pembuat laporan atau rekan yang di-tag, hanya saat laporan `draft/reject`; admin dengan izin approve.
2. Ganti `env('APP_URL_API')` → `config('api.base_url')` di 7 tempat (perilaku sama, `config:cache` jadi aman).
3. Checklist verifikasi deploy 1.9.0 untuk owner (migrasi, cron, Billing key, uji Periksa gangguan).
4. Flash **error** tidak hilang otomatis (hanya pesan sukses yang hilang).

### P1 — UX & efisiensi utama

1. **Draf laporan otomatis saat WO selesai** (di belakang saklar):
   - tim WO ter-tag (helper sesuai peran);
   - jam dari log WO (mulai → selesai);
   - jenis dipetakan dari jenis WO;
   - pelanggan Billing tersimpan di kolom baru `laporan_kerja.billing_customer_kode` (nullable);
   - teknisi cukup melengkapi barang, foto, kendaraan, lalu menekan Kirim.
2. **Tiket: tawarkan WO aktif untuk pelanggan yang sama** (bukan hanya desa), dengan tombol "Gabungkan ke WO ini", supaya tidak ada WO dobel.
3. **Beranda antrean** untuk semua role admin: tiket belum ditangani, WO belum diambil / berjalan / tertunda, laporan menunggu approval, laporan revisi, gangguan belum ditindak. Tiap kartu menaut ke daftar terfilter. Kartu disaring izin. Grafik keuangan tetap untuk izin `dashboard`.
4. **Riwayat pelanggan** di detail Pelanggan Billing: tiket, WO, gangguan, laporan.
5. **Approval satu panel**: label "Minta revisi" (wajib catatan), foto/barang/rincian tagihan/data WO dalam satu kartu.
6. **Konsistensi UI tahap 1:**
   - partial judul + breadcrumb;
   - komponen badge status tunggal;
   - konfirmasi modal untuk tombol bahaya;
   - empty state;
   - semua label berbahasa Indonesia (menu teknisi & mitra: History → Riwayat, Account Settings → Akun Saya).
7. **Form laporan dirapikan untuk HP**: bagian berkelompok dan bisa dilipat; jenis kegiatan + jenis mitra disederhanakan **tanpa mengubah nilai yang disimpan** (rumus tagihan tetap).
8. Cache singkat panggilan Gudang (customer, daftar user) + timeout & pesan ramah di `ApiResponse`.
9. Pindahkan skrip uji ke PHPUnit `tests/Feature` (mulai dari tagihan lama, WO, tiket).
10. Bahasa awam + tooltip di Gangguan Jaringan; Pengaturan Tagihan/KPI hanya untuk owner/superadmin, dengan contoh hitungan.

### P2 — pengembangan lanjutan

1. **GIS dasar:** tabel `titik_jaringan`, `titik_jaringan_riwayat`, `titik_jaringan_port`, `koneksi_pelanggan`, `lokasi_pelanggan`; halaman Peta & ODP (Leaflet, layer, cluster, panel detail); simulasi ODP terdekat; pilih ODP & port saat WO pemasangan/migrasi selesai.
2. **QC sederhana per jenis pekerjaan:** checklist bawaan per jenis (pemasangan: kabel, perangkat, redaman; perbaikan: hasil & penyebab; migrasi: lokasi & koneksi baru; pemutusan: perangkat & material kembali), diisi teknisi saat selesai WO dan diperiksa QC/admin di panel approval. Checklist disimpan di `jenis_pekerjaan` (JSON), hasil di `work_order` (JSON). Tidak ada modul QC terpisah dulu.
3. Dashboard owner: pelanggan aktif (Billing), pekerjaan bulan ini, gangguan, KPI ringkas, produktivitas teknisi.
4. Queue database + worker untuk Telegram.
5. Hapus `Controllers/backup/`.

### P3 — jangka panjang

- Jalur kabel / topologi (`jalur_jaringan`) dan upstream penuh.
- Integrasi LibreNMS (monitoring perangkat) sebagai sumber tambahan halaman Gangguan.
- Remote router lewat VPN/gateway, dengan izin khusus & log.
- Integrasi absensi → `JadwalKerja::catatHadir`.
- Inventaris/material per teknisi.
- KPI memengaruhi gaji.
- Aplikasi mobile.
- Upgrade Laravel (proyek terpisah).

---

## J. Proposed Implementation Plan (P0 + P1)

Setiap nomor = satu perubahan/commit terpisah, aman di-push sendiri.

| # | Perubahan | File | DB | Route | Uji |
|---|---|---|---|---|---|
| P0-1 | Otorisasi hapus foto | `LaporanKerjaController::deleteImage` | — | — | Teknisi lain → 403; pemilik saat draft → OK; laporan selesai → ditolak |
| P0-2 | `env()` → `config()` | `helpers.php`, `LoginController`, 3× `*BerandaController` | — | — | Login & panggilan Gudang setelah `config:cache` |
| P0-3 | Checklist deploy | `docs/DOKUMENTASI.md` §16 | — | — | Owner mencentang di server |
| P0-4 | Error flash tetap tampil | `assets/js/main_js.blade.php`, `layouts/partials/alerts` | — | — | Pesan error tidak hilang; sukses hilang |
| P1-1 | Draf laporan dari WO | `AlurWorkOrder::aksiTeknisi('selesai')`, service baru `LaporanDariWorkOrder`, `LaporanKerjaController` | `laporan_kerja.billing_customer_kode` (nullable) + saklar `laporan_draf_otomatis_wo` (default 0) | — | WO selesai → 1 draf, tim ter-tag, jam benar; saklar 0 = perilaku lama; tidak dobel bila diulang |
| P1-2 | Tiket: WO aktif pelanggan sama | `TiketController` (cari/store), `tiket_create`, `tiket_show` | — | endpoint JSON cek WO aktif | Pilih pelanggan dengan WO aktif → tawaran tampil; tautkan → tiket `diproses` |
| P1-3 | Beranda antrean | `AdminBerandaController@index`, `admin/dashboard`, partial kartu; `HakAkses::halamanAwal` | — | — | Tiap role melihat kartu sesuai izin; angka = jumlah di daftar tujuan |
| P1-4 | Riwayat pelanggan | `PelangganBillingController@show`, `pelanggan_show` | — | — | Pelanggan dengan tiket/WO/gangguan tampil lengkap |
| P1-5 | Panel approval | `LaporanKerjaAdminController@create`, `admin_laporan_kerja_update` | — | — | Accept & minta revisi tetap memakai alur lama; rumus tidak berubah |
| P1-6 | Komponen UI & bahasa | `layouts/partials/{judul,badge,konfirmasi,kosong}`, layout teknisi/mitra/admin | — | — | Cek visual desktop & HP per role |
| P1-7 | Form laporan HP | `teknisi/laporan_kerja_form` | — | — | Data tersimpan identik dengan sebelum (uji bandingkan nilai kolom) |
| P1-8 | Cache & timeout Gudang | `helpers.php` (`ApiResponse`), `UserApi` | — | — | Gudang mati → pesan ramah, bukan 500 |
| P1-9 | PHPUnit | `tests/Feature/*`, `phpunit.xml` (DB uji) | DB uji terpisah | — | `php artisan test` hijau |
| P1-10 | Bahasa awam gangguan & kunci pengaturan | `gangguan_index`, `PengaturanKpi::LABEL`, sidebar | — | — | Admin umum memahami label (uji baca) |

**Pengujian setiap perubahan:**
1. Uji otomatis (transaksi + rollback).
2. Uji regresi modul lama: laporan → approval → tagihan → penagihan.
3. Cek tampilan di browser (desktop & lebar HP).
4. Backup DB sebelum deploy, migrasi aditif.

---

## K. Acceptance Criteria (untuk owner)

| # | Kriteria | Cara owner memeriksa |
|---|---|---|
| 1 | Foto laporan tidak bisa dihapus orang lain | Login teknisi B, coba hapus foto laporan teknisi A → ditolak |
| 2 | `php artisan config:cache` tidak merusak login | Jalankan di staging, login semua portal |
| 3 | Admin tahu pekerjaan hari ini dalam 1 layar | Buka Beranda: semua antrean tampil, tiap angka bisa diklik ke daftarnya |
| 4 | Tiket tidak membuat WO dobel | Catat tiket untuk pelanggan yang punya WO aktif → sistem menawarkan penggabungan |
| 5 | Teknisi tidak mengisi ulang data WO | Selesaikan WO → draf laporan sudah berisi tim, jam, jenis, keterangan, pelanggan; teknisi hanya menambah barang/foto |
| 6 | Laporan bisa dikirim lewat HP tanpa zoom | Teknisi mencoba di HP masing-masing |
| 7 | Histori pelanggan dalam 1 halaman | Cari pelanggan → tab Riwayat menampilkan tiket, WO, gangguan, laporan |
| 8 | Approval dalam 1 halaman | Setujui / minta revisi tanpa membuka halaman lain |
| 9 | Tidak ada istilah Inggris di menu | Telusuri menu tiap role |
| 10 | Fungsi lama tetap berjalan | Laporan lama terbuka, penagihan & pembayaran lama utuh, portal mitra jalan, transaksi Gudang tercatat |
| 11 | Rumus tagihan tidak berubah | Bandingkan tagihan laporan uji sebelum & sesudah: identik |
| 12 | Uji otomatis lulus | `php artisan test` hijau sebelum push |

---

## Lampiran 1 — Rekomendasi per halaman

| Halaman | Rekomendasi |
|---|---|
| Beranda admin | **Ubah alur**: jadi antrean pekerjaan (P1-3) |
| Tiket: catat / detail / daftar | **Pertahankan**, tambah deteksi WO aktif pelanggan |
| Work order: daftar / buat / detail | **Pertahankan**; default cakupan & prioritas |
| Gangguan jaringan + pengecualian | **Pertahankan**, sederhanakan istilah |
| Daftar Kegiatan (approval) | **Sederhanakan** → "Approval Laporan" satu panel |
| Riwayat Laporan | **Pertahankan** |
| Pelanggan Billing | **Tambah** tab Riwayat |
| Penagihan, Pembayaran, Reimburse, Aduan | **Pertahankan** |
| Gaji staff, Item gaji, Gaji default | **Pertahankan**, pindah ke grup Manajemen |
| KPI (nilai, skema, pengaturan) | **Pertahankan**; pengaturan untuk owner saja |
| Jadwal kerja | **Sederhanakan** dengan tab |
| Shift, Hari libur | **Gabung** dalam satu grup "Shift & Hari Libur" |
| Biaya customer + Pengaturan tagihan | **Pertahankan** sebagai "Tarif & Tagihan" |
| Kendaraan, Jenis pekerjaan, Role & Akses, Audit | **Pertahankan** di Pengaturan |
| Teknisi: Tugas | **Pertahankan** (jadi halaman awal teknisi bila WO sudah dipakai) |
| Teknisi: Laporan Kegiatan + form | **Sederhanakan** form untuk HP |
| Teknisi: Gabung Laporan Tim | **Pertahankan** |
| Teknisi: History (`laporan-all`) | **Ganti nama** jadi "Riwayat" |
| Mitra: semua | **Pertahankan**, terjemahkan "Account Settings" |
