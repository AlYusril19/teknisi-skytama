@extends('layouts.app_sneat_admin')

@section('content')
@php
    use App\Services\Performa\PerformaTeknisi as P;
    use App\Services\Performa\BarangPerforma as B;
    $nama = fn ($u) => $hasil['orang'][$u]['nama'] ?? ('User #' . $u);
    $tim = fn ($b, $selain = null) => collect(array_keys($b['porsi']))->reject(fn ($u) => $u === $selain)->map($nama)->implode(', ');
    $bukaLaporan = punyaIzin('laporan.lihat');
@endphp
<div class="d-flex justify-content-between align-items-start mb-4 flex-wrap gap-2">
    <div>
        <h4 class="fw-bold mb-1">{{ $orang['nama'] }}</h4>
        <p class="text-muted mb-0">{{ $orang['peran'] === 'helper' ? 'Helper' : 'Teknisi' }}{{ $orang['aktif'] ? '' : ' · arsip' }} · {{ $orang['laporan'] }} laporan, {{ $orang['sendiri'] }} dikerjakan sendiri</p>
    </div>
    <a href="{{ route('performa.index', $filter) }}" class="btn btn-outline-secondary btn-sm"><i class="bx bx-arrow-back me-1"></i> Semua orang</a>
</div>

@include('admin.performa.filter', ['aksi' => route('performa.show', $uid)])

@if ($orang['pasangan'])
    <div class="alert alert-warning">Hampir selalu bekerja dengan {{ $nama($orang['pasangan']) }}, jadi performa keduanya belum bisa dipisahkan. Hasil di bawah adalah performa pasangan.</div>
@endif

