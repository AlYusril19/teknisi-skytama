@extends('layouts.app_sneat_admin')

@section('content')
@php
    $komp = \App\Services\Kpi\SkemaKpi::KOMPONEN;
    $keluarga = \App\Services\Kpi\SkemaKpi::KELUARGA;
    $kompLama = old('komponen', (array) $s->komponen);
    $peranLama = old('peran', (array) $s->peran);
    $nilaiLama = old('nilai', (array) $s->nilai);
@endphp
<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
    <div>
        <h4 class="fw-bold mb-1">{{ $s->exists ? 'Ubah skema ' . $s->nama : 'Skema KPI baru' }}</h4>
        <p class="text-muted mb-0">Perubahan berlaku untuk periode draf saat dihitung ulang; periode terkunci tidak berubah.</p>
    </div>
    <a href="{{ route('kpi-skema.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bx bx-arrow-back me-1"></i> Kembali</a>
</div>

@if ($errors->any())
    <div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
@endif

<form method="POST" action="{{ $s->exists ? route('kpi-skema.update', $s->id) : route('kpi-skema.store') }}">
    @csrf
    @if ($s->exists) @method('PUT') @endif
    <div class="row g-4">
        <div class="col-lg-5">
            <div class="card mb-4">
                <h5 class="card-header">Identitas & beban role</h5>
                <div class="card-body">
                    <div class="mb-3">
                        <label class="form-label" for="kode">Kode</label>
                        @if ($s->exists)
                            <input type="text" class="form-control" id="kode" value="{{ $s->kode }}" disabled>
                        @else
                            <input type="text" class="form-control" id="kode" name="kode" value="{{ old('kode') }}" maxlength="20" placeholder="mis. teknisi_senior" required>
                            <div class="form-text">Huruf, angka, - atau _. Tidak bisa diganti setelah dibuat.</div>
                        @endif
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="nama">Nama</label>
                        <input type="text" class="form-control" id="nama" name="nama" value="{{ old('nama', $s->nama) }}" maxlength="100" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="keterangan">Keterangan</label>
                        <textarea class="form-control" id="keterangan" name="keterangan" rows="2" maxlength="500">{{ old('keterangan', $s->keterangan) }}</textarea>
                    </div>
                    <div class="form-check form-switch mb-3">
                        <input type="hidden" name="aktif" value="0">
                        <input class="form-check-input" type="checkbox" id="aktif" name="aktif" value="1" @checked(old('aktif', $s->aktif))>
                        <label class="form-check-label" for="aktif">Aktif</label>
                    </div>
                    <label class="form-label">Dibebankan ke role</label>
                    @foreach ($peran as $kode => $nama)
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="peran[]" value="{{ $kode }}" id="peran_{{ $kode }}" @checked(in_array($kode, $peranLama, true))>
                            <label class="form-check-label" for="peran_{{ $kode }}">{{ $nama }}
                                @isset($dipakaiRole[$kode])<small class="text-muted">— sekarang di skema {{ $dipakaiRole[$kode] }}</small>@endisset</label>
                        </div>
                    @endforeach
                    <div class="form-text">Satu role hanya boleh di satu skema aktif. Orang tertentu bisa dipindah lewat pengecualian pengguna.</div>
                </div>
            </div>
        </div>

        <div class="col-lg-7">
            <div class="card mb-4">
                <h5 class="card-header">Tanggung jawab yang dinilai <small class="text-muted">(bobot, jumlah 100)</small></h5>
                <div class="card-body">
                    @foreach ($keluarga as $kel => $judulKel)
                        <div class="fw-semibold small text-uppercase text-muted mt-2 mb-2">{{ $judulKel }}</div>
                        @foreach ($komp as $k => $c)
                            @continue($c['keluarga'] !== $kel)
                            <div class="row g-2 align-items-center mb-2">
                                <div class="col-8">
                                    <label class="form-label mb-0" for="komp_{{ $k }}">{{ $c['label'] }}</label>
                                    <div class="form-text mt-0">{{ $c['ket'] }}</div>
                                </div>
                                <div class="col-4">
                                    <input type="number" step="any" min="0" max="100" class="form-control form-control-sm bobot" id="komp_{{ $k }}" name="komponen[{{ $k }}]" value="{{ $kompLama[$k] ?? '' }}" placeholder="0 = tidak dinilai">
                                </div>
                            </div>
                        @endforeach
                    @endforeach
                    <div class="mt-3">Jumlah bobot: <strong id="jumlahBobot">0</strong> / 100</div>
                    <div class="form-text">Pengurangan & bonus mengikuti tanggung jawab yang dipilih: pekerjaan lapangan (telat ambil, dibuka kembali, revisi, kerja luar jam kerja),
                        tugas kantor (telat menindak, tugas terlewat dibagi ke yang bertugas kantor, kerja luar jam kantor), kehadiran (telat absen, tidak hadir, lupa pulang, pulang cepat, bonus datang awal & urgensi). Aduan mitra yang terbukti selalu mengurangi.</div>
                </div>
            </div>

            <div class="card">
                <h5 class="card-header">Aturan nilai khusus <small class="text-muted">(kosong = ikut nilai bawaan)</small></h5>
                <div class="card-body">
                    @foreach (\App\Services\Kpi\SkemaKpi::NILAI as $judul => $kunci)
                        <div class="fw-semibold small text-uppercase text-muted mt-2 mb-2">{{ $judul }}</div>
                        <div class="row g-2">
                            @foreach ($kunci as $k)
                                <div class="col-sm-6">
                                    <label class="form-label small mb-0" for="nilai_{{ $k }}">{{ $label[$k] ?? $k }}</label>
                                    <input type="number" step="any" min="0" class="form-control form-control-sm" id="nilai_{{ $k }}" name="nilai[{{ $k }}]" value="{{ $nilaiLama[$k] ?? '' }}" placeholder="bawaan: {{ $global[$k] ?? '-' }}">
                                </div>
                            @endforeach
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>
    <button class="btn btn-primary mt-4"><i class="bx bx-save me-1"></i> Simpan skema</button>
</form>

<script>
    (function () {
        const isi = () => {
            let t = 0;
            document.querySelectorAll('.bobot').forEach(i => t += parseFloat(i.value) || 0);
            const el = document.getElementById('jumlahBobot');
            el.textContent = Math.round(t * 100) / 100;
            el.className = Math.abs(t - 100) < 0.01 ? 'text-success' : 'text-danger';
        };
        document.querySelectorAll('.bobot').forEach(i => i.addEventListener('input', isi));
        isi();
    })();
</script>
@endsection
