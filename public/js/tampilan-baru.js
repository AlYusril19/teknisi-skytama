/* Tampilan baru: ciutkan sidebar. Pilihan disimpan per perangkat; dibaca lebih awal di layouts/partials/tema_kepala supaya tidak berkedip. */
(function () {
  'use strict';
  const akar = document.documentElement, tombol = document.getElementById('sisiTombol');
  if (!tombol) return;
  function label() {
    const ciut = akar.hasAttribute('data-ciut');
    tombol.setAttribute('aria-expanded', String(!ciut));
    tombol.title = ciut ? 'Lebarkan menu samping' : 'Ciutkan menu samping';
    tombol.setAttribute('aria-label', tombol.title);
  }
  tombol.addEventListener('click', () => {
    const ciut = akar.toggleAttribute('data-ciut');
    try { localStorage.setItem('sisiCiut', ciut ? '1' : '0'); } catch (e) { /* penyimpanan diblokir: berlaku di halaman ini saja */ }
    label();
    setTimeout(() => window.dispatchEvent(new Event('resize')), 230); // grafik & peta menyesuaikan lebar baru
  });
  label();
})();
