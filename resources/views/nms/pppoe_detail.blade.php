@extends('nms.layout')
@section('judul', $p->namaTampil())
@php($F = \App\Nms\Format::class)
@section('isi')
<div class="atas">
  <div>
    <h1>@if ($p->online)<span class="lencana s-up">Online</span>@else<span class="lencana s-unknown">Offline</span>@endif {{ $p->namaTampil() }}</h1>
    <div class="sub"><span class="mono">{{ $p->username }}</span> · {{ $p->pelanggan_kode ?? 'belum terhubung ke Billing' }}{{ $p->paket ? ' · ' . $p->paket : '' }}
      · router <a href="{{ route('nms.perangkat', $p->perangkat_id) }}">{{ $p->perangkat?->nama }}</a> · IP <span class="mono">{{ $p->ip ?? '–' }}</span>
      · terlihat {{ $p->terlihat_at?->format('d M H:i') ?? '–' }}</div>
  </div>
  <div class="rentang" id="rentang">
    @foreach ($rentang as $k => $r)<a href="#" data-r="{{ $k }}" class="{{ $k === '1h' ? 'aktif' : '' }}">{{ $r['label'] }}</a> @endforeach
  </div>
</div>

<div class="kartu-baris">
  <div class="kartu"><div class="lbl">Unduh / unggah (5 menit)</div><div class="nilai" style="font-size:18px">{{ $F::bps($p->unduh_bps) }} <small>/ {{ $F::bps($p->unggah_bps) }}</small></div></div>
  <div class="kartu"><div class="lbl">Puncak hari ini</div><div class="nilai" style="font-size:18px">{{ $F::bps($hariIni->mu ?? null) }} <small>/ {{ $F::bps($hariIni->mg ?? null) }}</small></div></div>
  <div class="kartu"><div class="lbl">Kuota hari ini</div><div class="nilai" style="font-size:18px">{{ $F::byte($kuota['hari']) }}</div></div>
  <div class="kartu"><div class="lbl">Kuota bulan ini</div><div class="nilai" style="font-size:18px">{{ $F::byte($kuota['bulan']) }}</div></div>
  <div class="kartu"><div class="lbl">Ping terakhir</div><div class="nilai" style="font-size:18px">{{ $F::ms($p->ping_ms) }} <small>{{ $p->ping_loss !== null ? 'loss ' . $F::persen($p->ping_loss) : '' }}</small></div>
    <div style="margin-top:4px">@include('nms._kualitas', ['k' => $p->online ? $p->kualitas : null])</div></div>
</div>

<div class="panel">
  <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap">
    <h2 style="margin:0">Grafik live (per 3 detik)</h2>
    <div>
      <span id="live-status" class="redup" style="font-size:12px;margin-right:8px"></span>
      <button class="tombol" id="live-tombol" @disabled(! $p->online)><i class="bx bx-play"></i> Mulai live</button>
    </div>
  </div>
  <div id="g-live" style="height:220px;margin-top:10px" hidden></div>
</div>

<div class="grid2">
  <div class="panel"><h2>Bandwidth</h2><div id="g-bw" style="height:250px"></div></div>
  <div class="panel"><h2>Ping kualitas</h2><div id="g-ping" style="height:250px"></div></div>
</div>

<div class="panel" style="overflow-x:auto">
  <h2>Pemakaian harian (31 hari)</h2>
  <table class="tabel">
    <thead><tr><th>Tanggal</th><th>Unduh</th><th>Unggah</th><th>Total</th><th>Puncak unduh</th><th>Rata-rata ping</th><th>Loss</th></tr></thead>
    <tbody>
      <tr>
        <td><b>Hari ini</b> <span class="redup">(berjalan)</span></td>
        <td class="mono">{{ $F::byte($hariIni->u ?? 0) }}</td><td class="mono">{{ $F::byte($hariIni->g ?? 0) }}</td>
        <td class="mono">{{ $F::byte(($hariIni->u ?? 0) + ($hariIni->g ?? 0)) }}</td><td class="mono">{{ $F::bps($hariIni->mu ?? null) }}</td>
        <td class="mono">{{ $F::ms(isset($hariIni->p) ? (float) $hariIni->p : null) }}</td><td class="mono">{{ $F::persen(isset($hariIni->l) ? (float) $hariIni->l : null) }}</td>
      </tr>
      @foreach ($harian as $h)
      <tr>
        <td>{{ \Illuminate\Support\Carbon::parse($h->waktu)->translatedFormat('D, d M Y') }}</td>
        <td class="mono">{{ $F::byte($h->byte_unduh) }}</td><td class="mono">{{ $F::byte($h->byte_unggah) }}</td>
        <td class="mono">{{ $F::byte($h->byte_unduh + $h->byte_unggah) }}</td><td class="mono">{{ $F::bps($h->unduh_max) }}</td>
        <td class="mono">{{ $F::ms($h->ping_ms) }}</td><td class="mono">{{ $F::persen($h->ping_loss) }}</td>
      </tr>
      @endforeach
    </tbody>
  </table>
</div>
@endsection

