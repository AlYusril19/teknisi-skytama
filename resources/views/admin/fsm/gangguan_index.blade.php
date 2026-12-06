@extends('layouts.app_sneat_admin')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div>
        <h4 class="fw-bold mb-1">Gangguan Jaringan</h4>
        <p class="text-muted mb-0">Pelanggan / router yang down menurut monitoring Billing (jam down dari Billing).
            Diperiksa terakhir {{ $terakhir ? $terakhir->diffForHumans() . ' (' . $terakhir->format('H:i') . ')' : 'belum pernah' }}.</p>
    </div>
    <form method="POST" action="{{ route('gangguan.periksa') }}">
        @csrf
        <button class="btn btn-outline-primary btn-sm"><i class="bx bx-refresh me-1"></i> Periksa sekarang</button>
    </form>
</div>

@php $billingMon = \Illuminate\Support\Facades\Cache::get(\App\Services\PantauJaringan::KUNCI_BILLING, []); @endphp
@if (! empty($billingMon['stale']))
    <div class="alert alert-warning small" data-billing-tertinggal>
        <i class="bx bx-error"></i> <strong>Data monitoring Billing belum diperbarui</strong>
        (terakhir diperiksa Billing {{ ! empty($billingMon['last_checked_at']) ? \Carbon\Carbon::parse($billingMon['last_checked_at'])->format('d-m H:i') : '-' }}).
        Pemantauan router di Billing (jadwal <code>network:health</code>) sepertinya berhenti, jadi tidak ada gangguan yang dicatat / ditutup
        sampai Billing memperbarui datanya. Periksa scheduler Billing.
    </div>
@endif
@if (! empty($billingMon['area']))
    <div class="alert alert-danger small" data-billing-area>
        <i class="bx bx-broadcast"></i> <strong>Dugaan gangguan massal menurut Billing:</strong>
        @php
            $areaTeks = collect($billingMon['area'])->map(fn ($a) => (($a['jenis'] ?? '') === 'village' ? 'Desa ' : (($a['jenis'] ?? '') === 'router' ? 'Router ' : '')) . $a['label']
                . (! empty($a['sejak']) ? ' (sejak ' . \Carbon\Carbon::parse($a['sejak'])->format('d-m H:i') . ')' : ''));
        @endphp
        {{ $areaTeks->implode(', ') }}.
    </div>
@endif

<div class="alert alert-info small">
    Setiap gangguan yang masih down perlu <strong>ditindak operator</strong> di jam kantor: buatkan tiket, tautkan ke work order, tandai bukan gangguan,
    <strong>sengaja dimatikan</strong> (alasan wajib, bisa sampai tanggal tertentu), atau <strong>jadwalkan</strong> tindak lanjut bila pelanggan tidak di rumah.
    Waktu sejak terdeteksi down sampai ditindak dinilai di KPI operator; yang dijadwalkan dinilai lagi mulai jam jadwal bila masih down.
    Gangguan yang pulih sendiri sebelum batas waktu tidak dinilai. Pelanggan suspend / terisolir di Billing, profile / paket yang dikecualikan
    (Pengaturan KPI), dan pelanggan di tab Pengecualian tidak dicatat sebagai gangguan.
</div>

@if ($perRouter->isNotEmpty())
    <div class="d-flex flex-wrap gap-2 mb-3">
        @foreach ($perRouter as $r)
            <a href="{{ route('gangguan.index', ['tab' => 'down', 'router' => $r->router_nama]) }}" class="btn btn-sm {{ request('router') === $r->router_nama ? 'btn-danger' : 'btn-outline-danger' }}">
                {{ $r->router_nama ?? 'Tanpa router' }}: {{ $r->jumlah }} down @if ($r->belum)<span class="badge bg-white text-danger ms-1">{{ $r->belum }} belum</span>@endif
            </a>
        @endforeach
    </div>
@endif

<ul class="nav nav-pills mb-3">
    @include('admin.fsm.partials.gangguan_tab')

    <li class="ms-auto">
        <form class="d-flex gap-2" method="GET">
            <input type="hidden" name="tab" value="{{ $tab }}">
            <input type="text" class="form-control form-control-sm" name="q" value="{{ request('q') }}" placeholder="cari nama / kode / PPPoE">
        </form>
    </li>
</ul>

