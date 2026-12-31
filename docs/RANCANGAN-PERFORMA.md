# Rancangan: Performa Pengerjaan Teknisi

Disepakati owner 28 Des 2026. Menjawab: siapa menyelesaikan pekerjaan serupa lebih cepat, termasuk saat bekerja dalam tim, dan berapa lama tarik kabel.

## 1. Keputusan

- **Hanya analisis.** Tidak masuk KPI, gaji, notifikasi, atau portal teknisi. Teknisi tidak diberi tahu.
- Izin `performa.lihat` tidak dimiliki role bawaan mana pun; superadmin dan role ber-izin `*` (owner) otomatis bisa. Dicentang di Role & Akses.
- Tanpa tombol tarik kabel: kabel bersatuan meter **15 m ke atas** = tarik kabel (di data nyata hanya 10 laporan memakai fiber 1–14 m, 358 laporan 15 m ke atas).
- Helper dan magang ikut dinilai. Akun yang dulu dipakai bergantian ("Magang", sebelum tiap anak magang punya akun) tetap dihitung sebagai rekan, tetapi tidak dinilai.
- Pekerjaan mitra dan pelanggan sendiri dipisah; rentang bawaan 6 bulan.
- Kesimpulan hanya ditulis bila lolos uji akurasi 80%.

## 2. Data

Tanpa tabel dan migrasi baru. Sumber: laporan `selesai`, rekan, jam per orang, tunda, dan WO asalnya. Nama, kategori, dan satuan barang dari Gudang (`BarangPerforma`, disimpan di cache; barang arsip diambil satu per satu lewat `GET /api/get-barang/{id}`, 15 per halaman).

- Kabel = satuan meter, atau tanpa kategori tetapi namanya kabel. Patchcord, kabel ties, klem, dan sejenisnya dikecualikan walau berkategori Kabel.
- Barang di laporan cocok dengan transaksi Gudang (683 dari 686 baris kabel), jadi dipakai sebagai panjang terpasang.
- Tidak dihitung: lama di bawah 3 menit atau di atas 12 jam, WO yang ditutup otomatis. Project dan kabel 1.000 m ke atas dipisah karena sering dilanjutkan beberapa hari.
- Bobot: jam dari WO 1,0; jam diketik 0,8; Mulai ditekan lebih dari 500 m dari lokasi 0,5.

## 3. Hitungan (`ModelPerforma`)

`log(menit) = pengaruh pekerjaan + Σ porsi orang × pengaruh orang`, regresi dengan penyusutan (ridge).

- Pengaruh pekerjaan: jenis, mitra, panjang kabel, kabel lama yang dibongkar, barang, kata kunci keterangan, jumlah orang, malam, desa, jenis WO, tahun.
- T1+H1 dan T2+H1 terpisah karena rekannya bergantian. Orang dengan data sedikit ditarik ke rata-rata. Yang hampir selalu berpasangan (90%) ditandai "performa pasangan".
- Keyakinan dihitung dari ragam hasil regresi.
- **Uji akurasi** di setiap filter: laporan dibelah dua secara acak 12 kali; kesimpulan dari separuh pertama dicocokkan dengan separuh kedua. Batas keyakinan dinaikkan (80, 85, 90, 95, 99%) sampai kecocokannya minimal 80% dari sedikitnya 10 pengujian. Tidak ada yang lolos = "Belum layak disimpulkan", tidak ada yang ditandai cepat atau lama.
- Tarik kabel = selisih dengan nilai tengah pekerjaan sejenis tanpa tarik kabel.

## 4. Hasil uji dengan backup production (5 Des 2026, 2.380 laporan)

| Filter | Laporan | Batas | Cocok |
|---|---|---|---|
| 6 bulan, sendiri (bawaan) | 426 | 85% | 81% |
| 12 bulan, sendiri | 919 | 80% | 82% |
| Semua data, HTB | 244 | 80% | 89% |
| 12 bulan, tarik kabel | 238 | 80% | 90% |
| Semua data, mitra | 377 | - | 29%, tidak disimpulkan |

