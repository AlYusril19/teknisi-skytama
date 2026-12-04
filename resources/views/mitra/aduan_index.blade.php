@extends('layouts.app_sneat_mitra')

@section('content')
<h4 class="fw-bold mb-1">Aduan Kejanggalan</h4>
<p class="text-muted mb-4">Laporkan bila hitungan tagihan atau pekerjaan teknisi terasa janggal. Admin akan memeriksa dan menjawab; bila terbukti, kesalahan dicatat ke penilaian kinerja petugas yang bersangkutan.</p>

<div class="row g-4">
    <div class="col-lg-5">
        <div class="card">
            <h5 class="card-header">Ajukan aduan</h5>
            <div class="card-body">
                <form method="POST" action="{{ route('aduan-mitra.store') }}">
                    @csrf
                    <div class="mb-3">
                        <label class="form-label" for="penagihan_id">Tagihan</label>
                        <select class="form-select" id="penagihan_id" name="penagihan_id">
                            <option value="">— tidak terkait tagihan —</option>
                            @foreach ($penagihan as $t)
                                <option value="{{ $t->id }}" {{ (int) old('penagihan_id', $pilihPenagihan) === $t->id ? 'selected' : '' }}>Tagihan {{ $t->tanggal_tagihan }} ({{ $t->status }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="laporan_kerja_id">Laporan kerja (opsional)</label>
                        <select class="form-select" id="laporan_kerja_id" name="laporan_kerja_id">
                            <option value="">— semua / tidak spesifik —</option>
                            @foreach ($laporan as $l)
                                <option value="{{ $l->id }}" {{ (int) old('laporan_kerja_id', $pilihLaporan ?? 0) === $l->id ? 'selected' : '' }}>{{ $l->tanggal_kegiatan }} · {{ $l->jenis_kegiatan === 'mitra' ? \App\Models\LaporanKerja::labelJenisMitra($l->jenis_pekerjaan_mitra) : \Illuminate\Support\Str::limit($l->jenis_kegiatan, 40) }} · {{ \Illuminate\Support\Str::limit($l->keterangan_kegiatan, 40) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="kategori">Kejanggalan</label>
                        <select class="form-select" id="kategori" name="kategori" required>
                            @foreach (\App\Models\AduanMitra::KATEGORI as $k => $v)<option value="{{ $k }}" {{ old('kategori') === $k ? 'selected' : '' }}>{{ $v }}</option>@endforeach
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label d-block">Menurut Anda, kesalahan dari</label>
                        @foreach (\App\Models\AduanMitra::DUGAAN as $k => $v)
                            <div class="form-check form-check-inline">
                                <input class="form-check-input" type="radio" name="dugaan" id="dugaan_{{ $k }}" value="{{ $k }}" {{ old('dugaan', 'tidak_tahu') === $k ? 'checked' : '' }}>
                                <label class="form-check-label" for="dugaan_{{ $k }}">{{ $v }}</label>
                            </div>
                        @endforeach
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="isi">Penjelasan</label>
                        <textarea class="form-control" id="isi" name="isi" rows="4" maxlength="3000" required placeholder="mis. jam lembur tanggal 12 tertulis 4 jam, padahal teknisi pulang jam 18.00">{{ old('isi') }}</textarea>
                    </div>
                    <button class="btn btn-danger w-100"><i class="bx bx-send me-1"></i> Kirim aduan</button>
                </form>
            </div>
        </div>
    </div>
    <div class="col-lg-7">
        <div class="card">
            <h5 class="card-header">Aduan saya</h5>
            <div class="table-responsive">
                <table class="table">
                    <thead><tr><th>Nomor</th><th>Kejanggalan</th><th>Status</th></tr></thead>
                    <tbody>
                        @forelse ($aduan as $a)
                            <tr>
                                <td class="small">{{ $a->nomor }}<div class="text-muted">{{ $a->created_at->format('d-m-Y H:i') }}</div></td>
                                <td class="small">
                                    <strong>{{ \App\Models\AduanMitra::KATEGORI[$a->kategori] ?? $a->kategori }}</strong>
                                    @if ($a->penagihan) · tagihan {{ $a->penagihan->tanggal_tagihan }} @endif
                                    @if ($a->laporan) · laporan {{ $a->laporan->tanggal_kegiatan }} @endif
                                    <div class="text-muted">{{ \Illuminate\Support\Str::limit($a->isi, 120) }}</div>
                                    @if ($a->keputusan_catatan)<div class="mt-1"><strong>Jawaban admin:</strong> {{ $a->keputusan_catatan }}</div>@endif
                                </td>
                                <td>{!! $a->badgeStatus() !!}</td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="text-center text-muted">Belum ada aduan.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="card-body py-2">{{ $aduan->links('pagination::bootstrap-5') }}</div>
        </div>
    </div>
</div>
@endsection
