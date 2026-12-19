@extends('layouts.app_sneat_admin')

@section('content')
@php
    $p = $tiket->pelanggan ?? [];
    $aktif = in_array($tiket->status, \App\Models\Tiket::AKTIF, true);
@endphp
<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
    <div>
        <h4 class="fw-bold mb-1">{{ $tiket->nomor }} {!! $tiket->badgeStatus() !!}</h4>
        <p class="text-muted mb-0">Dicatat {{ $tiket->dibuat_nama ?? '-' }} · {{ $tiket->created_at?->format('d-m-Y H:i') }} · lewat {{ \App\Models\Tiket::KANAL[$tiket->kanal] ?? $tiket->kanal }}</p>
    </div>
    <a href="{{ route('tiket.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bx bx-arrow-back me-1"></i> Kembali</a>
</div>

<div class="row g-4">
    <div class="col-lg-7">
        <div class="card mb-4">
            <h5 class="card-header">Keluhan <span class="badge bg-label-info ms-1">{{ \App\Models\Tiket::KATEGORI[$tiket->kategori] ?? $tiket->kategori }}</span></h5>
            <div class="card-body">
                <div style="white-space: pre-line">{{ $tiket->keluhan }}</div>
                @if ($tiket->catatan_tutup)
                    <hr>
                    <div class="small text-muted">Ditutup {{ $tiket->ditutup_at?->format('d-m-Y H:i') }}</div>
                    <div style="white-space: pre-line">{{ $tiket->catatan_tutup }}</div>
                @endif
            </div>
        </div>

        <div class="card">
            <h5 class="card-header">Pelanggan
                @if ($tiket->pelanggan_manual)<span class="badge bg-label-warning ms-1">isi manual</span>@endif
            </h5>
            <div class="card-body">
                <div class="fw-semibold">{{ $p['nama'] ?? '-' }} <span class="text-muted small">{{ $p['kode'] ?? '' }}</span> {!! $tiket->badgeRating() !!}</div>
                @if ($tiket->rating && $tiket->rating >= (int) config('fsm.rating_tinggi', 8) && $tiket->status === 'terbuka')
                    <div class="alert alert-warning py-2 small mt-2 mb-2"><i class="bx bx-star"></i> Pelanggan rating tinggi ({{ $tiket->rating }}/10): disarankan segera dibuatkan work order. Saat work order dibuat, admin diminta memutuskan apakah dijadikan prioritas utama.</div>
                @endif
                <div>{{ $p['alamat'] ?? '' }}</div>
                <div class="small text-muted">Desa: {{ $tiket->desa ?? '-' }} @if (! empty($p['telepon'])) · HP {{ $p['telepon'] }} @endif</div>
                @if (! empty($p['layanan']['paket']))<div class="small text-muted">Paket {{ $p['layanan']['paket'] }} ({{ $p['layanan']['status'] ?? '-' }})</div>@endif
                @if (! empty($p['kode']) && punyaIzin('pelanggan.lihat'))
                    <a href="{{ route('pelanggan-billing.show', $p['kode']) }}" class="btn btn-sm btn-outline-secondary mt-2">Lihat di Billing</a>
                @endif
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card mb-4">
            <h5 class="card-header">Penanganan</h5>
            <div class="card-body">
                @if ($tiket->workOrder)
                    <p class="mb-2">Ditangani lewat work order
                        @if (punyaIzin('work_order'))
                            <a href="{{ route('work-order.show', $tiket->workOrder->id) }}" class="fw-semibold">{{ $tiket->workOrder->nomor }}</a>
                        @else
                            <strong>{{ $tiket->workOrder->nomor }}</strong>
                        @endif
                        {!! $tiket->workOrder->badgeStatus() !!}
                    </p>
                @endif

                @if ($tiket->status === 'terbuka' && ($batasTutup = \App\Services\TutupOtomatis::infoTiket($tiket)))
                    <div class="alert alert-warning py-2 small" id="batasTutupTiket">
                        <i class="bx bx-timer"></i> Ditutup otomatis <strong>{{ $batasTutup->format('d-m-Y H:i') }}</strong> ({{ $batasTutup->diffForHumans() }}) bila belum dibuatkan / ditautkan WO atau ditutup, dan mengurangi KPI pencatat tiket.
                        @if ($tiket->batas_tutup_alasan)<div class="text-muted">Dijadwalkan ulang: {{ $tiket->batas_tutup_alasan }}</div>@endif
                        <details class="mt-1">
                            <summary>Jadwalkan ulang (belum ada teknisi)</summary>
                            <form method="POST" action="{{ route('tiket.jadwal-tutup', $tiket->id) }}" class="row g-2 mt-1">
                                @csrf
                                <div class="col-sm-5"><input type="datetime-local" name="batas" class="form-control form-control-sm" required min="{{ now()->format('Y-m-d\TH:i') }}" max="{{ now()->addDays(14)->format('Y-m-d\TH:i') }}" value="{{ old('batas') }}"></div>
                                <div class="col-sm-7"><input type="text" name="alasan" class="form-control form-control-sm" required minlength="5" maxlength="255" placeholder="Alasan, mis. teknisi baru ada besok" value="{{ old('alasan') }}"></div>
                                <div class="col-12"><button class="btn btn-sm btn-warning">Simpan batas baru</button></div>
                            </form>
                        </details>
                    </div>
                @elseif ($tiket->tutup_otomatis_at)
                    <div class="alert alert-secondary py-2 small"><i class="bx bx-lock"></i> Ditutup otomatis {{ $tiket->tutup_otomatis_at->format('d-m-Y H:i') }}.</div>
                @endif
                @if ($tiket->status === 'terbuka')
                    @if ($tiketLain > 0)
                        <div class="alert alert-warning py-2 small">
                            Ada {{ $tiketLain }} tiket terbuka lain dari desa {{ $tiket->desa }}.
                            <a href="{{ route('tiket.index', ['status' => 'terbuka', 'desa' => $tiket->desa]) }}">Lihat</a> — mungkin gangguan massal.
                        </div>
                    @endif
                    @if (punyaIzin('work_order'))
                        <a href="{{ route('work-order.create', ['tiket' => [$tiket->id]]) }}" class="btn btn-primary w-100 mb-3"><i class="bx bx-task me-1"></i> Buat work order</a>
                    @endif
                    @if ($woBerjalan->isNotEmpty())
                        <form method="POST" action="{{ route('tiket.tautkan', $tiket->id) }}" class="mb-3">
                            @csrf
                            <label class="form-label" for="work_order_id">Atau tautkan ke work order yang sedang berjalan</label>
                            <div class="input-group">
                                <select class="form-select" id="work_order_id" name="work_order_id" required>
                                    <option value="">Pilih work order</option>
                                    @foreach ($woBerjalan as $w)
                                        <option value="{{ $w->id }}">{{ $w->nomor }} · {{ $w->jenis->nama ?? '' }} · {{ \Illuminate\Support\Str::limit($w->sasaran(), 40) }}</option>
                                    @endforeach
                                </select>
                                <button class="btn btn-outline-primary">Tautkan</button>
                            </div>
                        </form>
                    @endif
                @endif

                @if ($aktif)
                    <details>
                        <summary class="text-muted small">Tutup tanpa work order</summary>
                        <form method="POST" action="{{ route('tiket.tutup', $tiket->id) }}" class="mt-2">
                            @csrf
                            <textarea class="form-control mb-2" name="catatan_tutup" rows="2" maxlength="1000" required placeholder="mis. Selesai dibantu restart modem lewat telepon"></textarea>
                            <button class="btn btn-sm btn-outline-secondary">Tutup tiket</button>
                        </form>
                    </details>
                @else
                    <form method="POST" action="{{ route('tiket.buka', $tiket->id) }}" onsubmit="return confirm('Buka kembali tiket ini?')">
                        @csrf
                        <button class="btn btn-sm btn-outline-warning"><i class="bx bx-revision me-1"></i> Buka kembali (keluhan muncul lagi)</button>
                    </form>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection
