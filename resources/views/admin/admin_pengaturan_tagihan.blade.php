@extends('layouts.app_sneat_admin')

@section('content')
@php
    $v = fn ($k) => old($k, $nilai[$k] ?? '');
@endphp

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h4 class="fw-bold mb-1">Pengaturan Tagihan</h4>
        <p class="text-muted mb-0">Aturan hitung biaya kerja, lembur, hari libur, dan transport untuk tagihan mitra.</p>
    </div>
    <span class="badge {{ $mesinAktif ? 'bg-success' : 'bg-label-secondary' }} fs-6">
        {{ $mesinAktif ? 'Mesin baru aktif' : 'Memakai rumus lama' }}
    </span>
</div>

@if ($errors->any())
    <div class="alert alert-danger">
        <ul class="mb-0">
            @foreach ($errors->all() as $e)
                <li>{{ $e }}</li>
            @endforeach
        </ul>
    </div>
@endif

<form method="POST" action="{{ route('pengaturan-tagihan.update') }}" enctype="multipart/form-data">
    @csrf
    @method('PUT')

    {{-- Saklar --}}
    <div class="card mb-4">
        <h5 class="card-header">Mesin hitung</h5>
        <div class="card-body">
            <div class="form-check form-switch mb-3">
                <input type="hidden" name="tagihan_baru_aktif" value="0">
                <input class="form-check-input" type="checkbox" name="tagihan_baru_aktif" value="1" id="tagihan_baru_aktif"
                    {{ $v('tagihan_baru_aktif') === '1' || $v('tagihan_baru_aktif') === 1 ? 'checked' : '' }}>
                <label class="form-check-label" for="tagihan_baru_aktif">Pakai mesin hitung baru saat admin Accept laporan</label>
            </div>
            <div class="row">
                <div class="col-md-4">
                    <label class="form-label" for="tagihan_baru_mulai">Berlaku mulai tanggal</label>
                    <input type="date" class="form-control" id="tagihan_baru_mulai" name="tagihan_baru_mulai" value="{{ $v('tagihan_baru_mulai') }}">
                    <div class="form-text">Kosongkan agar langsung berlaku.</div>
                </div>
            </div>
            <div class="alert alert-info mt-3 mb-0 small">
                Tagihan yang sudah dibuat tidak berubah. Saklar ini hanya menentukan rumus untuk laporan yang di-Accept setelahnya.
                Selama nonaktif, tagihan tetap dihitung dengan rumus lama (biaya per customer di menu Biaya).
                Coba dulu tombol <strong>Pratinjau tagihan</strong> di halaman approval laporan sebelum mengaktifkan.
            </div>
        </div>
    </div>

    {{-- C6: saklar halaman awal admin --}}
    <div class="card mb-4">
        <h5 class="card-header">Halaman awal admin</h5>
        <div class="card-body">
            <div class="form-check form-switch mb-2">
                <input type="hidden" name="beranda_kerja_awal" value="0">
                <input class="form-check-input" type="checkbox" name="beranda_kerja_awal" value="1" id="beranda_kerja_awal"
                    {{ (string) $v('beranda_kerja_awal') === '1' ? 'checked' : '' }}>
                <label class="form-check-label" for="beranda_kerja_awal">Buka <strong>Beranda Kerja</strong> setelah login</label>
            </div>
            <div class="form-text">Dimatikan = setelah login langsung ke halaman lama (Dashboard untuk yang punya izinnya). Beranda Kerja tetap ada di menu.</div>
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

    {{-- Mitra tidak terdaftar --}}
    <div class="card mb-4" id="mitra-luar">
        <h5 class="card-header">Mitra tidak terdaftar &amp; invoice</h5>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label" for="mitra_luar_markup_persen">Markup default</label>
                    <div class="input-group">
                        <input type="number" class="form-control" id="mitra_luar_markup_persen" name="mitra_luar_markup_persen" step="0.01" min="0" max="1000" value="{{ $v('mitra_luar_markup_persen') }}" placeholder="{{ $v('markup_persen') }}">
                        <span class="input-group-text">%</span>
                    </div>
                    <div class="form-text">Kosong = ikut markup global. Admin masih bisa mengubahnya per laporan saat Setujui.</div>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="mitra_luar_transport">Transport cadangan</label>
                    <div class="input-group">
                        <span class="input-group-text">Rp</span>
                        <input type="number" class="form-control" id="mitra_luar_transport" name="mitra_luar_transport" step="1" min="0" value="{{ $v('mitra_luar_transport') }}">
                    </div>
                    <div class="form-text">Pengganti transport dari menu Biaya (mitra tidak terdaftar tidak punya baris Biaya).</div>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="invoice_nama_usaha">Nama usaha di invoice</label>
                    <input type="text" class="form-control" id="invoice_nama_usaha" name="invoice_nama_usaha" maxlength="100" value="{{ $v('invoice_nama_usaha') }}" placeholder="Skytama">
                </div>
                <div class="col-md-8">
                    <label class="form-label" for="invoice_kontak">Kontak di invoice <span class="text-muted">(opsional)</span></label>
                    <input type="text" class="form-control" id="invoice_kontak" name="invoice_kontak" maxlength="150" value="{{ $v('invoice_kontak') }}" placeholder="mis. WA 0812-xxxx · alamat kantor">
                    <div class="form-text">Tampil di kop invoice yang dikirim ke mitra tidak terdaftar.</div>
                </div>
                <div class="col-12">
                    <label class="form-label" for="invoice_logo_file">Logo perusahaan</label>
                    <div class="d-flex flex-wrap align-items-center gap-3">
                        <span class="border rounded p-2 bg-white d-inline-flex align-items-center justify-content-center" style="width: 72px; height: 72px">
                            <img src="{{ \App\Services\PengaturanTagihan::logoUrl() }}" alt="Logo perusahaan" style="max-width: 100%; max-height: 100%; object-fit: contain" data-pratinjau-logo>
                        </span>
                        <div class="flex-grow-1" style="min-width: 14rem">
                            <input type="file" class="form-control" id="invoice_logo_file" name="invoice_logo_file" accept="image/png,image/jpeg,image/webp">
                            <div class="form-text">PNG, JPG, atau WEBP, maks. 1 MB. Dipakai di kop invoice. Tanpa unggahan, invoice memakai logo bawaan (sama dengan logo E-Gudang).</div>
                            @if ($v('invoice_logo'))
                                <div class="form-check mt-1">
                                    <input class="form-check-input" type="checkbox" id="invoice_logo_hapus" name="invoice_logo_hapus" value="1">
                                    <label class="form-check-label" for="invoice_logo_hapus">Hapus logo unggahan, kembali ke logo bawaan</label>
                                </div>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Tarif --}}
    <div class="card mb-4">
        <h5 class="card-header">Tarif tenaga kerja</h5>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label">Pembagi jam per bulan</label>
                    <div class="input-group">
                        <input type="number" class="form-control" name="pembagi_jam" step="1" min="1" value="{{ $v('pembagi_jam') }}" required>
                        <span class="input-group-text">jam</span>
                    </div>
                    <div class="form-text">Tarif per jam = total item gaji ÷ pembagi. 208 = 26 hari × 8 jam.</div>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Markup global</label>
                    <div class="input-group">
                        <input type="number" class="form-control" name="markup_persen" step="0.01" min="0" value="{{ $v('markup_persen') }}" required>
                        <span class="input-group-text">%</span>
                    </div>
                    <div class="form-text">Ditambahkan ke biaya kerja & lembur. Bisa ditimpa per customer di menu Biaya.</div>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Durasi shift</label>
                    <div class="input-group">
                        <input type="number" class="form-control" name="durasi_shift_jam" step="0.5" min="1" max="24" value="{{ $v('durasi_shift_jam') }}" required>
                        <span class="input-group-text">jam</span>
                    </div>
                    <div class="form-text">Hanya cadangan untuk input jam masuk versi lama. Jam shift diatur di menu <a href="{{ route('shift-kerja.index') }}">Shift Kerja</a>.</div>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Jam kerja normal mulai</label>
                    <input type="time" class="form-control" name="jam_normal_mulai" value="{{ $v('jam_normal_mulai') }}" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Jam kerja normal selesai</label>
                    <input type="time" class="form-control" name="jam_normal_selesai" value="{{ $v('jam_normal_selesai') }}" required>
                    <div class="form-text">Di luar rentang ini dihitung lembur.</div>
                </div>
            </div>
            <p class="small text-muted mt-3 mb-0">
                Item gaji yang dipakai diatur di menu <a href="{{ route('item-gaji.index') }}">Item Gaji</a>
                (centang "dasar tarif jam", "dasar lembur", "dasar hari libur", atau "uang transport harian").
            </p>
        </div>
    </div>

    {{-- Tingkat lembur & libur --}}
    <div class="row">
        @foreach (['lembur_tingkat' => ['Lembur hari kerja', $lemburTingkat], 'libur_tingkat' => ['Kerja di hari libur / cuti bersama', $liburTingkat]] as $kunci => [$judul, $tingkat])
            @php $baris = old($kunci, $tingkat); @endphp
            <div class="col-lg-6 mb-4">
                <div class="card h-100">
                    <h5 class="card-header">{{ $judul }}</h5>
                    <div class="card-body">
                        <table class="table table-sm align-middle mb-2">
                            <thead>
                                <tr><th>Mulai jam ke-</th><th>Pengali tarif</th><th></th></tr>
                            </thead>
                            <tbody data-tingkat="{{ $kunci }}">
                                @foreach ($baris as $i => $b)
                                    <tr>
                                        <td><input type="number" class="form-control form-control-sm" name="{{ $kunci }}[{{ $i }}][mulai_jam]" min="1" max="24" step="1" value="{{ $b['mulai_jam'] }}" required></td>
                                        <td>
                                            <div class="input-group input-group-sm">
                                                <input type="number" class="form-control" name="{{ $kunci }}[{{ $i }}][pengali]" min="0.1" max="10" step="0.05" value="{{ $b['pengali'] }}" required>
                                                <span class="input-group-text">×</span>
                                            </div>
                                        </td>
                                        <td class="text-end"><button type="button" class="btn btn-sm btn-icon btn-outline-danger" data-hapus-baris title="Hapus"><i class="bx bx-trash"></i></button></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                        <button type="button" class="btn btn-sm btn-outline-primary" data-tambah-baris="{{ $kunci }}"><i class="bx bx-plus"></i> Tambah tingkat</button>
                        <div class="form-text mt-2">
                            Contoh: jam ke-1 = 1,5× lalu jam ke-2 dst = 2×. Baris pertama harus jam ke-1.
                            Untuk menyamakan dengan rumus lama, isi satu baris saja: jam ke-1 = 2×.
                        </div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    {{-- Perjalanan --}}
    <div class="card mb-4">
        <h5 class="card-header">Perjalanan</h5>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label">Toleransi jarak</label>
                    <div class="input-group">
                        <input type="number" class="form-control" name="toleransi_jarak_persen" step="0.1" min="0" value="{{ $v('toleransi_jarak_persen') }}" required>
                        <span class="input-group-text">%</span>
                    </div>
                    <div class="form-text">Hanya untuk biaya kendaraan (BBM), tidak menambah ganti waktu.</div>
                </div>
                @foreach (['transport_min_km' => 'Minimum', 'transport_max_km' => 'Maksimum'] as $kunciBatas => $labelBatas)
                    <div class="col-md-4">
                        <label class="form-label" for="{{ $kunciBatas }}">{{ $labelBatas }} jarak transport</label>
                        <div class="input-group">
                            <input type="number" class="form-control" id="{{ $kunciBatas }}" name="{{ $kunciBatas }}" step="0.01" min="0" max="1000" value="{{ $v($kunciBatas) }}" placeholder="0">
                            <span class="input-group-text">km</span>
                        </div>
                        <div class="form-text">0 = tanpa {{ strtolower($labelBatas) }}.</div>
                    </div>
                @endforeach
                <div class="col-12">
                    <div class="form-text mt-0">Jarak mitra (sekali jalan) di bawah minimum atau di atas maksimum: uang transport per orang memakai Biaya Transport mitra, bukan gaji transport.
                        BBM dan ganti waktu tetap ditagih. Bisa ditimpa per mitra di menu <a href="{{ route('biaya-admin.index') }}">Biaya</a>.
                        Hanya untuk mesin baru; rumus lama memang selalu memakai Biaya Transport mitra.</div>
                </div>
                <div class="col-12">
                    <label class="form-label">Ganti waktu perjalanan</label>
                    <div class="form-text mt-0">Dihitung per orang yang ikut: tarif gaji per jam ÷ 60 × menit perjalanan pulang-pergi (menit/km kendaraan yang dinaiki × km asli, tanpa toleransi jarak). Tidak lagi memakai tarif tetap per menit.</div>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Waktu tempuh motor</label>
                    <div class="input-group">
                        <input type="number" class="form-control" name="menit_per_km_motor" step="0.01" min="0" value="{{ $v('menit_per_km_motor') }}" required>
                        <span class="input-group-text">mnt/km</span>
                    </div>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Waktu tempuh mobil</label>
                    <div class="input-group">
                        <input type="number" class="form-control" name="menit_per_km_mobil" step="0.01" min="0" value="{{ $v('menit_per_km_mobil') }}" required>
                        <span class="input-group-text">mnt/km</span>
                    </div>
                </div>
                <div class="col-md-3">
                    <label class="form-label">BBM motor (tanpa kendaraan)</label>
                    <div class="input-group">
                        <span class="input-group-text">Rp</span>
                        <input type="number" class="form-control" name="bbm_per_km_motor" step="1" min="0" value="{{ $v('bbm_per_km_motor') }}" required>
                        <span class="input-group-text">/km</span>
                    </div>
                </div>
                <div class="col-md-3">
                    <label class="form-label">BBM mobil (tanpa kendaraan)</label>
                    <div class="input-group">
                        <span class="input-group-text">Rp</span>
                        <input type="number" class="form-control" name="bbm_per_km_mobil" step="1" min="0" value="{{ $v('bbm_per_km_mobil') }}" required>
                        <span class="input-group-text">/km</span>
                    </div>
                </div>
            </div>
            <div class="form-text mt-2">
                Jika laporan memilih kendaraan, BBM dihitung dari data <a href="{{ route('kendaraan.index') }}">Kendaraan</a> (harga BBM ÷ konsumsi),
                begitu pula waktu tempuh dan penyusutan bila diisi di kendaraan tersebut.
            </div>
        </div>
    </div>

    <div class="d-flex justify-content-end gap-2 mb-4">
        <a href="{{ route('pengaturan-tagihan.index') }}" class="btn btn-outline-secondary">Batal</a>
        <button type="submit" class="btn btn-primary"><i class="bx bx-save me-1"></i> Simpan Pengaturan</button>
    </div>
</form>
@endsection

@section('js')
<script>
    document.addEventListener('click', function (e) {
        const tambah = e.target.closest('[data-tambah-baris]');
        if (tambah) {
            const kunci = tambah.dataset.tambahBaris;
            const tbody = document.querySelector('[data-tingkat="' + kunci + '"]');
            const i = Date.now();
            const tr = document.createElement('tr');
            tr.innerHTML =
                '<td><input type="number" class="form-control form-control-sm" name="' + kunci + '[' + i + '][mulai_jam]" min="1" max="24" step="1" required></td>' +
                '<td><div class="input-group input-group-sm"><input type="number" class="form-control" name="' + kunci + '[' + i + '][pengali]" min="0.1" max="10" step="0.05" required><span class="input-group-text">×</span></div></td>' +
                '<td class="text-end"><button type="button" class="btn btn-sm btn-icon btn-outline-danger" data-hapus-baris title="Hapus"><i class="bx bx-trash"></i></button></td>';
            tbody.appendChild(tr);
            return;
        }
        const hapus = e.target.closest('[data-hapus-baris]');
        if (hapus) {
            const tbody = hapus.closest('tbody');
            if (tbody.children.length > 1) {
                hapus.closest('tr').remove();
            }
        }
    });
</script>
@endsection
