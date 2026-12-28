@extends('layouts.app_sneat_admin')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
    <div>
        <h4 class="fw-bold mb-1">Work Order</h4>
        <p class="text-muted mb-0">Admin menulis pekerjaannya, teknisi siapa saja bisa mengambil. Daftar berurut sesuai antrean teknisi.</p>
    </div>
    <a href="{{ route('work-order.create') }}" class="btn btn-primary"><i class="bx bx-plus me-1"></i> Buat work order</a>
</div>

@if ($blok->isNotEmpty())
    @php $urgen = $blok->where('urgen', true)->count(); @endphp
    <div class="card mb-4 border {{ $urgen ? 'border-danger' : 'border-warning' }}">
        <h5 class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
            <span>{{ $urgen ? '🚨' : '⚠️' }} Gangguan massal berjalan: urutan perbaikan</span>
            <span class="small text-muted fw-normal">Urut: urgen → nilai blok (jumlah rating pelanggan terdampak) → urutan masuk</span>
        </h5>
        <div class="list-group list-group-flush">
            @foreach ($blok as $i => $b)
                @php $r = $b->rating_ringkas ?? []; @endphp
                <a href="{{ route('work-order.show', $b->id) }}" class="list-group-item list-group-item-action d-flex gap-3 align-items-center">
                    <span class="badge rounded-pill {{ $i === 0 ? 'bg-danger' : 'bg-label-secondary' }} fs-6">{{ $i + 1 }}</span>
                    <span class="flex-grow-1">
                        <span class="fw-semibold">{{ $b->sasaran() }}</span> {!! $b->badgePrioritas() !!}
                        <span class="d-block small text-muted">
                            {{ $b->nomor }} · {{ \App\Models\WorkOrder::STATUS[$b->status] }}
                            @if (! empty($r['dinilai']))
                                · {{ $r['tinggi'] }} pelanggan rating tinggi · rata-rata {{ $r['rata'] }} · nilai blok {{ $b->nilai_blok }}
                                @if (! empty($r['teratas']))· pulihkan dulu: {{ collect($r['teratas'])->take(3)->map(fn ($t) => $t['nama'] . ' (' . $t['score'] . ')')->implode(', ') }}@endif
                            @else
                                · rating belum terbaca dari Billing
                            @endif
                        </span>
                    </span>
                    @if ($i === 0)<span class="badge bg-danger">Perbaiki dulu</span>@endif
                </a>
            @endforeach
        </div>
    </div>
@endif

@if ($menungguSaran)
    <div class="alert alert-warning d-flex align-items-center gap-2">
        <i class="bx bx-star"></i>
        <span>{{ $menungguSaran }} work order punya pelanggan rating tinggi dan menunggu keputusan: <strong>jadikan prioritas utama?</strong> Buka work order bertanda <span class="badge bg-label-warning">Saran prioritas</span>.</span>
    </div>
@endif

<div class="d-flex flex-wrap gap-2 mb-3">
    @php $aktif = collect(\App\Models\WorkOrder::AKTIF)->sum(fn ($s) => $rekap[$s] ?? 0); @endphp
    <a href="{{ route('work-order.index', ['status' => 'aktif']) }}" class="btn btn-sm {{ $status === 'aktif' ? 'btn-primary' : 'btn-outline-primary' }}">Berjalan <span class="badge bg-white text-primary ms-1">{{ $aktif }}</span></a>
    @foreach (\App\Models\WorkOrder::STATUS as $k => $v)
        <a href="{{ route('work-order.index', ['status' => $k]) }}" class="btn btn-sm {{ $status === $k ? 'btn-primary' : 'btn-outline-secondary' }}">{{ $v }} <span class="ms-1">{{ $rekap[$k] ?? 0 }}</span></a>
    @endforeach
    <a href="{{ route('work-order.index', ['status' => 'semua']) }}" class="btn btn-sm {{ $status === 'semua' ? 'btn-primary' : 'btn-outline-secondary' }}">Semua</a>
    @php $ajuan = \App\Services\PengajuanWo::jumlahMenunggu(); @endphp
    @if ($ajuan || $status === 'ajuan')
        <a href="{{ route('work-order.index', ['status' => 'ajuan']) }}" class="btn btn-sm {{ $status === 'ajuan' ? 'btn-primary' : 'btn-outline-warning' }}">Ajuan teknisi <span class="ms-1">{{ $ajuan }}</span></a>
    @endif
    @if ($status === 'berjalan')
        {{-- C6: filter dari kartu Beranda Kerja --}}
        <span class="btn btn-sm btn-primary disabled">Ditugaskan + Dikerjakan</span>
    @endif
