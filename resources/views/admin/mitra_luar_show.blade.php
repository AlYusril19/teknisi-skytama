@extends('layouts.app_sneat_admin')

@section('content')
@php
    $mitra = $penagihan->mitraLuar;
    $menungguIds = $pengajuan->where('status', 'menunggu')->pluck('pembayaran_id');
    $total = $penagihan->totalNominal();
    $dibayar = $penagihan->totalDibayar();
    $batal = $penagihan->trashed();
    $sisa = $batal ? 0 : max(0, $total - $dibayar);
    [$labelStatus, $warnaStatus] = $penagihan->statusTampil();
    $adaBayar = $penagihan->pembayaran->where('status', '!=', 'cancel')->isNotEmpty();
    $markup = $penagihan->laporan_kerja->flatMap->tagihan->map(fn ($t) => $t->rincian['markup_persen'] ?? null)->filter(fn ($v) => $v !== null)->first();
@endphp

<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-4">
    <div>
        <a href="{{ route('mitra-luar.index') }}" class="text-muted small"><i class="bx bx-chevron-left"></i> Mitra Tidak Terdaftar</a>
        <h4 class="fw-bold mb-1 mt-1">{{ $mitra->nama ?? 'Mitra tidak terdaftar' }}</h4>
        <p class="text-muted mb-0">
            Invoice {{ $penagihan->nomorInvoice() }} · {{ \Carbon\Carbon::parse($penagihan->tanggal_tagihan)->translatedFormat('d M Y') }}
            <span class="badge bg-label-{{ $warnaStatus }} ms-1">{{ $labelStatus }}</span>
        </p>
    </div>
    @unless ($adaBayar || $batal)
        <button type="button" class="btn btn-sm btn-outline-danger" data-batal-tagihan data-action="{{ route('mitra-luar.hapus', $penagihan->id) }}"
            data-nama="{{ $penagihan->nomorInvoice() }}"><i class="bx bx-trash me-1"></i> Batalkan tagihan</button>
    @endunless
</div>

@include('admin.partials.tagihan_dibatalkan')

@include('admin.partials.pengajuan_pembayaran')

<div class="row g-3 mb-4">
    @foreach ([
        ['Total tagihan', $total, 'bx-receipt', 'primary'],
        ['Sudah dibayar', $dibayar, 'bx-check-circle', 'success'],
        ['Sisa tagihan', $sisa, 'bx-wallet', $sisa > 0 ? 'danger' : 'success'],
    ] as [$label, $nilai, $ikon, $warna])
        <div class="col-12 col-sm-4">
            <div class="card h-100">
                <div class="card-body d-flex align-items-center gap-3 py-3">
                    <span class="avatar flex-shrink-0"><span class="avatar-initial rounded bg-label-{{ $warna }}"><i class="bx {{ $ikon }}"></i></span></span>
                    <div class="min-w-0">
                        <small class="text-muted d-block">{{ $label }}</small>
                        <div class="fw-bold">{{ formatRupiah($nilai) }}</div>
                    </div>
                </div>
            </div>
        </div>
    @endforeach
</div>

