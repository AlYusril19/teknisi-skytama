@extends('layouts.app_sneat_admin')

@section('title', 'Klaim Reimburse ' . $namaTeknisi)

@section('content')
@php
    $rp = fn ($n) => formatRupiah($n);
    $totalMenunggu = (float) $menunggu->sum('nominal');
    $totalSiap = \App\Services\PencairanReimburseLayanan::total($siap);
    $tanggal = fn ($r) => ($r->tanggal_beli ?? $r->created_at)->translatedFormat('d M Y');
    $kendaraan = fn ($r) => ($r->kendaraan->nama ?? strtoupper($r->jenis)) . ($r->kendaraan ? ' · ' . ($r->kendaraan->kepemilikan === 'pribadi' ? 'Mandiri' : 'Kantor') : '');
@endphp

<a href="{{ route('reimburse-admin.teknisi') }}" class="small d-inline-block mb-2"><i class="bx bx-chevron-left"></i> Semua teknisi</a>
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
    <div>
        <h4 class="fw-bold mb-1">{{ $namaTeknisi }}</h4>
        <div class="small">
            @if ($rekening)
                <i class="bx bx-credit-card"></i> {{ $rekening->nama_bank }} · <span class="font-monospace">{{ $rekening->nomor_rekening }}</span> · a.n. {{ $rekening->atas_nama }}
                @if ($rekening->baruDiubah())
                    <span class="badge bg-label-warning ms-1">Rekening baru diubah, pastikan ke teknisi</span>
                @endif
            @else
                <span class="text-danger"><i class="bx bx-error-circle"></i> Rekening belum diisi teknisi: hanya bisa dicairkan tunai.</span>
            @endif
        </div>
    </div>
</div>
@include('admin.partials.tab_reimburse')

<div class="row g-3 mb-4">
    <div class="col-6">
        <div class="card h-100"><div class="card-body py-3">
            <div class="text-muted small">Menunggu persetujuan</div>
            <div class="fw-semibold">{{ $rp($totalMenunggu) }}</div>
            <div class="small text-muted">{{ $menunggu->count() }} struk</div>
        </div></div>
    </div>
    <div class="col-6">
        <div class="card h-100"><div class="card-body py-3">
            <div class="text-muted small">Siap dicairkan</div>
            <div class="fw-semibold text-success">{{ $rp($totalSiap) }}</div>
            <div class="small text-muted">{{ $siap->count() }} struk</div>
        </div></div>
    </div>
</div>

