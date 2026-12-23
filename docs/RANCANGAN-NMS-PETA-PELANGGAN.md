# Rancangan NMS — Peta Pelanggan PPPoE (OLT → PON → ODC → ODP)

> Status: disetujui owner 21 Des 2026. Saklar `NMS_PETA_PELANGGAN` (bawaan mati). Bagian dari modul NMS (docs/RANCANGAN-NMS.md).

## 1. Tujuan & keputusan owner

- Gangguan pelanggan PPPoE langsung terlihat di peta: pelanggan putus, satu ODP down, atau satu jalur (ODC/PON/OLT) down,
  termasuk ODP estafet (ODP diambil dari ODP lain), supaya teknisi tahu **titik mana yang perlu dicek**.
- **Status peta tanpa trafik.** Warna dan gangguan hanya dari status online/offline sesi PPPoE yang sudah dikumpulkan NMS Tahap 2 (`nms_pppoe`).
- Data OLT/PON/ODC/ODP disimpan di **web teknisi** (bukan Billing). Billing hanya punya isian teks `olt`/`pon`/`port`
  per layanan yang tidak dipakai dan tidak dikirim lewat API; data titik & pasangan pelanggan dikelola teknisi.
- Pemasangan pelanggan ke ODP: **centang** banyak pelanggan sekaligus lalu pilih ODP (tanpa impor CSV).
- **ODP down = 100%** pelanggan yang dipantau offline (minimal `NMS_ODP_MIN_PELANGGAN`, bawaan 2), bertahan
  `NMS_TITIK_PUTARAN` putaran (bawaan 2 ≈ 10 menit, anti-kedip). 1 atau lebih offline tapi belum semua = kuning ("1 dari 8 offline"), tanpa kejadian.
- Pelanggan **isolir / tidak dipantau di Billing** (`state = not_monitored`) dan yang belum pernah online (`never_online`)
  tidak dihitung, tampil abu-abu. Billing tak bisa dihubungi = memakai state terakhir yang tersimpan.
- Router PPPoE pelanggan down/terdampak atau SNMP-nya gagal putaran ini = pelanggan **tidak diketahui** (tidak dihitung offline).
- **Ping OLT:** titik OLT boleh diisi IP manajemen, di-ping tiap putaran dari server. OLT tidak menjawab = OLT akar gangguan,
  semua di bawahnya terdampak.
- Notifikasi Telegram NMS yang ada: jenis baru `olt_down`, `pon_down`, `odc_down`, `odp_down`, bisa dicentang per jenis
  (bawaan tidak ikut sampai dicentang). Isi: nama titik, "cek di sini", jumlah pelanggan offline, ODP terdampak, link Google Maps bila koordinat ada.
  Pelanggan tunggal offline tidak dikirim.
- Peta **simulasi** bergaya peta jaringan NMS (SVG, zoom/geser, node digeser & disimpan, grup diciutkan, Detail/Sederhana, popup kursor).
  Mode lihat: arahkan = detail, **klik titik / pelanggan = kunci detail** (pelanggan: tombol ke halaman PPPoE; lepas: ×, Esc, klik area kosong); ciutkan / buka cabang lewat tombol − / + di titik atau klik ganda.
  Detail ODP: daftar pelanggan (offline dulu) + tombol Lihat ke detail pelanggan di peta. Detail OLT/PON/ODC: jumlah & daftar ODP, jumlah pelanggan.
  Detail pelanggan (22 Des 2026): unduh/unggah, ping, loss putaran terakhir, paket; saat dikunci juga grafik trafik 1 jam & pemakaian hari ini
  (`GET /nms/pppoe/{pppoe}/ringkas`, dari data tersimpan, tanpa SNMP).
- **Warna line**: bawaan menurut jenis induk (OLT ungu, PON biru, ODC toska, ODP kuning), bisa diganti per line (`warna`). Gangguan selalu merah / oranye.
  **Warna patokan** bersama (nama + warna, maks 40) di `pengaturan.nms_warna_kabel`: `POST` / `DELETE /nms/titik/warna-patokan` (`nms.pelanggan.kelola`, audit `nms.titik.patokan-warna`); menghapus patokan tidak mengubah line yang memakainya.
  Line yang bersilangan digambar melompati (busur).
- **Kabel numpang lewat box** (`lewat_id` = box **terakhir**; box sebelumnya dirunut otomatis oleh `Titik::rantaiLewat`, jumlah box tidak dibatasi, mis. kabel multi core ODC → ODP-1 → ODP-2 → ODP-3; di peta digambar sebagai **satu kabel berpita warna**, satu warna per ODP, berhenti di ODP-nya; warna bawaan pelangi, bisa diganti per jalur = `warna` titik itu): ODC → box ODP-1 → ODP-2, dengan induk ODP-2 tetap ODC. Hanya rute di peta & teks "lewat box …" di notifikasi;
  ODP-1 down **tidak** membuat ODP-2 terdampak. Berbeda dengan estafet (`induk_id` = ODP-1).
