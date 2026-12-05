@extends('layouts.app_sneat')

@section('content')
@php
    $aksi = $ikut ? collect(\App\Services\AlurWorkOrder::AKSI_TEKNISI)->filter(fn ($a) => in_array($wo->status, $a[0], true))->keys() : collect();
@endphp
<div class="d-flex justify-content-between align-items-center mb-3 gap-2">
    <h4 class="fw-bold mb-0">{{ $wo->nomor }}</h4>
    {!! $wo->badgeStatus() !!}
</div>

<div class="card mb-3">
    <div class="card-body">
        <div class="fw-semibold">{{ $wo->jenis->nama ?? '-' }}
            @if (in_array($wo->prioritas, ['tinggi', 'darurat'], true))
                <span class="badge {{ $wo->prioritas === 'darurat' ? 'bg-danger' : 'bg-label-danger' }}">{{ \App\Models\WorkOrder::PRIORITAS[$wo->prioritas] }}</span>
            @endif
        </div>
        <div class="small {{ $wo->terlambat() ? 'text-danger fw-semibold' : 'text-muted' }}"><i class="bx bx-time-five"></i> {{ $wo->jadwal?->format('d-m-Y H:i') ?? 'tanpa jadwal' }}</div>
        <div class="small"><i class="bx bx-map-pin"></i> {{ $wo->alamatTampil() }}</div>
        <div class="mt-2" style="white-space: pre-line">{{ $wo->deskripsi }}</div>
        <div class="small text-muted mt-2">Tim: {{ $wo->penugasan->isEmpty() ? 'belum ada' : $wo->penugasan->map(fn ($t) => ($nama[$t->user_id] ?? '#' . $t->user_id) . ($t->utama ? ' (utama)' : ''))->implode(', ') }}</div>

        @if (! $ikut)
            <div class="mt-3">
                @if ($wo->status === 'baru' && $wo->penugasan->isEmpty())
                    <form method="POST" action="{{ route('tugas.ambil', $wo->id) }}">
                        @csrf
                        <button class="btn btn-primary w-100"><i class="bx bx-hand me-1"></i> Ambil pekerjaan ini</button>
                    </form>
                @elseif (in_array($wo->status, ['ditugaskan', 'dikerjakan', 'tertunda'], true))
                    <form method="POST" action="{{ route('tugas.gabung', $wo->id) }}">
                        @csrf
                        <button class="btn btn-outline-primary w-100"><i class="bx bx-group me-1"></i> Gabung membantu</button>
                    </form>
                @endif
            </div>
        @endif
    </div>
</div>

@include('admin.fsm.partials.prioritas_wo', ['wo' => $wo, 'admin' => false])

<div class="card mb-3">
    <h6 class="card-header">
        @if ($wo->cakupan === 'desa')
            Gangguan desa {{ $wo->desa }} @if ($wo->jumlah_pelanggan_desa)<span class="text-muted small">(±{{ $wo->jumlah_pelanggan_desa }} pelanggan)</span>@endif
        @else
            Pelanggan ({{ $wo->pelanggan->count() }})
        @endif
    </h6>
    <ul class="list-group list-group-flush">
        @forelse ($wo->pelanggan as $p)
            @php
                $s = $p->snapshot;
                $telepon = preg_replace('/\D/', '', (string) ($s['telepon'] ?? ''));
                $wa = $telepon ? preg_replace('/^0/', '62', $telepon) : null;
            @endphp
            <li class="list-group-item">
                <div class="fw-semibold">{{ $s['nama'] ?? '-' }} <span class="small text-muted">{{ $s['kode'] ?? '' }}</span>
                    @if (! empty($s['rating']['score']))<span class="badge {{ $s['rating']['score'] >= (int) config('fsm.rating_tinggi', 8) ? 'bg-warning text-dark' : 'bg-label-secondary' }}">★ {{ $s['rating']['score'] }}</span>@endif</div>
                <div class="small">{{ $s['alamat'] ?? '' }}{{ ! empty($s['desa']) ? ', ' . $s['desa'] : '' }}</div>
                @if (! empty($s['layanan']['paket']))<div class="small text-muted">Paket {{ $s['layanan']['paket'] }}</div>@endif
                <div class="d-flex flex-wrap gap-2 mt-1">
                    @if ($telepon)
                        <a href="tel:{{ $telepon }}" class="btn btn-sm btn-outline-primary"><i class="bx bx-phone"></i></a>
                        <a href="https://wa.me/{{ $wa }}" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-success"><i class="bx bxl-whatsapp"></i></a>
                    @endif
                    @if (! empty($s['latitude']) && ! empty($s['longitude']))
                        <a href="https://www.google.com/maps/search/?api=1&query={{ urlencode($s['latitude'] . ',' . $s['longitude']) }}" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-secondary"><i class="bx bx-map"></i></a>
                    @endif
                </div>
            </li>
        @empty
            <li class="list-group-item small text-muted">{{ $wo->cakupan === 'desa' ? 'Semua pelanggan di desa ini dianggap terdampak.' : 'Tanpa pelanggan.' }}</li>
        @endforelse
    </ul>
</div>

