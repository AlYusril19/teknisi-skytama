{{-- Riwayat saldo (admin & portal mitra). Butuh: $riwayat (SaldoMitraLayanan::riwayat). --}}
<div class="list-group list-group-flush">
    @forelse ($riwayat as $r)
        <div class="list-group-item d-flex justify-content-between gap-3 py-2">
            <span class="min-w-0"><span class="d-block">{{ $r['teks'] }}</span>
                <small class="text-muted">{{ $r['waktu']?->translatedFormat('d M Y H:i') }}@if ($r['batal']) · tidak dihitung @endif</small></span>
            <span class="fw-semibold text-nowrap {{ $r['batal'] ? 'text-muted text-decoration-line-through' : ($r['nilai'] < 0 ? 'text-danger' : 'text-success') }}">{{ $r['nilai'] < 0 ? '−' : '+' }} {{ formatRupiah(abs($r['nilai'])) }}</span>
        </div>
    @empty
        <div class="list-group-item text-muted">Belum ada riwayat.</div>
    @endforelse
</div>
