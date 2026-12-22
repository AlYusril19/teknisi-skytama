@extends('nms.layout')
@section('judul', 'Peta pelanggan')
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
  .simpul { cursor: {{ $bolehKelola ? 'grab' : 'pointer' }}; }
  .simpul text { pointer-events: none; }
  .simpul .nama { font-weight: 600; font-size: 12px; fill: #e8eef8; }
  .simpul .kecil { fill: #8391a7; font-size: 10.5px; font-family: var(--mono); }
  .simpul .nama-bawah { fill: #d6deeb; font-size: 11px; paint-order: stroke; stroke: #0a0f1a; stroke-width: 3px; }
  .simpul:hover .kartu-node { filter: drop-shadow(0 0 8px rgba(56,189,248,.45)); }
  .pel { cursor: pointer; }
  .pel:hover { stroke: #fff; stroke-width: 1.5; }
  .ruang-judul { fill: #7dd3fc; font-size: 12px; font-weight: 600; cursor: {{ $bolehKelola ? 'grab' : 'pointer' }}; }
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
    @if ($bolehKelola)<a href="{{ route('nms.titik') }}" class="tombol"><i class="bx bx-git-branch"></i> Kelola ODP</a>@endif
  </div>
</div>
<div id="banner"></div>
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
  @if ($bolehKelola)<span>Geser titik untuk mengatur tata letak (tersimpan otomatis); geser judul kotak PON/OLT untuk memindah satu grup</span>@endif
  <span>Klik titik yang bercabang / judul kotak = ciutkan / buka · klik pelanggan = detail PPPoE · scroll = zoom, geser area kosong = pindah</span>
</div>
@endsection

@push('skrip')
<script>
(() => {
  const URL_DATA = @json(route('nms.peta-pelanggan.data'));
  const URL_POSISI = @json($bolehKelola ? route('nms.titik.posisi') : null);
  const URL_PPPOE = @json(url('/nms/pppoe')) + '/';
  const BOLEH = @json($bolehKelola);
  const CSRF = document.querySelector('meta[name=csrf-token]').content;
  const svg = document.getElementById('peta');
  const panel = document.getElementById('panel');
  const popup = document.getElementById('popup');
  const NS = 'http://www.w3.org/2000/svg';
  const WARNA = { up: '#22c55e', sebagian: '#f59e0b', down: '#ef4444', terdampak: '#fb923c', kosong: '#64748b', unknown: '#64748b',
    online: '#22c55e', offline: '#ef4444', tak_tahu: '#475569', abaikan: '#1f2937' };
  const LABEL_PEL = { online: 'Online', offline: 'Offline', tak_tahu: 'Tidak diketahui (router PPPoE tidak terbaca)', abaikan: 'Tidak dipantau (isolir / nonaktif / belum online)' };
  const WARNA_JENIS = { olt: '#c084fc', pon: '#60a5fa', odc: '#2dd4bf', odp: '#facc15' };
  const URUT_JENIS = { olt: 0, pon: 1, odc: 2, odp: 3 };
  const KOLOM = 250, KARTU_W = 168, KARTU_H = 46, PER_BARIS = 10, JARAK_PEL = 13;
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
      const kotakGrup = t.jenis === 'olt' || t.jenis === 'pon'; // ruang untuk judul & tepi kotak grup
      if (kotakGrup) yy += 22;
      c.forEach(a => tempat(a, x + lebarKolom(t), new Set([...jejak, a.id])));
      if (kotakGrup) yy += 26;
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

    // kotak grup per OLT & PON (anggota = titik itu + turunan yang tampak)
    const kotakGrup = [];
    tampak.filter(t => (t.jenis === 'olt' || t.jenis === 'pon') && !ciut.has(t.id) && punyaAnak(t.id)).forEach(t => {
      const ids = [t.id, ...turunan(t.id).filter(i => tampakSet.has(i))];
      let x1 = Infinity, y1 = Infinity, x2 = -Infinity, y2 = -Infinity;
      ids.forEach(i => { const p = pos[i], b = byId[i]; const n = b.jenis === 'odp' && !sederhana ? Math.min(PER_BARIS, (pelPer[i] || []).length) : 0;
        x1 = Math.min(x1, p.x - (sederhana ? 20 : KARTU_W / 2)); x2 = Math.max(x2, p.x + (sederhana ? 20 : KARTU_W / 2) + (n ? 10 + n * JARAK_PEL : 0));
        const r = b.jenis === 'odp' && !sederhana ? Math.ceil((pelPer[i] || []).length / PER_BARIS) : 0;
        y1 = Math.min(y1, p.y - (sederhana ? 20 : KARTU_H / 2)); y2 = Math.max(y2, p.y + Math.max(sederhana ? 30 : KARTU_H / 2, r * JARAK_PEL - KARTU_H / 2 + 6)); });
      const pad = t.jenis === 'olt' ? 26 : 14;
      kotakGrup.push({ t, x1: x1 - pad, y1: y1 - pad - 16, x2: x2 + pad, y2: y2 + pad });
    });
    kotakGrup.sort((a, b) => URUT_JENIS[a.t.jenis] - URUT_JENIS[b.t.jenis]).forEach(k => {
      const w = WARNA[k.t.status] || '#64748b';
      el('rect', { x: k.x1, y: k.y1, width: k.x2 - k.x1, height: k.y2 - k.y1, rx: 12, fill: k.t.jenis === 'olt' ? 'rgba(192,132,252,.03)' : 'rgba(96,165,250,.035)',
        stroke: k.t.status === 'down' ? w : (k.t.jenis === 'olt' ? '#4c3a6b' : '#1e3a5f'), 'stroke-width': k.t.status === 'down' ? 2 : 1.2, 'stroke-dasharray': '6 5' }, kotak);
      const jdl = el('text', { x: k.x1 + 12, y: k.y1 + 16, class: 'ruang-judul' }, kotak);
      jdl.textContent = `${k.t.label_jenis} ${k.t.nama} · ${k.t.pantau - k.t.offline}/${k.t.pantau} online`;
      jdl.addEventListener('mouseenter', () => tampilkan({ titik: k.t }));
      jdl.addEventListener('mousedown', e => mulaiGeser(e, k.t.id, true));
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
    });

    // titik
    tampak.forEach(t => {
      const p = pos[t.id], w = WARNA[t.status] || '#64748b';
      const g = el('g', { class: 'simpul', transform: `translate(${p.x},${p.y})` }, simpul);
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
          d.addEventListener('click', e => { e.stopPropagation(); if (c.pppoe_id) location.href = URL_PPPOE + c.pppoe_id; });
        });
      }
      g.addEventListener('mouseenter', () => tampilkan({ titik: t }));
      g.addEventListener('mousedown', e => mulaiGeser(e, t.id, false));
    });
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
    const p = titikSvg(e);
    const ids = grup ? [id, ...turunan(id)] : [id];
    geser = { jenis: 'titik', id, grup, ids, awal: p, asal: Object.fromEntries(ids.map(i => [i, { ...pos[i] }])), pindah: false };
  };
  svg.addEventListener('mousedown', e => { if (e.button !== 0) return; geser = { jenis: 'peta', cx: e.clientX, cy: e.clientY, vb: { ...vb } }; svg.classList.add('geser-peta'); });
  let rafAntre = false;
  window.addEventListener('mousemove', e => {
    if (!geser) return;
    if (geser.jenis === 'peta') {
      const s = vb.w / svg.clientWidth; vbManual = true;
      vb = { ...geser.vb, x: geser.vb.x - (e.clientX - geser.cx) * s, y: geser.vb.y - (e.clientY - geser.cy) * s }; terapkanVb(); return;
    }
    if (!BOLEH) return;
    const p = titikSvg(e), dx = p.x - geser.awal.x, dy = p.y - geser.awal.y;
    if (!geser.pindah && Math.hypot(dx, dy) < 4) return;
    geser.pindah = true; vbManual = true;
    geser.ids.forEach(i => { pos[i] = { x: geser.asal[i].x + dx, y: geser.asal[i].y + dy }; berubah.add(i); });
    if (!rafAntre) { rafAntre = true; requestAnimationFrame(() => { rafAntre = false; gambar(); }); }
  });
  window.addEventListener('mouseup', () => {
    if (!geser) return;
    const g = geser; geser = null; svg.classList.remove('geser-peta');
    if (g.jenis !== 'titik') return;
    if (!g.pindah) { // klik: ciutkan / buka titik bercabang
      if (punyaAnak(g.id)) { ciut.has(g.id) ? ciut.delete(g.id) : ciut.add(g.id); simpanCiut(); tataLetak(); gambar(); }
      return;
    }
    if (URL_POSISI) simpanPosisi(g.ids);
  });
  const simpanPosisi = ids => fetch(URL_POSISI, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF, Accept: 'application/json' },
    body: JSON.stringify({ posisi: Object.fromEntries(ids.map(i => [i, { x: Math.round(pos[i].x * 10) / 10, y: Math.round(pos[i].y * 10) / 10 }])) }) })
    .then(r => { if (r.ok) ids.forEach(i => { const t = byId[i]; if (t) { t.x = pos[i].x; t.y = pos[i].y; } }); }).catch(() => {});

  // ---------- tombol ----------
  const terapkanMode = () => {
    document.getElementById('wadah-peta').classList.toggle('sederhana', sederhana);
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

  const muat = () => fetch(URL_DATA, { headers: { Accept: 'application/json' } }).then(r => r.json()).then(d => {
    data = d; susun();
    if (!data.titik.length) {
      document.getElementById('info').textContent = 'Belum ada titik.';
      svg.innerHTML = ''; panel.innerHTML = `<h3>Belum ada titik</h3><div class="petunjuk">Tambahkan OLT, PON, ODC, dan ODP lalu pasangkan pelanggan di halaman Kelola ODP.</div>`;
      return;
    }
    if (!geser) { tataLetak(); gambar(); }
    ringkasan();
    if (tunjuk && tunjuk.titik && byId[tunjuk.titik.id]) tampilkan({ titik: byId[tunjuk.titik.id] }); else if (!tunjuk) tampilkan(null);
  }).catch(() => { document.getElementById('info').textContent = 'Gagal memuat data peta.'; });

  terapkanMode(); muat(); setInterval(() => { if (!document.hidden) muat(); }, 60000);
  window.addEventListener('resize', () => { if (data && !vbManual) pas(); });
})();
</script>
@endpush
