@extends('nms.layout')
@section('judul', 'Peta jaringan')
@push('gaya')
<style>
  #peta { width: 100%; height: calc(100vh - 150px); min-height: 520px; background: radial-gradient(circle at 50% 40%, #0f1a2c 0, #0a0f1a 70%); border: 1px solid var(--garis); border-radius: 8px; display: block; user-select: none; }
  .simpul { cursor: {{ $bolehKelola ? 'grab' : 'pointer' }}; }
  .simpul text { fill: #d6deeb; font-size: 12px; pointer-events: none; }
  .simpul .kecil { fill: #8391a7; font-size: 10.5px; font-family: var(--mono); }
  .garis-label { fill: #9fb0c8; font-size: 10.5px; font-family: var(--mono); pointer-events: none; paint-order: stroke; stroke: #0a0f1a; stroke-width: 3px; }
  .garis { cursor: pointer; }
  .legenda { display: flex; gap: 14px; flex-wrap: wrap; font-size: 12px; color: var(--redup); margin-top: 8px; }
  .legenda span i { display: inline-block; width: 18px; height: 4px; vertical-align: middle; margin-right: 5px; border-radius: 2px; }
  @keyframes kedip { 50% { opacity: .35; } }
  .kedip { animation: kedip 1.2s infinite; }
</style>
@endpush
@section('isi')
<div class="atas">
  <div><h1>Peta jaringan</h1><div class="sub" id="info">Memuat…</div></div>
  <div style="display:flex;gap:8px;align-items:center">
    @if ($bolehKelola)<span class="redup" style="font-size:12px">Geser node untuk mengatur tata letak (tersimpan otomatis).</span>@endif
    <a href="{{ route('nms.kelola') }}#tautan" class="tombol" @unless ($bolehKelola) style="display:none" @endunless><i class="bx bx-link"></i> Atur link</a>
  </div>
</div>
<div id="banner"></div>
<svg id="peta"></svg>
<div class="legenda">
  <span><i style="background:var(--up)"></i>Up / pemakaian rendah</span>
  <span><i style="background:var(--warn)"></i>Peringatan / pemakaian &gt; 60%</span>
  <span><i style="background:var(--down)"></i>Down / pemakaian &gt; 85%</span>
  <span><i style="background:var(--dampak)"></i>Terdampak (tak terjangkau)</span>
  <span><i style="background:var(--unk)"></i>Belum ada data</span>
  <span><i style="background:repeating-linear-gradient(90deg,#64748b 0 4px,transparent 4px 7px)"></i>ISP backup siaga</span>
  <span>Angka di garis: ↓ masuk ↑ keluar (bps) · klik node/garis untuk grafik</span>
</div>
@endsection

@push('skrip')
<script>
(() => {
  const URL_DATA = @json(route('nms.peta.data'));
  const URL_POSISI = @json(route('nms.peta.posisi'));
  const BOLEH = @json($bolehKelola);
  const CSRF = document.querySelector('meta[name=csrf-token]').content;
  const svg = document.getElementById('peta');
  const NS = 'http://www.w3.org/2000/svg';
  const WARNA = { up: '#22c55e', peringatan: '#f59e0b', down: '#ef4444', terdampak: '#fb923c', unknown: '#64748b' };
  let data = null, pos = {}, geser = null, berubah = new Set();

  const el = (tag, attr = {}, induk = null) => { const e = document.createElementNS(NS, tag); for (const k in attr) e.setAttribute(k, attr[k]); if (induk) induk.appendChild(e); return e; };
  const bps = v => { if (v == null) return '–'; for (const [b, s] of [[1e9, 'G'], [1e6, 'M'], [1e3, 'k']]) if (v >= b) return (v / b).toFixed(v / b >= 100 ? 0 : 1) + s; return Math.round(v) + ''; };
  const ukuran = () => ({ w: svg.clientWidth || 1000, h: svg.clientHeight || 600 });

  function tataLetak() {
    const { w, h } = ukuran();
    const cx = w / 2, cy = h / 2 + 30, r = Math.min(w, h) * 0.27;
    const awal = s => { if (!pos[s.id] && s.x != null) pos[s.id] = { x: s.x, y: s.y }; };
    data.simpul.forEach(awal);
    const tetangga = {};
    data.tautan.forEach(t => { (tetangga[t.a] = tetangga[t.a] || []).push(t.b); (tetangga[t.b] = tetangga[t.b] || []).push(t.a); });
    const arah = p => Math.atan2(p.y - cy, p.x - cx);
    const geserKe = (p, sudut, jarak) => ({ x: Math.round(p.x + jarak * Math.cos(sudut)), y: Math.round(p.y + jarak * Math.sin(sudut)) });

    // 1. router core melingkar (urutan mengikuti ring bila link ring ada)
    const core = data.simpul.filter(s => s.jenis === 'router_core' && !pos[s.id]);
    const urut = [], sisa = new Set(core.map(s => s.id));
    while (sisa.size) {
      let id = [...sisa][0];
      while (id && sisa.has(id)) { urut.push(id); sisa.delete(id); id = (tetangga[id] || []).find(n => sisa.has(n)); }
    }
    urut.forEach((id, i) => { const a = (i / Math.max(1, urut.length)) * Math.PI * 2 - Math.PI / 2; pos[id] = geserKe({ x: cx, y: cy }, a, r); });

    // 2. server di sisi dalam router tempat ia tersambung
    data.simpul.filter(s => s.jenis === 'server' && !pos[s.id]).forEach(s => {
      const n = (tetangga[s.id] || []).find(x => pos[x]);
      pos[s.id] = n ? { x: Math.round(cx + (pos[n].x - cx) * 0.45), y: Math.round(cy + (pos[n].y - cy) * 0.45) } : { x: 80, y: 80 };
    });

    // 3. ISP di luar router induknya
    const anak = {};
    const tambahAnak = (indukId, s) => { (anak[indukId] = anak[indukId] || []).push(s); };
    data.simpul.filter(s => s.jenis === 'isp' && !pos[s.id]).forEach(s => tambahAnak(s.induk, s));
    Object.entries(anak).forEach(([indukId, daftar]) => {
      const p = pos[indukId] || { x: cx, y: cy }; const a = arah(p);
      daftar.forEach((s, i) => { pos[s.id] = geserKe(p, a + (i - (daftar.length - 1) / 2) * 0.6, 150); });
    });

    // 4. router distribusi & lainnya: menyebar keluar dari router yang sudah ditempatkan (BFS), menyamping dari arah ISP
    let lagi = true, putaran = 0;
    const hitung = {};
    while (lagi && putaran++ < 20) {
      lagi = false;
      data.simpul.filter(s => s.jenis !== 'isp' && !pos[s.id]).forEach(s => {
        const n = (tetangga[s.id] || []).find(x => pos[x]);
        if (!n) return;
        const k = hitung[n] = (hitung[n] || 0) + 1;
        const sisi = (k % 2 ? 1 : -1) * (0.95 + 0.35 * Math.floor((k - 1) / 2));
        pos[s.id] = geserKe(pos[n], arah(pos[n]) + sisi, 150);
        lagi = true;
      });
    }
    data.simpul.filter(s => !pos[s.id]).forEach((s, i) => { pos[s.id] = { x: 80 + (i % 8) * 120, y: h - 60 - Math.floor(i / 8) * 80 }; });
    if (!pos.internet) {
      const simpan = JSON.parse(localStorage.getItem('nms-peta-internet') || 'null');
      const ys = Object.values(pos).map(p => p.y);
      pos.internet = simpan || { x: Math.round(cx), y: Math.min(...ys, cy) - 90 };
    }
  }

  function warnaPakai(link, statusDefault) {
    if (link.status === 'down') return WARNA.down;
    const i = link.if, kap = link.kapasitas || (i && i.mbps);
    if (!i || !kap) return WARNA[statusDefault] || WARNA.unknown;
    const u = Math.max(i.in || 0, i.out || 0) / (kap * 1e6);
    return u > 0.85 ? WARNA.down : u > 0.6 ? WARNA.peringatan : WARNA.up;
  }

  function pasViewBox() {
    const { w, h } = ukuran();
    const xs = Object.values(pos).map(p => p.x), ys = Object.values(pos).map(p => p.y);
    const x0 = Math.min(0, Math.min(...xs) - 90), y0 = Math.min(0, Math.min(...ys) - 50);
    const x1 = Math.max(w, Math.max(...xs) + 90), y1 = Math.max(h, Math.max(...ys) + 60);
    svg.setAttribute('viewBox', `${x0} ${y0} ${x1 - x0} ${y1 - y0}`);
  }

  function gambar() {
    if (!geser) pasViewBox();
    svg.innerHTML = '';
    const lapGaris = el('g', {}, svg), lapNode = el('g', {}, svg);
    const byId = Object.fromEntries(data.simpul.map(s => [s.id, s]));

    data.tautan.forEach(t => {
      const a = pos[t.a], b = pos[t.b];
      if (!a || !b) return;
      const status = t.status === 'unknown' ? 'unknown' : (t.status === 'up' ? 'up' : 'down');
      const w = t.kapasitas ? Math.min(7, 2 + Math.log10(t.kapasitas)) : 3;
      const g = el('g', { class: 'garis' }, lapGaris);
      const ln = el('line', { x1: a.x, y1: a.y, x2: b.x, y2: b.y, stroke: warnaPakai(t, status), 'stroke-width': w, 'stroke-linecap': 'round' }, g);
      if (t.status === 'down') { ln.setAttribute('stroke-dasharray', '8 6'); ln.classList.add('kedip'); }
      const mx = (a.x + b.x) / 2, my = (a.y + b.y) / 2;
      const teks = t.if ? `↓${bps(t.if.in)} ↑${bps(t.if.out)}` : '';
      if (teks) { const tx = el('text', { x: mx, y: my - 6, 'text-anchor': 'middle', class: 'garis-label' }, lapGaris); tx.textContent = teks; }
      el('title', {}, g).textContent = (t.label || '') + (t.status === 'down' ? ' — PUTUS' : '') + (t.kapasitas ? ` (${t.kapasitas} Mbps)` : '');
      if (t.url_if) g.addEventListener('click', () => location.href = t.url_if);
    });

    data.simpul.filter(s => s.jenis === 'isp').forEach(s => {
      const a = pos[s.induk], b = pos[s.id], c = pos.internet;
      const siaga = s.peran === 'backup' && !(s.wan && ((s.wan.in || 0) + (s.wan.out || 0)) > 64000);
      if (a && b) {
        const l = el('line', { x1: a.x, y1: a.y, x2: b.x, y2: b.y, stroke: WARNA[s.status] || WARNA.unknown, 'stroke-width': 2 }, lapGaris);
        if (siaga) l.setAttribute('stroke-dasharray', '4 4');
        if (s.wan) { const tx = el('text', { x: (a.x + b.x) / 2, y: (a.y + b.y) / 2 - 5, 'text-anchor': 'middle', class: 'garis-label' }, lapGaris); tx.textContent = `↓${bps(s.wan.in)} ↑${bps(s.wan.out)}`; }
      }
      if (b && c) el('line', { x1: b.x, y1: b.y, x2: c.x, y2: c.y, stroke: s.status === 'up' || s.status === 'peringatan' ? '#1e3a5f' : '#3b1d1d', 'stroke-width': 1.5, 'stroke-dasharray': '2 5' }, lapGaris);
    });

    // node internet
    const inet = el('g', { class: 'simpul', 'data-id': 'internet', transform: `translate(${pos.internet.x},${pos.internet.y})` }, lapNode);
    const wi = data.internet === null ? WARNA.unknown : (data.internet ? WARNA.up : WARNA.down);
    el('ellipse', { rx: 62, ry: 24, fill: '#0e1b2e', stroke: wi, 'stroke-width': 2 }, inet);
    el('text', { y: 5, 'text-anchor': 'middle', style: 'font-weight:600' }, inet).textContent = data.internet === false ? 'INTERNET PUTUS' : 'Internet';

    data.simpul.forEach(s => {
      const p = pos[s.id]; if (!p) return;
      const warna = WARNA[s.status] || WARNA.unknown;
      const g = el('g', { class: 'simpul', 'data-id': s.id, transform: `translate(${p.x},${p.y})` }, lapNode);
      if (s.jenis === 'isp') {
        el('rect', { x: -44, y: -15, width: 88, height: 30, rx: 15, fill: '#101a2a', stroke: warna, 'stroke-width': 2 }, g);
        el('text', { y: 4, 'text-anchor': 'middle' }, g).textContent = s.nama.length > 12 ? s.nama.slice(0, 11) + '…' : s.nama;
        el('text', { y: 28, 'text-anchor': 'middle', class: 'kecil' }, g).textContent = (s.peran === 'backup' ? 'backup' : 'utama') + (s.latensi != null ? ` · ${Math.round(s.latensi)}ms` : '');
      } else if (s.jenis === 'server') {
        el('rect', { x: -26, y: -18, width: 52, height: 36, rx: 5, fill: '#101a2a', stroke: '#38bdf8', 'stroke-width': 2 }, g);
        el('text', { y: 5, 'text-anchor': 'middle', style: 'font-size:10px' }, g).textContent = 'NMS';
        el('text', { y: 34, 'text-anchor': 'middle' }, g).textContent = s.nama;
      } else {
        const r = s.jenis === 'router_core' ? 24 : 19;
        if (s.status === 'down' || s.status === 'terdampak') el('circle', { r: r + 7, fill: 'none', stroke: warna, 'stroke-width': 1.5, class: 'kedip' }, g);
        el('circle', { r, fill: '#0f1a2b', stroke: warna, 'stroke-width': 3 }, g);
        el('text', { y: 4, 'text-anchor': 'middle', style: 'font-size:10px;fill:#8391a7' }, g).textContent = s.jenis === 'router_core' ? 'CORE' : 'DIST';
        el('text', { y: r + 16, 'text-anchor': 'middle', style: 'font-weight:600' }, g).textContent = s.nama;
        const ket = s.status === 'down' ? 'DOWN' : s.status === 'terdampak' ? 'TERDAMPAK' : [s.latensi != null ? Math.round(s.latensi) + 'ms' : null, s.cpu != null ? 'cpu ' + Math.round(s.cpu) + '%' : null].filter(Boolean).join(' · ');
        el('text', { y: r + 30, 'text-anchor': 'middle', class: 'kecil' }, g).textContent = ket;
      }
      el('title', {}, g).textContent = `${s.nama} — ${s.status}` + (s.loss != null ? ` · loss ${s.loss}%` : '');
      g.addEventListener('dblclick', () => location.href = s.url);
      g.addEventListener('click', e => { if (!BOLEH && !geser) location.href = s.url; });
    });
  }

  function titikSvg(e) { const pt = svg.createSVGPoint(); pt.x = e.clientX; pt.y = e.clientY; const p = pt.matrixTransform(svg.getScreenCTM().inverse()); return { x: Math.round(p.x), y: Math.round(p.y) }; }
  svg.addEventListener('mousedown', e => {
    const g = e.target.closest('.simpul'); if (!g || !BOLEH) return;
    geser = { id: g.dataset.id, pindah: false }; e.preventDefault();
  });
  window.addEventListener('mousemove', e => {
    if (!geser) return;
    pos[geser.id] = titikSvg(e); geser.pindah = true; gambar();
  });
  window.addEventListener('mouseup', () => {
    if (!geser) return;
    const g = geser; geser = null;
    if (!g.pindah) { const s = data.simpul.find(x => String(x.id) === g.id); if (s) location.href = s.url; return; }
    if (g.id === 'internet') { localStorage.setItem('nms-peta-internet', JSON.stringify(pos.internet)); return; }
    berubah.add(g.id); simpanPosisi();
  });
  let tunda;
  function simpanPosisi() {
    clearTimeout(tunda);
    tunda = setTimeout(() => {
      const posisi = [...berubah].map(id => ({ id: +id, x: pos[id].x, y: pos[id].y }));
      berubah.clear();
      fetch(URL_POSISI, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF, Accept: 'application/json' }, body: JSON.stringify({ posisi }) });
    }, 600);
  }

  async function muat() {
    const r = await fetch(URL_DATA, { headers: { Accept: 'application/json' } });
    if (!r.ok) { document.getElementById('info').textContent = 'Gagal memuat data peta.'; return; }
    data = await r.json();
    tataLetak();
    gambar();
    const putus = data.tautan.filter(t => t.status === 'down');
    const masalah = data.simpul.some(s => s.jenis !== 'isp' && (s.status === 'down' || s.status === 'terdampak'));
    document.getElementById('banner').innerHTML = putus.length
      ? `<div class="pesan ${masalah ? 'gagal' : 'warn'}"><b>${masalah ? 'Link putus' : 'Ring terbuka, redundansi hilang'}:</b> ${putus.map(t => t.label || 'link').join(', ')}</div>` : '';
    document.getElementById('info').textContent = `${data.simpul.length} node · ${data.tautan.length} link · ${data.kejadian_terbuka} kejadian berlangsung · data ${data.diperbarui || '–'} · diperbarui tiap 60 detik`;
  }
  muat();
  setInterval(() => { if (!geser) muat(); }, 60000);
  window.addEventListener('resize', () => data && gambar());
})();
</script>
@endpush
