@extends('layouts.app_sneat_admin')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
    <div>
        <h4 class="fw-bold mb-1">{{ $aduan->nomor }} {!! $aduan->badgeStatus() !!}</h4>
        <p class="text-muted mb-0">Dari mitra {{ $aduan->mitra_nama }} · {{ $aduan->created_at->format('d-m-Y H:i') }}</p>
    </div>
    <a href="{{ route('aduan.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bx bx-arrow-back me-1"></i> Kembali</a>
</div>

<div class="row g-4">
    <div class="col-lg-7">
        <div class="card mb-4">
            <h5 class="card-header">{{ \App\Models\AduanMitra::KATEGORI[$aduan->kategori] ?? $aduan->kategori }}
                <span class="badge bg-label-info ms-1">dugaan mitra: {{ \App\Models\AduanMitra::DUGAAN[$aduan->dugaan] ?? $aduan->dugaan }}</span></h5>
            <div class="card-body">
                <div style="white-space: pre-line">{{ $aduan->isi }}</div>
                <hr>
                @if ($aduan->penagihan)
                    <div>Tagihan {{ $aduan->penagihan->tanggal_tagihan }} ({{ $aduan->penagihan->status }})
                        @if (punyaIzin('penagihan'))<a href="{{ route('penagihan-admin.show', $aduan->penagihan_id) }}">buka tagihan</a>@endif
                        · {{ $aduan->penagihan->laporan_kerja->count() }} laporan kerja</div>
                @endif
                @if ($aduan->laporan)
                    <div>Laporan kerja {{ $aduan->laporan->tanggal_kegiatan }} · {{ $aduan->laporan->jenis_kegiatan }}
                        @if (punyaIzin('laporan.lihat'))<a href="{{ route('laporan-admin.show', $aduan->laporan_kerja_id) }}">buka laporan</a>@endif</div>
                @endif
            </div>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="card">
            <h5 class="card-header">Keputusan</h5>
            <div class="card-body">
                @if ($aduan->terbuka())
                    @if ($aduan->status === 'baru')
                        <form method="POST" action="{{ route('aduan.proses', $aduan->id) }}" class="mb-3">
                            @csrf
                            <button class="btn btn-sm btn-outline-warning w-100">Tandai sedang diperiksa (mitra dikabari)</button>
                        </form>
                    @endif
                    <form method="POST" action="{{ route('aduan.putuskan', $aduan->id) }}">
                        @csrf
                        <div class="mb-2">
                            <div class="form-check"><input class="form-check-input" type="radio" name="keputusan" value="diterima" id="kpTerima" {{ old('keputusan') === 'diterima' ? 'checked' : '' }} required><label class="form-check-label" for="kpTerima">Diterima: memang ada kesalahan</label></div>
                            <div class="form-check"><input class="form-check-input" type="radio" name="keputusan" value="ditolak" id="kpTolak" {{ old('keputusan') === 'ditolak' ? 'checked' : '' }}><label class="form-check-label" for="kpTolak">Ditolak: tidak ada kesalahan</label></div>
                        </div>
                        <div class="mb-2">
                            <label class="form-label small" for="pelanggar_id">Yang bersalah (bila diterima)</label>
                            <select class="form-select form-select-sm" id="pelanggar_id" name="pelanggar_id">
                                <option value="">Pilih petugas</option>
                                @if ($calon['teknisi']->isNotEmpty())
                                    <optgroup label="Teknisi laporan">@foreach ($calon['teknisi'] as $u)<option value="{{ $u->id }}">{{ $u->name }} ({{ $u->role }})</option>@endforeach</optgroup>
                                @endif
                                @if ($calon['pembuat_tagihan']->isNotEmpty())
                                    <optgroup label="Pembuat tagihan">@foreach ($calon['pembuat_tagihan'] as $u)<option value="{{ $u->id }}">{{ $u->name }} ({{ $u->role }})</option>@endforeach</optgroup>
                                @endif
                                <optgroup label="Semua petugas">@foreach ($calon['semua'] as $u)<option value="{{ $u->id }}" @disabled($u->id == session('user_id'))>{{ $u->name }} ({{ $u->role }}){{ $u->id == session('user_id') ? ' — Anda' : '' }}</option>@endforeach</optgroup>
                            </select>
                            <div class="form-text">Teknisi (staff / magang) masuk KPI teknisi; selain itu masuk KPI operator. Kesalahan Anda sendiri harus diputuskan admin lain.</div>
                        </div>
                        <textarea class="form-control form-control-sm mb-2" name="keputusan_catatan" rows="3" maxlength="2000" required placeholder="hasil pemeriksaan (dikirim ke mitra), mis. jam lembur dikoreksi dari 4 jam menjadi 1 jam">{{ old('keputusan_catatan') }}</textarea>
                        <button class="btn btn-primary w-100">Simpan keputusan</button>
                    </form>
                    <div class="small text-muted mt-2">Koreksi angka tagihannya tetap dilakukan di menu Penagihan / laporan seperti biasa.</div>
                @else
                    <p class="mb-1"><strong>{{ \App\Models\AduanMitra::STATUS[$aduan->status] }}</strong> · {{ $aduan->diputuskan_at?->format('d-m-Y H:i') }}</p>
                    @if ($aduan->pelanggar_nama)<p class="mb-1">Kesalahan: {{ $aduan->pelanggar_nama }} (KPI {{ $aduan->pelanggar_kelompok }})</p>@endif
                    <div style="white-space: pre-line">{{ $aduan->keputusan_catatan }}</div>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection
