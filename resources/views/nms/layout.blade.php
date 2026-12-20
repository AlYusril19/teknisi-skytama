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
    .samping { width: 216px; flex: 0 0 216px; background: var(--panel2); border-right: 1px solid var(--garis); padding: 16px 0; position: sticky; top: 0; height: 100vh; }
    .merek { display: flex; align-items: center; gap: 8px; padding: 0 18px 16px; font-weight: 700; letter-spacing: .04em; color: #fff; }
    .merek i { color: var(--aksen); font-size: 22px; }
    .merek small { display: block; font-weight: 400; color: var(--redup); font-size: 11px; letter-spacing: 0; }
    .menu a { display: flex; align-items: center; gap: 10px; padding: 9px 18px; color: var(--redup); border-left: 3px solid transparent; }
    .menu a:hover { color: var(--teks); background: #131d2e; text-decoration: none; }
    .menu a.aktif { color: #fff; border-left-color: var(--aksen); background: #132033; }
    .menu i { font-size: 18px; }
    .menu .pisah { margin: 12px 18px 6px; font-size: 11px; text-transform: uppercase; color: #56657c; letter-spacing: .08em; }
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
    @media (max-width: 800px) { .samping { display: none; } .isi { padding: 14px; } .grid2 { grid-template-columns: 1fr; } }
  </style>
  @stack('gaya')
</head>
<body>
<div class="kerangka">
  <aside class="samping">
    <div class="merek"><i class="bx bx-radar"></i><div>NMS<small>Monitoring jaringan</small></div></div>
    <nav class="menu">
      <a href="{{ route('nms.index') }}" class="{{ request()->routeIs('nms.index') ? 'aktif' : '' }}"><i class="bx bx-grid-alt"></i> Ringkasan</a>
      <a href="{{ route('nms.peta') }}" class="{{ request()->routeIs('nms.peta') ? 'aktif' : '' }}"><i class="bx bx-network-chart"></i> Peta jaringan</a>
      <a href="{{ route('nms.riwayat') }}" class="{{ request()->routeIs('nms.riwayat') ? 'aktif' : '' }}"><i class="bx bx-history"></i> Riwayat down/up</a>
      @if (config('nms.pppoe.aktif'))
        <a href="{{ route('nms.pppoe') }}" class="{{ request()->routeIs('nms.pppoe*') ? 'aktif' : '' }}"><i class="bx bx-user-voice"></i> Pelanggan PPPoE</a>
      @endif
      @if (config('nms.mitra.aktif'))
        <a href="{{ route('nms.mitra') }}" class="{{ request()->routeIs('nms.mitra*') ? 'aktif' : '' }}"><i class="bx bx-buildings"></i> Mitra dedicated</a>
      @endif
      {{-- Halaman NMS berikutnya ditambahkan di sini. --}}
      @if (punyaIzin('nms.kelola'))
        <div class="pisah">Pengaturan</div>
        <a href="{{ route('nms.kelola') }}" class="{{ request()->routeIs('nms.kelola') ? 'aktif' : '' }}"><i class="bx bx-cog"></i> Kelola perangkat</a>
      @endif
      <div class="pisah">Web teknisi</div>
      @if (punyaIzin('tiket'))<a href="{{ route('gangguan.index') }}"><i class="bx bx-error-alt"></i> Gangguan pelanggan</a>@endif
      <a href="{{ url(\App\Services\HakAkses::halamanAwal(session('user_role')) ?? '/') }}"><i class="bx bx-arrow-back"></i> Kembali ke panel</a>
    </nav>
  </aside>
  <main class="isi">
    @if (session('success'))<div class="pesan ok">{{ session('success') }}</div>@endif
    @if (session('error'))<div class="pesan gagal">{{ session('error') }}</div>@endif
    @if ($errors->any())<div class="pesan gagal">{{ $errors->first() }}</div>@endif
    @yield('isi')
  </main>
</div>
@stack('skrip')
</body>
</html>
