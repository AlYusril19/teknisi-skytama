{{--
  Pesan pribadi: tombol bulat di pojok kanan bawah + popup percakapan (portal admin & teknisi).
  Di halaman /pesan sendiri popup tidak dipasang (komponennya sudah tampil penuh).
  Buka percakapan dari mana saja: <a href="#" data-pesan-ke="{{ $userId }}">Kirim pesan</a> atau Pesan.buka(id).
--}}
@php
  $pesanAktif = \App\Services\PesanPribadi::bolehPakai();
@endphp
@if ($pesanAktif)
  <link rel="stylesheet" href="{{ asset('css/pesan.css') }}?v={{ filemtime(public_path('css/pesan.css')) }}">
  @unless (\Route::is('pesan.index'))
    <div class="pesan-popup" id="pesanPopup" role="dialog" aria-label="Pesan pribadi" hidden>
      <div class="pesan-app" data-mode="popup"></div>
    </div>
    <button type="button" class="pesan-fab" id="pesanFab" title="Pesan pribadi" aria-label="Pesan pribadi" aria-controls="pesanPopup" aria-expanded="false" data-pesan-fab>
      <i class="bx bx-chat"></i>
      <span class="badge rounded-pill bg-danger d-none" data-pesan-badge>0</span>
    </button>
  @endunless
  <script src="{{ asset('js/pesan.js') }}?v={{ filemtime(public_path('js/pesan.js')) }}"></script>
@endif