<div class="row">
    <div class="col-lg-7 mb-4">
        <div class="card h-100">
            <h5 class="card-header">Dibanding orang lain</h5>
            <div class="table-responsive">
                <table class="table" id="tabelBanding">
                    <thead><tr><th>Dibanding</th><th>Hasil</th><th class="text-end">Keyakinan</th><th class="text-end">Bekerja bersama</th></tr></thead>
                    <tbody>
                        <tr><td class="fw-semibold">Rata-rata tim</td><td>@include('admin.performa.hasil', ['b' => $orang])</td><td class="text-end">{{ $orang['yakin'] !== null ? round(min(0.99, $orang['yakin']) * 100) . '%' : '-' }}</td><td></td></tr>
                        @foreach (collect($orang['banding'])->sortByDesc('yakin') as $u => $b)
                            <tr><td>{{ $nama($u) }}{{ $hasil['orang'][$u]['aktif'] ? '' : ' (arsip)' }}</td><td>@include('admin.performa.hasil', ['b' => $b])</td><td class="text-end">{{ round(min(0.99, $b['yakin']) * 100) }}%</td><td class="text-end">{{ ($orang['rekan'][$u] ?? 0) ?: '-' }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-lg-5 mb-4">
        <div class="card h-100">
            <h5 class="card-header">Lama per jenis pekerjaan</h5>
            <div class="table-responsive">
                <table class="table table-sm">
                    <thead><tr><th>Jenis</th><th class="text-end">Laporan</th><th class="text-end">Nilai tengah</th><th class="text-end">Semua</th></tr></thead>
                    <tbody>
                        @foreach ($jenis as $j => $d)
                            <tr><td>{{ P::JENIS[$j] }}</td><td class="text-end">{{ $d['jumlah'] }}</td><td class="text-end fw-semibold">{{ P::lama($d['median']) }}</td><td class="text-end text-muted">{{ P::lama($hasil['jenis'][$j]['median']) }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="card-body pt-3 small text-muted">Semua = nilai tengah semua orang. Angka mentah, belum disesuaikan dengan berat pekerjaan. Untuk menilai orangnya, pakai tabel "Dibanding orang lain".</div>
        </div>
    </div>
</div>

<div class="card mb-4" id="disiplinOrang">
    <h5 class="card-header">Disiplin kerja</h5>
    @if (! $disiplin)
        <div class="card-body text-muted">Belum ada data absensi atau catatan work order pada periode ini.</div>
    @else
        @php $h = $disiplin['hadir']; $w = $disiplin['wo']; @endphp
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-4"><div class="small text-muted">Nilai</div>@include('admin.performa.nilai_disiplin', ['nilai' => $disiplin['nilai']])</div>
                <div class="col-md-4"><div class="small text-muted">Kehadiran</div>
                    @include('admin.performa.nilai_disiplin', ['nilai' => $disiplin['nilai_hadir']])
                    <div class="small text-muted mt-1">{{ $h ? 'Hadir ' . $h['hadir'] . ' dari ' . $h['wajib'] . ' hari wajib' : 'Belum ada absensi' }}</div></div>
                <div class="col-md-4"><div class="small text-muted">Work order</div>
                    @include('admin.performa.nilai_disiplin', ['nilai' => $disiplin['nilai_wo']])
                    <div class="small text-muted mt-1">{{ $w ? $w['bercatatan'] . ' dari ' . $w['jumlah'] . ' WO punya catatan disiplin' : 'Belum ada work order' }}</div></div>
            </div>
            @if ($disiplin['daftar'])
                <details class="mt-3">
                    <summary>{{ $disiplin['kejadian'] }} kejadian{{ $disiplin['kejadian'] > count($disiplin['daftar']) ? ', ditampilkan ' . count($disiplin['daftar']) . ' terbaru' : '' }}</summary>
                    <ul class="list-unstyled small mb-0 mt-2">
                        @foreach ($disiplin['daftar'] as $x)
                            <li class="mb-1"><span class="text-muted">{{ \Carbon\Carbon::parse($x['tanggal'])->format('d-m-Y') }}</span> · {{ $x['jenis'] }}@if ($x['wo']) · @if (punyaIzin('work_order'))<a href="{{ route('work-order.show', $x['wo']) }}">{{ $x['nomor'] }}</a>@else{{ $x['nomor'] }}@endif @endif{{ $x['status'] === 'diajukan' ? ' · pengecualian menunggu keputusan' : '' }}</li>
                        @endforeach
                    </ul>
                </details>
            @endif
        </div>
    @endif
</div>

<div class="card mb-4">
    <h5 class="card-header">Pekerjaan dan kasus serupa</h5>
    <div class="table-responsive">
        <table class="table" id="tabelPekerjaan">
            <thead><tr><th>Pekerjaan</th><th class="text-end">Lama</th><th class="text-end">Normalnya</th><th>Kasus serupa oleh orang lain</th></tr></thead>
            <tbody>
                @forelse ($laporan as $b)
                    <tr>
                        <td style="min-width: 16rem">
                            <div class="small text-muted">{{ \Carbon\Carbon::parse($b['tanggal'])->format('d-m-Y') }} · {{ P::JENIS[$b['jenis']] }}{{ $b['tarik'] ? ' · kabel ' . number_format($b['meter'], 0, ',', '.') . ' m' : '' }}</div>
                            @if ($bukaLaporan)<a href="{{ route('laporan-admin.show', $b['id']) }}">{{ $b['teks'] ?: 'Laporan ' . $b['id'] }}</a>@else{{ $b['teks'] ?: 'Laporan ' . $b['id'] }}@endif
                            <div class="small text-muted">{{ $b['tim'] > 1 ? 'Bersama ' . $tim($b, $uid) : 'Sendiri' }}</div>
                        </td>
                        <td class="text-end text-nowrap fw-semibold">{{ P::lama($b['menit']) }}</td>
                        <td class="text-end text-nowrap">{{ P::lama($b['normal']) }}</td>
                        <td style="min-width: 15rem">
                            @if ($b['kembar'])
                                <details>
                                    <summary>Nilai tengah {{ P::lama(P::median(array_column($b['kembar'], 'menit'))) }} dari {{ count($b['kembar']) }} pekerjaan</summary>
                                    <ul class="list-unstyled small mb-0 mt-2">
                                        @foreach ($b['kembar'] as $k)
                                            <li class="mb-2"><span class="fw-semibold">{{ P::lama($k['menit']) }}</span> · {{ $tim($k) }}{{ $k['tarik'] ? ' · kabel ' . number_format($k['meter'], 0, ',', '.') . ' m' : '' }}@if (array_intersect($k['pelanggan'], $b['pelanggan'])) · pelanggan yang sama @endif
                                                <div class="text-muted">{{ \Carbon\Carbon::parse($k['tanggal'])->format('d-m-Y') }} · {{ $k['teks'] }}</div></li>
                                        @endforeach
                                    </ul>
                                </details>
                            @else
                                <span class="text-muted">Belum ada</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="text-center text-muted">Tidak ada pekerjaan pada filter ini.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="card-body pt-3">
        <p class="small text-muted">Normalnya = perkiraan bila dikerjakan tim dengan kemampuan rata-rata. Perkiraan satu pekerjaan sering meleset jauh, jadi pakai hanya sebagai petunjuk.</p>
        {{ $laporan->links('pagination::bootstrap-5') }}
    </div>
</div>
@endsection
