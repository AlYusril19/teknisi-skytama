{{--
  Navbar bersama untuk layout admin, teknisi, dan mitra.
  Parameter:
    $profileRoute  route halaman profil (admin.create / teknisi.create / mitra.create)
    $searchAction  URL tujuan form pencarian
    $searchTitle   placeholder pencarian (opsional)
    $showBilling   tampilkan menu Billing di dropdown user (admin)
    $cariGlobal    true = pencarian global (admin), form laporan lama tidak dipakai
    $menuModul     data tombol pindah modul (admin, saklar menu_modul), null = tidak tampil
--}}
@php
  $avatarUrl = $userProfil ? config('api.base_url').'/storage/'.$userProfil : asset('sneat/assets/img/avatars/1.png');
@endphp
<nav
  class="layout-navbar container-xxl navbar navbar-expand-xl navbar-detached align-items-center bg-navbar-theme"
  id="layout-navbar"
>
  <div class="layout-menu-toggle navbar-nav align-items-xl-center me-3 me-xl-0 d-xl-none">
    <a class="nav-item nav-link px-0 me-xl-4" href="javascript:void(0)">
      <i class="bx bx-menu bx-sm"></i>
    </a>
  </div>

  <div class="navbar-nav-right d-flex align-items-center" id="navbar-collapse">
    @includeWhen(! empty($menuModul), 'layouts.partials.tombol_modul')
    <!-- Search -->
    @if (! empty($cariGlobal))
    @include('layouts.partials.cari_global')
    @else
    <form action="{{ $searchAction }}" method="GET" class="flex-grow-1 me-2">
      <div class="navbar-nav align-items-center">
        <div class="nav-item d-flex align-items-center w-100">
          <i class="bx bx-search fs-4 lh-0"></i>
          <input
            type="text"
            class="form-control border-0 shadow-none"
            placeholder="{{ $searchTitle ?? 'Cari laporan...' }}"
            aria-label="{{ $searchTitle ?? 'Cari laporan...' }}"
            name="search"
            value="{{ request('search') }}"
          />
        </div>
      </div>
    </form>
    @endif
    <!-- /Search -->

    <ul class="navbar-nav flex-row align-items-center ms-auto">
      <!-- Bantuan: membuka topik Panduan untuk halaman ini (config/panduan.php 'bantuan') -->
      @php
        try { $topikBantuan = \App\Services\Panduan::topikUntukRute(); } catch (\Throwable $e) { $topikBantuan = null; }
      @endphp
      <li class="nav-item me-1 me-xl-2">
        <a class="nav-link px-2" id="panduan-bantuan"
           href="{{ route('panduan.index') }}{{ $topikBantuan ? '#' . $topikBantuan : '' }}"
           title="{{ $topikBantuan ? 'Panduan halaman ini' : 'Panduan' }}" aria-label="{{ $topikBantuan ? 'Panduan halaman ini' : 'Panduan' }}">
          <i class="bx bx-help-circle bx-sm"></i>
        </a>
      </li>
      @if (\App\Services\Tema::gayaBaru())
        @if (\App\Services\Tema::aktif())
        <li class="nav-item dropdown mode-cepat">
          <a class="nav-link dropdown-toggle hide-arrow ikon-bulat" href="javascript:void(0);" data-bs-toggle="dropdown" aria-expanded="false" title="Mode terang / gelap" aria-label="Mode terang / gelap"><i class="bx bx-sun"></i></a>
          <ul class="dropdown-menu dropdown-menu-end">
            @foreach (['terang' => 'bx-sun', 'gelap' => 'bx-moon', 'sistem' => 'bx-desktop'] as $mode => $ikonMode)
              <li><button type="button" class="dropdown-item" data-tema-mode="{{ $mode }}"><i class="bx {{ $ikonMode }} me-2"></i>{{ \App\Services\Tema::PILIHAN['tema'][$mode] }}</button></li>
            @endforeach
          </ul>
        </li>
        @endif
        @includeWhen(! empty($cariGlobal), 'layouts.partials.pintasan')
      @endif
      <!-- Notifikasi -->
      <li class="nav-item dropdown-notifications navbar-dropdown dropdown me-2 me-xl-3">
        <a class="nav-link dropdown-toggle hide-arrow px-2" href="javascript:void(0);"
           data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false"
           id="notif-toggle" title="Notifikasi">
          <span class="position-relative d-inline-block">
            <i class="bx bx-bell bx-sm"></i>
            <span class="notif-bell-badge badge rounded-pill bg-danger d-none" id="notif-badge">0</span>
          </span>
        </a>
        <div class="dropdown-menu dropdown-menu-end notif-dropdown p-0">
          <div class="notif-header d-flex align-items-center justify-content-between px-3 py-2 border-bottom">
            <h6 class="mb-0">Notifikasi</h6>
            <button type="button" class="btn btn-sm btn-text-primary p-0 d-none" id="notif-read-all">
              Tandai semua dibaca
            </button>
          </div>
          <div class="notif-list" id="notif-list">
            <div class="notif-empty text-center text-muted py-4">
              <span class="spinner-border spinner-border-sm"></span>
            </div>
          </div>
          <a href="{{ route('notifikasi.pusat') }}" class="d-flex align-items-center justify-content-center gap-1 px-3 py-2 border-top small" id="notif-pusat">
            <i class="bx bx-history"></i> Lihat semua notifikasi
            <span class="badge rounded-pill bg-label-danger d-none" id="notif-riwayat-badge"></span>
          </a>
        </div>
      </li>
      <!--/ Notifikasi -->

      <!-- User -->
      <li class="nav-item navbar-dropdown dropdown-user dropdown">
        <a class="nav-link dropdown-toggle hide-arrow" href="javascript:void(0);" data-bs-toggle="dropdown">
          <div class="avatar avatar-online">
            <img src="{{ $avatarUrl }}" alt="Foto profil" class="w-px-40 h-px-40 rounded-circle object-fit-cover" />
          </div>
        </a>
        <ul class="dropdown-menu dropdown-menu-end">
          <li>
            <a class="dropdown-item" href="{{ route($profileRoute) }}">
              <div class="d-flex">
                <div class="flex-shrink-0 me-3">
                  <div class="avatar avatar-online">
                    <img src="{{ $avatarUrl }}" alt="Foto profil" class="w-px-40 h-px-40 rounded-circle object-fit-cover" />
                  </div>
                </div>
                <div class="flex-grow-1">
                  <span class="fw-semibold d-block">{{ $userName }}</span>
                  <small class="text-muted text-capitalize">{{ $userRole }}</small>
                </div>
              </div>
            </a>
          </li>
          <li><div class="dropdown-divider"></div></li>
          <li>
            <a class="dropdown-item" href="{{ route($profileRoute) }}">
              <i class="bx bx-user me-2"></i>
              <span class="align-middle">My Profile</span>
            </a>
          </li>
          @if (\App\Services\Tema::aktif())
            <li>
              <a class="dropdown-item" href="#" role="button" data-tema-buka>
                <i class="bx bx-palette me-2"></i>
                <span class="align-middle">Tampilan</span>
              </a>
            </li>
          @endif
          @if (!empty($showBilling))
            <li>
              <a class="dropdown-item" href="{{ route('pembayaran-admin.index') }}">
                <span class="d-flex align-items-center align-middle">
                  <i class="flex-shrink-0 bx bx-credit-card me-2"></i>
                  <span class="flex-grow-1 align-middle">Billing</span>
                  @if ($pembayaranCount > 0)
                    <span class="flex-shrink-0 badge badge-center rounded-pill bg-danger w-px-20 h-px-20">{{ $pembayaranCount }}</span>
                  @endif
                </span>
              </a>
            </li>
          @endif
          <li><div class="dropdown-divider"></div></li>
          <li>
            <a class="dropdown-item" href="{{ route('logout') }}"
               onclick="event.preventDefault(); document.getElementById('logout-form').submit();">
              <i class="bx bx-power-off me-2"></i>
              <span class="align-middle">Log Out</span>
            </a>
            <form id="logout-form" action="{{ route('logout') }}" method="POST" class="d-none">
              @csrf
            </form>
          </li>
        </ul>
      </li>
      <!--/ User -->
    </ul>
  </div>
</nav>
@if (\App\Services\Tema::gayaBaru())
<button type="button" class="sisi-tombol" id="sisiTombol" aria-controls="layout-menu" aria-label="Ciutkan menu samping"><i class="bx bx-chevron-left"></i></button>
<script src="{{ asset('js/tampilan-baru.js') }}?v={{ filemtime(public_path('js/tampilan-baru.js')) }}" defer></script>
@endif
@includeWhen(\App\Services\Tema::aktif(), 'layouts.partials.tema_panel')
{{-- tur Panduan: berjalan hanya bila dimulai dari halaman Panduan (sessionStorage) --}}
<script src="{{ asset('js/panduan-tur.js') }}?v=1" defer></script>
