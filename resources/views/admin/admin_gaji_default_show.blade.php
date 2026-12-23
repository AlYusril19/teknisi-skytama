@extends('layouts.app_sneat_admin')

{{-- Rincian gaji satu orang ($staff) atau satu role ($role). $kunci = id user / nama role. --}}
@php
    $nama = $staff['name'] ?? "Default role {$role}";
    $perlu = \App\Services\PersetujuanGaji::perlu();
@endphp

@section('title', 'Gaji ' . $nama)

@section('content')
<a href="{{ route('gaji-default.index') }}" class="d-inline-block mb-2"><i class="bx bx-chevron-left"></i> Gaji Staff</a>
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
    <div>
        <h4 class="fw-bold mb-1">{{ $nama }}</h4>
        <p class="text-muted mb-0">
            @if ($role)
                Dipakai untuk semua {{ $role }} yang tidak punya gaji khusus.
            @elseif (! $staff['ada'])
                Akun ini tidak ditemukan di Gudang. Data gajinya bisa dikosongkan.
            @else
                {{ $staff['nohp'] ?: 'No. HP belum diisi' }}
            @endif
        </p>
    </div>
    @if ($baris->isNotEmpty())
        <button type="button" class="btn btn-outline-danger" data-bs-toggle="collapse" data-bs-target="#kosongkan" aria-expanded="false" aria-controls="kosongkan"><i class="bx bx-trash me-1"></i> Kosongkan</button>
    @endif
</div>

@if ($baris->isNotEmpty())
<form method="POST" action="{{ route('gaji-default.kosongkan', $kunci) }}" class="collapse" id="kosongkan">
    @csrf
    <div class="card mb-4 border border-danger"><div class="card-body">
        <p class="mb-3">Semua {{ $baris->count() }} item gaji {{ $nama }} dihapus, termasuk yang nonaktif. Tagihan yang sudah jadi tidak berubah.
            @if (! $role) Laporan berikutnya memakai gaji default role. @endif
        </p>
        @if ($perlu)
            <label class="form-label" for="alasan-kosongkan">Alasan</label>
            <input type="text" class="form-control mb-3" id="alasan-kosongkan" name="alasan" maxlength="255" required>
        @endif
        <button type="submit" class="btn btn-danger">{{ $perlu ? 'Ajukan pengosongan' : 'Kosongkan gaji' }}</button>
    </div></div>
</form>
@endif

@if ($perlu)
    <div class="alert alert-info">Perubahan yang Anda buat diajukan dulu ke superadmin / owner. Gaji lama tetap berlaku sampai disetujui.</div>
@endif

@include('admin.partials.pengajuan_gaji')

