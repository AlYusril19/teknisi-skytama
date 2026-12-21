# Rancangan Modul NMS (Monitoring Jaringan)

> Status: **Tahap 1 dibuat** (Des 2026), saklar `NMS_AKTIF` bawaan mati. Tahap 1b, 2, dan 3 belum dibuat.
> Peta kode ringkas ada di DOKUMENTASI §11.5.

## 1. Latar & keputusan owner (19–20 Des 2026)

- Billing memakai user MikroTik **dengan hak write** (isolir / terminate lewat `network/actions`). Satu akun dipakai Billing untuk baca dan tulis.
  Monitoring tidak butuh hak tulis. Karena itu web teknisi memakai **kredensial sendiri yang hanya baca**:
  community SNMP read-only (atau SNMPv3), disimpan di `.env` teknisi. Web teknisi tidak menyimpan password router.
- Monitoring router ditempatkan di **web teknisi**, sebagai modul terpisah (`app/Nms`, tabel `nms_*`, layout sendiri), bukan di Billing.
  Billing tetap fokus ke tagihan, isolir, dan status PPPoE pelanggan. Bila kebutuhan nanti membesar
  (ratusan perangkat, banyak merek, topologi rumit), modul ini bisa diganti NMS siap pakai (LibreNMS / Zabbix) di server terpisah.
- Pemantauan status online/offline **PPPoE pelanggan tetap di Billing** (menu Gangguan, DOKUMENTASI §11). NMS asli tidak cocok untuk ribuan sesi PPPoE dinamis.
- Skala saat ini: 7 router core (diisi manual, belum ada di Billing), 4 router distribusi (PPPoE < 500 pelanggan),
  topologi **ring**, tiap router punya ISP utama + backup (ada yang ≥ 3 ISP). RouterOS v7, yang paling lama 6.49.18 (keduanya mendukung SNMP v2c/v3 dan counter 64-bit).
- Interval 5 menit. Ping dari server Linux (bukan lewat API MikroTik: lambat, berurutan, perlu password, dan memenuhi log router).

## 2. Tahapan

| Tahap | Saklar | Isi | Status |
|---|---|---|---|
| 1 | `NMS_AKTIF` | Router core & distribusi, ISP per router, acuan internet: ping, SNMP (trafik, CPU, memori, uptime, status interface), grafik MRTG 1 jam/1 hari/1 minggu/1 bulan, riwayat down/up, peta jaringan, analisis ring & akar masalah, deteksi failover ISP | **Dibuat** |
| 1b | `NMS_PROBE_MIKROTIK` | Uji internet per ISP lewat API MikroTik user read-only (policy `read,api,test`): router induk menjalankan `/ping` ke `NMS_UJI_TARGET` (8.8.8.8) lewat routing-table / interface / src-address ISP. Gateway menjawab tapi internet gagal = ISP down | **Dibuat** |
| – | Notifikasi Telegram | Saklar aktif/nonaktif, chat tujuan, jenis kejadian, tunda anti-kedip & kabar pulih diatur di halaman Kelola. Dikirim langsung lewat Bot API (`NMS_TELEGRAM_BOT_TOKEN`) | **Dibuat** |
| 2 | `NMS_PPPOE_AKTIF` | Bandwidth per pelanggan PPPoE dari interface dinamis `<pppoe-user>` yang sudah terbaca di walk SNMP router (tanpa permintaan SNMP tambahan), dicocokkan lewat nama user (bukan ifIndex, karena berubah tiap reconnect). Nama, kode, paket & IP pelanggan dari Billing lewat **Klien API read-only** khusus (`NMS_BILLING_API_KEY`). Kuota harian/bulanan, pemakai terbesar, grafik 1 jam–1 bulan, grafik live saat detail dibuka (1 GET SNMP / 3 detik, berhenti sendiri 5 menit) | **Dibuat** |
| 3 | `NMS_PING_PELANGGAN` | Ping & loss per IP PPPoE yang online (paralel 50, maks 1000 IP per putaran). Hanya indikator kualitas `baik` / `buruk` / `tidak membalas`, **bukan** penentu down (banyak CPE memblokir ICMP) | **Dibuat** |
| Peta pelanggan | `NMS_PETA_PELANGGAN` | Pelanggan PPPoE per OLT → PON → ODC → ODP (ODP estafet), titik & pasangan diisi di web teknisi (bukan Billing). ODP down = 100% pelanggan dipantau offline (isolir/never_online & router tak terbaca tidak dihitung) bertahan 2 putaran; akar jalur (ODC/PON/OLT) + "cek di sini"; ping OLT; kejadian `olt/pon/odc/odp_down` + Telegram. Rancangan: `docs/RANCANGAN-NMS-PETA-PELANGGAN.md` | **Dibuat** |
| Lain | — | Notifikasi Telegram NMS ke operator piket, saran link otomatis dari neighbor MikroTik (`/ip neighbor`), probe OLT/switch | Belum |

