@extends('layouts.app_sneat_admin')

@section('content')
{{-- Status Server: hasil App\Services\KondisiServer (hanya membaca, tidak mengubah server) --}}
@php
    $gaya = [
        'masalah' => ['danger', 'bx-error-circle', 'Perlu diperbaiki'],
        'peringatan' => ['warning', 'bx-error', 'Disarankan'],
        'ok' => ['success', 'bx-check-circle', 'Normal'],
        'info' => ['info', 'bx-info-circle', 'Info'],
    ];
@endphp
<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2" data-status-server>
    <div>
        <h4 class="fw-bold mb-1">Status Server</h4>
        <p class="text-muted mb-0">Apa yang kurang di server agar web berjalan normal. Diperiksa {{ now()->translatedFormat('d M Y H:i') }}.</p>
    </div>
    <a href="{{ route('status-server.index', ['segarkan' => 1]) }}" class="btn btn-sm btn-outline-primary"><i class="bx bx-refresh me-1"></i> Periksa ulang</a>
</div>

<div class="row g-3 mb-4">
    @foreach (['masalah', 'peringatan', 'ok', 'info'] as $s)
        <div class="col-6 col-md-3">
            <div class="card h-100">
                <div class="card-body d-flex align-items-center gap-3 py-3">
                    <span class="avatar flex-shrink-0"><span class="avatar-initial rounded bg-label-{{ $gaya[$s][0] }}"><i class="bx {{ $gaya[$s][1] }}"></i></span></span>
                    <div>
                        <div class="h4 mb-0" data-jumlah="{{ $s }}">{{ $jumlah[$s] ?? 0 }}</div>
                        <small class="text-muted">{{ $gaya[$s][2] }}</small>
                    </div>
                </div>
            </div>
        </div>
    @endforeach
</div>

@if (($jumlah['masalah'] ?? 0) === 0 && ($jumlah['peringatan'] ?? 0) === 0)
    <div class="alert alert-success"><i class="bx bx-check-circle me-1"></i> Semua kebutuhan web terpenuhi.</div>
@endif

@foreach ($hasil as $judul => $baris)
    <div class="card mb-4">
        <h5 class="card-header">{{ $judul }}</h5>
        <div class="table-responsive">
            <table class="table mb-0">
                <thead>
                    <tr><th style="width: 22%">Pemeriksaan</th><th style="width: 12%">Status</th><th style="width: 28%">Kondisi</th><th>Saran</th></tr>
                </thead>
                <tbody>
                    @foreach ($baris as $b)
                        @php [$warna, $ikon, $label] = $gaya[$b['status']] ?? $gaya['info']; @endphp
                        <tr data-cek="{{ $b['status'] }}">
                            <td class="fw-medium">{{ $b['nama'] }}</td>
                            <td><span class="badge bg-label-{{ $warna }}"><i class="bx {{ $ikon }} me-1"></i>{{ $label }}</span></td>
                            <td class="small" style="word-break: break-word">{{ $b['nilai'] }}</td>
                            <td class="small" style="word-break: break-word">
                                @if ($b['saran'])
                                    {!! preg_replace('/`([^`]+)`/', '<code>$1</code>', e($b['saran'])) !!}
                                @else
                                    <span class="text-muted">-</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endforeach

{{-- Panduan scheduler otomatis: perintah disusun dari server yang terdeteksi (App\Services\PanduanCron) --}}
<div class="card mb-4" id="panduan-cron" data-panduan-cron>
    <h5 class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <span><i class="bx bx-time-five me-1"></i> Panduan scheduler otomatis (schedule:run tiap menit)</span>
        @if ($cron['linux'])
            <a href="{{ route('status-server.skrip-cron') }}" class="btn btn-sm btn-primary"><i class="bx bx-download me-1"></i> Unduh pasang-scheduler.sh</a>
        @endif
    </h5>
    <div class="card-body">
        <p class="small mb-2">
            Terdeteksi: <strong>{{ $cron['distro'] ?? $cron['os'] }}</strong>
            @if ($cron['user']) · user web <code>{{ $cron['user'] }}</code>@endif
            · PHP CLI <code>{{ $cron['php'] }}</code> · folder <code>{{ $cron['folder'] }}</code>
        </p>
        <p class="small text-muted">Scheduler menjalankan pemantau gangguan, pengingat jadwal & absensi, dan pembersihan data otomatis.
            Cukup dipasang sekali; setelah 1–2 menit, baris "Cron (schedule:run)" di atas berubah jadi Normal.</p>

        @if ($cron['linux'])
            <h6 class="mt-3">Cara 1 — skrip otomatis (disarankan)</h6>
            <p class="small mb-1">Unduh skrip di kanan atas, salin ke server, lalu jalankan sebagai root. Skrip memasang cron bila belum ada,
                menambah baris crontab untuk user web (baris lama diganti, tidak dobel), lalu menguji sekali.</p>
            <pre class="bg-lighter p-2 rounded small mb-3"><code>sudo bash pasang-scheduler.sh</code></pre>
            <h6>Cara 2 — perintah manual</h6>
        @endif
        @foreach ($cron['perintah'] as $p)
            <p class="small mb-1">{{ $loop->iteration }}. {{ $p['judul'] }}</p>
            <pre class="bg-lighter p-2 rounded small mb-3" style="white-space: pre-wrap; word-break: break-all"><code>{{ $p['kode'] }}</code></pre>
        @endforeach
        @unless ($cron['windows'])
            <p class="small text-muted mb-0">Jangan pasang crontab untuk root: file cache/log yang dibuat root membuat web (user {{ $cron['user'] ?? 'www-data' }}) gagal menulis.
                Bila user web di server Anda berbeda, ganti <code>{{ $cron['user'] ?? 'www-data' }}</code> pada perintah di atas.</p>
        @endunless
    </div>
</div>
@endsection
