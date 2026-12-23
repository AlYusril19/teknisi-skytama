@extends('layouts.app_sneat_admin')

@section('title', 'Item Gaji')

@section('content')
@include('admin.partials.pengajuan_gaji')

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h5 class="mb-0">Daftar Item Gaji</h5>
        <a href="{{ route('item-gaji.create') }}" class="btn btn-primary mb-0">Tambah Item</a>
    </div>
    <div class="card-body pt-0 small text-muted">Item nonaktif tidak bisa dipilih untuk gaji baru. Gaji yang sudah memakainya tetap dihitung ke tagihan.</div>
    <div class="table-responsive">
        <table class="table table-stack align-middle mb-0">
            <thead><tr><th>Item</th><th>Jenis</th><th class="text-end">Nominal contoh</th><th>Status</th><th>Dipakai oleh</th><th></th></tr></thead>
            <tbody>
                @forelse ($itemgaji as $data)
                    @php $orang = $pemakai[$data->id] ?? []; @endphp
                    <tr data-item="{{ $data->id }}">
                        <td data-label="Item">{{ $data->nama }}</td>
                        <td data-label="Jenis">{{ $data->jenis }}</td>
                        <td class="text-end" data-label="Nominal contoh">{{ $data->jumlah === null ? '-' : formatRupiah($data->jumlah) }}</td>
                        <td data-label="Status">
                            {{-- aktif di-cast boolean di model, jangan dibandingkan dengan === 1 --}}
                            @if ($data->aktif)
                                <span class="badge bg-primary rounded-pill">Aktif</span>
                            @else
                                <span class="badge bg-danger rounded-pill">Nonaktif</span>
                            @endif
                        </td>
                        <td class="small text-wrap" data-label="Dipakai oleh"><div>
                            @if ($orang)
                                {{ implode(', ', array_slice($orang, 0, 3)) }}@if (count($orang) > 3) dan {{ count($orang) - 3 }} lainnya @endif
                            @else
                                <span class="text-muted">Tidak dipakai</span>
                            @endif
                        </div></td>
                        <td class="text-end text-nowrap ts-aksi">
                            <a class="btn btn-sm btn-outline-primary" href="{{ route('item-gaji.edit', $data->id) }}">Edit</a>
                            @if ($orang)
                                <a class="btn btn-sm btn-outline-secondary" href="{{ route('gaji-default.index') }}">Lihat pemakai</a>
                            @else
                                <form action="{{ route('item-gaji.destroy', $data->id) }}" method="POST" class="d-inline" onsubmit="return confirm(@js('Hapus item gaji ' . $data->nama . '?'));">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-outline-danger">Hapus</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="ts-full text-center text-muted py-4">Belum ada item gaji.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
