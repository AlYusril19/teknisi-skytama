{{-- Kartu barang di halaman tugas (BarangWorkOrder). Variabel: $wo, $nama, $barangWo. --}}
<div class="card mb-3" id="barang-wo">
    <div class="card-body">
        <div class="d-flex justify-content-between align-items-center gap-2">
            <h6 class="mb-0"><i class="bx bx-package"></i> Barang dipakai</h6>
            <a href="{{ route('tugas.barang', $wo->id) }}" class="btn btn-outline-primary btn-sm flex-shrink-0 ke-barang"><i class="bx bx-plus me-1"></i> Catat barang</a>
        </div>
        @forelse ($barangWo as $b)
            <div class="small mt-2"><strong>{{ (string) $b->user_id === (string) session('user_id') ? 'Saya' : ($nama[$b->user_id] ?? '#' . $b->user_id) }}</strong>: {{ \App\Services\BarangWorkOrder::ringkas($b) }}</div>
        @empty
            <div class="small text-muted mt-2">Belum ada barang dicatat. Catat selagi bekerja supaya tidak terlupa di laporan.</div>
        @endforelse
    </div>
</div>
