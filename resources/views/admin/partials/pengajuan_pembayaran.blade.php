{{--
    Pengajuan ubah / batal pembayaran: yang menunggu + riwayat terakhir. Variabel: $pengajuan (koleksi PengajuanPembayaran),
    $ringkas (bool, opsional): daftar di halaman Pembayaran, hanya tautan ke tagihannya.
--}}
@php
    $bolehPutus = \App\Services\PersetujuanPembayaran::superadmin();
    $pmenunggu = $pengajuan->where('status', 'menunggu');
    $priwayat = $pengajuan->where('status', '!=', 'menunggu');
@endphp
@if ($pmenunggu->isNotEmpty())
<div class="card mb-4 border border-warning" id="pengajuan">
    <h5 class="card-header d-flex align-items-center gap-2">Pembayaran menunggu persetujuan superadmin <span class="badge bg-label-warning">{{ $pmenunggu->count() }}</span></h5>
    <div class="list-group list-group-flush">
        @foreach ($pmenunggu as $p)
            <div class="list-group-item py-3" id="pengajuan-{{ $p->id }}" data-pengajuan="{{ $p->id }}" style="scroll-margin-top: 90px">
                <div class="d-flex flex-wrap justify-content-between gap-2 mb-1">
                    <span class="fw-bold">{{ $p->jenis === 'batal' ? 'Batalkan' : 'Ubah' }} pembayaran {{ formatRupiah($p->pembayaran->jumlah_dibayar) }}</span>
                    <small class="text-muted">{{ $p->created_at->translatedFormat('d M Y H:i') }}</small>
                </div>
                <small class="text-muted d-block">
                    Inv {{ $p->penagihan?->nomorInvoice() }} · dibayar {{ \Carbon\Carbon::parse($p->pembayaran->tanggal_bayar)->translatedFormat('d M Y') }}
                    @if ($p->pembayaran->caraBayar(true)) · {{ $p->pembayaran->caraBayar(true) }}@endif
                    · diajukan {{ $p->diajukan_nama ?? '-' }}
                </small>
                @if ($p->jenis === 'edit')
                    <div class="table-responsive mt-2">
                        <table class="table table-sm table-bordered mb-0">
                            <thead><tr><th>Data</th><th>Sekarang</th><th>Diajukan</th></tr></thead>
                            <tbody>
                                @foreach ($p->perubahan() as [$label, $lama, $baru])
                                    <tr><td>{{ $label }}</td><td class="text-muted">{{ $lama }}</td><td class="fw-bold">{{ $baru }}</td></tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
                <div class="mt-2">Alasan: {{ $p->alasan }}</div>
                <div class="d-flex flex-wrap gap-2 mt-3">
                    @if (! empty($ringkas))
                        <a href="{{ \App\Services\PersetujuanPembayaran::tautan($p) }}" class="btn btn-sm btn-primary">Buka tagihan</a>
                    @elseif ($bolehPutus)
                        <form method="POST" action="{{ route('pengajuan-pembayaran.setujui', $p->id) }}" class="m-0" data-satu-kali
                              onsubmit="return confirm('{{ $p->jenis === 'batal' ? 'Setujui pembatalan pembayaran ini?' : 'Setujui dan perbarui data pembayaran ini?' }}')">
                            @csrf
                            <button type="submit" class="btn btn-sm btn-success"><i class="bx bx-check me-1"></i> Setujui</button>
                        </form>
                        <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="collapse" data-bs-target="#tolak-{{ $p->id }}" aria-expanded="false" aria-controls="tolak-{{ $p->id }}"><i class="bx bx-x me-1"></i> Tolak</button>
                    @elseif ((int) $p->diajukan_oleh === (int) session('user_id'))
                        <form method="POST" action="{{ route('pengajuan-pembayaran.tarik', $p->id) }}" class="m-0" data-satu-kali onsubmit="return confirm('Tarik pengajuan ini?')">
                            @csrf
                            <button type="submit" class="btn btn-sm btn-outline-secondary">Tarik pengajuan</button>
                        </form>
                    @endif
                </div>
                @if ($bolehPutus && empty($ringkas))
                    <form method="POST" action="{{ route('pengajuan-pembayaran.tolak', $p->id) }}" class="collapse mt-2" id="tolak-{{ $p->id }}" data-satu-kali>
                        @csrf
                        <label class="form-label" for="catatan-{{ $p->id }}">Alasan penolakan</label>
                        <div class="d-flex flex-wrap gap-2">
                            <input type="text" class="form-control w-auto flex-grow-1" id="catatan-{{ $p->id }}" name="catatan" maxlength="255" required>
                            <button type="submit" class="btn btn-danger">Tolak pengajuan</button>
                        </div>
                    </form>
                @endif
            </div>
        @endforeach
    </div>
</div>
@endif
@if ($priwayat->isNotEmpty() && empty($ringkas))
<details class="card mb-4" id="riwayat-pengajuan">
    <summary class="card-header" style="cursor: pointer">Riwayat perubahan pembayaran ({{ $priwayat->count() }} terakhir)</summary>
    <div class="list-group list-group-flush">
        @foreach ($priwayat as $p)
            @php [$labelP, $warnaP] = $p->statusTampil(); @endphp
            <div class="list-group-item py-3" id="pengajuan-{{ $p->id }}" style="scroll-margin-top: 90px">
                <div class="d-flex flex-wrap justify-content-between gap-2">
                    <span class="fw-bold">{{ $p->jenis === 'batal' ? 'Batalkan pembayaran ' . formatRupiah($p->pembayaran->jumlah_dibayar) : 'Ubah pembayaran' }} · inv {{ $p->penagihan?->nomorInvoice() }}</span>
                    <span class="badge bg-label-{{ $warnaP }}">{{ $labelP }}</span>
                </div>
                @foreach ($p->perubahan() as [$label, $lama, $baru])
                    <small class="d-block">{{ $label }}: {{ $lama }} → <strong>{{ $baru }}</strong></small>
                @endforeach
                <small class="d-block">Alasan: {{ $p->alasan }}</small>
                <small class="text-muted d-block">Diajukan {{ $p->diajukan_nama ?? '-' }}, {{ $p->created_at->translatedFormat('d M Y H:i') }} · diputus {{ $p->diputus_nama ?? '-' }}, {{ $p->diputus_at?->translatedFormat('d M Y H:i') }}{{ $p->catatan_putusan ? ': ' . $p->catatan_putusan : '' }}</small>
            </div>
        @endforeach
    </div>
</details>
<script>
    // tautan notifikasi ke pengajuan yang sudah diputus: buka riwayatnya
    (function () {
        var t = /^#pengajuan-\d+$/.test(location.hash) && document.querySelector('#riwayat-pengajuan ' + location.hash);
        if (t) { document.getElementById('riwayat-pengajuan').open = true; t.scrollIntoView(); }
    })();
</script>
@endif