@if ($aksi->isNotEmpty())
    <div class="card mb-3">
        <div class="card-body">
            <form method="POST" action="{{ route('tugas.aksi', $wo->id) }}">
                @csrf
                <label class="form-label" for="catatan">Catatan <span class="text-muted small">(wajib untuk Tunda & Selesai)</span></label>
                <textarea class="form-control mb-3" id="catatan" name="catatan" rows="3" maxlength="2000" placeholder="mis. Kabel disambung ulang, 12 pelanggan normal kembali">{{ old('catatan') }}</textarea>
                <div class="d-flex flex-wrap gap-2">
                    @foreach ($aksi as $a)
                        <button name="aksi" value="{{ $a }}" class="btn {{ $a === 'selesai' ? 'btn-success' : ($a === 'tunda' ? 'btn-outline-warning' : 'btn-primary') }}">
                            {{ \App\Services\AlurWorkOrder::LABEL_AKSI[$a] }}
                        </button>
                    @endforeach
                </div>
            </form>
        </div>
    </div>
@endif

@if ($ikut && in_array($wo->status, ['ditugaskan', 'dikerjakan', 'tertunda'], true))
    @php
        $maksJu = (int) \App\Services\Kpi\PengaturanKpi::get('kpi_maks_jadwal_ulang');
        $sisaJu = max(0, $maksJu - $wo->jadwalUlang->count());
    @endphp
    <div class="card mb-3">
        <div class="card-body">
            <h6 class="mb-1"><i class="bx bx-calendar-x"></i> Pelanggan tidak di rumah?</h6>
            <p class="small text-muted mb-2">Jadwalkan ulang dengan foto bukti (mis. depan rumah). Tidak mengurangi KPI: tepat jadwal dihitung dari jadwal baru.
                Admin dikabari dan bisa menolak bila tidak sesuai. Sisa {{ $sisaJu }} dari {{ $maksJu }} kali untuk WO ini.</p>
            @if ($sisaJu > 0)
                <form method="POST" action="{{ route('tugas.jadwal-ulang', $wo->id) }}" enctype="multipart/form-data" class="row g-2">
                    @csrf
                    <div class="col-md-4">
                        <label class="form-label small mb-1">Jadwal baru</label>
                        <input type="datetime-local" class="form-control form-control-sm" name="jadwal_baru" value="{{ old('jadwal_baru') }}" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small mb-1">Foto bukti (wajib)</label>
                        <input type="file" class="form-control form-control-sm" name="foto" accept="image/*" capture="environment" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small mb-1">Alasan</label>
                        <input type="text" class="form-control form-control-sm" name="alasan" maxlength="500" value="{{ old('alasan') }}" required placeholder="mis. rumah kosong, ditelepon tidak aktif">
                    </div>
                    <div class="col-12"><button class="btn btn-outline-warning btn-sm" onclick="return confirm('Jadwalkan ulang WO ini?')">Jadwalkan ulang</button></div>
                </form>
            @else
                <div class="small text-danger">Batas jadwal ulang tercapai. Hubungi admin untuk mengubah jadwal.</div>
            @endif
        </div>
    </div>
@endif

@if ($ikut && $wo->status === 'selesai')
    <div class="card mb-3">
        <div class="card-body">
            @if ($wo->laporan && in_array($wo->laporan->status, ['draft', 'reject'], true))
                {{-- C4: draf dibuat otomatis saat WO selesai; teknisi memeriksa lalu mengirim --}}
                <p class="mb-2">
                    Draf laporan kerja <strong>#{{ $wo->laporan->id }}</strong> sudah dibuat dari work order ini
                    <span class="badge bg-label-{{ \App\Models\LaporanKerja::warnaStatus($wo->laporan->status) }}">{{ $wo->laporan->status }}</span>.
                    Periksa jam & keterangan, lengkapi barang, kendaraan, dan foto, lalu kirim.
                </p>
                @if (\App\Services\LaporanDariWorkOrder::perluPeriksaJam($wo))
                    <div class="alert alert-warning small py-2"><i class="bx bx-time-five me-1"></i> Pekerjaan ini sempat ditunda. Jam laporan memakai sesi kerja terakhir; sesi sebelumnya ditulis di keterangan. <strong>Periksa jam.</strong></div>
                @endif
                <a href="{{ route('laporan.edit', $wo->laporan->id) }}" class="btn btn-primary"><i class="bx bx-edit me-1"></i> Periksa & kirim laporan</a>
            @elseif ($wo->laporan)
                Laporan kerja sudah dibuat: <a href="{{ route('laporan.index') }}">#{{ $wo->laporan->id }}</a> ({{ $wo->laporan->status }})
            @else
                <p class="mb-2">Pekerjaan selesai. Buat laporan kerja agar masuk approval admin (data dari work order sudah terisi).</p>
                <a href="{{ route('laporan.create', ['wo' => $wo->id]) }}" class="btn btn-primary"><i class="bx bx-file me-1"></i> Buat laporan kerja</a>
            @endif
        </div>
    </div>
@endif

<div class="card">
    <h6 class="card-header">Riwayat</h6>
    <ul class="list-group list-group-flush small">
        @foreach ($wo->log as $l)
            <li class="list-group-item">
                <strong>{{ ucfirst(str_replace('_', ' ', $l->aksi)) }}</strong> · {{ $l->user_nama }} · {{ $l->created_at?->format('d-m H:i') }}
                @if ($l->catatan)<div class="text-muted" style="white-space: pre-line">{{ $l->catatan }}</div>@endif
            </li>
        @endforeach
    </ul>
</div>
@endsection
