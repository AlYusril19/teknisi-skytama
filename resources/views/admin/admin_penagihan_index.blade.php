@extends('layouts.app_sneat_admin')

@section('content')
{{-- Daftar mitra terdaftar (customer Billing) + sisa tagihan belum lunas. Data & tautan sama seperti sebelumnya. --}}
@php
    $daftar = collect($customers);
    $punyaTagihan = $daftar->filter(fn ($c) => $c['tagihan']->count() > 0);
    $totalSisa = $daftar->sum('total_tagihan');
@endphp

<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-4">
    <div>
        <h4 class="fw-bold mb-1">Penagihan</h4>
        <p class="text-muted mb-0">Tagihan bulanan mitra terdaftar. Pilih mitra untuk membuat tagihan periode dan mencatat pembayaran.</p>
    </div>
    @if (\App\Models\LaporanKerja::adaKolomMitraLuar())
        <a href="{{ route('mitra-luar.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bx bx-user-pin me-1"></i> Mitra tidak terdaftar</a>
    @endif
</div>

<div class="row g-3 mb-4">
    @foreach ([
        ['Mitra terdaftar', $daftar->count(), 'bx-buildings', 'primary', 'dari Billing'],
        ['Punya tagihan', $punyaTagihan->count(), 'bx-error-circle', $punyaTagihan->isNotEmpty() ? 'warning' : 'success', 'belum lunas'],
        ['Sisa tagihan', formatRupiah($totalSisa), 'bx-wallet', $totalSisa > 0 ? 'danger' : 'success', 'semua mitra'],
    ] as [$label, $nilai, $ikon, $warna, $ket])
        <div class="col-12 col-sm-4">
            <div class="card h-100">
                <div class="card-body d-flex align-items-center gap-3 py-3">
                    <span class="avatar flex-shrink-0"><span class="avatar-initial rounded bg-label-{{ $warna }}"><i class="bx {{ $ikon }}"></i></span></span>
                    <div class="min-w-0">
                        <small class="text-muted d-block">{{ $label }}</small>
                        <div class="fw-bold">{{ $nilai }}</div>
                        <small class="text-muted">{{ $ket }}</small>
                    </div>
                </div>
            </div>
        </div>
    @endforeach
</div>

<div class="card">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <h5 class="mb-0">Daftar mitra</h5>
        <div class="d-flex flex-wrap gap-2">
            <input type="search" class="form-control form-control-sm" style="max-width: 220px" placeholder="Cari nama mitra" aria-label="Cari nama mitra" data-cari-mitra>
            <div class="btn-group btn-group-sm" role="group" aria-label="Saring mitra">
                <input type="radio" class="btn-check" name="saring" id="saring-semua" value="semua" checked data-saring-mitra>
                <label class="btn btn-outline-secondary" for="saring-semua">Semua</label>
                <input type="radio" class="btn-check" name="saring" id="saring-tagihan" value="tagihan" data-saring-mitra>
                <label class="btn btn-outline-secondary" for="saring-tagihan">Punya tagihan</label>
            </div>
        </div>
    </div>

    @if ($daftar->isEmpty())
        <div class="card-body text-center text-muted py-5">
            <i class="bx bx-buildings bx-md d-block mb-2"></i>
            Data mitra dari Billing belum bisa dimuat. Coba muat ulang halaman.
        </div>
    @else
        <div class="list-group list-group-flush" data-daftar-mitra>
            @foreach ($daftar->sortByDesc(fn ($c) => $c['total_tagihan']) as $data)
                @php $jumlah = $data['tagihan']->count(); @endphp
                <a href="{{ route('penagihan-admin.show', $data['id']) }}" class="list-group-item list-group-item-action py-3"
                   data-nama="{{ mb_strtolower($data['nama'] ?? '') }}" data-ada-tagihan="{{ $jumlah ? 1 : 0 }}">
                    <div class="d-flex flex-wrap gap-3 align-items-center">
                        <span class="avatar flex-shrink-0">
                            <span class="avatar-initial rounded-circle bg-label-{{ $jumlah ? 'warning' : 'success' }}">{{ mb_strtoupper(mb_substr($data['nama'] ?? '?', 0, 1)) }}</span>
                        </span>
                        <div class="flex-grow-1 min-w-0">
                            <h6 class="mb-0 text-body">{{ $data['nama'] ?? '-' }}</h6>
                            <small class="text-muted">{{ $data['hp'] ?? '' }}</small>
                        </div>
                        <div class="text-end">
                            @if ($jumlah)
                                <div class="fw-bold text-danger">{{ formatRupiah($data['total_tagihan']) }}</div>
                                <small class="text-muted">{{ $jumlah }} tagihan belum lunas</small>
                            @else
                                <span class="badge bg-label-success"><i class="bx bx-check"></i> Lunas</span>
                            @endif
                        </div>
                        <i class="bx bx-chevron-right text-muted d-none d-sm-inline"></i>
                    </div>
                </a>
            @endforeach
        </div>
        <div class="card-body text-center text-muted d-none" data-kosong-mitra>Tidak ada mitra yang cocok.</div>
    @endif
</div>
@endsection

@section('js')
<script>
    (function () {
        const daftar = document.querySelector('[data-daftar-mitra]');
        if (!daftar) return;
        const cari = document.querySelector('[data-cari-mitra]');
        const kosong = document.querySelector('[data-kosong-mitra]');
        const saring = () => {
            const kata = cari.value.trim().toLowerCase();
            const hanyaTagihan = document.querySelector('[data-saring-mitra]:checked').value === 'tagihan';
            let tampil = 0;
            daftar.querySelectorAll('[data-nama]').forEach((el) => {
                const cocok = el.dataset.nama.includes(kata) && (!hanyaTagihan || el.dataset.adaTagihan === '1');
                el.classList.toggle('d-none', !cocok);
                tampil += cocok ? 1 : 0;
            });
            kosong.classList.toggle('d-none', tampil > 0);
        };
        cari.addEventListener('input', saring);
        document.querySelectorAll('[data-saring-mitra]').forEach((el) => el.addEventListener('change', saring));
    })();
</script>
@endsection
