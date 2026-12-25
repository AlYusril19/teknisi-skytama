<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <title>@yield('judul', 'NMS') · NMS Skytama</title>
  <link rel="stylesheet" href="{{ asset('sneat/assets/vendor/fonts/boxicons.css') }}">
  <style>
    :root {
      --bg: #0a0f1a; --panel: #111827; --panel2: #0f1623; --garis: #1f2a3d; --teks: #d6deeb; --redup: #8391a7;
      --aksen: #38bdf8; --up: #22c55e; --warn: #f59e0b; --down: #ef4444; --dampak: #fb923c; --unk: #64748b;
      --mono: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
    }
    * { box-sizing: border-box; }
    html, body { margin: 0; background: var(--bg); color: var(--teks); font: 14px/1.45 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; }
    a { color: var(--aksen); text-decoration: none; }
    a:hover { text-decoration: underline; }
    .kerangka { display: flex; min-height: 100vh; }
    .samping { width: 228px; flex: 0 0 228px; background: var(--panel2); border-right: 1px solid var(--garis); position: sticky; top: 0; height: 100vh; display: flex; flex-direction: column; transition: width .18s, flex-basis .18s; z-index: 20; }
    .merek { display: flex; align-items: center; gap: 10px; padding: 16px 18px 12px; font-weight: 700; letter-spacing: .04em; color: #fff; white-space: nowrap; }
    .merek i { color: var(--aksen); font-size: 24px; }
    .merek small { display: block; font-weight: 400; color: var(--redup); font-size: 11px; letter-spacing: 0; }
    .denyut-nms { margin: 0 12px 10px; padding: 8px 10px; border: 1px solid var(--garis); border-radius: 8px; background: #0c1422; font-size: 11.5px; color: var(--redup); display: flex; align-items: center; gap: 8px; white-space: nowrap; overflow: hidden; }
    .denyut-nms .bulat { width: 8px; height: 8px; border-radius: 50%; background: var(--up); flex: none; box-shadow: 0 0 0 0 rgba(34,197,94,.6); animation: denyut-nms 2s infinite; }
    .denyut-nms.galat .bulat { background: var(--down); animation: none; }
    .denyut-nms.jeda .bulat { background: var(--unk); animation: none; }
    @keyframes denyut-nms { 70% { box-shadow: 0 0 0 7px transparent; } 100% { box-shadow: 0 0 0 0 transparent; } }
    .menu { flex: 1; overflow-y: auto; overflow-x: hidden; padding-bottom: 8px; scrollbar-width: thin; }
    .menu a { display: flex; align-items: center; gap: 11px; padding: 8px 16px 8px 18px; margin: 1px 8px 1px 0; color: var(--redup); border-left: 3px solid transparent; border-radius: 0 8px 8px 0; white-space: nowrap; }
    .menu a:hover { color: var(--teks); background: #131d2e; text-decoration: none; }
    .menu a.aktif { color: #fff; border-left-color: var(--aksen); background: linear-gradient(90deg, #12253b, #132033); }
    .menu a.aktif i { color: var(--aksen); }
    .menu i { font-size: 18px; flex: none; }
    .menu .teks { flex: 1; overflow: hidden; text-overflow: ellipsis; }
    .menu .hitung { font: 600 10.5px var(--mono); padding: 1px 7px; border-radius: 9px; background: #1b2638; color: var(--redup); }
    .menu .hitung.merah { background: #7f1d1d; color: #fecaca; }
    .menu .pisah { margin: 14px 18px 5px; font-size: 10.5px; text-transform: uppercase; color: #56657c; letter-spacing: .1em; white-space: nowrap; }
    .kaki-samping { border-top: 1px solid var(--garis); padding: 6px 0; }
    .kaki-samping a, .kaki-samping button { display: flex; align-items: center; gap: 11px; width: 100%; padding: 7px 18px; color: var(--redup); font-size: 13px; background: none; border: 0; cursor: pointer; white-space: nowrap; text-align: left; }
    .kaki-samping a:hover, .kaki-samping button:hover { color: var(--teks); text-decoration: none; background: #131d2e; }
    .kaki-samping i { font-size: 18px; flex: none; }
    .ciut .samping { width: 64px; flex-basis: 64px; }
    .ciut .merek > div, .ciut .menu .teks, .ciut .menu .pisah, .ciut .denyut-nms .teks-denyut, .ciut .kaki-samping .teks { display: none; }
    .ciut .merek { justify-content: center; padding-left: 0; padding-right: 0; }
    .ciut .denyut-nms { justify-content: center; margin: 0 10px 10px; }
    .ciut .menu .pisah + a, .ciut .menu .pisah { margin-top: 0; }
    .ciut .menu a { justify-content: center; padding: 9px 0; margin-right: 0; position: relative; }
    .ciut .menu .hitung { position: absolute; top: 2px; right: 6px; padding: 0 4px; font-size: 9px; }
    .ciut .kaki-samping a, .ciut .kaki-samping button { justify-content: center; padding: 8px 0; }
    .ciut .kaki-samping .bx-chevrons-left { transform: rotate(180deg); }
    .berubah { animation: berubah 1.6s ease-out; border-radius: 4px; }
    @keyframes berubah { 0% { background: rgba(56,189,248,.35); } 100% { background: transparent; } }
    [data-hasil] { transition: opacity .15s; }
    .memuat [data-hasil] { opacity: .55; }
    .isi { flex: 1; min-width: 0; padding: 18px 24px 40px; }
    .atas { display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 16px; flex-wrap: wrap; }
    .atas h1 { font-size: 18px; margin: 0; color: #fff; font-weight: 600; }
    .atas .sub { color: var(--redup); font-size: 12px; }
    .panel { background: var(--panel); border: 1px solid var(--garis); border-radius: 8px; padding: 14px 16px; margin-bottom: 16px; }
    .panel h2 { font-size: 13px; text-transform: uppercase; letter-spacing: .06em; color: var(--redup); margin: 0 0 12px; font-weight: 600; }
    .kartu-baris { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 12px; margin-bottom: 16px; }
    .kartu { background: var(--panel); border: 1px solid var(--garis); border-radius: 8px; padding: 12px 14px; }
    .kartu .lbl { color: var(--redup); font-size: 12px; }
    .kartu .nilai { font: 600 24px var(--mono); color: #fff; margin-top: 4px; }
    .kartu .nilai small { font-size: 13px; color: var(--redup); }
    table.tabel { width: 100%; border-collapse: collapse; font-size: 13px; }
    .tabel th { text-align: left; font-weight: 600; color: var(--redup); font-size: 11px; text-transform: uppercase; letter-spacing: .05em; padding: 8px; border-bottom: 1px solid var(--garis); white-space: nowrap; }
    .tabel td { padding: 8px; border-bottom: 1px solid #172033; vertical-align: middle; }
    .tabel tr:hover td { background: #131c2c; }
    .mono { font-family: var(--mono); }
    .redup { color: var(--redup); }
    .titik { display: inline-block; width: 9px; height: 9px; border-radius: 50%; margin-right: 6px; vertical-align: middle; background: var(--unk); }
    .s-up { --w: var(--up); } .s-peringatan { --w: var(--warn); } .s-down { --w: var(--down); } .s-terdampak { --w: var(--dampak); } .s-unknown { --w: var(--unk); }
    .titik.s-up, .titik.s-peringatan, .titik.s-down, .titik.s-terdampak, .titik.s-unknown { background: var(--w); box-shadow: 0 0 6px var(--w); }
    .lencana { display: inline-block; padding: 2px 8px; border-radius: 10px; font-size: 11px; font-weight: 600; border: 1px solid var(--w, var(--unk)); color: var(--w, var(--unk)); white-space: nowrap; }
    .tombol { display: inline-flex; align-items: center; gap: 6px; background: #17233a; border: 1px solid #27364f; color: var(--teks); padding: 6px 12px; border-radius: 6px; cursor: pointer; font-size: 13px; }
    .tombol:hover { border-color: var(--aksen); color: #fff; text-decoration: none; }
    .tombol.utama { background: #0c4a6e; border-color: #0369a1; color: #fff; }
    .tombol.bahaya { border-color: #7f1d1d; color: #fca5a5; }
    .tombol.kecil { padding: 3px 8px; font-size: 12px; }
    .pesan { padding: 10px 14px; border-radius: 6px; margin-bottom: 14px; border: 1px solid; }
    .pesan.ok { border-color: #166534; background: #052e16; color: #bbf7d0; }
    .pesan.gagal { border-color: #7f1d1d; background: #2a0b0b; color: #fecaca; }
    .pesan.info { border-color: #1e3a5f; background: #0c1a2e; color: #bae6fd; }
    .pesan.warn { border-color: #78350f; background: #241405; color: #fde68a; }
    input, select, textarea { background: #0b1322; border: 1px solid #27364f; color: var(--teks); border-radius: 6px; padding: 6px 8px; font: inherit; }
    input:focus, select:focus { outline: none; border-color: var(--aksen); }
    label { font-size: 12px; color: var(--redup); display: block; margin-bottom: 3px; }
    .form-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 10px 12px; align-items: end; }
    .rentang a { padding: 4px 10px; border: 1px solid #27364f; border-radius: 6px; color: var(--redup); font-size: 12px; }
    .rentang a.aktif { border-color: var(--aksen); color: #fff; background: #0c2238; }
    .grid2 { display: grid; grid-template-columns: repeat(auto-fit, minmax(420px, 1fr)); gap: 16px; }
    .bar { height: 6px; background: #1b2638; border-radius: 3px; overflow: hidden; min-width: 60px; }
    .bar > span { display: block; height: 100%; background: var(--up); }
    .pagination { display: flex; gap: 4px; list-style: none; padding: 0; margin: 0; flex-wrap: wrap; }
    .pagination .page-link { display: block; padding: 4px 10px; border: 1px solid #27364f; border-radius: 5px; color: var(--redup); }
    .pagination .active .page-link { border-color: var(--aksen); color: #fff; }
    .pagination .disabled .page-link { opacity: .4; }
    nav p.small { color: var(--redup); font-size: 12px; }
    .ke-beranda { display: flex; align-items: center; gap: 10px; margin: 0 12px 10px; padding: 9px 10px; border: 1px solid var(--garis); border-radius: 8px; color: var(--teks); white-space: nowrap; overflow: hidden; }
    .ke-beranda:hover, .ke-beranda:focus-visible { border-color: var(--aksen); color: #fff; text-decoration: none; }
    .ke-beranda i { font-size: 18px; flex: none; }
    .ciut .samping .ke-beranda .teks { display: none; } .ciut .samping .ke-beranda { justify-content: center; }
    .ke-beranda-hp { display: none; }
    @media (max-width: 800px) { .ke-beranda-hp { display: inline-flex; margin: 0 0 12px; min-height: 44px; } }
    @media (max-width: 800px) { .samping { display: none; } .ciut .samping { display: none; } .isi { padding: 14px; } .grid2 { grid-template-columns: 1fr; } }
    .kaki-samping .jeda-sesi.nyala { color: #fde68a; }
    .sesi-idle-warning { position: fixed; left: 50%; bottom: 24px; transform: translate(-50%, 200%); z-index: 2000; display: flex; align-items: center; gap: 12px; max-width: calc(100vw - 32px);
      background: #241405; color: #fde68a; border: 1px solid #b45309; border-radius: 8px; padding: 10px 14px; font-size: 13.5px; box-shadow: 0 10px 30px rgba(0,0,0,.55); visibility: hidden; transition: transform .25s ease-out, visibility .25s; }
    .sesi-idle-warning.show { transform: translate(-50%, 0); visibility: visible; }
    .sesi-idle-warning i { font-size: 22px; }
    .sesi-idle-warning button { background: #0c4a6e; border: 1px solid #0369a1; color: #fff; padding: 5px 12px; border-radius: 6px; cursor: pointer; font-size: 13px; white-space: nowrap; }
  </style>
  @stack('gaya')
</head>
<body>
<div class="kerangka">
  <script>if (localStorage.getItem('nms_ciut') === '1') document.currentScript.parentElement.classList.add('ciut');</script>
  @php($lencanaNms = \App\Nms\Dasbor::lencana())
  @php($lihatRouter = punyaIzin('nms.lihat', 'nms.kelola'))
  @php($lihatPelanggan = punyaIzin('nms.pelanggan.lihat', 'nms.pelanggan.kelola'))
  @php($modulAktif = \App\Services\MenuModul::aktif())
  @php($adaTitik = config('nms.titik.aktif') && config('nms.pppoe.aktif') && \Illuminate\Support\Facades\Route::has('nms.peta-pelanggan'))
  <aside class="samping">
    <div class="merek"><i class="bx bx-radar"></i><div>NMS<small>Monitoring jaringan</small></div></div>
    @if ($modulAktif)<a class="ke-beranda" href="{{ route('beranda-kerja') }}" title="Kembali ke Beranda"><i class="bx bx-arrow-back"></i><span class="teks">Kembali ke Beranda</span></a>@endif
    <div class="denyut-nms" id="denyut-nms" title="Halaman ini memperbarui datanya sendiri">
      <span class="bulat"></span><span class="teks-denyut" id="denyut-teks">@if (! empty($lencanaNms['putaran']))Putaran {{ \Illuminate\Support\Carbon::parse($lencanaNms['putaran'])->format('H:i') }}@else Belum ada putaran @endif</span>
    </div>
    <nav class="menu" data-hasil="menu-nms">
      @if ($lihatRouter)
      <div class="pisah" style="margin-top:4px">Pantau</div>
      <a href="{{ route('nms.index') }}" class="{{ request()->routeIs('nms.index') ? 'aktif' : '' }}" title="Ringkasan"><i class="bx bx-grid-alt"></i><span class="teks">Ringkasan</span>@if (! empty($lencanaNms['router_masalah']))<span class="hitung merah" title="Router down / tak terjangkau">{{ $lencanaNms['router_masalah'] }}</span>@endif</a>
      <a href="{{ route('nms.peta') }}" class="{{ request()->routeIs('nms.peta') ? 'aktif' : '' }}" title="Peta jaringan"><i class="bx bx-network-chart"></i><span class="teks">Peta jaringan</span></a>
      <a href="{{ route('nms.riwayat') }}" class="{{ request()->routeIs('nms.riwayat') ? 'aktif' : '' }}" title="Riwayat down/up"><i class="bx bx-history"></i><span class="teks">Riwayat down/up</span>@if (! empty($lencanaNms['kejadian']))<span class="hitung merah" title="Kejadian masih berlangsung">{{ $lencanaNms['kejadian'] }}</span>@endif</a>
      @endif
      @if (($lihatPelanggan && config('nms.pppoe.aktif')) || ($lihatRouter && config('nms.mitra.aktif')))
        <div class="pisah">Pelanggan</div>
        @if ($lihatPelanggan && config('nms.pppoe.aktif'))
          <a href="{{ route('nms.pppoe') }}" class="{{ request()->routeIs('nms.pppoe*') ? 'aktif' : '' }}" title="Pelanggan PPPoE"><i class="bx bx-user-voice"></i><span class="teks">Pelanggan PPPoE</span>@if (isset($lencanaNms['pppoe_online']))<span class="hitung" title="Sesi online">{{ $lencanaNms['pppoe_online'] }}</span>@endif</a>
        @endif
        @if ($lihatPelanggan && $adaTitik)
          <a href="{{ route('nms.peta-pelanggan') }}" class="{{ request()->routeIs('nms.peta-pelanggan*') ? 'aktif' : '' }}" title="Peta pelanggan"><i class="bx bx-sitemap"></i><span class="teks">Peta pelanggan</span></a>
        @endif
        @if ($lihatRouter && config('nms.mitra.aktif'))
          <a href="{{ route('nms.mitra') }}" class="{{ request()->routeIs('nms.mitra*') ? 'aktif' : '' }}" title="Mitra dedicated"><i class="bx bx-buildings"></i><span class="teks">Mitra dedicated</span>@if (! empty($lencanaNms['mitra_down']))<span class="hitung merah" title="Mitra down">{{ $lencanaNms['mitra_down'] }}</span>@endif</a>
        @endif
      @endif
      {{-- Halaman NMS berikutnya ditambahkan di kelompok yang sesuai. --}}
      @if (punyaIzin('nms.kelola') || ($adaTitik && punyaIzin('nms.pelanggan.kelola')))
        <div class="pisah">Pengaturan</div>
        @if (punyaIzin('nms.kelola'))
          <a href="{{ route('nms.kelola') }}" class="{{ request()->routeIs('nms.kelola') ? 'aktif' : '' }}" title="Kelola perangkat"><i class="bx bx-cog"></i><span class="teks">Kelola perangkat</span></a>
        @endif
        @if ($adaTitik && punyaIzin('nms.pelanggan.kelola'))
          <a href="{{ route('nms.titik') }}" class="{{ request()->routeIs('nms.titik*') ? 'aktif' : '' }}" title="Kelola ODP & pelanggan"><i class="bx bx-git-branch"></i><span class="teks">Kelola ODP &amp; pelanggan</span></a>
        @endif
      @endif
    </nav>
    <div class="kaki-samping">
      @if (punyaIzin('tiket'))<a href="{{ route('gangguan.index') }}" title="Gangguan pelanggan"><i class="bx bx-error-alt"></i><span class="teks">Gangguan pelanggan</span></a>@endif
      @if (! $modulAktif)<a href="{{ url(\App\Services\HakAkses::halamanAwal(session('user_role')) ?? '/') }}" title="Kembali ke panel"><i class="bx bx-arrow-back"></i><span class="teks">Kembali ke panel</span></a>@endif
      @if ((int) config('session.idle_timeout', 10) > 0)<button type="button" class="jeda-sesi" id="tombol-jeda-sesi" aria-pressed="false"><i class="bx bx-time-five"></i><span class="teks">Jeda logout otomatis</span></button>@endif
      <button type="button" id="tombol-ciut" title="Ciutkan / lebarkan menu"><i class="bx bx-chevrons-left"></i><span class="teks">Ciutkan menu</span></button>
    </div>
  </aside>
  <main class="isi" data-segar="@yield('segar')">
    @if ($modulAktif)<a class="ke-beranda ke-beranda-hp" href="{{ route('beranda-kerja') }}"><i class="bx bx-arrow-back"></i>Kembali ke Beranda</a>@endif
    @if (session('success'))<div class="pesan ok">{{ session('success') }}</div>@endif
    @if (session('error'))<div class="pesan gagal">{{ session('error') }}</div>@endif
    @if ($errors->any())<div class="pesan gagal">{{ $errors->first() }}</div>@endif
    @yield('isi')
  </main>
</div>
<script>
/*
 * Halaman NMS "langsung": form filter (form[data-langsung]) dikirim otomatis tanpa tombol, dan halaman dengan
 * data-segar="detik" memperbarui datanya sendiri. Keduanya mengambil HTML halaman yang sama lalu hanya mengganti
 * elemen [data-hasil] (isi form & posisi gulir tetap). Elemen [data-kunci] yang berubah nilainya disorot sebentar.
 */
(function () {
  const kerangka = document.querySelector('.kerangka');
  document.getElementById('tombol-ciut')?.addEventListener('click', () => {
    const ciut = kerangka.classList.toggle('ciut');
    localStorage.setItem('nms_ciut', ciut ? '1' : '0');
    setTimeout(() => window.dispatchEvent(new Event('resize')), 200);
  });

  const denyut = document.getElementById('denyut-nms');
  const teksDenyut = document.getElementById('denyut-teks');
  const awalTeks = teksDenyut ? teksDenyut.textContent.trim() : '';
  const main = document.querySelector('main.isi');
  const detikSegar = parseInt(main.dataset.segar || '0', 10);
  let terakhir = Date.now(), pengendali = null, galat = false;

  function ganti(html) {
    const baru = new DOMParser().parseFromString(html, 'text/html');
    document.querySelectorAll('[data-hasil]').forEach(el => {
      const pengganti = baru.querySelector('[data-hasil="' + el.dataset.hasil + '"]');
      if (!pengganti) return;
      const lama = {};
      el.querySelectorAll('[data-kunci]').forEach(k => { lama[k.dataset.kunci] = k.textContent.trim(); });
      const node = document.importNode(pengganti, true);
      el.replaceWith(node);
      node.querySelectorAll('[data-kunci]').forEach(k => {
        if (k.dataset.kunci in lama && lama[k.dataset.kunci] !== k.textContent.trim()) k.classList.add('berubah');
      });
    });
    const t = baru.getElementById('denyut-teks');
    if (t && teksDenyut) teksDenyut.dataset.putaran = t.textContent.trim();
    hitungMundur();
    document.dispatchEvent(new CustomEvent('nms:segar'));
  }

  async function muat(url, opsi = {}) {
    pengendali?.abort();
    pengendali = new AbortController();
    if (!opsi.diam) document.body.classList.add('memuat');
    try {
      const r = await fetch(url, { headers: opsi.diam ? { 'Accept': 'text/html', 'X-Idle-Ignore': '1' } : { 'Accept': 'text/html' }, // segar otomatis bukan aktivitas user
        signal: pengendali.signal, credentials: 'same-origin' });
      if (r.redirected && new URL(r.url).pathname !== new URL(url, location.href).pathname) { location.href = r.url; return; }
      if (r.status === 401 || r.status === 419) { location.reload(); return; }
      if (!r.ok) throw new Error('HTTP ' + r.status);
      ganti(await r.text());
      if (opsi.riwayat) history.replaceState(null, '', url);
      terakhir = Date.now(); galat = false;
    } catch (e) {
      if (e.name !== 'AbortError') galat = true;
    } finally {
      document.body.classList.remove('memuat');
      tampilDenyut();
    }
  }
  window.nmsMuatUlang = () => muat(location.href, { diam: true });

  // ---- filter otomatis
  const urlForm = f => {
    const p = new URLSearchParams();
    new FormData(f).forEach((v, k) => { if (String(v).trim() !== '') p.append(k, v); });
    const dasar = f.getAttribute('action') || location.pathname;
    return dasar + (p.toString() ? '?' + p : '');
  };
  let jedaKetik = null, urlTerakhir = location.pathname + location.search;
  const kirim = f => {
    const url = urlForm(f);
    if (url === urlTerakhir) return;
    urlTerakhir = url;
    muat(url, { riwayat: true });
  };
  const ketikan = el => el.matches('input:not([type]), input[type=text], input[type=search]');
  document.addEventListener('input', e => {
    const f = e.target.closest('form[data-langsung]');
    if (!f) return;
    clearTimeout(jedaKetik);
    jedaKetik = setTimeout(() => kirim(f), ketikan(e.target) ? 400 : 0);
  });
  document.addEventListener('change', e => {
    const f = e.target.closest('form[data-langsung]');
    if (f && !ketikan(e.target)) { clearTimeout(jedaKetik); kirim(f); }
  });
  document.addEventListener('submit', e => {
    if (!e.target.matches('form[data-langsung]')) return;
    e.preventDefault(); clearTimeout(jedaKetik); urlTerakhir = ''; kirim(e.target);
  });
  // tautan halaman (pagination) di dalam hasil juga tanpa muat ulang penuh
  document.addEventListener('click', e => {
    const a = e.target.closest('[data-hasil] .pagination a[href]');
    if (!a || e.ctrlKey || e.metaKey || e.shiftKey) return;
    e.preventDefault();
    urlTerakhir = a.href;
    muat(a.href, { riwayat: true }).then(() => main.scrollIntoView({ behavior: 'smooth' }));
  });

  // ---- penyegaran berkala
  if (detikSegar > 0) {
    setInterval(() => {
      if (document.hidden) return;
      const aktif = document.activeElement;
      if (aktif && aktif.closest('[data-hasil]') && aktif.matches('input, select, textarea')) return;
      if ((Date.now() - terakhir) / 1000 >= detikSegar) muat(location.href, { diam: true });
    }, 2000);
    document.addEventListener('visibilitychange', () => {
      if (!document.hidden && (Date.now() - terakhir) / 1000 >= detikSegar) muat(location.href, { diam: true });
    });
  }

  function tampilDenyut() {
    if (!denyut) return;
    denyut.classList.toggle('galat', galat);
    denyut.classList.toggle('jeda', !galat && detikSegar <= 0);
    if (!teksDenyut) return;
    const dasar = teksDenyut.dataset.putaran || awalTeks;
    if (galat) { teksDenyut.textContent = 'Gagal memperbarui, dicoba lagi'; return; }
    if (detikSegar <= 0) { teksDenyut.textContent = dasar; return; }
    const d = Math.round((Date.now() - terakhir) / 1000);
    teksDenyut.textContent = dasar + ' · ' + (d < 3 ? 'baru saja' : d + ' dtk lalu');
  }
  function hitungMundur() {
    document.querySelectorAll('[data-hitung-mundur]').forEach(el => {
      const sisa = Math.round((new Date(el.dataset.hitungMundur) - Date.now()) / 1000);
      el.textContent = sisa > 0 ? String(Math.floor(sisa / 60)).padStart(2, '0') + ':' + String(sisa % 60).padStart(2, '0') : 'sedang berjalan…';
      el.classList.toggle('jalan', sisa <= 0);
    });
  }
  setInterval(() => { tampilDenyut(); hitungMundur(); }, 1000);
  tampilDenyut(); hitungMundur();
})();
</script>
{{-- Logout otomatis sama dengan panel lain (aktivitas dibagi antar-tab). Untuk layar monitoring bisa dijeda per tab. --}}
<script>
  window.AppConfig = Object.assign(window.AppConfig || {}, {
    baseUrl: @json(rtrim(url('/'), '/')),
    csrf: @json(csrf_token()),
    idleTimeout: @json((int) config('session.idle_timeout', 10)),
  });
</script>
<script src="{{ asset('js/sesi-idle.js') }}?v={{ filemtime(public_path('js/sesi-idle.js')) }}"></script>
<script>
(function () {
  const tombol = document.getElementById('tombol-jeda-sesi');
  if (!tombol || !window.SesiIdle) return;
  const KUNCI = 'nms_jeda_sesi', menit = window.AppConfig.idleTimeout; // sessionStorage: hanya tab ini, hilang saat tab ditutup
  let nyala = false;
  try { nyala = sessionStorage.getItem(KUNCI) === '1'; } catch (e) { /* mode privat */ }
  const terapkan = () => {
    window.SesiIdle.tahan = nyala;
    tombol.classList.toggle('nyala', nyala); tombol.setAttribute('aria-pressed', nyala);
    tombol.querySelector('.teks').textContent = nyala ? 'Logout dijeda (monitoring)' : 'Jeda logout otomatis';
    tombol.title = nyala ? 'Sesi tidak habis selama tab NMS ini terlihat di layar. Klik untuk kembali ke ' + menit + ' menit.'
      : 'Logout otomatis setelah ' + menit + ' menit tanpa aktivitas. Klik untuk menjeda di tab ini (layar monitoring).';
  };
  tombol.addEventListener('click', () => { nyala = !nyala; try { sessionStorage.setItem(KUNCI, nyala ? '1' : '0'); } catch (e) { /* abaikan */ } terapkan(); });
  terapkan();
})();
</script>
@stack('skrip')
</body>
</html>
