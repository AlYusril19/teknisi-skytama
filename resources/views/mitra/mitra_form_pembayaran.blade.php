@extends('layouts.app_sneat_mitra')

@section('title', 'Pembayaran Tagihan')

@section('content')
@php
    $sisa = max(0, $totalTagihan - $totalBayar);
    $menunggu = $listPembayaran->where('status', 'pending')->sum('jumlah_dibayar');
    $dikonfirmasi = $totalBayar - $menunggu;
    $adaRekening = $rekening->isNotEmpty();
    $metodeLama = old('metode', 'transfer');
    [$labelStatus, $warnaStatus] = $penagihan->statusTampil();
@endphp

<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-4">
    <div>
        <a href="{{ route('penagihan-mitra.index') }}" class="text-muted small"><i class="bx bx-chevron-left"></i> Kembali ke daftar tagihan</a>
        <h4 class="fw-bold mb-1 mt-1">Pembayaran Tagihan</h4>
        <p class="text-muted mb-0">
            Tagihan {{ \Carbon\Carbon::parse($penagihan->tanggal_tagihan)->translatedFormat('d M Y') }} · Invoice {{ $penagihan->nomorInvoice() }}
            <span class="badge bg-label-{{ $warnaStatus }} ms-1">{{ $labelStatus }}</span>
        </p>
    </div>
    <a href="{{ route('penagihan-mitra.show', $penagihan->id) }}" class="btn btn-sm btn-outline-secondary"><i class="bx bx-show-alt me-1"></i> Rincian tagihan</a>
</div>

<div class="row g-3 mb-4">
    @foreach ([
        ['Total tagihan', $totalTagihan, 'bx-receipt', 'primary'],
        ['Sudah dibayar', $dikonfirmasi, 'bx-check-circle', 'success'],
        ['Menunggu konfirmasi', $menunggu, 'bx-time-five', 'warning'],
        ['Sisa tagihan', $sisa, 'bx-wallet', 'danger'],
    ] as [$label, $nilai, $ikon, $warna])
        <div class="col-6 col-lg-3">
            <div class="card h-100">
                <div class="card-body d-flex align-items-center gap-3 py-3">
                    <span class="avatar flex-shrink-0"><span class="avatar-initial rounded bg-label-{{ $warna }}"><i class="bx {{ $ikon }}"></i></span></span>
                    <div class="min-w-0">
                        <small class="text-muted d-block">{{ $label }}</small>
                        <div class="fw-bold text-truncate" @if ($label === 'Sisa tagihan') data-sisa="{{ (int) $sisa }}" @endif>{{ formatRupiah($nilai) }}</div>
                    </div>
                </div>
            </div>
        </div>
    @endforeach
</div>