<div class="row g-4">
    <div class="col-lg-7">
        <div class="card">
            <h5 class="card-header">Item gaji</h5>
            @if ($baris->isEmpty())
                <div class="card-body text-muted">Belum ada item gaji.</div>
            @else
            <div class="table-responsive">
                <table class="table table-stack align-middle mb-0">
                    <thead><tr><th>Item</th><th class="text-end">Nominal</th><th>Status</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($baris as $b)
                            <tr>
                                <td data-label="Item">{{ $b->itemGaji->nama ?? 'Item #' . $b->item_gaji_id }}</td>
                                <td class="text-end" data-label="Nominal">{{ $b->jenis === 'potong' ? '-' : '' }}{{ formatRupiah($b->jumlah) }}</td>
                                <td data-label="Status"><span class="badge bg-label-{{ $b->aktif ? 'primary' : 'secondary' }}">{{ $b->aktif ? 'Aktif' : 'Nonaktif' }}</span></td>
                                <td class="text-end text-nowrap ts-aksi">
                                    <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="collapse" data-bs-target="#ubah-{{ $b->id }}" aria-expanded="false" aria-controls="ubah-{{ $b->id }}">Ubah</button>
                                    <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="collapse" data-bs-target="#hapus-{{ $b->id }}" aria-expanded="false" aria-controls="hapus-{{ $b->id }}">Hapus</button>
                                </td>
                            </tr>
                            <tr class="collapse" id="ubah-{{ $b->id }}">
                                <td colspan="4" class="p-0 ts-full">
                                    <form method="POST" action="{{ route('gaji-default.update', $b->id) }}">
                                        @csrf
                                        @method('PUT')
                                        <div class="p-3 bg-lighter">
                                            <label class="form-label" for="jumlah-{{ $b->id }}">Nominal</label>
                                            <input type="number" class="form-control mb-2" id="jumlah-{{ $b->id }}" name="jumlah" min="0" value="{{ $b->jumlah }}" required>
                                            <div class="form-check mb-2">
                                                <input type="hidden" name="aktif" value="0">
                                                <input class="form-check-input" type="checkbox" name="aktif" value="1" id="aktif-{{ $b->id }}" @checked($b->aktif)>
                                                <label class="form-check-label" for="aktif-{{ $b->id }}">Aktif (dihitung ke tagihan)</label>
                                            </div>
                                            @if ($perlu)
                                                <label class="form-label" for="alasan-ubah-{{ $b->id }}">Alasan</label>
                                                <input type="text" class="form-control mb-2" id="alasan-ubah-{{ $b->id }}" name="alasan" maxlength="255" required>
                                            @endif
                                            <button type="submit" class="btn btn-sm btn-primary">{{ $perlu ? 'Ajukan perubahan' : 'Simpan' }}</button>
                                        </div>
                                    </form>
                                </td>
                            </tr>
                            <tr class="collapse" id="hapus-{{ $b->id }}">
                                <td colspan="4" class="p-0 ts-full">
                                    <form method="POST" action="{{ route('gaji-default.destroy', $b->id) }}">
                                        @csrf
                                        @method('DELETE')
                                        <div class="p-3 bg-lighter">
                                            <p class="mb-2">Hapus {{ $b->itemGaji->nama ?? 'item ini' }} dari {{ $nama }}?</p>
                                            @if ($perlu)
                                                <label class="form-label" for="alasan-hapus-{{ $b->id }}">Alasan</label>
                                                <input type="text" class="form-control mb-2" id="alasan-hapus-{{ $b->id }}" name="alasan" maxlength="255" required>
                                            @endif
                                            <button type="submit" class="btn btn-sm btn-danger">{{ $perlu ? 'Ajukan penghapusan' : 'Hapus item' }}</button>
                                        </div>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="card-body border-top d-flex justify-content-between fw-bold"><span>Total aktif</span><span>{{ formatRupiah($ringkas['total']) }}</span></div>
            @if ($ringkas['aktif'] && $ringkas['total'] <= 0)
                <div class="card-body border-top small text-danger">Total Rp 0 tetap dipakai di tagihan, jadi biaya jasanya Rp 0. Agar memakai gaji default role, kosongkan gajinya, bukan diisi 0.</div>
            @endif
            @endif
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card">
            <h5 class="card-header">Tambah item</h5>
            <div class="card-body">
                @if ($listItemGaji->isEmpty())
                    <p class="text-muted mb-0">Semua item gaji aktif sudah dipasang. Item baru atau yang nonaktif diatur di <a href="{{ route('item-gaji.index') }}">Item Gaji</a>.</p>
                @else
                <form method="POST" action="{{ route('gaji-default.store') }}">
                    @csrf
                    <input type="hidden" name="{{ $role ? 'role' : 'teknisi_id' }}" value="{{ $kunci }}">
                    <div class="mb-3">
                        <label class="form-label" for="item_gaji_id">Item gaji</label>
                        <select name="item_gaji_id" id="item_gaji_id" class="form-select">
                            @foreach ($listItemGaji as $item)
                                <option value="{{ $item->id }}" data-jumlah="{{ $item->jumlah }}">{{ $item->nama }}{{ $item->jenis === 'potong' ? ' (potongan)' : '' }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="jumlah">Nominal</label>
                        <input type="number" name="jumlah" id="jumlah" class="form-control" min="0" value="{{ $listItemGaji->first()->jumlah }}" required>
                    </div>
                    <div class="form-check mb-3">
                        <input type="hidden" name="aktif" value="0">
                        <input class="form-check-input" type="checkbox" name="aktif" value="1" id="aktifCheckbox" checked>
                        <label class="form-check-label" for="aktifCheckbox">Aktif (dihitung ke tagihan)</label>
                    </div>
                    @if ($perlu)
                        <div class="mb-3">
                            <label class="form-label" for="alasan">Alasan</label>
                            <input type="text" name="alasan" id="alasan" class="form-control" maxlength="255" required>
                        </div>
                    @endif
                    <button type="submit" class="btn btn-primary">{{ $perlu ? 'Ajukan item' : 'Tambah item' }}</button>
                </form>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection

@section('js')
<script>
    // nominal contoh mengikuti item yang dipilih
    (function () {
        var pilih = document.getElementById('item_gaji_id');
        if (pilih) pilih.addEventListener('change', function () {
            document.getElementById('jumlah').value = pilih.options[pilih.selectedIndex].dataset.jumlah || '';
        });
    })();
</script>
@endsection
