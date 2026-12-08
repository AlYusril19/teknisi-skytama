{{-- Judul + tab halaman Transaksi mitra (Tagihan Saya / Tagihan Mendatang) --}}
<h4 class="fw-bold mb-1">Transaksi</h4>
<p class="text-muted mb-3">Tagihan jasa teknisi dan barang untuk pelanggan Anda, beserta pembayarannya.</p>
<ul class="nav nav-pills flex-wrap gap-2 mb-4" role="tablist">
    <li class="nav-item">
        <a class="nav-link {{ \Route::is('penagihan-mitra.index') ? 'active' : '' }}" href="{{ route('penagihan-mitra.index') }}" @if (\Route::is('penagihan-mitra.index')) aria-current="page" @endif>
            <i class="bx bx-receipt me-1"></i> Tagihan Saya
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link {{ \Route::is('coming-soon.index') ? 'active' : '' }}" href="{{ route('coming-soon.index') }}" @if (\Route::is('coming-soon.index')) aria-current="page" @endif>
            <i class="bx bx-time-five me-1"></i> Tagihan Mendatang
        </a>
    </li>
</ul>