<div class="row g-4">
    {{-- form pembayaran --}}
    <div class="col-lg-6">
        <div class="card">
            <h5 class="card-header">Bayar tagihan</h5>
            <div class="card-body">
                @if ($sisa <= 0)
                    <div class="text-center text-muted py-4">
                        <i class="bx bx-check-circle bx-md text-success d-block mb-2"></i>
                        @if ($menunggu > 0)
                            Seluruh tagihan sudah dibayar dan sedang menunggu konfirmasi admin.
                        @else
                            Tagihan ini sudah lunas. Terima kasih.
                        @endif
                    </div>
                @else
                    <form method="POST" action="{{ route('pembayaran-mitra.store') }}" enctype="multipart/form-data" id="form-bayar">
                        @csrf
                        <input type="hidden" name="penagihan_id" value="{{ $id }}">
                        <input type="hidden" name="kunci_kirim" value="{{ old('kunci_kirim', (string) \Illuminate\Support\Str::uuid()) }}">

                        {{-- 1. cara bayar --}}
                        <div class="mb-3">
                            <label class="form-label d-block">Cara pembayaran <span class="text-danger">*</span></label>
                            <div class="d-flex flex-wrap gap-2">
                                @foreach (\App\Models\Pembayaran::METODE as $kode => $label)
                                    <input type="radio" class="btn-check" name="metode" id="metode_{{ $kode }}" value="{{ $kode }}" autocomplete="off" @checked($metodeLama === $kode) required>
                                    <label class="btn btn-outline-primary" for="metode_{{ $kode }}"><i class="bx {{ $kode === 'tunai' ? 'bx-money' : 'bx-transfer' }} me-1"></i> {{ $label }}</label>
                                @endforeach
                            </div>
                        </div>

                        {{-- 2. rekening tujuan (khusus transfer) --}}
                        <div class="mb-3" id="bagian-transfer">
                            <label class="form-label d-block">Rekening tujuan transfer @if ($adaRekening)<span class="text-danger">*</span>@endif</label>
                            @if (! $adaRekening)
                                <div class="alert alert-secondary small mb-0">Rekening tujuan belum diatur admin. Silakan transfer seperti biasa lalu unggah bukti transfernya.</div>
                            @else
                                <div class="d-grid gap-2" role="radiogroup" aria-label="Rekening tujuan">
                                    @foreach ($rekening as $rek)
                                        <label class="border rounded p-3 d-flex gap-3 align-items-start rekening-pilihan" for="bank_{{ $rek->id }}" style="cursor: pointer">
                                            <input class="form-check-input mt-1 flex-shrink-0" type="radio" name="bank_id" id="bank_{{ $rek->id }}" value="{{ $rek->id }}"
                                                @checked((int) old('bank_id', $rekening->count() === 1 ? $rek->id : 0) === $rek->id)>
                                            <span class="flex-grow-1 min-w-0">
                                                <span class="d-block fw-semibold">{{ $rek->nama_bank }}</span>
                                                <span class="d-flex align-items-center gap-2 flex-wrap">
                                                    <span class="font-monospace fs-5" data-nomor>{{ $rek->nomor_rekening }}</span>
                                                    <button type="button" class="btn btn-xs btn-sm btn-outline-secondary py-0 px-2" data-salin="{{ preg_replace('/\D/', '', $rek->nomor_rekening) }}" aria-label="Salin nomor rekening {{ $rek->nama_bank }}">
                                                        <i class="bx bx-copy"></i> <span>Salin</span>
                                                    </button>
                                                </span>
                                                <small class="text-muted d-block">a.n. {{ $rek->atas_nama }}@if ($rek->cabang) · {{ $rek->cabang }}@endif</small>
                                                @if ($rek->catatan)<small class="text-info d-block mt-1"><i class="bx bx-info-circle"></i> {{ $rek->catatan }}</small>@endif
                                            </span>
                                        </label>
                                    @endforeach
                                </div>
                                <div class="mt-3">
                                    <label class="form-label" for="nama_pengirim">Nama pemilik rekening pengirim</label>
                                    <input type="text" class="form-control" id="nama_pengirim" name="nama_pengirim" maxlength="100" value="{{ old('nama_pengirim') }}" placeholder="Sesuai nama di rekening Anda">
                                    <div class="form-text">Opsional, membantu admin mencocokkan transfer di mutasi bank.</div>
                                </div>
                            @endif
                            <details class="mt-3" @if (old('nomor_referensi') || old('bank_pengirim') || old('rekening_pengirim') || old('waktu_transfer') || $errors->hasAny(['nomor_referensi', 'bank_pengirim', 'rekening_pengirim', 'waktu_transfer'])) open @endif>
                                <summary class="text-primary small" style="cursor: pointer">Detail transfer (opsional): no. referensi, bank & jam transfer</summary>
                                <div class="mt-2">@include('partials.isian_pengirim', ['awalan' => 'mitra'])</div>
                            </details>
                        </div>

                        {{-- 3. nominal & tanggal --}}
                        <div class="row g-3 mb-3">
                            <div class="col-sm-7">
                                <label class="form-label" for="jumlah_dibayar">Jumlah dibayar <span class="text-danger">*</span></label>
                                <div class="input-group">
                                    <span class="input-group-text">Rp</span>
                                    <input type="number" class="form-control" id="jumlah_dibayar" name="jumlah_dibayar" value="{{ old('jumlah_dibayar', (int) $sisa) }}" min="1" max="{{ (int) $sisa }}" required inputmode="numeric">
                                </div>
                                <div class="form-text">Maksimal sisa tagihan {{ formatRupiah($sisa) }}. Boleh diangsur.</div>
                            </div>
                            <div class="col-sm-5">
                                <label class="form-label" for="tanggal_bayar">Tanggal bayar <span class="text-danger">*</span></label>
                                <input type="date" class="form-control" id="tanggal_bayar" name="tanggal_bayar" value="{{ old('tanggal_bayar', date('Y-m-d')) }}" max="{{ date('Y-m-d') }}" required>
                            </div>
                        </div>

                        {{-- 4. bukti --}}
                        <div class="mb-3">
                            <label class="form-label" for="foto">Bukti pembayaran <span class="text-danger">*</span></label>
                            <input type="file" class="form-control" name="foto" id="foto" accept="image/*" required>
                            <div class="form-text">Foto atau tangkapan layar bukti transfer / kuitansi, maks. 5 MB. Foto besar diperkecil otomatis.</div>
                            <div id="imagePreview" class="mt-2"></div>
                        </div>

                        <div class="mb-4">
                            <label class="form-label" for="catatan">Catatan</label>
                            <textarea class="form-control" id="catatan" name="catatan" rows="2" maxlength="255" placeholder="Opsional">{{ old('catatan') }}</textarea>
                        </div>

                        <button type="submit" class="btn btn-primary w-100" id="tombol-bayar"><i class="bx bx-send me-1"></i> Kirim pembayaran</button>
                        <div class="form-text text-center mt-2">Pembayaran berstatus <strong>menunggu konfirmasi</strong> sampai dicek admin.</div>
                    </form>
                @endif
            </div>
        </div>
    </div>

    {{-- riwayat pembayaran --}}
    <div class="col-lg-6">
        <div class="card">
            <h5 class="card-header">Riwayat pembayaran</h5>
            @if ($listPembayaran->isEmpty())
                <div class="card-body text-center text-muted py-5">
                    <i class="bx bx-history bx-md d-block mb-2"></i>
                    Belum ada pembayaran untuk tagihan ini.
                </div>
            @else
                <div class="list-group list-group-flush">
                    @foreach ($listPembayaran as $data)
                        @php [$lbl, $wrn] = $data->statusTampil(); @endphp
                        <div class="list-group-item d-flex gap-3 align-items-start py-3" data-pembayaran="{{ $data->id }}">
                            @if ($data->bukti_bayar)
                                <button type="button" class="btn p-0 border-0 flex-shrink-0" onclick="openImageModal('{{ $data->urlBukti() }}')" aria-label="Lihat bukti bayar">
                                    <img src="{{ $data->urlBukti() }}" alt="Bukti bayar" class="rounded border" style="width: 48px; height: 48px; object-fit: cover">
                                </button>
                            @else
                                <span class="avatar flex-shrink-0"><span class="avatar-initial rounded bg-label-secondary"><i class="bx bx-receipt"></i></span></span>
                            @endif
                            <div class="flex-grow-1 min-w-0">
                                <div class="d-flex flex-wrap justify-content-between gap-2">
                                    <span class="fw-bold {{ $data->status === 'cancel' ? 'text-decoration-line-through text-muted' : '' }}">{{ formatRupiah($data->jumlah_dibayar) }}</span>
                                    <span class="badge bg-label-{{ $wrn }}">{{ $lbl }}</span>
                                </div>
                                <small class="text-muted d-block">
                                    {{ \Carbon\Carbon::parse($data->tanggal_bayar)->translatedFormat('d M Y') }}
                                    @if ($data->caraBayar()) · {{ $data->caraBayar() }}@endif
                                    @if ($data->nama_pengirim) · dari {{ $data->nama_pengirim }}@endif
                                </small>
                                @if ($data->tanggal_konfirmasi && ! in_array($data->status, ['pending', 'cancel']))
                                    <small class="text-success d-block">Dikonfirmasi {{ \Carbon\Carbon::parse($data->tanggal_konfirmasi)->translatedFormat('d M Y') }}</small>
                                @endif
                                @if ($data->ringkasanPengirim())<small class="text-muted d-block">{{ $data->ringkasanPengirim() }}</small>@endif
                                @if ($data->catatan)<small class="d-block">Catatan: {{ $data->catatan }}</small>@endif
                                @if ($data->status === 'cancel' && $data->alasan_batal)<small class="text-danger d-block">Alasan batal: {{ $data->alasan_batal }}</small>@endif
                            </div>
                            <button type="button" class="btn btn-sm btn-outline-secondary text-nowrap" title="Detail pembayaran" aria-label="Detail pembayaran" data-detail-bayar='@json($data->detailTampil(false))'><i class="bx bx-detail"></i><span class="d-none d-md-inline ms-1">Detail</span></button>
                            @if ($data->tanggal_konfirmasi === null && $data->status === 'pending')
                                <form action="{{ route('pembayaran-mitra.destroy', $data->id) }}" method="POST" onsubmit="return confirm('Batalkan pembayaran {{ formatRupiah($data->jumlah_dibayar) }}? Riwayatnya tetap tersimpan.');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-icon btn-outline-danger" title="Batalkan pembayaran" aria-label="Batalkan pembayaran"><i class="bx bx-trash"></i></button>
                                </form>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
