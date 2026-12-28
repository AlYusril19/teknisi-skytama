@extends('layouts.app_sneat_admin')

@section('content')
{{-- Saklar di luar perhitungan tagihan. Perhitungan tagihan: admin_pengaturan_tagihan --}}
@php
    $v = fn ($k) => old($k, $nilai[$k] ?? '');
@endphp

<div class="mb-4">
    <h4 class="fw-bold mb-1">Pengaturan Umum</h4>
    <p class="text-muted mb-0">Tampilan, aturan work order &amp; tiket, dan persetujuan.
        Rumus dan tarif tagihan ada di <a href="{{ route('pengaturan-tagihan.index') }}">Pengaturan Tagihan</a>.</p>
</div>

<form method="POST" action="{{ route('pengaturan-umum.update') }}">
    @csrf
    @method('PUT')

    {{-- C6: saklar halaman awal admin --}}
    <div class="card mb-4">
        <h5 class="card-header">Tampilan</h5>
        <div class="card-body">
            <div class="form-check form-switch mb-2">
                <input type="hidden" name="beranda_kerja_awal" value="0">
                <input class="form-check-input" type="checkbox" name="beranda_kerja_awal" value="1" id="beranda_kerja_awal"
                    {{ (string) $v('beranda_kerja_awal') === '1' ? 'checked' : '' }}>
                <label class="form-check-label" for="beranda_kerja_awal">Buka <strong>Beranda Kerja</strong> setelah login</label>
            </div>
            <div class="form-text">Dimatikan = setelah login langsung ke halaman lama (Dashboard untuk yang punya izinnya). Beranda Kerja tetap ada di menu.</div>
            <div class="form-check form-switch mt-4 mb-2" id="menu-modul">
                <input type="hidden" name="menu_modul" value="0">
                <input class="form-check-input" type="checkbox" name="menu_modul" value="1" id="menu_modul"
                    {{ (string) $v('menu_modul') === '1' ? 'checked' : '' }}>
                <label class="form-check-label" for="menu_modul">Tampilkan menu <strong>per modul</strong> (Operasional, Keuangan, SDM, Jaringan, Sistem)</label>
            </div>
            <div class="form-text">
                Berlaku untuk semua akun admin. Halaman awal menjadi Beranda, dan sidebar hanya berisi menu modul yang sedang dibuka.
                Role dengan paling banyak {{ \App\Services\MenuModul::BATAS_SATU_SIDEBAR }} menu tetap memakai satu sidebar. Hak akses tidak berubah. Dimatikan = tampilan lama.
            </div>
            <div class="form-check form-switch mt-4 mb-2" id="tampilan-baru">
                <input type="hidden" name="tampilan_baru" value="0">
                <input class="form-check-input" type="checkbox" name="tampilan_baru" value="1" id="tampilan_baru"
                    {{ (string) $v('tampilan_baru') === '1' ? 'checked' : '' }}>
                <label class="form-check-label" for="tampilan_baru">Pakai <strong>tampilan baru</strong></label>
            </div>
            <div class="form-text">
                Berlaku untuk admin, teknisi, dan mitra: menu samping bisa diciutkan, bar atas menempel saat digulir, serta kartu, tabel, dan grafik bergaya baru.
                Isi halaman dan hak akses tidak berubah. Dimatikan = tampilan lama.
            </div>
            <div class="form-check form-switch mt-4 mb-2" id="tema-pengguna">
                <input type="hidden" name="tema_pengguna" value="0">
                <input class="form-check-input" type="checkbox" name="tema_pengguna" value="1" id="tema_pengguna"
                    {{ (string) $v('tema_pengguna') === '1' ? 'checked' : '' }}>
                <label class="form-check-label" for="tema_pengguna">Izinkan setiap pengguna mengatur <strong>tampilannya sendiri</strong></label>
            </div>
            <div class="form-text">
                Berlaku untuk admin, teknisi, dan mitra. Menu "Tampilan" muncul di foto profil: warna, mode gelap, gaya kartu, menu samping, bar atas, dan lebar isi halaman.
                Pilihan satu orang tidak mengubah tampilan orang lain. Dimatikan = semua kembali ke tampilan bawaan; pilihan yang tersimpan tidak hilang.
            </div>
        </div>
    </div>

    {{-- C4: saklar draf laporan otomatis dari work order --}}
    <div class="card mb-4">
        <h5 class="card-header">Laporan dari work order</h5>
        <div class="card-body">
            <div class="form-check form-switch mb-2">
                <input type="hidden" name="laporan_draf_otomatis_wo" value="0">
                <input class="form-check-input" type="checkbox" name="laporan_draf_otomatis_wo" value="1" id="laporan_draf_otomatis_wo"
                    {{ (string) $v('laporan_draf_otomatis_wo') === '1' ? 'checked' : '' }}>
                <label class="form-check-label" for="laporan_draf_otomatis_wo">Buat draf laporan kerja otomatis saat teknisi menyelesaikan work order</label>
            </div>
            <div class="form-text">
                Draf berisi jam, keterangan, alamat, dan rekan dari work order, dan tetap berstatus <strong>draft</strong> sampai teknisi memeriksa lalu mengirimnya.
                Tidak memengaruhi tagihan atau stok Gudang. Dimatikan = teknisi memakai tombol "Buat laporan kerja" seperti dulu; draf yang sudah ada tetap ada.
            </div>

            <div class="form-check form-switch mt-4 mb-2" id="laporan-wajib-wo">
                <input type="hidden" name="laporan_wajib_wo" value="0">
                <input class="form-check-input" type="checkbox" name="laporan_wajib_wo" value="1" id="laporan_wajib_wo"
                    {{ (string) $v('laporan_wajib_wo') === '1' ? 'checked' : '' }}>
                <label class="form-check-label" for="laporan_wajib_wo">Laporan baru <strong>wajib dari work order</strong>; teknisi boleh mengajukan WO sendiri</label>
            </div>
            <div class="form-text">
                Tombol "Buat laporan" di portal teknisi (termasuk magang) menjadi <strong>Ajukan WO</strong>. Teknisi langsung bekerja, lalu WO dan laporannya disetujui admin sekaligus.
                WO ajuan baru dihitung di KPI setelah disetujui. Pelanggan harus dipilih dari Billing atau daftar mitra. Laporan dan draf lama tetap bisa diselesaikan.
                Dimatikan = teknisi membuat laporan bebas seperti dulu; WO ajuan yang belum diputuskan tetap bisa diproses.
            </div>
            @unless (\App\Services\PengajuanWo::siap())
                <div class="text-warning small mt-1">Belum bisa berlaku: jalankan <code>php artisan migrate</code> dulu.</div>
            @endunless
        </div>
    </div>

    {{-- Salinan isian form laporan di HP teknisi (IsianLaporan) --}}
    <div class="card mb-4" id="simpan-isian">
        <h5 class="card-header">Form laporan teknisi</h5>
        <div class="card-body">
            <div class="form-check form-switch mb-2">
                <input type="hidden" name="simpan_isian_laporan" value="0">
                <input class="form-check-input" type="checkbox" name="simpan_isian_laporan" value="1" id="simpan_isian_laporan"
                    {{ (string) $v('simpan_isian_laporan') === '1' ? 'checked' : '' }}>
                <label class="form-check-label" for="simpan_isian_laporan">Simpan isian laporan otomatis di HP teknisi</label>
            </div>
            <div class="form-text">
                Bila sesi habis, halaman tertutup, atau pengiriman gagal, teknisi bisa melanjutkan isiannya. Foto tidak ikut tersimpan dan perlu dipilih ulang.
                Salinan hanya ada di HP itu, dihapus setelah laporan tersimpan atau setelah {{ \App\Services\IsianLaporan::HARI }} hari.
            </div>
            <div class="form-check form-switch mb-2 mt-3">
                <input type="hidden" name="catat_barang_wo" value="0">
                <input class="form-check-input" type="checkbox" name="catat_barang_wo" value="1" id="catat_barang_wo"
                    {{ (string) $v('catat_barang_wo') === '1' ? 'checked' : '' }}>
                <label class="form-check-label" for="catat_barang_wo">Catat barang selama work order dikerjakan</label>
            </div>
            <div class="form-text">
                Teknisi mencatat barang di halaman tugas, lalu barangnya otomatis masuk ke laporan. Bila belum ada barang saat menekan Selesai, teknisi ditanya dulu.
                Stok Gudang tetap baru berkurang saat laporan di-Accept.
            </div>
            <div class="form-check form-switch mb-2 mt-3">
                <input type="hidden" name="wo_proses_break" value="0">
                <input class="form-check-input" type="checkbox" name="wo_proses_break" value="1" id="wo_proses_break"
                    {{ (string) $v('wo_proses_break') === '1' ? 'checked' : '' }}>
                <label class="form-check-label" for="wo_proses_break">Tombol "Masih dalam proses" dan pilihan Break di work order</label>
            </div>
            <div class="form-text">
                Pekerjaan yang lama cukup ditandai masih dalam proses (wajib catatan dan foto); batas tutup otomatisnya dihitung ulang. Tombol Tunda memberi pilihan Break atau Jadwal ulang.
                Waktu break, catatan dari Mulai sampai Selesai (ringkas per jam), dan foto work order otomatis masuk ke laporan.
            </div>
        </div>
    </div>

    {{-- Pelanggan WO & tiket wajib dari Billing (WajibPelangganBilling) --}}
    <div class="card mb-4" id="wajib-billing">
        <h5 class="card-header">Pelanggan work order &amp; tiket</h5>
        <div class="card-body">
            <div class="form-check form-switch mb-2">
                <input type="hidden" name="fsm_wajib_pelanggan_billing" value="0">
                <input class="form-check-input" type="checkbox" name="fsm_wajib_pelanggan_billing" value="1" id="fsm_wajib_pelanggan_billing"
                    {{ (string) $v('fsm_wajib_pelanggan_billing') === '1' ? 'checked' : '' }}>
                <label class="form-check-label" for="fsm_wajib_pelanggan_billing">Wajib pelanggan Billing (sembunyikan "isi manual" / pelanggan tidak terdaftar)</label>
            </div>
            <div class="form-text">
                Aktif: tiket dan work order baru hanya bisa memakai pelanggan dari Billing, sehingga riwayat dan masa garansi pelanggan selalu tercatat.
                Tiket/WO lama yang memakai pelanggan isi manual tetap tampil dan tetap bisa diproses.
                Matikan sementara bila Billing tidak bisa dihubungi dan tiket harus tetap dicatat. Hanya berlaku bila koneksi Billing sudah diatur.
            </div>
        </div>
    </div>

    {{-- Persetujuan superadmin untuk ubah / batal pembayaran (PersetujuanPembayaran) --}}
    @if (session('user_role') === 'superadmin')
    <div class="card mb-4" id="persetujuan-pembayaran">
        <h5 class="card-header">Persetujuan pembayaran</h5>
        <div class="card-body">
            <div class="form-check form-switch mb-2">
                <input type="hidden" name="pembayaran_perlu_persetujuan" value="0">
                <input class="form-check-input" type="checkbox" name="pembayaran_perlu_persetujuan" value="1" id="pembayaran_perlu_persetujuan"
                    {{ (string) $v('pembayaran_perlu_persetujuan') === '1' ? 'checked' : '' }}>
                <label class="form-check-label" for="pembayaran_perlu_persetujuan">Edit pembayaran dan pembatalan pada tagihan lunas perlu persetujuan superadmin</label>
            </div>
            <div class="form-text">
                Aktif: admin mengajukan perubahan beserta alasannya, dan data lama tetap berlaku sampai superadmin menyetujui.
                Dimatikan = aturan lama, tanpa tombol Edit. Pengajuan yang sudah masuk tetap bisa diputus.
            </div>
        </div>
    </div>

    <div class="card mb-4" id="saldo-mitra">
        <h5 class="card-header">Saldo mitra</h5>
        <div class="card-body">
            <div class="form-check form-switch mb-2">
                <input type="hidden" name="saldo_mitra" value="0">
                <input class="form-check-input" type="checkbox" name="saldo_mitra" value="1" id="saldo_mitra" {{ (string) $v('saldo_mitra') === '1' ? 'checked' : '' }}>
                <label class="form-check-label" for="saldo_mitra">Kelebihan pembayaran mitra bisa masuk saldo atau ditransfer kembali</label>
            </div>
            <div class="form-text">
                Aktif: muncul menu Saldo Mitra. Pencairan dan transfer kembali perlu persetujuan superadmin.
                Dimatikan = pembayaran di atas sisa tagihan ditolak. Saldo yang sudah ada tetap tersimpan, tetapi tidak bisa dipakai sampai diaktifkan lagi.
            </div>
        </div>
    </div>
    @endif

    {{-- Persetujuan superadmin / owner untuk perubahan gaji (PersetujuanGaji) --}}
    @if (\App\Services\PersetujuanGaji::pemutus())
    <div class="card mb-4" id="persetujuan-gaji">
        <h5 class="card-header">Persetujuan gaji</h5>
        <div class="card-body">
            <div class="form-check form-switch mb-2">
                <input type="hidden" name="gaji_perlu_persetujuan" value="0">
                <input class="form-check-input" type="checkbox" name="gaji_perlu_persetujuan" value="1" id="gaji_perlu_persetujuan"
                    {{ (string) $v('gaji_perlu_persetujuan') === '1' ? 'checked' : '' }}>
                <label class="form-check-label" for="gaji_perlu_persetujuan">Perubahan gaji oleh admin perlu persetujuan superadmin / owner</label>
            </div>
            <div class="form-text">
                Aktif: admin mengajukan perubahan beserta alasannya, dan gaji lama tetap dipakai menghitung tagihan sampai disetujui.
                Superadmin dan owner tetap bisa mengubah langsung. Pengajuan yang sudah masuk tetap bisa diputus walau dimatikan.
            </div>
        </div>
    </div>
    @endif

    <div class="d-flex justify-content-end gap-2 mb-4">
        <a href="{{ route('pengaturan-umum.index') }}" class="btn btn-outline-secondary">Batal</a>
        <button type="submit" class="btn btn-primary"><i class="bx bx-save me-1"></i> Simpan Pengaturan</button>
    </div>
</form>
@endsection