Perkiraan beban tahap 2+3 (500 PPPoE, 5 menit): bulkwalk ±0,5–1 detik per router, ping 500 IP paralel ±30 detik, ±300 ribu sampel/hari (disimpan mentah 2 hari).

## 3. Struktur kode (mudah ditambah)

| Bagian | File |
|---|---|
| Config & saklar | `config/nms.php` (`NMS_*` di `.env`) |
| Model | `app/Nms/Models/{Perangkat, InterfaceNms, Tautan, Kejadian}` |
| Probe (satu jenis sensor = satu kelas) | `app/Nms/Probe/Probe.php` (kontrak), `ProbePing`, `ProbeSnmp`; didaftarkan di `config('nms.probe')` |
| Driver (diganti palsu di tes) | `PengujiPing` → `PingSistem` (binary `ping`, `Process::pool`), `PengujiSnmp` → `SnmpExt` (ekstensi php-snmp, GET/WALK saja); binding di `AppServiceProvider` |
| Satu putaran | `app/Nms/Pengumpul.php` → semua probe → `Analisis` → `PencatatKejadian` |
| Rollup | `app/Nms/Rangkuman.php` |
| Grafik | `app/Nms/Grafik.php` |
| Perintah | `nms:kumpulkan` (tiap 5 menit, `withoutOverlapping`, `runInBackground`), `nms:rangkum` (tiap jam menit 7) |
| Halaman | `NmsController` (lihat), `KelolaNmsController` (kelola), `PppoeController` (Tahap 2/3); view `resources/views/nms/*` dengan layout gelap sendiri `nms.layout` |
| Uji internet ISP (Tahap 1b) | `ProbeMikrotik` → `PengujiMikrotik` → `RouterOsApi` (klien API RouterOS minimal, login cara baru ≥ 6.43, hanya `/ping`); hasil di `Putaran::$internetIsp` untuk `Analisis` |
| Grup / room peta | Kolom `nms_perangkat.grup` (migrasi `2027_01_12_100003`, nullable). Peta menggambar kotak per grup (anggota = router dgn grup sama + ISP miliknya); klik judul = ciutkan jadi satu node (status terburuk, link sejajar digabung, link dalam grup disembunyikan); status ciut disimpan per browser (`localStorage nms-peta-ciut`); geser judul/node grup memindahkan semua anggota |
| Comment interface | `ifAlias` (comment interface MikroTik) sudah dibaca SNMP ke `nms_interface.alias`; tampil di pilihan interface form link (label datalist), tabel link, tooltip garis peta (`tautan[].port`). Form link mengisi otomatis interface yang comment-nya menyebut nama router seberang |
| Jalur VLAN & ISP masuk lewat | Migrasi `2027_01_12_100006` (aditif, nullable): `nms_interface.vlan_id` + `induk_if`, `nms_perangkat.lewat_id`. `ProbeMikrotik::bacaVlan`: router ujung link dibaca `/interface/vlan/print` (hanya baca, `PengujiMikrotik::vlan`), paling sering tiap `nms.mikrotik.vlan_menit` (60) per router; saklar `NMS_MIKROTIK_VLAN` (default true, hanya jalan bila `NMS_PROBE_MIKROTIK` aktif). `peta/data` per link: `vlan[]` = VLAN yang induknya interface link di ujung A/B (atau interface link itu sendiri bila VLAN), digabung per vlan-id + ISP yang WAN-nya VLAN itu; `isp_lewat[]`. ISP: isian **Kabel masuk lewat** (`lewat_id`, router lain dari induk) = node ISP digambar menempel ke perangkat itu (mis. CRS), trafik & uji internet tetap dari router induk; perangkat lewat down/terdampak = ISP **terdampak** (akar = perangkat itu). Mode live ikut membaca VLAN anak interface link |
| Mode live peta | Saklar `NMS_PETA_LIVE` (default false). Pilihan di peta: Live mati / 5 / 10 / 30 / 60 detik (bawaan 10, disimpan per browser). `GET /nms/peta/live` (`izin:nms.lihat,nms.kelola`) → `App\Nms\LivePeta`: SNMP GET (`PengujiSnmp::counterBanyak`, tanpa walk, timeout `NMS_PETA_LIVE_TIMEOUT_MS` 800 ms, tanpa retry) counter interface ujung link + WAN ISP, bps = selisih counter terhadap pembacaan sebelumnya (cache). Satu pembacaan per 4 detik dibagi semua penonton (cache + lock), batas per user 3 detik (429). Router down/terdampak/tanpa SNMP dilewati; nama interface harus sama dengan ifIndex (bergeser = diabaikan). Hanya trafik yang live (label, %, titik bergerak, panel, kartu ringkasan); status & ping tetap putaran 5 menit; tidak disimpan ke DB. Berhenti sendiri saat tab tak dilihat atau 15 menit tanpa aktivitas |
| Trafik link dari VLAN master | Migrasi `2027_01_12_100008` (aditif, nullable): `nms_tautan.trafik_perangkat_id` + `trafik_if`. Untuk link yang port ujungnya ikut membawa VLAN lain (mis. CRS → switch Ruijie → CRS), angka & arah trafik di peta (label, animasi, grafik mini, mode live) diambil dari interface itu, mis. VLAN di router core. Keluar = menuju ujung seberang (bila diukur di ujung B, arah dibalik). Status kabel tetap dari `a_if`/`b_if`. Form Kelola → Link "Trafik diukur di" (router core/distribusi) + "Interface trafik"; perangkat dihapus = kembali ke port ujung. Kosong = perilaku lama |
| Dashboard & menu NMS | Ringkasan (`App\Nms\Dasbor`, tanpa migrasi): status besar normal/perlu perhatian/gangguan beserta alasannya, hitung mundur ke putaran berikutnya, kartu angka (router, ISP, link, internet, PPPoE, mitra, ODP, kejadian), grafik trafik internet 24 jam (jumlah interface WAN semua ISP dari `nms_sampel`), kartu per router (latensi/loss/uptime, CPU & memori, garis latensi 6 jam, ISP), kejadian berlangsung & pulih 24 jam, PPPoE per router & trafik tertinggi, mitra/ODP bermasalah (bagian tampil hanya bila saklarnya aktif). Menu samping dikelompokkan Pantau / Pelanggan / Pengaturan, lencana angka (router bermasalah, kejadian berlangsung, PPPoE online, mitra down; cache 20 dtk), bisa diciutkan (disimpan di browser). Halaman "langsung" di `nms/layout`: `form[data-langsung]` dikirim otomatis (ketik ±0,4 dtk, pilihan langsung) tanpa tombol Terapkan, `data-segar` = muat ulang berkala (Ringkasan 20 dtk; PPPoE, mitra, riwayat 60 dtk); hanya elemen `[data-hasil]` yang diganti, nilai `[data-kunci]` yang berubah disorot |
| Ubah link | Tombol ✎ di tabel link Kelola mengisi form link di atasnya dan menyimpan dengan `PUT /nms/kelola/tautan/{id}` (semua kolom: router & interface kedua ujung, kapasitas, jenis, label, ping). Ganti router/interface = status link jadi `unknown`, hasil ping & kejadian terbuka link itu ditutup, diukur ulang putaran berikutnya. Kiriman tanpa `a_perangkat_id` (form ping di tabel) tetap hanya mengubah ping. Audit `nms.tautan.ubah` |
| Ping antar-link | `ProbeMikrotik` (satu koneksi API per router, sekalian uji ISP): router ujung A `/ping` IP ujung B (`nms_tautan.ping_ip`, kosong = IP perangkat B) keluar lewat `interface=a_if` bila diisi, supaya tidak lolos lewat jalur ring lain / VPN cadangan. `nms_tautan.ping_if` (migrasi `2027_01_12_100007`, opsional) menggantikan interface keluar ping saja, untuk CRS/switch yang port-nya anggota bridge (isi `bridge`/VLAN); status kabel tetap dari `a_if`. Tidak ada ping ulang tanpa interface. A bukan router (server) → B yang mengukur ke IP A. Hasil `nms_tautan.ping_ok/ms/loss/at/error` (migrasi `2027_01_12_100004`), sampel sensor `link` (perangkat = router sumber, interface_id = id link), `Putaran::$linkPing`. Analisis: ping gagal sementara kedua ujung menjawab server = link `down` (kejadian "ping antar router gagal"). Ujung seberang tak menjawab server = dilewati. Saklar `NMS_PING_LINK` (default true, hanya jalan bila `NMS_PROBE_MIKROTIK` aktif) + per link `ping_aktif`. Tampil: label & warna garis peta (kuning bila melewati ambang latensi/loss perangkat), kolom tabel Kelola (ubah IP/aktif: `PUT /nms/kelola/tautan/{id}`), grafik di halaman router |
| Kredensial | `App\Nms\KredensialNms`: key Billing, token bot Telegram, user & password API MikroTik bisa diisi di Kelola (tabel `pengaturan`, kunci `nms_kred_*`, rahasia dienkripsi APP_KEY). Nilai web dipakai lebih dulu, kosong = `.env` |
| Notifikasi | `App\Nms\NotifikasiNms` (dipanggil `Pengumpul` di akhir putaran; pengaturan di tabel `pengaturan` kunci `nms_notif_*`) |
| PPPoE (Tahap 2/3) | `ProbePppoe` (memakai `Putaran::$dinamis` hasil `ProbeSnmp`), `ProbePingPelanggan`, `App\Nms\BillingNms` (Klien API read-only), model `Pppoe` |
| Mitra dedicated | `ProbeMitra` (setelah SNMP): daftar `BillingNms::daftarDedicated()` (`GET network/monitoring/clients?state=all&type=dedicated`, endpoint lama, tanpa ubah Billing). VLAN otomatis = interface router yang subnetnya memuat IP mitra, prefix terpanjang (`SnmpExt` membaca IP-MIB `ipAddrTable` hanya saat `NMS_MITRA_AKTIF`, diteruskan lewat `Putaran::$ipInterface`); bisa dipilih manual (`PUT /nms/mitra/{id}/vlan`, `vlan_manual`). Bandwidth = selisih counter interface VLAN (`Putaran::$byteInterface`; keluar router = unduh mitra). Ping IP mitra dari server (`NMS_MITRA_PING`). Status: router tak menjawab = `unknown`; VLAN down atau IP tak membalas = `down` → kejadian `mitra_down` (`nms_kejadian.mitra_id`, ikut notifikasi Telegram); latensi/loss di atas `NMS_MITRA_AMBANG_*` = `peringatan`. Mitra yang hilang dari Billing ditandai `di_billing=false` (tidak dipantau, data tetap) |

