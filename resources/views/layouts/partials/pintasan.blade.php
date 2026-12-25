{{-- Pintasan di navbar admin (tampilan baru). Hanya halaman yang boleh dibuka role ini. --}}
@php
  $pintasan = array_filter([
      punyaIzin('work_order') ? ['Buat work order', 'Pekerjaan baru', 'bx-task', route('work-order.create')] : null,
      punyaIzin('tiket') ? ['Catat tiket', 'Keluhan pelanggan', 'bx-support', route('tiket.create')] : null,
      punyaIzin('laporan.approve') ? ['Approval laporan', 'Laporan menunggu', 'bx-check-double', route('laporan-admin.create')] : null,
      punyaIzin('penagihan') ? ['Penagihan', 'Tagihan mitra', 'bx-receipt', route('penagihan-admin.index')] : null,
      punyaIzin('pembayaran') ? ['Pembayaran', 'Konfirmasi transfer', 'bx-wallet', route('pembayaran-admin.index')] : null,
      punyaIzin('gaji') ? ['KPI', 'Nilai bulanan', 'bx-bar-chart-alt-2', route('kpi.index')] : null,
      punyaIzin('pelanggan.lihat') ? ['Pelanggan', 'Data Billing', 'bx-user-pin', route('pelanggan-billing.index')] : null,
      punyaIzin('pengaturan_tagihan') ? ['Pengaturan', 'Pengaturan umum', 'bx-cog', route('pengaturan-umum.index')] : null,
  ]);
@endphp
@if (count($pintasan) > 1)
<li class="nav-item dropdown pintasan">
  <a class="nav-link dropdown-toggle hide-arrow ikon-bulat" href="javascript:void(0);" data-bs-toggle="dropdown" aria-expanded="false" title="Pintasan" aria-label="Pintasan"><i class="bx bx-grid-alt"></i></a>
  <div class="dropdown-menu dropdown-menu-end">
    <div class="pintasan-judul">Pintasan</div>
    <div class="pintasan-isi">
      @foreach ($pintasan as [$judul, $ket, $ikon, $url])
        <a href="{{ $url }}"><i class="bx {{ $ikon }}"></i>{{ $judul }}<small>{{ $ket }}</small></a>
      @endforeach
    </div>
  </div>
</li>
@endif