</div>

<div class="card mb-4">
    <div class="card-body">
        <form method="GET" class="row g-2 align-items-end">
            <input type="hidden" name="status" value="{{ $status }}">
            <div class="col-md-4">
                <label class="form-label" for="q">Cari</label>
                <input type="search" class="form-control" id="q" name="q" value="{{ request('q') }}" placeholder="nomor WO, nama / kode pelanggan, desa, alamat">
            </div>
            <div class="col-md-3">
                <label class="form-label" for="jenis">Jenis</label>
                <select class="form-select" id="jenis" name="jenis">
                    <option value="">Semua</option>
                    @foreach ($jenis as $j)
                        <option value="{{ $j->id }}" {{ request('jenis') == $j->id ? 'selected' : '' }}>{{ $j->nama }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label" for="teknisi">Teknisi</label>
                <select class="form-select" id="teknisi" name="teknisi">
                    <option value="">Semua</option>
                    @foreach ($teknisi as $t)
                        <option value="{{ $t['id'] }}" {{ request('teknisi') == $t['id'] ? 'selected' : '' }}>{{ $t['nama'] }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <button class="btn btn-outline-primary w-100"><i class="bx bx-filter-alt me-1"></i> Saring</button>
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th>Nomor</th>
                    <th>Sasaran</th>
                    <th>Jenis</th>
                    <th>Jadwal</th>
                    <th>Teknisi</th>
                    <th>Status</th>
                    <th style="width: 1%"></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($wo as $w)
                    <tr>
                        <td class="text-nowrap">
                            <a href="{{ route('work-order.show', $w->id) }}" class="fw-semibold">{{ $w->nomor }}</a>
                            @if (in_array($w->prioritas, ['tinggi', 'darurat'], true))
                                <span class="badge {{ $w->prioritas === 'darurat' ? 'bg-danger' : 'bg-label-danger' }}">{{ \App\Models\WorkOrder::PRIORITAS[$w->prioritas] }}</span>
                            @endif
                            <div class="mt-1">{!! $w->badgePrioritas() !!}</div>
                        </td>
                        <td>
                            {{ $w->sasaran() }}
                            @if ($w->adaManual())<span class="badge bg-label-warning" title="Ada pelanggan isi manual, belum terverifikasi Billing">manual</span>@endif
                            <div class="small text-muted">{{ \Illuminate\Support\Str::limit($w->alamatTampil(), 60) }}</div>
                        </td>
                        <td class="small">{{ $w->jenis->nama ?? '-' }}</td>
                        <td class="small text-nowrap {{ $w->terlambat() ? 'text-danger fw-semibold' : '' }}">{{ $w->jadwal?->format('d-m-Y H:i') ?? '-' }}</td>
                        <td class="small">
                            @forelse ($w->penugasan as $p)
                                <div>{{ $nama[$p->user_id] ?? '#' . $p->user_id }}@if ($p->utama) <i class="bx bx-star text-warning" title="Teknisi utama"></i>@endif</div>
                            @empty
                                <span class="badge bg-label-danger">belum diambil</span>
                            @endforelse
                        </td>
                        <td>{!! $w->badgeStatus() !!}@if (\App\Services\PengajuanWo::ajuan($w))<div class="mt-1">{!! \App\Services\PengajuanWo::lencana($w) !!}</div>@endif</td>
                        <td class="text-end">
                            @php $tolakSelesai = in_array($w->status, \App\Services\AlurWorkOrder::BERJALAN, true) ? \App\Services\AlurWorkOrder::alasanTidakBisaSelesaiAdmin($w) : 'x'; @endphp
                            @if ($tolakSelesai === null)
                                <button type="button" class="btn btn-sm btn-outline-success text-nowrap tombol-selesai-wo"
                                    data-url="{{ route('work-order.selesaikan', $w->id) }}" data-nomor="{{ $w->nomor }}" data-sasaran="{{ $w->sasaran() }}"
                                    data-tiket="{{ $tiketAktif[$w->id] ?? 0 }}"><i class="bx bx-check-circle me-1"></i> Close</button>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center text-muted py-5">Tidak ada work order.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="card-body">{{ $wo->links() }}</div>
</div>
@include('admin.fsm.partials.modal_selesai_wo')
@endsection