**Menambah probe baru** (misalnya `ProbeMikrotikApi`, `ProbePppoe`): buat kelas yang mengimplementasikan `App\Nms\Probe\Probe`,
simpan hasilnya ke tabel sendiri atau `nms_sampel` dengan nilai `sensor` baru (maks 10 karakter), lalu daftarkan di `config/nms.php`.
Probe menerima `Putaran` (waktu sampel, `waktuHabis()`, hasil probe sebelumnya, misalnya `pingOk`).
**Menambah halaman NMS**: route di grup `nms.` (`routes/web.php`) dan item menu di `resources/views/nms/layout.blade.php`.

## 4. Aturan analisis (`App\Nms\Analisis`)

- **Router (simpul):** ping berhasil = `up`, atau `peringatan` bila latensi > `NMS_AMBANG_LATENSI_MS` atau loss ≥ `NMS_AMBANG_LOSS` (dan < 100%).
  Ping gagal = `down`, kecuali router punya link di peta dan **tidak satu pun tetangganya hidup**, maka `terdampak` (tak terjangkau akibat router lain).
  Keterangan kejadian menyebut router `down` terdekat sebagai akar. Di ring, satu link putus tidak membuat router lain terdampak.
- **Server NMS** (jenis `server`, tanpa IP) selalu `up`: titik awal jalur. Hubungkan dengan link ke router tempat server tersambung.
- **Link:** `down` bila salah satu ujung `down`/`terdampak` atau interface-nya (bila diisi) berstatus down di SNMP; `up` bila kedua ujung hidup.
  Ada link putus sementara tidak ada router down/terdampak = **ring terbuka** (peringatan kuning: redundansi hilang).