<form method="POST" action="{{ route('gangguan.tindak') }}" id="formTindak">
    @csrf
    <div class="card">
        <div class="table-responsive">
            <table class="table table-sm align-middle">
                <thead>
                    <tr>
                        <th><input type="checkbox" class="form-check-input" id="pilihSemua" title="pilih semua di halaman ini"></th>
                        <th>Sasaran</th><th>Router / PPPoE</th><th>Down sejak</th><th>Lama</th><th>Status</th><th>Tindakan</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($gangguan as $g)
                        <tr class="{{ $g->jenis === 'router' ? 'table-danger' : '' }}">
                            <td>@if (! $g->tindakan || $g->bisaDitindakLanjut())<input type="checkbox" class="form-check-input pilih" name="id[]" value="{{ $g->id }}" data-router="{{ $g->router_nama }}" @if ($g->tindakan) data-tindak-lanjut="1" title="Masih down: bisa dibuatkan tiket / ditautkan ke work order" @endif>@endif</td>
                            <td>{{ $g->sasaran() }} @if ($g->jenis === 'router')<span class="badge bg-danger">router</span>@endif</td>
                            <td class="small">{{ $g->router_nama ?? '-' }}<div class="text-muted">{{ $g->pppoe }}</div></td>
                            <td class="small">{{ $g->down_at?->format('d-m H:i') }}</td>
                            <td class="small">{{ $g->lamaDown() }}</td>
                            <td>
                                @if ($g->status === 'down')<span class="badge bg-label-danger">down</span>
                                @elseif ($g->status === 'berakhir' && $g->tindakan_catatan === \App\Services\PantauJaringan::CATATAN_TIDAK_DIPANTAU)<span class="badge bg-label-secondary" title="{{ \App\Services\PantauJaringan::CATATAN_TIDAK_DIPANTAU }}">tidak dipantau Billing {{ $g->up_at?->format('d-m H:i') }}</span>
                                @elseif ($g->status === 'berakhir')<span class="badge bg-label-secondary" title="pengecualian berakhir, dicatat ulang sebagai gangguan baru">dicatat ulang {{ $g->up_at?->format('d-m H:i') }}</span>
                                @else<span class="badge bg-label-success">pulih {{ $g->up_at?->format('d-m H:i') }}</span>@endif
                            </td>
                            <td class="small">
                                @if ($g->jadwal_at)
                                    <div class="{{ $g->menungguJadwal() ? 'text-info' : 'text-warning' }}"><i class="bx bx-calendar"></i> dijadwalkan {{ $g->jadwal_at->format('d-m H:i') }}{{ $g->menungguJadwal() ? '' : ' (sudah tiba)' }}
                                        <span class="text-muted">· {{ $g->jadwal_alasan }}</span></div>
                                @endif
                                @if ($g->tindakan)
                                    {{ \App\Models\GangguanJaringan::TINDAKAN[$g->tindakan] ?? $g->tindakan }} · {{ $g->tindakan_at?->format('d-m H:i') }}
                                    @if ($g->tiket)<a href="{{ route('tiket.show', $g->tiket_id) }}">{{ $g->tiket->nomor }}</a>@endif
                                    @if ($g->workOrder && punyaIzin('work_order'))<a href="{{ route('work-order.show', $g->work_order_id) }}">{{ $g->workOrder->nomor }}</a>@elseif ($g->workOrder) {{ $g->workOrder->nomor }} @endif
                                    @if ($g->tindakan_catatan)<div class="text-muted" style="white-space: pre-line">{{ $g->tindakan_catatan }}</div>@endif
                                    @if ($g->bisaDitindakLanjut())<div class="text-warning">masih down: centang untuk dibuatkan tiket / ditautkan ke work order</div>@endif
                                @elseif (! $g->menungguJadwal())
                                    <span class="text-danger">belum ditindak</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-muted py-4">Tidak ada gangguan{{ $tab === 'perlu' ? ' yang perlu ditindak' : '' }}.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="card-body border-top">
            <div class="row g-2 align-items-end">
                <div class="col-md-3">
                    <label class="form-label small mb-1">Tindakan untuk yang dicentang</label>
                    <select class="form-select form-select-sm" name="aksi" id="aksi" required>
                        <option value="buat_tiket">Buatkan tiket (per pelanggan)</option>
                        <option value="tautkan_wo">Tautkan ke work order berjalan</option>
                        <option value="bukan_gangguan">Bukan gangguan</option>
                        <option value="sengaja">Sengaja dimatikan pelanggan</option>
                        <option value="jadwalkan">Jadwalkan (pelanggan tidak di rumah)</option>
                    </select>
                </div>
                <div class="col-md-3 d-none" id="kolomSampai">
                    <label class="form-label small mb-1">Sampai (opsional)</label>
                    <input type="datetime-local" class="form-control form-control-sm" name="sampai_at" value="{{ old('sampai_at') }}">
                    <div class="form-text">Selama ini pemantau tidak mencatat gangguan baru untuk pelanggan tsb.</div>
                </div>
                <div class="col-md-3 d-none" id="kolomJadwal">
                    <label class="form-label small mb-1">Tindak lanjut pada</label>
                    <input type="datetime-local" class="form-control form-control-sm" name="jadwal_at" value="{{ old('jadwal_at') }}">
                </div>
                <div class="col-md-4 d-none" id="kolomWo">
                    <label class="form-label small mb-1">Work order</label>
                    <select class="form-select form-select-sm" name="work_order_id">
                        <option value="">Pilih work order</option>
                        @foreach ($woBerjalan as $w)
                            <option value="{{ $w->id }}">{{ $w->nomor }} · {{ $w->jenis->nama ?? '' }} · {{ \Illuminate\Support\Str::limit($w->sasaran(), 40) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small mb-1">Catatan <span id="wajib" class="text-danger d-none">(wajib)</span></label>
                    <input type="text" class="form-control form-control-sm" name="catatan" maxlength="500" placeholder="mis. listrik padam di dusun X">
                </div>
                <div class="col-md-2"><button class="btn btn-primary btn-sm w-100">Terapkan</button></div>
            </div>
            <div class="small text-muted mt-2">Gangguan massal satu router: klik nama router di atas, centang semua, lalu tautkan ke satu work order sasaran desa.</div>
        </div>
    </div>
</form>
<div class="mt-3">{{ $gangguan->links('pagination::bootstrap-5') }}</div>

<script>
    document.getElementById('pilihSemua')?.addEventListener('change', e => document.querySelectorAll('.pilih').forEach(c => c.checked = e.target.checked));
    const aksi = document.getElementById('aksi');
    const atur = () => {
        document.getElementById('kolomWo').classList.toggle('d-none', aksi.value !== 'tautkan_wo');
        document.getElementById('kolomSampai').classList.toggle('d-none', aksi.value !== 'sengaja');
        document.getElementById('kolomJadwal').classList.toggle('d-none', aksi.value !== 'jadwalkan');
        document.getElementById('wajib').classList.toggle('d-none', ! ['bukan_gangguan', 'sengaja', 'jadwalkan'].includes(aksi.value));
    };
    aksi.addEventListener('change', atur); atur();
</script>
@endsection