{{-- ===== menunggu persetujuan ===== --}}
@if ($menunggu->isNotEmpty())
<form method="POST" action="{{ route('reimburse-admin.teknisi.putuskan', $userId) }}" class="card mb-4" id="formKeputusan">
    @csrf
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <h5 class="mb-0">Menunggu persetujuan</h5>
        <div class="form-check mb-0">
            <input class="form-check-input" type="checkbox" id="pilihSemua" checked>
            <label class="form-check-label small" for="pilihSemua">Pilih semua</label>
        </div>
    </div>
    @if ($errors->any() && ! old('user_id'))
        <div class="alert alert-danger small mx-3"><ul class="mb-0 ps-3">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
    @endif
    <div class="list-group list-group-flush">
        @foreach ($menunggu as $r)
            <div class="list-group-item py-3" data-reimburse="{{ $r->id }}">
                <div class="d-flex gap-3 align-items-start">
                    <input class="form-check-input mt-1 flex-shrink-0 pilih-klaim" type="checkbox" name="ids[]" value="{{ $r->id }}" id="pilih{{ $r->id }}"
                           {{ ! old('ids') || in_array((string) $r->id, (array) old('ids'), true) ? 'checked' : '' }} aria-label="Pilih reimburse #{{ $r->id }}">
                    @if ($r->urlNota())
                        <a href="{{ $r->urlNota() }}" target="_blank" data-foto rel="noopener" class="flex-shrink-0" title="Lihat struk">
                            <img src="{{ $r->urlNota() }}" alt="struk" loading="lazy" class="rounded border" style="width: 56px; height: 56px; object-fit: cover">
                        </a>
                    @endif
                    <label class="flex-grow-1 min-w-0 small" for="pilih{{ $r->id }}">
                        <span class="d-block fw-semibold text-body">#{{ $r->id }} · {{ $tanggal($r) }}</span>
                        <span class="d-block">{{ $kendaraan($r) }}</span>
                        <span class="d-block text-muted">
                            @if ($r->laporan_id)
                                dari <a href="{{ route('laporan-admin.show', $r->laporan_id) }}">laporan #{{ $r->laporan_id }}</a>
                            @else
                                pengajuan sendiri
                            @endif
                        </span>
                        @if ($r->keterangan)<span class="d-block">{{ $r->keterangan }}</span>@endif
                    </label>
                </div>
                <div class="d-flex flex-wrap justify-content-end align-items-center gap-2 mt-2">
                    <button type="button" class="btn btn-sm btn-outline-primary" data-chat-reimburse="{{ $r->id }}">
                        <i class="bx bx-comment-detail me-1"></i> Komentar
                        <span class="notif-chat badge rounded-pill bg-danger ms-1" style="{{ ($belumDibaca[$r->id] ?? 0) > 0 ? '' : 'display:none' }}">{{ $belumDibaca[$r->id] ?? '' }}</span>
                    </button>
                    <div class="input-group input-group-sm" style="max-width: 190px" title="Nominal disetujui (diajukan {{ $rp($r->nominal) }})">
                        <span class="input-group-text">Rp</span>
                        <input type="number" class="form-control nominal-klaim" name="nominal[{{ $r->id }}]" min="0" step="1" inputmode="numeric"
                               value="{{ old('nominal.' . $r->id, round((float) $r->nominal)) }}" aria-label="Nominal disetujui #{{ $r->id }}">
                    </div>
                </div>
            </div>
        @endforeach
    </div>
    <div class="card-footer border-top">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
            <span class="small text-muted"><span id="jumlahTerpilih">{{ $menunggu->count() }}</span> dipilih</span>
            <span>Total disetujui: <strong id="totalTerpilih">{{ $rp($totalMenunggu) }}</strong></span>
        </div>
        <input type="text" name="catatan_admin" class="form-control mb-2" maxlength="255" value="{{ old('catatan_admin') }}"
               placeholder="Alasan penolakan (wajib bila tolak) / catatan persetujuan">
        <div class="d-flex flex-wrap gap-2 justify-content-end">
            <button type="submit" name="aksi" value="tolak" class="btn btn-outline-danger flex-grow-1 flex-sm-grow-0" data-tolak>
                <i class="bx bx-x me-1"></i> Tolak terpilih
            </button>
            <button type="submit" name="aksi" value="setujui" class="btn btn-success flex-grow-1 flex-sm-grow-0">
                <i class="bx bx-check me-1"></i> Setujui terpilih
            </button>
        </div>
        <div class="form-text">Teknisi menerima satu notifikasi berisi ringkasan keputusan; alasan juga tercatat di komentar tiap struk.</div>
    </div>
</form>
@endif

{{-- ===== siap dicairkan ===== --}}
<div class="card mb-4" id="siapCair">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <h5 class="mb-0">Siap dicairkan</h5>
        <span class="fs-5 fw-bold text-success">{{ $rp($totalSiap) }}</span>
    </div>
    @if ($siap->isEmpty())
        <div class="card-body text-muted">Belum ada klaim yang disetujui dan belum dicairkan.</div>
    @else
        <div class="card-body pt-0">
            <ul class="list-unstyled small mb-0">
                @foreach ($siap as $r)
                    <li class="d-flex justify-content-between gap-2 py-1 border-bottom">
                        <span class="min-w-0">#{{ $r->id }} · {{ $tanggal($r) }} · {{ $kendaraan($r) }}</span>
                        <span class="text-nowrap">{{ $rp($r->nominal_disetujui ?? $r->nominal) }}</span>
                    </li>
                @endforeach
            </ul>
            @if ($menunggu->isNotEmpty())
                <div class="alert alert-warning small mt-3 mb-0">Masih ada {{ $menunggu->count() }} struk menunggu persetujuan. Yang dicairkan hanya {{ $siap->count() }} struk yang sudah disetujui di atas.</div>
            @endif
            @include('admin.partials.form_cair_reimburse', [
                'uid' => $userId, 'daftar' => $siap, 'total' => $totalSiap, 'rek' => $rekening,
                'buka' => (int) old('user_id') === $userId, 'namaTeknisi' => $namaTeknisi, 'kembali' => 'teknisi',
            ])
        </div>
    @endif
</div>

