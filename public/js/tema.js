/* Panel Atur Tampilan (layouts/partials/tema_panel). Pilihan langsung diterapkan ke <html>, lalu disimpan; atribut dari server yang
   dipakai akhirnya. Warna turunan dihitung di App\Services\Tema saja, supaya pratinjau selalu sama dengan halaman berikutnya. */
(function () {
  'use strict';
  const panel = document.getElementById('temaPanel');
  if (!panel || !panel.show) return;
  const akar = document.documentElement, status = document.getElementById('temaStatus'), warna = document.getElementById('temaWarna');
  const reset = document.getElementById('temaBawaan'), bawaan = JSON.parse(panel.dataset.bawaan), PESAN = status.textContent;
  let pasti = JSON.parse(panel.dataset.awal), antre = {}, jalan = false, jeda = null, pembuka = null;
  const tampil = {}; // pilihan terakhir yang diklik

  /** CSS tema dimuat saat pertama diperlukan. */
  function css() {
    let l = document.getElementById('temaCss');
    if (l) return l.siap || Promise.resolve();
    l = document.createElement('link');
    l.rel = 'stylesheet';
    l.id = 'temaCss';
    l.href = panel.dataset.css;
    l.siap = new Promise((ok, gagal) => { l.onload = ok; l.onerror = () => { l.remove(); gagal(new Error('css')); }; });
    document.head.append(l);
    return l.siap;
  }
  const lebarBerubah = () => setTimeout(() => window.dispatchEvent(new Event('resize')), 230); // grafik & peta menyesuaikan
  function tandai() {
    reset.classList.toggle('berubah', Object.keys(bawaan).some((k) => pasti.isi[k] !== bawaan[k]) || (!!panel.querySelector('[name=menu]') && akar.hasAttribute('data-ciut')));
  }
  function terapkan(j) {
    Object.entries(j.atribut).forEach(([k, v]) => akar.setAttribute(k, v));
    panel.querySelectorAll('input[type=radio]:not([name=menu])').forEach((r) => { r.checked = r.value === j.isi[r.name]; });
    panel.querySelector('[name=sisi]').checked = j.isi.sisi === 'gelap';
    warna.value = j.isi.warna;
    warna.parentElement.classList.toggle('dipakai', !panel.querySelector('input[name=warna]:checked'));
    pasti = j;
    tandai();
    lebarBerubah();
  }
  /** Satu permintaan pada satu waktu; perubahan selama menunggu digabung. */
  function kirim() {
    if (jalan || !Object.keys(antre).length) return;
    const data = antre;
    antre = {};
    jalan = true;
    status.textContent = 'Menyimpan…';
    Promise.all([css(), fetch(panel.dataset.url, { method: 'PUT', credentials: 'same-origin', body: JSON.stringify(data),
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': panel.dataset.token } })
      .then((r) => { if (!r.ok || r.redirected) throw new Error(r.status); return r.json(); })])
      .then((h) => { if (Object.keys(antre).length) pasti = h[1]; else terapkan(h[1]); status.textContent = 'Tersimpan'; })
      .catch((e) => {
        if (!Object.keys(antre).length) terapkan(pasti); // kembali ke pilihan yang benar-benar tersimpan
        status.textContent = e.message === '419' ? 'Sesi berakhir. Muat ulang halaman lalu coba lagi.' : 'Gagal menyimpan. Periksa koneksi lalu coba lagi.';
      })
      .finally(() => { jalan = false; kirim(); });
  }
  function ubah(data, tunda) {
    Object.assign(antre, data);
    Object.assign(tampil, data);
    css().then(() => Object.keys(data).forEach((k) => { if (k in bawaan && k !== 'warna') akar.setAttribute('data-' + k, tampil[k]); })).catch(() => {});
    clearTimeout(jeda);
    jeda = setTimeout(kirim, tunda || 0);
  }

  /* menu samping: keadaan yang sama dengan tombol ciut (tampilan-baru.js) */
  function menu() {
    const ciut = akar.hasAttribute('data-ciut');
    panel.querySelectorAll('[name=menu]').forEach((r) => { r.checked = (r.value === 'ciut') === ciut; });
    tandai();
  }
  const ciutkan = (ciut) => { if (akar.hasAttribute('data-ciut') !== ciut) document.getElementById('sisiTombol')?.click(); };
  new MutationObserver(menu).observe(akar, { attributes: true, attributeFilter: ['data-ciut'] });

  function buka(e) {
    e.preventDefault();
    if (panel.open) return tutup();
    pembuka = e.currentTarget;
    status.textContent = PESAN;
    menu();
    panel.show();
    css().catch(() => {});
  }
  function tutup() {
    panel.close();
    if (pembuka) (pembuka.offsetParent || pembuka.classList.contains('tema-tombol') ? pembuka : document.querySelector('.tema-tombol')).focus();
  }
  document.querySelectorAll('[data-tema-buka]').forEach((a) => a.addEventListener('click', buka));
  document.querySelectorAll('[data-tema-mode]').forEach((b) => b.addEventListener('click', () => ubah({ tema: b.dataset.temaMode })));
  document.getElementById('temaTutup').addEventListener('click', tutup);
  panel.addEventListener('keydown', (e) => { if (e.key === 'Escape') { e.stopPropagation(); tutup(); } });
  panel.addEventListener('change', (e) => {
    const i = e.target;
    if (i.name === 'menu') ciutkan(i.value === 'ciut');
    else if (i.name === 'sisi') ubah({ sisi: i.checked ? 'gelap' : 'terang' });
    else if (i.type === 'radio') ubah({ [i.name]: i.value });
  });
  warna.addEventListener('input', () => ubah({ warna: warna.value }, 150));
  reset.addEventListener('click', () => { antre = {}; ciutkan(false); ubah({ bawaan: true }); });
  menu();
})();
