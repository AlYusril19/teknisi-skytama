{{-- Navigasi antar halaman reimburse admin --}}
<ul class="nav nav-pills flex-nowrap overflow-auto gap-1 mb-4 pb-1" style="scrollbar-width: none">
    <li class="nav-item"><a class="nav-link text-nowrap {{ \Route::is('reimburse-admin.teknisi*') ? 'active' : '' }}" href="{{ route('reimburse-admin.teknisi') }}"><i class="bx bx-user-check me-1"></i>Klaim per Teknisi</a></li>
    <li class="nav-item"><a class="nav-link text-nowrap {{ \Route::is('reimburse-admin.index') ? 'active' : '' }}" href="{{ route('reimburse-admin.index') }}"><i class="bx bx-list-ul me-1"></i>Semua Pengajuan</a></li>
    <li class="nav-item"><a class="nav-link text-nowrap {{ \Route::is('pencairan-reimburse.*') ? 'active' : '' }}" href="{{ route('pencairan-reimburse.index') }}"><i class="bx bx-wallet me-1"></i>Pencairan</a></li>
</ul>
