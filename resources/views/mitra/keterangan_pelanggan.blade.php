{{-- Variabel: $keteranganPelanggan dari App\Services\PelangganMitra --}}
@if (($keteranganPelanggan ?? null) === 'belum_terhubung')
    <div class="alert alert-warning alert-tetap d-flex gap-2 align-items-start mb-4" role="status">
        <i class="bx bx-link fs-4"></i>
        <div><strong>Akun Anda belum dihubungkan ke data pelanggan.</strong> Tagihan dan pekerjaan belum bisa ditampilkan. Silakan hubungi admin untuk menghubungkannya.</div>
    </div>
@elseif (($keteranganPelanggan ?? null) === 'gudang_gagal')
    <div class="alert alert-warning alert-tetap d-flex gap-2 align-items-start mb-4" role="status">
        <i class="bx bx-error fs-4"></i>
        <div>Data pelanggan sedang tidak bisa dimuat. Coba buka lagi beberapa saat lagi.</div>
    </div>
@endif