- Angka **Offline** di atas peta bisa diklik (mode lihat): daftar semua pelanggan offline per ODP di panel / popup, tombol Lihat ke pelanggannya di peta.
- Port ODP terisi sesuai `kapasitas` = label PENUH di peta, melebihi = LEBIH.
  Tiap titik punya koordinat (lat, long) + alamat/patokan, tombol buka Google Maps.

## 2. Pendekatan yang dipertimbangkan

| Pendekatan | Untung | Rugi | Keputusan |
|---|---|---|---|
| Data titik di Billing, NMS menarik via API baru | Satu database pelanggan | Butuh ubah Billing (proyek lain), peta bergantung Billing tiap 5 menit | Tidak |
| **Data titik di NMS teknisi** | Peta, kejadian, Telegram, status sesi sudah di sini; teknisi lapangan yang tahu ODP | Data pelanggan di dua tempat (pasangan memakai username PPPoE) | **Dipilih** |
| Peta GIS (Leaflet/OSM) sekarang | Lokasi nyata | Koordinat belum ada | Ditunda; koordinat sudah disimpan untuk upgrade |

## 3. Data (migrasi `2027_01_12_100009`, aditif)

- `nms_titik`: `jenis` (olt/pon/odc/odp), `nama`, `induk_id` (titik hulu: kabel dari induk; ODP boleh berinduk ODP = estafet),
  `lewat_id`, `warna` (migrasi `2027_01_12_100012`), `ip` (OLT), `kapasitas` (port ODP), `lat`, `lng`, `alamat`, `keterangan`, `x`, `y` (posisi peta), `aktif`,
  hasil terakhir: `status`, `status_sejak`, `padam_putaran`, `jml_pantau`, `jml_offline`, `jml_tak_tahu`, `ping_ok`, `ping_ms`, `ping_at`.
- `nms_titik_pelanggan`: `username` (unik), `titik_id` (ODP), `port` (opsional), `billing_state` (state terakhir dari Billing).
- `nms_kejadian.titik_id` (nullable).

## 4. Aturan analisis (`App\Nms\AnalisisTitik`, jalan setelah `Analisis` tiap putaran)

1. Status pelanggan: `online` (sesi terlihat di salah satu router), `offline`, `abaikan` (isolir / never_online / tak pernah terlihat di NMS),
   `tak_tahu` (router sesi terakhirnya down/terdampak/SNMP gagal).
2. Per titik dihitung isi **subtree**: dipantau (online + offline), offline, tak tahu.
   **Padam** = dipantau ≥ `min_pelanggan` dan semua dipantau offline. `padam_putaran` naik tiap putaran padam, nol bila tidak.
   Padam efektif bila `padam_putaran ≥ NMS_TITIK_PUTARAN`.
3. **Akar** dicari dari atas: titik padam efektif yang induknya bukan akar/terdampak dan **bercabang**
   (punya pelanggan langsung, atau ≥ 2 anak yang berisi pelanggan). Titik padam yang tidak bercabang (mis. ODC dengan satu ODP)
   menurunkan akar ke satu-satunya anak berisi pelanggan. Semua titik di bawah akar = `terdampak`.
4. OLT dengan IP yang gagal di-ping = akar (`down`), seluruh subtree `terdampak`.
5. Status titik: `down` (akar), `terdampak`, `sebagian` (ada offline, belum padam), `up`, `kosong` (tanpa pelanggan dipantau), `unknown` (semua tak tahu).
6. Kejadian `{jenis}_down` dibuka untuk tiap akar (`titik_id`), keterangan: "x/y pelanggan offline · n ODP terdampak (…) · cek kabel dari <induk>".
   Ditutup saat pulih. `PencatatKejadian` mengenali `titik_id` supaya `Analisis` router tidak menutup kejadian titik.

## 5. Halaman & izin