- **ISP:** ping gateway ISP dan status interface WAN (`if_wan`) di router induk. Router induk down/terdampak → ISP `terdampak`.
  **Failover:** router dengan ≥ 2 ISP, ISP utama (urutan terkecil) down atau trafiknya ≤ `NMS_AMBANG_TRAFIK_ISP_KBPS`, sementara ISP lain hidup dan membawa trafik → kejadian `failover`.
  Catatan: ping gateway + interface membuktikan link ke ISP hidup, belum membuktikan internet lewat ISP itu keluar (lihat Tahap 1b).
- **Internet:** putus bila semua perangkat jenis `acuan` (IP publik) gagal di-ping. Ping dari server mengikuti jalur default.
- **Kejadian** (`nms_kejadian`): dibuka saat kondisi muncul, ditutup (`selesai`) saat hilang. Jenis: `down`, `terdampak`, `peringatan`, `tautan_putus`, `isp_down`, `failover`, `internet_putus`.
  Hanya kejadian milik perangkat/link yang diperiksa putaran itu yang bisa ditutup.

## 5. Data & rollup

| Tabel | Isi |
|---|---|
| `nms_perangkat` | Perangkat + status & nilai terakhir; `snmp_community` terenkripsi (`encrypted` cast), disembunyikan dari JSON |
| `nms_interface` | Interface hasil SNMP (nama, alias, kecepatan, oper status, counter terakhir, bps terakhir) |
| `nms_tautan` | Link peta (ujung A/B + interface opsional, kapasitas, jenis ring/uplink) |
| `nms_sampel` | Sampel mentah 5 menit: `ping` (latensi, loss), `if` (in bps, out bps), `sistem` (CPU %, memori %) |
| `nms_rollup` | `jam` (rata-rata & maks per jam) dan `hari` (dari rollup jam, rata-rata berbobot jumlah sampel) |
| `nms_kejadian` | Riwayat down/up; `notif_buka_at` / `notif_tutup_at` = pesan Telegram gangguan / pulih sudah dikirim (atau dilewati) |
| `nms_perangkat` (Tahap 1b) | `uji_lewat` + `uji_nilai` (jalur uji ISP), `internet_ok/ms/loss/at/error` (hasil uji terakhir); sampel sensor `inet` di `nms_sampel` |
| `nms_pppoe` | Sesi PPPoE per router + username: online, counter & bps terakhir (unduh = keluar dari router), data Billing (kode, nama, paket, IP), ping & kualitas terakhir |
| `nms_pppoe_sampel` | Sampel 5 menit per sesi: unduh/unggah bps, byte unduh/unggah (untuk kuota), ping & loss. Simpan 48 jam |
| `nms_pppoe_rollup` | `jam` (35 hari) & `hari` (400 hari): rata-rata & puncak bps, total byte, rata-rata ping/loss. Kuota bulan = rollup hari bulan ini + sampel hari ini |
| `nms_mitra`, `nms_mitra_sampel`, `nms_mitra_rollup` | Mitra dedicated (migrasi `2027_01_12_100005`): data Billing per `layanan_id`, VLAN (router, interface, subnet, manual), status & nilai terakhir. Sampel & rollup sama bentuknya dengan PPPoE (`Rangkuman`/`Grafik`/`Kuota` dipakai bersama), lama simpan ikut `nms.pppoe` |

