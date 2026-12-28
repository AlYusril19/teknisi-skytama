@extends('layouts.app_sneat_admin')

@section('content')
@php
    $cakupanLama = old('cakupan', 'pelanggan');
    $kodeLama = old('pelanggan_kode', []);
    $alamatLama = (array) old('pelanggan_alamat', []);
    $wajibBilling = $wajibBilling ?? false;
    $manualLama = $wajibBilling ? [] : old('manual', []);
    $tiketLama = old('tiket_ids', $tiketDipilih);
@endphp
<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
    <div>
        <h4 class="fw-bold mb-1">Buat Work Order</h4>
        <p class="text-muted mb-0">Tulis pekerjaannya saja. Setelah disimpan, work order diumumkan ke semua teknisi dan siapa pun bisa langsung mengambilnya.</p>
    </div>
    <a href="{{ route('work-order.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bx bx-arrow-back me-1"></i> Kembali</a>
</div>

<form method="POST" action="{{ route('work-order.store') }}" id="formWo">
    @csrf
    <div class="row g-4">
        <div class="col-lg-6">
            <div class="card mb-4">
                <h5 class="card-header">Pekerjaan</h5>
                <div class="card-body row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="jenis_pekerjaan_id">Jenis pekerjaan</label>
                        <select class="form-select" id="jenis_pekerjaan_id" name="jenis_pekerjaan_id" required>
                            @foreach ($jenis as $j)
                                <option value="{{ $j->id }}" data-pelanggan="{{ $j->perlu_pelanggan ? 1 : 0 }}" {{ old('jenis_pekerjaan_id', $tiketDipilih ? $jenis->firstWhere('kode', 'perbaikan')?->id : null) == $j->id ? 'selected' : '' }}>{{ $j->nama }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="prioritas">Prioritas</label>
                        <select class="form-select" id="prioritas" name="prioritas">
                            @foreach (\App\Models\WorkOrder::PRIORITAS as $k => $v)
                                <option value="{{ $k }}" {{ old('prioritas', 'normal') === $k ? 'selected' : '' }}>{{ $v }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="jadwal">Jadwal</label>
                        <input type="datetime-local" class="form-control" id="jadwal" name="jadwal" value="{{ old('jadwal') }}">
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="deskripsi">Keterangan pekerjaan</label>
                        <textarea class="form-control" id="deskripsi" name="deskripsi" rows="4" maxlength="2000" required placeholder="mis. Kabel fiber putus di Dusun Krajan, 12 pelanggan down sejak 07.00">{{ old('deskripsi', $deskripsiAwal) }}</textarea>
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="alamat">Lokasi / alamat pekerjaan</label>
                        @include('partials.lokasi_wo', ['nilai' => old('alamat')])
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="titik">Titik lokasi (koordinat) <span class="text-muted small">(opsional)</span></label>
                        <input type="text" class="form-control @error('titik') is-invalid @enderror" id="titik" name="titik" maxlength="500" value="{{ old('titik') }}" placeholder="-7.12345, 112.12345 atau tempel tautan Google Maps">
                        @error('titik')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <div class="form-text">Isi bila lokasi bukan rumah pelanggan (mis. tiang / ODP / tarik kabel). Dipakai memeriksa lokasi GPS teknisi saat Mulai & Selesai. Kosong = memakai koordinat pelanggan di Billing.</div>
                    </div>
                </div>
            </div>

            <div class="card">
                <h5 class="card-header d-flex justify-content-between align-items-center">
                    <span>Tiket pelanggan terbuka</span>
                    <span class="badge bg-label-primary" id="jumlahTiket">0 dipilih</span>
                </h5>
                <div class="card-body">
                    @if ($tiket->isEmpty())
                        <div class="text-muted small">Tidak ada tiket terbuka.</div>
                    @else
                        <p class="small text-muted mb-2">Centang tiket yang ditangani work order ini. Pelanggannya ikut masuk daftar, dan tiket otomatis selesai saat work order selesai.</p>
                        <input type="search" class="form-control form-control-sm mb-2" id="saringTiket" placeholder="saring: nama, desa, nomor tiket">
                        <div class="border rounded" style="max-height: 260px; overflow-y: auto">
                            @foreach ($tiket as $t)
                                <label class="d-flex gap-2 p-2 border-bottom small baris-tiket" data-alamat="{{ $t->pelanggan ? \App\Models\WorkOrder::alamatPelanggan($t->pelanggan) : '' }}" data-kode-pelanggan="{{ $t->pelanggan['kode'] ?? '' }}" data-desa="{{ mb_strtolower($t->desa ?? '') }}" data-cari="{{ mb_strtolower($t->nomor . ' ' . $t->namaPelanggan() . ' ' . $t->desa) }}">
                                    <input class="form-check-input mt-1 cek-tiket" type="checkbox" name="tiket_ids[]" value="{{ $t->id }}" {{ in_array($t->id, $tiketLama) ? 'checked' : '' }}>
                                    <span>
                                        <strong>{{ $t->nomor }}</strong> · {{ $t->namaPelanggan() }} <span class="text-muted">{{ $t->desa }}</span>
                                        <span class="d-block text-muted">{{ \App\Models\Tiket::KATEGORI[$t->kategori] ?? $t->kategori }}: {{ \Illuminate\Support\Str::limit($t->keluhan, 80) }}</span>
                                    </span>
                                </label>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="card">
                <h5 class="card-header">Sasaran <span id="labelWajib" class="badge bg-label-danger ms-1">wajib untuk jenis ini</span></h5>
                <div class="card-body">
                    <div class="d-flex flex-wrap gap-3 mb-3">
                        @foreach (\App\Models\WorkOrder::CAKUPAN as $k => $v)
                            <div class="form-check">
                                <input class="form-check-input pilih-cakupan" type="radio" name="cakupan" id="cakupan-{{ $k }}" value="{{ $k }}" {{ $cakupanLama === $k ? 'checked' : '' }}>
                                <label class="form-check-label" for="cakupan-{{ $k }}">{{ $v }}</label>
                            </div>
                        @endforeach
                    </div>

                    {{-- satu atau lebih pelanggan --}}
                    <div data-cakupan="pelanggan">
                        @unless ($billingSiap)
                            <div class="alert alert-warning small">Koneksi Billing belum diatur di .env. Gunakan "tambah manual".</div>
                        @endunless
                        <div class="input-group input-group-merge mb-3">
                            <span class="input-group-text"><i class="bx bx-search"></i></span>
                            <input type="search" class="form-control" id="cariPelanggan" placeholder="klik untuk melihat daftar, atau ketik nama / kode / no. HP" {{ $billingSiap ? '' : 'disabled' }}>
                        </div>

                        <div class="fw-semibold small mb-1">Pelanggan terdampak <span class="badge bg-label-primary" id="jumlahPelanggan">0</span></div>
                        <ul class="list-group small mb-2" id="daftarPelanggan">
                            @foreach ($kodeLama as $kode)
                                <li class="list-group-item d-flex justify-content-between align-items-center" data-kode="{{ $kode }}">
                                    <span>{{ $kode }}</span>
                                    <input type="hidden" name="pelanggan_kode[]" value="{{ $kode }}">
                                    <input type="hidden" name="pelanggan_alamat[]" value="{{ $alamatLama[$loop->index] ?? '' }}">
                                    <button type="button" class="btn btn-sm btn-link text-danger p-0 hapus-baris">hapus</button>
                                </li>
                            @endforeach
                        </ul>
                        <div id="daftarManual">
                            @foreach ($manualLama as $i => $m)
                                @include('admin.fsm.partials.pelanggan_manual', ['i' => $i, 'm' => $m])
                            @endforeach
                        </div>
                        @unless ($wajibBilling)
                            <button type="button" class="btn btn-sm btn-outline-secondary" id="tambahManual"><i class="bx bx-plus"></i> Tambah manual (belum ada di Billing / Billing tidak bisa dihubungi)</button>
                        @endunless
                    </div>

                    {{-- satu desa --}}
                    <div data-cakupan="desa" class="d-none">
                        <label class="form-label" for="desa">Desa / blok terdampak</label>
                        @if ($desa)
                            <div class="input-group input-group-merge">
                                <span class="input-group-text"><i class="bx bx-map-pin"></i></span>
                                <input type="text" class="form-control" id="desa" name="desa" maxlength="150" value="{{ old('desa') }}" placeholder="klik untuk memilih desa, atau ketik untuk menyaring">
                            </div>
                        @else
                            <input type="text" class="form-control" id="desa" name="desa" maxlength="150" value="{{ old('desa') }}" placeholder="ketik nama desa">
                            <div class="form-text text-warning">{{ $desaGalat ?? 'Daftar desa dari Billing tidak tersedia.' }} Nama desa diketik manual.</div>
                        @endif
                        <div class="form-text">Untuk gangguan massal (mis. kabel fiber putus): semua pelanggan desa ini dianggap terdampak, tidak perlu dipilih satu per satu.</div>
                        <button type="button" class="btn btn-sm btn-outline-primary mt-2" id="tiketDesa"><i class="bx bx-check-double"></i> Centang semua tiket terbuka dari desa ini</button>
                    </div>

                    <div data-cakupan="tanpa" class="d-none small text-muted">
                        Untuk pekerjaan jaringan / kantor yang tidak terkait pelanggan tertentu (mis. pemeliharaan, cek kualitas).
                    </div>
                </div>
            </div>
            <button type="submit" class="btn btn-primary w-100 mt-4"><i class="bx bx-send me-1"></i> Simpan & umumkan ke teknisi</button>
        </div>
    </div>
</form>

<template id="templatManual">
    @include('admin.fsm.partials.pelanggan_manual', ['i' => '__I__', 'm' => []])
</template>

<script src="{{ asset('js/pilih-fsm.js') }}?v={{ filemtime(public_path('js/pilih-fsm.js')) }}"></script>
<script>
(function () {
    const url = @json(route('pelanggan-billing.cari'));
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const $ = (s) => document.querySelector(s);
    const kotak = $('#cariPelanggan'), daftar = $('#daftarPelanggan');

    // Lokasi mengikuti sasaran, urutannya sama dengan penyimpanan: pelanggan Billing, tiket, isi manual (WorkOrder::alamatTampil)
    const lokasi = LokasiOtomatis($('[data-lokasi]'));
    function aturLokasi() {
        const cakupan = document.querySelector('.pilih-cakupan:checked')?.value;
        if (cakupan === 'desa') {
            const d = $('#desa').value.trim();
            return lokasi.atur(d ? { teks: 'Desa ' + d, ket: 'Sesuai desa terdampak' } : { tunggu: 'Terisi otomatis setelah desa dipilih.' });
        }
        if (cakupan !== 'pelanggan') return lokasi.atur({ petunjuk: 'Opsional. Isi bila pekerjaan punya lokasi tertentu.' });
        const kode = new Set(), daftarAlamat = [];
        daftar.querySelectorAll('li').forEach((li) => { kode.add(li.dataset.kode); daftarAlamat.push(li.querySelector('[name="pelanggan_alamat[]"]')?.value.trim() || ''); });
        document.querySelectorAll('.cek-tiket:checked').forEach((c) => {
            const b = c.closest('.baris-tiket').dataset;
            if (b.kodePelanggan && kode.has(b.kodePelanggan)) return;
            if (b.kodePelanggan) kode.add(b.kodePelanggan);
            daftarAlamat.push(b.alamat.trim());
        });
        document.querySelectorAll('#daftarManual [name$="[alamat]"]').forEach((i) => daftarAlamat.push(i.value.trim()));
        if (!daftarAlamat.length) return lokasi.atur({ tunggu: 'Terisi otomatis setelah pelanggan dipilih.' });
        if (!daftarAlamat[0]) return lokasi.atur({ petunjuk: 'Pelanggan pertama belum punya alamat. Isi lokasinya bila perlu.' });
        lokasi.atur({ teks: daftarAlamat[0], ket: daftarAlamat.length > 1 ? 'Alamat pelanggan pertama dari ' + daftarAlamat.length + ' pelanggan' : 'Sesuai alamat pelanggan' });
    }

    function hitung() {
        aturLokasi();
        $('#jumlahPelanggan').textContent = daftar.children.length + $('#daftarManual').children.length;
        $('#jumlahTiket').textContent = document.querySelectorAll('.cek-tiket:checked').length + ' dipilih';
    }

    const sudahDipilih = (kode) => !!daftar.querySelector('[data-kode="' + CSS.escape(kode) + '"]');
    let pilihan = null;
    if (!kotak.disabled) {
        pilihan = PilihPelanggan(kotak, {
            url,
            tetapTerbuka: true, // bisa langsung pilih banyak pelanggan
            sudahDipilih,
            saatPilih(p) {
                const li = document.createElement('li');
                li.className = 'list-group-item d-flex justify-content-between align-items-center';
                li.dataset.kode = p.kode;
                li.innerHTML = '<span><strong>' + esc(p.nama) + '</strong> <span class="text-muted">' + esc([p.kode, p.desa].filter(Boolean).join(' · ')) + '</span></span>' +
                    '<input type="hidden" name="pelanggan_kode[]" value="' + esc(p.kode) + '">' +
                    '<input type="hidden" name="pelanggan_alamat[]" value="' + esc([p.alamat, p.desa].filter(Boolean).join(', ')) + '">' +
                    '<button type="button" class="btn btn-sm btn-link text-danger p-0 hapus-baris">hapus</button>';
                daftar.appendChild(li);
                hitung();
                peringatanWo(li, p);
            },
        });
    }
    // C2: peringatan (tidak memblokir) bila pelanggan sudah ada di WO yang masih berjalan → cegah WO ganda
    const urlWo = @json(route('pelanggan-billing.wo-aktif'));
    // garansi perbaikan: pelanggan yang WO-nya baru selesai mengeluh lagi
    function teksGaransi(g) {
        return '<i class="bx bx-shield-x"></i> <strong>Masa garansi perbaikan:</strong> ' + (g.url ? '<a href="' + esc(g.url) + '" target="_blank">' + esc(g.nomor) + '</a>' : esc(g.nomor)) +
            ' (' + esc(g.jenis) + ') selesai ' + esc(g.selesai) + ' — ' + (g.hari === 0 ? 'hari ini' : g.hari + ' hari lalu') + ', sisa garansi ' + g.sisa + ' hari. Teknisi: ' + esc(g.teknisi || '-') + '.' +
            (g.catatan ? '<div class="text-muted">Catatan pengerjaan lalu: ' + esc(g.catatan) + '</div>' : '') +
            '<div class="text-muted">WO untuk keluhan ini otomatis ditandai garansi; KPI teknisi di atas berkurang kecuali penyebabnya terbukti di luar kelalaian (alasan + foto, disetujui admin).</div>';
    }    function peringatanWo(li, p) {
        const qs = new URLSearchParams();
        [['id', p.id], ['kode', p.kode], ['desa', p.desa]].forEach(([k, v]) => { if (v) qs.set(k, v); });
        fetch(urlWo + '?' + qs, { headers: { Accept: 'application/json' } })
            .then((r) => r.ok ? r.json() : { data: [] })
            .then((j) => {
                if (!li.isConnected) return;
                if (j.garansi) {
                    li.classList.add('flex-wrap');
                    const g = document.createElement('div');
                    g.className = 'w-100 small alert alert-warning py-1 px-2 mt-1 mb-0';
                    g.innerHTML = teksGaransi(j.garansi);
                    li.appendChild(g);
                }
                if (!(j.data || []).length) return;
                li.classList.add('flex-wrap');
                const div = document.createElement('div');
                div.className = 'w-100 small text-warning mt-1';
                div.innerHTML = '<i class="bx bx-error-circle"></i> Sudah ada WO berjalan: ' + j.data.map((w) =>
                    '<a href="' + esc(w.url) + '" target="_blank">' + esc(w.nomor) + '</a> (' + esc(w.status_label) + (w.cakupan === 'desa' ? ', gangguan desa' : '') + ')').join(', ') +
                    '. Pertimbangkan menautkan tiket ke WO itu daripada membuat WO baru.';
                li.appendChild(div);
            })
            .catch(() => {});
    }
    document.addEventListener('click', (e) => {
        const h = e.target.closest('.hapus-baris');
        if (h) { h.closest('li, .baris-manual').remove(); hitung(); if (pilihan) pilihan.segarkan(); }
    });
    $('#daftarManual').addEventListener('input', aturLokasi);
    ['input', 'change'].forEach((n) => $('#desa').addEventListener(n, aturLokasi));
    let nomorManual = {{ count($manualLama) + 100 }};
    $('#tambahManual')?.addEventListener('click', () => {
        const div = document.createElement('div');
        div.innerHTML = $('#templatManual').innerHTML.replaceAll('__I__', nomorManual++);
        $('#daftarManual').appendChild(div.firstElementChild);
        hitung();
    });

    // sasaran
    function tampilCakupan() {
        const pilih = document.querySelector('.pilih-cakupan:checked')?.value;
        document.querySelectorAll('[data-cakupan]').forEach((el) => {
            const aktif = el.dataset.cakupan === pilih;
            el.classList.toggle('d-none', !aktif);
            el.querySelectorAll('input, select').forEach((i) => { if (i.id !== 'cariPelanggan') i.disabled = !aktif; });
        });
        aturLokasi();
    }
    document.querySelectorAll('.pilih-cakupan').forEach((r) => r.addEventListener('change', tampilCakupan));
    tampilCakupan();
    const jenis = $('#jenis_pekerjaan_id');
    const wajib = () => $('#labelWajib').classList.toggle('d-none', jenis.selectedOptions[0]?.dataset.pelanggan !== '1');
    jenis.addEventListener('change', wajib);
    wajib();

    // tiket
    const saring = $('#saringTiket');
    if (saring) saring.addEventListener('input', () => {
        const q = saring.value.trim().toLowerCase();
        document.querySelectorAll('.baris-tiket').forEach((b) => b.classList.toggle('d-none', q !== '' && !b.dataset.cari.includes(q)));
    });
    document.querySelectorAll('.cek-tiket').forEach((c) => c.addEventListener('change', hitung));
    // jumlah tiket terbuka per desa, ditampilkan di daftar desa (tanda gangguan massal)
    const tiketPerDesa = {};
    document.querySelectorAll('.baris-tiket').forEach((b) => { if (b.dataset.desa) tiketPerDesa[b.dataset.desa] = (tiketPerDesa[b.dataset.desa] || 0) + 1; });
    const daftarDesa = @json($desa);
    if (daftarDesa.length) PilihDesa($('#desa'), daftarDesa, {
        info: (nama) => tiketPerDesa[nama.toLowerCase()] ? '<span class="badge bg-label-danger">' + tiketPerDesa[nama.toLowerCase()] + ' tiket</span>' : '',
    });
    $('#tiketDesa').addEventListener('click', () => {
        const desa = ($('#desa').value || '').trim().toLowerCase();
        if (!desa) return;
        document.querySelectorAll('.baris-tiket').forEach((b) => { if (b.dataset.desa === desa) b.querySelector('.cek-tiket').checked = true; });
        hitung();
    });
    hitung();
})();
</script>
@endsection