@push('skrip')
<script src="{{ asset('sneat/assets/vendor/libs/apex-charts/apexcharts.js') }}"></script>
<script>
(() => {
  const URL_GRAFIK = @json(route('nms.pppoe.grafik', $p->id));
  const URL_LIVE = @json(route('nms.pppoe.live', $p->id));
  const LIVE_DETIK = {{ $liveDetik }};
  let rentang = '1h';
  const grafik = {};
  const bps = v => {
    if (v === null || v === undefined) return '–';
    for (const [b, s] of [[1e9, 'Gbps'], [1e6, 'Mbps'], [1e3, 'kbps']]) if (v >= b) return (v / b).toFixed(v / b >= 100 ? 0 : 1) + ' ' + s;
    return Math.round(v) + ' bps';
  };
  const dasar = {
    chart: { type: 'area', height: '100%', background: 'transparent', foreColor: '#8391a7', toolbar: { show: false }, animations: { enabled: false }, zoom: { enabled: false } },
    theme: { mode: 'dark' }, grid: { borderColor: '#1f2a3d', strokeDashArray: 3 }, dataLabels: { enabled: false },
    stroke: { width: 2, curve: 'straight' }, fill: { type: 'solid', opacity: 0.2 },
    xaxis: { type: 'datetime', labels: { datetimeUTC: false } }, legend: { position: 'top', horizontalAlign: 'left' },
    tooltip: { theme: 'dark', x: { format: 'dd MMM HH:mm' } }, noData: { text: 'Belum ada data untuk rentang ini' },
  };
  const seri = (t, i) => t.map(x => [x[0], x[i]]);
  function gambar(id, opsi) {
    const el = document.getElementById(id);
    if (grafik[id]) grafik[id].destroy();
    el.innerHTML = '';
    grafik[id] = new ApexCharts(el, Object.assign({}, dasar, opsi));
    grafik[id].render();
  }
  async function muat() {
    const r = await fetch(URL_GRAFIK + '?rentang=' + rentang, { headers: { Accept: 'application/json', 'X-Idle-Ignore': '1' } });
    const d = r.ok ? await r.json() : { titik: [], sumber: 'mentah' };
    const s = [{ name: 'Unduh', data: seri(d.titik, 1) }, { name: 'Unggah', data: seri(d.titik, 2) }];
    if (d.sumber === 'jam') s.push({ name: 'Unduh puncak', data: seri(d.titik, 5) });
    gambar('g-bw', { series: s, colors: ['#22c55e', '#3b82f6', '#86efac'], stroke: { width: [2, 2, 1], dashArray: [0, 0, 4] }, fill: { opacity: [0.25, 0.1, 0] },
      yaxis: { min: 0, labels: { formatter: bps } }, tooltip: { theme: 'dark', x: { format: 'dd MMM HH:mm' }, y: { formatter: bps } } });
    gambar('g-ping', {
      series: [{ name: 'Ping (ms)', type: 'area', data: seri(d.titik, 3) }, { name: 'Loss (%)', type: 'column', data: seri(d.titik, 4) }],
      colors: ['#38bdf8', '#ef4444'], fill: { opacity: [0.25, 1] },
      yaxis: [{ min: 0, title: { text: 'ms' }, labels: { formatter: v => v === null ? '' : v.toFixed(0) } }, { opposite: true, min: 0, max: 100, title: { text: 'loss %' } }],
    });
  }
  document.querySelectorAll('#rentang a').forEach(a => a.addEventListener('click', e => {
    e.preventDefault(); rentang = a.dataset.r;
    document.querySelectorAll('#rentang a').forEach(b => b.classList.toggle('aktif', b === a)); muat();
  }));
  muat();

  // live: hitung bps dari selisih counter tiap 3 detik, berhenti otomatis
  let liveTimer = null, sebelum = null, mulai = 0;
  const titikLive = { u: [], g: [] };
  const status = document.getElementById('live-status');
  const tombol = document.getElementById('live-tombol');
  function hentikan(pesan) {
    clearInterval(liveTimer); liveTimer = null; sebelum = null;
    tombol.innerHTML = '<i class="bx bx-play"></i> Mulai live';
    status.textContent = pesan || 'Live berhenti.';
  }
  async function ambilLive() {
    if (Date.now() - mulai > LIVE_DETIK * 1000) return hentikan('Live berhenti otomatis setelah ' + Math.round(LIVE_DETIK / 60) + ' menit.');
    const r = await fetch(URL_LIVE, { headers: { Accept: 'application/json', 'X-Idle-Ignore': '1' } });
    if (r.status === 429) return;
    const d = await r.json().catch(() => ({}));
    if (!r.ok) return hentikan(d.pesan || 'Live gagal.');
    if (sebelum) {
      const dt = (d.waktu - sebelum.waktu) / 1000;
      const u = (Number(d.unduh) - Number(sebelum.unduh)) * 8 / dt, g = (Number(d.unggah) - Number(sebelum.unggah)) * 8 / dt;
      if (dt > 0 && u >= 0 && g >= 0) {
        titikLive.u.push([d.waktu, u]); titikLive.g.push([d.waktu, g]);
        if (titikLive.u.length > 100) { titikLive.u.shift(); titikLive.g.shift(); }
        grafik['g-live'].updateSeries([{ name: 'Unduh', data: titikLive.u }, { name: 'Unggah', data: titikLive.g }]);
        status.textContent = '↓ ' + bps(u) + '  ↑ ' + bps(g);
      }
    }
    sebelum = d;
  }
  tombol.addEventListener('click', () => {
    if (liveTimer) return hentikan();
    document.getElementById('g-live').hidden = false;
    titikLive.u = []; titikLive.g = [];
    gambar('g-live', { series: [{ name: 'Unduh', data: [] }, { name: 'Unggah', data: [] }], colors: ['#22c55e', '#3b82f6'],
      xaxis: { type: 'datetime', labels: { datetimeUTC: false, format: 'HH:mm:ss' } }, yaxis: { min: 0, labels: { formatter: bps } },
      tooltip: { theme: 'dark', x: { format: 'HH:mm:ss' }, y: { formatter: bps } }, noData: { text: 'Mengukur…' } });
    mulai = Date.now(); status.textContent = 'Mengukur…';
    tombol.innerHTML = '<i class="bx bx-stop"></i> Hentikan';
    ambilLive(); liveTimer = setInterval(ambilLive, 3000);
  });
})();
</script>
@endpush
