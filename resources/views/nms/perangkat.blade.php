@extends('nms.layout')
@section('judul', $p->nama)
@php($F = \App\Nms\Format::class)
@section('isi')
<div class="atas">
  <div>
    <h1>@include('nms._status', ['s' => $p->status]) {{ $p->nama }}</h1>
    <div class="sub">{{ $p->labelJenis() }} · <span class="mono">{{ $p->ip ?? '–' }}</span>
      @if ($p->info['sys_deskripsi'] ?? null) · {{ $p->info['sys_deskripsi'] }}@endif
      · cek terakhir {{ $p->terakhir_cek?->format('d M H:i') ?? '–' }}</div>
  </div>
  <div class="rentang" id="rentang">
    @foreach ($rentang as $k => $r)<a href="#" data-r="{{ $k }}" class="{{ $k === '1h' ? 'aktif' : '' }}">{{ $r['label'] }}</a> @endforeach
  </div>
</div>

<div class="kartu-baris">
  <div class="kartu"><div class="lbl">Latensi</div><div class="nilai">{{ $F::ms($p->latensi_ms) }}</div></div>
  <div class="kartu"><div class="lbl">Packet loss</div><div class="nilai">{{ $F::persen($p->loss_persen) }}</div></div>
  @if ($p->snmp_aktif)
    <div class="kartu"><div class="lbl">CPU</div><div class="nilai">{{ $F::persen($p->cpu_persen) }}</div></div>
    <div class="kartu"><div class="lbl">Memori</div><div class="nilai">{{ $F::persen($p->mem_persen) }}</div></div>
    <div class="kartu"><div class="lbl">Uptime</div><div class="nilai" style="font-size:18px">{{ $F::durasi($p->uptime_detik) }}</div></div>
  @endif
</div>
@if ($p->snmp_aktif && $p->snmp_ok === false)
  <div class="pesan warn">SNMP gagal pada putaran terakhir{{ ! empty($p->info['snmp_error']) ? ' (' . ($p->info['snmp_error_at'] ?? '') . '): ' . $p->info['snmp_error'] : '' }}.<br>Periksa community read-only, akses IP server di <span class="mono">/snmp community</span>, dan port UDP 161.</div>
@endif

@if (config('nms.pppoe.aktif') && \App\Nms\Models\Pppoe::tersedia() && ($jmlPppoe = \App\Nms\Models\Pppoe::where('perangkat_id', $p->id)->where('online', true)->count()) > 0)
  <div class="pesan info"><i class="bx bx-user-voice"></i> {{ $jmlPppoe }} sesi PPPoE online di router ini. <a href="{{ route('nms.pppoe', ['router' => $p->id]) }}">Lihat bandwidth per pelanggan</a></div>
@endif
<div class="grid2">
  <div class="panel"><h2>Ping: latensi & loss</h2><div id="g-ping" style="height:240px"></div></div>
  @if ($p->jenis === 'isp' && $p->uji_lewat)<div class="panel"><h2>Uji internet lewat ISP ini (→ {{ config('nms.mikrotik.target') }})</h2><div id="g-inet" style="height:240px"></div></div>@endif
  @if ($tautanPing->isNotEmpty() && \App\Nms\Probe\ProbeMikrotik::aktif() && config('nms.mikrotik.ping_link'))
    <div class="panel"><h2>Ping antar router (per link)</h2><div id="g-link" style="height:240px"></div>
      <div class="redup" style="font-size:11.5px;margin-top:4px">@foreach ($tautanPing as $t){{ $t->nama() }}: @if ($t->ping_ok === null)<span title="{{ $t->ping_error }}">{{ $t->ping_error ? 'belum terukur' : 'menunggu putaran' }}</span>@elseif ($t->ping_ok){{ round((float) $t->ping_ms, 1) }} ms · loss {{ (float) $t->ping_loss }}%@else<span style="color:var(--down)">gagal</span>@endif @unless ($loop->last) · @endunless @endforeach</div>
    </div>
  @endif
  @if ($p->snmp_aktif)<div class="panel"><h2>CPU & memori</h2><div id="g-sistem" style="height:240px"></div></div>@endif
