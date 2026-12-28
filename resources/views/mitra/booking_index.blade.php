@extends('layouts.app_sneat_mitra')

@section('title', 'Booking Order Jasa')

@section('content')
@php
    $jenisMitra = \App\Models\LaporanKerja::JENIS_MITRA;
    $adaPelanggan = count($pelanggan) > 0;
@endphp
<h4 class="fw-bold mb-1">Booking Order Jasa</h4>
<p class="text-muted mb-4">Pesan pekerjaan teknisi untuk pelanggan Anda. Jam yang dipilih masih berupa <strong>permintaan</strong>: admin menyesuaikan dengan jadwal kegiatan lain, lalu mengabari jadwal pastinya.</p>

@php $k = $ketersediaan ?? null; @endphp
@if ($k)
    <div class="alert alert-{{ $k['warna'] }} d-flex align-items-start gap-2 mb-4" role="status">
        <i class="bx {{ $k['status'] === 'kosong' ? 'bx-check-circle' : ($k['status'] === 'sibuk' ? 'bx-wrench' : 'bx-calendar') }} fs-4"></i>
        <div><strong>Saat ini: {{ $k['judul'] }}.</strong> {{ $k['pesan'] }}</div>
    </div>
@endif

<div class="row g-4">
    <div class="col-lg-5">
        <div class="card">
            <h5 class="card-header">Booking baru</h5>
            <div class="card-body">
                @if (! $adaPelanggan)
                    <div class="alert alert-warning mb-0">Akun Anda belum terhubung ke pelanggan mana pun, atau data pelanggan sedang tidak bisa diambil. Hubungi admin.</div>
                @else
                <form method="POST" action="{{ route('booking-mitra.store') }}" enctype="multipart/form-data" id="form-booking">
                    @csrf
                    @if (count($pelanggan) > 1)
                        <div class="mb-3">
                            <label class="form-label" for="customer_id">Pelanggan <span class="text-danger">*</span></label>
                            <select class="form-select" id="customer_id" name="customer_id" required>
                                <option value="">Pilih pelanggan</option>
                                @foreach ($pelanggan as $id => $nama)
                                    <option value="{{ $id }}" @selected((int) old('customer_id') === (int) $id)>{{ $nama }}</option>
                                @endforeach
                            </select>
                        </div>
                    @else
                        <input type="hidden" name="customer_id" value="{{ array_key_first($pelanggan) }}">
                        <p class="mb-3"><span class="text-muted">Pelanggan:</span> <strong>{{ reset($pelanggan) }}</strong></p>
                    @endif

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
                        <label class="form-label" for="jadwal_minta">Permintaan tanggal &amp; jam <span class="text-danger">*</span></label>
                        <input type="datetime-local" class="form-control" id="jadwal_minta" name="jadwal_minta" required
                            min="{{ now()->format('Y-m-d') }}T00:00" value="{{ old('jadwal_minta') }}">
                        <div class="form-text">Masih permintaan. Admin bisa menyesuaikan jamnya bila bentrok dengan kegiatan utama.</div>
                        <div id="info-ketersediaan" class="alert small py-2 mt-2 mb-0 d-none" role="status" aria-live="polite"></div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="alamat">Alamat lokasi <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="alamat" name="alamat" maxlength="255" required value="{{ old('alamat') }}">
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="link_maps">Titik lokasi</label>
                        <input type="text" class="form-control" id="link_maps" name="link_maps" maxlength="500" value="{{ old('link_maps') }}"
                            placeholder="Link Google Maps atau koordinat, mis. -7.12345, 112.12345">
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
                        <textarea class="form-control" id="deskripsi" name="deskripsi" rows="4" maxlength="2000" required
                            placeholder="mis. pasang 2 titik internet baru di lantai 2; perangkat sudah tersedia">{{ old('deskripsi') }}</textarea>
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="foto">Foto lampiran</label>
                        <input type="file" class="form-control" id="foto" name="foto[]" accept="image/*" multiple>
                        <div class="form-text">Opsional, maksimal {{ \App\Models\BookingMitra::MAKS_FOTO }} foto (masing-masing ≤ 5 MB).</div>
                    </div>

                    <button type="submit" class="btn btn-primary w-100"><i class="bx bx-send me-1"></i> Kirim booking</button>
                </form>
                @endif
            </div>
        </div>
    </div>

    <div class="col-lg-7">
        <div class="card">
            <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                <h5 class="mb-0">Booking saya</h5>
                <form method="GET" class="m-0">
                    <select name="status" class="form-select form-select-sm" onchange="this.form.submit()" aria-label="Status">
                        <option value="">Semua status</option>
                        @foreach (\App\Models\BookingMitra::STATUS as $k => $v)
                            <option value="{{ $k }}" @selected(request('status') === $k)>{{ $v }}</option>
                        @endforeach
                    </select>
                </form>
            </div>
            <div class="list-group list-group-flush">
                @forelse ($booking as $b)
                    @php [$labelStatus, $warnaStatus] = $b->statusTampil(); @endphp
                    <div class="list-group-item py-3" id="booking-{{ $b->id }}">
                        <div class="d-flex flex-wrap justify-content-between gap-2 mb-1">
                            <div>
                                <strong>{{ $b->nomor }}</strong>
                                <span class="badge bg-label-{{ \App\Models\LaporanKerja::warnaJenisMitra($b->jenis_pekerjaan) }} ms-1">{{ $b->labelJenis() }}</span>
                                @if ($b->dicatatAdmin())<span class="badge bg-label-secondary ms-1"><i class="bx bx-phone"></i> dicatat admin</span>@endif
                            </div>
                            <span class="badge bg-label-{{ $warnaStatus }}">{{ $labelStatus }}</span>
                        </div>
                        <div class="small text-muted mb-1">{{ $pelanggan[(int) $b->customer_id] ?? '-' }} · {{ $b->alamat }}</div>
                        <div class="small mb-1">
                            <i class="bx bx-time-five"></i>
                            @if ($b->jadwal_setuju)
                                Jadwal: <strong>{{ $b->jadwal_setuju->translatedFormat('d M Y H:i') }}</strong>
                                @unless ($b->jadwal_setuju->equalTo($b->jadwal_minta))
                                    <span class="text-muted">(permintaan {{ $b->jadwal_minta->translatedFormat('d M H:i') }})</span>
                                @endunless
                            @else
                                Permintaan: {{ $b->jadwal_minta->translatedFormat('d M Y H:i') }} <span class="text-muted">(belum dikonfirmasi)</span>
                            @endif
                        </div>
                        @if ($b->workOrder && $b->workOrder->penugasan->isNotEmpty())
                            <div class="small mb-1"><i class="bx bx-user"></i> Teknisi:
                                {{ $b->workOrder->penugasan->map(fn ($p) => $namaTeknisi[$p->user_id] ?? null)->filter()->implode(', ') ?: '-' }}
                            </div>
                        @endif
                        <div class="small" style="white-space: pre-line;">{{ \Illuminate\Support\Str::limit($b->deskripsi, 300) }}</div>
                        @if ($b->tanggapan)
                            <div class="alert alert-{{ $b->status === 'ditolak' ? 'danger' : 'info' }} small py-2 mt-2 mb-0"><strong>Admin:</strong> {{ $b->tanggapan }}</div>
                        @endif
                        <div data-foto-grup class="d-flex flex-wrap gap-2 mt-2">
                            @foreach ((array) $b->foto as $f)
                                <a href="{{ asset('storage/' . $f) }}" target="_blank" data-foto rel="noopener"><img src="{{ asset('storage/' . $f) }}" alt="Lampiran {{ $b->nomor }}" class="rounded border" style="width: 56px; height: 56px; object-fit: cover;"></a>
                            @endforeach
                            @if ($b->linkMapsAman())
                                <a href="{{ $b->linkMapsAman() }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary"><i class="bx bx-map"></i> Lokasi</a>
                            @endif
                            @if ($b->status === 'selesai')
                                <a href="{{ route('laporan-mitra.index', ['jenis' => $b->jenis_pekerjaan]) }}" class="btn btn-sm btn-outline-success"><i class="bx bx-file"></i> Lihat laporan</a>
                            @endif
                            @if ($b->status === 'menunggu')
                                <form method="POST" action="{{ route('booking-mitra.batal', $b->id) }}" class="ms-auto m-0" onsubmit="return confirm('Batalkan booking {{ $b->nomor }}?')">
                                    @csrf
                                    <button type="submit" class="btn btn-sm btn-outline-danger"><i class="bx bx-x"></i> Batalkan</button>
                                </form>
                            @endif
                        </div>
                    </div>
                @empty
                    <div class="list-group-item text-center text-muted py-5">Belum ada booking.</div>
                @endforelse
            </div>
        </div>
        <div class="mt-3">{{ $booking->links('pagination::bootstrap-5') }}</div>
    </div>