</div>

@include('partials.pembayaran_detail')
<!-- Modal bukti bayar -->
<div class="modal fade" id="imageModal" tabindex="-1" aria-labelledby="imageModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="imageModalLabel">Bukti bayar</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body text-center">
                <img id="modalImage" src="" alt="Bukti bayar" class="img-fluid rounded">
            </div>
        </div>
    </div>
</div>
@endsection

@section('js')
<script>
    function openImageModal(src) {
        document.getElementById('modalImage').src = src;
        bootstrap.Modal.getOrCreateInstance(document.getElementById('imageModal')).show();
    }

    (function () {
        var form = document.getElementById('form-bayar');
        if (!form) return;

        // rekening tujuan hanya untuk transfer
        var bagian = document.getElementById('bagian-transfer');
        var adaRekening = {{ $adaRekening ? 'true' : 'false' }};
        function aturMetode() {
            var pilih = form.querySelector('input[name="metode"]:checked');
            var transfer = !pilih || pilih.value === 'transfer';
            bagian.classList.toggle('d-none', !transfer);
            form.querySelectorAll('input[name="bank_id"]').forEach(function (r) { r.required = adaRekening && transfer; });
        }
        form.querySelectorAll('input[name="metode"]').forEach(function (r) { r.addEventListener('change', aturMetode); });
        aturMetode();

        // sorot rekening terpilih
        function sorotRekening() {
            form.querySelectorAll('.rekening-pilihan').forEach(function (el) {
                var aktif = el.querySelector('input').checked;
                el.classList.toggle('border-primary', aktif);
                el.classList.toggle('bg-label-primary', aktif);
            });
        }
        form.querySelectorAll('input[name="bank_id"]').forEach(function (r) { r.addEventListener('change', sorotRekening); });
        sorotRekening();

        // salin nomor rekening
        form.querySelectorAll('[data-salin]').forEach(function (btn) {
            btn.addEventListener('click', function (e) {
                e.preventDefault();
                var teks = btn.getAttribute('data-salin');
                var selesai = function () {
                    var span = btn.querySelector('span');
                    span.textContent = 'Tersalin';
                    setTimeout(function () { span.textContent = 'Salin'; }, 1500);
                };
                if (navigator.clipboard && window.isSecureContext) {
                    navigator.clipboard.writeText(teks).then(selesai);
                } else {
                    var t = document.createElement('textarea');
                    t.value = teks; document.body.appendChild(t); t.select();
                    try { document.execCommand('copy'); selesai(); } catch (err) {}
                    t.remove();
                }
            });
        });

        // pratinjau + perkecil foto besar (hasil kompres benar-benar dikirim)
        var input = document.getElementById('foto');
        var preview = document.getElementById('imagePreview');
        function tampil(file) {
            preview.innerHTML = '';
            var img = document.createElement('img');
            img.src = URL.createObjectURL(file);
            img.alt = 'Pratinjau bukti bayar';
            img.className = 'rounded border';
            img.style.maxWidth = '220px';
            img.style.maxHeight = '220px';
            preview.appendChild(img);
        }
        input.addEventListener('change', function () {
            var file = input.files[0];
            preview.innerHTML = '';
            if (!file) return;
            if (file.size <= 350 * 1024 || !/^image\/(jpeg|png|webp)$/.test(file.type) || typeof DataTransfer === 'undefined') {
                tampil(file);
                return;
            }
            var reader = new FileReader();
            reader.onload = function (e) {
                var img = new Image();
                img.onload = function () {
                    var maks = 1280, w = img.width, h = img.height;
                    if (w > maks || h > maks) {
                        if (w > h) { h = Math.round(h * maks / w); w = maks; } else { w = Math.round(w * maks / h); h = maks; }
                    }
                    var canvas = document.createElement('canvas');
                    canvas.width = w; canvas.height = h;
                    canvas.getContext('2d').drawImage(img, 0, 0, w, h);
                    canvas.toBlob(function (blob) {
                        if (!blob || blob.size >= file.size) { tampil(file); return; }
                        var nama = file.name.replace(/\.[^.]+$/, '') + '.jpg';
                        var kecil = new File([blob], nama, { type: 'image/jpeg' });
                        var dt = new DataTransfer();
                        dt.items.add(kecil);
                        input.files = dt.files;
                        tampil(kecil);
                    }, 'image/jpeg', 0.8);
                };
                img.onerror = function () { tampil(file); };
                img.src = e.target.result;
            };
            reader.readAsDataURL(file);
        });

        // cegah kirim dua kali
        form.addEventListener('submit', function () {
            var b = document.getElementById('tombol-bayar');
            setTimeout(function () { b.disabled = true; b.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Mengirim...'; }, 0);
        });
    })();
</script>
@endsection
