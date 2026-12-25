{{-- Sidebar per modul: hanya menu modul yang sedang dibuka. Data: App\Services\MenuModul::untukLayout().
     Kotak cari menampilkan menu dari semua modul yang boleh dibuka role ini. --}}
<div class="menu-cari px-3 pt-1 pb-2">
  <div class="input-group input-group-sm input-group-merge">
    <span class="input-group-text"><i class="bx bx-search"></i></span>
    <input type="search" class="form-control" id="menuCari" placeholder="Cari di semua menu…" aria-label="Cari di semua menu" aria-controls="menuCariHasil" autocomplete="off">
  </div>
  <small class="text-muted d-none ms-1" id="menuCariKosong" role="status">Menu tidak ditemukan.</small>
</div>
<ul class="menu-cari-hasil list-unstyled px-3 mb-0" id="menuCariHasil" hidden>
  @foreach ($menuModul['cari'] as $m)
    <li data-kata="{{ $m['kata'] }}">
      <a href="{{ $m['url'] }}"><i class="bx {{ $m['ikon'] }}"></i><span class="nama">{{ $m['judul'] }}</span><small>{{ $m['modul'] }}</small></a>
    </li>
  @endforeach
</ul>

<ul class="menu-inner py-1" id="menuModul">
  @foreach ($menuModul['grup'] as $namaGrup => $isi)
    @if ($namaGrup !== '')
      <li class="menu-header small text-uppercase"><span class="menu-header-text">{{ $namaGrup }}</span></li>
    @endif
    @foreach ($isi as $m)
      <li class="menu-item {{ $m['aktif'] ? 'active' : '' }}">
        <a href="{{ $m['url'] }}" class="menu-link" @if ($m['aktif']) aria-current="page" @endif>
          <i class="menu-icon tf-icons bx {{ $m['ikon'] }}"></i>
          <div>{{ $m['judul'] }}</div>
          @if ($m['kunci'] === 'pesan')
            <span class="badge rounded-pill bg-danger ms-auto d-none" data-pesan-badge>0</span>
          @elseif ($m['jumlah'] > 0)
            <span class="badge rounded-pill bg-danger ms-auto" title="menunggu ditangani">{{ $m['jumlah'] }}</span>
          @endif
        </a>
      </li>
    @endforeach
  @endforeach
</ul>

@include('layouts.partials.menu_gaya')
<style>
  .menu-cari .input-group-text, .menu-cari .form-control { background-color: var(--tm-latar, #f5f5f9); border-color: transparent; }
  .menu-cari .form-control:focus { background-color: var(--tm-kartu, #fff); border-color: var(--bs-primary); }
  .menu-cari-hasil { overflow-y: auto; flex: 1 1 auto; }
  .menu-cari-hasil a { display: flex; align-items: center; gap: .6rem; padding: .55rem .75rem; border-radius: .375rem; color: var(--tm-teks, #697a8d); }
  .menu-cari-hasil a:hover, .menu-cari-hasil a:focus { background: rgba(var(--bs-primary-rgb), .1); color: var(--bs-primary); outline: none; }
  .menu-cari-hasil .nama { flex: 1; min-width: 0; }
  .menu-cari-hasil small { color: var(--tm-teks, #697a8d); }
  #menuModul[hidden], .menu-cari-hasil[hidden] { display: none !important; }
  .layout-menu-collapsed:not(.layout-menu-hover) :is(.menu-cari, .menu-cari-hasil) { display: none; }
</style>
<script>
document.addEventListener('DOMContentLoaded', function () {
  const kotak = document.getElementById('menuCari');
  const hasil = document.getElementById('menuCariHasil');
  const menu = document.getElementById('menuModul');
  const kosong = document.getElementById('menuCariKosong');
  if (!kotak || !hasil || !menu) return;
  const baris = Array.from(hasil.children);
  const tampil = () => baris.filter(b => !b.hidden).map(b => b.firstElementChild);

  function saring() {
    const kata = kotak.value.trim().toLowerCase().split(/\s+/).filter(Boolean);
    baris.forEach(b => { b.hidden = !kata.every(k => b.dataset.kata.includes(k)); });
    hasil.hidden = !kata.length;
    menu.hidden = !!kata.length;
    kosong.classList.toggle('d-none', !kata.length || tampil().length > 0);
  }
  kotak.addEventListener('input', saring);
  kotak.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') { kotak.value = ''; saring(); }
    if (e.key === 'Enter') {
      e.preventDefault();
      if (kotak.value.trim() && tampil()[0]) window.location.href = tampil()[0].href;
    }
    if (e.key === 'ArrowDown' && !hasil.hidden && tampil()[0]) { e.preventDefault(); tampil()[0].focus(); }
  });
  hasil.addEventListener('keydown', function (e) {
    const daftar = tampil(), i = daftar.indexOf(document.activeElement);
    if (e.key === 'Escape') { kotak.value = ''; saring(); kotak.focus(); }
    if (e.key === 'ArrowDown') { e.preventDefault(); (daftar[i + 1] || daftar[i]).focus(); }
    if (e.key === 'ArrowUp') { e.preventDefault(); (daftar[i - 1] || kotak).focus(); }
  });
  if (kotak.value) saring(); // kembali lewat tombol Back: browser mengisi lagi kotaknya
});
</script>