</div>

@if ($isp->isNotEmpty())
<div class="panel">
  <h2>ISP / upstream</h2>
  <table class="tabel">
    <thead><tr><th>ISP</th><th>Peran</th><th>Status</th><th>Gateway</th><th>Latensi</th><th>Internet{{ \App\Nms\Probe\ProbeMikrotik::aktif() ? ' (→ ' . config('nms.mikrotik.target') . ')' : '' }}</th><th>Interface WAN</th><th>Trafik masuk / keluar</th></tr></thead>
    <tbody>
    @foreach ($isp as $i)
      @php($wan = $interfaces->firstWhere('nama', $i->if_wan))
      <tr>
        <td><b>{{ $i->nama }}</b></td>
        <td>{{ $i->peran_isp === 'backup' ? 'Backup ' . max(1, $i->urutan - 1) : 'Utama' }}</td>
        <td>@include('nms._status', ['s' => $i->status])</td>
        <td class="mono">{{ $i->ip ?? '–' }}</td>
        <td class="mono">{{ $F::ms($i->latensi_ms) }}</td>
        <td class="mono">@if (! $i->uji_lewat)<span class="redup" title="Atur jalur uji di Kelola (Tahap 1b)">tidak diuji</span>
          @elseif ($i->internet_ok === null)<span class="redup" title="{{ $i->internet_error }}">{{ $i->internet_error ? 'gagal diuji' : 'belum diuji' }}</span>
          @elseif ($i->internet_ok)<span class="lencana s-up">OK</span> {{ $F::ms($i->internet_ms) }}{{ $i->internet_loss ? ' · ' . $F::persen($i->internet_loss) : '' }}
          @else<span class="lencana s-down" title="{{ $i->internet_error }}">Gagal</span>@endif
          @if ($i->uji_lewat)<div class="redup" style="font-size:11px">{{ str_replace('_', '-', $i->uji_lewat) }}={{ $i->uji_nilai }}</div>@endif</td>
        <td class="mono">@if ($wan)<a href="?if={{ $wan->id }}#g-if">{{ $wan->nama }}</a>@else{{ $i->if_wan ?? '–' }}@endif</td>
        <td class="mono">{{ $wan ? $F::bps($wan->in_bps) . ' / ' . $F::bps($wan->out_bps) : '–' }}</td>
      </tr>
    @endforeach
    </tbody>
  </table>
</div>
@endif

@if ($p->snmp_aktif)
<div class="panel" id="panel-if">
  <h2>Trafik interface <span id="nama-if" class="mono" style="color:#fff;text-transform:none">{{ $ifTerpilih?->nama }}</span></h2>
  <div id="g-if" style="height:260px">@unless ($ifTerpilih)<p class="redup">Pilih interface di tabel bawah untuk melihat grafik trafik (MRTG).</p>@endunless</div>
</div>
<div class="panel" style="overflow-x:auto">
  <h2>Interface ({{ $interfaces->count() }})</h2>
  <table class="tabel">
    <thead><tr><th>Nama</th><th>Keterangan</th><th>Status</th><th>Kecepatan</th><th>Masuk</th><th>Keluar</th><th></th></tr></thead>
    <tbody>
    @forelse ($interfaces as $if)
      <tr>
        <td class="mono"><b>{{ $if->nama }}</b></td>
        <td class="redup">{{ $if->alias }}</td>
        <td>@if ($if->up() === true)<span class="lencana s-up">Up</span>@elseif ($if->up() === false)<span class="lencana s-down">Down</span>@else<span class="lencana s-unknown">?</span>@endif</td>
        <td class="mono">{{ $if->kecepatan_mbps ? $F::bps($if->kecepatan_mbps * 1e6) : '–' }}</td>
        <td class="mono">{{ $F::bps($if->in_bps) }}</td>
        <td class="mono">{{ $F::bps($if->out_bps) }}</td>
        <td><a href="#" class="tombol kecil pilih-if" data-id="{{ $if->id }}" data-nama="{{ $if->nama }}"><i class="bx bx-line-chart"></i> Grafik</a></td>
      </tr>
    @empty
      <tr><td colspan="7" class="redup">Belum ada data interface. Muncul setelah SNMP berhasil dibaca.</td></tr>
    @endforelse
    </tbody>
  </table>
