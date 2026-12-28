@extends('layouts.app_sneat_admin')

@section('title', 'Booking ' . $b->nomor)

@section('content')
@php [$labelStatus, $warnaStatus] = $b->statusTampil(); @endphp
<a href="{{ route('booking-admin.index') }}" class="btn btn-sm btn-outline-secondary mb-3"><i class="bx bx-arrow-back me-1"></i> Daftar booking</a>

<div class="row g-4">
    <div class="col-lg-7">
        <div class="card">
            <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div>
                    <h5 class="mb-0">{{ $b->nomor }} <span class="badge bg-label-{{ \App\Models\LaporanKerja::warnaJenisMitra($b->jenis_pekerjaan) }} align-middle">{{ $b->labelJenis() }}</span></h5>
                    <small class="text-muted">Dipesan {{ $b->created_at->format('d-m-Y H:i') }} oleh {{ $b->mitra_nama }}@if ($b->dicatatAdmin()) · dicatat admin {{ \App\Models\User::whereKey($b->dibuat_oleh)->value('name') ?? '' }} (permintaan via telepon)@endif</small>
                </div>
                <span class="badge bg-label-{{ $warnaStatus }}">{{ $labelStatus }}</span>
            </div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-4">Pelanggan</dt><dd class="col-sm-8">{{ $pelanggan[(int) $b->customer_id] ?? '-' }}</dd>
                    <dt class="col-sm-4">Permintaan jadwal</dt><dd class="col-sm-8">{{ $b->jadwal_minta->translatedFormat('l, d M Y H:i') }}</dd>
                    @if ($b->jadwal_setuju)
                        <dt class="col-sm-4">Jadwal disetujui</dt><dd class="col-sm-8"><strong>{{ $b->jadwal_setuju->translatedFormat('l, d M Y H:i') }}</strong></dd>
                    @endif
                    <dt class="col-sm-4">Alamat</dt><dd class="col-sm-8">{{ $b->alamat }}
                        @if ($b->linkMapsAman())<a href="{{ $b->linkMapsAman() }}" target="_blank" rel="noopener" class="ms-1"><i class="bx bx-map"></i> peta</a>@endif
                    </dd>
                    <dt class="col-sm-4">Kontak di lokasi</dt><dd class="col-sm-8">{{ trim($b->kontak_nama . ' ' . $b->kontak_hp) ?: '-' }}</dd>
                    <dt class="col-sm-4">Deskripsi</dt><dd class="col-sm-8" style="white-space: pre-line;">{{ $b->deskripsi }}</dd>
                    @if ($b->tanggapan)
                        <dt class="col-sm-4">Tanggapan ke mitra</dt><dd class="col-sm-8">{{ $b->tanggapan }}</dd>
                    @endif
                    @if ($b->workOrder)
                        <dt class="col-sm-4">Work order</dt>
                        <dd class="col-sm-8"><a href="{{ route('work-order.show', $b->work_order_id) }}">{{ $b->workOrder->nomor }}</a>
                            · {{ \App\Models\WorkOrder::STATUS[$b->workOrder->status] ?? $b->workOrder->status }}
                            @if (! empty($namaTeknisi)) · {{ implode(', ', $namaTeknisi) }} @endif
                        </dd>
                    @endif
                </dl>
                @if (! empty($b->foto))
                    <div data-foto-grup class="d-flex flex-wrap gap-2 mt-3">
                        @foreach ($b->foto as $f)
                            <a href="{{ asset('storage/' . $f) }}" target="_blank" data-foto rel="noopener"><img src="{{ asset('storage/' . $f) }}" alt="Lampiran" class="rounded border" style="width: 96px; height: 96px; object-fit: cover;"></a>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        @if ($b->status === 'menunggu')
            <div class="card mb-4">
                <h5 class="card-header">Terima &amp; jadikan Work Order</h5>
                <div class="card-body">
                    <form method="POST" action="{{ route('booking-admin.terima', $b->id) }}">
                        @csrf
                        <div class="mb-3">
                            <label class="form-label" for="jadwal_setuju">Jadwal pengerjaan</label>
                            <input type="datetime-local" class="form-control" id="jadwal_setuju" name="jadwal_setuju" required
                                value="{{ old('jadwal_setuju', $b->jadwal_minta->format('Y-m-d\TH:i')) }}">
                            <div class="form-text">Awalnya sama dengan permintaan mitra. Ubah bila bentrok; mitra dikabari jadwal barunya.</div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Work order lain di hari itu</label>
                            @forelse ($woHariItu as $wo)
                                <div class="small"><a href="{{ route('work-order.show', $wo->id) }}">{{ $wo->jadwal?->format('H:i') }} · {{ $wo->nomor }}</a> · {{ $wo->jenis->nama ?? '' }} · {{ \App\Models\WorkOrder::STATUS[$wo->status] ?? $wo->status }}</div>
                            @empty
                                <div class="small text-muted">Tidak ada work order aktif terjadwal di tanggal {{ $b->jadwal_minta->format('d-m-Y') }}.</div>
                            @endforelse
                        </div>
                        <div class="row g-2 mb-3">
                            <div class="col-6">
                                <label class="form-label" for="jenis_pekerjaan_id">Jenis WO</label>
                                <select class="form-select" id="jenis_pekerjaan_id" name="jenis_pekerjaan_id">
                                    @foreach ($jenis as $j)
                                        <option value="{{ $j->id }}" @selected((int) old('jenis_pekerjaan_id', $jenisSaran) === $j->id)>{{ $j->nama }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-6">
                                <label class="form-label" for="prioritas">Prioritas</label>
                                <select class="form-select" id="prioritas" name="prioritas">
                                    @foreach (\App\Models\WorkOrder::PRIORITAS as $k => $v)
                                        <option value="{{ $k }}" @selected(old('prioritas', 'normal') === $k)>{{ $v }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="tanggapan">Catatan untuk mitra</label>
                            <textarea class="form-control" id="tanggapan" name="tanggapan" rows="2" maxlength="1000" placeholder="opsional, mis. jam digeser karena ada pemasangan lain">{{ old('tanggapan') }}</textarea>
                        </div>
                        <button type="submit" class="btn btn-success w-100"><i class="bx bx-check me-1"></i> Terima &amp; buat Work Order</button>
                    </form>
                </div>
            </div>
            <div class="card">
                <h5 class="card-header">Tolak</h5>
                <div class="card-body">
                    <form method="POST" action="{{ route('booking-admin.tolak', $b->id) }}" onsubmit="return confirm('Tolak booking {{ $b->nomor }}?')">
                        @csrf
                        <textarea class="form-control mb-2" name="alasan" rows="2" maxlength="1000" required placeholder="Alasan penolakan (dikirim ke mitra)">{{ old('alasan') }}</textarea>
                        <button type="submit" class="btn btn-outline-danger w-100">Tolak booking</button>
                    </form>
                </div>
            </div>
        @else
            <div class="card"><div class="card-body text-muted small">
                Booking ini sudah {{ strtolower($labelStatus) }}{{ $b->diproses_at ? ' (diproses ' . $b->diproses_at->format('d-m-Y H:i') . ')' : '' }}.
                @if ($b->status === 'diterima') Booking otomatis selesai saat laporan kerja dari work order ini disetujui. @endif
            </div></div>
        @endif
    </div>
</div>
@endsection
