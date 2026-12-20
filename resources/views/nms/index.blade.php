@extends('nms.layout')
@section('judul', 'Ringkasan')
@php($F = \App\Nms\Format::class)
@section('isi')
<div class="atas">
  <div>
    <h1>Ringkasan jaringan</h1>
    <div class="sub">
      @if ($putaran)
        Putaran terakhir {{ \Illuminate\Support\Carbon::parse($putaran['waktu'])->format('d M H:i') }} · {{ $putaran['perangkat'] }} perangkat · {{ $putaran['lama_detik'] }} detik
      @else
        Belum ada putaran. Data muncul setelah scheduler <span class="mono">nms:kumpulkan</span> berjalan (tiap 5 menit).
      @endif
      · halaman diperbarui tiap 60 detik
    </div>
  </div>
  @if (punyaIzin('nms.kelola'))
    <form method="POST" action="{{ route('nms.periksa') }}">@csrf<button class="tombol"><i class="bx bx-refresh"></i> Periksa sekarang</button></form>
  @endif
</div>

@if ($ringkas['internet'] === false)
  <div class="pesan gagal"><b>Internet putus:</b> semua IP acuan internet gagal di-ping.</div>
@endif
@if ($tautanPutus->isNotEmpty())
  <div class="pesan {{ $ringkas['router_down'] + $ringkas['router_terdampak'] === 0 ? 'warn' : 'gagal' }}">
    @if ($ringkas['router_down'] + $ringkas['router_terdampak'] === 0)
      <b>Ring terbuka, redundansi hilang:</b> semua router masih terjangkau, tapi satu link putus lagi bisa memutus sebagian jaringan.
    @else
      <b>Link putus:</b>
    @endif
    {{ $tautanPutus->map(fn ($t) => $t->nama())->implode(', ') }}
  </div>
@endif

<div class="kartu-baris">
  <div class="kartu"><div class="lbl">Router hidup</div><div class="nilai">{{ $ringkas['router_up'] }}<small> / {{ $ringkas['router_total'] }}</small></div></div>
  <div class="kartu"><div class="lbl">Router down</div><div class="nilai" style="color:{{ $ringkas['router_down'] ? 'var(--down)' : '#fff' }}">{{ $ringkas['router_down'] }}</div></div>
  <div class="kartu"><div class="lbl">Tak terjangkau (terdampak)</div><div class="nilai" style="color:{{ $ringkas['router_terdampak'] ? 'var(--dampak)' : '#fff' }}">{{ $ringkas['router_terdampak'] }}</div></div>
  <div class="kartu"><div class="lbl">ISP hidup</div><div class="nilai">{{ $ringkas['isp_up'] }}<small> / {{ $ringkas['isp_total'] }}</small></div></div>
  <div class="kartu"><div class="lbl">Internet</div><div class="nilai" style="font-size:18px;color:{{ $ringkas['internet'] === null ? 'var(--unk)' : ($ringkas['internet'] ? 'var(--up)' : 'var(--down)') }}">{{ $ringkas['internet'] === null ? 'Belum ada acuan' : ($ringkas['internet'] ? 'Terhubung' : 'Putus') }}</div></div>
</div>

