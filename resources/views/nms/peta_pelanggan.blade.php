@extends('nms.layout')
@section('judul', 'Peta pelanggan')
@if ($bolehKelola) @include('nms.partials.format_keterangan') @endif
@push('gaya')
<style>
  .peta-wadah { display: grid; grid-template-columns: minmax(0, 1fr) 320px; gap: 12px; align-items: start; }
  @media (max-width: 1100px) { .peta-wadah { grid-template-columns: 1fr; } }
  #peta { width: 100%; height: calc(100vh - 300px); min-height: 520px; display: block; user-select: none; border: 1px solid var(--garis); border-radius: 10px;
    background: radial-gradient(circle at 50% 35%, #10203a 0, #0a0f1a 65%), #0a0f1a; }
  #peta.geser-peta { cursor: grabbing; }
  .statbar { display: grid; grid-template-columns: repeat(6, minmax(0, 1fr)); gap: 10px; margin-bottom: 12px; }
  .statbar .kartu { padding: 10px 12px; }
  .statbar .nilai { font-size: 20px; }
  @media (max-width: 900px) { .statbar { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
  .simpul { cursor: pointer; }
  .simpul text { pointer-events: none; }
  .simpul .nama { font-weight: 600; font-size: 12px; fill: #e8eef8; }
  .simpul .kecil { fill: #8391a7; font-size: 10.5px; font-family: var(--mono); }
  .simpul .nama-bawah { fill: #d6deeb; font-size: 11px; paint-order: stroke; stroke: #0a0f1a; stroke-width: 3px; }
  .simpul:hover .kartu-node { filter: drop-shadow(0 0 8px rgba(56,189,248,.45)); }
  .pel { cursor: pointer; }
  .pel:hover { stroke: #fff; stroke-width: 1.5; }
  .ruang-judul { fill: #7dd3fc; font-size: 12px; font-weight: 600; cursor: pointer; }
  .ruang-judul:hover { fill: #bae6fd; text-decoration: underline; }
  .cek-label { fill: #fecaca; font-size: 10px; font-weight: 700; letter-spacing: .05em; pointer-events: none; }
  @keyframes kedip { 50% { opacity: .35; } }
  .kedip { animation: kedip 1.2s infinite; }
  @media (prefers-reduced-motion: reduce) { .kedip { animation: none; } }
  #panel { background: var(--panel); border: 1px solid var(--garis); border-radius: 10px; padding: 14px; min-height: 300px; max-height: calc(100vh - 300px); overflow-y: auto; position: sticky; top: 12px; }
  .info-kotak h3 { margin: 0 0 2px; font-size: 15px; display: flex; align-items: center; gap: 7px; }
  .info-kotak .sub { font-size: 11.5px; color: var(--redup); margin-bottom: 10px; }
  .info-kotak .baris { display: flex; justify-content: space-between; gap: 10px; padding: 5px 0; border-bottom: 1px dashed #1b2638; font-size: 12.5px; }
  .info-kotak .baris span:first-child { color: var(--redup); }
  .info-kotak .baris span:last-child { font-family: var(--mono); text-align: right; }
  .info-kotak .judul-kecil { font-size: 11px; text-transform: uppercase; letter-spacing: .06em; color: var(--redup); margin: 12px 0 4px; }
  .info-kotak .daftar-kecil { font-size: 12px; }
  .info-kotak .daftar-kecil div { display: flex; justify-content: space-between; gap: 8px; padding: 3px 0; }
  .info-kotak .bulat { width: 9px; height: 9px; border-radius: 50%; display: inline-block; flex: none; }
  .info-kotak .petunjuk { font-size: 11.5px; color: var(--redup); margin-top: 12px; line-height: 1.5; }
  .info-kotak .petunjuk.ket { color: #cbd5e1; font-size: 12.5px; margin-top: 4px; background: #0b1220; border: 1px solid var(--garis); border-radius: 6px; padding: 8px 10px; }
  .info-kotak .petunjuk.ket p, .info-kotak .petunjuk.ket ol, .info-kotak .petunjuk.ket ul { margin: 0 0 6px; } .info-kotak .petunjuk.ket > :last-child { margin-bottom: 0; }
  .info-kotak .petunjuk.ket ol, .info-kotak .petunjuk.ket ul { padding-left: 20px; }
  .info-kotak .gangguan { border: 1px solid #7f1d1d; background: #2a0b0b; color: #fecaca; border-radius: 6px; padding: 8px 10px; font-size: 12px; margin: 8px 0; }
  .peta-wadah.sederhana { grid-template-columns: 1fr; }
  .peta-wadah.sederhana #panel { display: none; }
  #popup { position: fixed; z-index: 60; width: 300px; max-height: 70vh; overflow: hidden; pointer-events: none; display: none;
    background: rgba(13,21,36,.97); border: 1px solid #2a3b55; border-radius: 10px; padding: 12px 14px; box-shadow: 0 10px 30px rgba(0,0,0,.55); }
  .alat-peta { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; justify-content: flex-end; }
  .legenda { display: flex; gap: 14px; flex-wrap: wrap; font-size: 12px; color: var(--redup); margin-top: 8px; }
  .legenda span i { display: inline-block; width: 18px; height: 4px; vertical-align: middle; margin-right: 5px; border-radius: 2px; }
  .legenda span b { display: inline-block; width: 9px; height: 9px; border-radius: 50%; vertical-align: middle; margin-right: 5px; }
  /* mode edit */
  #peta.edit { border-color: #0369a1; }
  #peta.edit .simpul, #peta.edit .ruang-judul, #peta.edit .pegangan { cursor: grab; }
  #peta.edit .garis { cursor: pointer; }
  #peta.edit .garis:hover path:last-child { stroke: #fff; }
  #peta.pasang .simpul { cursor: crosshair; }
  #peta.tambah, #peta.tambah .simpul { cursor: copy; }
  .calon { fill: rgba(56,189,248,.12); stroke: #38bdf8; stroke-width: 2; stroke-dasharray: 5 4; pointer-events: none; }
  .pegangan { fill: rgba(125,211,252,.09); }
  .pegangan:hover { fill: rgba(125,211,252,.2); }
  .simpul.dipilih .kartu-node { stroke: #38bdf8; stroke-width: 3; }
  .simpul.tak-bisa { opacity: .22; }
  .simpul.tujuan .kartu-node { stroke: #fff; stroke-width: 3.5; }
  .line-baru { stroke: #38bdf8; stroke-width: 3; stroke-dasharray: 8 5; fill: none; pointer-events: none; }
  .bilah-edit { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; padding: 8px 12px; margin-bottom: 12px; border: 1px solid #0369a1; border-radius: 8px; background: #0c1a2e; font-size: 12.5px; }
  .bilah-edit[hidden] { display: none; }
  .bilah-edit .bantuan { color: var(--redup); }
  .tombol.nyala { background: #0c4a6e; border-color: #38bdf8; color: #fff; }
  .tombol:disabled { opacity: .45; cursor: default; }
  .form-peta { display: grid; gap: 10px; }
  .form-peta input, .form-peta select { width: 100%; }
  .form-peta .dua { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; }
  .form-peta .ket-titik { margin-top: 0; }
  .form-peta .bantuan-format { margin: 2px 4px; }
  .blok-pel { border: 1px solid var(--garis); border-radius: 8px; background: #0b1220; padding: 10px; }
  .blok-pel[hidden] { display: none; }
  .blok-pel .daftar-pel-odp { max-height: 190px; overflow-y: auto; margin-top: 6px; font-size: 12.5px; }
  .blok-pel .brs { display: flex; align-items: center; gap: 7px; padding: 4px 0; border-bottom: 1px dashed #1b2638; }
  .blok-pel .brs > span:nth-child(2) { flex: 1; min-width: 0; overflow-wrap: anywhere; }
  .blok-pel .brs small { display: block; color: var(--redup); }
  .blok-pel .ket-cari { font-size: 11.5px; color: var(--redup); margin-top: 6px; }
  .form-peta .aksi { display: flex; gap: 6px; flex-wrap: wrap; }
  #kabar { position: fixed; left: 50%; bottom: 24px; transform: translateX(-50%); z-index: 70; max-width: min(560px, 92vw); margin: 0; box-shadow: 0 10px 30px rgba(0,0,0,.55); }
  #kabar[hidden] { display: none; }
  #banner .pesan { margin-bottom: 8px; }
  #banner .pesan a { color: #fecaca; text-decoration: underline; cursor: pointer; }
</style>
@endpush
@section('isi')
<div class="atas">
  <div><h1>Peta pelanggan</h1><div class="sub" id="info">Memuat…</div></div>
  <div class="alat-peta">
    <button type="button" class="tombol kecil" id="ciut-semua"><i class="bx bx-collapse"></i> Ciutkan ke ODC</button>
    <button type="button" class="tombol kecil" id="buka-semua"><i class="bx bx-expand"></i> Buka semua</button>
    <button type="button" class="tombol kecil" id="tombol-mode" title="Detail: kartu titik + titik pelanggan + panel info. Sederhana: titik & kabel saja, info lewat popup."><i class="bx bx-detail"></i> <span>Tampilan: Detail</span></button>
    <button type="button" class="tombol kecil" id="tombol-pas"><i class="bx bx-expand-alt"></i> Pas layar</button>
    @if ($bolehKelola)<button type="button" class="tombol" id="tombol-edit" aria-pressed="false"><i class="bx bx-edit"></i> <span>Mode edit</span></button>
    <a href="{{ route('nms.titik') }}" class="tombol"><i class="bx bx-git-branch"></i> Kelola ODP</a>@endif
  </div>
</div>
<div id="banner"></div>
@if ($bolehKelola)
<div class="bilah-edit" id="bilah-edit" hidden>
  <button type="button" class="tombol kecil" id="tombol-tambah" aria-pressed="false"><i class="bx bx-plus"></i> Tambah titik</button>
  <button type="button" class="tombol kecil" id="tombol-line" aria-pressed="false"><i class="bx bx-git-commit"></i> Pasang line</button>
  <button type="button" class="tombol kecil" id="tombol-urung" disabled><i class="bx bx-undo"></i> Urungkan</button>
  <span class="bantuan" id="bantuan-edit"></span>
</div>
<div class="pesan" id="kabar" role="status" hidden></div>
<template id="tpl-form-titik">
  <form class="form-peta" autocomplete="off">
    <div><h3 data-isi="judul"></h3><div class="sub" data-isi="status" style="margin:0"></div></div>
    <div class="blok-pel" data-khusus="pelanggan" hidden>
      <label for="fp-cari-pel" data-isi="jumlah-pel"></label>
      <input id="fp-cari-pel" type="search" maxlength="60" placeholder="Cari nama, kode, username untuk dipasang">
      <div data-isi="hasil-pel" aria-live="polite"></div>
      <div class="daftar-pel-odp" data-isi="terpasang"></div>
    </div>
    <div data-khusus="jenis"><label for="fp-jenis">Jenis</label><select id="fp-jenis" name="jenis">@foreach (\App\Nms\Models\Titik::JENIS as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
    <div><label for="fp-nama">Nama</label><input id="fp-nama" name="nama" required maxlength="80"></div>
    <div data-khusus="induk"><label for="fp-induk">Line dari (induk)</label><select id="fp-induk" name="induk_id"></select></div>
    <div data-khusus="olt"><label for="fp-ip">IP manajemen OLT (di-ping)</label><input id="fp-ip" name="ip" placeholder="opsional"></div>
    <div data-khusus="odp"><label for="fp-kapasitas">Kapasitas port</label><input id="fp-kapasitas" name="kapasitas" type="number" min="1" max="256" placeholder="mis. 8 / 16"></div>
    <div class="dua">
      <div><label for="fp-lat">Latitude</label><input id="fp-lat" name="lat" inputmode="decimal" placeholder="-7.12345"></div>
      <div><label for="fp-lng">Longitude</label><input id="fp-lng" name="lng" inputmode="decimal" placeholder="112.12345"></div>
    </div>
    <div><label for="fp-alamat">Alamat / patokan</label><input id="fp-alamat" name="alamat" maxlength="160"></div>
    <div class="ket-titik"><label for="fp-ket">Keterangan</label>
      @include('nms.partials.alat_format')
      <textarea id="fp-ket" name="keterangan" rows="5" maxlength="{{ \App\Nms\Models\Titik::KETERANGAN_MAKS }}"></textarea>
    </div>
    <div class="aksi">
      <button class="tombol utama"><i class="bx bx-save"></i> Simpan</button>
      <button type="button" class="tombol" data-aksi="tutup">Tutup</button>
      <button type="button" class="tombol" data-aksi="cabang"><i class="bx bx-plus"></i> Tambah cabang</button>
      <button type="button" class="tombol" data-aksi="ciut"></button>
    </div>
    <div class="petunjuk" style="margin:0" data-khusus="kelola"><a data-isi="kelola">Ubah jenis, nonaktifkan, atau hapus di Kelola ODP</a></div>
  </form>
</template>
@endif
<div class="statbar" id="statbar"></div>
<div class="peta-wadah" id="wadah-peta">
  <svg id="peta"></svg>
  <aside id="panel" class="info-kotak"></aside>
</div>
<div id="popup" class="info-kotak"></div>
<div class="legenda">
  <span><b style="background:var(--up)"></b>Pelanggan online / titik normal</span>
  <span><b style="background:var(--warn)"></b>Sebagian pelanggan offline</span>
  <span><b style="background:var(--down)"></b>Offline / titik down = <b style="background:none;width:auto;height:auto;color:#fecaca">CEK DI SINI</b></span>
  <span><b style="background:var(--dampak)"></b>Terdampak (ikut padam karena titik hulu)</span>
  <span><b style="background:#475569"></b>Tidak diketahui (router PPPoE tidak terbaca)</span>
  <span><b style="background:#1f2937;border:1px solid #475569"></b>Tidak dipantau (isolir / nonaktif / belum online)</span>
  <span><i style="background:repeating-linear-gradient(90deg,#ef4444 0 5px,transparent 5px 9px)"></i>Kabel menuju titik down: cek kabel / splitter di sini</span>
  @if ($bolehKelola)<span>Mode edit: geser titik atau judul kotak (satu blok ikut pindah), klik titik untuk mengubah data (ODP: sekaligus pasang / lepas pelanggan), Pasang line untuk menghubungkan, Tambah titik untuk membuat OLT/PON/ODC/ODP baru</span>@endif
  <span>Klik titik yang bercabang / judul kotak = ciutkan / buka · klik pelanggan = detail PPPoE · scroll = zoom, geser area kosong = pindah</span>
</div>
@endsection

@push('skrip')
<script>
(() => {
  const URL_DATA = @json(route('nms.peta-pelanggan.data'));
  const URL_POSISI = @json($bolehKelola ? route('nms.titik.posisi') : null);
  const URL_PPPOE = @json(url('/nms/pppoe')) + '/';
  const URL_TITIK = @json($bolehKelola ? route('nms.titik') : null);
  const INDUK_BOLEH = @json(\App\Nms\Models\Titik::INDUK_BOLEH);
  const CSRF = document.querySelector('meta[name=csrf-token]').content;
  const svg = document.getElementById('peta');
  const panel = document.getElementById('panel');
  const popup = document.getElementById('popup');
  const NS = 'http://www.w3.org/2000/svg';
  const WARNA = { up: '#22c55e', sebagian: '#f59e0b', down: '#ef4444', terdampak: '#fb923c', kosong: '#64748b', unknown: '#64748b',
    online: '#22c55e', offline: '#ef4444', tak_tahu: '#475569', abaikan: '#1f2937' };
  const LABEL_PEL = { online: 'Online', offline: 'Offline', tak_tahu: 'Tidak diketahui (router PPPoE tidak terbaca)', abaikan: 'Tidak dipantau (isolir / nonaktif / belum online)' };
  const WARNA_JENIS = { olt: '#c084fc', pon: '#60a5fa', odc: '#2dd4bf', odp: '#facc15' };
  const WARNA_KOTAK = { olt: ['#4c3a6b', 'rgba(192,132,252,.03)'], pon: ['#1e3a5f', 'rgba(96,165,250,.035)'], odc: ['#1c4f4a', 'rgba(45,212,191,.03)'], odp: ['#51471a', 'rgba(250,204,21,.03)'] };
  const URUT_JENIS = { olt: 0, pon: 1, odc: 2, odp: 3 };
  const KOLOM = 250, KARTU_W = 168, KARTU_H = 46, PER_BARIS = 10, JARAK_PEL = 13, PAD = 12, JUDUL = 18;
  // mode edit: selalu mati saat halaman dibuka, supaya titik tidak tergeser tanpa sengaja
  let edit = false, pasang = false, tambah = false, calon = null, kotakTampil = [], pilihan = null, kotor = false, sibuk = false, versi = 0, tertunda = false, habisGeser = false;
  const tumpuk = []; // langkah yang bisa diurungkan: { label, balik: () => Promise }
  let data = null, pos = {}, vb = null, vbManual = false, tunjuk = null, berubah = new Set();
  let ciut = new Set(JSON.parse(localStorage.getItem('nms-peta-pel-ciut') || '[]'));
  let sederhana = localStorage.getItem('nms-peta-pel-mode') === 'sederhana';

  const el = (tag, attr = {}, induk = null) => { const e = document.createElementNS(NS, tag); for (const k in attr) e.setAttribute(k, attr[k]); if (induk) induk.appendChild(e); return e; };
  const esc = t => String(t ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const potong = (t, n) => (t = String(t ?? '')).length > n ? t.slice(0, n - 1) + '…' : t;
  const sejak = iso => { if (!iso) return '–'; const d = (Date.now() - new Date(iso)) / 1000; const h = Math.floor(d / 86400), j = Math.floor(d % 86400 / 3600), m = Math.max(0, Math.floor(d % 3600 / 60)); return (h ? `${h} hari ${j} jam` : j ? `${j} jam ${m} mnt` : `${m} mnt`) + ' lalu'; };
  const simpanCiut = () => localStorage.setItem('nms-peta-pel-ciut', JSON.stringify([...ciut]));

  // ---------- struktur pohon ----------
  let byId = {}, anak = {}, pelPer = {}, akar = [];
  const susun = () => {
    byId = {}; anak = {}; pelPer = {};
    data.titik.forEach(t => { byId[t.id] = t; });
    data.titik.forEach(t => { const k = t.induk_id && byId[t.induk_id] ? t.induk_id : 0; (anak[k] = anak[k] || []).push(t); });
    Object.values(anak).forEach(a => a.sort((p, q) => (URUT_JENIS[p.jenis] - URUT_JENIS[q.jenis]) || p.nama.localeCompare(q.nama, 'id', { numeric: true })));
    data.pelanggan.forEach(p => (pelPer[p.titik_id] = pelPer[p.titik_id] || []).push(p));
    akar = anak[0] || [];
  };
  const turunan = (id, hasil = []) => { (anak[id] || []).forEach(c => { if (!hasil.includes(c.id)) { hasil.push(c.id); turunan(c.id, hasil); } }); return hasil; };
  const tersembunyi = id => { const seen = new Set(); for (let t = byId[byId[id]?.induk_id]; t && !seen.has(t.id); t = byId[t.induk_id]) { seen.add(t.id); if (ciut.has(t.id)) return true; } return false; };
  const namaT = t => `${t.label_jenis} ${t.nama}`;
  const punyaAnak = id => (anak[id] || []).length > 0;

  // ---------- tata letak otomatis (kiri → kanan), posisi tersimpan dipakai bila ada ----------
  const tinggiBaris = t => {
    if (sederhana) return 54;
    const n = t.jenis === 'odp' && !ciut.has(t.id) ? (pelPer[t.id] || []).length : 0;
    return Math.max(KARTU_H + 22, 26 + Math.ceil(n / PER_BARIS) * JARAK_PEL + 8);
  };
  // lebar kolom berikutnya: ODP (estafet) memberi ruang untuk deretan titik pelanggannya
  const lebarKolom = t => {
    const n = t.jenis === 'odp' && !sederhana && !ciut.has(t.id) ? Math.min(PER_BARIS, (pelPer[t.id] || []).length) : 0;
    return n ? Math.max(KOLOM, KARTU_W + 14 + n * JARAK_PEL + 60) : KOLOM;
  };
  const tataLetak = () => {
    const auto = {}; let yy = 40;
    const tempat = (t, x, jejak) => {
      const c = ciut.has(t.id) ? [] : (anak[t.id] || []).filter(x => !jejak.has(x.id));
      if (!c.length) { const h = tinggiBaris(t); auto[t.id] = { x, y: yy + h / 2 }; yy += h; return; }
      yy += PAD + JUDUL; // ruang untuk judul & tepi kotak grup
      c.forEach(a => tempat(a, x + lebarKolom(t), new Set([...jejak, a.id])));
      yy += PAD;
      auto[t.id] = { x, y: (auto[c[0].id].y + auto[c[c.length - 1].id].y) / 2 };
    };
    akar.forEach(t => { tempat(t, 60, new Set([t.id])); yy += 34; });
    data.titik.forEach(t => {
      if (berubah.has(t.id) && pos[t.id]) return; // sedang/baru digeser di browser ini
      pos[t.id] = (t.x != null && t.y != null) ? { x: t.x, y: t.y } : (auto[t.id] || { x: 60, y: yy += 60 });
    });
  };

  // ---------- gambar ----------
  const warnaKabel = s => ({ down: WARNA.down, terdampak: WARNA.terdampak, unknown: '#475569', kosong: '#334155' }[s] || '#2f9e5b');
  const kanan = t => pos[t.id].x + (sederhana ? 16 : KARTU_W / 2);
  const kiri = t => pos[t.id].x - (sederhana ? 16 : KARTU_W / 2);
  const ringkasCiut = id => {
    const ids = [id, ...turunan(id)]; let on = 0, tot = 0, odp = 0, down = 0;
    ids.forEach(i => { const t = byId[i]; if (t.jenis === 'odp') { odp++; if (t.status === 'down' || t.status === 'terdampak') down++; } });
    const t = byId[id]; on = t.pantau - t.offline; tot = t.pantau;
    return { on, tot, odp, down };
  };

  const gambar = () => {
    svg.innerHTML = '';
    const kotak = el('g', {}, svg), kabel = el('g', {}, svg), simpul = el('g', {}, svg);
    const tampak = data.titik.filter(t => !tersembunyi(t.id));
    const tampakSet = new Set(tampak.map(t => t.id));

    // kotak blok untuk setiap titik bercabang (OLT, PON, ODC, ODP estafet); kotak anak selalu di dalam kotak induknya
    const kotakGrup = [];
    const batas = (t, dalam) => {
      const p = pos[t.id], n = t.jenis === 'odp' && !sederhana ? (pelPer[t.id] || []).length : 0;
      const b = { x1: p.x - (sederhana ? 20 : KARTU_W / 2), y1: p.y - (sederhana ? 20 : KARTU_H / 2),
        x2: p.x + (sederhana ? 20 : KARTU_W / 2) + (n ? 10 + Math.min(PER_BARIS, n) * JARAK_PEL : 0),
        y2: p.y + Math.max(sederhana ? 34 : KARTU_H / 2, n ? Math.ceil(n / PER_BARIS) * JARAK_PEL - KARTU_H / 2 + 6 : 0) };
      if (ciut.has(t.id) || !punyaAnak(t.id)) return b;
      const k = { t, dalam }; kotakGrup.push(k);
      anak[t.id].forEach(a => { const c = batas(a, dalam + 1); b.x1 = Math.min(b.x1, c.x1); b.y1 = Math.min(b.y1, c.y1); b.x2 = Math.max(b.x2, c.x2); b.y2 = Math.max(b.y2, c.y2); });
      return Object.assign(k, { x1: b.x1 - PAD, y1: b.y1 - PAD - JUDUL, x2: b.x2 + PAD, y2: b.y2 + PAD });
    };
    akar.forEach(t => batas(t, 0));
    kotakTampil = kotakGrup;
    kotakGrup.sort((a, b) => a.dalam - b.dalam).forEach(k => {
      const [garis, isi] = WARNA_KOTAK[k.t.jenis], putus = k.t.status === 'down';
      el('rect', { x: k.x1, y: k.y1, width: k.x2 - k.x1, height: k.y2 - k.y1, rx: 12, fill: isi,
        stroke: putus ? WARNA.down : garis, 'stroke-width': putus ? 2 : 1.2, 'stroke-dasharray': '6 5' }, kotak);
      const geserBlok = e => mulaiGeser(e, k.t.id, true);
      if (edit) el('rect', { x: k.x1 + 4, y: k.y1 + 3, width: k.x2 - k.x1 - 8, height: JUDUL, rx: 6, class: 'pegangan' }, kotak).addEventListener('mousedown', geserBlok);
      const jdl = el('text', { x: k.x1 + 12, y: k.y1 + 16, class: 'ruang-judul' }, kotak);
      jdl.textContent = `${namaT(k.t)} · ${k.t.pantau - k.t.offline}/${k.t.pantau} online`;
      jdl.addEventListener('mouseenter', () => tampilkan({ titik: k.t }));
      jdl.addEventListener('mousedown', geserBlok);
    });

    // kabel induk → anak
    tampak.forEach(t => {
      const i = byId[t.induk_id]; if (!i || !tampakSet.has(i.id)) return;
      const x1 = kanan(i), y1 = pos[i.id].y, x2 = kiri(t), y2 = pos[t.id].y, mx = (x1 + x2) / 2;
      const w = warnaKabel(t.status), putus = t.status === 'down';
      const g = el('g', { class: 'garis' }, kabel);
      el('path', { d: `M${x1},${y1} C${mx},${y1} ${mx},${y2} ${x2},${y2}`, fill: 'none', stroke: 'transparent', 'stroke-width': 12 }, g);
      el('path', { d: `M${x1},${y1} C${mx},${y1} ${mx},${y2} ${x2},${y2}`, fill: 'none', stroke: w, 'stroke-width': putus ? 3 : (t.jenis === 'odp' ? 1.6 : 2.4),
        'stroke-dasharray': putus ? '7 5' : (t.status === 'terdampak' ? '3 4' : ''), class: putus ? 'kedip' : '', opacity: t.status === 'kosong' ? .6 : 1 }, g);
      g.addEventListener('mouseenter', () => tampilkan({ kabel: [i, t] }));
      g.addEventListener('click', () => { if (edit && !tambah && !habisGeser) pilihKabel(t.id); });
    });

    // titik
    tampak.forEach(t => {
      const p = pos[t.id], w = WARNA[t.status] || '#64748b';
      const g = el('g', { class: 'simpul' + (edit && pilihan === t.id ? ' dipilih' : ''), 'data-titik': t.id, transform: `translate(${p.x},${p.y})` }, simpul);
      const isCiut = ciut.has(t.id) && punyaAnak(t.id);
      if (t.status === 'down') {
        el('rect', { x: -40, y: (sederhana ? -36 : -KARTU_H / 2 - 18), width: 80, height: 14, rx: 7, fill: '#7f1d1d', class: 'kedip' }, g);
        el('text', { x: 0, y: (sederhana ? -26 : -KARTU_H / 2 - 8), 'text-anchor': 'middle', class: 'cek-label' }, g).textContent = 'CEK DI SINI';
      }
      if (sederhana) {
        el('circle', { r: 16, fill: '#0f1b2e', stroke: w, 'stroke-width': t.status === 'down' ? 3.5 : 2.2, class: 'kartu-node' }, g);
        el('text', { y: 3.5, 'text-anchor': 'middle', fill: WARNA_JENIS[t.jenis], style: 'font-size:8.5px;font-weight:700' }, g).textContent = t.label_jenis;
        el('text', { y: 30, 'text-anchor': 'middle', class: 'nama-bawah' }, g).textContent = potong(t.nama, 18) + (isCiut ? ' (+)' : '');
      } else {
        el('rect', { x: -KARTU_W / 2, y: -KARTU_H / 2, width: KARTU_W, height: KARTU_H, rx: 8, fill: '#0f1b2e', stroke: w, 'stroke-width': t.status === 'down' ? 3 : 1.6, class: 'kartu-node' }, g);
        el('rect', { x: -KARTU_W / 2, y: -KARTU_H / 2, width: 5, height: KARTU_H, rx: 2, fill: w }, g);
        el('text', { x: -KARTU_W / 2 + 12, y: -5, class: 'nama' }, g).innerHTML = `<tspan fill="${WARNA_JENIS[t.jenis]}">${esc(t.label_jenis)}</tspan> ${esc(potong(t.nama, 17))}`;
        let sub;
        if (isCiut) { const r = ringkasCiut(t.id); sub = `${r.on}/${r.tot} online · ${r.odp} ODP${r.down ? ' · ' + r.down + ' down' : ''} (+)`; }
        else if (t.jenis === 'olt' && t.ip) sub = (t.ping_ok === false ? 'ping gagal' : t.ping_ms != null ? `ping ${(+t.ping_ms).toFixed(1)} ms` : 'ping –') + ` · ${t.pantau - t.offline}/${t.pantau}`;
        else sub = t.pantau ? `${t.pantau - t.offline}/${t.pantau} online${t.tak_tahu ? ' · ' + t.tak_tahu + ' ?' : ''}` : (t.tak_tahu ? `${t.tak_tahu} tidak diketahui` : 'tanpa pelanggan dipantau');
        el('text', { x: -KARTU_W / 2 + 12, y: 12, class: 'kecil' }, g).textContent = sub;
        // pelanggan ODP = titik kecil di kanan kartu
        if (t.jenis === 'odp' && !ciut.has(t.id)) (pelPer[t.id] || []).forEach((c, n) => {
          const cx = KARTU_W / 2 + 14 + (n % PER_BARIS) * JARAK_PEL, cy = -KARTU_H / 2 + 7 + Math.floor(n / PER_BARIS) * JARAK_PEL;
          const d = el('circle', { cx, cy, r: 4.6, fill: WARNA[c.status] || '#334155', stroke: c.status === 'abaikan' ? '#475569' : 'none', class: 'pel' }, g);
          d.addEventListener('mouseenter', e => { e.stopPropagation(); tampilkan({ pel: c }); });
          d.addEventListener('mousedown', e => e.stopPropagation());
          d.addEventListener('click', e => { e.stopPropagation(); if (edit) return klikTitik(t.id); if (c.pppoe_id) location.href = URL_PPPOE + c.pppoe_id; });
        });
      }
      g.addEventListener('mouseenter', () => tampilkan({ titik: t }));
      g.addEventListener('mousedown', e => mulaiGeser(e, t.id, false));
    });
    if (calon && calon.x != null) el('rect', { x: calon.x - (sederhana ? 16 : KARTU_W / 2), y: calon.y - (sederhana ? 16 : KARTU_H / 2), width: sederhana ? 32 : KARTU_W, height: sederhana ? 32 : KARTU_H, rx: sederhana ? 16 : 8, class: 'calon' }, svg);
    if (!vbManual) pas(); else terapkanVb();
  };

  // ---------- panel / popup ----------
  const baris = (a, b) => `<div class="baris"><span>${a}</span><span>${b}</span></div>`;
  const isiTitik = t => {
    let h = `<h3><span class="bulat" style="background:${WARNA[t.status]}"></span>${esc(t.label_jenis)} ${esc(t.nama)}</h3><div class="sub">${esc(t.status_label)} · sejak ${sejak(t.sejak)}</div>`;
    if (t.gangguan) h += `<div class="gangguan"><b>Cek di sini.</b> ${esc(t.gangguan.keterangan)}</div>`;
    if (t.akar_id && byId[t.akar_id]) h += `<div class="gangguan" style="border-color:#7c2d12;background:#24140a;color:#fed7aa">Ikut padam karena <b>${esc(byId[t.akar_id].label_jenis + ' ' + byId[t.akar_id].nama)}</b> down.</div>`;
    h += baris('Pelanggan dipantau', t.pantau) + baris('Online', t.pantau - t.offline) + baris('Offline', t.offline);
    if (t.tak_tahu) h += baris('Tidak diketahui', t.tak_tahu);
    if (t.jenis === 'odp') { const n = (pelPer[t.id] || []).length; h += baris('Terpasang / kapasitas', n + (t.kapasitas ? ' / ' + t.kapasitas : '')); }
    if (t.ip) h += baris('IP OLT', esc(t.ip)) + baris('Ping', t.ping_ok === false ? '<span style="color:#ef4444">gagal</span>' : t.ping_ms != null ? (+t.ping_ms).toFixed(1) + ' ms' : '–');
    if (byId[t.induk_id]) h += baris('Kabel dari', esc(byId[t.induk_id].label_jenis + ' ' + byId[t.induk_id].nama));
    if (punyaAnak(t.id)) h += baris('Cabang', (anak[t.id] || []).length + ' titik');
    if (t.lat != null) h += baris('Koordinat', `${(+t.lat).toFixed(6)}, ${(+t.lng).toFixed(6)}`);
    if (t.alamat) h += baris('Alamat', esc(t.alamat));
    if (t.keterangan_html) h += `<div class="judul-kecil">Keterangan</div><div class="petunjuk ket">${t.keterangan_html}</div>`; // sudah di-escape & disaring server
    const off = [t.id, ...turunan(t.id)].flatMap(i => (pelPer[i] || []).filter(c => c.status === 'offline'));
    if (off.length) {
      h += `<div class="judul-kecil">Pelanggan offline (${off.length})</div><div class="daftar-kecil">` +
        off.slice(0, 15).map(c => `<div><span>${esc(c.nama || c.u)}</span><span class="redup">${sejak(c.sejak)}</span></div>`).join('') +
        (off.length > 15 ? `<div class="redup">… ${off.length - 15} lainnya</div>` : '') + '</div>';
    }
    if (t.maps && !sederhana) h += `<div class="petunjuk"><a href="${esc(t.maps)}" target="_blank" rel="noopener"><i class="bx bx-map"></i> Buka di Google Maps</a></div>`;
    return h;
  };
  const isiPel = c => {
    const odp = byId[c.titik_id];
    return `<h3><span class="bulat" style="background:${WARNA[c.status]};${c.status === 'abaikan' ? 'border:1px solid #475569' : ''}"></span>${esc(c.nama || c.u)}</h3>` +
      `<div class="sub">${esc(LABEL_PEL[c.status] || c.status)}${c.sejak ? ' · sejak ' + sejak(c.sejak) : ''}</div>` +
      baris('Kode', esc(c.kode || '–')) + baris('Username', esc(c.u)) + baris('ODP', esc(odp ? odp.nama : '–')) +
      baris('Router', esc(c.router || '–')) + baris('IP', esc(c.ip || '–')) + baris('Terakhir terlihat', sejak(c.terlihat)) +
      (c.isolir ? '<div class="petunjuk">Isolir / nonaktif / belum pernah online di Billing: tidak dihitung saat menentukan ODP down.</div>' : '') +
      (c.pppoe_id ? '<div class="petunjuk">Klik untuk detail PPPoE.</div>' : '');
  };
  const isiKabel = ([a, b]) => `<h3>Kabel</h3><div class="sub">${esc(a.label_jenis + ' ' + a.nama)} → ${esc(b.label_jenis + ' ' + b.nama)}</div>` +
    baris('Status hilir', esc(b.status_label)) + baris('Pelanggan di hilir', `${b.pantau - b.offline}/${b.pantau} online`) +
    (b.status === 'down' ? `<div class="gangguan"><b>Cek kabel ini</b> atau splitter di ${esc(b.nama)}: semua pelanggan di hilirnya padam sementara ${esc(a.nama)} masih ada yang hidup.</div>` : '');
  const kosong = () => `<h3>Info</h3><div class="petunjuk">Arahkan kursor ke titik, kabel, atau pelanggan untuk melihat detail di sini.</div>`;
  const tampilkan = x => {
    if (edit) return; // mode edit: panel dikunci ke titik yang diklik
    tunjuk = x;
    const html = !x ? kosong() : x.titik ? isiTitik(x.titik) : x.pel ? isiPel(x.pel) : isiKabel(x.kabel);
    if (sederhana) { popup.innerHTML = html; popup.style.display = x ? 'block' : 'none'; posisiPopup(); }
    else panel.innerHTML = html;
  };
  let mx = 0, my = 0;
  const posisiPopup = () => {
    if (popup.style.display !== 'block') return;
    const w = popup.offsetWidth, h = popup.offsetHeight;
    popup.style.left = Math.min(mx + 16, innerWidth - w - 8) + 'px';
    popup.style.top = Math.min(my + 16, innerHeight - h - 8) + 'px';
  };
  document.addEventListener('mousemove', e => { mx = e.clientX; my = e.clientY; posisiPopup(); });
  svg.addEventListener('mouseleave', () => { if (sederhana) popup.style.display = 'none'; });

  // ---------- zoom & geser ----------
  const ukuran = () => ({ w: svg.clientWidth || 1000, h: svg.clientHeight || 600 });
  const terapkanVb = () => svg.setAttribute('viewBox', `${vb.x} ${vb.y} ${vb.w} ${vb.h}`);
  const pas = () => {
    const ids = data.titik.filter(t => !tersembunyi(t.id)).map(t => t.id);
    if (!ids.length) { vb = { x: 0, y: 0, ...ukuran() }; return terapkanVb(); }
    let x1 = Infinity, y1 = Infinity, x2 = -Infinity, y2 = -Infinity;
    ids.forEach(i => { const p = pos[i]; x1 = Math.min(x1, p.x - 110); y1 = Math.min(y1, p.y - 60); x2 = Math.max(x2, p.x + 260); y2 = Math.max(y2, p.y + 60); });
    const u = ukuran(), s = Math.max((x2 - x1) / u.w, (y2 - y1) / u.h, 0.6);
    vb = { x: (x1 + x2) / 2 - u.w * s / 2, y: (y1 + y2) / 2 - u.h * s / 2, w: u.w * s, h: u.h * s };
    terapkanVb();
  };
  const titikSvg = e => { const pt = svg.createSVGPoint(); pt.x = e.clientX; pt.y = e.clientY; return pt.matrixTransform(svg.getScreenCTM().inverse()); };
  svg.addEventListener('wheel', e => {
    e.preventDefault(); vbManual = true;
    const p = titikSvg(e), f = e.deltaY > 0 ? 1.15 : 1 / 1.15;
    if ((vb.w * f) < 200 || (vb.w * f) > 30000) return;
    vb = { x: p.x - (p.x - vb.x) * f, y: p.y - (p.y - vb.y) * f, w: vb.w * f, h: vb.h * f }; terapkanVb();
  }, { passive: false });

  let geser = null;
  const mulaiGeser = (e, id, grup) => {
    e.stopPropagation(); if (e.button !== 0) return;
    e.preventDefault(); document.activeElement?.blur?.();
    const p = titikSvg(e); habisGeser = false;
    if (edit && pasang && !grup) { mulaiLine(id, p); return; }
    const ids = grup || ciut.has(id) ? [id, ...turunan(id)] : [id]; // titik yang diciutkan membawa isinya
    geser = { jenis: 'titik', id, grup, ids, awal: p, cx: e.clientX, cy: e.clientY, vb: { ...vb }, asal: Object.fromEntries(ids.map(i => [i, { ...pos[i] }])), pindah: false };
  };
  svg.addEventListener('mousedown', e => { if (e.button !== 0) return; habisGeser = false; geser = { jenis: 'peta', cx: e.clientX, cy: e.clientY, vb: { ...vb } }; svg.classList.add('geser-peta'); });
  let rafAntre = false;
  window.addEventListener('mousemove', e => {
    if (!geser) return;
    if (geser.jenis === 'line') { seretLine(e); return; }
    if (geser.jenis === 'peta') {
      habisGeser = habisGeser || Math.hypot(e.clientX - geser.cx, e.clientY - geser.cy) > 4;
      const s = vb.w / svg.clientWidth; vbManual = true;
      vb = { ...geser.vb, x: geser.vb.x - (e.clientX - geser.cx) * s, y: geser.vb.y - (e.clientY - geser.cy) * s }; terapkanVb(); return;
    }
    const p = titikSvg(e), dx = p.x - geser.awal.x, dy = p.y - geser.awal.y;
    if (!geser.pindah && Math.hypot(e.clientX - geser.cx, e.clientY - geser.cy) < 4) return;
    if (!edit) { geser = { jenis: 'peta', cx: geser.cx, cy: geser.cy, vb: geser.vb }; svg.classList.add('geser-peta'); return; } // titik terkunci: yang bergeser petanya
    geser.pindah = true; vbManual = true;
    geser.ids.forEach(i => { pos[i] = { x: geser.asal[i].x + dx, y: geser.asal[i].y + dy }; berubah.add(i); });
    if (!rafAntre) { rafAntre = true; requestAnimationFrame(() => { rafAntre = false; gambar(); }); }
  });
  window.addEventListener('mouseup', e => {
    if (!geser) return;
    const g = geser; geser = null; svg.classList.remove('geser-peta');
    if (g.jenis === 'line') selesaiLine(e, g);
    else if (g.jenis === 'titik' && !g.pindah) { // klik
      if (edit && !g.grup) klikTitik(g.id);
      else if (punyaAnak(g.id)) toggleCiut(g.id);
    } else if (g.jenis === 'titik') {
      const baru = Object.fromEntries(g.ids.map(i => [i, { ...pos[i] }]));
      simpanPosisi(baru, g.asal).then(ok => { if (ok) catat(`geser ${g.ids.length > 1 ? 'blok ' : ''}${namaT(byId[g.id])}`, () => simpanPosisi(g.asal, baru)); });
    } else if (g.jenis === 'peta' && tambah && !habisGeser && svg.contains(e.target)) taruhTitik(titikSvg(e));
    if (tertunda && data) { tertunda = false; tataLetak(); gambar(); }
  });
  const toggleCiut = id => { ciut.has(id) ? ciut.delete(id) : ciut.add(id); simpanCiut(); tataLetak(); gambar(); };

  const klikTitik = id => tambah ? taruhCabang(id) : pilihTitik(id);

  // ---------- simpan ke server ----------
  let waktuKabar = null;
  const kabar = (teks, jenis = 'ok') => {
    const k = document.getElementById('kabar'); if (!k) return;
    k.textContent = teks; k.className = 'pesan ' + jenis; k.hidden = false;
    clearTimeout(waktuKabar); waktuKabar = setTimeout(() => { k.hidden = true; }, jenis === 'ok' ? 3500 : 8000);
  };
  const kirim = async (url, method, isi) => {
    let r, j = null;
    try { r = await fetch(url, { method, headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF, Accept: 'application/json' }, body: JSON.stringify(isi) }); }
    catch { throw new Error('Tidak tersambung ke server. Perubahan belum tersimpan.'); }
    try { j = await r.json(); } catch { /* bukan JSON */ }
    if (!r.ok || r.redirected || !j) throw new Error([401, 419].includes(r.status) || r.redirected ? 'Sesi habis atau akses berubah. Muat ulang halaman, lalu coba lagi.'
      : (j?.errors ? Object.values(j.errors)[0][0] : j?.message) || 'Gagal menyimpan. Coba lagi.');
    versi++; // jawaban data yang diminta sebelum simpan ini sudah basi
    return j;
  };
  const pakaiPosisi = p => { for (const i in p) { pos[i] = { ...p[i] }; berubah.add(+i); } gambar(); };
  // simpan posisi baru; bila gagal, titik kembali ke posisi lama
  const simpanPosisi = async (baru, lama) => {
    pakaiPosisi(baru);
    try {
      await kirim(URL_POSISI, 'POST', { posisi: Object.fromEntries(Object.entries(baru).map(([i, p]) => [i, { x: Math.round(p.x * 10) / 10, y: Math.round(p.y * 10) / 10 }])) });
      for (const i in baru) if (byId[i]) { byId[i].x = baru[i].x; byId[i].y = baru[i].y; }
      return true;
    } catch (err) { pakaiPosisi(lama); kabar(err.message, 'gagal'); return false; }
  };

@if ($bolehKelola)
  // ---------- urungkan ----------
  const tombolUrung = document.getElementById('tombol-urung');
  const segarUrung = () => { const u = tumpuk[tumpuk.length - 1]; tombolUrung.disabled = !u || sibuk; tombolUrung.title = u ? `Urungkan: ${u.label} (Ctrl+Z)` : 'Belum ada yang bisa diurungkan'; };
  const catat = (label, balik) => { tumpuk.push({ label, balik }); if (tumpuk.length > 30) tumpuk.shift(); segarUrung(); };
  const urungkan = async () => {
    const u = tumpuk[tumpuk.length - 1]; if (!u || sibuk || geser) return;
    sibuk = true; segarUrung();
    const ok = await u.balik();
    sibuk = false; if (ok) { tumpuk.splice(tumpuk.indexOf(u), 1); kabar(`Diurungkan: ${u.label}.`); }
    segarUrung();
  };
  tombolUrung.addEventListener('click', urungkan);

  // ---------- line (induk → cabang) ----------
  const bolehInduk = (i, t) => INDUK_BOLEH[t.jenis].includes(i.jenis);
  /** Arah line antara dua titik yang diseret: {induk, cabang} atau {alasan}. Jenis menentukan arah; sesama ODC/ODP: dari = induk. */
  const arahLine = (a, b) => {
    if (!bolehInduk(a, b)) { if (!bolehInduk(b, a)) return { alasan: `${namaT(a)} dan ${namaT(b)} tidak bisa dihubungkan langsung.` }; [a, b] = [b, a]; }
    if (b.induk_id === a.id) return { alasan: `${namaT(b)} sudah terhubung ke ${namaT(a)}.` };
    if (turunan(b.id).includes(a.id)) return { alasan: `${namaT(a)} ada di bawah ${namaT(b)}, jadi tidak bisa menjadi induknya.` };
    return { induk: a, cabang: b };
  };
  const simpanInduk = async (id, induk) => {
    try { const j = await kirim(`${URL_TITIK}/${id}/induk`, 'PUT', { induk_id: induk }); kabar(j.pesan); }
    catch (err) { kabar(err.message, 'gagal'); return false; }
    await muat();
    if (pilihan === id && !kotor) formTitik(id);
    else if (pilihan === id) { const s = panel.querySelector('[name=induk_id]'); if (s) s.value = induk ?? ''; } // isian lain yang belum disimpan tetap ada
    return true;
  };
  const gantiInduk = async (t, induk, label) => {
    const lama = t.induk_asli; sibuk = true; segarUrung();
    const ok = await simpanInduk(t.id, induk); sibuk = false; segarUrung();
    if (ok) catat(label, () => simpanInduk(t.id, lama));
  };
  const mulaiLine = (id, p) => {
    const a = byId[id];
    geser = { jenis: 'line', id, pindah: false, tujuan: null, garis: el('path', { class: 'line-baru', d: '' }, svg), awal: p };
    svg.querySelectorAll('.simpul').forEach(g => { const t = byId[g.dataset.titik]; if (t.id !== id && arahLine(a, t).alasan) g.classList.add('tak-bisa'); });
  };
  const titikDiBawah = e => { const g = document.elementFromPoint(e.clientX, e.clientY)?.closest?.('.simpul'); return g ? byId[g.dataset.titik] : null; };
  const seretLine = e => {
    const p = titikSvg(e), a = pos[geser.id];
    if (!geser.pindah && Math.hypot(p.x - geser.awal.x, p.y - geser.awal.y) < 5) return;
    geser.pindah = true;
    geser.garis.setAttribute('d', `M${a.x},${a.y} L${p.x},${p.y}`);
    const t = titikDiBawah(e), sah = t && t.id !== geser.id && !arahLine(byId[geser.id], t).alasan;
    svg.querySelectorAll('.simpul.tujuan').forEach(g => g.classList.remove('tujuan'));
    if (sah) svg.querySelector(`.simpul[data-titik="${t.id}"]`).classList.add('tujuan');
  };
  const selesaiLine = (e, g) => {
    gambar(); // buang garis sementara & peredupan
    if (!g.pindah) return pilihTitik(g.id);
    const t = titikDiBawah(e); if (!t || t.id === g.id) return;
    if (sibuk) return;
    const h = arahLine(byId[g.id], t);
    if (h.alasan) return kabar(h.alasan, 'warn');
    const lama = byId[h.cabang.induk_id], pel = h.cabang.pantau;
    if (h.cabang.induk_asli && !confirm(`${namaT(h.cabang)} sekarang terhubung ke ${lama ? namaT(lama) : 'induk yang nonaktif'}.\nPindahkan ke ${namaT(h.induk)}?${pel ? `\n\n${pel} pelanggan dipantau di bawahnya ikut pindah jalur.` : ''}`)) return;
    gantiInduk(h.cabang, h.induk.id, `line ${namaT(h.induk)} → ${namaT(h.cabang)}`);
  };

  // ---------- panel mode edit ----------
  const bolehTinggalkan = () => !kotor || confirm('Perubahan di form belum disimpan. Buang perubahan itu?');
  const panelAwal = () => {
    pilihan = null; calon = null; kotor = false;
    panel.innerHTML = tambah ? '<h3>Tambah titik</h3><div class="petunjuk"><b>Klik titik yang ada</b> untuk membuat cabang di bawahnya, mis. klik ODC untuk ODP baru.<br><br><b>Klik tempat kosong</b> untuk menaruh titik di situ. Di dalam kotak ODC, induknya langsung ODC itu.</div>'
      : '<h3>Mode edit</h3><div class="petunjuk">Klik titik untuk mengubah datanya, atau klik line untuk melepasnya. Geser titik atau judul kotak untuk mengatur tata letak.</div>';
  };
  const keFormBilaSempit = () => { if (innerWidth <= 1100) panel.scrollIntoView({ block: 'nearest', behavior: 'smooth' }); };
  const pilihTitik = id => { if (pilihan === id || !bolehTinggalkan()) return; formTitik(id); gambar(); keFormBilaSempit(); };
  const pilihKabel = id => {
    if (sibuk || !bolehTinggalkan()) return;
    const t = byId[id], i = byId[t.induk_id]; if (!i) return;
    pilihan = null; calon = null; kotor = false; gambar();
    panel.innerHTML = `<h3>Line</h3><div class="sub">${esc(namaT(i))} → ${esc(namaT(t))}</div>` + baris('Pelanggan di hilir', `${t.pantau - t.offline}/${t.pantau} online`) +
      '<div class="petunjuk">Untuk memindah, nyalakan Pasang line lalu seret dari induk yang baru.</div><div style="margin-top:12px"><button type="button" class="tombol bahaya"><i class="bx bx-unlink"></i> Lepas line</button></div>';
    panel.querySelector('button').addEventListener('click', async ev => { ev.currentTarget.disabled = true; await gantiInduk(byId[id], null, `lepas line ${namaT(i)} → ${namaT(t)}`); panelAwal(); });
    keFormBilaSempit();
  };
  const ISIAN = ['nama', 'induk_id', 'ip', 'kapasitas', 'lat', 'lng', 'alamat', 'keterangan'];
  const dataTitik = t => ({ jenis: t.jenis, nama: t.nama, induk_id: t.induk_asli, ip: t.ip, kapasitas: t.kapasitas, lat: t.lat, lng: t.lng, alamat: t.alamat, keterangan: t.keterangan, aktif: 1 });
  const simpanTitik = async (id, isi) => {
    try { const j = await kirim(`${URL_TITIK}/${id}`, 'PUT', isi); kabar(j.pesan); } catch (err) { kabar(err.message, 'gagal'); return false; }
    if (pilihan === id) kotor = false;
    await muat();
    if (pilihan === id) formTitik(id);
    return true;
  };
  /** Form dari template + pilihan induk sesuai jenis. tanpa = id yang tidak boleh jadi induk (titik itu sendiri & turunannya). */
  const formKosong = () => { const f = document.getElementById('tpl-form-titik').content.firstElementChild.cloneNode(true); return [f, n => f.querySelector(`[data-isi="${n}"]`), n => f.querySelector(`[data-aksi="${n}"]`)]; };
  const aturJenis = (f, jenis, induk, tanpa = new Set()) => {
    f.querySelector('[data-khusus=induk]').hidden = jenis === 'olt'; f.querySelector('[data-khusus=olt]').hidden = jenis !== 'olt'; f.querySelector('[data-khusus=odp]').hidden = jenis !== 'odp';
    const pil = f.elements.induk_id; pil.replaceChildren(new Option('— tanpa induk —', ''));
    if (induk && !byId[induk]) pil.add(new Option('(induk nonaktif, tidak tampil di peta)', induk));
    data.titik.filter(i => bolehInduk(i, { jenis }) && !tanpa.has(i.id)).sort((a, b) => (URUT_JENIS[a.jenis] - URUT_JENIS[b.jenis]) || a.nama.localeCompare(b.nama, 'id', { numeric: true })).forEach(i => pil.add(new Option(namaT(i), i.id)));
    pil.value = induk ?? ''; if (pil.selectedIndex < 0) pil.value = '';
  };
  const sembunyi = (e, ya) => { e.style.display = ya ? 'none' : ''; };
  const bacaForm = f => Object.fromEntries(ISIAN.map(n => { const v = f.elements[n].value.trim(); return [n, v === '' ? null : ['lat', 'lng'].includes(n) ? v.replace(',', '.') : v]; }));
  const pasangForm = (f, simpan) => {
    f.addEventListener('input', () => { kotor = true; });
    f.addEventListener('submit', async e => {
      e.preventDefault(); if (sibuk) return;
      const b = f.querySelector('.utama'); b.disabled = sibuk = true;
      try { await simpan(bacaForm(f)); } finally { sibuk = false; b.disabled = false; segarUrung(); }
    });
    f.querySelector('[data-aksi=tutup]').addEventListener('click', () => { if (bolehTinggalkan()) { panelAwal(); gambar(); } });
    panel.replaceChildren(f); panel.scrollTop = 0; nmsFormatKeterangan(f.querySelector('.ket-titik'));
    f.querySelector('.alat-format').addEventListener('click', () => { kotor = true; });
  };
  const formTitik = id => {
    const t = byId[id]; if (!t) return panelAwal();
    pilihan = id; calon = null; kotor = false;
    const [f, isi, aksi] = formKosong(), lama = dataTitik(t);
    isi('judul').textContent = namaT(t); isi('status').textContent = t.status_label;
    isi('kelola').href = `${URL_TITIK}?ubah=${id}`;
    f.querySelector('[data-khusus=jenis]').hidden = true; f.elements.jenis.value = t.jenis;
    aturJenis(f, t.jenis, t.induk_asli, new Set([id, ...turunan(id)]));
    ISIAN.filter(n => n !== 'induk_id').forEach(n => { f.elements[n].value = lama[n] ?? ''; });
    const c = aksi('ciut'), labelCiut = () => { c.textContent = ciut.has(id) ? 'Buka cabang' : 'Ciutkan cabang'; };
    sembunyi(c, !punyaAnak(id)); labelCiut();
    c.addEventListener('click', () => { toggleCiut(id); labelCiut(); });
    aksi('cabang').addEventListener('click', () => taruhCabang(id));
    if (t.jenis === 'odp') blokPelanggan(f, isi, id);
    pasangForm(f, async isian => { if (await simpanTitik(id, { ...lama, ...isian })) catat(`ubah ${lama.jenis.toUpperCase()} ${lama.nama}`, () => simpanTitik(id, lama)); });
  };

  // ---------- pelanggan ODP (pasang / lepas langsung dari panel) ----------
  let segarPel = null; // menggambar ulang blok pelanggan di panel yang sedang terbuka
  const bulatPel = w => `<span class="bulat" style="background:${w}"></span>`;
  /** Pasang username ke ODP tujuan (null = lepas). Dipakai juga untuk mengurungkan. */
  const setPelanggan = async (u, tujuan) => {
    try {
      const j = await kirim(`${URL_TITIK}/pelanggan${tujuan ? '' : '/lepas'}`, 'POST', tujuan ? { username: [u], titik_id: tujuan } : { username: [u] });
      kabar(j.pesan, j.lebih ? 'warn' : 'ok');
    } catch (err) { kabar(err.message, 'gagal'); return false; }
    await muat(); segarPel?.();
    return true;
  };
  const gantiPelanggan = async (u, nama, tujuan, lama) => {
    if (sibuk) return false;
    sibuk = true; segarUrung();
    const ok = await setPelanggan(u, tujuan); sibuk = false;
    if (ok) catat(tujuan ? `pasang ${nama} ke ${byId[tujuan]?.nama ?? 'ODP'}` : `lepas ${nama}`, () => setPelanggan(u, lama)); else segarUrung();
    return ok;
  };
  const blokPelanggan = (f, isi, id) => {
    const blok = f.querySelector('[data-khusus=pelanggan]'), cari = blok.querySelector('input'); blok.hidden = false;
    let hasil = null, minta = 0, jeda = null;
    blok.addEventListener('input', e => e.stopPropagation()); // bukan isian form titik
    cari.addEventListener('keydown', e => { if (e.key === 'Enter') e.preventDefault(); });
    const gambarBlok = () => {
      const t = byId[id]; if (!t) return;
      const isiOdp = pelPer[id] || [], punya = new Set(isiOdp.map(c => c.u));
      isi('jumlah-pel').textContent = `Pelanggan terpasang: ${isiOdp.length}${t.kapasitas ? ` / ${t.kapasitas} port` : ''}`;
      isi('terpasang').innerHTML = isiOdp.map(c => `<div class="brs">${bulatPel(WARNA[c.status] || '#475569')}<span>${esc(c.nama || c.u)}<small>${esc([c.kode, c.nama ? c.u : ''].filter(Boolean).join(' · '))}</small></span><button type="button" class="tombol kecil" data-lepas="${esc(c.u)}" aria-label="Lepas ${esc(c.nama || c.u)}">Lepas</button></div>`).join('') || '<div class="redup">Belum ada pelanggan di ODP ini.</div>';
      if (!hasil) { isi('hasil-pel').innerHTML = ''; return; }
      if (hasil.galat) { isi('hasil-pel').innerHTML = `<div class="ket-cari" style="color:#fca5a5">${esc(hasil.galat)}</div>`; return; }
      const sisa = hasil.pelanggan.filter(c => !punya.has(c.u));
      isi('hasil-pel').innerHTML = '<div class="daftar-pel-odp">' + sisa.map(c => `<div class="brs">${bulatPel(c.online == null ? '#475569' : c.online ? WARNA.online : WARNA.offline)}<span>${esc(c.nama || c.u)}<small>${esc([c.kode, c.nama ? c.u : ''].filter(Boolean).join(' · '))}${c.odp ? ` · <b style="color:#fde68a">di ${esc(c.odp)}</b>` : ''}</small></span><button type="button" class="tombol kecil utama" data-pasang="${esc(c.u)}" aria-label="Pasang ${esc(c.nama || c.u)}">${c.titik_id ? 'Pindah' : 'Pasang'}</button></div>`).join('') + '</div>' +
        `<div class="ket-cari">${!sisa.length ? 'Tidak ada pelanggan lain yang cocok.' : hasil.jumlah > hasil.pelanggan.length ? `Tampil ${hasil.pelanggan.length} dari ${hasil.jumlah}. Ketik nama untuk mempersempit.` : ''}${hasil.billing_gagal ? ' Billing tidak terbaca: hanya pelanggan yang pernah terlihat di router.' : ''}</div>`;
    };
    const ambil = async () => {
      const n = ++minta; let h;
      try { const r = await fetch(`${URL_TITIK}/pelanggan?cari=${encodeURIComponent(cari.value.trim())}`, { headers: { Accept: 'application/json' } }); if (!r.ok || r.redirected) throw 0; h = await r.json(); }
      catch { h = { galat: 'Daftar pelanggan gagal dimuat. Coba ketik lagi.' }; }
      if (n === minta) { hasil = h; gambarBlok(); } // jawaban pencarian lama diabaikan
    };
    cari.addEventListener('focus', () => { if (!hasil) ambil(); });
    cari.addEventListener('input', () => { clearTimeout(jeda); jeda = setTimeout(ambil, 300); });
    blok.addEventListener('click', async e => {
      const b = e.target.closest('button'); if (!b || sibuk) return;
      const u = b.dataset.pasang ?? b.dataset.lepas, c = (b.dataset.pasang ? hasil.pelanggan : pelPer[id] || []).find(x => x.u === u); if (!c) return;
      const nama = c.nama || u;
      if (b.dataset.pasang && c.titik_id && !confirm(`${nama} sekarang di ${c.odp}.\nPindahkan ke ${byId[id].nama}?`)) return;
      b.disabled = true;
      if (!await gantiPelanggan(u, nama, b.dataset.pasang ? id : null, b.dataset.pasang ? c.titik_id : id)) b.disabled = false;
    });
    // setelah pasang / lepas / urungkan: daftar terpasang langsung, hasil cari (ODP asal) diambil ulang
    segarPel = () => { if (!blok.isConnected) return; gambarBlok(); if (hasil) ambil(); };
    gambarBlok();
  };

  // ---------- tambah titik ----------
  const JENIS_CABANG = { olt: 'pon', pon: 'odc', odc: 'odp', odp: 'odp' };
  let jenisAkhir = 'odp', namaAkhir = {};
  /** Usul nama: lanjutkan nomor dari saudara terakhir / titik yang baru ditambah (ODP-KRJ-01 → ODP-KRJ-02). Kosong bila tidak ada pola. */
  const usulNama = (jenis, induk) => {
    const saudara = (anak[induk] || []).filter(t => induk && t.jenis === jenis).map(t => t.nama), acuan = saudara[saudara.length - 1] || namaAkhir[jenis];
    const m = acuan?.match(/^(.*?)(\d+)$/); if (!m) return '';
    const pakai = new Set(data.titik.filter(t => t.jenis === jenis).map(t => t.nama.toLowerCase()));
    for (let n = +m[2] + 1; n < +m[2] + 1000; n++) { const u = m[1] + String(n).padStart(m[2].length, '0'); if (!pakai.has(u.toLowerCase())) return u; }
    return '';
  };
  const taruhCabang = id => {
    if (sibuk || !bolehTinggalkan()) return;
    if (ciut.has(id)) toggleCiut(id);
    const p = byId[id], a = anak[id] || [];
    // induk belum pernah digeser: biarkan tata letak otomatis; kalau sudah, taruh di kanan induk / di bawah cabang terakhir
    const akhir = a.reduce((m, t) => !m || pos[t.id].y > pos[m.id].y ? t : m, null);
    const tempat = p.x == null ? {} : akhir ? { x: pos[akhir.id].x, y: pos[akhir.id].y + tinggiBaris(akhir) } : { x: pos[id].x + KOLOM, y: pos[id].y };
    formBaru(JENIS_CABANG[p.jenis], id, tempat);
  };
  const taruhTitik = p => {
    if (sibuk || !bolehTinggalkan()) return;
    // di dalam kotak blok: induk = kotak terdalam yang memuat titik klik
    const k = kotakTampil.filter(k => p.x >= k.x1 && p.x <= k.x2 && p.y >= k.y1 && p.y <= k.y2).sort((a, b) => b.dalam - a.dalam)[0];
    formBaru(k ? JENIS_CABANG[k.t.jenis] : data.titik.length ? jenisAkhir : 'olt', k ? k.t.id : null, { x: p.x, y: p.y });
  };
  const formBaru = (jenis, induk, tempat) => {
    pilihan = null; kotor = false; calon = { ...tempat };
    const [f, isi, aksi] = formKosong(), pil = f.elements.jenis, nama = f.elements.nama;
    isi('judul').textContent = 'Titik baru'; isi('status').textContent = 'Lokasi, alamat, dan keterangan bisa diisi nanti.';
    f.querySelector('[data-khusus=kelola]').hidden = true; sembunyi(aksi('ciut'), true); sembunyi(aksi('cabang'), true); aksi('tutup').textContent = 'Batal';
    pil.value = jenis; aturJenis(f, jenis, induk);
    let usul = nama.value = usulNama(jenis, induk);
    // jenis / induk diganti: sesuaikan pilihan induk dan usul nama, selama nama belum diketik sendiri
    const sesuaikan = () => { if (nama.value === usul) usul = nama.value = usulNama(pil.value, +f.elements.induk_id.value || null); };
    pil.addEventListener('change', () => { aturJenis(f, pil.value, byId[+f.elements.induk_id.value]?.id ?? induk); sesuaikan(); });
    f.elements.induk_id.addEventListener('change', sesuaikan);
    pasangForm(f, async isian => {
      const jenis = pil.value, bulat = v => Math.round(v * 10) / 10, xy = calon?.x != null ? { x: bulat(calon.x), y: bulat(calon.y) } : {};
      let j;
      try { j = await kirim(URL_TITIK, 'POST', { ...isian, induk_id: jenis === 'olt' ? null : isian.induk_id, jenis, aktif: 1, ...xy }); } catch (err) { return kabar(err.message, 'gagal'); }
      jenisAkhir = jenis; namaAkhir[jenis] = isian.nama; kabar(j.pesan);
      catat(`tambah ${jenis.toUpperCase()} ${isian.nama}`, () => hapusBaru(j.id));
      kotor = false; calon = null;
      await muat();
      if (tambah) { panelAwal(); gambar(); } else { formTitik(j.id); gambar(); } // Tambah titik tetap menyala: langsung klik tempat berikutnya
    });
    gambar(); keFormBilaSempit(); nama.focus({ preventScroll: true }); nama.select();
  };
  const hapusBaru = async id => {
    try { await kirim(`${URL_TITIK}/${id}`, 'DELETE', {}); } catch (err) { kabar(err.message, 'gagal'); return false; }
    delete pos[id]; berubah.delete(id);
    if (pilihan === id) panelAwal();
    await muat();
    return true;
  };

  // ---------- nyala / mati ----------
  const terapkanEdit = () => {
    const te = document.getElementById('tombol-edit'), tl = document.getElementById('tombol-line'), tt = document.getElementById('tombol-tambah');
    tt.classList.toggle('nyala', tambah); tt.setAttribute('aria-pressed', tambah);
    te.classList.toggle('nyala', edit); te.setAttribute('aria-pressed', edit); te.querySelector('span').textContent = edit ? 'Selesai edit' : 'Mode edit';
    tl.classList.toggle('nyala', pasang); tl.setAttribute('aria-pressed', pasang);
    document.getElementById('bilah-edit').hidden = !edit;
    document.getElementById('bantuan-edit').textContent = tambah ? 'Klik titik = cabang baru di bawahnya · klik tempat kosong = titik baru di situ. Esc = selesai.'
      : pasang ? 'Seret dari induk ke cabang, mis. ODC → ODP. Titik yang tidak bisa dihubungkan diredupkan. Esc = selesai.'
      : 'Klik titik = ubah data · geser titik atau judul kotak = pindah · klik line = lepas · Ctrl+Z = urungkan';
    svg.classList.toggle('edit', edit); svg.classList.toggle('pasang', pasang); svg.classList.toggle('tambah', tambah);
    terapkanMode(); if (data) gambar();
  };
  // Pasang line dan Tambah titik bergantian; form yang belum disimpan ditanyakan dulu
  const aturAlat = (alat, nyala) => {
    if ((nyala || tambah) && !bolehTinggalkan()) return;
    if (nyala || tambah) { pasang = tambah = false; if (alat === 'tambah') tambah = nyala; panelAwal(); }
    if (alat === 'pasang') pasang = nyala;
    terapkanEdit();
  };
  document.getElementById('tombol-edit').addEventListener('click', () => {
    if (edit && !bolehTinggalkan()) return;
    edit = !edit; pasang = tambah = false; pilihan = null; calon = null; kotor = false; tunjuk = null;
    if (edit) panelAwal(); else tampilkan(null);
    terapkanEdit();
  });
  document.getElementById('tombol-line').addEventListener('click', () => aturAlat('pasang', !pasang));
  document.getElementById('tombol-tambah').addEventListener('click', () => aturAlat('tambah', !tambah));
  document.addEventListener('keydown', e => {
    if (!edit) return;
    if (e.key === 'Escape') {
      if (geser?.jenis === 'line') { geser = null; gambar(); } else if (tambah) aturAlat('tambah', false); else if (pasang) aturAlat('pasang', false);
    } else if ((e.ctrlKey || e.metaKey) && !e.shiftKey && e.key.toLowerCase() === 'z' && !e.target.closest?.('input, textarea, select')) { e.preventDefault(); urungkan(); }
  });
  window.addEventListener('beforeunload', e => { if (kotor) e.preventDefault(); });
  segarUrung();
@endif

  // ---------- tombol ----------
  const terapkanMode = () => {
    document.getElementById('wadah-peta').classList.toggle('sederhana', sederhana && !edit); // mode edit selalu butuh panel
    document.querySelector('#tombol-mode span').textContent = sederhana ? 'Tampilan: Sederhana' : 'Tampilan: Detail';
    popup.style.display = 'none';
  };
  document.getElementById('tombol-mode').addEventListener('click', () => {
    sederhana = !sederhana; localStorage.setItem('nms-peta-pel-mode', sederhana ? 'sederhana' : 'detail');
    terapkanMode(); vbManual = false; if (data) { tataLetak(); gambar(); tampilkan(null); }
  });
  document.getElementById('tombol-pas').addEventListener('click', () => { vbManual = false; pas(); });
  document.getElementById('ciut-semua').addEventListener('click', () => { ciut = new Set(data.titik.filter(t => t.jenis === 'odc' && punyaAnak(t.id)).map(t => t.id)); simpanCiut(); vbManual = false; tataLetak(); gambar(); });
  document.getElementById('buka-semua').addEventListener('click', () => { ciut = new Set(); simpanCiut(); vbManual = false; tataLetak(); gambar(); });

  // ---------- ringkasan & banner ----------
  const kartu = (lbl, nilai, warna) => `<div class="kartu"><div class="lbl">${lbl}</div><div class="nilai" style="${warna ? 'color:' + warna : ''}">${nilai}</div></div>`;
  const ringkasan = () => {
    const r = data.ringkas;
    document.getElementById('statbar').innerHTML = kartu('Pelanggan dipantau', r.pelanggan) + kartu('Online', r.online, '#22c55e') +
      kartu('Offline', r.offline, r.offline ? '#ef4444' : '') + kartu('ODP down', r.odp_down, r.odp_down ? '#ef4444' : '') +
      kartu('Jalur down (ODC/PON/OLT)', r.jalur_down, r.jalur_down ? '#ef4444' : '') + kartu('Tidak dipantau / ?', `${r.abaikan} <small>/ ${r.tak_tahu}</small>`);
    const down = data.titik.filter(t => t.status === 'down');
    document.getElementById('banner').innerHTML = down.map(t =>
      `<div class="pesan gagal"><b>${esc(t.label_jenis)} ${esc(t.nama)}</b> down — ${esc(t.gangguan ? t.gangguan.keterangan : t.status_label)} · <a data-fokus="${t.id}">tunjukkan di peta</a>${t.maps ? ` · <a href="${esc(t.maps)}" target="_blank" rel="noopener">lokasi</a>` : ''}</div>`).join('');
    document.querySelectorAll('[data-fokus]').forEach(a => a.addEventListener('click', () => fokus(+a.dataset.fokus)));
    document.getElementById('info').textContent = `${data.titik.length} titik · ${data.pelanggan.length} pelanggan terpasang` +
      (data.waktu ? ` · putaran ${new Date(data.waktu).toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' })}` : '') + ' · diperbarui tiap menit';
  };
  const fokus = id => {
    let ubah = false; for (let t = byId[byId[id]?.induk_id]; t; t = byId[t.induk_id]) if (ciut.delete(t.id)) ubah = true;
    if (ubah) { simpanCiut(); tataLetak(); gambar(); }
    const p = pos[id], u = ukuran(); vbManual = true; vb = { x: p.x - u.w * .6, y: p.y - u.h * .6, w: u.w * 1.2, h: u.h * 1.2 }; terapkanVb();
    tampilkan({ titik: byId[id] });
  };

  const muat = (v = versi) => fetch(URL_DATA, { headers: { Accept: 'application/json' } }).then(r => r.json()).then(d => {
    if (v !== versi) return muat(); // ada simpan di tengah jalan: ambil ulang
    data = d; susun();
    if (!data.titik.length) {
      document.getElementById('info').textContent = 'Belum ada titik.';
      pos = {}; svg.innerHTML = ''; pas(); // viewBox tetap ada supaya titik pertama bisa ditaruh
      if (!edit) panel.innerHTML = `<h3>Belum ada titik</h3><div class="petunjuk">Tambahkan OLT, PON, ODC, dan ODP lewat Mode edit → Tambah titik, lalu klik ODP untuk memasang pelanggan.</div>`;
      return;
    }
    if (!geser) { tataLetak(); gambar(); } else tertunda = true;
    ringkasan();
    if (tunjuk && tunjuk.titik && byId[tunjuk.titik.id]) tampilkan({ titik: byId[tunjuk.titik.id] }); else if (!tunjuk) tampilkan(null);
  }).catch(() => { document.getElementById('info').textContent = 'Gagal memuat data peta.'; });

  terapkanMode(); muat(); setInterval(() => { if (!document.hidden) muat(); }, 60000);
  window.addEventListener('resize', () => { if (data && !vbManual) pas(); });
})();
</script>
@endpush
