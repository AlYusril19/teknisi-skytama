<ul class="nav nav-pills flex-column flex-md-row mb-3">
    <li class="nav-item">
        <a class="nav-link {{ \Route::is($routePrefix.'.create') && (request('menu') === 'account' || request()->missing('menu')) ? 'active' : '' }}" href="{{ route($routePrefix.'.create') }}?menu=account">
            <i class="icon-base bx bx-user icon-sm me-1"></i> Account
            @if (empty($user['mirror']) && (($user['alamat'] ?? null) === null || ($user['tanggal_lahir'] ?? null) === null))
                <span class="badge bg-primary ms-2">New</span>
            @endif
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link {{ \Route::is($routePrefix.'.create') && request('menu') === 'notification' ? 'active' : '' }}" href="{{ route($routePrefix.'.create') }}?menu=notification">
            <i class="icon-base bx bx-bell icon-sm me-1"></i> Notification
            @if ($idTele === null)
                <span class="badge bg-primary ms-2">New</span>
            @endif
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link {{ \Route::is($routePrefix.'.create') && request('menu') === 'security' ? 'active' : '' }}" href="{{ route($routePrefix.'.create') }}?menu=security">
            <i class="icon-base bx bx-lock-alt icon-sm me-1"></i> Security
        </a>
    </li>
    @if (in_array($routePrefix, ['teknisi', 'admin'], true))
        {{-- rekening pencairan reimburse (integrasi finance); "New" untuk teknisi yang belum mengisi --}}
        <li class="nav-item">
            <a class="nav-link {{ \Route::is($routePrefix.'.create') && request('menu') === 'rekening' ? 'active' : '' }}" href="{{ route($routePrefix.'.create') }}?menu=rekening">
                <i class="icon-base bx bx-credit-card icon-sm me-1"></i> Rekening
                @if ($routePrefix === 'teknisi' && ! \App\Models\RekeningUser::where('user_id', (int) session('user_id'))->exists())
                    <span class="badge bg-primary ms-2">New</span>
                @endif
            </a>
        </li>
    @endif
</ul>
@if (! empty($user['mirror']))
    <div class="alert alert-warning py-2 small">
        Data profil dari server Gudang sedang tidak bisa diambil, yang tampil adalah salinan terakhir.
        Alamat & tanggal lahir mungkin kosong; coba muat ulang beberapa saat lagi sebelum menyimpan.
    </div>
@endif
