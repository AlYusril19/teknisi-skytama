{{-- Keputusan admin atas satu catatan disiplin / garansi. $c = WorkOrderCatatan --}}
@if ($c->alasan || $c->bukti)
    <div class="small">
        @if ($c->penyebab)<span class="badge bg-label-info">{{ \App\Models\WorkOrderCatatan::PENYEBAB[$c->penyebab] ?? $c->penyebab }}</span>@endif
        {{ $c->alasan }}
        @if ($c->bukti)<a href="{{ asset('storage/' . $c->bukti) }}" target="_blank" data-foto><i class="bx bx-image"></i> bukti</a>@endif
    </div>
@endif
@if ($c->catatan_admin)<div class="small text-muted">Admin: {{ $c->catatan_admin }}</div>@endif
<form method="POST" action="{{ route(($rpc ?? 'kpi.catatan') . '.putuskan', $c->id) }}" class="d-flex flex-wrap gap-1 mt-1 align-items-center">
    @csrf
    <input type="text" name="catatan" class="form-control form-control-sm" style="max-width: 220px" maxlength="500"
        placeholder="{{ $c->status === 'diajukan' ? 'catatan (wajib bila tolak)' : 'alasan' }}">
    @if ($c->status !== 'dikecualikan')
        <button name="keputusan" value="kecualikan" class="btn btn-sm btn-outline-success">Kecualikan</button>
    @endif
    @if ($c->status !== 'aktif')
        <button name="keputusan" value="tetap" class="btn btn-sm btn-outline-danger">{{ $c->status === 'diajukan' ? 'Tolak' : 'Batalkan pengecualian' }}</button>
    @endif
    <label class="small d-flex align-items-center gap-1" title="Kirim keputusan ke Telegram teknisi"><input type="checkbox" name="kabari" value="1" class="form-check-input mt-0">📨</label>
</form>
