{{-- Saldo mitra di portal: hanya tampil bila pernah punya saldo. Butuh: $saldoMitra (Collection SaldoMitra). --}}
@foreach ($saldoMitra as $s)
<div class="card mb-4">
    <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
            <small class="text-muted d-block">Saldo Anda{{ $saldoMitra->count() > 1 ? ' · ' . $s->label() : '' }}</small>
            <span class="fs-4 fw-bold">{{ formatRupiah($s->saldo) }}</span>
        </div>
        <small class="text-muted">Dari kelebihan pembayaran. Hubungi admin untuk memakainya membayar tagihan atau mencairkannya (tanggal {{ \App\Services\SaldoMitraLayanan::TANGGAL_AWAL }}–{{ \App\Services\SaldoMitraLayanan::TANGGAL_AKHIR }}).</small>
    </div>
    <details class="px-4 pb-3">
        <summary class="text-primary small" style="cursor: pointer">Riwayat saldo</summary>
        @include('admin.partials.saldo_riwayat', ['riwayat' => \App\Services\SaldoMitraLayanan::riwayat($s, 20)])
    </details>
</div>
@endforeach
