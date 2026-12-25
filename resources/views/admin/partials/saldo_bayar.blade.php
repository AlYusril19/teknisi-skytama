{{-- Kartu saldo mitra di halaman tagihan. Butuh: $saldo (SaldoMitra|null), $tagihanBelum [[id, teks, sisa]]. --}}
@if ($saldo && \App\Services\SaldoMitraLayanan::aktif())
<div class="card mb-4" id="saldo-mitra">
    <div class="card-header d-flex justify-content-between align-items-center gap-2">
        <h5 class="mb-0">Saldo mitra</h5>
        <a href="{{ route('saldo-mitra.show', $saldo->id) }}" class="small">Riwayat & pencairan</a>
    </div>
    <div class="card-body">
        <div class="fs-4 fw-bold">{{ formatRupiah($saldo->saldo) }}</div>
        @if ($saldo->saldo > 0 && count($tagihanBelum))
            <form method="POST" action="{{ route('saldo-mitra.bayar-tagihan', $tagihanBelum[0]['id']) }}" class="mt-3" data-bayar-saldo data-satu-kali>
                @csrf
                <input type="hidden" name="kunci_kirim" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                <div class="mb-3">
                    <label class="form-label" for="saldo_tagihan">Bayar tagihan</label>
                    <select class="form-select" id="saldo_tagihan">
                        @foreach ($tagihanBelum as $t)
                            <option value="{{ route('saldo-mitra.bayar-tagihan', $t['id']) }}" data-sisa="{{ $t['sisa'] }}">{{ $t['teks'] }} · sisa {{ formatRupiah($t['sisa']) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="saldo_jumlah">Nominal</label>
                    <div class="input-group"><span class="input-group-text">Rp</span>
                        <input type="number" class="form-control" id="saldo_jumlah" name="jumlah" min="1" required data-saldo="{{ $saldo->saldo }}"></div>
                </div>
                <button type="submit" class="btn btn-outline-primary w-100"><i class="bx bx-wallet me-1"></i> Bayar dari saldo</button>
            </form>
            <script>
                (function () {
                    var f = document.querySelector('[data-bayar-saldo]'), t = f.querySelector('select'), n = f.querySelector('[name="jumlah"]');
                    function atur() {
                        f.setAttribute('action', t.value);
                        n.max = n.value = Math.min(Number(n.dataset.saldo), Number(t.selectedOptions[0].dataset.sisa));
                    }
                    t.addEventListener('change', atur);
                    atur();
                })();
            </script>
        @endif
    </div>
</div>
@endif
