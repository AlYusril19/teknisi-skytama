/* Pencarian navbar admin (layouts/partials/cari_global).
   Menu dicari langsung dari sidebar yang sudah ada di halaman (jadi otomatis sesuai izin), data dari server. */
(function () {
  'use strict';
  const dialog = document.getElementById('cariDialog');
  const buka = document.getElementById('cariBuka');
  if (!dialog || !buka || !dialog.showModal) return;

  const kotak = document.getElementById('cariKotak');
  const hasil = document.getElementById('cariHasil');
  const status = document.getElementById('cariStatus');
  const putar = document.getElementById('cariMemuat');
  const d = dialog.dataset;
  const KUNCI = 'cari-terakhir:' + d.pengguna;
  const MIN_DATA = 2, MIN_PELANGGAN = 3;
  const simpanan = new Map(); // hasil yang sudah pernah diambil selama halaman terbuka
  let menu = null, batal = null, jeda = null, pilih = 0, urut = 0;

  const rapi = (t) => (t || '').replace(/\s+/g, ' ').trim();
  const pecah = (t) => rapi(t).toLowerCase().split(' ').filter(Boolean);

  // ---------------------------------------------------------------- menu
  function daftarMenu() {
    if (menu) return menu;
    const modul = document.querySelectorAll('#menuCariHasil > li');
    if (modul.length) {
      menu = Array.from(modul, (li) => {
        const a = li.querySelector('a');
        return { url: a.href, judul: rapi(a.querySelector('.nama').textContent), ket: rapi(a.querySelector('small').textContent),
          ikon: (a.querySelector('.bx').className.match(/bx-[\w-]+/) || ['bx-link'])[0], kata: li.dataset.kata };
      });
    } else {
      menu = Array.from(document.querySelectorAll('#layout-menu .menu-inner a.menu-link:not(.menu-toggle)'))
        .filter((a) => /^https?:/.test(a.href))
        .map((a) => {
          const induk = a.closest('.menu-sub') && a.closest('.menu-sub').parentElement.querySelector(':scope > .menu-link');
          const judul = rapi((a.querySelector('div') || a).textContent), ket = induk ? rapi((induk.querySelector('div') || induk).textContent) : 'Menu';
          const ikon = a.querySelector('.menu-icon') || (induk && induk.querySelector('.menu-icon'));
          return { url: a.href, judul: judul, ket: ket, ikon: ((ikon && ikon.className.match(/bx-[\w-]+/)) || ['bx-link'])[0], kata: (judul + ' ' + ket).toLowerCase() };
        });
    }
    return menu;
  }

  /** Cocok semua kata; judul yang diawali kata pertama naik ke atas. */
  function saring(daftar, kata) {
    return daftar.filter((m) => kata.every((k) => (m.judul + ' ' + m.kata).toLowerCase().includes(k)))
      .map((m) => { const j = m.judul.toLowerCase(); return [j.startsWith(kata[0]) ? 0 : j.includes(kata[0]) ? 1 : 2, m]; })
      .sort((a, b) => a[0] - b[0]).map((x) => x[1]);
  }

  // ---------------------------------------------------------------- terakhir dibuka (hilang saat tab ditutup)
  function terakhir() { try { return JSON.parse(sessionStorage.getItem(KUNCI)) || []; } catch (e) { return []; } }
  function ingat(isi) {
    try { sessionStorage.setItem(KUNCI, JSON.stringify([isi].concat(terakhir().filter((t) => t.url !== isi.url)).slice(0, 5))); } catch (e) { /* penyimpanan penuh / diblokir */ }
  }

  // ---------------------------------------------------------------- tampilan
  function el(tag, kelas, teks) {
    const e = document.createElement(tag);
    if (kelas) e.className = kelas;
    if (teks) e.textContent = teks;
    return e;
  }
  /** Teks dengan kata yang dicari ditebalkan. Selalu lewat textContent, tidak pernah innerHTML. */
  function tebal(induk, teks, kata) {
    const pola = kata.map((k) => k.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')).join('|');
    (pola ? teks.split(new RegExp('(' + pola + ')', 'gi')) : [teks]).forEach((b, i) => { if (b) induk.append(i % 2 ? el('mark', '', b) : b); });
    return induk;
  }
  function kelompok(g, kata) {
    const bagian = el('div', 'cari-kelompok');
    bagian.setAttribute('role', 'group');
    bagian.setAttribute('aria-label', g.judul);
    const kepala = el('div', 'cari-judul', g.judul);
    bagian.append(kepala);
    g.isi.forEach((r) => {
      const a = el('a', 'cari-baris');
      a.href = r.url;
      a.id = 'cari-' + (urut++);
      a.setAttribute('role', 'option');
      a.tabIndex = -1;
      const ikon = r.ikon || g.ikon;
      a.append(el('i', 'bx ' + ikon));
      const isi = el('span', 'isi');
      isi.append(tebal(el('span', 'nama'), r.judul, kata));
      if (r.ket) isi.append(tebal(el('small'), r.ket, kata));
      a.append(isi);
      if (r.status) a.append(el('span', 'badge ' + r.warna, r.status));
      a.addEventListener('click', () => ingat({ url: r.url, judul: r.judul, ket: r.ket || g.judul, ikon: ikon }));
      bagian.append(a);
    });
    if (g.semua) {
      const a = el('a', 'cari-baris semua', 'Lihat semua di ' + g.judul);
      a.href = g.semua;
      a.id = 'cari-' + (urut++);
      a.setAttribute('role', 'option');
      a.tabIndex = -1;
      bagian.append(a);
    }
    return bagian;
  }
  const baris = () => Array.from(hasil.querySelectorAll('.cari-baris'));
  function tandai(i, gulir) {
    const b = baris();
    pilih = b.length ? (i + b.length) % b.length : 0;
    b.forEach((a, n) => { a.classList.toggle('aktif', n === pilih); a.setAttribute('aria-selected', n === pilih); });
    if (b[pilih]) { kotak.setAttribute('aria-activedescendant', b[pilih].id); if (gulir) b[pilih].scrollIntoView({ block: 'nearest' }); }
    else kotak.removeAttribute('aria-activedescendant');
  }
  /** Gambar ulang; pilihan user dipertahankan bila hasil server datang belakangan. */
  function gambar(daftar, kata) {
    const lama = baris()[pilih], url = pilih > 0 && lama ? lama.href : null;
    hasil.replaceChildren(...daftar.filter((g) => g.isi.length).map((g) => kelompok(g, kata)));
    const i = url ? baris().findIndex((a) => a.href === url) : 0;
    tandai(Math.max(0, i));
  }

  // ---------------------------------------------------------------- data
  function ambil(url, sinyal) {
    if (simpanan.has(url)) return Promise.resolve(simpanan.get(url));
    return fetch(url, { signal: sinyal, headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
      .then((r) => { if (!r.ok || r.redirected) throw new Error(r.status); return r.json(); })
      .then((j) => { simpanan.set(url, j); return j; });
  }
  function pelanggan(j, q) {
    const isi = (j.data || []).slice(0, 5).map((p) => ({ url: d.pelangganBuka.replace('__ID__', encodeURIComponent(p.id || p.kode)),
      judul: p.nama || p.kode || 'Pelanggan', ket: [p.kode, p.alias, p.desa, p.telepon].filter(Boolean).join(' · ') }));
    return { judul: 'Pelanggan', ikon: 'bx-user-pin', isi: isi, semua: j.total > isi.length ? d.pelangganSemua + '?q=' + encodeURIComponent(q) : null };
  }

  function cari() {
    const q = rapi(kotak.value), kata = pecah(q);
    clearTimeout(jeda);
    if (batal) batal.abort();
    putar.hidden = true;
    const aksi = JSON.parse(d.aksi || '[]');
    if (!kata.length) {
      const riwayat = terakhir();
      gambar([{ judul: 'Terakhir dibuka', ikon: 'bx-history', isi: riwayat }, { judul: 'Buat baru', isi: aksi },
        { judul: 'Menu', isi: riwayat.length ? [] : daftarMenu().slice(0, 6) }], []);
      status.textContent = '';
      return;
    }
    const lokal = [{ judul: 'Menu', isi: saring(daftarMenu(), kata).slice(0, 5) }, { judul: 'Buat baru', isi: saring(aksi, kata) }];
    const tugas = [];
    if (d.url && q.length >= MIN_DATA) tugas.push(['data', d.url + '?q=' + encodeURIComponent(q)]);
    if (d.pelanggan && q.length >= MIN_PELANGGAN) tugas.push(['pelanggan', d.pelanggan + '?q=' + encodeURIComponent(q)]);
    const dapat = {};
    let sisa = tugas.length, gagal = false;
    const tampil = () => {
      gambar(lokal.concat(dapat.pelanggan ? [dapat.pelanggan] : [], dapat.data || []), kata);
      putar.hidden = !sisa;
      status.textContent = gagal ? 'Sebagian data tidak bisa dimuat. Coba lagi sebentar.'
        : baris().length ? '' : sisa ? 'Mencari…'
        : d.url && q.length < MIN_DATA ? 'Ketik minimal ' + MIN_DATA + ' huruf.' : 'Tidak ada hasil untuk “' + q + '”. Coba kata lain, nama, desa, atau nomor.';
    };
    tampil();
    if (!tugas.length) return;
    const kendali = batal = new AbortController();
    jeda = setTimeout(() => tugas.forEach(([jenis, url]) => {
      ambil(url, kendali.signal)
        .then((j) => { dapat[jenis] = jenis === 'data' ? j.kelompok : pelanggan(j, q); })
        .catch((e) => { if (e.name !== 'AbortError') gagal = true; })
        .finally(() => { if (kendali.signal.aborted) return; sisa--; tampil(); });
    }), 200);
  }

  // ---------------------------------------------------------------- kejadian
  function tampilkan() {
    if (dialog.open) return;
    dialog.showModal();
    kotak.select();
    pilih = 0;
    cari();
  }
  buka.addEventListener('click', tampilkan);
  document.getElementById('cariTutup').addEventListener('click', () => dialog.close());
  dialog.addEventListener('close', () => { if (batal) batal.abort(); clearTimeout(jeda); });
  dialog.addEventListener('click', (e) => { if (e.target === dialog) dialog.close(); }); // klik di luar kotak
  kotak.addEventListener('input', () => { pilih = 0; cari(); });
  hasil.addEventListener('mousemove', (e) => { const a = e.target.closest('.cari-baris'); if (a && !a.classList.contains('aktif')) tandai(baris().indexOf(a)); });
  kotak.addEventListener('keydown', (e) => {
    if (e.isComposing) return;
    if (e.key === 'ArrowDown') { e.preventDefault(); tandai(pilih + 1, true); }
    else if (e.key === 'ArrowUp') { e.preventDefault(); tandai(pilih - 1, true); }
    else if (e.key === 'Escape') { e.preventDefault(); dialog.close(); }
    else if (e.key === 'Enter') {
      e.preventDefault();
      const a = baris()[pilih];
      if (a) a.dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true, ctrlKey: e.ctrlKey, metaKey: e.metaKey }));
    }
  });
  document.addEventListener('keydown', (e) => {
    const mengetik = e.target.closest && e.target.closest('input, textarea, select, [contenteditable="true"]');
    if ((e.ctrlKey || e.metaKey) && !e.shiftKey && !e.altKey && e.key.toLowerCase() === 'k') { e.preventDefault(); tampilkan(); }
    else if (e.key === '/' && !mengetik && !e.ctrlKey && !e.metaKey && !e.altKey && !document.querySelector('.modal.show, dialog[open]')) { e.preventDefault(); tampilkan(); }
  });
})();