<div class="row g-4">
    <div class="col-xl-7">
        <div class="card mb-4">
            <h5 class="card-header">Mitra</h5>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-3 fw-normal text-muted">Nama</dt><dd class="col-sm-9">{{ $mitra->nama ?? '-' }}</dd>
                    <dt class="col-sm-3 fw-normal text-muted">No. WhatsApp</dt>
                    <dd class="col-sm-9">
                        @if ($mitra?->telepon)
                            {{ $mitra->telepon }}
                            <a href="https://wa.me/{{ preg_replace('/^0/', '62', preg_replace('/[^0-9]/', '', $mitra->telepon)) }}" target="_blank" rel="noopener" class="ms-1 small"><i class="bx bxl-whatsapp"></i> WhatsApp</a>
                        @else
                            -
                        @endif
                    </dd>
                    <dt class="col-sm-3 fw-normal text-muted">Alamat</dt><dd class="col-sm-9 mb-0">{{ $mitra->alamat ?? '-' }}</dd>
                </dl>
            </div>
        </div>

        <div class="card">
            <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                <h5 class="mb-0">Rincian tagihan</h5>
                @if ($markup !== null)
                    <span class="badge bg-label-info">Markup {{ rtrim(rtrim(number_format((float) $markup, 2, ',', '.'), '0'), ',') }}%</span>
                @endif
            </div>
            @forelse ($penagihan->laporan_kerja as $lap)
                <div class="card-body border-top">
                    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
                        <div>
                            <h6 class="mb-0">Laporan #{{ $lap->id }} · {{ \Carbon\Carbon::parse($lap->tanggal_kegiatan)->translatedFormat('d M Y') }}</h6>
                            <small class="text-muted">
                                {{ \App\Models\LaporanKerja::labelJenisMitra($lap->jenis_pekerjaan_mitra) }} · {{ substr($lap->jam_mulai, 0, 5) }}–{{ substr($lap->jam_selesai, 0, 5) }}
                                @if ($lap->alamat_kegiatan) · {{ $lap->alamat_kegiatan }}@endif
                            </small>
                        </div>
                        <div class="d-flex gap-2">
                            <a href="{{ route('laporan-admin.show', $lap->id) }}" class="btn btn-sm btn-outline-secondary"><i class="bx bx-file me-1"></i> Laporan</a>
                            @if (! $adaBayar && punyaIzin('tagihan.ubah'))
                                <a href="{{ route('tagihan-laporan.edit', $lap->id) }}" class="btn btn-sm btn-outline-primary"><i class="bx bx-edit-alt me-1"></i> Ubah tagihan</a>
                            @endif
                        </div>
                    </div>
                    <p class="small mb-2">{{ \Illuminate\Support\Str::limit($lap->keterangan_kegiatan, 200) }}</p>
                    <table class="table table-sm mb-0">
                        <tbody>
                            @foreach ($lap->tagihan as $t)
                                <tr>
                                    <td>{{ $t->nama_biaya }}@if ($a = $t->catatanTransport())<div class="small text-muted">{{ $a }}</div>@endif</td>
                                    <td class="text-end text-nowrap">{{ formatRupiah($t->total_biaya) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot>
                            <tr><th>Subtotal</th><th class="text-end text-nowrap">{{ formatRupiah($lap->tagihan->sum('total_biaya')) }}</th></tr>
                        </tfoot>
                    </table>
                </div>
            @empty
                <div class="card-body text-muted">Tidak ada laporan di tagihan ini.</div>
            @endforelse
        </div>
    </div>

    <div class="col-xl-5">
        {{-- invoice untuk mitra: tautan tanpa login, dikirim lewat WhatsApp --}}
        @unless ($batal)
        <div class="card mb-4" id="kirim-invoice">
            <h5 class="card-header">Invoice untuk mitra</h5>
            <div class="card-body">
                @if ($nomorWa)
                    <p class="small text-muted mb-3">Kirim ke WhatsApp <strong class="text-body">{{ $mitra->telepon }}</strong>. Mitra membuka invoice tanpa login: rincian, sisa tagihan, dan rekening tujuan transfer.</p>
                @else
                    <div class="alert alert-warning py-2 small mb-3">No. WhatsApp mitra belum diisi. Isi di bawah supaya pesan langsung tertuju ke mitra, atau kirim lalu pilih kontaknya sendiri.</div>
                    @if ($mitra)
                        <form method="POST" action="{{ route('mitra-luar.ubah-mitra', $mitra->id) }}" class="d-flex gap-2 mb-3">
                            @csrf
                            @method('PUT')
                            <input type="hidden" name="nama" value="{{ $mitra->nama }}">
                            <input type="hidden" name="alamat" value="{{ $mitra->alamat }}">
                            <input type="hidden" name="catatan" value="{{ $mitra->catatan }}">
                            <input type="tel" class="form-control form-control-sm" name="telepon" maxlength="30" inputmode="tel" placeholder="No. WhatsApp mitra" aria-label="No. WhatsApp mitra" required>
                            <button type="submit" class="btn btn-sm btn-outline-primary text-nowrap">Simpan</button>
                        </form>
                    @endif
                @endif
                <div class="d-grid gap-2">
                    <a href="{{ $tautanWhatsApp }}" target="_blank" rel="noopener" class="btn btn-success"><i class="bx bxl-whatsapp me-1"></i> Kirim invoice lewat WhatsApp</a>
                    <div class="btn-group">
                        <a href="{{ $tautanInvoice }}" target="_blank" rel="noopener" class="btn btn-outline-secondary"><i class="bx bx-show me-1"></i> Lihat / cetak</a>
                        <button type="button" class="btn btn-outline-secondary" data-salin="{{ $tautanInvoice }}"><i class="bx bx-copy me-1"></i> Salin tautan</button>
                    </div>
                </div>
            </div>
        </div>

        @endunless

        @php $saldoAktif = ! $penagihan->trashed() && \App\Services\SaldoMitraLayanan::aktif(); @endphp
        @include('admin.partials.saldo_bayar', ['saldo' => $saldoAktif ? \App\Services\SaldoMitraLayanan::milik($penagihan) : null,
            'tagihanBelum' => $sisa > 0 ? [['id' => $penagihan->id, 'teks' => $penagihan->nomorInvoice(), 'sisa' => (int) round($sisa)]] : []])
        @if ($sisa > 0 || $saldoAktif)
            <div class="card mb-4">
                <h5 class="card-header">Catat pembayaran</h5>
                <div class="card-body">
                    @if ($errors->any())
                        <div class="alert alert-danger py-2"><ul class="mb-0 ps-3">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
                    @endif
                    <form method="POST" action="{{ route('mitra-luar.bayar', $penagihan->id) }}" enctype="multipart/form-data" data-form-bayar>
                        @csrf
                        <input type="hidden" name="kunci_kirim" value="{{ old('kunci_kirim', (string) \Illuminate\Support\Str::uuid()) }}">
                        <div class="mb-3">
                            <span class="form-label d-block">Cara bayar</span>
                            <div class="btn-group w-100" role="group" aria-label="Cara bayar">
                                @foreach (\App\Models\Pembayaran::METODE as $kode => $label)
                                    <input type="radio" class="btn-check" name="metode" id="metode-{{ $kode }}" value="{{ $kode }}" autocomplete="off" @checked(old('metode', 'tunai') === $kode)>
                                    <label class="btn btn-outline-primary" for="metode-{{ $kode }}"><i class="bx {{ $kode === 'tunai' ? 'bx-money' : 'bx-transfer' }} me-1"></i>{{ $label }}</label>
                                @endforeach
                            </div>
                        </div>
                        <div class="mb-3" data-khusus-transfer>
                            <label class="form-label" for="bank_id">Rekening tujuan</label>
                            @if ($rekening->isEmpty())
                                <div class="form-text mt-0">Belum ada rekening aktif. Tambahkan di menu Rekening Bank sebelum mencatat transfer.</div>
                            @else
                                <select class="form-select" id="bank_id" name="bank_id">
                                    <option value="">Pilih rekening</option>
                                    @foreach ($rekening as $rek)
                                        <option value="{{ $rek->id }}" @selected((string) old('bank_id') === (string) $rek->id)>{{ $rek->label() }}</option>
                                    @endforeach
                                </select>
                            @endif
                        </div>
                        <div class="mb-3" data-khusus-tunai>
                            <label class="form-label" for="kas_id">Kas penerima</label>
                            <select class="form-select" id="kas_id" name="kas_id">
                                <option value="">Pilih kas</option>
                                @foreach (\App\Models\KasTunai::aktif()->urut()->get() as $kas)<option value="{{ $kas->id }}" @selected((string) old('kas_id') === (string) $kas->id)>{{ $kas->nama }}</option>@endforeach

                            </select>
                        </div>
                        <div class="mb-3" data-khusus-transfer>
                            <label class="form-label" for="nama_pengirim">Nama pengirim <span class="text-muted">(opsional)</span></label>
                            <input type="text" class="form-control" id="nama_pengirim" name="nama_pengirim" maxlength="100" value="{{ old('nama_pengirim', $mitra->nama ?? '') }}">
                            <details class="mt-2" @if ($errors->hasAny(['nomor_referensi', 'bank_pengirim', 'rekening_pengirim', 'waktu_transfer'])) open @endif>
                                <summary class="text-primary small" style="cursor: pointer">Detail transfer (opsional)</summary>
                                <div class="mt-2">@include('partials.isian_pengirim', ['awalan' => 'ml'])</div>
                            </details>
                        </div>
                        <div class="row g-2 mb-3">
                            <div class="col-sm-7">
                                <label class="form-label" for="jumlah_dibayar">Jumlah</label>
                                <div class="input-group">
                                    <span class="input-group-text">Rp</span>
                                    <input type="number" class="form-control" id="jumlah_dibayar" name="jumlah_dibayar" min="1" @unless ($saldoAktif) max="{{ (int) ceil($sisa) }}" @endunless value="{{ old('jumlah_dibayar', (int) round($sisa) ?: '') }}" required>
                                </div>
                                <div class="form-text">Sisa {{ formatRupiah($sisa) }}</div>
                            </div>
                            <div class="col-sm-5">
                                <label class="form-label" for="tanggal_bayar">Tanggal bayar</label>
                                <input type="date" class="form-control" id="tanggal_bayar" name="tanggal_bayar" max="{{ date('Y-m-d') }}" value="{{ old('tanggal_bayar', date('Y-m-d')) }}" required>
                            </div>
                        </div>
                        @include('admin.partials.pilih_kelebihan', ['nominal' => 'jumlah_dibayar', 'batas' => (int) round($sisa)])
                        <div class="mb-3">
                            <label class="form-label" for="bukti">Bukti bayar <span class="text-danger d-none" data-tanda-wajib>*</span><span class="text-muted" data-tanda-opsional>(opsional)</span></label>
                            <input type="file" class="form-control" id="bukti" name="bukti" accept="image/*" aria-describedby="ket_bukti">
                            <div class="form-text" id="ket_bukti">Foto atau tangkapan layar, maks. 5 MB. Wajib untuk transfer.</div>
                            @error('bukti')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="catatan">Catatan <span class="text-muted">(opsional)</span></label>
                            <input type="text" class="form-control" id="catatan" name="catatan" maxlength="255" value="{{ old('catatan') }}">
                        </div>
                        <button type="submit" class="btn btn-primary w-100"><i class="bx bx-check me-1"></i> Simpan pembayaran</button>
                    </form>
                </div>
            </div>
        @endif

        <div class="card">
            <h5 class="card-header">Riwayat pembayaran</h5>
            @if ($penagihan->pembayaran->isEmpty())
                <div class="card-body text-muted">Belum ada pembayaran.</div>
            @else
                <div class="list-group list-group-flush">
                    @foreach ($penagihan->pembayaran as $bayar)
                        @php [$labelBayar, $warnaBayar] = $bayar->statusTampil(); @endphp
                        <div class="list-group-item d-flex flex-wrap gap-3 align-items-start py-3 {{ $bayar->status === 'cancel' ? 'opacity-50' : '' }}">
                            @if ($bayar->bukti_bayar)
                                <a href="{{ $bayar->urlBukti() }}" target="_blank" data-foto rel="noopener" class="flex-shrink-0">
                                    <img src="{{ $bayar->urlBukti() }}" alt="Bukti bayar" class="rounded" width="44" height="44" style="object-fit: cover" loading="lazy">
                                </a>
                            @else
                                <span class="avatar flex-shrink-0"><span class="avatar-initial rounded bg-label-{{ $warnaBayar }}"><i class="bx {{ $bayar->metode === 'transfer' ? 'bx-transfer' : 'bx-money' }}"></i></span></span>
                            @endif
                            <div class="flex-grow-1 min-w-0">
                                <div class="d-flex flex-wrap justify-content-between gap-2">
                                    <span class="fw-bold">{{ formatRupiah($bayar->jumlah_dibayar) }}</span>
                                    <span class="badge bg-label-{{ $warnaBayar }}">{{ $labelBayar }}</span>
                                </div>
                                <small class="text-muted d-block">
                                    {{ \Carbon\Carbon::parse($bayar->tanggal_bayar)->translatedFormat('d M Y') }}
                                    @if ($bayar->caraBayar(true)) · {{ $bayar->caraBayar(true) }}@endif
                                    @if ($bayar->nama_pengirim) · dari {{ $bayar->nama_pengirim }}@endif
                                </small>
                                @if ($bayar->ringkasanPengirim())<small class="text-muted d-block">{{ $bayar->ringkasanPengirim() }}</small>@endif
                                @if ($bayar->catatan)<small class="d-block">{{ $bayar->catatan }}</small>@endif
                                @if ($bayar->status === 'cancel' && ($bayar->dibatalkan_at || $bayar->alasan_batal))
                                    <small class="text-danger d-block">Dibatalkan{{ $bayar->dibatalkan_at ? ' ' . $bayar->dibatalkan_at->translatedFormat('d M Y H:i') : '' }}{{ $bayar->alasan_batal ? ': ' . $bayar->alasan_batal : '' }}</small>
                                @endif
                            </div>
                            <button type="button" class="btn btn-sm btn-outline-secondary text-nowrap" title="Detail pembayaran" aria-label="Detail pembayaran" data-detail-bayar='@json($bayar->detailTampil(true))'><i class="bx bx-detail"></i><span class="d-none d-md-inline ms-1">Detail</span></button>
                            @include('admin.partials.tombol_ubah_pembayaran', ['aksiBatal' => route('mitra-luar.batal-bayar', $bayar->id), 'metodeBatal' => 'POST'])
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
</div>
@include('admin.partials.pembayaran_konfirmasi_batal')
@include('admin.partials.pembayaran_edit')
@include('admin.partials.tagihan_batal')
@include('partials.pembayaran_detail')
@endsection

@section('js')
<script src="{{ asset('js/kompres-foto.js') }}?v={{ filemtime(public_path('js/kompres-foto.js')) }}"></script>
<script>
    document.querySelectorAll('[data-salin]').forEach((tombol) => tombol.addEventListener('click', async () => {
        const asli = tombol.innerHTML;
        try { await navigator.clipboard.writeText(tombol.dataset.salin); tombol.innerHTML = '<i class="bx bx-check me-1"></i> Tersalin'; }
        catch (e) { window.prompt('Salin tautan invoice:', tombol.dataset.salin); }
        setTimeout(() => { tombol.innerHTML = asli; }, 2000);
    }));
    (function () {
        const form = document.querySelector('[data-form-bayar]');
        if (!form) return;
        const sinkron = () => {
            const transfer = form.querySelector('input[name="metode"]:checked')?.value === 'transfer';
            form.querySelectorAll('[data-khusus-transfer]').forEach((el) => el.classList.toggle('d-none', !transfer));
            form.querySelector('[data-khusus-tunai]').classList.toggle('d-none', transfer);
            form.querySelector('[name="kas_id"]').required = !transfer;
            const bank = form.querySelector('[name="bank_id"]');
            if (bank) bank.required = transfer;
            form.querySelector('[name="bukti"]').required = transfer;
            form.querySelector('[data-tanda-wajib]').classList.toggle('d-none', !transfer);
            form.querySelector('[data-tanda-opsional]').classList.toggle('d-none', transfer);
        };
        form.addEventListener('change', sinkron);
        form.querySelector('[name="bukti"]').addEventListener('change', (e) => KompresFoto.ganti(e.target));
        sinkron();
        form.addEventListener('submit', () => { const b = form.querySelector('[type="submit"]'); b.disabled = true; b.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Menyimpan…'; });
    })();
</script>
@endsection
