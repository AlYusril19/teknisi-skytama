@extends('layouts.app_sneat_admin')

@section('title', 'Periode Kerja')

@section('content')
@php $tgl = fn ($d, $f = 'j M Y') => $d->copy()->locale('id')->translatedFormat($f); @endphp
<h4 class="fw-bold mb-1">Periode Kerja</h4>
<p class="text-muted mb-4">Rentang tanggal untuk rekap laporan, jam kerja, dan lembur di dashboard admin dan teknisi. Tagihan, gaji, KPI, dan absensi tidak ikut berubah.</p>

@if ($errors->any())
    <div class="alert alert-danger">{{ $errors->first() }}</div>
@endif

@foreach ($menunggu as $a)
    <div class="card mb-4 border border-warning" id="pengajuan-{{ $a->id }}">
        <div class="card-body">
            <div class="d-flex flex-wrap justify-content-between gap-2 mb-1">
                <h5 class="mb-0">{{ $a->judul() }}</h5>
                <span class="badge bg-label-warning align-self-start">Menunggu persetujuan</span>
            </div>
            <p class="mb-2">Alasan: {{ $a->alasan }}<br><small class="text-muted">Diajukan {{ $a->diajukan_nama ?? '-' }}, {{ $tgl($a->created_at, 'j M Y H:i') }}. Periode lama berlaku sampai disetujui.</small></p>
            <ul class="mb-3">
                @foreach (\App\Services\PeriodeKerja::contoh($a->tanggal_mulai, $a->berlaku) as [$b, $dari, $sampai, $hari])
                    <li>{{ $tgl($b, 'F Y') }}: {{ $tgl($dari, 'j M') }} – {{ $tgl($sampai) }} ({{ $hari }} hari)</li>
                @endforeach
            </ul>
            <div class="d-flex flex-wrap gap-2">
                @if ($pemutus)
                    <form method="POST" action="{{ route('periode-kerja.putuskan', [$a->id, 'setujui']) }}">@csrf<button class="btn btn-success"><i class="bx bx-check me-1"></i>Setujui</button></form>
                    <button type="button" class="btn btn-outline-danger" data-bs-toggle="collapse" data-bs-target="#tolak-{{ $a->id }}" aria-expanded="false" aria-controls="tolak-{{ $a->id }}">Tolak</button>
                @elseif ((int) $a->diajukan_oleh === (int) session('user_id'))
                    <form method="POST" action="{{ route('periode-kerja.putuskan', [$a->id, 'tarik']) }}">@csrf<button class="btn btn-outline-secondary">Tarik pengajuan</button></form>
                @endif
            </div>
            @if ($pemutus)
                <form method="POST" action="{{ route('periode-kerja.putuskan', [$a->id, 'tolak']) }}" class="collapse mt-3" id="tolak-{{ $a->id }}">
                    @csrf
                    <label class="form-label" for="catatan-{{ $a->id }}">Alasan penolakan</label>
                    <div class="d-flex flex-wrap gap-2">
                        <input type="text" class="form-control w-auto flex-grow-1" id="catatan-{{ $a->id }}" name="catatan" maxlength="255" required>
                        <button class="btn btn-danger">Tolak pengajuan</button>
                    </div>
                </form>
            @endif
        </div>
    </div>
@endforeach

