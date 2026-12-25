{{-- Tombol pindah modul di navbar admin. Buka/tutup, Esc, klik di luar, dan tombol panah ditangani dropdown Bootstrap. --}}
@php $info = $menuModul['info']; @endphp
<div class="dropdown tombol-modul me-2 me-sm-3">
  <button type="button" class="btn btn-outline-secondary dropdown-toggle hide-arrow" id="tombolModul" data-bs-toggle="dropdown" data-bs-display="static" aria-expanded="false"
          aria-label="Modul {{ $info['nama'] }}. Pindah modul{{ $menuModul['lain'] ? ', ' . $menuModul['lain'] . ' pekerjaan menunggu di modul lain' : '' }}">
    <i class="bx {{ $info['ikon'] }} text-{{ $info['warna'] }}"></i>
    <span class="nama">{{ $info['nama'] }}</span>
    @if ($menuModul['lain'] > 0)
      <span class="badge rounded-pill bg-danger" title="menunggu di modul lain" data-modul-lain>{{ $menuModul['lain'] > 99 ? '99+' : $menuModul['lain'] }}</span>
    @endif
    <i class="bx bx-chevron-down panah"></i>
  </button>
  <ul class="dropdown-menu" aria-labelledby="tombolModul">
    @foreach ($menuModul['daftar'] as $kode => $m)
      <li>
        <a class="dropdown-item {{ $kode === $menuModul['modul'] ? 'active' : '' }}" href="{{ $m['url'] }}" data-modul="{{ $kode }}" @if ($kode === $menuModul['modul']) aria-current="true" @endif>
          <span class="avatar avatar-sm flex-shrink-0"><span class="avatar-initial rounded bg-label-{{ $m['warna'] }}"><i class="bx {{ $m['ikon'] }}"></i></span></span>
          <span class="isi"><span class="d-block fw-semibold">{{ $m['nama'] }}</span><small>{{ $m['ket'] }}</small></span>
          @if ($m['jumlah'] > 0)<span class="badge rounded-pill bg-danger" title="menunggu ditangani">{{ $m['jumlah'] }}</span>@endif
        </a>
      </li>
    @endforeach
  </ul>
</div>
<style>
  .tombol-modul { flex: none; }
  .tombol-modul > .btn { display: inline-flex; align-items: center; gap: .4rem; min-height: 40px; padding: .35rem .65rem; border-color: var(--tm-garis, #d9dee3); color: var(--tm-judul, #566a7f); font-weight: 600; }
  .tombol-modul > .btn:hover, .tombol-modul > .btn:focus, .tombol-modul > .btn.show { background: var(--tm-latar, #f5f5f9); border-color: var(--tm-garis, #c3cad2); color: var(--tm-judul, #384551); }
  .tombol-modul > .btn .bx { font-size: 1.2rem; }
  .tombol-modul .dropdown-menu { width: 330px; max-width: calc(100vw - 2.5rem); max-height: calc(100vh - 110px); overflow-y: auto; padding: .4rem; margin-top: .4rem; }
  .tombol-modul .dropdown-item { display: flex; align-items: center; gap: .75rem; padding: .55rem .65rem; border-radius: .375rem; white-space: normal; min-height: 52px; }
  .tombol-modul .dropdown-item .isi { flex: 1; min-width: 0; line-height: 1.3; }
  .tombol-modul .dropdown-item small { color: var(--tm-teks, #697a8d); }
  @media (max-width: 349.98px) { .tombol-modul > .btn .nama { display: none; } }
  /* HP: ruang bar atas sempit. Angka menempel di pojok tombol. */
  @media (max-width: 575.98px) {
    .navbar-nav-right:has(> .tombol-modul) { min-width: 0; }
    .tombol-modul { flex: 0 1 auto; min-width: 0; position: static; }
    .tombol-modul .dropdown-menu { left: 0; right: 0; width: auto; max-width: none; }
    .tombol-modul > .btn { position: relative; max-width: 100%; padding: .35rem .5rem; }
    .tombol-modul > .btn .nama { overflow: hidden; text-overflow: ellipsis; }
    .tombol-modul > .btn .badge { position: absolute; top: -.45rem; right: -.45rem; }
    .tombol-modul .panah { display: none; }
    .layout-menu-toggle:has(+ .navbar-nav-right .tombol-modul) { margin-right: .5rem !important; }
    .tombol-modul ~ ul { flex: none; margin-left: 0 !important; }
    .tombol-modul ~ ul > .nav-item { margin-right: 0 !important; }
    .tombol-modul ~ ul > .nav-item > .nav-link { padding-left: .3rem !important; padding-right: .3rem !important; }
    .tombol-modul ~ ul .dropdown-user > .nav-link .avatar { width: 34px; height: 34px; }
    .tombol-modul ~ ul .dropdown-user > .nav-link .avatar img { width: 34px !important; height: 34px !important; }
  }
</style>
<script>
  // Esc dari dalam daftar: fokus kembali ke tombolnya (pemakai keyboard tidak kehilangan posisi)
  document.querySelector('.tombol-modul').addEventListener('hide.bs.dropdown', function (e) {
    if (!e.clickEvent && this.querySelector('.dropdown-menu').contains(document.activeElement)) setTimeout(function () { document.getElementById('tombolModul').focus(); }, 0);
  });
</script>
