@extends('layouts.app_sneat_admin')

@section('title', 'Catat Booking Mitra')

@section('content')
@php $jenisMitra = \App\Models\LaporanKerja::JENIS_MITRA; @endphp
<a href="{{ route('booking-admin.index') }}" class="btn btn-sm btn-outline-secondary mb-3"><i class="bx bx-arrow-back me-1"></i> Daftar booking</a>
<h4 class="fw-bold mb-1">Catat booking mitra</h4>
<p class="text-muted mb-4">Untuk mitra yang memesan lewat telepon / chat. Booking tercatat atas nama mitra (tampil juga di portal mitra), lalu Anda tetapkan jadwal dan terima seperti booking biasa.</p>

<div class="row">
    <div class="col-lg-7">
        <div class="card">
            <div class="card-body">
                @if (empty($mitra))
                    <div class="alert alert-warning mb-0">Belum ada akun mitra aktif.</div>
                @else
                <form method="POST" action="{{ route('booking-admin.store') }}" enctype="multipart/form-data" id="form-booking">
                    @csrf
                    <div class="row g-2 mb-3">
                        <div class="col-md-6">
                            <label class="form-label" for="mitra_id">Mitra <span class="text-danger">*</span></label>
                            <select class="form-select" id="mitra_id" name="mitra_id" required>
                                <option value="">Pilih mitra</option>
                                @foreach ($mitra as $id => $nama)
                                    <option value="{{ $id }}" @selected((int) old('mitra_id') === (int) $id)>{{ $nama }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="customer_id">Pelanggan <span class="text-danger">*</span></label>
                            <select class="form-select" id="customer_id" name="customer_id" required data-lama="{{ old('customer_id') }}">
                                <option value="">Pilih mitra dulu</option>
                            </select>
                            <div class="form-text d-none text-danger" id="tanpa-pelanggan">Mitra ini belum punya pelanggan di Gudang (atau Gudang sedang tidak bisa dihubungi).</div>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label d-block">Jenis pekerjaan <span class="text-danger">*</span></label>
                        <div class="d-flex flex-wrap gap-2">
                            @foreach ($jenisMitra as $kode => $label)
                                <input type="radio" class="btn-check" name="jenis_pekerjaan" id="jenis_{{ $kode }}" value="{{ $kode }}" autocomplete="off" @checked(old('jenis_pekerjaan') === $kode) required>
                                <label class="btn btn-outline-{{ \App\Models\LaporanKerja::warnaJenisMitra($kode) }}" for="jenis_{{ $kode }}">{{ $label }}</label>
                            @endforeach
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="jadwal_minta">Permintaan tanggal &amp; jam dari mitra <span class="text-danger">*</span></label>
                        <input type="datetime-local" class="form-control" id="jadwal_minta" name="jadwal_minta" required
                            min="{{ now()->format('Y-m-d') }}T00:00" value="{{ old('jadwal_minta') }}">
                        <div class="form-text">Jadwal pastinya Anda tetapkan di langkah berikutnya (saat menerima).</div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="alamat">Alamat lokasi <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="alamat" name="alamat" maxlength="255" required value="{{ old('alamat') }}">
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="link_maps">Titik lokasi</label>
                        <input type="text" class="form-control" id="link_maps" name="link_maps" maxlength="500" value="{{ old('link_maps') }}" placeholder="Link Google Maps atau koordinat, mis. -7.12345, 112.12345">
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-sm-6">
                            <label class="form-label" for="kontak_nama">Kontak di lokasi</label>
                            <input type="text" class="form-control" id="kontak_nama" name="kontak_nama" maxlength="100" value="{{ old('kontak_nama') }}" placeholder="Nama">
                        </div>
                        <div class="col-sm-6">
                            <label class="form-label" for="kontak_hp">No. HP</label>
                            <input type="tel" class="form-control" id="kontak_hp" name="kontak_hp" maxlength="30" value="{{ old('kontak_hp') }}" placeholder="08xx">
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="deskripsi">Deskripsi pekerjaan <span class="text-danger">*</span></label>
                        <textarea class="form-control" id="deskripsi" name="deskripsi" rows="4" maxlength="2000" required placeholder="Sesuai permintaan mitra di telepon">{{ old('deskripsi') }}</textarea>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="foto">Foto lampiran</label>
                        <input type="file" class="form-control" id="foto" name="foto[]" accept="image/*" multiple>
                        <div class="form-text">Opsional, maksimal {{ \App\Models\BookingMitra::MAKS_FOTO }} foto (masing-masing ≤ 5 MB).</div>
                    </div>
                    <button type="submit" class="btn btn-primary w-100"><i class="bx bx-save me-1"></i> Simpan booking &amp; lanjut tetapkan jadwal</button>
                </form>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection

@section('js')
<script>
(function () {
    const peta = @json($pelangganPerMitra);
    const mitra = document.getElementById('mitra_id');
    const pel = document.getElementById('customer_id');
    if (!mitra || !pel) return;
    function isi() {
        const daftar = peta[mitra.value] || {};
        const lama = pel.dataset.lama;
        pel.innerHTML = '';
        const kosong = document.createElement('option');
        kosong.value = '';
        kosong.textContent = mitra.value ? 'Pilih pelanggan' : 'Pilih mitra dulu';
        pel.append(kosong);
        Object.entries(daftar).sort((a, b) => a[1].localeCompare(b[1])).forEach(([id, nama]) => {
            const o = document.createElement('option');
            o.value = id; o.textContent = nama; o.selected = id === lama;
            pel.append(o);
        });
        const ids = Object.keys(daftar);
        if (ids.length === 1) pel.value = ids[0];
        document.getElementById('tanpa-pelanggan').classList.toggle('d-none', !mitra.value || ids.length > 0);
    }
    mitra.addEventListener('change', () => { pel.dataset.lama = ''; isi(); });
    isi();
    document.getElementById('foto')?.addEventListener('change', function () {
        if (this.files.length > {{ \App\Models\BookingMitra::MAKS_FOTO }}) { alert('Maksimal {{ \App\Models\BookingMitra::MAKS_FOTO }} foto.'); this.value = ''; }
    });
    document.getElementById('form-booking')?.addEventListener('submit', function (e) {
        if (this.dataset.terkirim === '1') { e.preventDefault(); return; }
        this.dataset.terkirim = '1';
        this.querySelector('button[type=submit]').disabled = true;
    });
})();
</script>
@endsection
