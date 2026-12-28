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
    @media (max-width: 575.98px) {
        .lk-aksi .btn { flex: 1 1 0; }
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
    <p class="text-muted mb-0 mt-1 d-none d-sm-block">Isi kegiatan, waktu, barang, tim, dan foto. <strong>Post</strong> mengirim ke admin untuk diperiksa; <strong>Draft</strong> menyimpan tanpa mengirim.</p>
</div>

<div class="card">
    <div class="card-body">
        <form method="POST" action="{{ $isEdit ? route('laporan.update', $laporan->id) : route('laporan.store') }}" enctype="multipart/form-data" id="form-laporan">
            @csrf
            @if ($isEdit)
                @method('PUT')
                <input type="hidden" name="barang_rekan_versi" value="{{ old('barang_rekan_versi', \App\Services\KehadiranLaporan::versiBarangRekan($laporan)) }}">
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

            {{-- satu baris; kegiatan mitra tanpa barang kembali, tombol keluar melebar sendiri --}}
            <div class="row mb-3">
                <label class="col-sm-2 col-form-label">Barang</label>
                <div class="col-sm-10">
                    <div class="row g-2">
                        <div class="col">
                            <button type="button" class="btn btn-outline-primary lk-pilih w-100" data-bs-toggle="modal" data-bs-target="#barangModal" aria-label="Pilih barang keluar">
                                <span><i class="bx bx-cart me-1"></i> Keluar</span>
                                <span class="badge rounded-pill bg-primary" id="total-barang">0</span>
                            </button>
                        </div>
                        <div class="col" id="barang_kembali">
                            <button type="button" class="btn btn-outline-warning lk-pilih w-100" data-bs-toggle="modal" data-bs-target="#barangKembaliModal" aria-label="Pilih barang kembali">
                                <span><i class="bx bx-undo me-1"></i> Kembali</span>
                                <span class="badge rounded-pill bg-warning" id="total-barang-kembali">0</span>
                            </button>
                        </div>
                    </div>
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

            <div class="row mb-3">
                <label class="col-sm-2 col-form-label" for="tanggal_kegiatan">Tanggal Kegiatan</label>
                <div class="col-sm-10">
                    <input type="date" class="form-control" id="tanggal_kegiatan" name="tanggal_kegiatan" required
                        value="{{ old('tanggal_kegiatan', $laporan->tanggal_kegiatan ?? now()->toDateString()) }}">
                </div>
            </div>
            <div class="row mb-3">
                <label class="col-sm-2 col-form-label d-none d-sm-block" for="jam_mulai">Jam</label>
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
            @if (\App\Services\JedaLaporan::tersedia())
            <div class="row mb-3">
                <label class="col-sm-2 col-form-label d-none d-sm-block">Tunda / break</label>
                <div class="col-sm-10">
                    @include('teknisi.partials.input_jeda', [
                        'jeda' => $isEdit ? \App\Services\JedaLaporan::untukForm(\App\Services\JedaLaporan::baris($laporan)->whereNull('user_id'))
                            : (($woLaporan ?? null) ? \App\Services\JedaLaporan::untukForm(collect(\App\Services\LaporanDariWorkOrder::jamKerja($woLaporan)['jeda'])->map(fn ($j) => (object) $j)) : []),
                        'idTanggal' => 'tanggal_kegiatan', 'idMulai' => 'jam_mulai', 'idSelesai' => 'jam_selesai', 'idTanggalSelesai' => 'tanggal_selesai',
                    ])
                </div>
            </div>
            @endif
            @php $ketDariWo = \App\Services\ProgresWorkOrder::aktif() ? ($woAsal ?? null) ?: ($woLaporan ?? null) : null; @endphp
            <div class="row mb-3">
                <label class="col-sm-2 col-form-label" for="keterangan_kegiatan">Keterangan</label>
                <div class="col-sm-10">
                    <textarea class="form-control" id="keterangan_kegiatan" name="keterangan_kegiatan" rows="3" @if ($ketDariWo) style="field-sizing: content; min-height: 8rem" @endif required>{{ old('keterangan_kegiatan', $laporan->keterangan_kegiatan ?? '') }}</textarea>
                    @if ($ketDariWo)<div class="form-text">Terisi dari catatan work order. Tambahkan keterangan bila masih perlu.</div>@endif
                </div>
            </div>
            <div class="row mb-3">
                @php
                    // laporan dari WO: alamat mengikuti WO (teks ringkas); kolom ketik hanya muncul lewat "Ubah"
                    $woAlamat = $isEdit ? ($woAsal ?? null) : ($woLaporan ?? null);
                    $alamatWo = $woAlamat ? $woAlamat->alamatLaporan() : null;
                    $nilaiAlamat = old('alamat_kegiatan', $laporan->alamat_kegiatan ?? '');
                    $ikutWo = $alamatWo && (old('_token') ? (bool) old('alamat_ikut_wo') : (trim((string) $nilaiAlamat) === '' || trim((string) $nilaiAlamat) === $alamatWo));
                @endphp
                <label class="col-sm-2 col-form-label" for="alamat_kegiatan">Alamat</label>
                <div class="col-sm-10">
                    @if ($alamatWo)
                        <input type="hidden" name="alamat_ikut_wo" id="alamat_ikut_wo" value="1" @disabled(! $ikutWo)>
                        <div id="alamat-wo" class="d-flex align-items-start gap-2 pt-1 {{ $ikutWo ? '' : 'd-none' }}">
                            <i class="bx bx-map-pin mt-1 text-primary"></i>
                            <div class="flex-grow-1 min-w-0 text-break">{{ $alamatWo }}<div class="small text-muted">Mengikuti {{ $woAlamat->nomor }}</div></div>
                            <button type="button" class="btn btn-sm btn-outline-secondary flex-shrink-0" id="alamat-ubah">Ubah</button>
                        </div>
                    @endif
                    <input type="text" class="form-control {{ $ikutWo ? 'd-none' : '' }}" id="alamat_kegiatan" name="alamat_kegiatan" required value="{{ $ikutWo ? $alamatWo : $nilaiAlamat }}">
                    @if ($alamatWo)
                        <button type="button" class="btn btn-link btn-sm p-0 mt-1 {{ $ikutWo ? 'd-none' : '' }}" id="alamat-ikuti">Pakai alamat {{ $woAlamat->nomor }}</button>
                    @endif
                </div>
            </div>

            @include('teknisi.partials.kendaraan_per_orang')

            {{-- rekan: satu tombol dulu, pilihan teknisi & helper baru muncul saat diperlukan (atau bila sudah ada yang di-tag) --}}
            @php $adaRekan = count($existingTeknisi) || count($existingHelper); @endphp
            <div class="row mb-3" id="rekan_input">
                <label class="col-sm-2 col-form-label d-none d-sm-block">Rekan</label>
                <div class="col-sm-10">
                    <button type="button" class="btn btn-outline-primary lk-pilih {{ $adaRekan ? 'd-none' : '' }}" id="btn-tambah-rekan" aria-expanded="false" aria-controls="pilihan-rekan">
                        <span><i class="bx bx-user-plus me-1"></i> Tambah rekan</span>
                    </button>
                    <div class="row g-2 {{ $adaRekan ? '' : 'd-none' }}" id="pilihan-rekan">
                        @if ($bolehTagTeknisi)
                            <div class="col-6 col-sm-auto">
                                <button type="button" class="btn btn-outline-primary lk-pilih" data-bs-toggle="modal" data-bs-target="#teknisiModal" aria-label="Pilih teknisi">
                                    <span><i class="bx bx-user-plus me-1"></i> Teknisi</span>
                                    <span class="badge rounded-pill bg-primary" id="total-teknisi">0</span>
                                </button>
                            </div>
                        @endif
                        <div class="col-6 col-sm-auto">
                            <button type="button" class="btn btn-outline-primary lk-pilih" data-bs-toggle="modal" data-bs-target="#helperModal" aria-label="Pilih helper">
                                <span><i class="bx bx-user-plus me-1"></i> Helper</span>
                                <span class="badge rounded-pill bg-primary" id="total-helper">0</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            @include('teknisi.partials.jam_per_orang', ['laporan' => $laporan])

            <div class="row mb-3">
                <label class="col-sm-2 col-form-label" for="fotos">Foto <span class="text-muted small d-block">(maks. 5MB/foto)</span></label>
                <div class="col-sm-10">
                    <input type="file" class="form-control" name="fotos[]" id="fotos" multiple accept="image/*" onchange="previewAndCompressImages()">
                    <div class="form-text">Foto besar otomatis dikecilkan sebelum diunggah.@if (! $isEdit && $ketDariWo && $ketDariWo->log->contains(fn ($l) => $l->foto)) Foto dari work order otomatis ikut masuk ke laporan ini.@endif</div>
                    <div id="imagePreview" class="lk-foto mt-2"></div>
                    @if ($isEdit && $laporan->galeri->isNotEmpty())
                        <div class="small text-muted mt-3 mb-1">Foto tersimpan</div>
                        <div class="lk-foto" id="fotoTersimpan" data-foto-grup>
                            @foreach ($laporan->galeri as $foto)
                                <div class="image-container" data-foto-id="{{ $foto->id }}">
                                    <a href="{{ asset('storage/' . $foto->file_path) }}" target="_blank" rel="noopener" data-foto class="d-block h-100"><img src="{{ asset('storage/' . $foto->file_path) }}" alt="Dokumentasi" loading="lazy"></a>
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

        // alamat dari WO: "Ubah" membuka kolom ketik, "Pakai alamat WO" kembali mengikuti WO
        function alamatIkutWo(ikut) {
            $('#alamat_ikut_wo').prop('disabled', !ikut);
            $('#alamat-wo').toggleClass('d-none', !ikut);
            $('#alamat_kegiatan, #alamat-ikuti').toggleClass('d-none', ikut);
            if (ikut) $('#alamat_kegiatan').val(@json($alamatWo ?? '')); else $('#alamat_kegiatan').trigger('focus');
        }
        $('#alamat-ubah').on('click', () => alamatIkutWo(false));
        $('#alamat-ikuti').on('click', () => alamatIkutWo(true));

        $('#btn-tambah-rekan').on('click', function () {
            $(this).addClass('d-none');
            $('#pilihan-rekan').removeClass('d-none').find('button').first().trigger('focus');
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
@includeWhen(\App\Services\IsianLaporan::aktif(), 'teknisi.partials.simpan_isian', ['mode' => 'form'])
@endsection
