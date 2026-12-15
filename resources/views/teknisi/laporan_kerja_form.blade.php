{{--
    Form laporan kerja teknisi: SATU file untuk buat baru dan edit.
    Mode ditentukan dari ada/tidaknya $laporan:
      - tanpa $laporan  -> POST laporan.store (buat baru, boleh dari work order $woLaporan)
      - dengan $laporan -> PUT  laporan.update (edit draft/reject)
    Nama field, validasi, dan alur simpan tidak berubah dari form lama.
--}}
@extends('layouts.app_sneat')

@php
    $laporan = $laporan ?? null;
    $isEdit = (bool) $laporan;
    $barangKeluarView = $barangKeluarView ?? [];
    $barangKembaliView = $barangKembaliView ?? [];
    $existingTeknisi = $existingTeknisi ?? [];
    $existingHelper = $existingHelper ?? [];
    $jenisKegiatan = [
        'pemasangan' => 'Pemasangan',
        'perbaikan' => 'Perbaikan',
        'pemutusan' => 'Pemutusan',
        'migrasi' => 'Migrasi',
        'project' => 'Project',
        'mitra' => 'Mitra',
    ];
    $nilaiJenis = old('jenis_kegiatan', $laporan->jenis_kegiatan ?? 'pemasangan');
    // "luar" = mitra tidak terdaftar (tanpa akun Billing): nama/HP diketik, tagihannya terbit per laporan
    $mitraLuarLaporan = ($laporan && $laporan->isMitraLuar()) ? $laporan->mitraLuar : null;
    $nilaiCustomer = old('customer_id', $mitraLuarLaporan ? 'luar' : ($laporan->customer_id ?? ''));
    $saranMitraLuar = collect();
    if (\App\Models\LaporanKerja::adaKolomMitraLuar()) {
        try {
            $saranMitraLuar = \App\Models\MitraLuar::orderByDesc('updated_at')->limit(200)->get(['nama', 'telepon']);
        } catch (\Throwable $e) {
            $saranMitraLuar = collect();
        }
    }
    $pemilikLaporan = ! $isEdit || (string) $laporan->user_id === (string) session('user_id');
    $bolehTagTeknisi = session('user_role') !== 'magang';
    $jamAwal = fn ($j) => $j ? substr($j, 0, 5) : '';
@endphp

@section('title', $isEdit ? 'Edit Laporan' : 'Input Laporan')

