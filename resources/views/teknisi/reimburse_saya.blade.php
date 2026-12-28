@extends('layouts.app_sneat')

@section('title', 'Reimburse BBM')

@php
    $rp = fn ($n) => 'Rp' . number_format((float) $n, 0, ',', '.');
    $bukaForm = $errors->any() || $reimburse->total() === 0;
    $labelKendaraan = fn ($k) => $k->nama . ' (' . $k->jenis . ' · ' . ($k->kepemilikan === 'pribadi' ? 'Mandiri' : 'Kantor') . ')';
@endphp

@section('content')
<div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-3">
    <div>
        <h4 class="fw-bold mb-1">Reimburse BBM</h4>
        <p class="text-muted small mb-0">Beli bensin dengan uang sendiri untuk kendaraan kantor atau kendaraan mandiri? Unggah foto struknya di sini, admin akan memeriksa dan mengganti.</p>
    </div>
    <button class="btn btn-primary flex-grow-1 flex-sm-grow-0" type="button" data-bs-toggle="collapse" data-bs-target="#formAjukan" aria-expanded="{{ $bukaForm ? 'true' : 'false' }}">
        <i class="bx bx-plus me-1"></i> Ajukan Reimburse
    </button>
</div>

@if (\App\Models\RekeningUser::perluDiisi((int) session('user_id')))
    <div class="alert alert-warning d-flex flex-wrap align-items-center gap-2">
        <i class="bx bx-credit-card"></i>
        <span class="flex-grow-1">Reimburse Anda sudah disetujui, tapi rekening pencairan belum diisi.</span>
        <a href="{{ route('teknisi.create') }}?menu=rekening" class="btn btn-sm btn-warning">Isi rekening</a>
    </div>
@endif

<div class="collapse {{ $bukaForm ? 'show' : '' }}" id="formAjukan">
    <div class="card mb-4">
        <h5 class="card-header">Pengajuan baru</h5>
        <div class="card-body">
            @if ($errors->any() && ! old('_edit_id'))
                <div class="alert alert-danger small"><ul class="mb-0 ps-3">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
            @endif
            <form method="POST" action="{{ route('reimburse-saya.store') }}" enctype="multipart/form-data" class="form-reimburse">
                @csrf
                @include('teknisi.partials.form_reimburse', ['nilai' => old('_edit_id') ? null : (object) old()])
                <button type="submit" class="btn btn-primary w-100 mt-2"><i class="bx bx-send me-1"></i> Kirim Pengajuan</button>
            </form>
        </div>
    </div>
</div>

<div class="row g-2 mb-3">
    @foreach (\App\Models\Reimburse::STATUS as $k => $v)
        <div class="col-4">
            <a href="{{ route('reimburse-saya.index', request('status') === $k ? [] : ['status' => $k]) }}" class="card h-100 text-body {{ request('status') === $k ? 'border border-primary' : '' }}">
                <div class="card-body p-2 p-sm-3">
                    <div class="small text-muted">{{ $v }}</div>
                    <div class="fw-semibold">{{ $rekap[$k]->jumlah ?? 0 }}</div>
                    <div class="small text-nowrap">{{ $rp($rekap[$k]->total ?? 0) }}</div>
                </div>
            </a>
        </div>
    @endforeach
</div>

@if (request('status'))
    <div class="small mb-2">Filter: <strong>{{ \App\Models\Reimburse::STATUS[request('status')] ?? request('status') }}</strong> · <a href="{{ route('reimburse-saya.index') }}">tampilkan semua</a></div>
@endif

