# Changelog

All notable changes to this template will be documented in this file.

## [1.7.1] - [2025-08-04]

### Added
- Fitur gaji teknisi dan helper by custom or by role

## [1.7.2] - [2025-08-18]

### Added
- Update form user
- Validasi ID Telegram pada saat pertama login
- Update form laporan kerja staff dan helper (efesiensi data)
- Perbaikan kode fitur gaji

## [1.32.0] - [2026-12-31]

### Added
- Saklar Kantor cabang di Pengaturan Tagihan (bawaan mati = jarak tagihan mitra seperti sebelumnya)
- Kantor keberangkatan per orang dari absensi, jarak mitra per kantor di menu Biaya (titik lokasi, Lihat rute, daftar yang belum diisi), dan filter kantor di riwayat laporan
- Kantor tetap per staf (opsional): transport tetap dihitung dari kantor itu walaupun staf absen di kantor lain
- Tombol Klaim reimburse kendaraan pribadi di laporan yang sudah disetujui
- PIC magang per kantor: ditunjuk admin magang, mengurus absensi anak magang di kantornya lewat portal teknisi
- Jadwal magang per kantor: PIC menjadwalkan anak magang, kantor pusat bisa mengambil alih, kantor cabang minta izin dulu

### Changed
- Biaya kendaraan, ganti waktu, dan batas KM transport dihitung dari kantor tiap orang bila saklar Kantor cabang hidup
- Area kerja absensi hanya diatur admin Skytama, tidak lagi oleh divisi magang
- Nota BBM kendaraan pribadi tidak lagi diisi di form laporan; Reimburse BBM teknisi khusus kendaraan kantor

## [1.32.1] - [2026-12-31]

### Added
- Rekap bulanan KPI dan performa tim yang bisa dicetak atau disimpan PDF (`/rekap-tim`)
- Ganti teknisi di detail work order: untuk WO yang diambil satu orang tetapi dikerjakan orang lain, juga setelah selesai (laporan dan KPI ikut pindah)