- bps = selisih counter 64-bit × 8 / detik. Counter turun (reboot / interface dibuat ulang) atau jeda > 3 putaran = sampel dilewati, bukan lonjakan palsu.
- Simpan: mentah 48 jam (`NMS_SIMPAN_MENTAH_JAM`), rollup jam 35 hari, rollup hari 400 hari. Grafik 1 jam & 1 hari dari mentah, 1 minggu & 1 bulan dari rollup jam (garis rata-rata + puncak, seperti MRTG).
- Interface dinamis MikroTik (nama diawali `<`, misalnya `<pppoe-budi>`, `<l2tp-…>`) **tidak** disimpan di `nms_interface`; diteruskan ke `ProbePppoe` lewat `Putaran::$dinamis`.
- Batas kerja: maksimal `NMS_MAKS_PERANGKAT` (200) perangkat dan `NMS_BATAS_DETIK` (150 detik) per putaran; SNMP router berikutnya dilewati bila waktu habis. SNMP tidak dicoba ke router yang gagal ping.

## 6. Halaman & izin

| Halaman | Route | Izin |
|---|---|---|
| Ringkasan (kartu status, tabel router + ISP, kejadian berlangsung, acuan internet) | `GET /nms` | `nms.lihat` atau `nms.kelola` |
| Peta jaringan (SVG, desain desktop): kartu router (ping, CPU & memori), titik bergerak per arah trafik (kecepatan mengikuti bps, bisa dimatikan per browser), label trafik + % pemakaian + ping antar router, nama port di ujung garis, beberapa link antar dua router yang sama digambar satu jalur (label `N jalur · M VLAN`, total trafik; bila ada link fisik non-VLAN, trafiknya yang dipakai), rincian tiap link & VLAN saat kursor diarahkan; kartu ringkasan di atas; panel kanan berisi detail node/link yang ditunjuk kursor (port & comment kedua ujung, arah trafik, grafik mini 1 jam) tanpa klik; scroll = zoom, geser area kosong = pindah, Pas layar; tombol **Tampilan: Detail / Sederhana** (disimpan per browser): Sederhana hanya menggambar router (bulatan C/D) & kabel, panel kanan disembunyikan, info router/link muncul sebagai popup di dekat kursor; warna status & pemakaian, garis putus-putus berkedip saat putus, node bisa digeser. `peta/data` menambah `ip, mem, uptime, sejak, riwayat_ping` (simpul) dan `if_a, if_b` (+`riwayat`), `nama_a/b`, `sejak` (link) | `GET /nms/peta`, `GET /nms/peta/data` | sama |
| Detail perangkat (grafik ping, CPU/memori, trafik per interface, ISP, riwayat) | `GET /nms/perangkat/{id}`, `GET /nms/grafik` | sama |
| Riwayat down/up | `GET /nms/riwayat` | sama |
| Pelanggan PPPoE (cari, filter router/status/kualitas buruk, urut trafik/kuota/ping) | `GET /nms/pppoe` | `nms.pelanggan.lihat` atau `nms.pelanggan.kelola` |
| Detail pelanggan (grafik bandwidth & ping, pemakaian harian 31 hari, grafik live) | `GET /nms/pppoe/{id}`, `/grafik`, `/live` (dibatasi 1×/2 detik per user) | sama |
| Mitra dedicated (status, VLAN, bandwidth, kuota, ping; filter bermasalah / VLAN belum diketahui) | `GET /nms/mitra` | `nms.lihat` atau `nms.kelola` |
| Detail mitra (grafik bandwidth VLAN & ping, harian 31 hari, riwayat down, live VLAN) | `GET /nms/mitra/{id}`, `/grafik`, `/live`; pilih VLAN manual `PUT /nms/mitra/{id}/vlan` (`nms.kelola`) | sama |
| Kredensial khusus baca (simpan terenkripsi, hapus = kembali ke `.env`) dan uji koneksi Billing / bot Telegram / API MikroTik (1×/10 detik per jenis) | `POST /nms/kredensial`, `POST /nms/kredensial/uji` | `nms.kelola` |
| Pengaturan notifikasi Telegram (aktif/nonaktif, chat, jenis, tunda, pulih), kirim pesan uji (1×/30 detik) | `POST /nms/notifikasi`, `POST /nms/notifikasi/uji` | `nms.kelola` |
| Kelola perangkat & link, simpan posisi peta, Periksa sekarang (dibatasi 1×/menit) | `/nms/kelola*`, `POST /nms/peta/posisi`, `POST /nms/periksa` | `nms.kelola` |