@forelse ($reimburse as $r)
    <div class="card mb-3 {{ $r->status === 'ditolak' ? 'border border-danger' : '' }}">
        <div class="card-body p-3">
            <div class="d-flex gap-3">
                @if ($r->urlNota())
                    <a href="{{ $r->urlNota() }}" target="_blank" data-foto class="flex-shrink-0" title="Lihat struk">
                        <img src="{{ $r->urlNota() }}" alt="struk" loading="lazy" class="rounded border object-fit-cover" style="width: 64px; height: 64px;">
                    </a>
                @endif
                <div class="flex-grow-1 min-w-0">
                    <div class="d-flex justify-content-between align-items-start gap-2">
                        <div class="fw-semibold">{{ $rp($r->nominal) }}</div>
                        <span class="badge {{ $r->badge() }}">{{ \App\Models\Reimburse::STATUS[$r->status] ?? $r->status }}</span>
                    </div>
                    @if (in_array($r->status, \App\Models\Reimburse::TERKUNCI, true) && $r->nominal_disetujui !== null && (float) $r->nominal_disetujui !== (float) $r->nominal)
                        <div class="small text-success">Disetujui {{ $rp($r->nominal_disetujui) }}</div>
                    @endif
                    @if ($r->status === 'dicairkan' && $r->pencairan)
                        <div class="small text-info">
                            <i class="bx bx-money-withdraw"></i> Dicairkan {{ $r->pencairan->dicairkan_at?->translatedFormat('d M Y') }}
                            @if ($r->pencairan->tujuanTersamar()) ke {{ $r->pencairan->tujuanTersamar() }}@elseif ($r->pencairan->metode === 'tunai') (tunai)@endif
                        </div>
                    @endif
                    <div class="small">
                        <i class="bx bx-{{ ($r->kendaraan->jenis ?? '') === 'Mobil' ? 'car' : 'cycling' }}"></i>
                        {{ $r->kendaraan ? $labelKendaraan($r->kendaraan) : 'Kendaraan dihapus' }}
                    </div>
                    <div class="small text-muted">
                        {{ ($r->tanggal_beli ?? $r->created_at)->format('d-m-Y') }}
                        @if ($r->laporan)
                            · dari laporan #{{ $r->laporan_id }}
                        @endif
                    </div>
                    @if ($r->keterangan)
                        <div class="small mt-1">{{ $r->keterangan }}</div>
                    @endif
                    @if ($r->catatan_admin)
                        <div class="small mt-1 {{ $r->status === 'ditolak' ? 'text-danger' : 'text-muted' }}"><i class="bx bx-message-alt-detail"></i> {{ $r->catatan_admin }}</div>
                    @endif
                    @if ($r->diproses_oleh)
                        <div class="small text-muted">diproses {{ $r->diproses_oleh }}, {{ $r->diproses_pada?->format('d-m-Y H:i') }}</div>
                    @endif
                </div>
            </div>
            <div class="d-flex flex-wrap gap-2 mt-3 justify-content-end">
                <button type="button" class="btn btn-sm btn-outline-primary" data-chat-reimburse="{{ $r->id }}">
                    <i class="bx bx-comment-detail me-1"></i> Komentar
                    <span class="notif-chat badge rounded-pill bg-danger ms-1" style="{{ ($belumDibaca[$r->id] ?? 0) > 0 ? '' : 'display:none' }}">{{ $belumDibaca[$r->id] ?? '' }}</span>
                </button>
                @if ($r->mandiri() && $r->bolehDiubahPemilik())
                    <button type="button" class="btn btn-sm {{ $r->status === 'ditolak' ? 'btn-warning' : 'btn-outline-secondary' }}" data-bs-toggle="modal" data-bs-target="#modalUbah{{ $r->id }}">
                        <i class="bx bx-edit-alt me-1"></i> {{ $r->status === 'ditolak' ? 'Perbaiki & ajukan ulang' : 'Ubah' }}
                    </button>
                    <form method="POST" action="{{ route('reimburse-saya.destroy', $r->id) }}" onsubmit="return confirm('Hapus pengajuan ini?')">
                        @csrf
                        @method('DELETE')
                        <button class="btn btn-sm btn-outline-danger" title="Hapus"><i class="bx bx-trash"></i></button>
                    </form>
                @elseif (! $r->mandiri() && $r->laporan && ! in_array($r->laporan->status, ['pending', 'selesai'], true) && ! in_array($r->status, \App\Models\Reimburse::TERKUNCI, true))
                    @if ((string) $r->laporan->user_id === (string) session('user_id'))
                        <a href="{{ route('laporan.edit', $r->laporan_id) }}" class="btn btn-sm btn-outline-secondary"><i class="bx bx-edit-alt me-1"></i> Ubah di laporan</a>
                    @else
                        <small class="text-muted">Diubah lewat laporan {{ \App\Services\KehadiranLaporan::nama($r->laporan->user_id) }}</small>
                    @endif
                @endif
            </div>
        </div>
    </div>

    @if ($r->mandiri() && $r->bolehDiubahPemilik())
        <div class="modal fade" id="modalUbah{{ $r->id }}" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-scrollable modal-fullscreen-sm-down">
                <form class="modal-content form-reimburse" method="POST" action="{{ route('reimburse-saya.update', $r->id) }}" enctype="multipart/form-data">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="_edit_id" value="{{ $r->id }}">
                    <div class="modal-header">
                        <h5 class="modal-title">{{ $r->status === 'ditolak' ? 'Perbaiki pengajuan' : 'Ubah pengajuan' }}</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                    </div>
                    <div class="modal-body">
                        @if ($errors->any() && (string) old('_edit_id') === (string) $r->id)
                            <div class="alert alert-danger small"><ul class="mb-0 ps-3">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
                        @endif
                        @if ($r->status === 'ditolak' && $r->catatan_admin)
                            <div class="alert alert-warning small mb-3">Alasan ditolak: {{ $r->catatan_admin }}</div>
                        @endif
                        @include('teknisi.partials.form_reimburse', ['nilai' => (string) old('_edit_id') === (string) $r->id ? (object) old() : $r, 'notaLama' => $r->urlNota()])
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-primary">{{ $r->status === 'ditolak' ? 'Ajukan ulang' : 'Simpan' }}</button>
                    </div>
                </form>
            </div>
        </div>
    @endif