</div>
@endsection

@section('js')
<script>
    // batasi jumlah foto di sisi browser (server tetap memeriksa)
    document.getElementById('foto')?.addEventListener('change', function () {
        if (this.files.length > {{ \App\Models\BookingMitra::MAKS_FOTO }}) {
            alert('Maksimal {{ \App\Models\BookingMitra::MAKS_FOTO }} foto.');
            this.value = '';
        }
    });
    // keterangan kesibukan teknisi untuk jam yang diminta (hanya info; order tetap bisa dikirim)
    (function () {
        const input = document.getElementById('jadwal_minta');
        const kotak = document.getElementById('info-ketersediaan');
        if (!input || !kotak) return;
        let urut = 0;
        function cek() {
            if (!input.value) { kotak.classList.add('d-none'); return; }
            const ke = ++urut;
            fetch('{{ route('booking-mitra.ketersediaan') }}?waktu=' + encodeURIComponent(input.value), { headers: { 'Accept': 'application/json' } })
                .then(r => r.ok ? r.json() : null)
                .then(d => {
                    if (!d || ke !== urut) return;
                    kotak.className = 'alert alert-' + d.warna + ' small py-2 mt-2 mb-0';
                    kotak.textContent = '';
                    const b = document.createElement('strong');
                    b.textContent = d.judul + '. ';
                    kotak.append(b, document.createTextNode(d.pesan));
                })
                .catch(() => kotak.classList.add('d-none'));
        }
        input.addEventListener('change', cek);
        cek();
    })();
    // cegah kirim dua kali
    document.getElementById('form-booking')?.addEventListener('submit', function (e) {
        if (this.dataset.terkirim === '1') { e.preventDefault(); return; }
        this.dataset.terkirim = '1';
        this.querySelector('button[type=submit]').disabled = true;
    });
</script>
@endsection