{{-- ===== riwayat ===== --}}
<div class="card">
    <h5 class="card-header">Riwayat (ditolak & dicairkan)</h5>
    @if ($riwayat->isEmpty())
        <div class="card-body text-muted">Belum ada riwayat.</div>
    @else
        <div class="list-group list-group-flush">
            @foreach ($riwayat as $r)
                <div class="list-group-item py-2 small d-flex flex-wrap justify-content-between gap-2">
                    <div class="min-w-0">
                        <span class="badge {{ $r->badge() }}">{{ \App\Models\Reimburse::STATUS[$r->status] ?? $r->status }}</span>
                        #{{ $r->id }} · {{ $tanggal($r) }} · {{ $kendaraan($r) }}
                        @if ($r->status === 'ditolak' && $r->catatan_admin)
                            <div class="text-danger">Alasan: {{ $r->catatan_admin }}</div>
                        @endif
                        @if ($r->pencairan)
                            <div class="text-muted">dicairkan {{ $r->pencairan->dicairkan_at?->translatedFormat('d M Y') }} ({{ \App\Models\PencairanReimburse::METODE[$r->pencairan->metode] ?? $r->pencairan->metode }})</div>
                        @endif
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <span class="text-nowrap">{{ $rp($r->nominal_disetujui ?? $r->nominal) }}</span>
                        <button type="button" class="btn btn-sm btn-icon btn-outline-primary" data-chat-reimburse="{{ $r->id }}" title="Komentar">
                            <i class="bx bx-comment-detail"></i>
                            <span class="notif-chat badge rounded-pill bg-danger" style="{{ ($belumDibaca[$r->id] ?? 0) > 0 ? '' : 'display:none' }}">{{ $belumDibaca[$r->id] ?? '' }}</span>
                        </button>
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</div>
@endsection

@section('js')
<script>
(function () {
    var rupiah = function (n) { return 'Rp ' + Math.round(n).toLocaleString('id-ID'); };

    // total klaim terpilih
    var form = document.getElementById('formKeputusan');
    if (form) {
        var semua = document.getElementById('pilihSemua');
        var kotak = form.querySelectorAll('.pilih-klaim');
        function hitung() {
            var n = 0, total = 0;
            kotak.forEach(function (k) {
                if (!k.checked) return;
                n++;
                var nom = form.querySelector('[name="nominal[' + k.value + ']"]');
                total += parseFloat(nom && nom.value) || 0;
            });
            document.getElementById('jumlahTerpilih').textContent = n;
            document.getElementById('totalTerpilih').textContent = rupiah(total);
            semua.checked = n === kotak.length;
            semua.indeterminate = n > 0 && n < kotak.length;
        }
        semua.addEventListener('change', function () { kotak.forEach(function (k) { k.checked = semua.checked; }); hitung(); });
        form.addEventListener('input', hitung);
        form.addEventListener('change', hitung);
        hitung();

        form.addEventListener('submit', function (e) {
            var tombol = e.submitter;
            var n = form.querySelectorAll('.pilih-klaim:checked').length;
            if (!n) { e.preventDefault(); alert('Pilih minimal satu struk.'); return; }
            if (tombol && tombol.value === 'tolak') {
                var c = form.catatan_admin;
                if (!c.value.trim()) { e.preventDefault(); c.classList.add('is-invalid'); c.focus(); return; }
                if (!confirm('Tolak ' + n + ' struk terpilih?')) { e.preventDefault(); return; }
            } else if (!confirm('Setujui ' + n + ' struk, total ' + document.getElementById('totalTerpilih').textContent + '?')) {
                e.preventDefault(); return;
            }
            setTimeout(function () { form.querySelectorAll('[type=submit]').forEach(function (b) { b.disabled = true; }); }, 0);
        });
    }

    // form pencairan: tampilkan isian sesuai cara pencairan, cegah kirim dua kali
    document.querySelectorAll('form [data-metode]').forEach(function (s) {
        function atur() {
            var m = s.value;
            s.form.querySelectorAll('[data-khusus]').forEach(function (el) {
                el.classList.toggle('d-none', el.dataset.khusus.split(' ').indexOf(m) === -1);
            });
        }
        s.addEventListener('change', atur);
        atur();
    });
    document.querySelectorAll('form[data-satu-kali]').forEach(function (f) {
        f.addEventListener('submit', function () { setTimeout(function () { var b = f.querySelector('[type=submit]'); if (b) b.disabled = true; }, 0); });
    });
})();
</script>
@endsection
