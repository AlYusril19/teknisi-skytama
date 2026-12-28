{{-- Lokasi work order: mengikuti alamat pelanggan, kolom ketik muncul lewat "Ubah" (LokasiOtomatis di public/js/pilih-fsm.js).
     $nilai = alamat yang diketik (kosong = ikut pelanggan), $idLokasi = id kolom. Tanpa JS kolom ketik tetap tampil. --}}
<div data-lokasi>
    <div class="border rounded px-3 py-2" data-lokasi-auto hidden>
        <div class="d-flex justify-content-between align-items-center gap-2">
            <div style="min-width: 0">
                <div class="text-break" data-lokasi-teks></div>
                <div class="small text-muted" data-lokasi-ket></div>
            </div>
            <button type="button" class="btn btn-sm btn-outline-secondary flex-shrink-0" data-lokasi-ubah>Ubah</button>
        </div>
    </div>
    <div data-lokasi-isi>
        <input type="text" class="form-control" id="{{ $idLokasi ?? 'alamat' }}" name="alamat" maxlength="255" value="{{ $nilai ?? '' }}">
        <div class="form-text" data-lokasi-petunjuk></div>
        <button type="button" class="btn btn-sm btn-link px-0 text-start" data-lokasi-batal hidden></button>
    </div>
</div>