<div class="panel">
  <h2>Router</h2>
  @if ($router->isEmpty())
    <p class="redup">Belum ada router. @if (punyaIzin('nms.kelola'))Tambahkan di <a href="{{ route('nms.kelola') }}">Kelola perangkat</a>.@endif</p>
  @else
  <div style="overflow-x:auto">
  <table class="tabel">
    <thead><tr><th>Router</th><th>Status</th><th>Latensi</th><th>Loss</th><th>CPU</th><th>Memori</th><th>Uptime</th><th>ISP</th><th>Sejak</th></tr></thead>
    <tbody>
    @foreach ($router as $p)
      @php($daftarIsp = $isp->get($p->id, collect()))
      <tr>
        <td><a href="{{ route('nms.perangkat', $p->id) }}"><b>{{ $p->nama }}</b></a><div class="redup mono" style="font-size:11px">{{ $p->ip }} · {{ $p->jenis === 'router_core' ? 'core' : 'distribusi' }}</div></td>
        <td>@include('nms._status', ['s' => $p->status])</td>
        <td class="mono">{{ $F::ms($p->latensi_ms) }}</td>
        <td class="mono">{{ $F::persen($p->loss_persen) }}</td>
        <td class="mono">@if ($p->cpu_persen !== null)<div class="bar" title="{{ $p->cpu_persen }}%"><span style="width:{{ min(100, $p->cpu_persen) }}%;background:{{ $p->cpu_persen > 80 ? 'var(--down)' : ($p->cpu_persen > 60 ? 'var(--warn)' : 'var(--up)') }}"></span></div>{{ $F::persen($p->cpu_persen) }}@else – @endif</td>
        <td class="mono">{{ $F::persen($p->mem_persen) }}</td>
        <td class="mono">{{ $F::durasi($p->uptime_detik) }}</td>
        <td>
          @forelse ($daftarIsp as $i)
            <span class="lencana s-{{ $i->status }}" title="{{ $i->peran_isp === 'backup' ? 'Backup' : 'Utama' }} · {{ $i->labelStatus() }}{{ $i->uji_lewat ? ' · internet ' . ($i->internet_ok === null ? 'belum diuji' : ($i->internet_ok ? $F::ms($i->internet_ms) : 'gagal')) : '' }}">{{ $i->nama }}@if ($i->uji_lewat && $i->internet_ok === false) <i class="bx bx-world" style="color:var(--down)"></i>@endif</span>
          @empty <span class="redup">–</span>
          @endforelse
          @if ($daftarIsp->isNotEmpty())<div class="redup" style="font-size:11px">{{ $daftarIsp->whereIn('status', ['up', 'peringatan'])->count() }}/{{ $daftarIsp->count() }} hidup</div>@endif
        </td>
        <td class="redup" style="font-size:12px">{{ $p->status_sejak?->diffForHumans() ?? '–' }}</td>
      </tr>
    @endforeach
    </tbody>
  </table>
  </div>
  @endif
</div>

<div class="grid2">
  <div class="panel">
    <h2>Kejadian berlangsung ({{ $terbuka->count() }})</h2>
    @forelse ($terbuka as $k)
      <div style="padding:6px 0;border-bottom:1px solid #172033">
        <span class="lencana s-{{ in_array($k->jenis, ['peringatan', 'failover', 'tautan_putus']) ? 'peringatan' : ($k->jenis === 'terdampak' ? 'terdampak' : 'down') }}">{{ $k->labelJenis() }}</span>
        <b>{{ $k->perangkat?->nama ?? $k->tautan?->nama() ?? 'Jaringan' }}</b>
        <span class="redup">· sejak {{ $k->mulai->format('d M H:i') }} ({{ \App\Nms\Format::durasi($k->durasiDetik()) }})</span>
        @if ($k->keterangan)<div class="redup" style="font-size:12px">{{ $k->keterangan }}</div>@endif
      </div>
    @empty
      <p class="redup">Tidak ada gangguan. Semua normal.</p>
    @endforelse
  </div>
  <div class="panel">
    <h2>Acuan internet</h2>
    @forelse ($acuan as $a)
      <div style="display:flex;justify-content:space-between;padding:5px 0;border-bottom:1px solid #172033">
        <span>@include('nms._status', ['s' => $a->status]) {{ $a->nama }} <span class="redup mono">{{ $a->ip }}</span></span>
        <span class="mono">{{ $F::ms($a->latensi_ms) }} · {{ $F::persen($a->loss_persen) }}</span>
      </div>
    @empty
      <p class="redup">Belum ada IP acuan (contoh 1.1.1.1, 8.8.8.8). Internet dinyatakan putus bila semua acuan gagal.</p>
    @endforelse
  </div>
</div>
@endsection
@push('skrip')
<script>setTimeout(() => location.reload(), 60000);</script>
@endpush
