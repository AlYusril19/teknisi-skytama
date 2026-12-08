@extends('layouts.app_sneat_admin')

@section('title', 'Booking Mitra')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-1">
    <h4 class="fw-bold mb-0">Booking Order Jasa Mitra</h4>
    <a href="{{ route('booking-admin.create') }}" class="btn btn-primary btn-sm"><i class="bx bx-phone-call me-1"></i> Catat booking (via telepon)</a>
</div>
<p class="text-muted mb-4">Pesanan pekerjaan dari portal mitra. Jam dari mitra hanya permintaan: tetapkan jadwal saat menerima, lalu booking otomatis menjadi Work Order dan diumumkan ke teknisi.</p>

<ul class="nav nav-pills mb-3 flex-wrap">
    @foreach (['menunggu' => 'Menunggu (' . $jumlahMenunggu . ')', 'diterima' => 'Diterima', 'selesai' => 'Selesai', 'ditolak' => 'Ditolak', 'dibatalkan' => 'Dibatalkan', 'semua' => 'Semua'] as $k => $v)
        <li class="nav-item"><a class="nav-link {{ $status === $k ? 'active' : '' }}" href="{{ route('booking-admin.index', ['status' => $k]) }}">{{ $v }}</a></li>
    @endforeach
</ul>

<div class="card">
    <div class="table-responsive">
        <table class="table table-stack align-middle">
            <thead><tr><th>Nomor</th><th>Mitra / pelanggan</th><th>Jenis</th><th>Jadwal</th><th>Status</th><th></th></tr></thead>
            <tbody>
                @forelse ($booking as $b)
                    @php [$labelStatus, $warnaStatus] = $b->statusTampil(); @endphp
                    <tr>
                        <td class="small" data-label="Nomor">{{ $b->nomor }}<div class="text-muted">{{ $b->created_at->format('d-m-Y H:i') }}</div></td>
                        <td data-label="Mitra">{{ $b->mitra_nama }} @if ($b->dicatatAdmin())<span class="badge bg-label-secondary" title="Dicatat admin atas permintaan mitra"><i class="bx bx-phone"></i> via admin</span>@endif<div class="small text-muted">{{ $pelanggan[(int) $b->customer_id] ?? '-' }}</div></td>
                        <td data-label="Jenis"><span class="badge bg-label-{{ \App\Models\LaporanKerja::warnaJenisMitra($b->jenis_pekerjaan) }}">{{ $b->labelJenis() }}</span></td>
                        <td class="small text-nowrap" data-label="Jadwal">
                            @if ($b->jadwal_setuju)
                                {{ $b->jadwal_setuju->format('d-m-Y H:i') }}
                            @else
                                {{ $b->jadwal_minta->format('d-m-Y H:i') }} <div class="text-muted">permintaan</div>
                            @endif
                        </td>
                        <td data-label="Status"><span class="badge bg-label-{{ $warnaStatus }}">{{ $labelStatus }}</span>
                            @if ($b->workOrder)<div class="small"><a href="{{ route('work-order.show', $b->work_order_id) }}">{{ $b->workOrder->nomor }}</a></div>@endif
                        </td>
                        <td class="ts-aksi"><a href="{{ route('booking-admin.show', $b->id) }}" class="btn btn-sm btn-outline-primary">{{ $b->status === 'menunggu' ? 'Proses' : 'Lihat' }}</a></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-muted py-4 ts-full">Tidak ada booking.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
<div class="mt-3">{{ $booking->links('pagination::bootstrap-5') }}</div>
@endsection
