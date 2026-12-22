@extends('nms.layout')
@section('judul', 'Peta jaringan')
@push('gaya')
<style>
  .peta-wadah { display: grid; grid-template-columns: minmax(0, 1fr) 320px; gap: 12px; align-items: start; }
  @media (max-width: 1100px) { .peta-wadah { grid-template-columns: 1fr; } }
  #peta { width: 100%; height: calc(100vh - 290px); min-height: 520px; display: block; user-select: none; border: 1px solid var(--garis); border-radius: 10px;
    background: radial-gradient(circle at 50% 35%, #10203a 0, #0a0f1a 65%), #0a0f1a; }
  .statbar { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 10px; margin-bottom: 12px; }
  .statbar .kartu { padding: 10px 12px; }
  .statbar .nilai { font-size: 20px; }
  #peta.geser-peta { cursor: grabbing; }
  .simpul { cursor: {{ $bolehKelola ? 'grab' : 'pointer' }}; }
  .simpul text { fill: #d6deeb; font-size: 12px; pointer-events: none; }
  .simpul .kecil { fill: #8391a7; font-size: 10.5px; font-family: var(--mono); }
  .simpul .nama { font-weight: 600; font-size: 12.5px; fill: #e8eef8; }
  .simpul .kartu-node { transition: filter .15s; }
  .simpul:hover .kartu-node { filter: drop-shadow(0 0 8px rgba(56,189,248,.45)); }
  .garis { cursor: pointer; }
  .garis:hover .dasar { filter: drop-shadow(0 0 5px rgba(255,255,255,.35)); }
  .garis-label { fill: #cfe0f5; font-size: 10.5px; font-family: var(--mono); pointer-events: none; }
  .label-latar { fill: rgba(8,14,26,.88); stroke: #1e3a5f; stroke-width: 1; }
  .port-label { fill: #7c8ca6; font-size: 9.5px; font-family: var(--mono); pointer-events: none; paint-order: stroke; stroke: #0a0f1a; stroke-width: 3px; }
  .ruang-judul { fill: #7dd3fc; font-size: 12px; font-weight: 600; cursor: {{ $bolehKelola ? 'grab' : 'pointer' }}; }
  .ruang-judul:hover { fill: #bae6fd; text-decoration: underline; }
  .alir { stroke-dasharray: 1 15; stroke-linecap: round; fill: none; pointer-events: none; animation: alir var(--d, 2s) linear infinite; }
  @keyframes alir { to { stroke-dashoffset: -16; } }
  .tanpa-animasi .alir { animation: none; }
  @media (prefers-reduced-motion: reduce) { .alir { animation: none; } }
  @keyframes kedip { 50% { opacity: .35; } }
  .kedip { animation: kedip 1.2s infinite; }
  /* panel info: berisi detail node/link yang sedang ditunjuk kursor, tanpa perlu klik */
  #panel { background: var(--panel); border: 1px solid var(--garis); border-radius: 10px; padding: 14px; min-height: 300px; max-height: calc(100vh - 290px); overflow-y: auto; position: sticky; top: 12px; }
  .info-kotak h3 { margin: 0 0 2px; font-size: 15px; display: flex; align-items: center; gap: 7px; }
  .info-kotak .sub { font-size: 11.5px; color: var(--redup); margin-bottom: 10px; }
  .info-kotak .baris { display: flex; justify-content: space-between; gap: 10px; padding: 5px 0; border-bottom: 1px dashed #1b2638; font-size: 12.5px; }
  .info-kotak .baris span:first-child { color: var(--redup); }
  .info-kotak .baris span:last-child { font-family: var(--mono); text-align: right; }
  .info-kotak .judul-kecil { font-size: 11px; text-transform: uppercase; letter-spacing: .06em; color: var(--redup); margin: 12px 0 4px; }
  .info-kotak .bilah { height: 6px; background: #1b2638; border-radius: 3px; overflow: hidden; margin-top: 3px; }
  .info-kotak .bilah i { display: block; height: 100%; border-radius: 3px; }
  .info-kotak .daftar-kecil { font-size: 12px; }
  .info-kotak .daftar-kecil div { display: flex; justify-content: space-between; gap: 8px; padding: 3px 0; }
  .info-kotak .bulat { width: 9px; height: 9px; border-radius: 50%; display: inline-block; flex: none; }
  .info-kotak .petunjuk { font-size: 11.5px; color: var(--redup); margin-top: 12px; line-height: 1.5; }
  .peta-wadah.sederhana { grid-template-columns: 1fr; }
  .peta-wadah.sederhana #panel { display: none; }
  #popup { position: fixed; z-index: 60; width: 310px; max-height: 70vh; overflow: hidden; pointer-events: none; display: none;
    background: rgba(13,21,36,.97); border: 1px solid #2a3b55; border-radius: 10px; padding: 12px 14px; box-shadow: 0 10px 30px rgba(0,0,0,.55); }
  #popup .petunjuk { margin-top: 8px; }
  .simpul .nama-bawah { paint-order: stroke; stroke: #0a0f1a; stroke-width: 3px; }
  .alat-peta { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; justify-content: flex-end; }
  .alat-peta .tombol { white-space: nowrap; }
  .live-kotak #live-info { white-space: nowrap; }
  .live-kotak { display: inline-flex; align-items: center; gap: 6px; font-size: 12px; }
  .live-kotak select { background: #0f1b2e; color: #d6deeb; border: 1px solid var(--garis); border-radius: 6px; padding: 4px 6px; font-size: 12px; }
  .live-titik { width: 9px; height: 9px; border-radius: 50%; background: #64748b; display: inline-block; flex: none; }
  .live-titik.nyala { background: #ef4444; box-shadow: 0 0 6px #ef4444; animation: kedip 1.4s infinite; }
  .legenda { display: flex; gap: 14px; flex-wrap: wrap; font-size: 12px; color: var(--redup); margin-top: 8px; }
  .legenda span i { display: inline-block; width: 18px; height: 4px; vertical-align: middle; margin-right: 5px; border-radius: 2px; }
</style>
@endpush
@section('isi')
<div class="atas">
  <div><h1>Peta jaringan</h1><div class="sub" id="info">Memuat…</div></div>
  <div class="alat-peta">
    <span id="aksi-grup" hidden style="display:inline-flex;gap:6px"><button type="button" class="tombol kecil" id="ciut-semua"><i class="bx bx-collapse"></i> Ciutkan grup</button><button type="button" class="tombol kecil" id="buka-semua"><i class="bx bx-expand"></i> Buka grup</button></span>
    @if ($live)<span class="live-kotak" title="Trafik link & ISP dibaca langsung dari router tiap beberapa detik selama peta dibuka. Status & ping tetap per 5 menit.">
      <span class="live-titik" id="live-titik"></span>
      <select id="live-interval"><option value="0">Live: mati</option>@foreach ($live['pilihan'] as $d)<option value="{{ $d }}">Live {{ $d }} dtk</option>@endforeach</select>
      <span id="live-info" class="redup"></span></span>@endif
    <button type="button" class="tombol kecil" id="tombol-mode" title="Ganti tampilan peta: detail (trafik, kartu router, panel info) atau sederhana (router & kabel saja, info lewat popup)"><i class="bx bx-detail"></i> <span>Tampilan: Detail</span></button>
    <button type="button" class="tombol kecil" id="tombol-pas" title="Kembalikan zoom & posisi peta"><i class="bx bx-expand-alt"></i> Pas layar</button>
    <button type="button" class="tombol kecil" id="tombol-animasi"><i class="bx bx-pulse"></i> <span>Animasi trafik</span></button>
    <a href="{{ route('nms.kelola') }}#tautan" class="tombol" @unless ($bolehKelola) style="display:none" @endunless><i class="bx bx-link"></i> Atur link</a>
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
  <span><i style="background:var(--up)"></i>Up / pemakaian &lt; 60%</span>
  <span><i style="background:var(--warn)"></i>Peringatan / pemakaian 60–85% / ping lambat</span>
  <span><i style="background:var(--down)"></i>Down / pemakaian &gt; 85%</span>
  <span><i style="background:var(--dampak)"></i>Terdampak (tak terjangkau)</span>
  <span><i style="background:var(--unk)"></i>Belum ada data</span>
  <span><i style="background:repeating-linear-gradient(90deg,#64748b 0 4px,transparent 4px 7px)"></i>ISP backup siaga</span>
  <span><i style="background:repeating-linear-gradient(90deg,#67e8f9 0 2px,transparent 2px 8px)"></i>Titik bergerak = arah &amp; kecepatan trafik (makin cepat = makin besar)</span>
  @if ($bolehKelola)<span>Geser node untuk mengatur tata letak (tersimpan otomatis)</span>@endif
  <span>Tebal garis = kapasitas · arahkan kursor ke router / link untuk detail di panel kanan · klik untuk grafik · scroll = zoom, geser area kosong = pindah peta</span>
  <span>Tampilan Sederhana: hanya router (C = core, D = distribusi) &amp; kabel, info muncul sebagai popup saat kursor diarahkan</span>
  <span>Kotak putus-putus = grup/room: klik judulnya untuk menciutkan, klik node grup untuk membuka</span>
</div>
@endsection

@push('skrip')
<script>
(() => {
  const URL_DATA = @json(route('nms.peta.data'));
  const URL_POSISI = @json(route('nms.peta.posisi'));
  const LIVE = @json($live);
  const URL_LIVE = @json($live ? route('nms.peta.live') : null);
  const BOLEH = @json($bolehKelola);
  const CSRF = document.querySelector('meta[name=csrf-token]').content;
  const svg = document.getElementById('peta');
  const panel = document.getElementById('panel');
  const NS = 'http://www.w3.org/2000/svg';
  const WARNA = { up: '#22c55e', peringatan: '#f59e0b', down: '#ef4444', terdampak: '#fb923c', unknown: '#64748b' };
  const LABEL = { up: 'Up', peringatan: 'Peringatan', down: 'Down', terdampak: 'Terdampak', unknown: 'Belum ada data' };
  const JENIS = { router_core: 'Router core', router_distribusi: 'Router distribusi', isp: 'ISP / upstream', server: 'Server NMS' };
  const ALIR_KE_B = '#67e8f9', ALIR_KE_A = '#c4b5fd';
  let data = null, pos = {}, geser = null, berubah = new Set(), tunjuk = null;

  const el = (tag, attr = {}, induk = null) => { const e = document.createElementNS(NS, tag); for (const k in attr) e.setAttribute(k, attr[k]); if (induk) induk.appendChild(e); return e; };
  const bps = v => { if (v == null) return '–'; for (const [b, s] of [[1e9, 'G'], [1e6, 'M'], [1e3, 'k']]) if (v >= b) return (v / b).toFixed(v / b >= 100 ? 0 : 1) + s; return Math.round(v) + ''; };
  const bpsPanjang = v => v == null ? '–' : bps(v) + 'bps';
  const esc = t => String(t ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const durasi = d => { if (d == null) return '–'; const h = Math.floor(d / 86400), j = Math.floor(d % 86400 / 3600), m = Math.floor(d % 3600 / 60); return h ? `${h} hari ${j} jam` : j ? `${j} jam ${m} mnt` : `${m} mnt`; };
  const potong = (t, n) => t.length > n ? t.slice(0, n - 1) + '…' : t;
  const ukuran = () => ({ w: svg.clientWidth || 1000, h: svg.clientHeight || 600 });

  // mode tampilan per browser: detail (default) atau sederhana (router & kabel saja, info lewat popup saat kursor diarahkan)
  const popup = document.getElementById('popup');
  let sederhana = localStorage.getItem('nms-peta-mode') === 'sederhana';
  const terapkanMode = () => {
    document.getElementById('wadah-peta').classList.toggle('sederhana', sederhana);
    document.querySelector('#tombol-mode span').textContent = sederhana ? 'Tampilan: Sederhana' : 'Tampilan: Detail';
    document.getElementById('tombol-animasi').style.display = sederhana ? 'none' : '';
    popup.style.display = 'none';
  };
  document.getElementById('tombol-mode').addEventListener('click', () => {
    sederhana = !sederhana; localStorage.setItem('nms-peta-mode', sederhana ? 'sederhana' : 'detail');
    terapkanMode(); vbManual = false; if (data) { gambar(); tampilkan(null); }
  });
  let mx = 0, my = 0;
  const posisiPopup = () => {
    const w = popup.offsetWidth, h = popup.offsetHeight;
    let x = mx + 18, y = my + 14;
    if (x + w > innerWidth - 8) x = mx - w - 18;
    if (y + h > innerHeight - 8) y = Math.max(8, innerHeight - h - 8);
    popup.style.left = x + 'px'; popup.style.top = y + 'px';
  };
  window.addEventListener('mousemove', e => { mx = e.clientX; my = e.clientY; if (popup.style.display === 'block') posisiPopup(); });

  // animasi bisa dimatikan per browser
  let animasi = localStorage.getItem('nms-peta-animasi') !== '0';
  const terapkanAnimasi = () => { svg.classList.toggle('tanpa-animasi', !animasi); document.querySelector('#tombol-animasi span').textContent = animasi ? 'Animasi: nyala' : 'Animasi: mati'; };
  document.getElementById('tombol-animasi').addEventListener('click', () => { animasi = !animasi; localStorage.setItem('nms-peta-animasi', animasi ? '1' : '0'); terapkanAnimasi(); });
  terapkanAnimasi();
  terapkanMode();

  function tataLetak() {
    const { w, h } = ukuran();
    const cx = w / 2, cy = h / 2 + 30, r = Math.min(w, h) * 0.3;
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
      pos[s.id] = n ? { x: Math.round(cx + (pos[n].x - cx) * 0.45), y: Math.round(cy + (pos[n].y - cy) * 0.45) } : { x: 100, y: 80 };
    });

    // 3. ISP di luar router induknya
    const anak = {};
    data.simpul.filter(s => s.jenis === 'isp' && !pos[s.id]).forEach(s => { const k = s.lewat || s.induk; (anak[k] = anak[k] || []).push(s); });
    Object.entries(anak).forEach(([indukId, daftar]) => {
      const p = pos[indukId] || { x: cx, y: cy }; const a = arah(p);
      daftar.forEach((s, i) => { pos[s.id] = geserKe(p, a + (i - (daftar.length - 1) / 2) * 0.55, 175); });
    });

    // 4. router distribusi & lainnya: menyebar keluar dari router yang sudah ditempatkan (BFS)
    let lagi = true, putaran = 0;
    const hitung = {};
    while (lagi && putaran++ < 20) {
      lagi = false;
      data.simpul.filter(s => s.jenis !== 'isp' && !pos[s.id]).forEach(s => {
        const n = (tetangga[s.id] || []).find(x => pos[x]);
        if (!n) return;
        const k = hitung[n] = (hitung[n] || 0) + 1;
        const sisi = (k % 2 ? 1 : -1) * (0.95 + 0.35 * Math.floor((k - 1) / 2));
        pos[s.id] = geserKe(pos[n], arah(pos[n]) + sisi, 200);
        lagi = true;
      });
    }
    data.simpul.filter(s => !pos[s.id]).forEach((s, i) => { pos[s.id] = { x: 110 + (i % 6) * 180, y: h - 60 - Math.floor(i / 6) * 90 }; });
    if (!pos.internet) {
      const simpan = JSON.parse(localStorage.getItem('nms-peta-internet') || 'null');
      const ys = Object.values(pos).map(p => p.y);
      pos.internet = simpan || { x: Math.round(cx), y: Math.min(...ys, cy) - 100 };
    }
  }

  // trafik per arah sebuah link: interface di ujung A (masuk = dari B ke A) atau, bila kosong, di ujung B
  // t.trafik: diukur di interface perangkat lain (mis. VLAN master router core); keluar = menuju ujung seberang
  function sumberTrafik(t) {
    if (t.trafik) return { i: t.trafik, dariA: !t.trafik.ke_a };
    const i = t.if_a || t.if_b || t.if;
    return i ? { i, dariA: !!t.if_a || (!t.if_b && !!t.if) } : null;
  }
  function arahLink(t) {
    const st = sumberTrafik(t);
    if (!st) return null;
    const { i, dariA } = st, fisik = t.if_a || t.if_b;
    return { keB: dariA ? i.out : i.in, keA: dariA ? i.in : i.out, mbps: t.trafik ? (fisik && fisik.mbps) : i.mbps };
  }
  function pakai(t) {
    const r = arahLink(t), kap = t.kapasitas || (r && r.mbps);
    return r && kap ? Math.max(r.keA || 0, r.keB || 0) / (kap * 1e6) : null;
  }
  function warnaLink(t) {
    if (t.status === 'down') return WARNA.down;
    const u = pakai(t);
    let w = u == null ? (t.status === 'up' ? WARNA.up : WARNA.unknown) : u > 0.85 ? WARNA.down : u > 0.6 ? WARNA.peringatan : WARNA.up;
    if (t.ping && t.ping.kualitas === 'lambat' && w === WARNA.up) w = WARNA.peringatan;
    return w;
  }
  // kecepatan titik: makin besar bps makin cepat
  const lamaAlir = v => Math.max(0.35, Math.min(4, 3.4 - 0.5 * Math.log10(Math.max(1, v / 1000)))).toFixed(2) + 's';

  // pandangan peta: otomatis pas dengan semua node; scroll = zoom, geser area kosong = pindah. Pas layar = kembali otomatis.
  let vb = null, vbManual = false;
  const pakaiVb = () => svg.setAttribute('viewBox', `${vb.x} ${vb.y} ${vb.w} ${vb.h}`);
  function pasViewBox() {
    if (vbManual && vb) return pakaiVb();
    const { w, h } = ukuran();
    const xs = Object.values(pos).map(p => p.x), ys = Object.values(pos).map(p => p.y);
    let x0 = Math.min(...xs) - 120, y0 = Math.min(...ys) - 60, x1 = Math.max(...xs) + 120, y1 = Math.max(...ys) + 70;
    // jaga rasio layar supaya tidak gepeng, dan jangan memperbesar berlebihan bila node sedikit
    const rasio = w / h, lw = Math.max(x1 - x0, (y1 - y0) * rasio, w * 0.6), lh = lw / rasio;
    const cx = (x0 + x1) / 2, cy = (y0 + y1) / 2;
    vb = { x: cx - lw / 2, y: cy - lh / 2, w: lw, h: lh };
    pakaiVb();
  }
  svg.addEventListener('wheel', e => {
    if (!vb) return;
    e.preventDefault();
    const p = titikSvg(e), f = e.deltaY > 0 ? 1.15 : 1 / 1.15;
    const w = Math.min(8000, Math.max(250, vb.w * f)), k = w / vb.w;
    vb = { x: p.x - (p.x - vb.x) * k, y: p.y - (p.y - vb.y) * k, w, h: vb.h * k };
    vbManual = true; pakaiVb();
  }, { passive: false });
  let pan = null;
  svg.addEventListener('mousedown', e => {
    if (e.target.closest('.simpul, .ruang, .garis') || !vb) return;
    pan = { x: e.clientX, y: e.clientY, vb: { ...vb } }; svg.classList.add('geser-peta');
  });
  window.addEventListener('mousemove', e => {
    if (!pan) return;
    const skala = vb.w / (svg.clientWidth || 1);
    vb = { ...pan.vb, x: pan.vb.x - (e.clientX - pan.x) * skala, y: pan.vb.y - (e.clientY - pan.y) * skala };
    vbManual = true; pakaiVb();
  });
  window.addEventListener('mouseup', () => { pan = null; svg.classList.remove('geser-peta'); });
  document.getElementById('tombol-pas').addEventListener('click', () => { vbManual = false; pasViewBox(); });

  // ---- grup / room: anggota = router dengan grup sama + ISP milik router itu; ciut disimpan per browser
  const KUNCI_CIUT = 'nms-peta-ciut';
  let ciut = new Set(JSON.parse(localStorage.getItem(KUNCI_CIUT) || '[]'));
  const simpanCiut = () => localStorage.setItem(KUNCI_CIUT, JSON.stringify([...ciut]));
  const grupDari = (s, byId) => s.grup || (s.jenis === 'isp' && byId[s.lewat || s.induk] ? byId[s.lewat || s.induk].grup : null) || null;
  function daftarGrup() {
    const byId = Object.fromEntries(data.simpul.map(s => [s.id, s])), g = {};
    data.simpul.forEach(s => { const k = grupDari(s, byId); if (k) (g[k] = g[k] || []).push(s); });
    return g;
  }
  const URUT = ['down', 'terdampak', 'peringatan', 'up', 'unknown'];
  function statusGrup(anggota) {
    const r = anggota.filter(s => s.jenis !== 'isp').map(s => s.status);
    let st = URUT.find(x => r.includes(x)) || 'unknown';
    if (st === 'up' && anggota.some(s => s.jenis === 'isp' && (s.status === 'down' || s.status === 'peringatan'))) st = 'peringatan';
    return st;
  }

  // ---- gambar satu link: garis dasar (tebal = kapasitas), dua jalur titik bergerak (arah trafik), label trafik, nama port di ujung
  function garisLink(lap, t, a, b, f) {
    const g = el('g', { class: 'garis', 'data-tautan': t.id }, lap);
    const w = t.kapasitas ? Math.min(8, 2.5 + Math.log10(t.kapasitas)) : 3.5;
    const warna = warnaLink(t);
    el('line', { x1: a.x, y1: a.y, x2: b.x, y2: b.y, stroke: 'transparent', 'stroke-width': 16 }, g); // area sentuh kursor
    const ln = el('line', { x1: a.x, y1: a.y, x2: b.x, y2: b.y, stroke: warna, 'stroke-width': w, 'stroke-linecap': 'round', 'stroke-opacity': sederhana ? .9 : .55, class: 'dasar' }, g);
    if (t.status === 'down') { ln.setAttribute('stroke-dasharray', '8 6'); ln.setAttribute('stroke-opacity', 1); ln.classList.add('kedip'); }
    const dx = b.x - a.x, dy = b.y - a.y, pj = Math.hypot(dx, dy) || 1, nx = -dy / pj, ny = dx / pj, o = Math.max(1.5, w / 4);
    const r = t.status === 'down' ? null : arahLink(t);
    if (r && !sederhana) {
      if ((r.keB || 0) > 1000) el('line', { x1: a.x + nx * o, y1: a.y + ny * o, x2: b.x + nx * o, y2: b.y + ny * o, stroke: ALIR_KE_B, 'stroke-width': 2.6, class: 'alir', style: `--d:${lamaAlir(r.keB)}` }, g);
      if ((r.keA || 0) > 1000) el('line', { x1: b.x - nx * o, y1: b.y - ny * o, x2: a.x - nx * o, y2: a.y - ny * o, stroke: ALIR_KE_A, 'stroke-width': 2.6, class: 'alir', style: `--d:${lamaAlir(r.keA)}` }, g);
    }
    // label trafik (latar gelap supaya terbaca di atas garis)
    const u = pakai(t);
    const tPing = !t.ping ? '' : t.ping.ok ? `${t.ping.ms < 10 ? t.ping.ms.toFixed(1) : Math.round(t.ping.ms)}ms` + (t.ping.loss ? ` ${Math.round(t.ping.loss)}%` : '') : (t.ping.ok === false ? 'ping ✕' : '');
    const teks = t.status === 'down' ? 'PUTUS' : [r ? `↓${bps(r.keA)} ↑${bps(r.keB)}` : '', u != null ? Math.round(u * 100) + '%' : '', tPing, (t.vlan || []).length ? t.vlan.length + ' VLAN' : ''].filter(Boolean).join(' · ');
    if (teks && (!sederhana || t.status === 'down')) labelLatar(lap, a.x + dx * f, a.y + dy * f, teks, t.status === 'down' ? WARNA.down : null);
    // nama port di dekat tiap ujung
    if (pj > 190 && !sederhana) {
      const port = (i, p, arahK) => { if (!i) return; const tx = el('text', { x: p.x + dx * arahK * 0.2 + nx * 11, y: p.y + dy * arahK * 0.2 + ny * 11 + 3, 'text-anchor': 'middle', class: 'port-label' }, lap); tx.textContent = potong(i.nama, 18); };
      port(t.if_a, a, 1); port(t.if_b, b, -1);
    }
    g.addEventListener('mouseenter', () => tampilkan({ tautan: t }));
    g.addEventListener('mouseleave', lepas);
    if (t.url_if) g.addEventListener('click', () => location.href = t.url_if);
  }
  // total trafik beberapa link antar dua titik, searah dari ka: bila ada link fisik (interface bukan VLAN), pakai trafik
  // link fisik itu saja (VLAN di dalamnya sudah termasuk); bila semuanya VLAN, dijumlahkan.
  function totalJalur(daftar, ka) {
    const fisik = daftar.filter(t => { const i = t.if_a || t.if_b; return i && i.vlan == null; });
    return (fisik.length ? fisik : daftar).reduce((x, t) => {
      const r = arahLink(t); if (!r) return x;
      const balik = String(t.a) !== String(ka) && !String(ka).startsWith('g:');
      return { a: x.a + ((balik ? r.keB : r.keA) || 0), b: x.b + ((balik ? r.keA : r.keB) || 0) };
    }, { a: 0, b: 0 });
  }
  function labelLatar(lap, x, y, teks, warnaGaris) {
    const g = el('g', {}, lap);
    const lebar = teks.length * 6.3 + 12;
    el('rect', { x: x - lebar / 2, y: y - 9, width: lebar, height: 17, rx: 8.5, class: 'label-latar', ...(warnaGaris ? { stroke: warnaGaris } : {}) }, g);
    const tx = el('text', { x, y: y + 3.5, 'text-anchor': 'middle', class: 'garis-label' }, g);
    tx.textContent = teks;
  }

  function gambar() {
    if (!geser) pasViewBox();
    svg.innerHTML = '';
    const defs = el('defs', {}, svg);
    const gr = el('linearGradient', { id: 'kartu-bg', x1: 0, y1: 0, x2: 0, y2: 1 }, defs);
    el('stop', { offset: '0', 'stop-color': '#13223a' }, gr); el('stop', { offset: '1', 'stop-color': '#0c1626' }, gr);
    const lapRuang = el('g', {}, svg), lapGaris = el('g', {}, svg), lapLabel = el('g', {}, svg), lapNode = el('g', {}, svg);
    const G = daftarGrup();
    const wakil = {}, posGrup = {};
    Object.entries(G).forEach(([n, a]) => {
      if (!ciut.has(n)) return;
      a.forEach(s => { wakil[s.id] = 'g:' + n; });
      const inti = a.filter(s => s.jenis !== 'isp' && pos[s.id]); const pakaiP = inti.length ? inti : a.filter(s => pos[s.id]);
      posGrup['g:' + n] = { x: Math.round(pakaiP.reduce((t, s) => t + pos[s.id].x, 0) / Math.max(1, pakaiP.length)), y: Math.round(pakaiP.reduce((t, s) => t + pos[s.id].y, 0) / Math.max(1, pakaiP.length)) };
    });
    const titik = k => String(k).startsWith('g:') ? posGrup[k] : pos[k];

    // room (grup terbuka)
    Object.entries(G).forEach(([n, a]) => {
      if (ciut.has(n)) return;
      const ps = a.map(s => pos[s.id]).filter(Boolean); if (!ps.length) return;
      const x0 = Math.min(...ps.map(p => p.x)) - 100, x1 = Math.max(...ps.map(p => p.x)) + 100;
      const y0 = Math.min(...ps.map(p => p.y)) - 62, y1 = Math.max(...ps.map(p => p.y)) + 52;
      const st = statusGrup(a);
      const g = el('g', { class: 'ruang', 'data-id': 'r:' + n }, lapRuang);
      el('rect', { x: x0, y: y0, width: x1 - x0, height: y1 - y0, rx: 14, fill: 'rgba(56,189,248,.035)', stroke: st === 'down' || st === 'terdampak' ? '#7f1d1d' : '#1e3a5f', 'stroke-width': 1.5, 'stroke-dasharray': '6 5' }, g);
      const judul = el('text', { x: x0 + 12, y: y0 + 18, class: 'ruang-judul' }, g);
      judul.textContent = `▾ ${n} · ${a.length} perangkat`;
      el('title', {}, g).textContent = 'Klik judul untuk menciutkan grup' + (BOLEH ? ', geser judul untuk memindahkan seluruh grup' : '');
    });

    // link: ujung di grup ciut diganti node grup; link di dalam grup ciut disembunyikan
    const gabung = {};
    data.tautan.forEach(t => {
      const ka = wakil[t.a] || t.a, kb = wakil[t.b] || t.b;
      if (ka === kb) return;
      const key = [String(ka), String(kb)].sort().join('~');
      (gabung[key] = gabung[key] || { a: ka, b: kb, daftar: [] }).daftar.push(t);
    });
    Object.values(gabung).forEach(({ a: ka, b: kb, daftar }) => {
      const n = daftar.length;
      const keGrup = String(ka).startsWith('g:') || String(kb).startsWith('g:');
      if (!keGrup && n === 1) {
        const t = daftar[0], pa = pos[t.a], pb = pos[t.b];
        if (pa && pb) garisLink(lapGaris, t, pa, pb, 0.5);
        return;
      }
      // beberapa link antara dua router yang sama (mis. per VLAN) atau ke node grup ciut: digambar satu jalur,
      // rincian tiap link & VLAN muncul saat kursor diarahkan
      const a = titik(ka), b = titik(kb); if (!a || !b) return;
      const g = el('g', { class: 'garis' }, lapGaris);
      const putus = daftar.filter(t => t.status === 'down').length;
      el('line', { x1: a.x, y1: a.y, x2: b.x, y2: b.y, stroke: 'transparent', 'stroke-width': 16 }, g);
      const ln = el('line', { x1: a.x, y1: a.y, x2: b.x, y2: b.y, stroke: putus ? (putus === n ? WARNA.down : WARNA.peringatan) : (daftar.every(t => t.status === 'unknown') ? WARNA.unknown : WARNA.up), 'stroke-width': 5, 'stroke-linecap': 'round', 'stroke-opacity': .7, class: 'dasar' }, g);
      if (putus) ln.classList.add('kedip');
      const tot = totalJalur(daftar, ka);
      if (!sederhana) {
        const dx = b.x - a.x, dy = b.y - a.y, pj = Math.hypot(dx, dy) || 1, nx = -dy / pj * 2.5, ny = dx / pj * 2.5;
        if (tot.b > 1000) el('line', { x1: a.x + nx, y1: a.y + ny, x2: b.x + nx, y2: b.y + ny, stroke: ALIR_KE_B, 'stroke-width': 2.6, class: 'alir', style: `--d:${lamaAlir(tot.b)}` }, g);
        if (tot.a > 1000) el('line', { x1: b.x - nx, y1: b.y - ny, x2: a.x - nx, y2: a.y - ny, stroke: ALIR_KE_A, 'stroke-width': 2.6, class: 'alir', style: `--d:${lamaAlir(tot.a)}` }, g);
      }
      const jmlVlan = daftar.reduce((x, t) => x + (t.vlan || []).length, 0);
      if (!sederhana || putus) labelLatar(lapLabel, (a.x + b.x) / 2, (a.y + b.y) / 2, `${n} jalur` + (jmlVlan ? ` · ${jmlVlan} VLAN` : '') + (putus ? ` · ${putus} putus` : '') + (sederhana ? '' : ` · ↓${bps(tot.a)} ↑${bps(tot.b)}`), putus ? WARNA.down : null);
      g.addEventListener('mouseenter', () => tampilkan({ ikat: daftar, ka }));
      g.addEventListener('mouseleave', lepas);
    });

    // ISP: garis ke router induk (trafik WAN, titik bergerak), garis tipis ke Internet
    data.simpul.filter(s => s.jenis === 'isp' && !wakil[s.id]).forEach(s => {
      const a = pos[s.lewat || s.induk], b = pos[s.id], c = pos.internet; // kabel ISP digambar ke perangkat tempat ia masuk
      if (b && c) el('line', { x1: b.x, y1: b.y, x2: c.x, y2: c.y, stroke: s.status === 'up' || s.status === 'peringatan' ? '#1e3a5f' : '#3b1d1d', 'stroke-width': 1.5, 'stroke-dasharray': '2 5' }, lapGaris);
      if (!a || !b) return;
      const siaga = s.peran === 'backup' && !(s.wan && ((s.wan.in || 0) + (s.wan.out || 0)) > 64000);
      const g = el('g', { class: 'garis' }, lapGaris);
      el('line', { x1: a.x, y1: a.y, x2: b.x, y2: b.y, stroke: 'transparent', 'stroke-width': 14 }, g);
      const l = el('line', { x1: a.x, y1: a.y, x2: b.x, y2: b.y, stroke: WARNA[s.status] || WARNA.unknown, 'stroke-width': 2.5, 'stroke-opacity': .6, class: 'dasar' }, g);
      if (siaga) l.setAttribute('stroke-dasharray', '4 4');
      if (s.wan && s.status !== 'down' && !sederhana) {
        const dx = b.x - a.x, dy = b.y - a.y, pj = Math.hypot(dx, dy) || 1, nx = -dy / pj * 2, ny = dx / pj * 2;
        // WAN masuk = unduhan dari ISP ke router
        if ((s.wan.in || 0) > 1000) el('line', { x1: b.x + nx, y1: b.y + ny, x2: a.x + nx, y2: a.y + ny, stroke: ALIR_KE_A, 'stroke-width': 2.4, class: 'alir', style: `--d:${lamaAlir(s.wan.in)}` }, g);
        if ((s.wan.out || 0) > 1000) el('line', { x1: a.x - nx, y1: a.y - ny, x2: b.x - nx, y2: b.y - ny, stroke: ALIR_KE_B, 'stroke-width': 2.4, class: 'alir', style: `--d:${lamaAlir(s.wan.out)}` }, g);
        labelLatar(lapLabel, (a.x + b.x) / 2, (a.y + b.y) / 2, `↓${bps(s.wan.in)} ↑${bps(s.wan.out)}`);
      }
      g.addEventListener('mouseenter', () => tampilkan({ simpul: s }));
      g.addEventListener('mouseleave', lepas);
    });
    Object.entries(G).forEach(([n, a]) => {
      const isp = a.filter(s => s.jenis === 'isp'); const p = posGrup['g:' + n], c = pos.internet;
      if (!ciut.has(n) || !isp.length || !p || !c) return;
      const hidup = isp.some(s => s.status === 'up' || s.status === 'peringatan');
      el('line', { x1: p.x, y1: p.y, x2: c.x, y2: c.y, stroke: hidup ? '#1e3a5f' : '#3b1d1d', 'stroke-width': 1.5, 'stroke-dasharray': '2 5' }, lapGaris);
    });

    // node internet
    const inet = el('g', { class: 'simpul', 'data-id': 'internet', transform: `translate(${pos.internet.x},${pos.internet.y})` }, lapNode);
    const wi = data.internet === null ? WARNA.unknown : (data.internet ? WARNA.up : WARNA.down);
    el('ellipse', { rx: 70, ry: 27, fill: 'url(#kartu-bg)', stroke: wi, 'stroke-width': 2, class: 'kartu-node' }, inet);
    el('text', { y: -1, 'text-anchor': 'middle', class: 'nama' }, inet).textContent = data.internet === false ? 'INTERNET PUTUS' : 'Internet';
    const totIsp = data.simpul.filter(s => s.jenis === 'isp' && s.wan).reduce((x, s) => ({ i: x.i + (s.wan.in || 0), o: x.o + (s.wan.out || 0) }), { i: 0, o: 0 });
    el('text', { y: 14, 'text-anchor': 'middle', class: 'kecil' }, inet).textContent = `↓${bps(totIsp.i)} ↑${bps(totIsp.o)}`;
    inet.addEventListener('mouseenter', () => tampilkan(null));

    // node grup ciut
    Object.entries(G).forEach(([n, a]) => {
      const p = posGrup['g:' + n]; if (!ciut.has(n) || !p) return;
      const st = statusGrup(a), warna = WARNA[st] || WARNA.unknown;
      const r = a.filter(s => s.jenis !== 'isp'), bermasalah = r.filter(s => s.status === 'down' || s.status === 'terdampak');
      const g = el('g', { class: 'simpul', 'data-id': 'g:' + n, transform: `translate(${p.x},${p.y})` }, lapNode);
      if (bermasalah.length) el('rect', { x: -88, y: -33, width: 176, height: 66, rx: 15, fill: 'none', stroke: warna, 'stroke-width': 1.5, class: 'kedip' }, g);
      el('rect', { x: -74, y: -20, width: 156, height: 48, rx: 10, fill: 'none', stroke: warna, 'stroke-opacity': .35, 'stroke-width': 1.5 }, g);
      el('rect', { x: -80, y: -26, width: 160, height: 52, rx: 10, fill: 'url(#kartu-bg)', stroke: warna, 'stroke-width': 2.5, class: 'kartu-node' }, g);
      el('text', { y: -3, 'text-anchor': 'middle', class: 'nama' }, g).textContent = '▸ ' + potong(n, 18);
      el('text', { y: 13, 'text-anchor': 'middle', class: 'kecil' }, g).textContent = `${r.length} router` + (a.length > r.length ? ` · ${a.length - r.length} ISP` : '') + (bermasalah.length ? ` · ${bermasalah.length} DOWN` : '');
      g.addEventListener('mouseenter', () => tampilkan({ grup: n, anggota: a, status: st }));
      g.addEventListener('mouseleave', lepas);
    });

    data.simpul.forEach(s => {
      const p = pos[s.id]; if (!p || wakil[s.id]) return;
      const warna = WARNA[s.status] || WARNA.unknown;
      const g = el('g', { class: 'simpul', 'data-id': s.id, transform: `translate(${p.x},${p.y})` }, lapNode);
      if (sederhana) {
        // bulatan kecil + nama di bawah; huruf di dalam: C = core, D = distribusi, S = server
        const rr = s.jenis === 'isp' ? 13 : s.jenis === 'server' ? 15 : s.jenis === 'router_core' ? 24 : 20;
        if (s.status === 'down' || s.status === 'terdampak') el('circle', { r: rr + 6, fill: 'none', stroke: warna, 'stroke-width': 1.5, class: 'kedip' }, g);
        el('circle', { r: rr, fill: '#0f1b2e', stroke: s.jenis === 'server' ? '#38bdf8' : warna, 'stroke-width': s.jenis === 'router_core' ? 3 : 2, class: 'kartu-node', ...(s.peran === 'backup' ? { 'stroke-dasharray': '4 3' } : {}) }, g);
        if (s.jenis !== 'isp') el('text', { y: 5, 'text-anchor': 'middle', class: 'kecil', style: `fill:${s.jenis === 'server' ? '#38bdf8' : warna};font-size:14px;font-weight:700` }, g).textContent = s.jenis === 'router_core' ? 'C' : s.jenis === 'server' ? 'S' : 'D';
        el('text', { y: rr + 18, 'text-anchor': 'middle', class: 'nama nama-bawah', style: `font-size:${s.jenis === 'isp' ? 13 : 15}px` }, g).textContent = potong(s.nama, 22);
      } else if (s.jenis === 'isp') {
        el('rect', { x: -62, y: -17, width: 124, height: 34, rx: 17, fill: 'url(#kartu-bg)', stroke: warna, 'stroke-width': 2, class: 'kartu-node', ...(s.peran === 'backup' ? { 'stroke-dasharray': '5 3' } : {}) }, g);
        el('circle', { cx: -47, cy: 0, r: 4, fill: warna }, g);
        el('text', { x: -38, y: -2, class: 'nama', style: 'font-size:11.5px' }, g).textContent = potong(s.nama, 14);
        el('text', { x: -38, y: 11, class: 'kecil', style: 'font-size:9.5px' }, g).textContent = [s.peran === 'backup' ? 'backup' : 'utama', s.latensi != null ? Math.round(s.latensi) + 'ms' : null, s.inet ? (s.inet.ok ? 'inet ✓' : 'inet ✕') : null].filter(Boolean).join(' · ');
      } else if (s.jenis === 'server') {
        el('rect', { x: -50, y: -20, width: 100, height: 40, rx: 7, fill: 'url(#kartu-bg)', stroke: '#38bdf8', 'stroke-width': 2, class: 'kartu-node' }, g);
        el('text', { y: -2, 'text-anchor': 'middle', class: 'nama' }, g).textContent = potong(s.nama, 14);
        el('text', { y: 12, 'text-anchor': 'middle', class: 'kecil' }, g).textContent = 'server NMS';
      } else {
        // kartu router: nama, jenis + ping, bilah CPU & memori
        const W = 164, H = 58;
        if (s.status === 'down' || s.status === 'terdampak') el('rect', { x: -W / 2 - 6, y: -H / 2 - 6, width: W + 12, height: H + 12, rx: 14, fill: 'none', stroke: warna, 'stroke-width': 1.5, class: 'kedip' }, g);
        el('rect', { x: -W / 2, y: -H / 2, width: W, height: H, rx: 10, fill: 'url(#kartu-bg)', stroke: s.jenis === 'router_core' ? warna : '#2a3b55', 'stroke-width': s.jenis === 'router_core' ? 2 : 1.5, class: 'kartu-node' }, g);
        el('rect', { x: -W / 2, y: -H / 2 + 8, width: 4, height: H - 16, rx: 2, fill: warna }, g);
        el('text', { x: -W / 2 + 12, y: -H / 2 + 17, class: 'nama' }, g).textContent = potong(s.nama, 19);
        const ket = s.status === 'down' ? 'DOWN' : s.status === 'terdampak' ? 'TERDAMPAK' : [s.jenis === 'router_core' ? 'CORE' : 'DIST', s.latensi != null ? Math.round(s.latensi) + 'ms' : null, s.loss ? Math.round(s.loss) + '% loss' : null].filter(Boolean).join(' · ');
        el('text', { x: -W / 2 + 12, y: -H / 2 + 31, class: 'kecil', ...(s.status === 'down' || s.status === 'terdampak' ? { style: `fill:${warna};font-weight:600` } : {}) }, g).textContent = ket;
        const bilah = (x, label, v) => {
          const lebar = 62, warnaB = v == null ? '#334155' : v > 85 ? WARNA.down : v > 60 ? WARNA.peringatan : '#38bdf8';
          el('text', { x, y: H / 2 - 12, class: 'kecil', style: 'font-size:9px' }, g).textContent = `${label} ${v == null ? '–' : Math.round(v) + '%'}`;
          el('rect', { x, y: H / 2 - 8, width: lebar, height: 3.5, rx: 1.75, fill: '#1b2638' }, g);
          if (v != null) el('rect', { x, y: H / 2 - 8, width: Math.max(2, lebar * Math.min(100, v) / 100), height: 3.5, rx: 1.75, fill: warnaB }, g);
        };
        bilah(-W / 2 + 12, 'CPU', s.cpu); bilah(6, 'MEM', s.mem);
      }
      g.addEventListener('mouseenter', () => tampilkan({ simpul: s }));
      g.addEventListener('mouseleave', lepas);
    });
    document.getElementById('aksi-grup').hidden = !Object.keys(G).length;
  }

  // ---- panel info (kanan): isi mengikuti kursor; tanpa kursor = ringkasan jaringan
  let tundaLepas;
  function lepas() { clearTimeout(tundaLepas); if (sederhana) return tampilkan(null); tundaLepas = setTimeout(() => tampilkan(null), 1500); }
  function grafikMini(seri, warna, satuan) {
    const W = 290, H = 46, semua = seri.flatMap(x => x.data).filter(v => v != null);
    if (semua.length < 2) return '<div class="redup" style="font-size:11px">Grafik 1 jam muncul setelah beberapa putaran.</div>';
    const maks = Math.max(...semua, 1);
    const garis = seri.map((x, k) => {
      const n = x.data.length;
      const p = x.data.map((v, i) => v == null ? null : `${(i / Math.max(1, n - 1) * W).toFixed(1)},${(H - 2 - v / maks * (H - 6)).toFixed(1)}`).filter(Boolean).join(' ');
      return `<polyline points="${p}" fill="none" stroke="${warna[k]}" stroke-width="1.6"/>`;
    }).join('');
    return `<svg viewBox="0 0 ${W} ${H}" style="width:100%;height:${H}px;background:#0b1322;border-radius:6px">${garis}</svg><div class="redup" style="font-size:10.5px;display:flex;justify-content:space-between"><span>1 jam terakhir</span><span>puncak ${satuan(maks)}</span></div>`;
  }
  const baris = (k, v) => `<div class="baris"><span>${k}</span><span>${v}</span></div>`;
  const bulat = st => `<span class="bulat" style="background:${WARNA[st] || WARNA.unknown}"></span>`;
  const bilahHtml = (v) => v == null ? '' : `<div class="bilah"><i style="width:${Math.min(100, v)}%;background:${v > 85 ? WARNA.down : v > 60 ? WARNA.peringatan : '#38bdf8'}"></i></div>`;

  function isiInfo(x) {
    if (!x) return ringkasan();
    if (x.simpul) return infoSimpul(x.simpul);
    if (x.tautan) return infoTautan(x.tautan);
    if (x.ikat) return infoJalur(x.ikat, x.ka);
    if (x.grup) return `<h3>${bulat(x.status)} Grup ${esc(x.grup)}</h3><div class="sub">${x.anggota.length} perangkat · klik untuk membuka</div><div class="daftar-kecil">` + x.anggota.map(s => `<div><span>${bulat(s.status)} ${esc(s.nama)}</span><span class="redup mono">${s.latensi != null ? Math.round(s.latensi) + 'ms' : LABEL[s.status]}</span></div>`).join('') + '</div>';
    return '';
  }
  function tampilkan(x) {
    clearTimeout(tundaLepas);
    if (!data) return;
    if (x && geser) return;
    tunjuk = x;
    if (sederhana) {
      // mode sederhana: popup di dekat kursor, hilang saat kursor pergi
      if (!x) { popup.style.display = 'none'; return; }
      popup.innerHTML = isiInfo(x); popup.style.display = 'block'; posisiPopup();
      return;
    }
    panel.innerHTML = isiInfo(x);
  }

  function infoSimpul(s) {
    let h = `<h3>${bulat(s.status)} ${esc(s.nama)}</h3><div class="sub">${JENIS[s.jenis] || s.jenis}${s.grup ? ' · grup ' + esc(s.grup) : ''}${s.ip ? ' · <span class="mono">' + esc(s.ip) + '</span>' : ''}</div>`;
    h += baris('Status', `${LABEL[s.status] || s.status}${s.sejak ? ' sejak ' + esc(s.sejak) : ''}`);
    h += baris('Ping dari server', s.latensi != null ? `${s.latensi} ms · loss ${s.loss ?? 0}%` : '–');
    if (s.jenis === 'isp') {
      const induk = data.simpul.find(x => x.id === s.induk);
      h += baris('Peran', s.peran === 'backup' ? 'Backup' : 'Utama');
      h += baris('Router induk', induk ? esc(induk.nama) : '–');
      const lewat = s.lewat && data.simpul.find(x => x.id === s.lewat);
      if (lewat) h += baris('Kabel masuk lewat', esc(lewat.nama) + `<div class="redup" style="font-size:11px">diteruskan ke ${esc(induk ? induk.nama : 'router induk')}${s.wan && s.wan.vlan != null ? ' · VLAN ' + s.wan.vlan : ''}</div>`);
      if (s.inet) h += baris('Uji internet', s.inet.ok ? `OK · ${s.inet.ms ?? '–'} ms` : 'GAGAL');
      if (s.wan) {
        h += baris('Interface WAN', esc(s.wan.nama) + (s.wan.alias ? `<div class="redup" style="font-size:11px">${esc(s.wan.alias)}</div>` : ''));
        h += baris('Unduh / unggah', `${bpsPanjang(s.wan.in)} / ${bpsPanjang(s.wan.out)}`);
        h += '<div class="judul-kecil">Trafik WAN</div>' + grafikMini([{ data: (s.wan.riwayat || []).map(v => v[0]) }, { data: (s.wan.riwayat || []).map(v => v[1]) }], [ALIR_KE_A, ALIR_KE_B], bpsPanjang);
      }
    } else if (s.jenis !== 'server') {
      h += baris('Uptime', durasi(s.uptime));
      h += baris('CPU', s.cpu != null ? Math.round(s.cpu) + '%' + bilahHtml(s.cpu) : '–');
      h += baris('Memori', s.mem != null ? Math.round(s.mem) + '%' + bilahHtml(s.mem) : '–');
      if (s.snmp === false) h += baris('SNMP', '<span style="color:var(--down)">tidak menjawab</span>');
      const isp = data.simpul.filter(x => x.jenis === 'isp' && (x.induk === s.id || x.lewat === s.id));
      const namaP = id => (data.simpul.find(y => y.id === id) || {}).nama || '?';
      if (isp.length) h += '<div class="judul-kecil">ISP</div><div class="daftar-kecil">' + isp.map(x => `<div><span>${bulat(x.status)} ${esc(x.nama)} <span class="redup">${x.peran === 'backup' ? 'backup' : 'utama'}${x.lewat && x.lewat === s.id && x.induk !== s.id ? ' · kabel masuk sini → ' + esc(namaP(x.induk)) : x.lewat && x.induk === s.id ? ' · lewat ' + esc(namaP(x.lewat)) : ''}</span></span><span class="mono">${x.wan ? '↓' + bps(x.wan.in) + ' ↑' + bps(x.wan.out) : '–'}</span></div>`).join('') + '</div>';
      const link = data.tautan.filter(t => t.a === s.id || t.b === s.id);
      if (link.length) h += '<div class="judul-kecil">Link</div><div class="daftar-kecil">' + link.map(t => {
        const ke = t.a === s.id ? t.nama_b : t.nama_a, port = t.a === s.id ? t.if_a : t.if_b, r = arahLink(t);
        return `<div><span>${bulat(t.status === 'down' ? 'down' : t.status)} ${esc(ke || '?')}${port ? ` <span class="redup mono">${esc(port.nama)}</span>` : ''}</span><span class="mono">${t.status === 'down' ? 'PUTUS' : r ? '↓' + bps(r.keA) + ' ↑' + bps(r.keB) : '–'}</span></div>`;
      }).join('') + '</div>';
    }
    if ((s.riwayat_ping || []).length) h += '<div class="judul-kecil">Ping dari server (ms)</div>' + grafikMini([{ data: s.riwayat_ping }], ['#38bdf8'], v => Math.round(v) + ' ms');
    return h + '<div class="petunjuk">Klik node untuk membuka detail & grafik lengkap.</div>';
  }

  // rincian VLAN yang lewat sebuah link (hasil /interface/vlan router ujung)
  function daftarVlan(t) {
    const v = t.vlan || [];
    let h = '';
    if (v.length) h += `<div class="judul-kecil">Jalur VLAN (${v.length})</div><div class="daftar-kecil">` + v.map(x => {
      const i = x.a || x.b, putus = (x.a && x.a.oper === 2) || (x.b && x.b.oper === 2);
      return `<div><span>${bulat(putus ? 'down' : 'up')} <b class="mono">VLAN ${x.vlan}</b> <span class="redup mono">${esc(i.nama)}</span>${x.isp ? ` · ${esc(x.isp)}` : i.alias ? ` <span class="redup">${esc(i.alias)}</span>` : ''}</span><span class="mono">${putus ? 'down' : `↓${bps(i.in)} ↑${bps(i.out)}`}</span></div>`;
    }).join('') + '</div>';
    if ((t.isp_lewat || []).length) h += baris('ISP lewat jalur ini', esc(t.isp_lewat.join(', ')));
    return h;
  }
  function infoJalur(daftar, ka) {
    const t0 = daftar[0], tot = totalJalur(daftar, ka), putus = daftar.filter(t => t.status === 'down').length;
    const nA = String(ka).startsWith('g:') ? String(ka).slice(2) : (String(t0.a) === String(ka) ? t0.nama_a : t0.nama_b);
    const nB = String(ka).startsWith('g:') ? '' : (String(t0.a) === String(ka) ? t0.nama_b : t0.nama_a);
    const jmlVlan = daftar.reduce((x, t) => x + (t.vlan || []).length, 0);
    let h = `<h3>${bulat(putus ? 'down' : 'up')} ${esc(nA)}${nB ? ' ↔ ' + esc(nB) : ''}</h3><div class="sub">${daftar.length} jalur${jmlVlan ? ' · ' + jmlVlan + ' VLAN' : ''}${putus ? ` · ${putus} putus` : ''}</div>`;
    h += baris('Total trafik', `↓${bpsPanjang(tot.a)} ↑${bpsPanjang(tot.b)}`);
    daftar.forEach(t => {
      const r = arahLink(t), i = t.if_a || t.if_b;
      h += `<div class="judul-kecil">${esc(t.label)}</div>`;
      h += baris(`${bulat(t.status === 'down' ? 'down' : t.status)} ${i ? '<span class="mono">' + esc(i.nama) + '</span>' + (i.vlan != null ? ' · VLAN ' + i.vlan : '') : 'tanpa interface'}`, t.status === 'down' ? '<span style="color:var(--down)">PUTUS</span>' : r ? `↓${bps(r.keA)} ↑${bps(r.keB)}` : '–');
      h += daftarVlan(t);
    });
    return h;
  }

  function infoTautan(t) {
    const r = arahLink(t), u = pakai(t), kap = t.kapasitas || (r && r.mbps);
    const st = t.status === 'down' ? 'down' : t.status;
    let h = `<h3>${bulat(st)} ${esc(t.nama_a || '?')} ↔ ${esc(t.nama_b || '?')}</h3><div class="sub">${t.jenis === 'uplink' ? 'Uplink' : 'Ring'}${t.label && t.label !== `${t.nama_a} ↔ ${t.nama_b}` ? ' · ' + esc(t.label) : ''}</div>`;
    h += baris('Status', `${t.status === 'down' ? 'PUTUS' : LABEL[t.status] || t.status}${t.sejak ? ' sejak ' + esc(t.sejak) : ''}`);
    const port = (nama, i) => baris('Port ' + esc(nama || '?'), i ? esc(i.nama) + (i.alias ? `<div class="redup" style="font-size:11px">${esc(i.alias)}</div>` : '') + (i.oper === 2 ? ' <span style="color:var(--down)">down</span>' : '') : '–');
    h += port(t.nama_a, t.if_a) + port(t.nama_b, t.if_b);
    h += baris('Kapasitas', kap ? kap + ' Mbps' : '–');
    if (r) {
      h += baris(`${esc(t.nama_a || 'A')} → ${esc(t.nama_b || 'B')}`, `<span style="color:${ALIR_KE_B}">${bpsPanjang(r.keB)}</span>`);
      h += baris(`${esc(t.nama_b || 'B')} → ${esc(t.nama_a || 'A')}`, `<span style="color:${ALIR_KE_A}">${bpsPanjang(r.keA)}</span>`);
      if (u != null) h += baris('Pemakaian', Math.round(u * 100) + '%' + bilahHtml(u * 100));
      const st = sumberTrafik(t), i = st && st.i, dariA = st && st.dariA;
      if (t.trafik) h += baris('Trafik diukur di', `${esc(t.trafik.di || '?')} · <span class="mono">${esc(t.trafik.nama)}</span>`);
      if (i && (i.riwayat || []).length) h += '<div class="judul-kecil">Trafik 1 jam</div>' + grafikMini([{ data: i.riwayat.map(v => dariA ? v[1] : v[0]) }, { data: i.riwayat.map(v => dariA ? v[0] : v[1]) }], [ALIR_KE_B, ALIR_KE_A], bpsPanjang);
    } else h += '<div class="petunjuk">Isi interface di Kelola → Link supaya trafik link ini terukur.</div>';
    h += daftarVlan(t);
    if (t.ping) h += baris('Ping antar router', t.ping.ok ? `${t.ping.ms} ms · loss ${t.ping.loss}%` : t.ping.ok === false ? '<span style="color:var(--down)">GAGAL</span>' : esc(t.ping.error || 'belum terukur'));
    return h + (t.url_if ? '<div class="petunjuk">Klik garis untuk grafik interface lengkap.</div>' : '');
  }

  function ringkasan() {
    const router = data.simpul.filter(s => s.jenis === 'router_core' || s.jenis === 'router_distribusi');
    const masalah = data.simpul.filter(s => s.jenis !== 'server' && ['down', 'terdampak', 'peringatan'].includes(s.status));
    const putus = data.tautan.filter(t => t.status === 'down');
    const sibuk = data.tautan.map(t => ({ t, u: pakai(t) })).filter(x => x.u != null).sort((a, b) => b.u - a.u).slice(0, 5);
    const isp = data.simpul.filter(s => s.jenis === 'isp' && s.wan).sort((a, b) => (b.wan.in || 0) - (a.wan.in || 0)).slice(0, 6);
    let h = `<h3>Ringkasan jaringan</h3><div class="sub">Data ${esc(data.diperbarui || '–')} · arahkan kursor ke router / link untuk detail</div>`;
    h += '<div class="judul-kecil">Perlu perhatian</div><div class="daftar-kecil">' + (masalah.length || putus.length
      ? masalah.map(s => `<div><span>${bulat(s.status)} ${esc(s.nama)}</span><span class="redup">${LABEL[s.status]}</span></div>`).join('') + putus.map(t => `<div><span>${bulat('down')} ${esc(t.label)}</span><span class="redup">putus</span></div>`).join('')
      : '<div><span class="redup">Semua normal</span></div>') + '</div>';
    if (sibuk.length) h += '<div class="judul-kecil">Link tersibuk</div><div class="daftar-kecil">' + sibuk.map(x => `<div><span>${esc(x.t.label)}</span><span class="mono">${Math.round(x.u * 100)}%</span></div>${bilahHtml(x.u * 100)}`).join('') + '</div>';
    if (isp.length) h += '<div class="judul-kecil">Trafik ISP</div><div class="daftar-kecil">' + isp.map(s => `<div><span>${bulat(s.status)} ${esc(s.nama)}</span><span class="mono">↓${bps(s.wan.in)} ↑${bps(s.wan.out)}</span></div>`).join('') + '</div>';
    h += `<div class="judul-kecil">Router</div><div class="daftar-kecil">` + router.slice().sort((a, b) => (b.cpu || 0) - (a.cpu || 0)).slice(0, 8).map(s => `<div><span>${bulat(s.status)} ${esc(s.nama)}</span><span class="mono redup">${s.latensi != null ? Math.round(s.latensi) + 'ms' : '–'} · cpu ${s.cpu != null ? Math.round(s.cpu) + '%' : '–'}</span></div>`).join('') + '</div>';
    return h;
  }

  function statBar() {
    const router = data.simpul.filter(s => s.jenis === 'router_core' || s.jenis === 'router_distribusi');
    const isp = data.simpul.filter(s => s.jenis === 'isp');
    const tot = isp.filter(s => s.wan).reduce((x, s) => ({ i: x.i + (s.wan.in || 0), o: x.o + (s.wan.out || 0) }), { i: 0, o: 0 });
    const ok = a => a.filter(s => s.status === 'up' || s.status === 'peringatan').length;
    const linkOk = data.tautan.filter(t => t.status !== 'down').length;
    const kartu = (lbl, nilai, warna) => `<div class="kartu"><div class="lbl">${lbl}</div><div class="nilai"${warna ? ` style="color:${warna}"` : ''}>${nilai}</div></div>`;
    document.getElementById('statbar').innerHTML =
      kartu('Router hidup', `${ok(router)}<small> / ${router.length}</small>`, ok(router) < router.length ? WARNA.down : null)
      + kartu('Link tersambung', `${linkOk}<small> / ${data.tautan.length}</small>`, linkOk < data.tautan.length ? WARNA.peringatan : null)
      + kartu('ISP aktif', `${ok(isp)}<small> / ${isp.length}</small>`, ok(isp) < isp.length ? WARNA.peringatan : null)
      + kartu('Trafik internet', `<span style="font-size:16px">↓${bpsPanjang(tot.i)} <small>↑${bpsPanjang(tot.o)}</small></span>`)
      + kartu('Kejadian berlangsung', data.kejadian_terbuka, data.kejadian_terbuka ? WARNA.down : null);
  }

  function anggotaGrup(n) { return daftarGrup()[n] || []; }
  function titikSvg(e) { const pt = svg.createSVGPoint(); pt.x = e.clientX; pt.y = e.clientY; const p = pt.matrixTransform(svg.getScreenCTM().inverse()); return { x: Math.round(p.x), y: Math.round(p.y) }; }
  svg.addEventListener('mousedown', e => {
    const g = e.target.closest('.simpul, .ruang'); if (!g) return;
    if (g.classList.contains('ruang') && !e.target.classList.contains('ruang-judul')) return; // hanya judul room yang aktif
    const id = g.dataset.id;
    geser = { id, pindah: false, mulai: titikSvg(e) };
    if (id.startsWith('g:') || id.startsWith('r:')) {
      geser.anggota = anggotaGrup(id.slice(2)).map(s => String(s.id)).filter(i => pos[i]);
      geser.awal = Object.fromEntries(geser.anggota.map(i => [i, { ...pos[i] }]));
    }
    e.preventDefault();
  });
  window.addEventListener('mousemove', e => {
    if (!geser || !BOLEH) return;
    const t = titikSvg(e);
    if (!geser.pindah && Math.hypot(t.x - geser.mulai.x, t.y - geser.mulai.y) < 4) return;
    geser.pindah = true;
    if (geser.anggota) {
      const dx = t.x - geser.mulai.x, dy = t.y - geser.mulai.y;
      geser.anggota.forEach(i => { pos[i] = { x: geser.awal[i].x + dx, y: geser.awal[i].y + dy }; });
    } else pos[geser.id] = t;
    gambar();
  });
  window.addEventListener('mouseup', () => {
    if (!geser) return;
    const g = geser; geser = null;
    if (!g.pindah) {
      if (g.id.startsWith('g:')) { ciut.delete(g.id.slice(2)); simpanCiut(); gambar(); return; }
      if (g.id.startsWith('r:')) { ciut.add(g.id.slice(2)); simpanCiut(); gambar(); return; }
      const s = data.simpul.find(x => String(x.id) === g.id); if (s) location.href = s.url; return;
    }
    if (g.id === 'internet') { localStorage.setItem('nms-peta-internet', JSON.stringify(pos.internet)); return; }
    (g.anggota || [g.id]).forEach(i => berubah.add(i)); simpanPosisi();
  });
  document.getElementById('ciut-semua').addEventListener('click', () => { ciut = new Set(Object.keys(daftarGrup())); simpanCiut(); gambar(); });
  document.getElementById('buka-semua').addEventListener('click', () => { ciut.clear(); simpanCiut(); gambar(); });
  let tunda;
  function simpanPosisi() {
    clearTimeout(tunda);
    tunda = setTimeout(() => {
      const posisi = [...berubah].map(id => ({ id: +id, x: pos[id].x, y: pos[id].y }));
      berubah.clear();
      fetch(URL_POSISI, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF, Accept: 'application/json' }, body: JSON.stringify({ posisi }) });
    }, 600);
  }

  // gambar ulang dengan data terbaru; panel tetap menampilkan objek yang sedang ditunjuk
  function segarkan() {
    if (!data || geser || pan) return;
    gambar();
    statBar();
    if (tunjuk && tunjuk.simpul) tunjuk = { simpul: data.simpul.find(s => s.id === tunjuk.simpul.id) };
    if (tunjuk && tunjuk.tautan) tunjuk = { tautan: data.tautan.find(t => t.id === tunjuk.tautan.id) };
    tampilkan(tunjuk && (tunjuk.simpul || tunjuk.tautan) ? tunjuk : null);
  }

  // ---- mode live: trafik link & WAN ISP dari router tiap N detik (server membagi satu pembacaan untuk semua penonton)
  let liveDetik = 0, liveTimer = null, liveTerakhir = null, aktivitas = Date.now(), liveHenti = false, liveKet = '';
  function tandaLive() {
    if (!LIVE) return;
    const titik = document.getElementById('live-titik'), info = document.getElementById('live-info');
    const jalan = liveDetik && !liveHenti && !document.hidden;
    titik.classList.toggle('nyala', !!(jalan && liveTerakhir && liveTerakhir.siap));
    info.textContent = !liveDetik ? 'trafik per 5 menit' : liveKet;
  }
  function jadwalLive(tunda) {
    clearTimeout(liveTimer);
    if (LIVE && liveDetik) liveTimer = setTimeout(tarikLive, tunda);
    tandaLive();
  }
  async function tarikLive() {
    if (!liveDetik) return tandaLive();
    if (document.hidden) { liveKet = 'jeda (tab tidak dilihat)'; return tandaLive(); } // lanjut saat tab dilihat lagi
    if (Date.now() - aktivitas > LIVE.henti_menit * 60000) { liveHenti = true; liveKet = `berhenti: tidak ada aktivitas ${LIVE.henti_menit} menit, gerakkan mouse untuk lanjut`; return tandaLive(); }
    try {
      const r = await fetch(URL_LIVE, { headers: { Accept: 'application/json', 'X-Idle-Ignore': '1' } });
      if (r.ok) {
        liveTerakhir = await r.json(); liveTerakhir.diterima = Date.now();
        const jam = new Date(liveTerakhir.waktu).toLocaleTimeString('id-ID');
        const gagal = liveTerakhir.gagal || [];
        liveKet = (liveTerakhir.siap ? `live ${jam}` : 'menyiapkan…') + (gagal.length ? ` · ${gagal.length} router tak menjawab` : '');
        document.getElementById('live-info').title = gagal.length ? 'SNMP tidak menjawab: ' + gagal.join(', ') : '';
        if (terapkanLive()) segarkan();
      } else if (r.status !== 429) liveKet = 'live tidak tersedia (' + r.status + ')';
    } catch (e) { liveKet = 'live gagal dimuat'; }
    jadwalLive(liveDetik * 1000);
  }
  // timpa trafik dari putaran 5 menit dengan angka live (selama hasil live masih baru)
  function terapkanLive() {
    if (!data || !liveDetik || !liveTerakhir || Date.now() - liveTerakhir.diterima > Math.max(30000, liveDetik * 3000)) return false;
    const L = liveTerakhir.interface || {};
    const pasang = i => { const v = i && L[i.id]; if (!v) return; if (v.in != null) i.in = v.in; if (v.out != null) i.out = v.out; };
    data.tautan.forEach(t => { pasang(t.if_a); pasang(t.if_b); pasang(t.trafik); if (t.if !== t.if_a && t.if !== t.if_b) pasang(t.if); (t.vlan || []).forEach(v => { pasang(v.a); pasang(v.b); }); });
    data.simpul.forEach(s => pasang(s.wan));
    return true;
  }
  if (LIVE) {
    const sel = document.getElementById('live-interval');
    const simpan = localStorage.getItem('nms-peta-live');
    liveDetik = simpan === null ? LIVE.bawaan : +simpan;
    if (liveDetik && !LIVE.pilihan.includes(liveDetik)) liveDetik = LIVE.bawaan;
    sel.value = String(liveDetik);
    sel.addEventListener('change', () => { liveDetik = +sel.value; localStorage.setItem('nms-peta-live', String(liveDetik)); liveHenti = false; aktivitas = Date.now(); liveKet = 'memuat…'; jadwalLive(0); });
    ['mousemove', 'keydown', 'wheel', 'click'].forEach(ev => window.addEventListener(ev, () => { aktivitas = Date.now(); if (liveHenti) { liveHenti = false; liveKet = 'memuat…'; jadwalLive(0); } }, { passive: true }));
    document.addEventListener('visibilitychange', () => { if (!document.hidden && liveDetik) jadwalLive(0); else tandaLive(); });
    liveKet = 'memuat…';
  }

  async function muat() {
    const r = await fetch(URL_DATA, { headers: { Accept: 'application/json', 'X-Idle-Ignore': '1' } });
    if (!r.ok) { document.getElementById('info').textContent = 'Gagal memuat data peta.'; return; }
    data = await r.json();
    tataLetak();
    terapkanLive();
    segarkan();
    const putus = data.tautan.filter(t => t.status === 'down');
    const masalah = data.simpul.some(s => s.jenis !== 'isp' && (s.status === 'down' || s.status === 'terdampak'));
    document.getElementById('banner').innerHTML = putus.length
      ? `<div class="pesan ${masalah ? 'gagal' : 'warn'}"><b>${masalah ? 'Link putus' : 'Ring terbuka, redundansi hilang'}:</b> ${putus.map(t => esc(t.label || 'link')).join(', ')}</div>` : '';
    const jmlGrup = Object.keys(daftarGrup()).length;
    document.getElementById('info').textContent = `${data.simpul.length} node · ${data.tautan.length} link · ${jmlGrup ? jmlGrup + ' grup · ' : ''}${data.kejadian_terbuka} kejadian berlangsung · data ${data.diperbarui || '–'} · diperbarui otomatis tiap 60 detik`;
  }
  muat().then(() => jadwalLive(0));
  setInterval(() => { if (!geser) muat(); }, 60000);
  window.addEventListener('resize', () => data && gambar());
})();
</script>
@endpush