| Halaman | Route | Izin |
|---|---|---|
| Peta pelanggan + data JSON | `GET /nms/peta-pelanggan`, `/nms/peta-pelanggan/data` | `nms.pelanggan.lihat` atau `nms.pelanggan.kelola` |
| Kelola titik (tambah/ubah/hapus, pasang/lepas pelanggan centang, simpan posisi) | `/nms/titik*` | `nms.pelanggan.kelola` (audit `nms.titik.*`) |
| **Mode edit** di peta (mati saat halaman dibuka; titik terkunci di luar mode ini): klik titik = form di panel (ODP: cari pelanggan lalu pasang / pindah / lepas), geser titik / judul kotak = pindah satu blok (OLT, PON, ODC, ODP bercabang), Pasang line = seret induk → cabang, klik line = lepas, Tambah titik = klik titik (cabang) atau tempat kosong (di dalam kotak: induk = kotak terdalam) dengan usul nama bernomor lanjut, Urungkan / Ctrl+Z (30 langkah, hilang saat halaman ditutup) | `GET /nms/titik/pelanggan?cari=` (maks 30), `POST /nms/titik/pelanggan` + `/lepas` (JSON), `POST /nms/titik` (JSON, `x`/`y`), `DELETE /nms/titik/{titik}` (urungkan tambah), `PUT /nms/titik/{titik}/induk` (line, `lewat_id` opsional), `PUT /nms/titik/{titik}/warna`, `PUT /nms/titik/{titik}` (JSON), `POST /nms/titik/posisi` | `nms.pelanggan.kelola` (audit `nms.titik.induk`, `nms.titik.warna`, `nms.titik.ubah`). Line = `induk_id`, jadi ikut menentukan akar gangguan mulai putaran berikutnya |
| **Edit bersama** (tanpa WebSocket): browser bertanya tiap 2,5 dtk (edit) / 5 dtk (lihat); data peta diambil ulang hanya bila `versi` berganti; nama & titik yang dibuka editor lain tampil di peta. Simpan antre lewat `KunciTitikNms`; `rev` (isi titik) / `dari` (induk, ODP, posisi asal) tidak cocok = 409, tidak menimpa. Buka/tutup blok, zoom, tampilan = milik tiap user | `POST /nms/peta-pelanggan/live` (`App\Nms\EditorPeta`, cache) | semua yang bisa melihat peta; tercatat sebagai editor hanya bila `nms.pelanggan.kelola` |
| **Cari di peta** (pelanggan, titik, alamat; di browser dari data peta) dan **Rapikan** (mode edit: semua = posisi dikosongkan sehingga tata letak otomatis dipakai lagi; per blok = induk tetap di tempat, cabang disusun ulang; bisa diurungkan) | `POST /nms/titik/posisi` dengan `x`/`y` null | cari: semua yang bisa melihat peta; rapikan: `nms.pelanggan.kelola` |
| Keterangan titik berformat (Markdown sederhana: `**tebal**`, `*miring*`, `++garis bawah++`, daftar `1.` / `-`, Enter = baris baru; toolbar + Ctrl+B/I/U) | form Kelola, tampil di tabel & panel peta | kolom TEXT (migrasi `2027_01_12_100011`), maks 5000; HTML aman lewat `Titik::formatKeterangan` (HTML mentah di-escape, link tak aman ditolak, tag di luar daftar putih dibuang) |

## 6. Upgrade mendatang

- **Peta GIS**: Leaflet + OpenStreetMap memakai `lat`/`lng` titik yang sudah tersimpan, garis kabel dari `induk_id`.
- **Status ONU dari OLT (SNMP)**: membedakan *dying gasp* (listrik pelanggan/area padam) dari *LOS* (kabel putus) dan membaca redaman.
  Tanpa ini, listrik padam satu area terbaca sama dengan ODP down. Bergantung merek OLT (MIB berbeda).
- Isian ODP & port di Work Order pemasangan teknisi.

## 7. Kode & deploy

| Bagian | File |
|---|---|
| Migrasi | `database/migrations/2027_01_12_100009_create_nms_titik.php`, `…100012_add_warna_dan_lewat_nms_titik.php` |
| Model | `app/Nms/Models/Titik.php`, `TitikPelanggan.php` |
| Analisis (dipanggil `Pengumpul` setelah `Analisis`) | `app/Nms/AnalisisTitik.php`; `PencatatKejadian` melewati kejadian ber-`titik_id` |
| State Billing | `BillingNms::petaPppoe()` menambah `state` (endpoint lama `network/monitoring/clients`, tanpa ubah Billing) |
| Halaman | `Nms\PetaPelangganController` (`nms/peta_pelanggan.blade.php`), `Nms\TitikController` (`nms/titik.blade.php`); toolbar keterangan bersama di `nms/partials/format_keterangan` + `alat_format` |
| Notifikasi | jenis `olt_down`/`pon_down`/`odc_down`/`odp_down` di `Kejadian::JENIS`; `NotifikasiNms` menambah link lokasi |
| Tes | `tests/Feature/NmsPelangganPetaTest.php` |

Deploy: `git pull`, `php artisan migrate --force`, isi `.env` `NMS_PETA_PELANGGAN=true` (PPPoE NMS harus aktif),
`php artisan config:cache`, `route:cache`, `view:clear`. Lalu NMS → **Kelola ODP & pelanggan**: tambah OLT (IP opsional), PON, ODC, ODP
(+ koordinat), centang pelanggan → pilih ODP. Untuk notifikasi, centang jenis OLT/PON/ODC/ODP down di Kelola → Notifikasi Telegram.
