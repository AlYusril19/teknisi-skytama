@extends('nms.layout')
@section('judul', 'Ringkasan')
@section('segar', '20')
@php($F = \App\Nms\Format::class)
@php($D = \App\Nms\Dasbor::class)
@push('gaya')
<style>
  .db-atas { display: grid; grid-template-columns: minmax(0, 1fr) 300px; gap: 16px; margin-bottom: 16px; }
  .db-status { position: relative; overflow: hidden; border-radius: 10px; padding: 18px 22px; border: 1px solid var(--w); background: linear-gradient(120deg, color-mix(in srgb, var(--w) 18%, #0d1524), #0d1524 70%); display: flex; align-items: center; gap: 18px; }
  .db-status .ikon { width: 56px; height: 56px; flex: 0 0 56px; border-radius: 50%; display: grid; place-items: center; font-size: 30px; color: var(--w); background: color-mix(in srgb, var(--w) 16%, transparent); box-shadow: 0 0 0 0 var(--w); animation: denyut 2.4s infinite; }
  .db-status.s-up .ikon { animation-duration: 4s; }
  .db-status h1 { font-size: 22px; margin: 0; color: #fff; }
  .db-status .alasan { margin-top: 6px; display: flex; flex-wrap: wrap; gap: 6px; }
  .db-status .alasan span { font-size: 12px; padding: 2px 9px; border-radius: 10px; background: #0b1322; border: 1px solid #27364f; color: var(--teks); }
  @keyframes denyut { 0% { box-shadow: 0 0 0 0 color-mix(in srgb, var(--w) 55%, transparent); } 70% { box-shadow: 0 0 0 16px transparent; } 100% { box-shadow: 0 0 0 0 transparent; } }
  .db-putaran { background: var(--panel); border: 1px solid var(--garis); border-radius: 10px; padding: 14px 16px; display: flex; flex-direction: column; gap: 6px; }
  .db-putaran .hitung { font: 600 26px var(--mono); color: #fff; }
  .db-putaran .baris { display: flex; justify-content: space-between; font-size: 12px; color: var(--redup); }
  .db-putaran .baris b { color: var(--teks); font-weight: 500; }
  .db-kpi { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 12px; margin-bottom: 16px; }
  .db-kpi a.kartu { display: block; color: inherit; transition: border-color .15s, transform .15s; position: relative; }
  .db-kpi a.kartu:hover { border-color: var(--aksen); text-decoration: none; transform: translateY(-1px); }
  .db-kpi .kartu .ket { font-size: 11px; color: var(--redup); margin-top: 2px; }
  .db-kpi .kartu .meter { height: 4px; border-radius: 2px; background: #1b2638; margin-top: 8px; overflow: hidden; }
  .db-kpi .kartu .meter span { display: block; height: 100%; background: var(--w, var(--up)); transition: width .6s; }
  .db-kpi .kartu::before { content: ""; position: absolute; left: 0; top: 10px; bottom: 10px; width: 3px; border-radius: 0 3px 3px 0; background: var(--w, transparent); }
  .db-grid { display: grid; gap: 16px; margin-bottom: 16px; }
  .db-grid.g-21 { grid-template-columns: minmax(0, 2fr) minmax(0, 1fr); }
  .db-grid.g-3 { grid-template-columns: repeat(auto-fit, minmax(290px, 1fr)); }
  .db-grid .panel { margin-bottom: 0; }
  .grafik-besar { width: 100%; height: 190px; display: block; }
  .grafik-besar .sumbu { stroke: #1c2739; stroke-width: 1; }
  .grafik-besar text { fill: #56657c; font: 10px var(--mono); }
  .legenda { display: flex; gap: 14px; font-size: 12px; color: var(--redup); }
  .legenda i { display: inline-block; width: 10px; height: 3px; border-radius: 2px; vertical-align: middle; margin-right: 5px; }
  .isp-baris { padding: 8px 0; border-bottom: 1px solid #172033; }
  .isp-baris:last-child { border-bottom: 0; }
  .isp-baris .kepala { display: flex; justify-content: space-between; gap: 8px; align-items: center; }
  .isp-baris .angka { font: 12px var(--mono); color: var(--redup); display: flex; flex-wrap: wrap; gap: 2px 12px; margin-top: 4px; }
  .isp-baris .angka span { white-space: nowrap; }
  .isp-baris .angka .lewat { flex-basis: 100%; }
  .isp-baris .bar { margin-top: 5px; height: 5px; }
  .router-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(250px, 1fr)); gap: 12px; }
  .r-kartu { background: var(--panel2); border: 1px solid var(--garis); border-top: 3px solid var(--w, var(--unk)); border-radius: 8px; padding: 12px 14px; color: inherit; display: block; }
  .r-kartu:hover { border-color: var(--aksen); border-top-color: var(--w); text-decoration: none; }
  .r-kartu .nama { display: flex; justify-content: space-between; gap: 6px; align-items: center; }
  .r-kartu .nama b { color: #fff; }
  .r-kartu .metrik { display: grid; grid-template-columns: repeat(3, 1fr); gap: 6px; margin-top: 10px; }
  .r-kartu .metrik div { font: 600 14px var(--mono); color: #fff; }
  .r-kartu .metrik small { display: block; font: 10px system-ui; color: var(--redup); text-transform: uppercase; letter-spacing: .05em; }
  .r-kartu .meter2 { display: grid; grid-template-columns: 38px 1fr 42px; gap: 6px; align-items: center; font-size: 11px; color: var(--redup); margin-top: 6px; }
  .r-kartu .meter2 .bar { height: 5px; }
  .r-kartu svg { width: 100%; height: 34px; display: block; margin-top: 8px; }
  .r-kartu .isp-chip { margin-top: 8px; display: flex; flex-wrap: wrap; gap: 4px; }
  .daftar-k > div { padding: 7px 0; border-bottom: 1px solid #172033; font-size: 13px; }
  .daftar-k > div:last-child { border-bottom: 0; }
  .daftar-k .waktu { color: var(--redup); font-size: 11px; }
  .per-router { display: grid; grid-template-columns: minmax(90px, 1fr) 2fr 70px; gap: 8px; align-items: center; font-size: 12px; padding: 4px 0; }
  .per-router .bar { height: 7px; }
  .db-putaran .hitung.jalan { font-size: 16px; color: var(--aksen); }
  @media (max-width: 1100px) { .db-atas, .db-grid.g-21 { grid-template-columns: 1fr; } }
</style>
@endpush
@section('isi')
<div data-hasil="dasbor">
@php($k = $kesehatan)
<div class="db-atas">
  <div class="db-status s-{{ $k['tingkat'] }}">
    <div class="ikon"><i class="bx {{ ['up' => 'bx-check-shield', 'peringatan' => 'bx-error', 'down' => 'bx-error-alt'][$k['tingkat']] ?? 'bx-radar' }}"></i></div>
    <div>
      <div class="redup" style="font-size:12px;text-transform:uppercase;letter-spacing:.08em">Ringkasan jaringan</div>
      <h1 data-kunci="judul">{{ $k['judul'] }}</h1>
      @if ($k['alasan'])
        <div class="alasan">@foreach ($k['alasan'] as $a)<span>{{ $a }}</span>@endforeach</div>
      @elseif ($k['tingkat'] === 'up')
        <div class="redup" style="margin-top:4px">Semua router, ISP, dan link terpantau baik.</div>
      @endif
    </div>
  </div>
  <div class="db-putaran">
    <div class="baris"><span>Putaran berikutnya</span>@if (punyaIzin('nms.kelola'))<form method="POST" action="{{ route('nms.periksa') }}">@csrf<button class="tombol kecil" title="Jalankan pemeriksaan sekarang (maks. 1× per menit)"><i class="bx bx-refresh"></i> Periksa sekarang</button></form>@endif</div>
    @if ($putaran)
      <div class="hitung" data-hitung-mundur="{{ $berikutnya->toIso8601String() }}">–:–</div>
      <div class="baris"><span>Putaran terakhir</span><b>{{ \Illuminate\Support\Carbon::parse($putaran['waktu'])->format('d M H:i') }}</b></div>
      <div class="baris"><span>Perangkat diperiksa</span><b>{{ $putaran['perangkat'] }} · {{ $putaran['lama_detik'] }} detik</b></div>
    @else
      <div class="hitung">–</div>
      <div class="redup" style="font-size:12px">Belum ada putaran. Data muncul setelah scheduler <span class="mono">nms:kumpulkan</span> berjalan (tiap 5 menit).</div>
    @endif
    <div class="baris"><span>Kejadian 24 jam</span><b>{{ $jumlah24 }}</b></div>
  </div>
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

@php($pr = fn ($a, $b) => $b ? round($a / $b * 100) : 0)
<div class="db-kpi">
  <a class="kartu" href="{{ route('nms.peta') }}" style="--w: {{ $ringkas['router_down'] ? 'var(--down)' : ($ringkas['router_terdampak'] ? 'var(--dampak)' : 'var(--up)') }}">
    <div class="lbl">Router hidup</div>
    <div class="nilai" data-kunci="router">{{ $ringkas['router_up'] }}<small> / {{ $ringkas['router_total'] }}</small></div>
    <div class="ket">{{ $ringkas['router_down'] }} down · {{ $ringkas['router_terdampak'] }} terdampak</div>
    <div class="meter"><span style="width:{{ $pr($ringkas['router_up'], $ringkas['router_total']) }}%"></span></div>
  </a>
  <a class="kartu" href="{{ route('nms.peta') }}" style="--w: {{ $ringkas['isp_up'] < $ringkas['isp_total'] ? 'var(--warn)' : 'var(--up)' }}">
    <div class="lbl">ISP hidup</div>
    <div class="nilai" data-kunci="isp">{{ $ringkas['isp_up'] }}<small> / {{ $ringkas['isp_total'] }}</small></div>
    <div class="ket">utama &amp; backup</div>
    <div class="meter"><span style="width:{{ $pr($ringkas['isp_up'], $ringkas['isp_total']) }}%"></span></div>
  </a>
  <a class="kartu" href="{{ route('nms.peta') }}" style="--w: {{ $ringkas['link_total'] && $ringkas['link_up'] < $ringkas['link_total'] ? 'var(--warn)' : 'var(--up)' }}">
    <div class="lbl">Link antar-router</div>
    <div class="nilai" data-kunci="link">{{ $ringkas['link_up'] }}<small> / {{ $ringkas['link_total'] }}</small></div>
    <div class="ket">{{ $tautanPutus->count() ? $tautanPutus->count() . ' putus' : 'ring tertutup' }}</div>
    <div class="meter"><span style="width:{{ $pr($ringkas['link_up'], $ringkas['link_total']) }}%"></span></div>
  </a>
  <div class="kartu" style="position:relative;--w: {{ $ringkas['internet'] === null ? 'var(--unk)' : ($ringkas['internet'] ? 'var(--up)' : 'var(--down)') }}">
    <div class="lbl">Internet</div>
    <div class="nilai" data-kunci="internet" style="font-size:19px;color:var(--w)">{{ $ringkas['internet'] === null ? 'Belum ada acuan' : ($ringkas['internet'] ? 'Terhubung' : 'Putus') }}</div>
    <div class="ket">@if ($acuan->isNotEmpty()){{ $acuan->whereIn('status', ['up', 'peringatan'])->count() }}/{{ $acuan->count() }} acuan membalas · {{ $F::ms($acuan->avg('latensi_ms')) }}@else isi IP acuan di Kelola @endif</div>
  </div>
  @if ($pppoe)
    <a class="kartu" href="{{ route('nms.pppoe') }}" style="--w: var(--aksen)">
      <div class="lbl">Pelanggan PPPoE online</div>
      <div class="nilai" data-kunci="pppoe">{{ $pppoe['online'] }}<small> / {{ $pppoe['total'] }}</small></div>
      <div class="ket">↓ {{ $F::bps($pppoe['unduh']) }} · ↑ {{ $F::bps($pppoe['unggah']) }}</div>
      <div class="meter"><span style="width:{{ $pr($pppoe['online'], $pppoe['total']) }}%"></span></div>
    </a>
  @endif
  @if ($mitra)
    <a class="kartu" href="{{ route('nms.mitra') }}" style="--w: {{ $mitra['down'] ? 'var(--down)' : ($mitra['peringatan'] ? 'var(--warn)' : 'var(--up)') }}">
      <div class="lbl">Mitra dedicated</div>
      <div class="nilai" data-kunci="mitra">{{ $mitra['up'] }}<small> / {{ $mitra['total'] }} up</small></div>
      <div class="ket">{{ $mitra['down'] }} down · {{ $mitra['peringatan'] }} peringatan</div>
      <div class="meter"><span style="width:{{ $pr($mitra['up'], $mitra['total']) }}%"></span></div>
    </a>
  @endif
  @if ($odp)
    <a class="kartu" href="{{ route('nms.peta-pelanggan') }}" style="--w: {{ $odp['down'] ? 'var(--down)' : ($odp['terdampak'] ? 'var(--dampak)' : 'var(--up)') }}">
      <div class="lbl">ODP bermasalah</div>
      <div class="nilai" data-kunci="odp">{{ $odp['down'] + $odp['terdampak'] }}<small> / {{ $odp['total'] }}</small></div>
      <div class="ket">{{ $odp['down'] }} down · {{ $odp['terdampak'] }} terdampak · {{ $odp['sebagian'] }} sebagian</div>
    </a>
  @endif
  <a class="kartu" href="{{ route('nms.riwayat', ['status' => 'terbuka']) }}" style="--w: {{ $terbuka->isEmpty() ? 'var(--up)' : 'var(--down)' }}">
    <div class="lbl">Kejadian berlangsung</div>
    <div class="nilai" data-kunci="kejadian" style="color:{{ $terbuka->isEmpty() ? '#fff' : 'var(--down)' }}">{{ $terbuka->count() }}</div>
    <div class="ket">{{ $jumlah24 }} kejadian dalam 24 jam</div>
  </a>
</div>

<div class="db-grid g-21">
  <div class="panel">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px">
      <h2 style="margin:0">Trafik internet 24 jam</h2>
      <div class="legenda"><span><i style="background:var(--aksen)"></i>Unduh</span><span><i style="background:#a78bfa"></i>Unggah</span></div>
    </div>
    @if (count($trafik) >= 2)
      @php($maks = max(1, collect($trafik)->max(fn ($t) => max($t[1], $t[2]))) * 1.1)
      @php($W = 800) @php($H = 170)
      @php($akhir = end($trafik))
      <div class="mono" style="font-size:12px;color:var(--redup);margin-bottom:4px">Sekarang ↓ <b style="color:var(--aksen)" data-kunci="trafik-in">{{ $F::bps($akhir[1]) }}</b> · ↑ <b style="color:#a78bfa">{{ $F::bps($akhir[2]) }}</b> · puncak {{ $F::bps(collect($trafik)->max(fn ($t) => $t[1])) }}</div>
      <svg class="grafik-besar" viewBox="0 0 {{ $W }} {{ $H + 16 }}" preserveAspectRatio="none">
        <defs><linearGradient id="g-unduh" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#38bdf8" stop-opacity=".45"/><stop offset="1" stop-color="#38bdf8" stop-opacity="0"/></linearGradient></defs>
        @foreach ([0.25, 0.5, 0.75] as $g)<line class="sumbu" x1="0" x2="{{ $W }}" y1="{{ $H * $g }}" y2="{{ $H * $g }}"/>@endforeach
        <line class="sumbu" x1="0" x2="{{ $W }}" y1="{{ $H }}" y2="{{ $H }}"/>
        <path d="{{ $D::jalur(array_column($trafik, 1), $maks, $W, $H, true) }}" fill="url(#g-unduh)"/>
        <path d="{{ $D::jalur(array_column($trafik, 1), $maks, $W, $H) }}" fill="none" stroke="#38bdf8" stroke-width="1.6" vector-effect="non-scaling-stroke"/>
        <path d="{{ $D::jalur(array_column($trafik, 2), $maks, $W, $H) }}" fill="none" stroke="#a78bfa" stroke-width="1.3" vector-effect="non-scaling-stroke"/>
        <text x="2" y="10">{{ $F::bps($maks) }}</text>
        <text x="2" y="{{ $H + 13 }}">{{ \Illuminate\Support\Carbon::createFromTimestampMs($trafik[0][0])->format('H:i') }}</text>
        <text x="{{ $W - 2 }}" y="{{ $H + 13 }}" text-anchor="end">{{ \Illuminate\Support\Carbon::createFromTimestampMs($akhir[0])->format('H:i') }}</text>
      </svg>
    @else
      <p class="redup">Grafik muncul setelah ada ISP dengan interface WAN dan beberapa putaran data (SNMP).</p>
    @endif
  </div>
  <div class="panel">
    <h2>ISP / upstream</h2>
    @forelse ($isp as $i)
      @php($p = $i['p'])
      <div class="isp-baris">
        <div class="kepala">
          <span>@include('nms._status', ['s' => $p->status]) <b>{{ $p->nama }}</b> <span class="redup" style="font-size:11px">{{ $p->peran_isp === 'backup' ? 'backup' : 'utama' }}</span></span>
          @if ($p->uji_lewat)<span class="lencana s-{{ $p->internet_ok === null ? 'unknown' : ($p->internet_ok ? 'up' : 'down') }}" title="Uji internet lewat ISP ini">{{ $p->internet_ok === null ? 'belum diuji' : ($p->internet_ok ? $F::ms($p->internet_ms) : 'internet gagal') }}</span>@endif
        </div>
        <div class="angka"><span class="lewat">{{ $i['router'] ?? '–' }}{{ $i['if'] ? ' · ' . $i['if'] : '' }}</span><span>↓ {{ $F::bps($i['in']) }}</span><span>↑ {{ $F::bps($i['out']) }}</span></div>
        @if ($i['kapasitas'])<div class="bar" title="Pemakaian unduh dari kecepatan port"><span style="width:{{ min(100, round(($i['in'] ?? 0) / $i['kapasitas'] * 100)) }}%;background:var(--aksen)"></span></div>@endif
      </div>
    @empty
      <p class="redup">Belum ada ISP. Tambahkan perangkat jenis ISP di Kelola perangkat.</p>
    @endforelse
  </div>
</div>

<div class="panel">
  <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px">
    <h2 style="margin:0">Router ({{ $router->count() }})</h2>
    <span class="redup" style="font-size:12px">garis = latensi ping 6 jam terakhir</span>
  </div>
  @if ($router->isEmpty())
    <p class="redup">Belum ada router. @if (punyaIzin('nms.kelola'))Tambahkan di <a href="{{ route('nms.kelola') }}">Kelola perangkat</a>.@endif</p>
  @else
  <div class="router-grid">
    @foreach ($router as $p)
      @php($seri = $latensi[$p->id] ?? [])
      @php($daftarIsp = $ispPerRouter->get($p->id, collect()))
      <a class="r-kartu s-{{ $p->status }}" href="{{ route('nms.perangkat', $p->id) }}">
        <div class="nama"><b>{{ $p->nama }}</b>@include('nms._status', ['s' => $p->status])</div>
        <div class="redup mono" style="font-size:11px">{{ $p->ip }} · {{ $p->jenis === 'router_core' ? 'core' : 'distribusi' }} · {{ $p->status_sejak ? 'sejak ' . $p->status_sejak->diffForHumans(null, true) : '' }}</div>
        <div class="metrik">
          <div data-kunci="lat-{{ $p->id }}">{{ $F::ms($p->latensi_ms) }}<small>Latensi</small></div>
          <div>{{ $F::persen($p->loss_persen) }}<small>Loss</small></div>
          <div>{{ $F::durasi($p->uptime_detik) }}<small>Uptime</small></div>
        </div>
        @foreach (['CPU' => $p->cpu_persen, 'Mem' => $p->mem_persen] as $lbl => $v)
          @if ($v !== null)
            <div class="meter2"><span>{{ $lbl }}</span><div class="bar"><span style="width:{{ min(100, $v) }}%;background:{{ $v > 80 ? 'var(--down)' : ($v > 60 ? 'var(--warn)' : 'var(--up)') }}"></span></div><span class="mono">{{ $F::persen($v) }}</span></div>
          @endif
        @endforeach
        @if (count(array_filter($seri, fn ($v) => $v !== null)) >= 2)
          @php($mx = max(1, max(array_filter($seri, fn ($v) => $v !== null))) * 1.2)
          <svg viewBox="0 0 200 34" preserveAspectRatio="none"><path d="{{ $D::jalur($seri, $mx, 200, 34, true) }}" fill="color-mix(in srgb, var(--w, var(--aksen)) 18%, transparent)"/><path d="{{ $D::jalur($seri, $mx, 200, 34) }}" fill="none" stroke="var(--w, var(--aksen))" stroke-width="1.4" vector-effect="non-scaling-stroke"/></svg>
        @endif
        @if ($daftarIsp->isNotEmpty())
          <div class="isp-chip">@foreach ($daftarIsp as $i)<span class="lencana s-{{ $i->status }}" title="{{ $i->peran_isp === 'backup' ? 'Backup' : 'Utama' }} · {{ $i->labelStatus() }}">{{ $i->nama }}</span>@endforeach</div>
        @endif
      </a>
    @endforeach
  </div>
  @endif
</div>

<div class="db-grid g-3">
  <div class="panel">
    <h2>Kejadian berlangsung ({{ $terbuka->count() }})</h2>
    <div class="daftar-k">
    @forelse ($terbuka->take(10) as $kj)
      <div>
        <span class="lencana s-{{ in_array($kj->jenis, ['peringatan', 'failover', 'tautan_putus']) ? 'peringatan' : ($kj->jenis === 'terdampak' ? 'terdampak' : 'down') }}">{{ $kj->labelJenis() }}</span>
        <b>{{ $kj->namaObjek() }}</b>
        <div class="waktu">sejak {{ $kj->mulai->format('d M H:i') }} · {{ $F::durasi($kj->durasiDetik()) }}</div>
        @if ($kj->keterangan)<div class="redup" style="font-size:12px">{{ $kj->keterangan }}</div>@endif
      </div>
    @empty
      <p class="redup"><i class="bx bx-check-circle" style="color:var(--up)"></i> Tidak ada gangguan. Semua normal.</p>
    @endforelse
    </div>
    @if ($terbuka->count() > 10)<a href="{{ route('nms.riwayat', ['status' => 'terbuka']) }}" style="font-size:12px">Lihat semua {{ $terbuka->count() }} →</a>@endif
  </div>
  <div class="panel">
    <h2>Pulih dalam 24 jam</h2>
    <div class="daftar-k">
    @forelse ($selesai as $kj)
      <div>
        <span class="lencana s-up">{{ $kj->labelJenis() }}</span> <b>{{ $kj->namaObjek() }}</b>
        <div class="waktu">pulih {{ $kj->selesai->format('H:i') }} · lama {{ $F::durasi($kj->durasiDetik()) }}</div>
      </div>
    @empty
      <p class="redup">Tidak ada kejadian yang pulih dalam 24 jam terakhir.</p>
    @endforelse
    </div>
    <a href="{{ route('nms.riwayat') }}" style="font-size:12px">Riwayat lengkap →</a>
  </div>
  <div class="panel">
    <h2>Acuan internet</h2>
    @forelse ($acuan as $a)
      <div style="display:flex;justify-content:space-between;padding:6px 0;border-bottom:1px solid #172033">
        <span>@include('nms._status', ['s' => $a->status]) {{ $a->nama }} <span class="redup mono">{{ $a->ip }}</span></span>
        <span class="mono">{{ $F::ms($a->latensi_ms) }} · {{ $F::persen($a->loss_persen) }}</span>
      </div>
    @empty
      <p class="redup">Belum ada IP acuan (contoh 1.1.1.1, 8.8.8.8). Internet dinyatakan putus bila semua acuan gagal.</p>
    @endforelse
  </div>
</div>

@if ($pppoe || $mitra || $odp)
<div class="db-grid g-3">
  @if ($pppoe)
    <div class="panel">
      <h2>PPPoE per router</h2>
      @forelse ($pppoe['per_router'] as $r)
        <div class="per-router"><span>{{ $r['nama'] }}</span><div class="bar"><span style="width:{{ $r['total'] ? round($r['online'] / $r['total'] * 100) : 0 }}%;background:var(--aksen)"></span></div><span class="mono" style="text-align:right">{{ $r['online'] }}/{{ $r['total'] }}</span></div>
      @empty
        <p class="redup">Belum ada sesi PPPoE terbaca.</p>
      @endforelse
      @if ($pppoe['buruk'] + $pppoe['tak_balas'])
        <div style="margin-top:8px"><a href="{{ route('nms.pppoe', ['status' => 'buruk']) }}" style="color:var(--warn);font-size:12px"><i class="bx bx-error"></i> {{ $pppoe['buruk'] }} kualitas buruk · {{ $pppoe['tak_balas'] }} tak membalas ping →</a></div>
      @endif
    </div>
    <div class="panel">
      <h2>Trafik pelanggan tertinggi saat ini</h2>
      <div class="daftar-k">
      @forelse ($pppoe['teratas'] as $p)
        <div style="display:flex;justify-content:space-between;gap:8px"><a href="{{ route('nms.pppoe.detail', $p->id) }}">{{ $p->namaTampil() }}</a><span class="mono" style="font-size:12px">↓ {{ $F::bps($p->unduh_bps) }} · ↑ {{ $F::bps($p->unggah_bps) }}</span></div>
      @empty
        <p class="redup">Belum ada pelanggan online.</p>
      @endforelse
      </div>
    </div>
  @endif
  @if ($mitra)
    <div class="panel">
      <h2>Mitra dedicated bermasalah</h2>
      <div class="daftar-k">
      @forelse ($mitra['masalah'] as $m)
        <div style="display:flex;justify-content:space-between;gap:8px"><a href="{{ route('nms.mitra.detail', $m->id) }}">{{ $m->namaTampil() }}</a>@include('nms._status', ['s' => $m->status])</div>
      @empty
        <p class="redup"><i class="bx bx-check-circle" style="color:var(--up)"></i> Semua {{ $mitra['total'] }} mitra normal · ↓ {{ $F::bps($mitra['unduh']) }}</p>
      @endforelse
      </div>
    </div>
  @endif
  @if ($odp)
    <div class="panel">
      <h2>ODP bermasalah</h2>
      <div class="daftar-k">
      @forelse ($odp['masalah'] as $o)
        <div style="display:flex;justify-content:space-between;gap:8px"><span>{{ $o->namaLengkap() }}</span><span class="lencana s-{{ $o->status }}">{{ $o->labelStatus() }}</span></div>
      @empty
        <p class="redup"><i class="bx bx-check-circle" style="color:var(--up)"></i> Tidak ada ODP down dari {{ $odp['total'] }} ODP.</p>
      @endforelse
      </div>
    </div>
  @endif
</div>
@endif
</div>
@endsection
