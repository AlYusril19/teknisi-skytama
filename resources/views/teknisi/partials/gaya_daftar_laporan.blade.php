{{-- Gaya daftar laporan portal teknisi: padat di desktop (satu baris per laporan), bertumpuk di HP. --}}
<style>
    .lk-item { padding: .65rem 1rem; }
    .lk-ket { display: -webkit-box; -webkit-line-clamp: 3; -webkit-box-orient: vertical; overflow: hidden; white-space: pre-line; overflow-wrap: anywhere; }
    .lk-item .badge { font-size: .7rem; }
    .lk-aksi { width: 100%; }
    .lk-ringkas .card-body { padding: .6rem .9rem; }
    @media (max-width: 419.98px) { .lk-aksi .lk-teks { display: none; } }
    @media (min-width: 768px) {
        .lk-item { padding: .55rem 1.25rem; }
        .lk-ket { -webkit-line-clamp: 2; font-size: .875rem; }
        .lk-waktu { width: 6.75rem; }
        .lk-aksi { width: auto; flex-wrap: nowrap !important; }
        .lk-aksi .lk-teks { display: none; }
        .lk-aksi .btn { white-space: nowrap; }
    }
</style>
