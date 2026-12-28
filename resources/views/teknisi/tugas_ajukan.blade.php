@extends('layouts.app_sneat')

@section('title', 'Ajukan WO')

{{-- WO yang diajukan teknisi sendiri & langsung dikerjakan. Aturan: App\Services\PengajuanWo --}}
@section('content')
@php $sasaran = old('sasaran', $billingSiap ? 'billing' : 'mitra'); @endphp
<div class="mb-3">
    <a href="{{ route('tugas.index') }}" class="text-muted small"><i class="bx bx-chevron-left"></i> Tugas</a>
    <h4 class="fw-bold mb-1 mt-1">Ajukan WO</h4>
    <p class="text-muted mb-0">Untuk pekerjaan yang datang langsung ke Anda, misalnya ditelepon pelanggan. Anda bisa langsung bekerja; admin menyetujuinya nanti bersama laporan.</p>
</div>

@if ($errors->any())
    <div class="alert alert-danger small"><ul class="mb-0 ps-3">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
@endif

<form method="POST" action="{{ route('tugas.ajukan.store') }}" id="formAjukan">
    @csrf
    <input type="hidden" name="lat"><input type="hidden" name="lng"><input type="hidden" name="akurasi">
    <div class="card" style="max-width: 46rem">
        <div class="card-body">
            <div class="mb-3">
                <label class="form-label" for="jenis_pekerjaan_id">Jenis pekerjaan</label>
                <select name="jenis_pekerjaan_id" id="jenis_pekerjaan_id" class="form-select" required>
                    <option value="">Pilih jenis pekerjaan</option>
                    @foreach ($jenis as $j)
                        <option value="{{ $j->id }}" data-pelanggan="{{ $j->perlu_pelanggan ? 1 : 0 }}" @selected((string) old('jenis_pekerjaan_id') === (string) $j->id)>{{ $j->nama }}</option>
                    @endforeach
                </select>
            </div>

            <fieldset class="mb-3">
                <legend class="form-label mb-2" style="font-size: .75rem">Untuk siapa?</legend>
                <div class="d-flex flex-wrap gap-3 mb-2">
                    @foreach (['billing' => 'Pelanggan', 'mitra' => 'Mitra', 'tanpa' => 'Tanpa pelanggan'] as $k => $v)
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="sasaran" id="sasaran-{{ $k }}" value="{{ $k }}" @checked($sasaran === $k) @disabled($k === 'billing' && ! $billingSiap)>
                            <label class="form-check-label" for="sasaran-{{ $k }}">{{ $v }}</label>
                        </div>
                    @endforeach
                </div>

                <div data-sasaran="billing">
                    @if ($billingSiap)
                        <input type="hidden" name="pelanggan_kode" id="pelanggan_kode" value="{{ old('pelanggan_kode') }}">
                        <input type="hidden" name="pelanggan_label" id="pelanggan_label" value="{{ old('pelanggan_label') }}">
                        <div id="kotakCari">
                            <label class="visually-hidden" for="cariPelanggan">Cari pelanggan</label>
                            <div class="input-group input-group-merge">
                                <span class="input-group-text"><i class="bx bx-search"></i></span>
                                <input type="search" class="form-control" id="cariPelanggan" placeholder="Ketik nama atau kode pelanggan">
                            </div>
                        </div>
                        <div id="terpilih" class="border rounded p-2" hidden>
                            <div class="d-flex justify-content-between align-items-center gap-2">
                                <strong id="teksTerpilih" class="text-break"></strong>
                                <button type="button" class="btn btn-sm btn-outline-secondary flex-shrink-0" id="gantiPelanggan">Ganti</button>
                            </div>
                        </div>
                        <div id="infoPelanggan" class="small mt-2" role="status"></div>
                        <div class="form-text">Tidak ada di daftar? Hubungi admin agar pelanggannya didaftarkan. Nama tidak bisa diketik sendiri.</div>
                    @else
                        <div class="alert alert-warning small mb-0">Data pelanggan Billing belum terhubung. Hubungi admin untuk dibuatkan work order.</div>
                    @endif
                </div>

                <div data-sasaran="mitra" hidden>
                    <label class="visually-hidden" for="mitra">Mitra</label>
                    <select name="mitra" id="mitra" class="form-select">
                        <option value="">Pilih mitra</option>
                        @foreach ($mitra as $c)<option value="c{{ $c['id'] }}" @selected(old('mitra') === 'c' . $c['id'])>{{ $c['nama'] }}</option>@endforeach
                        @if ($mitraLuar->isNotEmpty())
                            <optgroup label="Mitra tanpa akun">
                                @foreach ($mitraLuar as $m)<option value="l{{ $m->id }}" data-alamat="{{ $m->alamat }}" @selected(old('mitra') === 'l' . $m->id)>{{ $m->nama }}</option>@endforeach
                            </optgroup>
                        @endif
                    </select>
                    <div class="form-text">Mitra baru didaftarkan admin lebih dulu.</div>
                </div>

                <div data-sasaran="tanpa" class="form-text" hidden>Hanya untuk pekerjaan jaringan atau kantor. Admin melihat tanda "tanpa pelanggan" saat memeriksa.</div>
                <div id="salahSasaran" class="text-danger small mt-1" role="alert" hidden>Jenis pekerjaan ini wajib memilih pelanggan atau mitra.</div>
            </fieldset>

            <div class="mb-3">
                <label class="form-label" for="alamat">Lokasi</label>
                @include('partials.lokasi_wo', ['nilai' => old('alamat')])
            </div>

            <div class="mb-3">
                <label class="form-label" for="deskripsi">Apa yang dikerjakan?</label>
                <textarea class="form-control" id="deskripsi" name="deskripsi" rows="3" minlength="10" maxlength="2000" required placeholder="mis. pelanggan telepon, internet mati sejak pagi, lampu LOS merah">{{ old('deskripsi') }}</textarea>
            </div>

            <div class="mb-3">
                <label class="form-label" for="mulai">Mulai dikerjakan</label>
                <input type="datetime-local" class="form-control" id="mulai" name="mulai" required style="max-width: 16rem"
                    min="{{ now()->subHours(\App\Services\PengajuanWo::MAKS_MUNDUR_JAM)->format('Y-m-d\TH:i') }}" value="{{ old('mulai', now()->format('Y-m-d\TH:i')) }}">
                <div class="form-text">Ajukan sebelum mulai bekerja. Jam yang dimundurkan terlihat oleh admin.</div>
            </div>

            @if ($rekan->isNotEmpty())
                <details class="mb-3" @if (old('rekan')) open @endif>
                    <summary class="form-label mb-0">Rekan yang ikut <span class="text-muted">(opsional)</span></summary>
                    <div class="row g-1 mt-1">
                        @foreach ($rekan as $r)
                            <div class="col-12 col-sm-6">
                                <div class="form-check py-1">
                                    <input class="form-check-input" type="checkbox" name="rekan[]" value="{{ $r->id }}" id="rekan-{{ $r->id }}" @checked(in_array($r->id, (array) old('rekan', [])))>
                                    <label class="form-check-label" for="rekan-{{ $r->id }}">{{ $r->name }}@if ($r->role === 'magang') <span class="text-muted small">magang</span>@endif</label>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </details>
            @endif

            <button type="submit" class="btn btn-primary w-100" id="tombolAjukan"><i class="bx bx-play me-1"></i> Ajukan &amp; mulai kerjakan</button>
        </div>
    </div>
