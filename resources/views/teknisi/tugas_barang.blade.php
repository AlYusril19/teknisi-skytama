{{-- Barang milik teknisi yang login selama WO dikerjakan (BarangWorkOrder). Popup sama dengan form laporan. --}}
@extends('layouts.app_sneat')

@section('title', 'Catat barang')

@section('content')
<div class="mb-3">
    <a href="{{ route('tugas.show', $wo->id) }}" class="text-muted small"><i class="bx bx-chevron-left"></i> {{ $wo->nomor }}</a>
    <h4 class="fw-bold mb-0 mt-1">Catat barang</h4>
</div>
<div class="card">
    <div class="card-body">
        <p class="small text-muted">Catat barang yang Anda keluarkan sendiri. Saat pekerjaan selesai, barang ini otomatis masuk ke laporan dan masih bisa diubah di sana. Stok Gudang belum berkurang.</p>
        @if ($errors->any())
            <div class="alert alert-danger small"><ul class="mb-0 ps-3">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
        @endif
        <form method="POST" action="{{ route('tugas.barang.update', $wo->id) }}" id="formBarangWo">
            @csrf
            @include('teknisi.partials.barang_saya')
            <ul class="small ps-3 mb-3" id="ringkasBarang"></ul>
            <div class="alert alert-warning alert-tetap small py-2 d-none" id="belumSimpan">Belum disimpan. Tekan <strong>Simpan</strong> bila semua barang sudah dipilih.</div>
            <div class="d-flex gap-2">
                <button type="submit" class="btn btn-primary flex-grow-1 flex-sm-grow-0">Simpan</button>
                <a href="{{ route('tugas.show', $wo->id) }}" class="btn btn-outline-secondary">Batal</a>
            </div>
        </form>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('formBarangWo');
    let terkirim = false;
    form.addEventListener('submit', (e) => { if (terkirim) e.preventDefault(); terkirim = true; });
    window.addEventListener('pageshow', () => { terkirim = false; });
    // popup hanya untuk memilih (boleh beberapa barang); disimpan sekali lewat tombol Simpan di halaman
    let berubah = false;
    const ringkas = document.getElementById('ringkasBarang'), info = document.getElementById('belumSimpan');
    const isi = () => JSON.stringify([...new FormData(form)].filter(([n]) => n !== '_token'));
    const awal = isi();
    function segarkan() {
        ringkas.replaceChildren();
        [['Keluar', '#daftar-barang'], ['Kembali', '#daftar-barang-kembali']].forEach(([label, tabel]) => document.querySelectorAll(tabel + ' tbody tr').forEach((tr) => {
            const li = document.createElement('li');
            li.textContent = label + ': ' + tr.cells[0].textContent.trim() + ' x' + tr.querySelector('input[type=number]').value;
            ringkas.appendChild(li);
        }));
        berubah = isi() !== awal;
        info.classList.toggle('d-none', !berubah);
    }
    [['barangModal', 'barang_id', 'btn-tambah-barang'], ['barangKembaliModal', 'barang_kembali_id', 'btn-tambah-barang-kembali']].forEach(([modal, pilihan, tambah]) => {
        const m = document.getElementById(modal);
        if (!m) return;
        let belumDitambah = false; // sudah dipilih tetapi tombol + belum ditekan
        jQuery('#' + pilihan).on('change', function () { belumDitambah = this.value !== ''; });
        jQuery('#' + tambah).on('click', () => { belumDitambah = false; });
        m.querySelector('.modal-footer .btn').addEventListener('click', () => { if (belumDitambah) document.getElementById(tambah).click(); });
        m.addEventListener('hidden.bs.modal', segarkan);
    });
    // Enter / "Go" di keyboard HP saat mengisi jumlah tidak mengirim form
    form.addEventListener('keydown', (e) => { if (e.key === 'Enter' && e.target.tagName === 'INPUT') { e.preventDefault(); e.target.blur(); } });
    window.addEventListener('beforeunload', (e) => { if (berubah && !terkirim) { e.preventDefault(); e.returnValue = ''; } });
    segarkan();
    @if (! $barangAwal['keluar'] && ! $barangAwal['kembali'] && ! $errors->any())
        setTimeout(() => window.bootstrap && bootstrap.Modal.getOrCreateInstance(document.getElementById('barangModal')).show());
    @endif
});
</script>
@endsection
