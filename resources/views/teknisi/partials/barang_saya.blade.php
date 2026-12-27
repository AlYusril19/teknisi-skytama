{{--
  Barang keluar / kembali milik satu orang: dua tombol yang membuka popup yang sama dengan form laporan PIC.
  Dipakai form Gabung dan "Jam & barang saya", di dalam <form>.
  Variabel: $laporan, $barangs, $barangsKembali, $barangsSecond; opsional $barangAwal
  ['keluar'|'kembali' => [['id', 'nama', 'jumlah', 'kondisi'], ...]] = barang yang sudah tersimpan.
--}}
@php
    $barangAwal = $barangAwal ?? ['keluar' => [], 'kembali' => []];
    if (old('_token')) { // validasi gagal: tampilkan lagi isian terakhir
        $lama = function ($ids, $jml, $kondisi, $master) {
            return collect((array) old($ids, []))->map(function ($id, $i) use ($jml, $kondisi, $master) {
                $k = ((array) old($kondisi))[$i] ?? 'normal';

                return ['id' => (string) $id, 'jumlah' => ((array) old($jml))[$i] ?? 1, 'kondisi' => $k,
                    'nama' => (collect($master)->firstWhere('id', $id)['nama_barang'] ?? 'Barang #' . $id) . ($k !== 'normal' ? ' (' . $k . ')' : '')];
            })->filter(fn ($b) => $b['id'] !== '')->values()->all();
        };
        $barangAwal = ['keluar' => $lama('barang_ids', 'jumlah', 'barang_kondisi', $barangs), 'kembali' => $lama('barang_kembali_ids', 'jumlah_kembali', 'barang_kembali_kondisi', $barangsKembali)];
    }
    $tanpaKembali = $laporan->jenis_kegiatan === 'mitra'; // kegiatan mitra tidak memakai barang kembali
@endphp
<div class="row g-2 mb-4">
    <div class="col">
        <button type="button" class="btn btn-outline-primary lk-pilih w-100" data-bs-toggle="modal" data-bs-target="#barangModal" aria-label="Pilih barang keluar">
            <span><i class="bx bx-cart me-1"></i> Keluar</span>
            <span class="badge rounded-pill bg-primary" id="total-barang">0</span>
        </button>
    </div>
    @unless ($tanpaKembali)
        <div class="col">
            <button type="button" class="btn btn-outline-warning lk-pilih w-100" data-bs-toggle="modal" data-bs-target="#barangKembaliModal" aria-label="Pilih barang kembali">
                <span><i class="bx bx-undo me-1"></i> Kembali</span>
                <span class="badge rounded-pill bg-warning" id="total-barang-kembali">0</span>
            </button>
        </div>
    @endunless
</div>
@include('teknisi.partials.modal_barang', ['barangKeluarView' => $barangAwal['keluar'], 'barangKembaliView' => $barangAwal['kembali']])