**Batasan yang diketahui:** pembandingnya juga data yang berisik; data lama menebak data baru belum terbukti (orang berganti, pasangan yang bisa diuji sedikit); kebiasaan mengisi jam bisa terbaca sebagai performa; lama satu pekerjaan tidak bisa ditebak (34% meleset kurang dari 30%).

## 5. Berkas

`App\Services\Performa\{PerformaTeknisi, ModelPerforma, BarangPerforma, DisiplinTeknisi}`, `PerformaTeknisiController`, view `admin/performa/*`, route `performa.*`. Pengaturan `performa_*` di tabel `pengaturan` (diubah dari halamannya, dicatat di audit log). Hasil disimpan di cache sampai laporan, WO, user, atau pengaturan berubah. Tes: `PerformaTeknisiTest`.

Deploy: tidak ada migrasi. Setelah deploy, centang izinnya di Role & Akses. Halaman yang pertama dibuka bisa perlu beberapa detik, dan barang arsip terbaca bertahap.

## 6. Disiplin kerja (`DisiplinTeknisi`)

Diminta owner 28 Des 2026. Berdiri di samping kecepatan, tidak digabung jadi satu angka: orang bisa cepat tetapi tidak disiplin.

- **Sumber:** absensi lewat `HitungKpiAbsen` (toleransi telat dan izin sama dengan KPI) dan `work_order_catatan`. Catatan yang dikecualikan admin tidak dihitung; yang pengecualiannya masih menunggu tetap dihitung. Garansi tidak ikut karena itu mutu pekerjaan.
- **Kehadiran** = 100 × (1 − hari terlanggar ÷ hari wajib). Tidak hadir 1 hari; telat dan pulang cepat 0,5; izin telat potongan ringan dan lupa absen pulang 0,25. Minimal 10 hari wajib.
- **Work order** = porsi WO tanpa catatan disiplin. Yang dihitung hanya WO yang ia pegang sebagai teknisi utama (atau yang mencatat namanya), karena catatan dibebankan ke teknisi utama; kalau semua WO dihitung, helper selalu tampak sempurna. Minimal sebanyak "Laporan minimal per orang".
- **Nilai** = rata-rata bagian yang datanya cukup. 90 ke atas Baik, 75–89 Cukup, di bawahnya Perlu perhatian.
- Hanya mengikuti filter periode, dibulatkan ke awal bulan. Alasan yang ditulis staf tidak ditampilkan. Bobot dan batas adalah konstanta di `DisiplinTeknisi`.
- **Batasan:** datanya baru ada sejak absensi dan aturan disiplin WO dinyalakan; laporan lama tidak punya catatan disiplin. Helper yang belum absen dan tidak pernah memegang WO tidak muncul.

## 7. Rekap bulanan KPI + performa (`/rekap-tim`)

Diminta owner 30 Des 2026. Satu halaman HTML A4 mendatar yang dicetak atau disimpan PDF dari browser; tidak memakai paket PDF.

- **KPI:** periode Skytama yang sudah dihitung, satu tabel per skema, dengan pembanding bulan lalu. Rekap tidak menghitung KPI baru. Draf diberi tulisan DRAF. Insentif (Rp) hanya tampil bila dicentang.
- **Performa:** jumlah laporan, jam kerja, tarik kabel, dan disiplin untuk bulan itu saja (`PerformaTeknisi::kegiatan`, `DisiplinTeknisi::hasil(1, $bulan)`). Kecepatan memakai 3 / 6 / 12 bulan penuh yang berakhir di bulan itu, karena satu bulan terlalu sedikit untuk disimpulkan. Angkanya bisa sedikit berbeda dari halaman Performa Teknisi, yang dihitung sampai hari ini.
- **Izin:** tiap bagian hanya untuk pemegang izinnya (`gaji`, `performa.lihat`). Bagian performa diberi tulisan "Khusus manajemen"; untuk dibagikan ke tim, pilih isi "KPI saja".
