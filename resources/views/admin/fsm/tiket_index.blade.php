@extends('layouts.app_sneat_admin')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
    <div>
        <h4 class="fw-bold mb-1">Tiket Pelanggan</h4>
        <p class="text-muted mb-0">Keluhan pelanggan. Centang beberapa tiket lalu buat satu work order untuk gangguan massal, atau tutup lewat work order yang sudah selesai.</p>
    </div>
    <a href="{{ route('tiket.create') }}" class="btn btn-primary"><i class="bx bx-plus me-1"></i> Catat tiket</a>
</div>

@if ($desaRamai->isNotEmpty())
    <div class="alert alert-warning">
        <i class="bx bx-error me-1"></i> Kemungkinan gangguan massal:
        @foreach ($desaRamai as $d)
            <a href="{{ route('tiket.index', ['status' => 'terbuka', 'desa' => $d->desa]) }}" class="badge bg-warning text-dark me-1">{{ $d->desa }} ({{ $d->n }} tiket)</a>
        @endforeach
    </div>
@endif

<ul class="nav nav-pills mb-3 flex-wrap gap-1">
    @php $tab = ['aktif' => 'Aktif'] + \App\Models\Tiket::STATUS + ['semua' => 'Semua']; @endphp
    @foreach ($tab as $k => $v)
        @php
            $n = $k === 'aktif' ? ($jumlah['terbuka'] ?? 0) + ($jumlah['diproses'] ?? 0) : ($k === 'semua' ? $jumlah->sum() : ($jumlah[$k] ?? 0));
        @endphp
        <li class="nav-item">
            <a class="nav-link {{ $status === $k ? 'active' : '' }}" href="{{ route('tiket.index', ['status' => $k, 'q' => $q ?: null]) }}">{{ $v }} <span class="badge bg-label-secondary ms-1">{{ $n }}</span></a>
        </li>
    @endforeach
</ul>

<div class="card">
    <div class="card-body pb-0">
        <form method="GET" class="row g-2">
            <input type="hidden" name="status" value="{{ $status }}">
            <div class="col-md-6">
                <input type="search" name="q" class="form-control" value="{{ $q }}" placeholder="cari nomor, nama / kode pelanggan, desa, keluhan">
            </div>
            <div class="col-md-3">
                <select name="urut" class="form-select" onchange="this.form.submit()">
                    <option value="">Urut: terbaru</option>
                    <option value="rating" {{ request('urut') === 'rating' ? 'selected' : '' }}>Urut: rating pelanggan tertinggi</option>
                </select>
            </div>
            @if (request('desa'))
                <input type="hidden" name="desa" value="{{ request('desa') }}">
                <div class="col-auto align-self-center">Desa: <strong>{{ request('desa') }}</strong> <a href="{{ route('tiket.index', ['status' => $status, 'q' => $q ?: null]) }}" class="small">hapus filter</a></div>
            @endif
            <div class="col-auto"><button class="btn btn-outline-primary">Cari</button></div>
        </form>
    </div>

    <form method="GET" action="{{ punyaIzin('work_order') ? route('work-order.create') : '#' }}" id="formBuatWo">
        <div class="table-responsive mt-3">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th style="width: 1%"></th>
                        <th>Tiket</th>
                        <th>Pelanggan</th>
                        <th>Keluhan</th>
                        <th>Status</th>
                        <th style="width: 1%"></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($tiket as $t)
                        <tr>
                            <td>@if ($t->status === 'terbuka')<input type="checkbox" class="form-check-input cek-tiket" name="tiket[]" value="{{ $t->id }}" aria-label="Pilih {{ $t->nomor }}">@endif</td>
                            <td class="text-nowrap">
                                <a href="{{ route('tiket.show', $t->id) }}" class="fw-semibold">{{ $t->nomor }}</a>
                                <div class="small text-muted">{{ $t->created_at?->format('d-m H:i') }} · {{ \App\Models\Tiket::KANAL[$t->kanal] ?? $t->kanal }}</div>
                            </td>
                            <td>
                                {{ $t->namaPelanggan() }} {!! $t->badgeRating() !!}
                                @if ($t->pelanggan_manual)<span class="badge bg-label-warning">manual</span>@endif
                                <div class="small text-muted">{{ $t->pelanggan['kode'] ?? '' }} {{ $t->desa }}</div>
                            </td>
                            <td>
                                <span class="badge bg-label-info">{{ \App\Models\Tiket::KATEGORI[$t->kategori] ?? $t->kategori }}</span>
                                <div class="small">{{ \Illuminate\Support\Str::limit($t->keluhan, 80) }}</div>
                            </td>
                            <td class="text-nowrap">
                                {!! $t->badgeStatus() !!}
                                @if ($t->workOrder)<div class="small text-muted">{{ $t->workOrder->nomor }}</div>@endif
                            </td>
                            <td class="text-end">
                                {{-- sama dengan "Tutup tanpa work order" di halaman detail (route tiket.tutup) --}}
                                @if (in_array($t->status, \App\Models\Tiket::AKTIF, true))
                                    <button type="button" class="btn btn-sm btn-outline-secondary text-nowrap tombol-tutup-tiket"
                                        data-url="{{ route('tiket.tutup', $t->id) }}" data-nomor="{{ $t->nomor }}" data-nama="{{ $t->namaPelanggan() }}"
                                        data-wo="{{ $t->workOrder->nomor ?? '' }}"><i class="bx bx-check-circle me-1"></i> Close</button>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-muted py-4">Tidak ada tiket.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="card-body border-top d-flex align-items-center gap-2 flex-wrap">
            <span class="small text-muted">Tiket terpilih: <strong id="nTiket">0</strong></span>
            @if (punyaIzin('work_order'))
                <button class="btn btn-primary btn-sm" id="tombolBuatWo" disabled><i class="bx bx-task me-1"></i> Buat work order</button>
            @endif
            <button type="button" class="btn btn-outline-success btn-sm" id="tombolTutupLewatWo" disabled data-bs-toggle="modal" data-bs-target="#modalTutupLewatWo"><i class="bx bx-check-double me-1"></i> Tutup lewat WO selesai</button>
            <span class="small text-muted">Buat WO: pelanggan dari tiket ikut masuk. Tutup lewat WO: untuk pelanggan yang kendalanya sudah beres oleh WO selesai tetapi terlewat dari daftarnya.</span>
        </div>
    </form>
    @if ($tiket->hasPages())
        <div class="card-body pt-0">{{ $tiket->links('pagination::bootstrap-5') }}</div>
    @endif
