@extends('layouts.app_sneat_admin')

@section('content')
{{-- Pencairan reimburse akhir bulan (integrasi finance tahap 4) --}}
@php
    $rp = fn ($n) => formatRupiah($n);
    $namaPeriode = \Carbon\Carbon::createFromFormat('Y-m-d', $periode . '-01')->translatedFormat('F Y');
    $galatDraf = (int) old('user_id');
@endphp
<div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-4">
    <div>
        <h4 class="fw-bold mb-1">Pencairan Reimburse</h4>
        <p class="text-muted mb-0">Reimburse yang sudah disetujui dicairkan sekali di akhir bulan, satu transfer per teknisi.</p>
    </div>
    <form method="GET" class="d-flex gap-2 align-items-end">
        <div>
            <label class="form-label small mb-1" for="periode">Periode pencairan</label>
            <input type="month" class="form-control" id="periode" name="periode" value="{{ $periode }}" onchange="this.form.submit()">
        </div>
    </form>
</div>

{{-- ===== draf ===== --}}
<div class="card mb-4">
    <div class="card-header d-flex flex-wrap justify-content-between gap-2">
        <h5 class="mb-0">Siap dicairkan</h5>
        <span class="text-muted small">{{ $draf->count() }} teknisi · {{ $rp($draf->sum('total')) }} · dicatat ke periode {{ $namaPeriode }}</span>
    </div>
    @if ($draf->isEmpty())
        <div class="card-body text-muted">Tidak ada reimburse disetujui yang belum dicairkan.</div>
    @else
        <div class="list-group list-group-flush">
            @foreach ($draf as $uid => $d)
                @php $rek = $d['rekening']; $buka = $galatDraf === $uid; @endphp
                <div class="list-group-item py-3 {{ $rek ? '' : 'border-start border-danger border-3' }}" data-draf="{{ $uid }}">
                    <div class="d-flex flex-wrap gap-3 align-items-start">
                        <div class="flex-grow-1 min-w-0">
                            <div class="fw-semibold">{{ $nama[$uid] ?? ('User #' . $uid) }}</div>
                            @if ($rek)
                                <div class="small">
                                    <i class="bx bx-credit-card"></i> {{ $rek->nama_bank }} · <span class="font-monospace">{{ $rek->nomor_rekening }}</span> · a.n. {{ $rek->atas_nama }}
                                    @if ($rek->baruDiubah())
                                        <span class="badge bg-label-warning ms-1" title="Diubah {{ $rek->diubah_at->translatedFormat('d M Y H:i') }}">Rekening baru diubah, pastikan ke teknisi</span>
                                    @endif
                                </div>
                            @else
                                <div class="small text-danger"><i class="bx bx-error-circle"></i> Rekening belum diisi teknisi: hanya bisa dicairkan tunai.</div>
                            @endif
                            <details class="small mt-1">
                                <summary class="text-primary" style="cursor: pointer">{{ $d['reimburse']->count() }} pengajuan</summary>
                                <ul class="mb-0 mt-1 ps-3">
                                    @foreach ($d['reimburse'] as $r)
                                        <li>#{{ $r->id }} · {{ $r->tanggal_beli?->translatedFormat('d M Y') ?? $r->created_at->translatedFormat('d M Y') }}
                                            · {{ $r->kendaraan->nama ?? strtoupper($r->jenis) }} · {{ $rp($r->nominal_disetujui ?? $r->nominal) }}
                                            @if ($r->laporan_id) · <a href="{{ route('laporan-admin.show', $r->laporan_id) }}">laporan</a>@endif
                                        </li>
                                    @endforeach
                                </ul>
                            </details>
                        </div>
                        <div class="text-end">
                            <div class="fs-5 fw-bold">{{ $rp($d['total']) }}</div>
                            <button class="btn btn-sm btn-primary mt-1" type="button" data-bs-toggle="collapse" data-bs-target="#cair{{ $uid }}" aria-expanded="{{ $buka ? 'true' : 'false' }}">
                                <i class="bx bx-send me-1"></i> Cairkan
                            </button>
                        </div>
                    </div>

                    <div class="collapse {{ $buka ? 'show' : '' }}" id="cair{{ $uid }}">
                        <form method="POST" action="{{ route('pencairan-reimburse.cairkan') }}" enctype="multipart/form-data" class="border rounded p-3 mt-3 bg-lighter" data-satu-kali>
                            @csrf
                            <input type="hidden" name="user_id" value="{{ $uid }}">
                            <input type="hidden" name="periode" value="{{ $periode }}">
                            @foreach ($d['reimburse'] as $r)<input type="hidden" name="reimburse_ids[]" value="{{ $r->id }}">@endforeach
                            @if ($buka && $errors->any())
                                <div class="alert alert-danger small py-2"><ul class="mb-0 ps-3">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
                            @endif
                            <div class="row g-2">
                                <div class="col-md-4">
                                    <label class="form-label" for="metode{{ $uid }}">Cara</label>
                                    <select class="form-select" id="metode{{ $uid }}" name="metode" data-metode>
                                        @foreach (\App\Models\PencairanReimburse::METODE as $k => $v)
                                            <option value="{{ $k }}" @selected(($buka ? old('metode') : ($rek ? 'transfer' : 'tunai')) === $k) @disabled($k === 'transfer' && ! $rek)>{{ $v }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-4" data-khusus="transfer">
                                    <label class="form-label" for="sumber{{ $uid }}">Dari rekening</label>
                                    <select class="form-select" id="sumber{{ $uid }}" name="rekening_sumber_id">
                                        <option value="">Tidak dicatat</option>
                                        @foreach ($rekeningSumber as $rs)<option value="{{ $rs->id }}" @selected($buka && (string) old('rekening_sumber_id') === (string) $rs->id)>{{ $rs->label() }}</option>@endforeach
                                    </select>
                                </div>
                                <div class="col-md-4" data-khusus="transfer">
                                    <label class="form-label" for="waktu{{ $uid }}">Waktu transfer</label>
                                    <input type="datetime-local" class="form-control" id="waktu{{ $uid }}" name="waktu_transfer" value="{{ $buka ? old('waktu_transfer') : '' }}" max="{{ now()->format('Y-m-d\TH:i') }}">
                                </div>
                                <div class="col-md-4" data-khusus="transfer tunai">
                                    <label class="form-label" for="ref{{ $uid }}">No. referensi</label>
                                    <input type="text" class="form-control" id="ref{{ $uid }}" name="nomor_referensi" maxlength="64" value="{{ $buka ? old('nomor_referensi') : '' }}" placeholder="Opsional">
                                </div>
                                <div class="col-md-4" data-khusus="transfer tunai">
                                    <label class="form-label" for="bukti{{ $uid }}">Bukti</label>
                                    <input type="file" class="form-control" id="bukti{{ $uid }}" name="bukti" accept="image/*">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label" for="catatan{{ $uid }}">Catatan</label>
                                    <input type="text" class="form-control" id="catatan{{ $uid }}" name="catatan" maxlength="255" value="{{ $buka ? old('catatan') : '' }}" placeholder="Wajib bila sudah dibayar sebelumnya">
                                </div>
                            </div>
                            <div class="small text-muted mt-2" data-khusus="sudah_dibayar">
                                Untuk reimburse lama yang sudah dibayar di luar sistem: dicatat agar tidak dibayar dua kali, teknisi tidak diberi notifikasi.
                            </div>
                            <button type="submit" class="btn btn-success mt-3" onclick="return confirm('Tandai {{ $rp($d['total']) }} untuk {{ e($nama[$uid] ?? 'teknisi ini') }} sudah dicairkan?')">
                                <i class="bx bx-check me-1"></i> Tandai dicairkan
                            </button>
                        </form>
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</div>

{{-- ===== riwayat periode ===== --}}
<div class="card">
    <h5 class="card-header">Pencairan {{ $namaPeriode }}</h5>
    @if ($pencairan->isEmpty())
        <div class="card-body text-muted">Belum ada pencairan di periode ini.</div>
    @else
        <div class="list-group list-group-flush">
            @foreach ($pencairan as $p)
                <div class="list-group-item py-3 d-flex flex-wrap gap-3 align-items-start {{ $p->status === 'dibatalkan' ? 'opacity-50' : '' }}" data-pencairan="{{ $p->id }}">
                    @if ($p->urlBukti())
                        <a href="{{ $p->urlBukti() }}" target="_blank" rel="noopener" class="flex-shrink-0"><img src="{{ $p->urlBukti() }}" alt="Bukti" class="rounded" width="44" height="44" style="object-fit: cover"></a>
                    @endif
                    <div class="flex-grow-1 min-w-0">
                        <div class="d-flex flex-wrap gap-2 align-items-center">
                            <span class="fw-semibold">{{ $nama[$p->user_id] ?? ('User #' . $p->user_id) }}</span>
                            <span class="fw-bold">{{ $rp($p->total) }}</span>
                            <span class="badge {{ $p->status === 'dibatalkan' ? 'bg-label-danger' : 'bg-label-success' }}">{{ $p->status === 'dibatalkan' ? 'Dibatalkan' : \App\Models\PencairanReimburse::METODE[$p->metode] ?? $p->metode }}</span>
                        </div>
                        <small class="text-muted d-block">
                            {{ $p->jumlah_reimburse }} pengajuan · {{ $p->dicairkan_at?->translatedFormat('d M Y H:i') }}
                            @if ($p->bank_tujuan) · ke {{ $p->bank_tujuan }} <span class="font-monospace">{{ $p->rekening_tujuan }}</span> a.n. {{ $p->atas_nama_tujuan }}@endif
                            @if ($p->rekeningSumber) · dari {{ $p->rekeningSumber->label() }}@endif
                            @if ($p->nomor_referensi) · Ref {{ $p->nomor_referensi }}@endif
                            @if ($p->waktu_transfer) · transfer {{ $p->waktu_transfer->translatedFormat('d M Y H:i') }}@endif
                        </small>
                        @if ($p->catatan)<small class="d-block">{{ $p->catatan }}</small>@endif
                        @if ($p->status === 'dibatalkan')
                            <small class="text-danger d-block">Dibatalkan {{ $p->dibatalkan_at?->translatedFormat('d M Y H:i') }}: {{ $p->alasan_batal }}</small>
                        @endif
                    </div>
                    @if ($p->status === 'dicairkan')
                        <form method="POST" action="{{ route('pencairan-reimburse.batal', $p->id) }}" class="d-flex gap-1"
                              onsubmit="return confirm('Batalkan pencairan {{ $rp($p->total) }}? Reimburse-nya kembali ke draf.');">
                            @csrf
                            <input type="text" name="alasan_batal" class="form-control form-control-sm" maxlength="255" placeholder="Alasan batal" required style="max-width: 220px">
                            <button class="btn btn-sm btn-outline-danger text-nowrap"><i class="bx bx-x"></i> Batalkan</button>
                        </form>
                    @endif
                </div>
            @endforeach
        </div>
    @endif
</div>
@endsection

@section('js')
<script>
    (function () {
        // tampilkan isian sesuai cara pencairan
        function atur(form) {
            var m = form.querySelector('[data-metode]').value;
            form.querySelectorAll('[data-khusus]').forEach(function (el) {
                el.classList.toggle('d-none', el.dataset.khusus.split(' ').indexOf(m) === -1);
            });
        }
        document.querySelectorAll('form [data-metode]').forEach(function (s) {
            s.addEventListener('change', function () { atur(s.form); });
            atur(s.form);
        });
        document.querySelectorAll('form[data-satu-kali]').forEach(function (f) {
            f.addEventListener('submit', function () { setTimeout(function () { var b = f.querySelector('[type=submit]'); if (b) b.disabled = true; }, 0); });
        });
    })();
</script>
@endsection