</form>
@endsection

@section('js')
<script src="{{ asset('js/pilih-fsm.js') }}?v={{ filemtime(public_path('js/pilih-fsm.js')) }}"></script>
<script>
(function () {
    const $ = (s) => document.querySelector(s);
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const form = $('#formAjukan'), jenis = $('#jenis_pekerjaan_id');

    // lokasi mengikuti pelanggan / mitra yang dipilih
    const lokasi = LokasiOtomatis($('[data-lokasi]'));
    let alamatBilling = null; // {kode, alamat, desa} dari server; alamat null = tidak terbaca
    function aturLokasi() {
        const s = pilihan(), kode = $('#pelanggan_kode')?.value;
        if (s === 'billing') {
            const a = alamatBilling && alamatBilling.kode === kode ? alamatBilling : null;
            if (!kode) lokasi.atur({ tunggu: 'Terisi otomatis setelah pelanggan dipilih.' });
            else if (!a) lokasi.atur({ tunggu: 'Mengambil alamat pelanggan…' });
            else if (a.alamat === null) lokasi.atur({ tunggu: 'Memakai alamat pelanggan di Billing.' });
            else if (a.alamat === '') lokasi.atur({ petunjuk: 'Pelanggan ini belum punya alamat di Billing.' + (a.desa ? ' Kosongkan bila cukup nama desanya: ' + a.desa + '.' : ''), wajib: !a.desa });
            else lokasi.atur({ teks: a.alamat, ket: 'Sesuai alamat pelanggan' });
        } else if (s === 'mitra') {
            const o = $('#mitra').selectedOptions[0], a = (o?.dataset.alamat || '').trim();
            lokasi.atur(!o?.value ? { tunggu: 'Pilih mitra lebih dulu.' } : a ? { teks: a, ket: 'Sesuai alamat mitra' } : { petunjuk: 'Mitra ini belum punya alamat tersimpan. Tulis lokasi pekerjaannya.', wajib: true });
        } else lokasi.atur({ petunjuk: 'Tulis lokasi pekerjaannya.', wajib: true });
    }

    // sasaran
    const pilihan = () => form.querySelector('[name="sasaran"]:checked')?.value;
    const perlu = () => jenis.selectedOptions[0]?.dataset.pelanggan === '1';
    function tampil() {
        const s = pilihan();
        document.querySelectorAll('[data-sasaran]').forEach((el) => { el.hidden = el.dataset.sasaran !== s; });
        const salah = s === 'tanpa' && perlu();
        $('#salahSasaran').hidden = !salah;
        if ($('#mitra')) $('#mitra').required = s === 'mitra';
        aturLokasi();
        return !salah;
    }
    form.querySelectorAll('[name="sasaran"]').forEach((r) => r.addEventListener('change', tampil));
    jenis.addEventListener('change', tampil);
    $('#mitra').addEventListener('change', aturLokasi);
    tampil();

    // pelanggan Billing
    const kode = $('#pelanggan_kode'), info = $('#infoPelanggan');
    if (kode) {
        const label = $('#pelanggan_label');
        const gambar = () => {
            $('#terpilih').hidden = !kode.value;
            $('#kotakCari').hidden = !!kode.value;
            $('#teksTerpilih').textContent = label.value || kode.value;
        };
        const cek = (p) => {
            info.textContent = '';
            aturLokasi();
            const alamat = (d) => { if (kode.value === p.kode) { alamatBilling = { kode: p.kode, alamat: d?.alamat ?? null, desa: d?.desa }; aturLokasi(); } };
            const qs = new URLSearchParams();
            [['id', p.id], ['kode', p.kode], ['desa', p.desa]].forEach(([k, v]) => { if (v) qs.set(k, v); });
            fetch(@json(route('tugas.ajukan.cek')) + '?' + qs, { headers: { Accept: 'application/json' } }).then((r) => r.ok ? r.json() : null).then((d) => {
                alamat(d);
                if (!d || kode.value !== p.kode) return;
                info.innerHTML = d.wo.map((w) => w.desa
                    ? '<div class="alert alert-warning py-2 mb-1">Ada gangguan massal di desa ini: <a href="' + esc(w.url) + '">' + esc(w.nomor) + '</a>. Gabung ke sana bila kendalanya sama.</div>'
                    : '<div class="alert alert-danger py-2 mb-1">Sudah ada work order berjalan: <a href="' + esc(w.url) + '"><strong>' + esc(w.nomor) + '</strong></a> (' + esc(w.status) + (w.teknisi ? ', ' + esc(w.teknisi) : '') + '). Buka untuk mengambil atau bergabung.</div>').join('')
                    + (d.garansi ? '<div class="alert alert-warning py-2 mb-1">Keluhan berulang: ' + esc(d.garansi.nomor) + ' selesai ' + esc(d.garansi.selesai) + ' masih masa garansi. Penyebabnya diisi saat Selesai.</div>' : '');
            }).catch(() => alamat(null));
        };
        PilihPelanggan($('#cariPelanggan'), {
            url: @json(route('tugas.ajukan.cari')), minHuruf: 3, pesanGalat: 'Data pelanggan tidak bisa dimuat. Coba lagi, atau hubungi admin.',
            saatPilih(p) { kode.value = p.kode; label.value = [p.nama, p.kode, p.desa].filter(Boolean).join(' · '); gambar(); cek(p); },
        });
        $('#gantiPelanggan').addEventListener('click', () => { kode.value = ''; label.value = ''; info.textContent = ''; lokasi.ikuti(); aturLokasi(); gambar(); $('#cariPelanggan').focus(); });
        gambar();
        if (kode.value) cek({ kode: kode.value });
    }

    // kirim: cek pilihan, ambil lokasi, sekali saja
    let terkirim = false;
    form.addEventListener('submit', (e) => {
        e.preventDefault();
        if (terkirim) return;
        if (!tampil()) { $('#salahSasaran').scrollIntoView({ block: 'center' }); return; }
        if (pilihan() === 'billing' && !kode?.value) { info.innerHTML = '<span class="text-danger">Cari lalu pilih pelanggan dari daftar.</span>'; $('#cariPelanggan')?.focus(); return; }
        terkirim = true;
        const b = $('#tombolAjukan');
        b.disabled = true;
        b.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Mengambil lokasi…';
        let sudah = false;
        const kirim = () => { if (!sudah) { sudah = true; form.submit(); } };
        if (!navigator.geolocation) { kirim(); return; }
        setTimeout(kirim, 15000); // GPS lambat: tetap kirim (tercatat tanpa lokasi)
        navigator.geolocation.getCurrentPosition((p) => {
            form.lat.value = p.coords.latitude; form.lng.value = p.coords.longitude; form.akurasi.value = Math.round(p.coords.accuracy || 0);
            kirim();
        }, kirim, { enableHighAccuracy: true, timeout: 12000, maximumAge: 60000 });
    });
    window.addEventListener('pageshow', (e) => { if (e.persisted) location.reload(); });
})();
</script>
@endsection
