@extends('nms.layout')
@section('judul', $m->namaTampil())
@php($F = \App\Nms\Format::class)
@section('isi')
<div class="atas">
  <div>
    <h1>@include('nms._status', ['s' => $m->status]) {{ $m->namaTampil() }}</h1>
    <div class="sub">{{ collect([$m->pelanggan_kode, $m->layanan_no, $m->paket])->filter()->implode(' · ') ?: 'Layanan #' . $m->layanan_id }}
      · IP <span class="mono">{{ $m->ip ?? '–' }}</span>
      · @if ($m->perangkat)router <a href="{{ route('nms.perangkat', $m->perangkat_id) }}">{{ $m->perangkat->nama }}</a> · VLAN <span class="mono">{{ $m->vlan?->nama ?? '?' }}</span>{{ $m->vlan?->alias ? ' (' . $m->vlan->alias . ')' : '' }}
          {{ $m->vlan_manual ? '· dipilih manual' : ($m->subnet ? '· subnet ' . $m->subnet : '') }}@else<span style="color:var(--warn)">VLAN belum diketahui</span>@endif
      · status sejak {{ $m->status_sejak?->format('d M H:i') ?? '–' }}@unless ($m->di_billing) · <span style="color:var(--warn)">tidak ada lagi di Billing</span>@endunless</div>
  </div>
  <div class="rentang" id="rentang">
    @foreach ($rentang as $k => $r)<a href="#" data-r="{{ $k }}" class="{{ $k === '1h' ? 'aktif' : '' }}">{{ $r['label'] }}</a> @endforeach
  </div>
</div>

<div class="kartu-baris">
  <div class="kartu"><div class="lbl">VLAN</div><div class="nilai" style="font-size:18px">{{ $m->vlan_up === null ? '–' : ($m->vlan_up ? 'Up' : 'Down') }}</div></div>
  <div class="kartu"><div class="lbl">Unduh / unggah (5 menit)</div><div class="nilai" style="font-size:18px">{{ $F::bps($m->unduh_bps) }} <small>/ {{ $F::bps($m->unggah_bps) }}</small></div></div>
  <div class="kartu"><div class="lbl">Puncak hari ini</div><div class="nilai" style="font-size:18px">{{ $F::bps($hariIni->mu ?? null) }} <small>/ {{ $F::bps($hariIni->mg ?? null) }}</small></div></div>
  <div class="kartu"><div class="lbl">Kuota hari ini / bulan ini</div><div class="nilai" style="font-size:18px">{{ $F::byte($kuota['hari']) }} <small>/ {{ $F::byte($kuota['bulan']) }}</small></div></div>
  <div class="kartu"><div class="lbl">Ping terakhir</div><div class="nilai" style="font-size:18px">{{ $m->ping_at ? ($m->ping_ms !== null ? $F::ms($m->ping_ms) : 'gagal') : '–' }} <small>{{ $m->ping_loss !== null ? 'loss ' . $F::persen($m->ping_loss) : '' }}</small></div></div>
</div>

<div class="panel">
  <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap">
    <h2 style="margin:0">Grafik live VLAN (per 3 detik)</h2>
    <div>
      <span id="live-status" class="redup" style="font-size:12px;margin-right:8px"></span>
      <button class="tombol" id="live-tombol" @disabled(! $m->vlan)><i class="bx bx-play"></i> Mulai live</button>
    </div>
  </div>
  <div id="g-live" style="height:220px;margin-top:10px" hidden></div>
</div>

<div class="grid2">
  <div class="panel"><h2>Bandwidth VLAN</h2><div id="g-bw" style="height:250px"></div></div>
  <div class="panel"><h2>Ping dari server</h2><div id="g-ping" style="height:250px"></div></div>
</div>