Prefix `/nms`, bukan `/admin/nms`, karena `/admin/{id}` sudah dipakai route resource lama.
Menu sidebar admin "Monitoring Jaringan (NMS)" (kelompok Operasional) hanya tampil bila `NMS_AKTIF=true` dan user punya izin.
Saklar mati: halaman menampilkan "Modul belum aktif", scheduler langsung selesai. Izin tidak otomatis diberikan ke role mana pun kecuali superadmin/owner (`*`).

## 7. Langkah deploy (Debian)

1. Paket server:
   ```
   sudo apt install iputils-ping php-snmp      # php-snmp sesuai versi PHP, mis. php8.2-snmp
   sudo systemctl restart php8.2-fpm            # sesuaikan versi
   php -m | grep -i snmp                        # pastikan terpasang untuk PHP CLI (dipakai scheduler)
   ```
   `ping` di Debian sudah memakai `cap_net_raw`, jadi user web/cron tidak perlu root.
2. Router MikroTik (per router; **community read-only, batasi ke IP server teknisi**):
   - RouterOS v7:
     ```
     /snmp community add name=<community-ro> addresses=<IP-server>/32 read-access=yes write-access=no
     /snmp set enabled=yes trap-generators=""
     ```
   - RouterOS v6.49:
     ```
     /snmp community add name=<community-ro> addresses=<IP-server>/32 read-access=yes write-access=no
     /snmp set enabled=yes
     ```
   - Jangan memakai community `public`. Pastikan firewall input router mengizinkan UDP 161 dari IP server dan ICMP.
   - SNMPv3 (opsional): `/snmp community add name=<user-v3> security=private authentication-protocol=SHA1 authentication-password=... encryption-protocol=AES encryption-password=... addresses=<IP-server>/32`, lalu isi `NMS_SNMP_VERSI=3` dan `NMS_SNMP_V3_*` di `.env`.
