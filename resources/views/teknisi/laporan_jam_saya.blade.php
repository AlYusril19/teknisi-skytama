{{--
  Bagian rekan yang di-tag di laporan milik PIC: hanya jam, waktu tunda, dan barangnya sendiri.
  Laporan utama hanya bisa diubah PIC.
--}}
@extends('layouts.app_sneat')

@section('title', 'Jam & barang saya')

@php $ikut = old('_token') ? (bool) old('sama_pic') : $samaPic; @endphp

@section('content')
<div class="mb-3">
    <a href="{{ route('laporan.index') }}" class="text-muted small"><i class="bx bx-chevron-left"></i> Laporan Kegiatan</a>
    <h4 class="fw-bold mb-0 mt-1">Jam & barang saya</h4>
</div>
<div class="card">
    <div class="card-header pb-3">
        <div class="fw-semibold">Laporan {{ $namaPic }} · <span class="text-capitalize">{{ $laporan->jenis_kegiatan }}</span></div>
        <div class="small">{{ \Carbon\Carbon::parse($laporan->tanggal_kegiatan)->format('d/m/Y') }} · {{ substr($laporan->jam_mulai, 0, 5) }}–{{ substr($laporan->jam_selesai, 0, 5) }}{{ $laporan->labelLewatHari() }}</div>
        <div class="small text-muted">{{ $laporan->alamat_kegiatan }} · {{ \Illuminate\Support\Str::limit($laporan->keterangan_kegiatan, 120) }}</div>
    </div>
    <div class="card-body">
        @if ($menunggu)
            <div class="alert alert-warning alert-tetap py-2">{{ $namaPic }} menunggu jam Anda. Laporan baru bisa dikirim ke admin setelah Anda menyimpan di sini.</div>
        @endif
        @if ($errors->any())
            <div class="alert alert-danger small"><ul class="mb-0 ps-3">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
        @endif
        <form method="POST" action="{{ route('laporan-jam-saya.update', $laporan->id) }}">
            @csrf
            <div class="form-check form-switch mb-3">
                <input class="form-check-input" type="checkbox" role="switch" value="1" id="sama_pic" name="sama_pic" @checked($ikut)>
                <label class="form-check-label" for="sama_pic">Jam dan tunda saya <strong>sama</strong> dengan {{ $namaPic }}</label>
            </div>

            <div id="jam-sendiri" class="{{ $ikut ? 'd-none' : '' }}">
                <div class="row g-2 mb-3">
                    <div class="col-12 col-md-4">
                        <label class="form-label small mb-0" for="tanggal_datang">Tanggal datang</label>
                        <input type="date" class="form-control" id="tanggal_datang" name="tanggal_datang" value="{{ old('tanggal_datang', $jam[0]->toDateString()) }}" required>
                    </div>
                    <div class="col-6 col-md-4">
                        <label class="form-label small mb-0" for="jam_datang">Jam datang</label>
                        <input type="time" class="form-control" id="jam_datang" name="jam_datang" value="{{ old('jam_datang', $jam[0]->format('H:i')) }}" required>
                    </div>
                    <div class="col-6 col-md-4">
                        <label class="form-label small mb-0" for="jam_pulang">Jam pulang</label>
                        <input type="time" class="form-control" id="jam_pulang" name="jam_pulang" value="{{ old('jam_pulang', $jam[1]->format('H:i')) }}" required>
                    </div>
                </div>
                <div class="mb-3">
                    @include('teknisi.partials.input_jeda', ['jeda' => $jeda, 'idTanggal' => 'tanggal_datang', 'idMulai' => 'jam_datang', 'idSelesai' => 'jam_pulang'])
                </div>
                {{-- hanya muncul bila pulang sebelum PIC --}}
                <div class="mb-3 d-none" id="blok-alasan">
                    <label class="form-label small mb-0" for="alasan">Alasan pulang lebih awal <span class="text-muted">(opsional)</span></label>
                    <input type="text" maxlength="250" class="form-control" id="alasan" name="alasan" value="{{ old('alasan', $alasan) }}" placeholder="mis. digantikan tim B">
                </div>
            </div>

            <hr class="my-3">
            <h6 class="mb-2">Barang yang saya keluarkan <span class="text-muted fw-normal small">(opsional)</span></h6>
            <input type="hidden" name="barang_saya" value="1">
            @include('teknisi.partials.barang_saya')

            <div class="d-flex gap-2 mt-2">
                <button type="submit" class="btn btn-primary flex-grow-1 flex-sm-grow-0">Simpan</button>
                <a href="{{ route('laporan.index') }}" class="btn btn-outline-secondary">Batal</a>
            </div>
        </form>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const saklar = document.getElementById('sama_pic'), isi = document.getElementById('jam-sendiri');
    const pulangPic = new Date(@json($pulangPic->format('Y-m-d\TH:i'))).getTime();
    const f = (id) => document.getElementById(id);
    function sinkronAlasan() {
        const datang = new Date(f('tanggal_datang').value + 'T' + f('jam_datang').value).getTime();
        let pulang = new Date(f('tanggal_datang').value + 'T' + f('jam_pulang').value).getTime();
        if (pulang <= datang) pulang += 86400000; // lewat tengah malam
        const lebihAwal = !saklar.checked && pulang < pulangPic; // isian belum lengkap (NaN) = tidak tampil
        f('blok-alasan').classList.toggle('d-none', !lebihAwal);
        f('alasan').disabled = !lebihAwal;
    }
    ['tanggal_datang', 'jam_datang', 'jam_pulang'].forEach((id) => f(id).addEventListener('input', sinkronAlasan));
    function terapkan() { // isian yang disembunyikan tidak ikut diperiksa browser / terkirim
        isi.classList.toggle('d-none', saklar.checked);
        isi.querySelectorAll('input, select').forEach((i) => { i.disabled = saklar.checked; });
        sinkronAlasan();
        if (!saklar.checked) document.getElementById('jam_datang').dispatchEvent(new Event('change', { bubbles: true }));
    }
    saklar.addEventListener('change', terapkan);
    setTimeout(terapkan);
});
</script>
@endsection