<div class="grid2">
  <div class="panel" style="overflow-x:auto">
    <h2>Pemakaian harian (31 hari)</h2>
    <table class="tabel">
      <thead><tr><th>Tanggal</th><th>Unduh</th><th>Unggah</th><th>Puncak unduh</th><th>Ping</th><th>Loss</th></tr></thead>
      <tbody>
        <tr>
          <td><b>Hari ini</b> <span class="redup">(berjalan)</span></td>
          <td class="mono">{{ $F::byte($hariIni->u ?? 0) }}</td><td class="mono">{{ $F::byte($hariIni->g ?? 0) }}</td><td class="mono">{{ $F::bps($hariIni->mu ?? null) }}</td>
          <td class="mono">{{ $F::ms(isset($hariIni->p) ? (float) $hariIni->p : null) }}</td><td class="mono">{{ $F::persen(isset($hariIni->l) ? (float) $hariIni->l : null) }}</td>
        </tr>
        @foreach ($harian as $h)
        <tr>
          <td>{{ \Illuminate\Support\Carbon::parse($h->waktu)->translatedFormat('D, d M Y') }}</td>
          <td class="mono">{{ $F::byte($h->byte_unduh) }}</td><td class="mono">{{ $F::byte($h->byte_unggah) }}</td><td class="mono">{{ $F::bps($h->unduh_max) }}</td>
          <td class="mono">{{ $F::ms($h->ping_ms) }}</td><td class="mono">{{ $F::persen($h->ping_loss) }}</td>
        </tr>
        @endforeach
      </tbody>
    </table>
  </div>
  <div>
    <div class="panel" style="overflow-x:auto">
      <h2>Riwayat down</h2>
      <table class="tabel">
        <thead><tr><th>Mulai</th><th>Pulih</th><th>Durasi</th><th>Keterangan</th></tr></thead>
        <tbody>
        @forelse ($kejadian as $k)
          <tr><td class="mono">{{ $k->mulai->format('d M H:i') }}</td>
            <td class="mono">@if ($k->selesai){{ $k->selesai->format('d M H:i') }}@else<span class="lencana s-down">Berlangsung</span>@endif</td>
            <td class="mono">{{ $F::durasi($k->durasiDetik()) }}</td><td class="redup">{{ $k->keterangan }}</td></tr>
        @empty
          <tr><td colspan="4" class="redup">Belum ada kejadian.</td></tr>
        @endforelse
        </tbody>
      </table>
    </div>
    @if ($kelola)
    <form class="panel" method="POST" action="{{ route('nms.mitra.vlan', $m->id) }}">
      @csrf @method('PUT')
      <h2>VLAN mitra</h2>
      <p class="redup" style="font-size:12px;margin-top:0">Otomatis: dicari interface router yang subnetnya memuat IP mitra dari Billing. Pilih manual bila IP mitra tidak berada di subnet VLAN (mis. IP publik yang dirutekan).</p>
      <label style="display:flex;gap:6px;align-items:center;margin-bottom:8px"><input type="checkbox" name="otomatis" value="1" @checked(! $m->vlan_manual) onchange="document.getElementById('vlan-manual').style.display = this.checked ? 'none' : ''"> Otomatis lewat subnet</label>
      <div id="vlan-manual" class="form-grid" @if (! $m->vlan_manual) style="display:none" @endif>
        <div><label>Router</label><select id="vlan-router">@foreach ($routerPilihan as $r)<option value="{{ $r->id }}" @selected($m->perangkat_id === $r->id)>{{ $r->nama }}</option>@endforeach</select></div>
        <div><label>Interface VLAN</label><select name="interface_id" id="vlan-if" data-awal="{{ $m->interface_id }}"></select></div>
      </div>
      <button class="tombol utama" style="margin-top:8px"><i class="bx bx-save"></i> Simpan</button>
    </form>
    @endif
  </div>
</div>
@endsection

@push('skrip')
<script src="{{ asset('sneat/assets/vendor/libs/apex-charts/apexcharts.js') }}"></script>
<script>
(() => {
  const URL_GRAFIK = @json(route('nms.mitra.grafik', $m->id));
  const URL_LIVE = @json(route('nms.mitra.live', $m->id));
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

  // pilih VLAN manual: daftar interface ikut router yang dipilih (comment interface ikut tampil)
  const IFS = @json($interfacePilihan);
  const pilihR = document.getElementById('vlan-router'), pilihI = document.getElementById('vlan-if');
  function isiIf() {
    if (!pilihR || !pilihI) return;
    const sekarang = pilihI.dataset.awal;
    pilihI.innerHTML = '<option value="">– pilih interface –</option>';
    (IFS[pilihR.value] || []).forEach(i => {
      const o = document.createElement('option');
      o.value = i.id; o.textContent = i.n + (i.a ? ' — ' + i.a : '');
      if (String(i.id) === sekarang) o.selected = true;
      pilihI.appendChild(o);
    });
  }
  pilihR && pilihR.addEventListener('change', () => { pilihI.dataset.awal = ''; isiIf(); });
  isiIf();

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