</div>

{{-- Close satu tiket dari daftar: sama persis dengan "Tutup tanpa work order" di halaman detail --}}
<div class="modal fade" id="modalTutupTiket" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" action="#" class="modal-content" id="formTutupTiket">
            @csrf
            <div class="modal-header"><h5 class="modal-title">Close <span data-isi="nomor"></span>?</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button></div>
            <div class="modal-body">
                <p class="mb-2"><span data-isi="nama"></span></p>
                <div class="alert alert-warning py-2 small d-none alert-tetap" id="peringatanWoTiket">Tiket ini tertaut ke <strong data-isi="wo"></strong>. Bila ditutup sekarang, tiket tidak lagi ikut selesai bersama work order itu.</div>
                <label class="form-label" for="catatanTutupTiket">Alasan / penyelesaian <span class="text-danger">*</span></label>
                <textarea class="form-control" id="catatanTutupTiket" name="catatan_tutup" rows="3" maxlength="1000" required placeholder="mis. Selesai dibantu restart modem lewat telepon"></textarea>
                <div class="form-text">Tiket bisa dibuka kembali dari halaman detail bila keluhan muncul lagi.</div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button><button class="btn btn-primary">Close tiket</button></div>
        </form>
    </div>
</div>

{{-- Tutup tiket terpilih lewat WO yang sudah selesai --}}
<div class="modal fade" id="modalTutupLewatWo" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" action="{{ route('tiket.tutup-lewat-wo') }}" class="modal-content" id="formTutupLewatWo">
            @csrf
            <div class="modal-header"><h5 class="modal-title">Tutup <span id="nTiketModal">0</span> tiket lewat WO selesai</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button></div>
            <div class="modal-body">
                <div id="idTiketTerpilih"></div>
                <label class="form-label" for="pilihWoSelesai">Work order yang sudah menyelesaikan kendalanya <span class="text-danger">*</span></label>
                <select class="form-select" id="pilihWoSelesai" name="work_order_id" required>
                    <option value="">Pilih work order selesai (30 hari terakhir)</option>
                    @foreach ($woSelesai as $w)
                        <option value="{{ $w->id }}">{{ $w->nomor }} · {{ $w->jenis->nama ?? '' }} · {{ \Illuminate\Support\Str::limit($w->sasaran(), 40) }} · selesai {{ $w->selesai_at?->format('d-m H:i') }}</option>
                    @endforeach
                </select>
                @if ($woSelesai->isEmpty())<div class="form-text text-warning">Belum ada work order selesai dalam 30 hari terakhir.</div>@endif
                <label class="form-label mt-3" for="catatanLewatWo">Catatan (opsional)</label>
                <textarea class="form-control" id="catatanLewatWo" name="catatan" rows="2" maxlength="500" placeholder="Kosong = memakai catatan hasil pekerjaan dari work order"></textarea>
                <div class="form-text">Tiket ditandai selesai dan tertaut ke work order itu. Pelanggan tiket ditambahkan ke daftar pelanggan WO agar masa garansinya ikut tercatat.</div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button><button class="btn btn-success">Tutup tiket</button></div>
        </form>
    </div>
</div>

<script>
(function () {
    const cek = () => Array.from(document.querySelectorAll('.cek-tiket:checked'));
    document.querySelectorAll('.cek-tiket').forEach((c) => c.addEventListener('change', () => {
        const n = cek().length;
        document.getElementById('nTiket').textContent = n;
        const buat = document.getElementById('tombolBuatWo');
        if (buat) buat.disabled = n === 0;
        document.getElementById('tombolTutupLewatWo').disabled = n === 0;
    }));
    document.getElementById('modalTutupLewatWo').addEventListener('show.bs.modal', () => {
        const wadah = document.getElementById('idTiketTerpilih');
        wadah.innerHTML = '';
        cek().forEach((c) => {
            const i = document.createElement('input');
            i.type = 'hidden'; i.name = 'tiket_ids[]'; i.value = c.value;
            wadah.appendChild(i);
        });
        document.getElementById('nTiketModal').textContent = cek().length;
    });
    const modal = document.getElementById('modalTutupTiket');
    document.querySelectorAll('.tombol-tutup-tiket').forEach((b) => b.addEventListener('click', () => {
        document.getElementById('formTutupTiket').action = b.dataset.url;
        modal.querySelectorAll('[data-isi]').forEach((el) => { el.textContent = b.dataset[el.dataset.isi] || ''; });
        document.getElementById('peringatanWoTiket').classList.toggle('d-none', !b.dataset.wo);
        document.getElementById('catatanTutupTiket').value = '';
        bootstrap.Modal.getOrCreateInstance(modal).show();
    }));
})();
</script>
@endsection
