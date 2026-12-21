@extends('layouts.app_sneat')

@section('content')
@php
    $tglAwal = old('tanggal_datang', $jamAwal ? $jamAwal[0]->toDateString() : (now()->toDateString() <= \Carbon\Carbon::parse($laporan->tanggal_kegiatan)->addDays(\App\Models\LaporanKerja::MAKS_HARI)->toDateString() && now()->toDateString() >= \Carbon\Carbon::parse($laporan->tanggal_kegiatan)->toDateString() ? now()->toDateString() : \Carbon\Carbon::parse($laporan->tanggal_kegiatan)->toDateString()));
@endphp
<div class="card">
    <div class="card-header">
        <h5 class="mb-1">Gabung ke laporan {{ $namaPic }}</h5>
        <div class="small text-capitalize">{{ $laporan->jenis_kegiatan }} · {{ \Carbon\Carbon::parse($laporan->tanggal_kegiatan)->format('d/m/Y') }} · {{ substr($laporan->jam_mulai, 0, 5) }}–{{ substr($laporan->jam_selesai, 0, 5) }}</div>
        <div class="small text-muted">{{ $laporan->alamat_kegiatan }} — {{ \Illuminate\Support\Str::limit($laporan->keterangan_kegiatan, 120) }}</div>
        @include('admin.partials.garis_waktu_tim', ['garisWaktu' => $garisWaktu])
    </div>
    <div class="card-body">
        <form method="POST" action="{{ route('laporan-gabung.store', $laporan->id) }}">
            @csrf
            <h6 class="mb-2">1. Jam Anda</h6>
            <div class="row g-2 mb-3">
                <div class="col-12 col-md-4">
                    <label class="form-label small mb-0" for="tanggal_datang">Tanggal datang</label>
                    <input type="date" class="form-control" id="tanggal_datang" name="tanggal_datang" value="{{ $tglAwal }}" required>
                </div>
                <div class="col-6 col-md-4">
                    <label class="form-label small mb-0" for="jam_datang">Jam datang</label>
                    <input type="time" class="form-control" id="jam_datang" name="jam_datang" value="{{ old('jam_datang', $jamAwal ? $jamAwal[0]->format('H:i') : '') }}" required>
                </div>
                <div class="col-6 col-md-4">
                    <label class="form-label small mb-0" for="jam_pulang">Jam pulang</label>
                    <input type="time" class="form-control" id="jam_pulang" name="jam_pulang" value="{{ old('jam_pulang', $jamAwal ? $jamAwal[1]->format('H:i') : '') }}" required>
                    <div class="form-text">Lewat tengah malam otomatis dihitung hari berikutnya.</div>
                </div>
            </div>

            <div class="form-check mb-1">
                <input class="form-check-input" type="checkbox" value="1" id="menggantikan" name="menggantikan" {{ old('menggantikan') ? 'checked' : '' }}>
                <label class="form-check-label" for="menggantikan">Kami <strong>menggantikan</strong> tim sebelumnya (serah terima)</label>
            </div>
            <div class="mb-3" id="alasan-wrap" style="{{ old('menggantikan') ? '' : 'display:none' }}">
                <input type="text" maxlength="250" class="form-control" name="alasan_serah_terima" value="{{ old('alasan_serah_terima') }}" placeholder="Alasan tim sebelumnya pulang, mis. lembur terlalu lama">
                <div class="form-text">Dicatat pada anggota tim sebelumnya yang pulang lebih dulu.</div>
            </div>

            <h6 class="mb-2">2. Rekan setim yang ikut <span class="text-muted fw-normal small">(jamnya sama dengan Anda)</span></h6>
            <div class="row g-2 mb-3">
                @if (session('user_role') !== 'magang')
                <div class="col-12 col-md-6">
                    <select name="teknisi_ids[]" class="form-select pilih-banyak" multiple data-placeholder="Teknisi">
                        @foreach ($teknisi as $t)
                            <option value="{{ $t['id'] }}" {{ in_array((string) $t['id'], (array) old('teknisi_ids', [])) ? 'selected' : '' }}>{{ $t['name'] }}</option>
                        @endforeach
                    </select>
                </div>
                @endif
                <div class="col-12 col-md-6">
                    <select name="helper_ids[]" class="form-select pilih-banyak" multiple data-placeholder="Helper">
                        @foreach ($helper as $h)
                            <option value="{{ $h['id'] }}" {{ in_array((string) $h['id'], (array) old('helper_ids', [])) ? 'selected' : '' }}>{{ $h['name'] }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            @if ($kendaraans->isNotEmpty())
                <div class="mb-3">
                    <label class="form-label small mb-0" for="kendaraan_id">Kendaraan yang Anda bawa</label>
                    <select name="kendaraan_id" id="kendaraan_id" class="form-select">
                        <option value="">Bersama (ikut kendaraan rekan)</option>
                        @foreach ($kendaraans as $k)
                            <option value="{{ $k->id }}" {{ (string) old('kendaraan_id') === (string) $k->id ? 'selected' : '' }}>{{ $k->nama }} ({{ $k->jenis }})</option>
                        @endforeach
                    </select>
                    <div class="form-text">Kendaraan yang sudah dibawa orang lain di laporan ini otomatis dicatat Bersama (tidak dihitung dua kali).</div>
                </div>
            @endif

            <h6 class="mb-2">3. Barang yang Anda keluarkan <span class="text-muted fw-normal small">(opsional, tercatat atas nama Anda)</span></h6>
            @if ($sudahIkut)
                <div class="alert alert-warning small py-1">Barang yang Anda isi di sini <strong>ditambahkan</strong> ke laporan. Jangan isi ulang barang yang sudah tercatat.</div>
            @endif
            <div id="barang-keluar" class="d-flex flex-column gap-2 mb-1"></div>
            <button type="button" class="btn btn-sm btn-outline-info mb-3" data-tambah="keluar"><i class="bx bx-plus"></i> Barang keluar</button>

            @if ($laporan->jenis_kegiatan !== 'mitra') {{-- kegiatan mitra tidak memakai barang kembali --}}
            <div id="barang-kembali" class="d-flex flex-column gap-2 mb-1"></div>
            <button type="button" class="btn btn-sm btn-outline-warning mb-4" data-tambah="kembali"><i class="bx bx-plus"></i> Barang kembali</button>
            @else
            <div class="mb-4"></div>
            @endif

            <div>
                <button type="submit" class="btn btn-primary">Gabung</button>
                <a href="{{ route('laporan-gabung.index') }}" class="btn btn-secondary">Batal</a>
            </div>
        </form>
    </div>
</div>

<template id="tpl-keluar">
    <div class="input-group">
        <select name="barang_ids[]" class="form-select pilih-barang" required>
            <option value="">Pilih barang</option>
            @foreach ($barangs as $b)
                <option value="{{ $b['id'] }}">{{ $b['nama_barang'] }}{{ isset($b['stok']) ? ' (stok ' . $b['stok'] . ')' : '' }}</option>
            @endforeach
            @if (config('api.kondisi_barang') && ! empty($barangsSecond))
                {{-- Gudang v1.8: nilai "second:ID" dipecah GabungLaporanController::barang --}}
                <optgroup label="Barang second (bekas layak pakai)">
                    @foreach ($barangsSecond as $b)
                        <option value="second:{{ $b['id'] }}">{{ $b['nama_barang'] }} (second, stok {{ $b['stok_second'] ?? 0 }})</option>
                    @endforeach
                </optgroup>
            @endif
        </select>
        <input type="number" name="jumlah[]" class="form-control" value="1" min="1" style="max-width: 80px;">
        <button type="button" class="btn btn-outline-danger hapus-baris">×</button>
    </div>
</template>
<template id="tpl-kembali">
    <div class="input-group">
        <select name="barang_kembali_ids[]" class="form-select pilih-barang" required>
            <option value="">Pilih barang kembali</option>
            @foreach ($barangsKembali as $b)
                <option value="{{ $b['id'] }}">{{ $b['nama_barang'] }}</option>
            @endforeach
        </select>
        @if (config('api.kondisi_barang'))
            <select name="barang_kembali_kondisi[]" class="form-select" style="max-width: 190px;" aria-label="Kondisi barang kembali">
                @foreach (\App\Services\KehadiranLaporan::KONDISI_KEMBALI as $nilai => $label)
                    <option value="{{ $nilai }}">{{ $label }}</option>
                @endforeach
            </select>
        @endif
        <input type="number" name="jumlah_kembali[]" class="form-control" value="1" min="1" style="max-width: 80px;">
        <button type="button" class="btn btn-outline-danger hapus-baris">×</button>
    </div>
</template>
@endsection

@section('js')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const pakaiSelect2 = window.jQuery && jQuery.fn.select2;
    if (pakaiSelect2) {
        jQuery('.pilih-banyak').each(function () { jQuery(this).select2({ placeholder: this.dataset.placeholder, width: '100%' }); });
    }
    document.querySelectorAll('[data-tambah]').forEach((btn) => btn.addEventListener('click', function () {
        const jenis = this.dataset.tambah;
        const baris = document.getElementById('tpl-' + jenis).content.firstElementChild.cloneNode(true);
        document.getElementById('barang-' + jenis).appendChild(baris);
        if (pakaiSelect2) jQuery(baris).find('.pilih-barang').select2({ width: 'resolve', dropdownAutoWidth: true });
    }));
    document.addEventListener('click', function (e) {
        if (e.target.closest('.hapus-baris')) e.target.closest('.input-group').remove();
    });
    const cek = document.getElementById('menggantikan');
    cek.addEventListener('change', () => { document.getElementById('alasan-wrap').style.display = cek.checked ? '' : 'none'; });
});
</script>
@endsection