3. `.env` (lihat `.env.example`): `NMS_SNMP_COMMUNITY=<community-ro>`, lalu `NMS_AKTIF=true`.
   Tahap 2/3: di Billing buat **Klien API baru** khusus NMS (Sistem → Klien API) dengan izin hanya `network.monitoring.view`
   dan IP yang diizinkan = IP server teknisi, salin key ke `NMS_BILLING_API_KEY`, lalu `NMS_PPPOE_AKTIF=true` dan (opsional) `NMS_PING_PELANGGAN=true`.
   Router distribusi harus sudah terdaftar di Kelola dengan SNMP aktif.
   Tahap 1b (per router yang punya ISP): buat user API khusus baca, lalu isi `NMS_PROBE_MIKROTIK=true`, `NMS_MIKROTIK_USER`, `NMS_MIKROTIK_PASSWORD`:
   ```
   /user group add name=nms-baca policy=read,api,test
   /user add name=nms-ro group=nms-baca address=<IP-server>/32 password=<sandi-kuat>
   /ip service set api address=<IP-server>/32 disabled=no        # atau api-ssl (8729) + NMS_MIKROTIK_TLS=true
   ```
   Firewall input router harus mengizinkan TCP 8728 (atau 8729) dari IP server. Di Kelola, isi tiap ISP: **Uji internet lewat**
   `Routing table` (nama tabel routing ISP, v7; di v6 nama routing-mark), `Interface` (interface WAN ISP), atau `Src address` (IP WAN ISP bila policy routing memakai src-address).
   Key Billing, token bot, dan user/password API MikroTik boleh diisi di **Kelola → Kredensial** (terenkripsi, tidak perlu ubah `.env`), lalu tekan tombol **Uji koneksi** masing-masing.
   Notifikasi: buat bot di @BotFather (atau pakai bot yang ada), isi token di Kelola → Kredensial (atau `NMS_TELEGRAM_BOT_TOKEN`), masukkan bot ke grup NOC, lalu aktifkan di Kelola → Notifikasi Telegram dan tekan **Kirim pesan uji**.