</div>
@endif

<div class="panel">
  <h2>Riwayat perangkat ini</h2>
  @forelse ($kejadian as $k)
    <div style="padding:5px 0;border-bottom:1px solid #172033">
      <span class="lencana s-{{ $k->selesai ? 'unknown' : 'down' }}">{{ $k->labelJenis() }}</span>
      <span class="mono">{{ $k->mulai->format('d M H:i') }} – {{ $k->selesai?->format('d M H:i') ?? 'sekarang' }}</span>
      <span class="redup">({{ $F::durasi($k->durasiDetik()) }}) {{ $k->keterangan }}</span>
    </div>
  @empty
    <p class="redup">Belum ada kejadian.</p>
  @endforelse
</div>
@endsection

@push('skrip')
<script src="{{ asset('sneat/assets/vendor/libs/apex-charts/apexcharts.js') }}"></script>
<script>
(() => {
  const URL_GRAFIK = @json(route('nms.grafik'));
  const PERANGKAT = {{ $p->id }};
  let rentang = '1h';
  let ifId = {{ $ifTerpilih?->id ?? 'null' }};
  const grafik = {};

  const bps = v => {
    if (v === null || v === undefined) return '–';
    for (const [b, s] of [[1e9, 'Gbps'], [1e6, 'Mbps'], [1e3, 'kbps']]) if (v >= b) return (v / b).toFixed(v / b >= 100 ? 0 : 1) + ' ' + s;
    return Math.round(v) + ' bps';
  };
  const dasar = {
    chart: { type: 'area', height: '100%', background: 'transparent', foreColor: '#8391a7', toolbar: { show: false }, animations: { enabled: false }, zoom: { enabled: false } },
    theme: { mode: 'dark' },
    grid: { borderColor: '#1f2a3d', strokeDashArray: 3 },
    dataLabels: { enabled: false },
    stroke: { width: [2, 2, 1, 1], curve: 'straight', dashArray: [0, 0, 4, 4] },
    fill: { type: 'solid', opacity: [0.25, 0.08, 0, 0] },
    xaxis: { type: 'datetime', labels: { datetimeUTC: false } },
    tooltip: { theme: 'dark', x: { format: 'dd MMM HH:mm' } },
    legend: { position: 'top', horizontalAlign: 'left' },
    noData: { text: 'Belum ada data untuk rentang ini' },
  };

  function seri(titik, idx) { return titik.map(t => [t[0], t[idx]]); }

  async function ambil(sensor, interfaceId) {
    const q = new URLSearchParams({ sensor, perangkat: PERANGKAT, rentang });
    if (interfaceId) q.set('interface', interfaceId);
    const r = await fetch(URL_GRAFIK + '?' + q, { headers: { Accept: 'application/json', 'X-Idle-Ignore': '1' } });
    return r.ok ? r.json() : { titik: [], sumber: 'mentah' };
  }

  function gambar(id, opsi) {
    const el = document.getElementById(id);
    if (!el) return;
    if (grafik[id]) grafik[id].destroy();
    el.innerHTML = '';
    grafik[id] = new ApexCharts(el, Object.assign({}, dasar, opsi));
    grafik[id].render();
  }

  async function muat() {
    const ping = await ambil('ping');
    const s = [{ name: 'Latensi (ms)', type: 'area', data: seri(ping.titik, 1) }, { name: 'Loss (%)', type: 'column', data: seri(ping.titik, 2) }];
    if (ping.sumber === 'jam') s.push({ name: 'Latensi maks', type: 'line', data: seri(ping.titik, 3) });
    gambar('g-ping', {
      series: s, colors: ['#38bdf8', '#ef4444', '#7dd3fc'],
      yaxis: [{ title: { text: 'ms' }, min: 0, labels: { formatter: v => v === null ? '' : v.toFixed(0) } },
              { opposite: true, max: 100, min: 0, title: { text: 'loss %' }, labels: { formatter: v => v === null ? '' : v.toFixed(0) } },
              { show: false, seriesName: 'Latensi (ms)' }],
    });

    if (document.getElementById('g-inet')) {
      const inet = await ambil('inet');
      gambar('g-inet', {
        series: [{ name: 'Latensi internet (ms)', type: 'area', data: seri(inet.titik, 1) }, { name: 'Loss (%)', type: 'column', data: seri(inet.titik, 2) }],
        colors: ['#a78bfa', '#ef4444'],
        yaxis: [{ title: { text: 'ms' }, min: 0, labels: { formatter: v => v === null ? '' : v.toFixed(0) } },
                { opposite: true, max: 100, min: 0, title: { text: 'loss %' }, labels: { formatter: v => v === null ? '' : v.toFixed(0) } }],
      });
    }

    if (document.getElementById('g-link')) {
      const LINK = @json($tautanPing->map(fn ($t) => ['id' => $t->id, 'nama' => $t->nama()])->values());
      const hasil = await Promise.all(LINK.map(l => ambil('link', l.id)));
      gambar('g-link', {
        chart: Object.assign({}, dasar.chart, { type: 'line' }),
        series: LINK.map((l, i) => ({ name: l.nama + ' (ms)', data: seri(hasil[i].titik, 1) })),
        fill: { opacity: 0 }, stroke: { width: 2, curve: 'straight' },
        colors: ['#38bdf8', '#22c55e', '#f59e0b', '#a78bfa', '#f472b6', '#2dd4bf'],
        yaxis: { min: 0, title: { text: 'ms' }, labels: { formatter: v => v === null ? '' : v.toFixed(1) } },
      });
    }

    if (document.getElementById('g-sistem')) {
      const sys = await ambil('sistem');
      gambar('g-sistem', {
        chart: Object.assign({}, dasar.chart, { type: 'line' }),
        series: [{ name: 'CPU %', data: seri(sys.titik, 1) }, { name: 'Memori %', data: seri(sys.titik, 2) }],
        colors: ['#f59e0b', '#a78bfa'], fill: { opacity: 0 }, stroke: { width: 2, curve: 'straight' },
        yaxis: { min: 0, max: 100, labels: { formatter: v => v === null ? '' : v.toFixed(0) + '%' } },
      });
    }

    if (ifId) {
      const tr = await ambil('if', ifId);
      const s2 = [{ name: 'Masuk', data: seri(tr.titik, 1) }, { name: 'Keluar', data: seri(tr.titik, 2) }];
      if (tr.sumber === 'jam') s2.push({ name: 'Masuk maks', data: seri(tr.titik, 3) }, { name: 'Keluar maks', data: seri(tr.titik, 4) });
      gambar('g-if', {
        series: s2, colors: ['#22c55e', '#3b82f6', '#86efac', '#93c5fd'],
        yaxis: { min: 0, labels: { formatter: bps } }, tooltip: { theme: 'dark', x: { format: 'dd MMM HH:mm' }, y: { formatter: bps } },
      });
    }
  }

  document.querySelectorAll('#rentang a').forEach(a => a.addEventListener('click', e => {
    e.preventDefault();
    rentang = a.dataset.r;
    document.querySelectorAll('#rentang a').forEach(b => b.classList.toggle('aktif', b === a));
    muat();
  }));
  document.querySelectorAll('.pilih-if').forEach(a => a.addEventListener('click', e => {
    e.preventDefault();
    ifId = a.dataset.id;
    document.getElementById('nama-if').textContent = a.dataset.nama;
    muat();
    document.getElementById('panel-if').scrollIntoView({ behavior: 'smooth' });
  }));
  muat();
  setInterval(muat, 5 * 60 * 1000);
})();
</script>
@endpush