@empty
    <div class="card"><div class="card-body text-center text-muted py-5">
        <i class="bx bx-gas-pump bx-lg d-block mb-2"></i>
        Belum ada pengajuan reimburse{{ request('status') ? ' dengan status ini' : '' }}.
    </div></div>
@endforelse

<div class="mt-3">{{ $reimburse->links('pagination::bootstrap-5') }}</div>
@endsection

@section('js')
<script>
(function () {
    // foto struk dikecilkan di browser sebelum diunggah (hemat kuota di lapangan)
    function kompres(file) {
        return new Promise((resolve) => {
            if (!file.type.startsWith('image/') || file.size <= 300 * 1024) return resolve(file);
            const img = new Image();
            const url = URL.createObjectURL(file);
            img.onload = () => {
                const skala = Math.min(1, 1600 / Math.max(img.width, img.height));
                const c = document.createElement('canvas');
                c.width = Math.round(img.width * skala);
                c.height = Math.round(img.height * skala);
                const ctx = c.getContext('2d');
                ctx.fillStyle = '#fff';
                ctx.fillRect(0, 0, c.width, c.height);
                ctx.drawImage(img, 0, 0, c.width, c.height);
                URL.revokeObjectURL(url);
                c.toBlob((blob) => {
                    if (!blob || blob.size >= file.size) return resolve(file);
                    resolve(new File([blob], file.name.replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg' }));
                }, 'image/jpeg', 0.75);
            };
            img.onerror = () => { URL.revokeObjectURL(url); resolve(file); };
            img.src = url;
        });
    }

    document.addEventListener('change', async function (e) {
        if (!e.target.matches('.input-struk') || !e.target.files.length) return;
        const input = e.target;
        const pratinjau = input.closest('form').querySelector('.pratinjau-struk');
        const hasil = await kompres(input.files[0]);
        if (hasil !== input.files[0] && window.DataTransfer) {
            const dt = new DataTransfer();
            dt.items.add(hasil);
            input.files = dt.files;
        }
        if (pratinjau) {
            pratinjau.src = URL.createObjectURL(input.files[0]);
            pratinjau.classList.remove('d-none');
        }
    });

    // label kepemilikan kendaraan terpilih
    document.addEventListener('change', function (e) {
        if (!e.target.matches('.pilih-kendaraan-reimburse')) return;
        const opsi = e.target.options[e.target.selectedIndex];
        const info = e.target.closest('form').querySelector('.info-kendaraan');
        if (info) info.textContent = opsi && opsi.dataset.pribadi === '1'
            ? 'Kendaraan mandiri (milik sendiri).'
            : (opsi && opsi.value ? 'Kendaraan kantor.' : '');
    });

    // cegah kirim dua kali
    document.querySelectorAll('.form-reimburse').forEach((f) => f.addEventListener('submit', function () {
        setTimeout(() => f.querySelectorAll('button[type=submit]').forEach((b) => { b.disabled = true; }), 0);
    }));

    // validasi gagal di form ubah: buka lagi modalnya
    @if ($errors->any() && old('_edit_id'))
        const m = document.getElementById('modalUbah{{ (int) old('_edit_id') }}');
        if (m) bootstrap.Modal.getOrCreateInstance(m).show();
    @endif
})();
</script>
@endsection