4. `php artisan migrate --force` (tabel `nms_*`, aditif), `php artisan config:cache`, `php artisan route:cache`.
5. Pastikan cron `schedule:run` jalan. Uji manual: `php artisan nms:kumpulkan` dan `php artisan nms:rangkum`. Halaman **Status Server** punya grup "Monitoring jaringan (NMS)" (tampil bila `NMS_AKTIF=true`): ekstensi snmp di PHP web & CLI, binary ping, umur & lama putaran terakhir, SNMP router gagal, rollup `nms:rangkum`, kredensial tiap tahap (API MikroTik, Billing, token Telegram), dan ukuran data NMS. Panduan server ikut menambahkan paket `php-snmp` & `iputils-ping`.
6. Beri izin ke role yang perlu di menu Role. Sisi router: `nms.lihat` / `nms.kelola`. Sisi pelanggan PPPoE: `nms.pelanggan.lihat` / `nms.pelanggan.kelola`.
7. Di halaman Kelola: tambah **Server NMS** (tanpa IP), router core & distribusi (IP + SNMP), ISP per router (IP gateway, router induk, interface WAN, utama/backup, urutan),
   acuan internet (mis. 1.1.1.1, 8.8.8.8), lalu link ring/uplink beserta interface & kapasitas. Atur posisi di Peta.

## 8. Risiko & catatan

- Ping gagal karena firewall router memblokir ICMP dari server akan terbaca `down`. Pastikan ICMP diizinkan dari IP server.
- Interface WAN ISP diisi dengan **nama** interface (ifName). Bila interface di-rename di router, perbarui di halaman Kelola.
- Analisis "terdampak" bergantung pada kelengkapan link di peta. Router tanpa link dianggap `down` sendiri saat ping gagal.
- Uji internet per ISP (Tahap 1b) 3 paket × 0,5 detik per ISP, berurutan per router. 20 ISP ≈ 30–40 detik per putaran (masih di bawah `NMS_BATAS_DETIK`).
  Bila API router gagal (login ditolak, port tertutup), status ISP kembali memakai ping gateway + interface WAN saja; alasan tampil di halaman router.
- Notifikasi Telegram memakai bot sendiri, terpisah dari jalur Telegram lewat API Gudang (yang butuh token login, tidak ada di scheduler). Saat baru diaktifkan, kejadian lama tidak dikirim. Gagal kirim dicoba lagi di putaran berikutnya.
- PPPoE: byte 5 menit pertama setelah sesi tersambung ulang tidak terhitung (ifIndex baru, belum ada counter pembanding), jadi kuota sedikit lebih kecil dari sebenarnya.
- PPPoE offline di NMS = sesi tidak terlihat di walk SNMP terakhir. Status gangguan resmi tetap dari Billing (menu Gangguan pelanggan).
- Ping pelanggan "tidak membalas" sering karena modem memblokir ICMP dari WAN; tidak membuat kejadian down.
- Beban: walk ifXTable 4 router dengan < 500 sesi ≈ 2.500 OID per 5 menit; ping pelanggan 500 IP × 3 paket paralel 50 ≈ 30 detik.
- Tes: `tests/Feature/NmsTest.php` (probe palsu: izin, saklar, sampel & bps, counter reset, down/up, ring & terdampak, failover/internet, rollup, kelola, parse ping, PPPoE bandwidth/kuota/Billing read-only, live, ping kualitas pelanggan, uji internet ISP lewat API, protokol API RouterOS, notifikasi Telegram).
