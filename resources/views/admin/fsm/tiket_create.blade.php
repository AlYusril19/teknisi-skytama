@extends('layouts.app_sneat_admin')

@section('content')
@php
    $wajibBilling = $wajibBilling ?? false;
    $sumber = $wajibBilling ? 'billing' : old('sumber', $billingSiap ? 'billing' : 'manual');
@endphp
<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
    <div>
        <h4 class="fw-bold mb-1">Catat Tiket Pelanggan</h4>
        <p class="text-muted mb-0">Satu tiket untuk satu keluhan pelanggan.</p>
    </div>
    <a href="{{ route('tiket.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bx bx-arrow-back me-1"></i> Kembali</a>
</div>

<form method="POST" action="{{ route('tiket.store') }}" id="formTiket">
    @csrf
    <div class="row g-4">
        <div class="col-lg-6">
            <div class="card">
                <h5 class="card-header">Pelanggan</h5>
                <div class="card-body">
                    @if ($wajibBilling)
                        {{-- saklar "Wajib pelanggan Billing": isi manual disembunyikan (server juga menolak) --}}
                        <input type="radio" class="d-none" name="sumber" id="sumberBilling" value="billing" checked>
                    @else
                    <div class="btn-group mb-3" role="group">
                        <input type="radio" class="btn-check" name="sumber" id="sumberBilling" value="billing" {{ $sumber === 'billing' ? 'checked' : '' }} {{ $billingSiap ? '' : 'disabled' }}>
                        <label class="btn btn-outline-primary" for="sumberBilling">Dari Billing</label>
                        <input type="radio" class="btn-check" name="sumber" id="sumberManual" value="manual" {{ $sumber === 'manual' ? 'checked' : '' }}>
                        <label class="btn btn-outline-primary" for="sumberManual">Isi manual</label>
                    </div>
                    @endif

                    <div data-sumber="billing">
                        <input type="hidden" name="pelanggan_kode" id="pelanggan_kode" value="{{ old('pelanggan_kode') }}">
                        <div id="terpilih" class="alert alert-primary py-2 {{ old('pelanggan_kode') ? '' : 'd-none' }}">
                            <span id="labelTerpilih">{{ old('pelanggan_kode') }}</span>
                            <button type="button" class="btn-close float-end" id="hapusPilih" aria-label="Hapus"></button>
                        </div>
                        <div class="input-group input-group-merge">
                            <span class="input-group-text"><i class="bx bx-search"></i></span>
                            <input type="search" class="form-control" id="cariPelanggan" placeholder="klik untuk melihat daftar, atau ketik nama / kode / no. HP">
                        </div>
                        {{-- C2: pelanggan sudah punya WO berjalan → tawarkan gabung agar tidak lahir WO ganda --}}
                        <div id="panelWo" class="alert alert-warning mt-3 mb-0 d-none">
                            <div class="fw-semibold mb-2"><i class="bx bx-error-circle me-1"></i> Pelanggan ini sudah punya work order yang masih berjalan</div>
                            <div id="daftarWo" class="d-flex flex-column gap-2"></div>
                            <div class="form-check mt-2">
                                <input class="form-check-input" type="radio" name="wo_gabung" id="woTerpisah" value="">
                                <label class="form-check-label" for="woTerpisah">Tetap catat terpisah (tiket tetap terbuka, bisa ditautkan nanti)</label>
                            </div>
                        </div>
                    </div>

                    <div data-sumber="manual" class="row g-3 d-none">
                        @unless ($billingSiap)
                            <div class="col-12"><div class="alert alert-warning py-2 mb-0">Billing belum dikonfigurasi, data pelanggan diisi manual.</div></div>
                        @endunless
                        <div class="col-md-6">
                            <label class="form-label" for="nama">Nama</label>
                            <input type="text" class="form-control" id="nama" name="nama" maxlength="150" value="{{ old('nama') }}">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="telepon">No. HP</label>
                            <input type="text" class="form-control" id="telepon" name="telepon" maxlength="30" value="{{ old('telepon') }}">
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="alamat">Alamat</label>
                            <input type="text" class="form-control" id="alamat" name="alamat" maxlength="255" value="{{ old('alamat') }}">
                        </div>
                    </div>

                    <div class="mt-3">
                        <label class="form-label" for="desa">Desa <span class="text-muted small">(kosongkan = desa dari data Billing)</span></label>
                        @if ($desa)
                            <div class="input-group input-group-merge">
                                <span class="input-group-text"><i class="bx bx-map-pin"></i></span>
                                <input type="text" class="form-control" id="desa" name="desa" maxlength="150" value="{{ old('desa') }}" placeholder="klik untuk memilih desa">
                            </div>
                        @else
                            <input type="text" class="form-control" id="desa" name="desa" maxlength="150" value="{{ old('desa') }}">
                            @if ($desaGalat)<div class="form-text text-warning">{{ $desaGalat }}</div>@endif
                        @endif
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="card">
                <h5 class="card-header">Keluhan</h5>
                <div class="card-body row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="kategori">Kategori</label>
                        <select class="form-select" id="kategori" name="kategori" required>
                            @foreach (\App\Models\Tiket::KATEGORI as $k => $v)
                                <option value="{{ $k }}" {{ old('kategori') === $k ? 'selected' : '' }}>{{ $v }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="kanal">Masuk lewat</label>
                        <select class="form-select" id="kanal" name="kanal" required>
                            @foreach (collect(\App\Models\Tiket::KANAL)->except('pemantau') as $k => $v)
                                <option value="{{ $k }}" {{ old('kanal', $kanalTerakhir) === $k ? 'selected' : '' }}>{{ $v }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="keluhan">Keluhan</label>
                        <textarea class="form-control" id="keluhan" name="keluhan" rows="5" maxlength="2000" required placeholder="mis. Internet mati sejak pagi, lampu LOS merah">{{ old('keluhan') }}</textarea>
                    </div>
                    <div class="col-12">
                        <button class="btn btn-primary"><i class="bx bx-save me-1"></i> Simpan tiket</button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</form>

<script src="{{ asset('js/pilih-fsm.js') }}?v={{ filemtime(public_path('js/pilih-fsm.js')) }}"></script>
<script>
(function () {
    const url = @json(route('pelanggan-billing.cari'));
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const $ = (s) => document.querySelector(s);
    const kotak = $('#cariPelanggan');

    function tampilSumber() {
        const s = document.querySelector('input[name=sumber]:checked')?.value || 'manual';
        document.querySelectorAll('[data-sumber]').forEach((el) => {
            const aktif = el.dataset.sumber === s;
            el.classList.toggle('d-none', !aktif);
            el.querySelectorAll('input').forEach((i) => { i.disabled = !aktif; });
        });
    }
    document.querySelectorAll('input[name=sumber]').forEach((r) => r.addEventListener('change', tampilSumber));
    tampilSumber();

    const daftarDesa = @json($desa);
    if (daftarDesa.length) PilihDesa($('#desa'), daftarDesa);
    PilihPelanggan(kotak, {
        url,
        sudahDipilih: (kode) => $('#pelanggan_kode').value === kode,
        saatPilih(p) {
            $('#pelanggan_kode').value = p.kode;
            $('#labelTerpilih').innerHTML = '<strong>' + esc(p.nama) + '</strong> · ' + esc([p.kode, p.telepon].filter(Boolean).join(' · '));
            $('#terpilih').classList.remove('d-none');
            // desa ikut dari Billing (masih bisa diubah)
            if (p.desa && !$('#desa').value) $('#desa').value = p.desa;
            cekWo({ id: p.id, kode: p.kode, desa: p.desa });
        },
    });
    $('#hapusPilih').addEventListener('click', () => {
        $('#pelanggan_kode').value = '';
        $('#terpilih').classList.add('d-none');
        sembunyikanWo();
    });

    // C2: cek WO berjalan untuk pelanggan terpilih. Gagal dicek = panel tidak muncul, tiket tetap bisa disimpan seperti biasa.
    const urlWo = @json(route('pelanggan-billing.wo-aktif'));
    const panel = $('#panelWo'), daftarWo = $('#daftarWo');
    let permintaan = 0;
    let pilihanLama = @json(old('sumber') ? (string) old('wo_gabung', '') : null);
    // garansi perbaikan: pelanggan yang WO-nya baru selesai mengeluh lagi
    function teksGaransi(g) {
        return '<i class="bx bx-shield-x"></i> <strong>Masa garansi perbaikan:</strong> ' + (g.url ? '<a href="' + esc(g.url) + '" target="_blank">' + esc(g.nomor) + '</a>' : esc(g.nomor)) +
            ' (' + esc(g.jenis) + ') selesai ' + esc(g.selesai) + ' — ' + (g.hari === 0 ? 'hari ini' : g.hari + ' hari lalu') + ', sisa garansi ' + g.sisa + ' hari. Teknisi: ' + esc(g.teknisi || '-') + '.' +
            (g.catatan ? '<div class="text-muted">Catatan pengerjaan lalu: ' + esc(g.catatan) + '</div>' : '') +
            '<div class="text-muted">WO untuk keluhan ini otomatis ditandai garansi; KPI teknisi di atas berkurang kecuali penyebabnya terbukti di luar kelalaian (alasan + foto, disetujui admin).</div>';
    }    function sembunyikanWo() {
        permintaan++;
        panel.classList.add('d-none');
        const pg = document.getElementById('panelGaransi'); if (pg) { pg.classList.add('d-none'); pg.innerHTML = ''; }
        daftarWo.innerHTML = '';
        $('#woTerpisah').checked = true; // tidak ada pilihan WO = catat terpisah (perilaku lama)
    }
    function cekWo(p) {
        sembunyikanWo();
        const ke = permintaan;
        const qs = new URLSearchParams();
        Object.entries(p).forEach(([k, v]) => { if (v) qs.set(k, v); });
        fetch(urlWo + '?' + qs, { headers: { Accept: 'application/json' } })
            .then((r) => r.ok ? r.json() : { data: [] })
            .then((j) => {
                if (ke !== permintaan) return;
                if (j.garansi) {
                    let pg = document.getElementById('panelGaransi');
                    if (!pg) { pg = document.createElement('div'); pg.id = 'panelGaransi'; pg.className = 'alert alert-warning small mt-2'; panel.parentNode.insertBefore(pg, panel); }
                    pg.innerHTML = teksGaransi(j.garansi); pg.classList.remove('d-none');
                }
                if (!(j.data || []).length) return;
                daftarWo.innerHTML = j.data.map((w, i) => {
                    // bawaan: WO pertama dipilih; kembali dari validasi gagal: pakai pilihan sebelumnya
                    const pilih = pilihanLama !== null ? String(w.id) === pilihanLama : i === 0;
                    const info = [w.jenis, w.sasaran, w.teknisi.length ? 'teknisi: ' + w.teknisi.join(', ') : 'belum ada teknisi', w.jadwal ? 'jadwal ' + w.jadwal : null].filter(Boolean);
                    return '<div class="form-check">' +
                        '<input class="form-check-input" type="radio" name="wo_gabung" id="wo' + w.id + '" value="' + w.id + '"' + (pilih ? ' checked' : '') + '>' +
                        '<label class="form-check-label" for="wo' + w.id + '">Gabungkan ke <strong>' + esc(w.nomor) + '</strong> ' +
                        '<span class="badge bg-label-secondary">' + esc(w.status_label) + '</span>' +
                        (w.cakupan === 'desa' ? ' <span class="badge bg-label-danger">gangguan desa</span>' : '') +
                        '<div class="small text-muted">' + esc(info.join(' · ')) + ' · <a href="' + esc(w.url) + '" target="_blank">lihat</a></div></label></div>';
                }).join('');
                pilihanLama = null;
                $('#woTerpisah').checked = !daftarWo.querySelector(':checked');
                panel.classList.remove('d-none');
            })
            .catch(() => {});
    }
    // kembali dari validasi gagal: tampilkan lagi tawaran untuk pelanggan yang sudah dipilih
    if ($('#pelanggan_kode').value) cekWo({ kode: $('#pelanggan_kode').value });
})();
</script>
@endsection
