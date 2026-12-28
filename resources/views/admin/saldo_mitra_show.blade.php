@extends('layouts.app_sneat_admin')

@section('content')
@php
    $awal = \App\Services\SaldoMitraLayanan::TANGGAL_AWAL;
    $akhir = \App\Services\SaldoMitraLayanan::TANGGAL_AKHIR;
    $jenisLama = old('jenis', $pilihan ? 'transfer_kembali' : 'pencairan');
@endphp
<div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
    <div>
        <a href="{{ route('saldo-mitra.index') }}" class="text-muted small"><i class="bx bx-chevron-left"></i> Saldo Mitra</a>
        <h4 class="fw-bold mb-0">{{ $saldo->label() }}</h4>
        <a href="{{ $saldo->urlTagihan() }}" class="small">Lihat tagihan</a>
    </div>
    <div class="text-end"><small class="text-muted d-block">Saldo</small><span class="fs-3 fw-bold">{{ formatRupiah($saldo->saldo) }}</span></div>
</div>

<div class="row g-4">
    <div class="col-xl-7">
        <div class="card mb-4">
            <h5 class="card-header">Pencairan & transfer kembali</h5>
            <div class="list-group list-group-flush">
                @forelse ($pencairan as $c)
                    @php [$label, $warna] = $c->statusTampil(); $transfer = $c->metode === 'transfer'; @endphp
                    <div class="list-group-item py-3" id="pencairan-{{ $c->id }}">
                        <div class="d-flex flex-wrap justify-content-between gap-2">
                            <div><span class="fw-bold">{{ formatRupiah($c->total) }}</span> <span class="badge bg-label-{{ $warna }}">{{ $label }}</span></div>
                            <span class="text-muted small">{{ \App\Models\PencairanSaldo::JENIS[$c->jenis] }}</span>
                        </div>
                        <small class="d-block text-muted">
                            {{ $transfer ? 'Transfer ke ' . $c->bank_tujuan . ' ' . $c->rekening_tujuan . ' a.n. ' . $c->atas_nama_tujuan : 'Tunai' }}
                            · diajukan {{ $c->diajukan_nama }} {{ $c->created_at->translatedFormat('d M Y H:i') }}
                        </small>
                        <small class="d-block">Alasan: {{ $c->alasan }}</small>
                        @if ($c->diputus_at)<small class="d-block text-muted">{{ $c->status === 'ditolak' ? 'Ditolak' : 'Disetujui' }} {{ $c->diputus_nama }} {{ $c->diputus_at->translatedFormat('d M Y H:i') }}{{ $c->catatan_putusan ? ': ' . $c->catatan_putusan : '' }}</small>@endif
                        @if ($c->dicairkan_at)
                            <small class="d-block text-muted">Dibayar {{ $c->tanggal_bayar->translatedFormat('d M Y') }} dari {{ $c->rekeningSumber?->label() ?? $c->kas?->nama }}{{ $c->nomor_referensi ? ' · Ref ' . $c->nomor_referensi : '' }}
                                @if ($c->urlBukti()) · <a href="{{ $c->urlBukti() }}" target="_blank" data-foto rel="noopener">Bukti</a>@endif</small>
                        @endif
                        @if ($c->status === 'dibatalkan')<small class="d-block text-danger">Dibatalkan {{ $c->dibatalkan_at?->translatedFormat('d M Y H:i') }}: {{ $c->alasan_batal }}</small>@endif

                        @if ($c->status === 'menunggu' && $superadmin)
                            <div class="d-flex flex-wrap gap-2 mt-2">
                                <form method="POST" action="{{ route('saldo-mitra.setujui', $c->id) }}" data-satu-kali>@csrf<button class="btn btn-sm btn-success" type="submit">Setujui</button></form>
                                <form method="POST" action="{{ route('saldo-mitra.tolak', $c->id) }}" class="d-flex gap-2" data-satu-kali>@csrf
                                    <input type="text" class="form-control form-control-sm" name="catatan" maxlength="255" placeholder="Alasan menolak" aria-label="Alasan menolak" required>
                                    <button class="btn btn-sm btn-outline-danger" type="submit">Tolak</button></form>
                            </div>
                        @endif
                        @if ($c->status === 'disetujui')
                            <form method="POST" action="{{ route('saldo-mitra.cairkan', $c->id) }}" enctype="multipart/form-data" class="border rounded p-3 mt-3" data-satu-kali>
                                @csrf
                                <div class="row g-2">
                                    <div class="col-sm-6">
                                        <label class="form-label" for="tgl{{ $c->id }}">Tanggal bayar</label>
                                        <input type="date" class="form-control" id="tgl{{ $c->id }}" name="tanggal_bayar" value="{{ date('Y-m-d') }}" max="{{ date('Y-m-d') }}" required>
                                        @if ($c->jenis === 'pencairan')<div class="form-text">Hanya tanggal {{ $awal }}–{{ $akhir }}.</div>@endif
                                    </div>
                                    <div class="col-sm-6">
                                        @if ($transfer)
                                            <label class="form-label" for="dari{{ $c->id }}">Dari rekening</label>
                                            <select class="form-select" id="dari{{ $c->id }}" name="rekening_sumber_id" required>
                                                <option value="">Pilih rekening</option>
                                                @foreach ($rekening as $r)<option value="{{ $r->id }}">{{ $r->label() }}</option>@endforeach
                                            </select>
                                        @else
                                            <label class="form-label" for="dari{{ $c->id }}">Dari kas</label>
                                            <select class="form-select" id="dari{{ $c->id }}" name="kas_id" required>
                                                <option value="">Pilih kas</option>
                                                @foreach (\App\Models\KasTunai::aktif()->urut()->get() as $k)<option value="{{ $k->id }}">{{ $k->nama }}</option>@endforeach
                                            </select>
                                        @endif
                                    </div>
                                    <div class="col-sm-6"><label class="form-label" for="ref{{ $c->id }}">No. referensi (opsional)</label><input type="text" class="form-control" id="ref{{ $c->id }}" name="nomor_referensi" maxlength="64"></div>
                                    <div class="col-sm-6"><label class="form-label" for="bukti{{ $c->id }}">Bukti (opsional)</label><input type="file" class="form-control" id="bukti{{ $c->id }}" name="bukti" accept="image/*"></div>
                                </div>
                                <button class="btn btn-sm btn-success mt-3" type="submit"><i class="bx bx-check me-1"></i> Tandai sudah dibayar</button>
                            </form>
                        @endif
                        @if (in_array($c->status, \App\Models\PencairanSaldo::MEMAKAI_SALDO, true))
                            <details class="mt-2">
                                <summary class="text-danger small" style="cursor: pointer">Batalkan</summary>
                                <form method="POST" action="{{ route('saldo-mitra.batal', $c->id) }}" class="d-flex gap-2 mt-2" data-satu-kali>@csrf
                                    <input type="text" class="form-control form-control-sm" name="alasan" maxlength="255" placeholder="Alasan, saldo akan dikembalikan" aria-label="Alasan batal" required>
                                    <button class="btn btn-sm btn-outline-danger text-nowrap" type="submit">Batalkan</button></form>
                            </details>
                        @endif
                    </div>
                @empty
                    <div class="list-group-item text-muted">Belum ada pencairan.</div>
                @endforelse
            </div>
        </div>
        <div class="card">
            <h5 class="card-header">Riwayat saldo</h5>
            @include('admin.partials.saldo_riwayat')
        </div>
    </div>

    <div class="col-xl-5 order-first order-xl-last">
        @if ($saldo->saldo > 0)
        <div class="card">
            <h5 class="card-header">Keluarkan saldo</h5>
            <div class="card-body">
                <form method="POST" action="{{ route('saldo-mitra.ajukan', $saldo->id) }}" data-form-ajukan data-satu-kali>
                    @csrf
                    <input type="hidden" name="kunci_kirim" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                    <div class="mb-3">
                        <label class="form-label" for="jenis">Jenis</label>
                        <select class="form-select" id="jenis" name="jenis">
                            <option value="pencairan" @selected($jenisLama === 'pencairan')>Pencairan saldo (dibayar tanggal {{ $awal }}–{{ $akhir }})</option>
                            @if ($kembalikan->isNotEmpty())<option value="transfer_kembali" @selected($jenisLama === 'transfer_kembali')>Transfer kembali kelebihan bayar (kapan saja)</option>@endif
                        </select>
                    </div>
                    <div class="mb-3" data-untuk="transfer_kembali">
                        <label class="form-label" for="pembayaran_id">Kelebihan dari pembayaran</label>
                        <select class="form-select" id="pembayaran_id" name="pembayaran_id">
                            @foreach ($kembalikan as $k)<option value="{{ $k['id'] }}" data-sisa="{{ $k['sisa'] }}" @selected((int) old('pembayaran_id', $pilihan['id'] ?? 0) === $k['id'])>{{ $k['teks'] }} · {{ formatRupiah($k['sisa']) }}</option>@endforeach
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="total">Nominal</label>
                        <div class="input-group"><span class="input-group-text">Rp</span>
                            <input type="number" class="form-control" id="total" name="total" min="1" max="{{ $saldo->saldo }}" data-saldo="{{ $saldo->saldo }}" value="{{ old('total', $pilihan['sisa'] ?? $saldo->saldo) }}" required></div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="metode">Cara</label>
                        <select class="form-select" id="metode" name="metode">
                            @foreach (\App\Models\PencairanSaldo::METODE as $k => $v)<option value="{{ $k }}" @selected(old('metode') === $k)>{{ $v }}</option>@endforeach
                        </select>
                    </div>
                    <div data-untuk="transfer">
                        <div class="mb-3"><label class="form-label" for="bank_tujuan">Bank tujuan</label><input type="text" class="form-control" id="bank_tujuan" name="bank_tujuan" maxlength="60" value="{{ old('bank_tujuan') }}"></div>
                        <div class="mb-3"><label class="form-label" for="rekening_tujuan">Nomor rekening</label><input type="text" inputmode="numeric" class="form-control" id="rekening_tujuan" name="rekening_tujuan" maxlength="40" value="{{ old('rekening_tujuan') }}"></div>
                        <div class="mb-3"><label class="form-label" for="atas_nama_tujuan">Atas nama</label><input type="text" class="form-control" id="atas_nama_tujuan" name="atas_nama_tujuan" maxlength="100" value="{{ old('atas_nama_tujuan') }}"></div>
                    </div>
                    <div class="mb-3"><label class="form-label" for="alasan">Alasan</label><input type="text" class="form-control" id="alasan" name="alasan" maxlength="255" value="{{ old('alasan') }}" required></div>
                    <button type="submit" class="btn btn-primary w-100">{{ $superadmin ? 'Simpan' : 'Ajukan ke superadmin' }}</button>
                </form>
            </div>
        </div>
        @endif
    </div>
</div>
@endsection

@section('js')
<script>
    (function () {
        document.querySelectorAll('form[data-satu-kali]').forEach(function (f) {
            f.addEventListener('submit', function () { setTimeout(function () { f.querySelector('[type=submit]').disabled = true; }, 0); });
        });
        var f = document.querySelector('[data-form-ajukan]');
        if (!f) return;
        var jenis = f.elements.jenis, metode = f.elements.metode, asal = f.elements.pembayaran_id, total = f.elements.total;
        function bagian(nama, tampil) {
            var el = f.querySelector('[data-untuk="' + nama + '"]');
            el.classList.toggle('d-none', !tampil);
            el.querySelectorAll('input, select').forEach(function (i) { i.disabled = !tampil; i.required = tampil; });
        }
        function atur() {
            var kembali = jenis.value === 'transfer_kembali';
            bagian('transfer_kembali', kembali);
            bagian('transfer', metode.value === 'transfer');
            total.max = kembali ? asal.selectedOptions[0].dataset.sisa : total.dataset.saldo;
            if (Number(total.value) > Number(total.max)) total.value = total.max;
        }
        [jenis, metode, asal].forEach(function (e) { e.addEventListener('change', atur); });
        atur();
    })();
</script>
@endsection
