/*
 * Popup foto: tautan <a data-foto href="URL foto"> dibuka di atas halaman, bukan di tab baru.
 *  - Foto dalam satu [data-foto-grup] bisa digeser (tombol, panah keyboard, atau usap).
 *  - Tutup: tombol X, ketuk di luar foto, Esc, atau tombol kembali di HP (halaman & isian tetap).
 *  - Browser lama tanpa <dialog>: tautan bekerja biasa.
 */
(function () {
  'use strict';
  if (!window.HTMLDialogElement || window.FotoPopup) return;
  window.FotoPopup = true;
  let d, img, info, daftar = [], i = 0, adaRiwayat = false;

  const tombol = (kelas, teks, label, aksi) => {
    const b = document.createElement('button');
    b.type = 'button'; b.className = 'foto-popup-' + kelas; b.textContent = teks; b.setAttribute('aria-label', label);
    b.addEventListener('click', aksi);
    return b;
  };

  function tampil(ke) {
    i = (ke + daftar.length) % daftar.length;
    info.textContent = 'Memuat foto…';
    img.hidden = true;
    img.src = daftar[i].href;
  }

  // tidak menunggu event 'close': browser bisa menundanya, sehingga entri riwayat tertinggal
  function tutup(lewatKembali) {
    if (d.open) d.close();
    img.removeAttribute('src');
    const mundur = adaRiwayat && !lewatKembali;
    adaRiwayat = false;
    if (mundur) history.back();
  }

  function siapkan() {
    d = document.createElement('dialog');
    d.className = 'foto-popup'; d.setAttribute('aria-label', 'Foto');
    img = document.createElement('img'); img.alt = 'Foto';
    info = document.createElement('div'); info.className = 'foto-popup-info'; info.setAttribute('role', 'status');
    img.addEventListener('load', () => { img.hidden = false; info.textContent = daftar.length > 1 ? (i + 1) + ' dari ' + daftar.length : ''; });
    img.addEventListener('error', () => { if (d.open) {
      // mis. HEIC dari iPhone: browser tidak bisa menampilkannya, berkasnya tetap bisa dibuka / diunduh
      const a = document.createElement('a'); a.href = daftar[i].href; a.target = '_blank'; a.rel = 'noopener'; a.textContent = 'Buka berkas';
      info.replaceChildren('Foto tidak bisa ditampilkan. ', a);
    } });
    d.append(img, info, tombol('tutup', '×', 'Tutup', () => tutup()),
      tombol('mundur', '‹', 'Foto sebelumnya', () => tampil(i - 1)), tombol('maju', '›', 'Foto berikutnya', () => tampil(i + 1)));
    d.addEventListener('click', (e) => { if (e.target === d) tutup(); });
    d.addEventListener('cancel', (e) => { e.preventDefault(); tutup(); }); // Esc
    d.addEventListener('keydown', (e) => {
      if (daftar.length > 1 && e.key === 'ArrowLeft') tampil(i - 1);
      if (daftar.length > 1 && e.key === 'ArrowRight') tampil(i + 1);
    });
    let x = null;
    d.addEventListener('touchstart', (e) => { x = e.touches.length === 1 ? e.touches[0].clientX : null; }, { passive: true });
    d.addEventListener('touchend', (e) => {
      if (x === null || daftar.length < 2) return;
      const geser = e.changedTouches[0].clientX - x;
      if (Math.abs(geser) > 50) tampil(i + (geser < 0 ? 1 : -1));
    });
    d.addEventListener('close', () => { if (!d.open) tutup(); }); // ditutup langsung oleh browser (tombol kembali Android)
    window.addEventListener('popstate', () => { if (d.open) tutup(true); });
    document.body.appendChild(d);
  }

  document.addEventListener('click', (e) => {
    const a = e.target.closest('a[data-foto]');
    if (!a || e.ctrlKey || e.metaKey || e.shiftKey) return;
    e.preventDefault();
    if (!d) siapkan();
    const grup = a.closest('[data-foto-grup]');
    daftar = grup ? Array.from(grup.querySelectorAll('a[data-foto]')) : [a];
    d.classList.toggle('foto-popup-satu', daftar.length < 2);
    d.showModal();
    history.pushState({ fotoPopup: 1 }, '');
    adaRiwayat = true;
    tampil(daftar.indexOf(a));
  });
})();
