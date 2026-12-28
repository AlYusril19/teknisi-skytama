<!DOCTYPE html>

<!-- =========================================================
* Sneat - Bootstrap 5 HTML Admin Template - Pro | v1.0.0
==============================================================

* Product Page: https://themeselection.com/products/sneat-bootstrap-html-admin-template/
* Created by: ThemeSelection
* Edited by: SkyTaMa
* License: You must have a valid license purchased in order to legally use the theme for your project.
* Copyright ThemeSelection (https://themeselection.com)

=========================================================
 -->
<!-- beautify ignore:start -->
<html
  lang="en"
  class="light-style layout-menu-fixed"
  dir="ltr"
  data-theme="theme-default"
  data-assets-path="{{ asset('sneat') }}/assets/"
  data-template="vertical-menu-template-free"{!! \App\Services\Tema::html() !!}
>
  <head>
    <meta charset="utf-8" />
    <meta
      name="viewport"
      content="width=device-width, initial-scale=1.0, user-scalable=no, minimum-scale=1.0, maximum-scale=1.0"
    />

    <title>@yield('title', judulHalaman()) | Laporan Kerja Teknisi</title>

    <meta name="description" content="" />

    <!-- Favicon -->
    <link rel="icon" type="image/x-icon" href="{{ asset('sneat') }}/assets/img/favicon/favicon.ico" />
    {{-- web bisa ditambahkan ke layar utama HP (wajib di iPhone untuk notifikasi push absensi) --}}
    <link rel="manifest" href="{{ asset('manifest.json') }}" />
    <link rel="apple-touch-icon" href="{{ asset('img/pwa-192.png') }}" />
    <meta name="apple-mobile-web-app-capable" content="yes" />
    <meta name="theme-color" content="#696cff" />

    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link
      href="https://fonts.googleapis.com/css2?family=Public+Sans:ital,wght@0,300;0,400;0,500;0,600;0,700;1,300;1,400;1,500;1,600;1,700&display=swap"
      rel="stylesheet"
    />

    <!-- Icons. Uncomment required icon fonts -->
    <link rel="stylesheet" href="{{ asset('sneat') }}/assets/vendor/fonts/boxicons.css" />

    <!-- Core CSS -->
    <link rel="stylesheet" href="{{ asset('sneat/assets/vendor/css/core.css') }}?v={{ filemtime(public_path('sneat/assets/vendor/css/core.css')) }}" class="template-customizer-core-css" />
    {{-- <link rel="stylesheet" href="{{ asset('sneat') }}/assets/vendor/css/core.css" class="template-customizer-core-css" /> --}}
    <link rel="stylesheet" href="{{ asset('sneat') }}/assets/vendor/css/theme-default.css" class="template-customizer-theme-css" />
    <link rel="stylesheet" href="{{ asset('sneat') }}/assets/css/demo.css" />
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ filemtime(public_path('css/app.css')) }}" />

    <!-- Vendors CSS -->
    <link rel="stylesheet" href="{{ asset('sneat') }}/assets/vendor/libs/perfect-scrollbar/perfect-scrollbar.css" />
    <link rel="stylesheet" href="{{ asset('sneat') }}/assets/vendor/libs/select2/select2.css" />


    <!-- Page CSS -->
    @include('assets.css.main_css')
    @include('layouts.partials.tema_kepala')

    <!-- Helpers -->
    <script src="{{ asset('sneat') }}/assets/vendor/js/helpers.js"></script>

    <!--! Template customizer & Theme config files MUST be included after core stylesheets and helpers.js in the <head> section -->
    <!--? Config:  Mandatory theme config file contain global vars & default theme options, Set your preferred theme option in this file.  -->
    <script src="{{ asset('sneat') }}/assets/js/config.js"></script>
  </head>

  <body>
    <!-- Layout wrapper -->
    <div class="layout-wrapper layout-content-navbar">
      <div class="layout-container">
        <!-- Menu -->

        <aside id="layout-menu" class="layout-menu menu-vertical menu bg-menu-theme">
          <div class="app-brand demo">
            <a href="{{ \App\Services\HakAkses::halamanAwal(session('user_role')) ?? url('/') }}" class="app-brand-link">
              <span class="app-brand-logo demo">
                <svg
                  width="25"
                  viewBox="0 0 25 42"
                  version="1.1"
                  xmlns="http://www.w3.org/2000/svg"
                  xmlns:xlink="http://www.w3.org/1999/xlink"
                >
                  <defs>
                    <path
                      d="M13.7918663,0.358365126 L3.39788168,7.44174259 C0.566865006,9.69408886 -0.379795268,12.4788597 0.557900856,15.7960551 C0.68998853,16.2305145 1.09562888,17.7872135 3.12357076,19.2293357 C3.8146334,19.7207684 5.32369333,20.3834223 7.65075054,21.2172976 L7.59773219,21.2525164 L2.63468769,24.5493413 C0.445452254,26.3002124 0.0884951797,28.5083815 1.56381646,31.1738486 C2.83770406,32.8170431 5.20850219,33.2640127 7.09180128,32.5391577 C8.347334,32.0559211 11.4559176,30.0011079 16.4175519,26.3747182 C18.0338572,24.4997857 18.6973423,22.4544883 18.4080071,20.2388261 C17.963753,17.5346866 16.1776345,15.5799961 13.0496516,14.3747546 L10.9194936,13.4715819 L18.6192054,7.984237 L13.7918663,0.358365126 Z"
                      id="path-1"
                    ></path>
                    <path
                      d="M5.47320593,6.00457225 C4.05321814,8.216144 4.36334763,10.0722806 6.40359441,11.5729822 C8.61520715,12.571656 10.0999176,13.2171421 10.8577257,13.5094407 L15.5088241,14.433041 L18.6192054,7.984237 C15.5364148,3.11535317 13.9273018,0.573395879 13.7918663,0.358365126 C13.5790555,0.511491653 10.8061687,2.3935607 5.47320593,6.00457225 Z"
                      id="path-3"
                    ></path>
                    <path
                      d="M7.50063644,21.2294429 L12.3234468,23.3159332 C14.1688022,24.7579751 14.397098,26.4880487 13.008334,28.506154 C11.6195701,30.5242593 10.3099883,31.790241 9.07958868,32.3040991 C5.78142938,33.4346997 4.13234973,34 4.13234973,34 C4.13234973,34 2.75489982,33.0538207 2.37032616e-14,31.1614621 C-0.55822714,27.8186216 -0.55822714,26.0572515 -4.05231404e-15,25.8773518 C0.83734071,25.6075023 2.77988457,22.8248993 3.3049379,22.52991 C3.65497346,22.3332504 5.05353963,21.8997614 7.50063644,21.2294429 Z"
                      id="path-4"
                    ></path>
                    <path
                      d="M20.6,7.13333333 L25.6,13.8 C26.2627417,14.6836556 26.0836556,15.9372583 25.2,16.6 C24.8538077,16.8596443 24.4327404,17 24,17 L14,17 C12.8954305,17 12,16.1045695 12,15 C12,14.5672596 12.1403557,14.1461923 12.4,13.8 L17.4,7.13333333 C18.0627417,6.24967773 19.3163444,6.07059163 20.2,6.73333333 C20.3516113,6.84704183 20.4862915,6.981722 20.6,7.13333333 Z"
                      id="path-5"
                    ></path>
                  </defs>
                  <g id="g-app-brand" stroke="none" stroke-width="1" fill="none" fill-rule="evenodd">
                    <g id="Brand-Logo" transform="translate(-27.000000, -15.000000)">
                      <g id="Icon" transform="translate(27.000000, 15.000000)">
                        <g id="Mask" transform="translate(0.000000, 8.000000)">
                          <mask id="mask-2" fill="white">
                            <use xlink:href="#path-1"></use>
                          </mask>
                          <use fill="#696cff" xlink:href="#path-1"></use>
                          <g id="Path-3" mask="url(#mask-2)">
                            <use fill="#696cff" xlink:href="#path-3"></use>
                            <use fill-opacity="0.2" fill="#FFFFFF" xlink:href="#path-3"></use>
                          </g>
                          <g id="Path-4" mask="url(#mask-2)">
                            <use fill="#696cff" xlink:href="#path-4"></use>
                            <use fill-opacity="0.2" fill="#FFFFFF" xlink:href="#path-4"></use>
                          </g>
                        </g>
                        <g
                          id="Triangle"
                          transform="translate(19.000000, 11.000000) rotate(-300.000000) translate(-19.000000, -11.000000) "
                        >
                          <use fill="#696cff" xlink:href="#path-5"></use>
                          <use fill-opacity="0.2" fill="#FFFFFF" xlink:href="#path-5"></use>
                        </g>
                      </g>
                    </g>
                  </g>
                </svg>
              </span>
              <span class="app-brand-text demo menu-text fw-bolder ms-2">E-Report</span>
            </a>

            <a href="javascript:void(0);" class="layout-menu-toggle menu-link text-large ms-auto d-block d-xl-none">
              <i class="bx bx-chevron-left bx-sm align-middle"></i>
            </a>
          </div>

          <div class="menu-inner-shadow"></div>

          {{-- menu per modul (saklar menu_modul): null = sidebar lama di bawah. Menambah menu: isi juga App\Services\MenuModul --}}
          @php $menuModul = \App\Services\MenuModul::untukLayout(); @endphp
          @if ($menuModul)
          @include('layouts.partials.menu_modul')
          @else
          @include('layouts.partials.menu_cari')

          <ul class="menu-inner py-1">
            {{-- menu tampil sesuai hak akses role (menu Role & Akses), lihat App\Services\HakAkses.
                 Urutan per fungsi, yang paling sering dipakai di atas:
                 Utama → Operasional → Keuangan → SDM & Kinerja → Divisi Magang → Master Data → Sistem → Akun Saya.
                 Judul kelompok hanya tampil bila ada menu di dalamnya. --}}
            @php
              $lihatOperasional = punyaIzin('work_order', 'tiket', 'laporan.approve', 'laporan.lihat', 'pelanggan.lihat') || (config('nms.aktif') && punyaIzin('nms.lihat', 'nms.kelola', 'nms.pelanggan.lihat', 'nms.pelanggan.kelola'));
              $lihatKeuangan = punyaIzin('penagihan', 'pembayaran', 'reimburse', 'rekening_bank');
              $lihatSdm = punyaIzin('gaji', 'shift', 'hari_libur', 'absen.setujui', 'absen.kelola');
              $superadmin = session('user_role') === 'superadmin';
              $lihatSdm = $lihatSdm || punyaIzin('performa.lihat');
              $lihatMaster = punyaIzin('biaya', 'kendaraan', 'jenis_pekerjaan', 'pengaturan_tagihan');
              $lihatSistem = punyaIzin('audit.lihat', 'sistem.status', 'pengaturan_tagihan') || $superadmin;
              $gangguanBelum = null;
              if (punyaIzin('tiket')) {
                  try { $gangguanBelum = \App\Models\GangguanJaringan::where('status', 'down')->whereNull('tindakan')->where(fn ($w) => $w->whereNull('jadwal_at')->orWhere('jadwal_at', '<=', now()))->count(); } catch (\Throwable $e) { $gangguanBelum = null; }
              }
              $aduanTerbuka = null;
              if (punyaIzin('penagihan')) {
                  try { $aduanTerbuka = \App\Models\AduanMitra::whereIn('status', ['baru', 'diproses'])->count(); } catch (\Throwable $e) { $aduanTerbuka = null; }
              }
              // laporan menunggu approval (badge menu Laporan Kerja)
              $laporanPending = 0;
              if (punyaIzin('laporan.approve')) {
                  try { $laporanPending = \App\Models\LaporanKerja::where('status', 'pending')->count(); } catch (\Throwable $e) { $laporanPending = 0; }
              }
              try { $kpiSaya = \App\Services\Kpi\SkemaKpi::dinilai(session('user_id')); } catch (\Throwable $e) { $kpiSaya = false; }
              try { $jadwalSaya = \App\Services\JadwalKerja::punyaJadwal((int) session('user_id')); } catch (\Throwable $e) { $jadwalSaya = false; }
              // absensi: menu staf hanya saat saklar aktif; menu admin tetap tampil agar area & saklar bisa disiapkan
              try { $absenAktif = \App\Services\Absensi::aktif(); $absenSiap = \App\Services\Absensi::siap(); } catch (\Throwable $e) { $absenAktif = $absenSiap = false; }
              try { $absenSaya = $absenAktif && \App\Services\Absensi::wajib((int) session('user_id')); } catch (\Throwable $e) { $absenSaya = false; }
            @endphp

            {{-- ============ UTAMA ============ --}}
            {{-- C6: Beranda Kerja untuk semua role admin; Dashboard (grafik & ringkasan) untuk izin dashboard --}}
            <li class="menu-item {{ \Route::is('beranda-kerja') ? 'active' : '' }}">
              <a href="{{ route('beranda-kerja') }}" class="menu-link" title="Daftar pekerjaan yang perlu ditangani">
                <i class="menu-icon tf-icons bx bx-list-check"></i>
                <div>Beranda Kerja</div>
              </a>
            </li>
            @if (punyaIzin('dashboard'))
            <li class="menu-item {{ \Route::is('admin.index') ? 'active' : '' }}">
              <a href="{{ route('admin.index') }}" class="menu-link" title="Grafik & ringkasan kinerja">
                <i class="menu-icon tf-icons bx bx-line-chart"></i>
                <div>Dashboard</div>
              </a>
            </li>
            @endif
            @if (\App\Services\PesanPribadi::bolehPakai())
            <li class="menu-item {{ \Route::is('pesan.*') ? 'active' : '' }}">
              <a href="{{ route('pesan.index') }}" class="menu-link">
                <i class="menu-icon tf-icons bx bx-chat"></i>
                <div>Pesan</div>
                <span class="badge rounded-pill bg-danger ms-auto d-none" data-pesan-badge>0</span>
              </a>
            </li>
            @endif

            {{-- ============ OPERASIONAL: pekerjaan harian lapangan & pelanggan ============ --}}
            @if ($lihatOperasional)
            <li class="menu-header small text-uppercase"><span class="menu-header-text"><i class="bx bx-wrench me-1"></i>Operasional</span></li>
            @if (punyaIzin('laporan.approve', 'laporan.lihat'))
            <li class="menu-item {{ \Route::is('laporan-admin.*') || \Route::is('tagihan-laporan.*') ? 'active open' : '' }}">
              <a href="javascript:void(0);" class="menu-link menu-toggle">
                <i class="menu-icon tf-icons bx bx-notepad"></i>
                <div>Laporan Kerja</div>
                @if ($laporanPending > 0)<span class="badge rounded-pill bg-warning ms-auto me-3" title="menunggu approval">{{ $laporanPending }}</span>@endif
              </a>
              <ul class="menu-sub">
                @if (punyaIzin('laporan.approve'))
                <li class="menu-item {{ \Route::is('laporan-admin.create') ? 'active' : '' }}">
                  <a href="{{ route('laporan-admin.create') }}" class="menu-link">
                    <div>Menunggu Approval</div>
                    @if ($laporanPending > 0)<span class="badge rounded-pill bg-warning ms-auto">{{ $laporanPending }}</span>@endif
                  </a>
                </li>
                @endif
                @if (punyaIzin('laporan.lihat'))
                <li class="menu-item {{ \Route::is('laporan-admin.index') || \Route::is('laporan-admin.show') || \Route::is('tagihan-laporan.*') ? 'active' : '' }}">
                  <a href="{{ route('laporan-admin.index') }}" class="menu-link">
                    <div>Riwayat Laporan</div>
                  </a>
                </li>
                @endif
              </ul>
            </li>
            @endif
            @if (punyaIzin('work_order'))
            <li class="menu-item {{ \Route::is('work-order.*') ? 'active' : '' }}">
              <a href="{{ route('work-order.index') }}" class="menu-link">
                <i class="menu-icon tf-icons bx bx-task"></i>
                <div>Work Order</div>
              </a>
            </li>
            @php
              try { $bookingMenunggu = \App\Models\BookingMitra::tersedia() ? \App\Models\BookingMitra::where('status', 'menunggu')->count() : 0; } catch (\Throwable $e) { $bookingMenunggu = 0; }
            @endphp
            <li class="menu-item {{ \Route::is('booking-admin.*') ? 'active' : '' }}">
              <a href="{{ route('booking-admin.index') }}" class="menu-link">
                <i class="menu-icon tf-icons bx bx-calendar-plus"></i>
                <div>Booking Mitra</div>
                @if ($bookingMenunggu > 0)
                  <span class="badge rounded-pill bg-danger ms-auto">{{ $bookingMenunggu }}</span>
                @endif
              </a>
            </li>
            @endif
            @if (punyaIzin('tiket'))
            <li class="menu-item {{ \Route::is('tiket.*') ? 'active' : '' }}">
              <a href="{{ route('tiket.index') }}" class="menu-link">
                <i class="menu-icon tf-icons bx bx-support"></i>
                <div>Tiket Pelanggan</div>
              </a>
            </li>
            @if ($gangguanBelum !== null)
            <li class="menu-item {{ \Route::is('gangguan.*') ? 'active' : '' }}">
              <a href="{{ route('gangguan.index') }}" class="menu-link">
                <i class="menu-icon tf-icons bx bx-wifi-off"></i>
                <div>Gangguan Jaringan</div>
                @if ($gangguanBelum > 0)<span class="badge rounded-pill bg-danger ms-auto" title="belum ditindak">{{ $gangguanBelum }}</span>@endif
              </a>
            </li>
            @endif
            @endif
            @if (config('nms.aktif') && punyaIzin('nms.lihat', 'nms.kelola', 'nms.pelanggan.lihat', 'nms.pelanggan.kelola'))
            <li class="menu-item {{ \Route::is('nms.*') ? 'active' : '' }}">
              <a href="{{ punyaIzin('nms.lihat', 'nms.kelola') ? route('nms.index') : route('nms.pppoe') }}" class="menu-link">
                <i class="menu-icon tf-icons bx bx-radar"></i>
                <div>Monitoring Jaringan (NMS)</div>
              </a>
            </li>
            @endif
            @if (punyaIzin('pelanggan.lihat'))
            <li class="menu-item {{ \Route::is('pelanggan-billing.*') ? 'active' : '' }}">
              <a href="{{ route('pelanggan-billing.index') }}" class="menu-link">
                <i class="menu-icon tf-icons bx bx-user-pin"></i>
                <div>Pelanggan Billing</div>
              </a>
            </li>
            @endif
            @endif

            {{-- ============ KEUANGAN: tagihan mitra, pembayaran, reimburse ============ --}}
            @if ($lihatKeuangan)
            <li class="menu-header small text-uppercase"><span class="menu-header-text"><i class="bx bx-wallet me-1"></i>Keuangan</span></li>
            @if (punyaIzin('penagihan'))
            <li class="menu-item {{ \Route::is('penagihan-admin.*') ? 'active' : '' }}">
              <a href="{{ route('penagihan-admin.index') }}" class="menu-link">
                <i class="menu-icon tf-icons bx bx-receipt"></i>
                <div>Penagihan</div>
              </a>
            </li>
            @endif
            @if (punyaIzin('pembayaran'))
            <li class="menu-item {{ \Route::is('pembayaran-admin.*') ? 'active' : '' }}">
              <a href="{{ route('pembayaran-admin.index') }}" class="menu-link">
                <i class="menu-icon tf-icons bx bx-wallet"></i>
                <div>Pembayaran</div>
              </a>
            </li>
            @endif
            @if (punyaIzin('pembayaran', 'penagihan') && \App\Services\SaldoMitraLayanan::aktif())
            <li class="menu-item {{ \Route::is('saldo-mitra.*') ? 'active' : '' }}">
              <a href="{{ route('saldo-mitra.index') }}" class="menu-link">
                <i class="menu-icon tf-icons bx bx-coin-stack"></i>
                <div>Saldo Mitra</div>
              </a>
            </li>
            @endif
            @if ($aduanTerbuka !== null)
            <li class="menu-item {{ \Route::is('aduan.*') ? 'active' : '' }}">
              <a href="{{ route('aduan.index') }}" class="menu-link">
                <i class="menu-icon tf-icons bx bx-message-error"></i>
                <div>Aduan Mitra</div>
                @if ($aduanTerbuka > 0)<span class="badge rounded-pill bg-danger ms-auto" title="belum diputuskan">{{ $aduanTerbuka }}</span>@endif
              </a>
            </li>
            @endif
            @if (punyaIzin('reimburse'))
            <li class="menu-item {{ \Route::is('reimburse-admin.*') || \Route::is('pencairan-reimburse.*') ? 'active open' : '' }}">
              <a href="javascript:void(0);" class="menu-link menu-toggle">
                <i class="menu-icon tf-icons bx bx-gas-pump"></i>
                <div>Reimburse</div>
              </a>
              <ul class="menu-sub">
                <li class="menu-item {{ \Route::is('reimburse-admin.teknisi*') ? 'active' : '' }}">
                  <a href="{{ route('reimburse-admin.teknisi') }}" class="menu-link"><div>Klaim per Teknisi</div></a>
                </li>
                <li class="menu-item {{ \Route::is('reimburse-admin.index') ? 'active' : '' }}">
                  <a href="{{ route('reimburse-admin.index') }}" class="menu-link"><div>Pengajuan Reimburse</div></a>
                </li>
                <li class="menu-item {{ \Route::is('pencairan-reimburse.*') ? 'active' : '' }}">
                  <a href="{{ route('pencairan-reimburse.index') }}" class="menu-link"><div>Pencairan Reimburse</div></a>
                </li>
              </ul>
            </li>
            @endif
            @if (punyaIzin('penagihan') && \App\Models\LaporanKerja::adaKolomMitraLuar())
            <li class="menu-item {{ \Route::is('mitra-luar.*') ? 'active' : '' }}">
              <a href="{{ route('mitra-luar.index') }}" class="menu-link">
                <i class="menu-icon tf-icons bx bx-user-x"></i>
                <div>Mitra Tidak Terdaftar</div>
              </a>
            </li>
            @endif
            @if (punyaIzin('rekening_bank'))
            <li class="menu-item {{ \Route::is('rekening-bank.*') ? 'active' : '' }}">
              <a href="{{ route('rekening-bank.index') }}" class="menu-link">
                <i class="menu-icon tf-icons bx bx-credit-card-front"></i>
                <div>Rekening Bank</div>
              </a>
            </li>
            @endif
            @endif

            {{-- ============ SDM & KINERJA: absensi, jadwal kerja, KPI, gaji ============ --}}
            @if ($lihatSdm)
            <li class="menu-header small text-uppercase"><span class="menu-header-text"><i class="bx bx-group me-1"></i>SDM &amp; Kinerja</span></li>
            @if ($absenSiap && punyaIzin('absen.setujui', 'absen.kelola'))
            @php try { $jmlAbsenTunggu = punyaIzin('absen.setujui') ? \App\Models\Absensi::where(fn ($q) => $q->where('masuk_sah', 'menunggu')->orWhere('pulang_sah', 'menunggu'))->where('divisi', '!=', 'magang')->count() : 0; } catch (\Throwable $e) { $jmlAbsenTunggu = 0; } @endphp
            @php try { $jmlAbsenTunggu += punyaIzin('absen.setujui') && \App\Services\AbsenWajah::siap() ? \App\Models\AbsenWajah::where('status', 'menunggu')->where('divisi', '!=', 'magang')->count() : 0; } catch (\Throwable $e) { } @endphp
            @php try { if (punyaIzin('absen.setujui') && \App\Services\CatatanAbsen::siap()) { $jmlAbsenTunggu += \App\Models\AbsenIzin::where('status', 'menunggu')->where('divisi', '!=', 'magang')->count() + \App\Models\AbsenCatatan::where('status', 'diajukan')->where('divisi', '!=', 'magang')->count(); } } catch (\Throwable $e) { } @endphp
            <li class="menu-item {{ \Route::is('absensi.*') ? 'active' : '' }}">
              <a href="{{ route('absensi.index') }}" class="menu-link"><i class="menu-icon tf-icons bx bx-fingerprint"></i><div>Absensi</div>
                @if ($jmlAbsenTunggu)<span class="badge rounded-pill bg-warning ms-auto">{{ $jmlAbsenTunggu }}</span>@endif</a>
            </li>
            @endif
            @if (punyaIzin('shift', 'hari_libur'))
            <li class="menu-item {{ \Route::is('jadwal-kerja.*') || \Route::is('shift-kerja.*') || \Route::is('periode-kerja.*') || \Route::is('hari-libur.*') ? 'active open' : '' }}">
              <a href="javascript:void(0);" class="menu-link menu-toggle">
                <i class="menu-icon tf-icons bx bx-calendar-week"></i>
                <div>Jadwal &amp; Jam Kerja</div>
              </a>
              <ul class="menu-sub">
                @if (punyaIzin('shift'))
                <li class="menu-item {{ \Route::is('jadwal-kerja.*') ? 'active' : '' }}">
                  <a href="{{ route('jadwal-kerja.index') }}" class="menu-link"><div>Jadwal Kerja</div></a>
                </li>
                <li class="menu-item {{ \Route::is('shift-kerja.*') ? 'active' : '' }}">
                  <a href="{{ route('shift-kerja.index') }}" class="menu-link"><div>Shift Kerja</div></a>
                </li>
                <li class="menu-item {{ \Route::is('periode-kerja.*') ? 'active' : '' }}">
                  <a href="{{ route('periode-kerja.index') }}" class="menu-link"><div>Periode Kerja</div></a>
                </li>
                @endif
                @if (punyaIzin('hari_libur'))
                <li class="menu-item {{ \Route::is('hari-libur.*') ? 'active' : '' }}">
                  <a href="{{ route('hari-libur.index') }}" class="menu-link"><div>Hari Libur</div></a>
                </li>
                @endif
              </ul>
            </li>
            @endif
            @if (punyaIzin('performa.lihat'))
            <li class="menu-item {{ \Route::is('performa.*') ? 'active' : '' }}">
              <a href="{{ route('performa.index') }}" class="menu-link">
                <i class="menu-icon tf-icons bx bx-tachometer"></i>
                <div>Performa Teknisi</div>
              </a>
            </li>
            @endif
            @if (punyaIzin('gaji'))
            @php $jmlAjuan = \App\Services\DisiplinWorkOrder::siap() ? \App\Models\WorkOrderCatatan::where('status', 'diajukan')->whereNotIn('user_id', \App\Services\DivisiMagang::siap() ? \App\Services\DivisiMagang::anggota() : [])->count() : 0; @endphp
            <li class="menu-item {{ \Route::is('kpi.*') || \Route::is('kpi-skema.*') ? 'active open' : '' }}">
              <a href="javascript:void(0);" class="menu-link menu-toggle">
                <i class="menu-icon tf-icons bx bx-bar-chart-alt-2"></i>
                <div>KPI</div>
                @if ($jmlAjuan)<span class="badge badge-dot bg-warning ms-auto me-3" title="ada catatan disiplin diajukan"></span>@endif
              </a>
              <ul class="menu-sub">
                <li class="menu-item {{ \Route::is('kpi.*') && ! \Route::is('kpi.pengaturan*') && ! \Route::is('kpi.catatan*') ? 'active' : '' }}">
                  <a href="{{ route('kpi.index') }}" class="menu-link"><div>Nilai KPI Bulanan</div></a>
                </li>
                <li class="menu-item {{ \Route::is('kpi.catatan*') ? 'active' : '' }}">
                  <a href="{{ route('kpi.catatan') }}" class="menu-link"><div>Catatan Disiplin</div>@if ($jmlAjuan)<span class="badge rounded-pill bg-warning ms-auto">{{ $jmlAjuan }}</span>@endif</a>
                </li>
                <li class="menu-item {{ \Route::is('kpi-skema.*') ? 'active' : '' }}">
                  <a href="{{ route('kpi-skema.index') }}" class="menu-link"><div>Skema KPI</div></a>
                </li>
                <li class="menu-item {{ \Route::is('kpi.pengaturan*') ? 'active' : '' }}">
                  <a href="{{ route('kpi.pengaturan') }}" class="menu-link"><div>Pengaturan KPI</div></a>
                </li>
              </ul>
            </li>
            <li class="menu-item {{ \Route::is('gaji-default.*') || \Route::is('gaji-staff.*') || \Route::is('item-gaji.*') ? 'active open' : '' }}">
              <a href="javascript:void(0);" class="menu-link menu-toggle">
                <i class="menu-icon tf-icons bx bx-money"></i>
                <div>Gaji</div>
              </a>
              <ul class="menu-sub">
                <li class="menu-item {{ \Route::is('gaji-default.*') || \Route::is('gaji-staff.*') ? 'active' : '' }}">
                  <a href="{{ route('gaji-default.index') }}" class="menu-link"><div>Gaji Staff</div></a>
                </li>
                <li class="menu-item {{ \Route::is('item-gaji.*') ? 'active' : '' }}">
                  <a href="{{ route('item-gaji.index') }}" class="menu-link"><div>Item Gaji</div></a>
                </li>
              </ul>
            </li>
            @endif
            @endif

            {{-- ============ DIVISI MAGANG: dikelola admin magang, terpisah dari manajemen Skytama ============ --}}
            @php
              $lihatMagang = false; $kelolaMagang = false; $setujuiMagang = false; $userMagang = false; $jmlMagang = 0;
              try {
                  if (\App\Services\DivisiMagang::siap()) {
                      $superMagang = $superadmin || in_array('*', \App\Services\HakAkses::peran(session('user_role'))['izin'] ?? [], true);
                      // role berizin penuh (superadmin / owner) hanya melihat menu persetujuan, kecuali ia memang admin magang
                      $lihatMagang = punyaIzin('magang.divisi') && (! $superMagang || \App\Services\DivisiMagang::adalahAnggota(session('user_id')));
                      $kelolaMagang = $lihatMagang && \App\Services\DivisiMagang::bolehKelola();
                      $setujuiMagang = punyaIzin('magang.setujui') && ! \App\Services\DivisiMagang::adalahAnggota(session('user_id'));
                      $userMagang = \App\Services\DivisiMagang::bolehKelolaUser();
                      if ($setujuiMagang) {
                          $jmlMagang = \App\Models\MagangPengelola::where('status', 'menunggu')->count();
                      }
                  }
              } catch (\Throwable $e) {
                  $lihatMagang = $kelolaMagang = $setujuiMagang = $userMagang = false;
              }
            @endphp
            @php $pantauAbsenMagang = ($absenSiap ?? false) && \App\Services\DivisiMagang::siap() && punyaIzin('absen.pantau_magang') && ! \App\Services\DivisiMagang::adalahAnggota(session('user_id')); @endphp
            @if ($lihatMagang || $setujuiMagang || $userMagang || $pantauAbsenMagang)
            <li class="menu-header small text-uppercase"><span class="menu-header-text"><i class="bx bx-id-card me-1"></i>Divisi Magang</span></li>
            @if ($lihatMagang)
            <li class="menu-item {{ \Route::is('divisi-magang.index') ? 'active' : '' }}">
              <a href="{{ route('divisi-magang.index') }}" class="menu-link"><i class="menu-icon tf-icons bx bx-group"></i><div>Ringkasan Magang</div></a>
            </li>
            @endif
            @if ($kelolaMagang)
            <li class="menu-item {{ \Route::is('magang-jadwal.*') ? 'active' : '' }}">
              <a href="{{ route('magang-jadwal.index') }}" class="menu-link"><i class="menu-icon tf-icons bx bx-calendar-edit"></i><div>Jadwal & Cuti Magang</div></a>
            </li>
            <li class="menu-item {{ \Route::is('magang-kpi.*') && ! \Route::is('magang-kpi.catatan*') ? 'active' : '' }}">
              <a href="{{ route('magang-kpi.index') }}" class="menu-link"><i class="menu-icon tf-icons bx bx-bar-chart-alt-2"></i><div>KPI Magang</div></a>
            </li>
            <li class="menu-item {{ \Route::is('magang-kpi.catatan*') ? 'active' : '' }}">
              <a href="{{ route('magang-kpi.catatan') }}" class="menu-link"><i class="menu-icon tf-icons bx bx-error-circle"></i><div>Catatan Disiplin Magang</div></a>
            </li>
            @if ($absenSiap)
            <li class="menu-item {{ \Route::is('magang-absensi.*') ? 'active' : '' }}">
              <a href="{{ route('magang-absensi.index') }}" class="menu-link"><i class="menu-icon tf-icons bx bx-fingerprint"></i><div>Absensi Magang</div></a>
            </li>
            @endif
            @endif
            @if ($userMagang)
            <li class="menu-item {{ \Route::is('magang-user.*') ? 'active' : '' }}">
              <a href="{{ route('magang-user.index') }}" class="menu-link"><i class="menu-icon tf-icons bx bx-user-check"></i><div>User Magang</div></a>
            </li>
            @endif
            @if ($setujuiMagang)
            <li class="menu-item {{ \Route::is('divisi-magang.evaluasi') ? 'active' : '' }}">
              <a href="{{ route('divisi-magang.evaluasi') }}" class="menu-link"><i class="menu-icon tf-icons bx bx-check-shield"></i><div>Persetujuan & Evaluasi</div>
                @if ($jmlMagang)<span class="badge rounded-pill bg-warning ms-auto">{{ $jmlMagang }}</span>@endif</a>
            </li>
            @endif
            @if ($pantauAbsenMagang)
            <li class="menu-item {{ \Route::is('pantau-absensi-magang.*') ? 'active' : '' }}">
              <a href="{{ route('pantau-absensi-magang.index') }}" class="menu-link"><i class="menu-icon tf-icons bx bx-show"></i><div>Pantau Absensi Magang</div></a>
            </li>
            @endif
            @endif

            {{-- ============ MASTER DATA: tarif, jenis pekerjaan, kendaraan ============ --}}
            @if ($lihatMaster)
            <li class="menu-header small text-uppercase"><span class="menu-header-text"><i class="bx bx-data me-1"></i>Master Data</span></li>
            @if (punyaIzin('biaya', 'pengaturan_tagihan'))
            <li class="menu-item {{ \Route::is('biaya-admin.*') || \Route::is('pengaturan-tagihan.*') ? 'active open' : '' }}">
              <a href="javascript:void(0);" class="menu-link menu-toggle">
                <i class="menu-icon tf-icons bx bx-purchase-tag"></i>
                <div>Tarif &amp; Tagihan</div>
              </a>
              <ul class="menu-sub">
                @if (punyaIzin('biaya'))
                <li class="menu-item {{ \Route::is('biaya-admin.*') ? 'active' : '' }}">
                  <a href="{{ route('biaya-admin.index') }}" class="menu-link"><div>Biaya Customer</div></a>
                </li>
                @endif
                @if (punyaIzin('pengaturan_tagihan'))
                <li class="menu-item {{ \Route::is('pengaturan-tagihan.*') ? 'active' : '' }}">
                  <a href="{{ route('pengaturan-tagihan.index') }}" class="menu-link"><div>Pengaturan Tagihan</div></a>
                </li>
                @endif
              </ul>
            </li>
            @endif
            @if (punyaIzin('jenis_pekerjaan'))
            <li class="menu-item {{ \Route::is('jenis-pekerjaan.*') ? 'active' : '' }}">
              <a href="{{ route('jenis-pekerjaan.index') }}" class="menu-link">
                <i class="menu-icon tf-icons bx bx-category"></i>
                <div>Jenis Pekerjaan</div>
              </a>
            </li>
            @endif
            @if (punyaIzin('kendaraan'))
            <li class="menu-item {{ \Route::is('kendaraan.*') ? 'active' : '' }}">
              <a href="{{ route('kendaraan.index') }}" class="menu-link">
                <i class="menu-icon tf-icons bx bx-car"></i>
                <div>Kendaraan</div>
              </a>
            </li>
            @endif
            @endif

            {{-- ============ SISTEM: akses, integrasi, log, server ============ --}}
            @if ($lihatSistem)
            <li class="menu-header small text-uppercase"><span class="menu-header-text"><i class="bx bx-cog me-1"></i>Sistem</span></li>
            @if (punyaIzin('pengaturan_tagihan'))
            <li class="menu-item {{ \Route::is('pengaturan-umum.*') ? 'active' : '' }}">
              <a href="{{ route('pengaturan-umum.index') }}" class="menu-link">
                <i class="menu-icon tf-icons bx bx-cog"></i>
                <div>Pengaturan Umum</div>
              </a>
            </li>
            @endif
            @if ($superadmin)
            <li class="menu-item {{ \Route::is('peran.*') ? 'active' : '' }}">
              <a href="{{ route('peran.index') }}" class="menu-link">
                <i class="menu-icon tf-icons bx bx-shield-quarter"></i>
                <div>Role &amp; Akses</div>
              </a>
            </li>
            <li class="menu-item {{ \Route::is('integrasi-finance.*') ? 'active' : '' }}">
              <a href="{{ route('integrasi-finance.index') }}" class="menu-link">
                <i class="menu-icon tf-icons bx bx-plug"></i>
                <div>Integrasi Finance</div>
              </a>
            </li>
            @endif
            @if (punyaIzin('audit.lihat'))
            <li class="menu-item {{ \Route::is('audit-log.*') ? 'active' : '' }}">
              <a href="{{ route('audit-log.index') }}" class="menu-link">
                <i class="menu-icon tf-icons bx bx-history"></i>
                <div>Audit Log</div>
              </a>
            </li>
            @endif
            @if (punyaIzin('sistem.status'))
            <li class="menu-item {{ \Route::is('status-server.*') ? 'active' : '' }}">
              <a href="{{ route('status-server.index') }}" class="menu-link">
                <i class="menu-icon tf-icons bx bx-server"></i>
                <div>Status Server</div>
              </a>
            </li>
            @endif
            @endif

            {{-- ============ AKUN SAYA ============ --}}
            <li class="menu-header small text-uppercase"><span class="menu-header-text"><i class="bx bx-user-circle me-1"></i>Akun Saya</span></li>
            @if ($kpiSaya)
            <li class="menu-item {{ \Route::is('kpi-saya-admin.*') ? 'active' : '' }}">
              <a href="{{ route('kpi-saya-admin.index') }}" class="menu-link">
                <i class="menu-icon tf-icons bx bx-trophy"></i>
                <div>KPI Saya</div>
              </a>
            </li>
            @endif
            @if ($absenSaya)
            <li class="menu-item {{ \Route::is('absen-saya-admin.*') ? 'active' : '' }}">
              <a href="{{ route('absen-saya-admin.index') }}" class="menu-link">
                <i class="menu-icon tf-icons bx bx-fingerprint"></i>
                <div>Absen Saya</div>
              </a>
            </li>
            @endif
            @if ($jadwalSaya)
            <li class="menu-item {{ \Route::is('jadwal-saya-admin.*') ? 'active' : '' }}">
              <a href="{{ route('jadwal-saya-admin.index') }}" class="menu-link">
                <i class="menu-icon tf-icons bx bx-calendar"></i>
                <div>Jadwal Saya</div>
              </a>
            </li>
            @endif
            <li class="menu-item {{ \Route::is('admin.create') ? 'active' : '' }}">
              <a href="{{ route('admin.create') }}" class="menu-link">
                <i class="menu-icon tf-icons bx bx-user"></i>
                <div>Profil Akun</div>
              </a>
            </li>
            <li class="menu-item {{ \Route::is('panduan.*') ? 'active' : '' }}">
              <a href="{{ route('panduan.index') }}" class="menu-link" title="Cara memakai web ini">
                <i class="menu-icon tf-icons bx bx-book-open"></i>
                <div>Panduan</div>
              </a>
            </li>
          </ul>
          @endif
        </aside>
        <!-- / Menu -->

        <!-- Layout container -->
        <div class="layout-page">
          <!-- Navbar -->

          @include('layouts.partials.navbar', ['profileRoute' => 'admin.create', 'cariGlobal' => true, 'showBilling' => punyaIzin('pembayaran'), 'menuModul' => $menuModul])

          <!-- / Navbar -->

          <!-- Content wrapper -->
          <div class="content-wrapper">
            <!-- Content -->

            <div class="container-xxl flex-grow-1 container-p-y">
              @include('layouts.partials.alerts')

              @yield('content')
            </div>

            <!-- / Content -->

            <!-- Footer -->
            <footer class="content-footer footer bg-footer-theme">
              <div class="container-xxl d-flex flex-wrap justify-content-between py-2 flex-md-row flex-column">
                <div class="mb-2 mb-md-0">
                  ©
                  <script>
                    document.write(new Date().getFullYear());
                  </script>
                  , made with ❤️ by
                  <a href="http://skytama.com" target="_blank" class="footer-link fw-bolder">SkyTaMa</a>
                </div>
                {{-- <div>
                  <a href="https://themeselection.com/license/" class="footer-link me-4" target="_blank">License</a>
                  <a href="https://themeselection.com/" target="_blank" class="footer-link me-4">More Themes</a>

                  <a
                    href="https://themeselection.com/demo/sneat-bootstrap-html-admin-template/documentation/"
                    target="_blank"
                    class="footer-link me-4"
                    >Documentation</a
                  >

                  <a
                    href="https://github.com/themeselection/sneat-html-admin-template-free/issues"
                    target="_blank"
                    class="footer-link me-4"
                    >Support</a
                  >
                </div> --}}
              </div>
            </footer>
            <!-- / Footer -->

            <div class="content-backdrop fade"></div>
          </div>
          <!-- Content wrapper -->
        </div>
        <!-- / Layout page -->
      </div>

      <!-- Overlay -->
      <div class="layout-overlay layout-menu-toggle"></div>
    </div>
    <!-- / Layout wrapper -->

    {{-- <div class="buy-now">
      <a
        href="https://themeselection.com/products/sneat-bootstrap-html-admin-template/"
        target="_blank"
        class="btn btn-danger btn-buy-now"
        >Upgrade to Pro</a
      >
    </div> --}}

    <!-- Core JS -->
    <!-- build:js assets/vendor/js/core.js -->
    <script src="{{ asset('sneat') }}/assets/vendor/libs/jquery/jquery.js"></script>
    <script src="{{ asset('sneat') }}/assets/vendor/libs/popper/popper.js"></script>
    <script src="{{ asset('sneat') }}/assets/vendor/js/bootstrap.js"></script>
    <script src="{{ asset('sneat') }}/assets/vendor/libs/perfect-scrollbar/perfect-scrollbar.js"></script>

    <script src="{{ asset('sneat') }}/assets/vendor/js/menu.js"></script>
    <!-- endbuild -->

    <!-- Vendors JS -->
    {{-- apexcharts (1,2 MB) hanya dimuat di halaman yang memakai grafik (lihat admin/dashboard) --}}
    <script src="{{ asset('sneat') }}/assets/vendor/libs/select2/select2.js"></script>

    <!-- Main JS -->
    <script src="{{ asset('sneat') }}/assets/js/main.js"></script>

    <!-- Page JS -->

    @include('assets.js.main_js')

    @include('layouts.partials.chat_laporan')
    @include('layouts.partials.profil_rekan')
    @include('layouts.partials.pesan_popup')
    @include('layouts.partials.foto_popup')

    @yield('js')
  </body>
</html>
