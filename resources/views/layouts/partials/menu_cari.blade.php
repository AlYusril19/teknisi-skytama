{{-- Kotak cari menu sidebar (Des 2026): menyaring menu di sisi browser, tidak mengubah izin.
     Dipakai di layouts/app_sneat_admin. Menu yang tidak boleh dilihat memang tidak ada di HTML. --}}
<div class="menu-cari px-3 pt-1 pb-2">
  <div class="input-group input-group-sm input-group-merge">
    <span class="input-group-text"><i class="bx bx-search"></i></span>
    <input type="search" class="form-control" id="menuCari" placeholder="Cari menu…" aria-label="Cari menu" autocomplete="off">
  </div>
  <small class="text-muted d-none ms-1" id="menuCariKosong">Menu tidak ditemukan.</small>
</div>
@include('layouts.partials.menu_gaya')
<style>
  .menu-cari .input-group-text, .menu-cari .form-control { background-color: var(--tm-latar, #f5f5f9); border-color: transparent; }
  .menu-cari .form-control:focus { background-color: var(--tm-kartu, #fff); border-color: var(--bs-primary); }
  .menu-item.cari-sembunyi, .menu-header.cari-sembunyi { display: none !important; }
  .layout-menu-collapsed:not(.layout-menu-hover) .menu-cari { display: none; }
</style>
<script>
document.addEventListener('DOMContentLoaded', function () {
  const kotak = document.getElementById('menuCari');
  const akar = document.querySelector('#layout-menu .menu-inner');
  if (!kotak || !akar) return;
  const kosong = document.getElementById('menuCariKosong');
  const atas = Array.from(akar.children);
  const teks = (el) => (el.textContent || '').replace(/\s+/g, ' ').trim().toLowerCase();

  // menu aktif langsung terlihat walau sidebar panjang
  const aktif = akar.querySelector('.menu-sub .menu-item.active, :scope > .menu-item.active');
  if (aktif && aktif.getBoundingClientRect().top > window.innerHeight - 80) {
    aktif.scrollIntoView({ block: 'center' });
  }

  kotak.addEventListener('input', function () {
    const q = kotak.value.trim().toLowerCase();
    let ada = 0;
    atas.forEach(function (li) {
      if (!li.classList.contains('menu-item')) return;
      const sub = li.querySelectorAll('.menu-sub .menu-item');
      if (!q) {
        li.classList.remove('cari-sembunyi');
        sub.forEach(s => s.classList.remove('cari-sembunyi'));
        if (li.dataset.cariBuka) { li.classList.remove('open'); delete li.dataset.cariBuka; }
        return;
      }
      const judulCocok = teks(li.querySelector(':scope > .menu-link')).includes(q);
      let subCocok = 0;
      sub.forEach(function (s) {
        const cocok = judulCocok || teks(s).includes(q);
        s.classList.toggle('cari-sembunyi', !cocok);
        if (cocok) subCocok++;
      });
      const tampil = judulCocok || subCocok > 0;
      li.classList.toggle('cari-sembunyi', !tampil);
      if (tampil) ada++;
      if (tampil && sub.length && !li.classList.contains('open')) { li.classList.add('open'); li.dataset.cariBuka = '1'; }
    });
    // judul grup hanya tampil bila ada menu yang tampil di bawahnya
    let judul = null, isi = 0;
    const tutup = () => { if (judul) judul.classList.toggle('cari-sembunyi', !!q && isi === 0); };
    atas.forEach(function (li) {
      if (li.classList.contains('menu-header')) { tutup(); judul = li; isi = 0; }
      else if (li.classList.contains('menu-item') && !li.classList.contains('cari-sembunyi')) isi++;
    });
    tutup();
    kosong.classList.toggle('d-none', !q || ada > 0);
  });
  kotak.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') { kotak.value = ''; kotak.dispatchEvent(new Event('input')); }
    if (e.key === 'Enter') {
      e.preventDefault();
      if (!kotak.value.trim()) return;
      const pertama = Array.from(akar.querySelectorAll('a.menu-link:not(.menu-toggle)')).find(a => a.offsetParent !== null);
      if (pertama) window.location.href = pertama.href;
    }
  });
});
</script>