@section('content')
<style>
    /* foto dokumentasi */
    .lk-foto { display: flex; flex-wrap: wrap; gap: .5rem; }
    .lk-foto .image-container { position: relative; width: 110px; height: 110px; }
    .lk-foto .image-container img { width: 100%; height: 100%; object-fit: cover; border: 1px solid #ddd; border-radius: .4rem; }
    .lk-foto .delete-image-btn {
        position: absolute; top: 4px; right: 4px; width: 28px; height: 28px; padding: 0;
        border: none; border-radius: 50%; background: rgba(255, 62, 29, .85); color: #fff;
        font-size: 18px; line-height: 1; display: flex; align-items: center; justify-content: center;
    }
    /* jumlah barang: tombol -/+ cukup besar untuk jari */
    .lk-qty { flex-wrap: nowrap; width: auto; }
    .lk-qty .form-control { max-width: 64px; text-align: center; padding-left: .25rem; padding-right: .25rem; }
    .lk-qty .btn { min-width: 44px; }
    /* tombol pemilih (barang / tag) */
    .lk-pilih { display: flex; align-items: center; justify-content: space-between; gap: .5rem; text-align: left; }
    @media (max-width: 575.98px) {
        .lk-pilih { width: 100%; }
        .lk-aksi .btn { flex: 1 1 0; }
        .lk-daftar thead { display: none; }
        .lk-daftar tr { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; padding: .5rem 0; border-bottom: 1px solid var(--app-border, #e4e6e8); }
        .lk-daftar td { display: block; border: 0 !important; padding: 0 !important; }
        .lk-daftar td:first-child { flex: 1 0 100%; font-weight: 500; }
        .lk-daftar td:last-child { margin-left: auto; }
    }
</style>

<div class="mb-4">
    <a href="{{ route('laporan.index') }}" class="text-muted small"><i class="bx bx-chevron-left"></i> Laporan Kegiatan</a>
    <div class="d-flex flex-wrap align-items-center gap-2 mt-1">
        <h4 class="fw-bold mb-0">{{ $isEdit ? 'Edit Laporan' : 'Input Laporan' }}</h4>
        @if ($isEdit)
            <span class="badge bg-label-{{ \App\Models\LaporanKerja::warnaStatus($laporan->status) }} badge-status text-capitalize">{{ $laporan->status }}</span>
        @endif
    </div>
    <p class="text-muted mb-0 mt-1">Isi kegiatan, waktu, barang, tim, dan foto. <strong>Post</strong> mengirim ke admin untuk diperiksa; <strong>Draft</strong> menyimpan tanpa mengirim.</p>
</div>

<div class="card">
    <div class="card-body">
        <form method="POST" action="{{ $isEdit ? route('laporan.update', $laporan->id) : route('laporan.store') }}" enctype="multipart/form-data" id="form-laporan">
            @csrf
            @if ($isEdit)
                @method('PUT')
            @endif

            @if ($isEdit && ! empty($woAsal))
                {{-- C4: pelanggan dari work order asal, hanya baca (tidak ikut disimpan) --}}
                <div class="alert alert-info small">
                    <div class="fw-semibold mb-1"><i class="bx bx-link me-1"></i> Dari work order {{ $woAsal->nomor }}
                        @if ($woAsal->jumlah_mulai > 1)<span class="badge bg-label-warning ms-1">Periksa jam: sempat ditunda, sesi sebelumnya ada di keterangan</span>@endif
                    </div>
                    @forelse ($woAsal->pelanggan as $pl)
                        @php $s = $pl->snapshot ?? []; @endphp
                        <div>
                            <strong>{{ $s['nama'] ?? '-' }}</strong>{{ ! empty($s['kode']) ? ' · ' . $s['kode'] : '' }}
                            @if (! empty($s['layanan']['paket']))· {{ $s['layanan']['paket'] }}@endif
                            @if (! empty($s['alamat']) || ! empty($s['desa']))<div class="text-muted">{{ trim(($s['alamat'] ?? '') . ', ' . ($s['desa'] ?? ''), ', ') }}</div>@endif
                        </div>
                    @empty
                        <div>{{ $woAsal->sasaran() }}</div>
                    @endforelse
                </div>
            @endif
            @if (! $isEdit && ! empty($woLaporan))
                <input type="hidden" name="work_order_id" value="{{ $woLaporan->id }}">
                <div class="alert alert-info small">Dari work order <strong>{{ $woLaporan->nomor }}</strong>: jenis, tanggal, jam, keterangan, dan alamat sudah diisi. Periksa lalu lengkapi (barang, teknisi yang ikut, kendaraan, foto).</div>
            @endif

            @if ($errors->any())
                <div class="alert alert-danger small">
                    <ul class="mb-0 ps-3">
                        @foreach ($errors->all() as $e)
                            <li>{{ $e }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="row mb-3">
                <label class="col-sm-2 col-form-label" for="jenis_kegiatan">Kegiatan</label>
                <div class="col-sm-10">
                    <select name="jenis_kegiatan" id="jenis_kegiatan" class="form-select">
                        @foreach ($jenisKegiatan as $nilai => $label)
                            <option value="{{ $nilai }}" @selected($nilaiJenis === $nilai)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="row mb-3" id="customer_input" style="display: none;">
                <label class="col-sm-2 col-form-label" for="customer_id">Customer</label>
                <div class="col-sm-10">
                    <select name="customer_id" id="customer_id" class="form-select">
                        <option value="">Pilih Customer</option>
                        @foreach (collect($customers ?? [])->filter(fn ($c) => pelangganDipilih($c, $nilaiCustomer)) as $cust)
                            <option value="{{ $cust['id'] }}" @selected((string) $nilaiCustomer === (string) $cust['id'])>{{ $cust['nama'] }}</option>
                        @endforeach
                        @if (\App\Models\LaporanKerja::adaKolomMitraLuar())
                            <option value="luar" @selected((string) $nilaiCustomer === 'luar')>➕ Mitra tidak terdaftar…</option>
                        @endif
                    </select>
                </div>
            </div>

            {{-- mitra tidak terdaftar: nama & HP diketik teknisi (nama lama muncul sebagai saran) --}}
            <div class="row mb-3" id="mitra_luar_input" style="display: none;">
                <label class="col-sm-2 col-form-label" for="mitra_luar_nama">Mitra</label>
                <div class="col-sm-10">
                    <div class="row g-2">
                        <div class="col-sm-7">
                            <input type="text" class="form-control @error('mitra_luar_nama') is-invalid @enderror" id="mitra_luar_nama" name="mitra_luar_nama" maxlength="100"
                                   list="daftar-mitra-luar" autocomplete="off" placeholder="Nama mitra / pemilik pekerjaan"
                                   value="{{ old('mitra_luar_nama', $mitraLuarLaporan->nama ?? '') }}">
                            @error('mitra_luar_nama')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-sm-5">
                            <input type="tel" class="form-control" id="mitra_luar_telepon" name="mitra_luar_telepon" maxlength="30" inputmode="tel"
                                   placeholder="No. WhatsApp mitra (untuk kirim invoice)" aria-label="No. WhatsApp mitra" value="{{ old('mitra_luar_telepon', $mitraLuarLaporan->telepon ?? '') }}">
                        </div>
                    </div>
                    <datalist id="daftar-mitra-luar">
                        @foreach ($saranMitraLuar as $m)
                            <option value="{{ $m->nama }}">{{ $m->telepon }}</option>
                        @endforeach
                    </datalist>
                    <div class="form-text">Mitra yang tidak punya akun. Tagihannya terbit saat laporan disetujui admin, lalu invoice dikirim ke No. WhatsApp ini.</div>
                </div>
            </div>

            {{-- jenis pekerjaan khusus laporan mitra: wajib saat dikirim (pending), draft boleh kosong --}}
            <div class="row mb-3" id="jenis_mitra_input" style="display: none;">
                <label class="col-sm-2 col-form-label" for="jenis_pekerjaan_mitra">Jenis Pekerjaan</label>
                <div class="col-sm-10">
                    <select name="jenis_pekerjaan_mitra" id="jenis_pekerjaan_mitra" class="form-select">
                        <option value="">Pilih jenis pekerjaan</option>
                        @foreach (\App\Models\LaporanKerja::JENIS_MITRA as $nilai => $label)
                            <option value="{{ $nilai }}" @selected(old('jenis_pekerjaan_mitra', $laporan->jenis_pekerjaan_mitra ?? '') === $nilai)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <div class="form-text">Wajib diisi saat laporan dikirim. Tampil di portal mitra.</div>
                </div>
            </div>

            <div class="row mb-3">
                <label class="col-sm-2 col-form-label">Barang Keluar</label>
                <div class="col-sm-10">
                    <button type="button" class="btn btn-outline-primary lk-pilih" data-bs-toggle="modal" data-bs-target="#barangModal">
                        <span><i class="bx bx-cart me-1"></i> Pilih barang keluar</span>
                        <span class="badge rounded-pill bg-primary" id="total-barang">0</span>
                    </button>
                </div>
            </div>
            <div class="row mb-3" id="peringatan-kembali-mitra" style="display: none">
                <div class="col-sm-10 offset-sm-2">
                    <div class="alert alert-warning alert-tetap py-2 mb-0" role="status">
                        <i class="bx bx-info-circle me-1"></i> Kegiatan mitra tidak memakai barang kembali.
                        <span id="jumlah-kembali-mitra"></span> barang kembali yang sudah dipilih tidak akan disimpan.
                    </div>
                </div>
            </div>
            <div class="row mb-3" id="barang_kembali">
                <label class="col-sm-2 col-form-label">Barang Kembali</label>
                <div class="col-sm-10">
                    <button type="button" class="btn btn-outline-warning lk-pilih" data-bs-toggle="modal" data-bs-target="#barangKembaliModal">
                        <span><i class="bx bx-undo me-1"></i> Pilih barang kembali</span>
                        <span class="badge rounded-pill bg-warning" id="total-barang-kembali">0</span>
                    </button>
                </div>
            </div>

            <div class="row mb-3">
                <label class="col-sm-2 col-form-label" for="tanggal_kegiatan">Tanggal Kegiatan</label>
                <div class="col-sm-10">
                    <input type="date" class="form-control" id="tanggal_kegiatan" name="tanggal_kegiatan" required
                        value="{{ old('tanggal_kegiatan', $laporan->tanggal_kegiatan ?? now()->toDateString()) }}">
                </div>
            </div>
            <div class="row mb-3">
                <label class="col-sm-2 col-form-label" for="jam_mulai">Jam</label>
                <div class="col-sm-10">
                    <div class="row g-2">
                        <div class="col-6">
                            <label class="form-label small mb-1" for="jam_mulai">Mulai</label>
                            <input type="time" class="form-control" id="jam_mulai" name="jam_mulai" required value="{{ old('jam_mulai', $jamAwal($laporan->jam_mulai ?? null)) }}">
                        </div>
                        <div class="col-6">
                            <label class="form-label small mb-1" for="jam_selesai">Selesai</label>
                            <input type="time" class="form-control" id="jam_selesai" name="jam_selesai" required value="{{ old('jam_selesai', $jamAwal($laporan->jam_selesai ?? null)) }}">
                        </div>
                    </div>
                </div>
            </div>
            @include('teknisi.partials.tanggal_selesai', ['nilai' => $laporan->tanggal_selesai ?? null])
            <div class="row mb-3">
                <label class="col-sm-2 col-form-label" for="keterangan_kegiatan">Keterangan</label>
                <div class="col-sm-10">
                    <textarea class="form-control" id="keterangan_kegiatan" name="keterangan_kegiatan" rows="3" required>{{ old('keterangan_kegiatan', $laporan->keterangan_kegiatan ?? '') }}</textarea>
                </div>
            </div>
            <div class="row mb-3">
                <label class="col-sm-2 col-form-label" for="alamat_kegiatan">Alamat</label>
                <div class="col-sm-10">
                    <input type="text" class="form-control" id="alamat_kegiatan" name="alamat_kegiatan" required value="{{ old('alamat_kegiatan', $laporan->alamat_kegiatan ?? '') }}">
                </div>
            </div>

            @include('teknisi.partials.kendaraan_per_orang')

            @if ($bolehTagTeknisi)
                <div class="row mb-3">
                    <label class="col-sm-2 col-form-label">Tag Teknisi</label>
                    <div class="col-sm-10">
                        <button type="button" class="btn btn-outline-primary lk-pilih" data-bs-toggle="modal" data-bs-target="#teknisiModal">
                            <span><i class="bx bx-user-plus me-1"></i> Pilih teknisi</span>
                            <span class="badge rounded-pill bg-primary" id="total-teknisi">0</span>
                        </button>
                    </div>
                </div>
            @endif

            <div class="row mb-3">
                <label class="col-sm-2 col-form-label">Tag Helper</label>
                <div class="col-sm-10">
                    <button type="button" class="btn btn-outline-primary lk-pilih" data-bs-toggle="modal" data-bs-target="#helperModal">
                        <span><i class="bx bx-user-plus me-1"></i> Pilih helper</span>
                        <span class="badge rounded-pill bg-primary" id="total-helper">0</span>
                    </button>
                </div>
            </div>

            @include('teknisi.partials.jam_per_orang', ['laporan' => $laporan])

            <div class="row mb-3">
                <label class="col-sm-2 col-form-label" for="fotos">Foto <span class="text-muted small d-block">(maks. 5MB/foto)</span></label>
                <div class="col-sm-10">
                    <input type="file" class="form-control" name="fotos[]" id="fotos" multiple accept="image/*" onchange="previewAndCompressImages()">
                    <div class="form-text">Foto besar otomatis dikecilkan sebelum diunggah.</div>
                    <div id="imagePreview" class="lk-foto mt-2"></div>
                    @if ($isEdit && $laporan->galeri->isNotEmpty())
                        <div class="small text-muted mt-3 mb-1">Foto tersimpan</div>
                        <div class="lk-foto" id="fotoTersimpan">
                            @foreach ($laporan->galeri as $foto)
                                <div class="image-container" data-foto-id="{{ $foto->id }}">
                                    <img src="{{ asset('storage/' . $foto->file_path) }}" alt="Dokumentasi" loading="lazy">
                                    <button class="delete-image-btn" type="button" title="Hapus foto" onclick="deleteImage({{ $foto->id }})">×</button>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>

            <div class="d-flex flex-wrap gap-2 mt-4 lk-aksi">
                @if ($pemilikLaporan)
                    <button type="submit" name="status" value="pending" class="btn btn-primary"><i class="bx bx-send me-1"></i> Post</button>
                @endif
                <button type="submit" name="status" value="draft" class="btn btn-secondary"><i class="bx bx-save me-1"></i> Draft</button>
                <a href="{{ route('laporan.index') }}" class="btn btn-outline-secondary">Batal</a>
            </div>

            @include('teknisi.partials.modal_laporan_kerja')
        </form>
    </div>
</div>
@endsection

@section('js')
@if (! $isEdit && ! empty($woLaporan))
    @include('teknisi.partials.isi_dari_work_order', ['wo' => $woLaporan])
@endif

<script>
(function () {
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    // ---------- barang keluar & barang kembali (logika sama, beda nama field) ----------
    function daftarBarang(cfg) {
        const tbody = () => $(cfg.tabel + ' tbody');
        function hitung() {
            let total = 0;
            tbody().find('tr').each(function () { total += parseInt($(this).find(cfg.input).val()) || 0; });
            $(cfg.total).text(total);
        }
        $(cfg.tombolTambah).on('click', function () {
            let id = $(cfg.select).val();
            if (!id) { alert(cfg.pesanKosong); return; }
            // kondisi (saklar Gudang v1.8): select kondisi (barang kembali) atau opsi "second:ID" (barang keluar
            // dari daftar barang second Gudang). Saklar mati = tidak ada keduanya = normal seperti dulu.
            const pilihKondisi = $(cfg.select + '_kondisi');
            const opsi = $(cfg.select + ' option:selected');
            let kondisi = pilihKondisi.length ? (pilihKondisi.val() || 'normal') : 'normal';
            if (String(id).indexOf('second:') === 0) { id = String(id).substring(7); kondisi = 'second'; }
            const kirimKondisi = cfg.kondisiAktif;
            const nama = (opsi.data('nama') || opsi.text()) + (kondisi !== 'normal' ? ' (' + kondisi + ')' : '');
            let ada = false;
            tbody().find('tr').each(function () {
                if (String($(this).data('barang-id')) === String(id) && String($(this).data('kondisi') || 'normal') === kondisi) {
                    ada = true;
                    const inp = $(this).find(cfg.input);
                    inp.val((parseInt(inp.val()) || 0) + 1).trigger('input');
                    return false;
                }
            });
            if (!ada) {
                tbody().append(
                    '<tr data-barang-id="' + esc(id) + '" data-kondisi="' + esc(kondisi) + '">' +
                        '<td>' + esc(nama) + '</td>' +
                        '<td><div class="input-group lk-qty">' +
                            '<button type="button" class="btn btn-outline-secondary ' + cfg.kurang + '">−</button>' +
                            '<input type="number" inputmode="numeric" class="form-control ' + cfg.input.substring(1) + '" value="1" min="1">' +
                            '<button type="button" class="btn btn-outline-secondary ' + cfg.tambah + '">+</button>' +
                        '</div>' +
                        '<input type="hidden" name="' + cfg.nama.ids + '" value="' + esc(id) + '">' +
                        '<input type="hidden" name="' + cfg.nama.jumlah + '" value="1">' +
                        '<input type="hidden" name="' + cfg.nama.oleh + '" value="">' +
                        (kirimKondisi ? '<input type="hidden" name="' + cfg.nama.kondisi + '" value="' + esc(kondisi) + '">' : '') + '</td>' +
                        '<td><button type="button" class="btn btn-sm btn-outline-danger ' + cfg.hapus + '"><i class="bx bx-trash"></i><span class="d-none d-sm-inline"> Hapus</span></button></td>' +
                    '</tr>');
            }
            hitung();
        });
        $(document).on('click', '.' + cfg.hapus, function () { $(this).closest('tr').remove(); hitung(); });
        $(document).on('input', cfg.input, function () {
            const v = parseInt($(this).val());
            if (!(v >= 1)) $(this).val(1);
            $(this).closest('tr').find('input[name="' + cfg.nama.jumlah + '"]').val(Math.max(1, v || 1));
            hitung();
        });
        $(document).on('click', '.' + cfg.tambah, function () {
            const inp = $(this).closest('tr').find(cfg.input);
            inp.val((parseInt(inp.val()) || 0) + 1).trigger('input');
        });
        $(document).on('click', '.' + cfg.kurang, function () {
            const tr = $(this).closest('tr');
            const inp = tr.find(cfg.input);
            const v = parseInt(inp.val()) || 1;
            if (v > 1) inp.val(v - 1).trigger('input'); else { tr.remove(); hitung(); }
        });
        $(cfg.tombolSimpan).on('click', function () { $(cfg.modal).modal('hide'); });
        $(cfg.modal).on('shown.bs.modal', function () { $(cfg.select).select2({ dropdownParent: $(cfg.modal), width: '100%' }); });
        hitung();
    }

    // ---------- tag teknisi & helper ----------
    function daftarOrang(cfg) {
        const tbody = () => $(cfg.tabel + ' tbody');
        const hitung = () => $(cfg.total).text(tbody().find('tr').length);
        $(cfg.tombolTambah).on('click', function () {
            const id = $(cfg.select).val();
            const nama = $(cfg.select + ' option:selected').text();
            if (!id) { alert(cfg.pesanKosong); return; }
            let ada = false;
            tbody().find('tr').each(function () { if (String($(this).data(cfg.dataKey)) === String(id)) { ada = true; return false; } });
            if (ada) { alert(cfg.pesanAda); return; }
            tbody().append(
                '<tr data-' + cfg.dataKey + '="' + esc(id) + '">' +
                    '<td>' + esc(nama) + '</td>' +
                    '<td class="text-end"><input type="hidden" name="' + cfg.nama + '" value="' + esc(id) + '">' +
                    '<button type="button" class="btn btn-sm btn-outline-danger ' + cfg.hapus + '"><i class="bx bx-trash"></i><span class="d-none d-sm-inline"> Hapus</span></button></td>' +
                '</tr>');
            hitung();
        });
        $(document).on('click', '.' + cfg.hapus, function () { $(this).closest('tr').remove(); hitung(); });
        $(cfg.tombolSimpan).on('click', function () { $(cfg.modal).modal('hide'); });
        hitung();
    }

    // ---------- tampil/sembunyi bagian khusus mitra ----------
    function sinkronJenis() {
        const mitra = $('#jenis_kegiatan').val() === 'mitra';
        $('#customer_input').toggle(mitra);
        $('#mitra_luar_input').toggle(mitra && $('#customer_id').val() === 'luar');
        $('#jenis_mitra_input').toggle(mitra);
        $('#barang_kembali').toggle(!mitra);
        // baris barang kembali tetap di form (tidak hilang bila kegiatan diganti lagi), tapi server mengabaikannya untuk mitra
        const sisaKembali = $('#daftar-barang-kembali tbody tr').length;
        $('#jumlah-kembali-mitra').text(sisaKembali);
        $('#peringatan-kembali-mitra').toggle(mitra && sisaKembali > 0);
    }

    $(function () {
        daftarBarang({
            modal: '#barangModal', tabel: '#daftar-barang', select: '#barang_id', total: '#total-barang',
            tombolTambah: '#btn-tambah-barang', tombolSimpan: '#btn-simpan-barang', input: '.jumlah-barang-input',
            tambah: 'btn-tambah-barang', kurang: 'btn-kurang-barang', hapus: 'btn-hapus-barang',
            nama: { ids: 'barang_ids[]', jumlah: 'jumlah[]', oleh: 'barang_oleh[]', kondisi: 'barang_kondisi[]' },
            kondisiAktif: @json((bool) config('api.kondisi_barang')),
            pesanKosong: 'Pilih barang terlebih dahulu!',
        });
        daftarBarang({
            modal: '#barangKembaliModal', tabel: '#daftar-barang-kembali', select: '#barang_kembali_id', total: '#total-barang-kembali',
            tombolTambah: '#btn-tambah-barang-kembali', tombolSimpan: '#btn-simpan-barang-kembali', input: '.jumlah-barang-input-kembali',
            tambah: 'btn-tambah-barang-kembali', kurang: 'btn-kurang-barang-kembali', hapus: 'btn-hapus-barang-kembali',
            nama: { ids: 'barang_kembali_ids[]', jumlah: 'jumlah_kembali[]', oleh: 'barang_kembali_oleh[]', kondisi: 'barang_kembali_kondisi[]' },
            kondisiAktif: @json((bool) config('api.kondisi_barang')),
            pesanKosong: 'Pilih barang kembali terlebih dahulu!',
        });
        daftarOrang({
            modal: '#teknisiModal', tabel: '#daftar-teknisi', select: '#teknisi_id', total: '#total-teknisi', dataKey: 'teknisi-id',
            tombolTambah: '#btn-tambah-teknisi', tombolSimpan: '#btn-simpan-teknisi', hapus: 'btn-hapus-teknisi', nama: 'teknisi_ids[]',
            pesanKosong: 'Pilih teknisi terlebih dahulu!', pesanAda: 'Teknisi sudah ditambahkan!',
        });
        daftarOrang({
            modal: '#helperModal', tabel: '#daftar-helper', select: '#helper_id', total: '#total-helper', dataKey: 'helper-id',
            tombolTambah: '#btn-tambah-helper', tombolSimpan: '#btn-simpan-helper', hapus: 'btn-hapus-helper', nama: 'helper_ids[]',
            pesanKosong: 'Pilih helper terlebih dahulu!', pesanAda: 'Helper sudah ditambahkan!',
        });

        $('#jenis_kegiatan').on('change', sinkronJenis);
        $('#customer_id').on('change', sinkronJenis);
        sinkronJenis();

        // cegah kirim dua kali (sinyal lemah di lapangan)
        $('#form-laporan').on('submit', function (e) {
            const tombol = e.originalEvent && e.originalEvent.submitter;
            if (this.dataset.terkirim === '1') { e.preventDefault(); return; }
            this.dataset.terkirim = '1';
            if (tombol) {
                // tombol yang di-disable tidak ikut terkirim: simpan nilai status di input tersembunyi
                $('<input type="hidden" name="status">').val(tombol.value).appendTo(this);
                setTimeout(() => $(this).find('button[type=submit]').prop('disabled', true), 0);
            }
        });
        // kembali lewat tombol Back (bfcache): aktifkan lagi tombol kirim
        window.addEventListener('pageshow', function () {
            const f = document.getElementById('form-laporan');
            f.dataset.terkirim = '';
            $(f).find('input[type=hidden][name=status]').remove();
            $(f).find('button[type=submit]').prop('disabled', false);
        });
    });
})();

// ---------- foto dokumentasi: kompres di browser lalu pratinjau ----------
let selectedFiles = new DataTransfer();
function previewAndCompressImages() {
    const input = document.getElementById('fotos');
    const files = Array.from(input.files);
    // input.files diganti dengan selectedFiles, jadi file lama tidak ikut terhitung dua kali
    input.files = selectedFiles.files;
    files.forEach(function (file) {
        if (file.size <= 350 * 1024 || !file.type.startsWith('image/')) {
            addFileToPreviewAndSelected(file);
            return;
        }
        const reader = new FileReader();
        reader.onload = function (e) {
            const img = new Image();
            img.onload = function () {
                const canvas = document.createElement('canvas');
                const ctx = canvas.getContext('2d');
                let width = img.width, height = img.height;
                const maxDimension = 1024;
                if (width > height && width > maxDimension) { height = Math.round(height * maxDimension / width); width = maxDimension; }
                else if (height >= width && height > maxDimension) { width = Math.round(width * maxDimension / height); height = maxDimension; }
                canvas.width = width;
                canvas.height = height;
                ctx.drawImage(img, 0, 0, width, height);
                const tipe = file.type === 'image/png' ? 'image/png' : 'image/jpeg';
                (function compress(quality) {
                    canvas.toBlob(function (blob) {
                        if (!blob) { addFileToPreviewAndSelected(file); return; }
                        if (blob.size <= 350 * 1024 || quality <= 0.1) {
                            addFileToPreviewAndSelected(new File([blob], file.name, { type: tipe }));
                        } else {
                            compress(quality - 0.05);
                        }
                    }, tipe, quality);
                })(0.9);
            };
            img.src = e.target.result;
        };
        reader.readAsDataURL(file);
    });
}
function addFileToPreviewAndSelected(file) {
    selectedFiles.items.add(file);
    document.getElementById('fotos').files = selectedFiles.files;
    const container = document.createElement('div');
    container.className = 'image-container';
    const img = document.createElement('img');
    img.src = URL.createObjectURL(file);
    container.appendChild(img);
    const hapus = document.createElement('button');
    hapus.type = 'button';
    hapus.textContent = '×';
    hapus.title = 'Batalkan foto';
    hapus.className = 'delete-image-btn';
    hapus.onclick = function () {
        for (let j = 0; j < selectedFiles.items.length; j++) {
            if (selectedFiles.items[j].getAsFile() === file) { selectedFiles.items.remove(j); break; }
        }
        document.getElementById('fotos').files = selectedFiles.files;
        container.remove();
    };
    container.appendChild(hapus);
    document.getElementById('imagePreview').appendChild(container);
}

@if ($isEdit)
// hapus foto yang sudah tersimpan
function deleteImage(imageId) {
    if (!confirm('Hapus foto ini?')) return;
    fetch(@json(url('/delete-image')) + '/' + imageId, {
        method: 'DELETE',
        headers: { 'X-CSRF-TOKEN': @json(csrf_token()), 'Accept': 'application/json' },
    })
    .then((r) => r.json())
    .then((data) => {
        if (data.success) {
            const el = document.querySelector('[data-foto-id="' + imageId + '"]');
            if (el) el.remove();
        } else {
            alert('Gagal menghapus gambar: ' + data.message);
        }
    })
    .catch((err) => { console.error(err); alert('Gagal menghapus gambar.'); });
}
@endif
</script>
@endsection