<div class="row g-4">
    <div class="col-lg-5">
        <div class="card h-100">
            <h5 class="card-header">Yang berlaku sekarang</h5>
            <div class="card-body">
                @foreach ($sekarang as $nama => $s)
                    <div class="{{ $loop->last ? '' : 'mb-3 pb-3 border-bottom' }}">
                        <div class="text-muted">{{ $nama }}</div>
                        <div class="fs-4 fw-semibold">{{ $s['teks'] }}</div>
                        <div>Periode {{ $tgl($s['bulan'], 'F Y') }}: {{ $tgl($s['dari'], 'j M') }} – {{ $tgl($s['sampai']) }}</div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
    <div class="col-lg-7">
        <div class="card h-100">
            <h5 class="card-header">Ubah periode kerja</h5>
            <div class="card-body">
                @if (! $tersedia)
                    <p class="text-muted mb-0">Pengaturan ini aktif setelah <code>php artisan migrate --force</code> dijalankan di server.</p>
                @elseif ($menunggu->isNotEmpty())
                    <p class="text-muted mb-0">Masih ada pengajuan yang menunggu. Perubahan baru bisa dibuat setelah pengajuan itu diputus atau ditarik.</p>
                @else
                    <form method="POST" action="{{ route('periode-kerja.store') }}" id="formPeriode" data-contoh="{{ route('periode-kerja.contoh') }}">
                        @csrf
                        <div class="row g-3">
                            <div class="col-sm-6">
                                <label class="form-label" for="tanggal_mulai">Periode dimulai tanggal</label>
                                <select class="form-select" id="tanggal_mulai" name="tanggal_mulai" required>
                                    @for ($i = 1; $i <= 31; $i++)
                                        <option value="{{ $i }}" @selected((int) old('tanggal_mulai', 27) === $i)>{{ $i }} ({{ \App\Services\PeriodeKerja::teks($i) }})</option>
                                    @endfor
                                </select>
                            </div>
                            <div class="col-sm-6">
                                <label class="form-label" for="berlaku">Berlaku mulai periode</label>
                                <select class="form-select" id="berlaku" name="berlaku" required>
                                    @foreach ($bulan as $b)
                                        <option value="{{ $b->format('Y-m') }}" @selected(old('berlaku', $bulanBawaan->format('Y-m')) === $b->format('Y-m'))>{{ $tgl($b, 'F Y') }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-12">
                                <div class="form-label mb-1">Hasilnya</div>
                                <ul class="mb-1" id="contohPeriode" aria-live="polite"></ul>
                                <div class="form-text">Periode sebelum bulan itu tidak berubah. Periode pertama bisa lebih pendek atau lebih panjang supaya tanggalnya tetap bersambung.</div>
                            </div>
                            <div class="col-12">
                                <label class="form-label" for="alasan">Alasan</label>
                                <input type="text" class="form-control" id="alasan" name="alasan" maxlength="255" value="{{ old('alasan') }}" required>
                            </div>
                            <div class="col-12">
                                <button class="btn btn-primary">{{ $pemutus ? 'Simpan periode' : 'Ajukan ke superadmin / owner' }}</button>
                            </div>
                        </div>
                    </form>
                @endif
            </div>
        </div>
    </div>
</div>

@if ($riwayat->isNotEmpty())
    <div class="card mt-4">
        <h5 class="card-header">Riwayat</h5>
        <div class="list-group list-group-flush">
            @foreach ($riwayat as $a)
                @php [$label, $warna] = $a->statusTampil(); @endphp
                <div class="list-group-item py-3" id="pengajuan-{{ $a->id }}">
                    <div class="d-flex flex-wrap justify-content-between gap-2"><strong>{{ $a->judul() }}</strong><span class="badge bg-label-{{ $warna }}">{{ $label }}</span></div>
                    <div>Alasan: {{ $a->alasan }}</div>
                    <small class="text-muted">Oleh {{ $a->diajukan_nama ?? '-' }}, {{ $tgl($a->created_at, 'j M Y H:i') }}@if ($a->diputus_nama && $a->diputus_oleh != $a->diajukan_oleh). Diputus {{ $a->diputus_nama }}, {{ $tgl($a->diputus_at, 'j M Y H:i') }}@endif{{ $a->catatan_putusan ? ': ' . $a->catatan_putusan : '' }}</small>
                </div>
            @endforeach
        </div>
    </div>
@endif
@endsection

@section('js')
<script>
(function () {
    const form = document.getElementById('formPeriode');
    if (!form) return;
    const daftar = document.getElementById('contohPeriode');
    let ke = 0;
    async function segarkan() {
        const ini = ++ke;
        const q = new URLSearchParams({ tanggal_mulai: form.tanggal_mulai.value, berlaku: form.berlaku.value });
        try {
            const r = await fetch(form.dataset.contoh + '?' + q, { headers: { Accept: 'application/json' } });
            if (!r.ok) throw new Error();
            const data = await r.json();
            if (ini !== ke) return;
            daftar.replaceChildren(...data.map((d) => Object.assign(document.createElement('li'), { textContent: d.nama + ': ' + d.rentang + ' (' + d.hari + ' hari)' })));
        } catch (e) {
            if (ini === ke) daftar.replaceChildren(Object.assign(document.createElement('li'), { textContent: 'Pratinjau belum bisa dimuat.' }));
        }
    }
    form.tanggal_mulai.addEventListener('change', segarkan);
    form.berlaku.addEventListener('change', segarkan);
    segarkan();
})();
</script>
@endsection
