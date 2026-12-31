@extends('layouts.app_sneat_admin')

@section('content')
@php
    $berjalan = in_array($wo->status, \App\Models\WorkOrder::AKTIF, true);
    $bisaTugaskan = in_array($wo->status, ['baru', 'ditugaskan', 'tertunda'], true);
    $dipilih = $wo->penugasan->pluck('user_id')->all();
    $utama = optional($wo->penugasan->firstWhere('utama', true))->user_id;
@endphp
@php
    $komentarWo = \App\Services\KomentarWorkOrder::adaTabel() && \App\Services\KomentarWorkOrder::bolehAkses($wo);
    $belumKomentarWo = $komentarWo ? \App\Services\KomentarWorkOrder::belumDibaca($wo->id) : 0;
@endphp
<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
    <div>
        <h4 class="fw-bold mb-1">{{ $wo->nomor }} {!! $wo->badgeStatus() !!}</h4>
        <p class="text-muted mb-0">{{ $wo->jenis->nama ?? '-' }} · prioritas {{ \App\Models\WorkOrder::PRIORITAS[$wo->prioritas] ?? $wo->prioritas }} · dibuat {{ $wo->created_at->format('d-m-Y H:i') }}</p>
    </div>
    <div class="d-flex gap-2">
        @if ($komentarWo)
            <button type="button" class="btn btn-outline-primary btn-sm position-relative" data-chat-wo="{{ $wo->id }}" title="Komentar work order">
                <i class="bx bx-message-rounded-dots me-1"></i> Komentar
                @if ($belumKomentarWo)<span class="notif-chat badge rounded-pill bg-danger ms-1">{{ $belumKomentarWo }}</span>@endif
            </button>
        @endif
        @if ($berjalan)
            <button class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#ubahWo"><i class="bx bx-edit me-1"></i> Ubah</button>
            <button class="btn btn-outline-danger btn-sm" data-bs-toggle="modal" data-bs-target="#batalWo"><i class="bx bx-x me-1"></i> Batalkan</button>
        @endif
        @if (in_array($wo->status, \App\Services\AlurWorkOrder::BERJALAN, true) && \App\Services\AlurWorkOrder::alasanTidakBisaSelesaiAdmin($wo) === null)
            <button type="button" class="btn btn-outline-success btn-sm tombol-selesai-wo" data-url="{{ route('work-order.selesaikan', $wo->id) }}"
                data-nomor="{{ $wo->nomor }}" data-sasaran="{{ $wo->sasaran() }}"
                data-tiket="{{ \App\Models\Tiket::where('work_order_id', $wo->id)->whereIn('status', \App\Models\Tiket::AKTIF)->count() }}"><i class="bx bx-check-circle me-1"></i> Close (selesai)</button>
        @endif
        <a href="{{ route('work-order.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bx bx-arrow-back me-1"></i> Daftar</a>
    </div>
</div>

<div class="row g-4">
    <div class="col-lg-7">
        @if (\App\Services\PengajuanWo::ajuan($wo))
            <div class="card mb-4" id="ajuan">
                <h5 class="card-header pb-2">Work order ajuan teknisi</h5>
                <div class="card-body">
                    @include('admin.fsm.partials.ajuan_wo', ['wo' => $wo])
                    @if (\App\Services\PengajuanWo::menunggu($wo) && punyaIzin('laporan.approve', 'work_order'))
                        @if ($wo->laporan && $wo->laporan->status === 'pending' && punyaIzin('laporan.approve'))
                            <p class="small mt-3 mb-2">Laporannya sudah masuk. Setujui dari <a href="{{ route('laporan-admin.create', ['kelompok' => $wo->laporan->jenis_kegiatan === 'mitra' ? 'mitra' : 'biasa']) }}">persetujuan laporan</a>: WO dan laporan sekaligus.</p>
                        @else
                            <form method="POST" action="{{ route('work-order.ajuan.setujui', $wo->id) }}" class="d-flex flex-wrap align-items-end gap-2 mt-3">
                                @csrf
                                <div>
                                    <label class="form-label small mb-1" for="jenis_wo">Jenis pekerjaan</label>
                                    <select class="form-select form-select-sm" name="jenis_wo" id="jenis_wo">
                                        @foreach (\App\Models\JenisPekerjaan::where('aktif', true)->orWhere('id', $wo->jenis_pekerjaan_id)->orderBy('urutan')->get() as $j)
                                            <option value="{{ $j->id }}" @selected($j->id === $wo->jenis_pekerjaan_id)>{{ $j->nama }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <button class="btn btn-sm btn-success">Setujui WO</button>
                            </form>
                            <div class="form-text">Tidak wajib: menyetujui laporannya nanti sekaligus menyetujui WO ini.</div>
                        @endif
                        <details class="mt-3" @if ($errors->has('alasan_tolak')) open @endif>
                            <summary class="text-danger small">Tolak WO ini</summary>
                            <form method="POST" action="{{ route('work-order.ajuan.tolak', $wo->id) }}" class="mt-2">
                                @csrf
                                <label class="form-label small mb-1" for="alasan_tolak">Alasan</label>
                                <textarea class="form-control form-control-sm" name="alasan_tolak" id="alasan_tolak" rows="2" minlength="5" maxlength="500" required>{{ old('alasan_tolak') }}</textarea>
                                <div class="form-text">WO dibatalkan{{ $wo->laporan ? ' dan laporan #' . $wo->laporan->id . ' ditutup permanen' : '' }}. Tidak masuk KPI, teknisi dikabari alasannya.</div>
                                <button class="btn btn-sm btn-danger mt-2">Tolak WO</button>
                            </form>
                        </details>
                    @endif
                </div>
            </div>
        @endif
        @include('admin.fsm.partials.prioritas_wo', ['wo' => $wo, 'admin' => true])
        <div class="card mb-4">
            <h5 class="card-header">Pekerjaan</h5>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-3">Keterangan</dt><dd class="col-sm-9" style="white-space: pre-line">{{ $wo->deskripsi }}</dd>
                    <dt class="col-sm-3">Lokasi</dt><dd class="col-sm-9">{{ $wo->alamatTampil() }}</dd>
                    <dt class="col-sm-3">Jadwal</dt><dd class="col-sm-9 {{ $wo->terlambat() ? 'text-danger fw-semibold' : '' }}">{{ $wo->jadwal?->format('d-m-Y H:i') ?? '-' }}{{ $wo->terlambat() ? ' (lewat jadwal)' : '' }}@if ($wo->jadwal_ulang)<span class="badge bg-label-info ms-1">dijadwal ulang {{ $wo->jadwal_ulang }}×, semula {{ $wo->jadwal_awal?->format('d-m-Y H:i') ?? 'tanpa jadwal' }}</span>@endif</dd>
                    <dt class="col-sm-3">Mulai / selesai</dt><dd class="col-sm-9">{{ $wo->mulai_at?->format('d-m-Y H:i') ?? '-' }} / {{ $wo->selesai_at?->format('d-m-Y H:i') ?? '-' }}</dd>
                    @if ($wo->catatan_teknisi)<dt class="col-sm-3">Catatan teknisi</dt><dd class="col-sm-9" style="white-space: pre-line">{{ $wo->catatan_teknisi }}</dd>@endif
                    @if ($wo->alasan_batal)<dt class="col-sm-3">Alasan batal</dt><dd class="col-sm-9 text-danger">{{ $wo->alasan_batal }}</dd>@endif
                    @if ($tutupOto = \App\Services\TutupOtomatis::infoWo($wo))
                        <dt class="col-sm-3">Tutup otomatis</dt><dd class="col-sm-9 text-warning" id="batasTutupWo">{{ $tutupOto['batas']->format('d-m-Y H:i') }} ({{ $tutupOto['batas']->diffForHumans() }}) — {{ strtolower(\App\Models\WorkOrder::TUTUP_OTOMATIS[$tutupOto['jenis']]) }}, mengurangi KPI {{ $tutupOto['jenis'] === 'baru' ? 'pembuat WO' : 'teknisi' }}.@if ($tutupOto['jenis'] === 'baru') Belum ada teknisi? Atur jadwal / jeda pengingat.@endif</dd>
                    @elseif ($wo->tutup_otomatis)
                        <dt class="col-sm-3">Tutup otomatis</dt><dd class="col-sm-9"><span class="badge bg-label-secondary">Ditutup otomatis {{ $wo->tutup_otomatis_at?->format('d-m-Y H:i') }}</span> {{ \App\Models\WorkOrder::TUTUP_OTOMATIS[$wo->tutup_otomatis] ?? '' }}</dd>
                    @endif
                    <dt class="col-sm-3">Laporan kerja</dt>
                    <dd class="col-sm-9">
                        @if ($wo->laporan)
                            <a href="{{ route('laporan-admin.show', $wo->laporan->id) }}">Laporan #{{ $wo->laporan->id }}</a> ({{ $wo->laporan->status }})
                        @elseif ($wo->status === 'selesai')
                            <span class="text-warning">Belum dibuat teknisi</span>
                        @else
                            <span class="text-muted">dibuat teknisi setelah selesai</span>
                        @endif
                    </dd>
                </dl>
            </div>
        </div>

        <div class="card mb-4">
            <h5 class="card-header">Sasaran: {{ \App\Models\WorkOrder::CAKUPAN[$wo->cakupan] ?? $wo->cakupan }}</h5>
            <div class="card-body">
                @if ($wo->cakupan === 'desa')
                    <div class="fw-semibold">Desa {{ $wo->desa }}</div>
                    @if ($wo->jumlah_pelanggan_desa)<div class="small text-muted">±{{ $wo->jumlah_pelanggan_desa }} pelanggan menurut Billing saat WO dibuat</div>@endif
                @endif
                @php $pppoe = \App\Services\PppoePelanggan::untuk($wo->pelanggan); @endphp
                @forelse ($wo->pelanggan as $p)
                    @php $s = $p->snapshot; @endphp
                    <div class="d-flex justify-content-between gap-2 py-1 {{ $loop->first ? '' : 'border-top' }}">
                        <div>
                            {{ $s['nama'] ?? '-' }}@if ($p->alias()) <span class="text-primary">({{ $p->alias() }})</span>@endif <span class="text-muted small">{{ $s['kode'] ?? '' }}</span>
                            @if ($p->manual)<span class="badge bg-label-warning">manual</span>@endif
                            @if (! empty($s['rating']['score']))<span class="badge {{ $s['rating']['score'] >= (int) config('fsm.rating_tinggi', 8) ? 'bg-warning text-dark' : 'bg-label-secondary' }}">★ {{ $s['rating']['score'] }}</span>@endif
                            <div class="small text-muted">{{ $s['alamat'] ?? '' }}{{ ! empty($s['desa']) ? ', ' . $s['desa'] : '' }}{{ ! empty($s['telepon']) ? ' · ' . $s['telepon'] : '' }}</div>
                            @if (! empty($pppoe[$p->id]))<div class="small">PPPoE: <code class="user-select-all">{{ $pppoe[$p->id] }}</code></div>@endif
                        </div>
                        @if ($p->billing_customer_id && punyaIzin('pelanggan.lihat'))
                            <a class="small text-nowrap" href="{{ route('pelanggan-billing.show', $p->billing_customer_id) }}">Billing</a>
                        @endif
                    </div>
                @empty
                    @if ($wo->cakupan !== 'desa')<span class="text-muted">Tanpa pelanggan.</span>@endif
                @endforelse
            </div>
        </div>

        @if ($wo->jadwalUlang->isNotEmpty())
            <div class="card mb-4">
                <h5 class="card-header">Jadwal ulang (pelanggan tidak di rumah) <span class="badge bg-label-info">{{ $wo->jadwalUlang->count() }}</span>
                    <small class="text-muted d-block fw-normal mt-1">Langsung berlaku; tepat jadwal KPI teknisi dihitung dari jadwal terbaru. Tolak bila bukti tidak sesuai: jadwal kembali ke sebelumnya.</small>
                </h5>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead><tr><th>Oleh</th><th>Jadwal</th><th>Alasan</th><th>Bukti</th><th>Status</th></tr></thead>
                        <tbody>
                            @foreach ($wo->jadwalUlang as $j)
                                <tr>
                                    <td class="small">{{ $j->user_nama }}<div class="text-muted">{{ $j->created_at?->format('d-m H:i') }}</div></td>
                                    <td class="small">{{ $j->jadwal_lama?->format('d-m H:i') ?? '-' }} → {{ $j->jadwal_baru?->format('d-m H:i') }}</td>
                                    <td class="small">{{ $j->alasan }}</td>
                                    <td>@if ($j->foto)<a href="{{ asset('storage/' . $j->foto) }}" target="_blank" data-foto><img src="{{ asset('storage/' . $j->foto) }}" alt="bukti" style="height: 48px; width: 64px; object-fit: cover" class="rounded"></a>@else - @endif</td>
                                    <td class="small">
                                        @if ($j->status === 'ditolak')
                                            <span class="badge bg-label-danger">ditolak</span><div class="text-muted">{{ $j->catatan_admin }}</div>
                                        @else
                                            <span class="badge bg-label-success">berlaku</span>
                                            <form method="POST" action="{{ route('work-order.jadwal-ulang.tolak', $j->id) }}" class="d-flex gap-1 mt-1">
                                                @csrf
                                                <input type="text" name="catatan" class="form-control form-control-sm" maxlength="500" required placeholder="alasan tolak">
                                                <button class="btn btn-sm btn-outline-danger" onclick="return confirm('Tolak jadwal ulang ini?')">Tolak</button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        @php
            $catatanWo = \App\Services\DisiplinWorkOrder::siap()
                ? \App\Models\WorkOrderCatatan::with('user', 'workOrder', 'referensi')->where('work_order_id', $wo->id)->orWhere(fn ($q) => $q->where('jenis', 'garansi')->where('referensi_wo_id', $wo->id))->orderBy('id')->get()
                : collect();
            $garansiDari = $wo->garansi_dari_id ? \App\Models\WorkOrder::find($wo->garansi_dari_id) : null;
        @endphp
        @if ($garansiDari)
            <div class="alert alert-warning small">
                <i class="bx bx-shield-x"></i> <strong>Keluhan berulang (masa garansi)</strong> dari <a href="{{ route('work-order.show', $garansiDari->id) }}">{{ $garansiDari->nomor }}</a>
                (selesai {{ $garansiDari->selesai_at?->format('d-m-Y H:i') }}).
                Penyebab: <strong>{{ $wo->garansi_penyebab ? (\App\Models\WorkOrderCatatan::PENYEBAB[$wo->garansi_penyebab] ?? $wo->garansi_penyebab) : 'belum diisi (diisi teknisi saat Selesai)' }}</strong>
            </div>
        @endif
        @if ($catatanWo->isNotEmpty())
            <div class="card mb-4">
                <h5 class="card-header">Catatan disiplin & garansi <small class="text-muted fw-normal">(mengurangi KPI kecuali dikecualikan · <a href="{{ route('kpi.catatan') }}">semua catatan</a>)</small></h5>
                <div class="card-body">
                    @foreach ($catatanWo as $c)
                        <div class="border rounded p-2 mb-2">
                            <div class="d-flex justify-content-between flex-wrap gap-1">
                                <span class="small"><strong>{{ $c->label() }}</strong> · {{ $c->user->name ?? '#' . $c->user_id }}
                                    @if ($c->work_order_id !== $wo->id) · di <a href="{{ route('work-order.show', $c->work_order_id) }}">{{ $c->workOrder->nomor ?? '' }}</a>@endif
                                    @if ($c->referensi_wo_id && $c->referensi_wo_id !== $wo->id) · keluhan <a href="{{ route('work-order.show', $c->referensi_wo_id) }}">{{ $c->referensi->nomor ?? '' }}</a>@endif
                                </span>
                                {!! $c->badge() !!}
                            </div>
                            <div class="small text-muted">{{ $c->keterangan }}</div>
                            @if (\App\Services\DivisiMagang::adalahAnggota($c->user_id))
                                <div class="small text-info"><i class="bx bx-info-circle"></i> Anggota divisi magang: pengecualian diputus admin magang. Kasus ini untuk evaluasi divisi magang.</div>
                            @elseif (punyaIzin('gaji', 'work_order'))
                                @include('admin.kpi.partials.catatan_putus', ['c' => $c])
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        <div class="card">
            <h5 class="card-header">Riwayat</h5>
            <div class="card-body">
                <ul class="list-unstyled mb-0">
                    @foreach ($wo->log as $l)
                        <li class="mb-3 d-flex gap-2">
                            <i class="bx bx-radio-circle-marked text-primary mt-1"></i>
                            <div>
                                <div><strong>{{ \App\Services\ProgresWorkOrder::label($l->aksi) }}</strong>
                                    @if ($l->ke_status && $l->ke_status !== $l->dari_status) → {{ \App\Models\WorkOrder::STATUS[$l->ke_status] ?? $l->ke_status }}@endif
                                </div>
                                <div class="small text-muted">{{ $l->user_nama ?? '#' . $l->user_id }} · {{ $l->created_at?->format('d-m-Y H:i') }}</div>
                                @if ($l->catatan)<div class="small" style="white-space: pre-line">{{ $l->catatan }}</div>@endif
                                @include('layouts.partials.foto_log', ['log' => $l])
                                @if ($l->lat !== null)<div class="small"><a href="https://www.google.com/maps/search/?api=1&query={{ urlencode($l->lat . ',' . $l->lng) }}" target="_blank" rel="noopener"><i class="bx bx-current-location"></i> lokasi teknisi</a>@if ($l->jarak_m !== null) · <span class="{{ $l->jarak_m > (int) \App\Services\Kpi\PengaturanKpi::get('kpi_gps_radius_m') && (int) \App\Services\Kpi\PengaturanKpi::get('kpi_gps_radius_m') > 0 ? 'text-danger fw-semibold' : 'text-muted' }}">±{{ \App\Services\DisiplinWorkOrder::teksJarak((int) $l->jarak_m) }} dari titik pekerjaan</span>@endif @if ($l->akurasi_m)<span class="text-muted">(akurasi ±{{ $l->akurasi_m }} m)</span>@endif</div>
                                @elseif (in_array($l->aksi, ['mulai', 'selesai'], true) && $l->created_at && \App\Services\DisiplinWorkOrder::siap() && $l->created_at->gte(\App\Services\DisiplinWorkOrder::berlakuSejak()))<div class="small text-danger"><i class="bx bx-error"></i> tanpa lokasi GPS</div>@endif
                            </div>
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        @php
            $P = \App\Services\PengingatWorkOrder::class;
            $menungguAmbil = $wo->status === 'baru' && $wo->penugasan->isEmpty();
        @endphp
        @if ($menungguAmbil && $P::batasMenit() > 0)
            {{-- Pengingat "WO belum diambil" ke semua pemegang izin Work Order; admin bisa menjeda dengan alasan --}}
            @php
                $menunggu = $P::menitMenunggu($wo);
                $dijeda = $P::dijeda($wo);
                $ingatPada = $P::mulaiHitung($wo)->addMinutes($P::batasMenit());
            @endphp
            <div class="card mb-4 border {{ $dijeda ? 'border-secondary' : ($menunggu >= $P::batasMenit() ? 'border-warning' : '') }}" data-pengingat-wo>
                <h5 class="card-header d-flex justify-content-between align-items-center">
                    Pengingat belum diambil
                    @if ($dijeda)<span class="badge bg-label-secondary">dijeda</span>
                    @elseif ($menunggu >= $P::batasMenit())<span class="badge bg-label-warning">terlambat</span>@endif
                </h5>
                <div class="card-body">
                    <p class="mb-2">Menunggu teknisi <strong>{{ $P::durasi($menunggu) }}</strong>.
                        @if ($dijeda)
                            Pengingat dijeda sampai <strong>{{ $wo->pengingat_jeda_sampai->format('d-m-Y H:i') }}</strong>
                            oleh {{ $nama[$wo->pengingat_jeda_oleh] ?? ('#' . $wo->pengingat_jeda_oleh) }}.
                            <span class="d-block small text-muted">Alasan: {{ $wo->pengingat_jeda_alasan }}</span>
                        @elseif ($wo->pengingat_at)
                            Pengingat terakhir {{ $wo->pengingat_at->format('d-m H:i') }}.
                        @else
                            Pengingat ke pemegang izin Work Order {{ $ingatPada->isPast() ? 'dikirim pada cek berikutnya' : 'pada ' . $ingatPada->format('d-m H:i') }}
                            (jam {{ \App\Services\Kpi\PengaturanKpi::get('kpi_wo_ingat_mulai') }}–{{ \App\Services\Kpi\PengaturanKpi::get('kpi_wo_ingat_selesai') }}).
                        @endif
                    </p>
                    @if ($dijeda)
                        <form method="POST" action="{{ route('work-order.lanjutkan-pengingat', $wo->id) }}">
                            @csrf
                            <button class="btn btn-sm btn-outline-secondary"><i class="bx bx-play me-1"></i> Hentikan jeda</button>
                        </form>
                    @else
                        <details @if ($errors->has('lama') || $errors->has('alasan')) open @endif>
                            <summary class="small text-primary" style="cursor: pointer">Jeda pengingat</summary>
                            <form method="POST" action="{{ route('work-order.jeda-pengingat', $wo->id) }}" class="mt-2">
                                @csrf
                                <label class="form-label small mb-1" for="jedaLama">Lama jeda</label>
                                <div class="input-group input-group-sm mb-2">
                                    <input type="number" min="1" max="1440" class="form-control @error('lama') is-invalid @enderror" id="jedaLama" name="lama" value="{{ old('lama', 1) }}" required>
                                    <select class="form-select" name="satuan" style="max-width: 110px" aria-label="Satuan lama jeda">
                                        <option value="menit" @selected(old('satuan') === 'menit')>menit</option>
                                        <option value="jam" @selected(old('satuan', 'jam') === 'jam')>jam</option>
                                    </select>
                                    @error('lama')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </div>
                                <label class="form-label small mb-1" for="jedaAlasan">Alasan</label>
                                <input type="text" class="form-control form-control-sm mb-2 @error('alasan') is-invalid @enderror" id="jedaAlasan" name="alasan" maxlength="255" value="{{ old('alasan') }}"
                                       placeholder="mis. menunggu konfirmasi pelanggan" required>
                                @error('alasan')<div class="invalid-feedback mb-2">{{ $message }}</div>@enderror
                                <button class="btn btn-sm btn-outline-warning"><i class="bx bx-pause me-1"></i> Jeda pengingat</button>
                                <div class="form-text">Paling lama 72 jam. Tercatat di riwayat WO.</div>
                            </form>
                        </details>
                    @endif
                </div>
            </div>
        @endif
        <div class="card mb-4">
            <h5 class="card-header">Teknisi</h5>
            <div class="card-body">
                @php
                    $lihatPorsi = punyaIzin('gaji') && $wo->status !== 'dibatalkan';
                    try { $porsi = $lihatPorsi ? \App\Services\Kpi\HitungKpi::porsi($wo->penugasan) : []; } catch (\Throwable $e) { $porsi = []; }
                @endphp
                @forelse ($wo->penugasan as $t)
                    <div class="{{ $porsi ? 'mb-2' : '' }}">{{ $nama[$t->user_id] ?? '#' . $t->user_id }}
                        @if ($t->utama)<span class="badge bg-label-warning">utama</span>@endif
                        <span class="small text-muted">{{ $t->ditugaskan_oleh == $t->user_id ? 'ambil sendiri' : 'ditugaskan admin' }}</span>
                        @isset($porsi[$t->user_id])
                            @php $ps = $porsi[$t->user_id]; @endphp
                            <details class="small">
                                <summary class="text-muted" style="cursor: pointer">Porsi KPI {{ $ps['persen'] }}% {{ $ps['otomatis'] ? '(otomatis)' : '(diubah admin)' }}</summary>
                                @unless ($ps['otomatis'])<div class="text-muted">Alasan: {{ $ps['alasan'] }} · otomatis {{ $ps['bawaan'] }}%</div>@endunless
                                <form method="POST" action="{{ route('kpi.porsi', $t->id) }}" class="mt-1">
                                    @csrf
                                    <div class="input-group input-group-sm mb-1">
                                        <input type="number" step="0.01" min="0" max="100" class="form-control" name="porsi" value="{{ $ps['otomatis'] ? '' : $ps['persen'] }}" placeholder="otomatis {{ $ps['bawaan'] }}">
                                        <span class="input-group-text">%</span>
                                    </div>
                                    <input type="text" class="form-control form-control-sm mb-1" name="porsi_alasan" maxlength="500" value="{{ $ps['alasan'] }}" placeholder="alasan (wajib bila diubah, dikirim ke teknisi)">
                                    <button class="btn btn-sm btn-outline-warning">Simpan porsi</button>
                                </form>
                            </details>
                        @endisset
                    </div>
                @empty
                    <div class="text-muted">Belum ada teknisi yang mengambil. Work order sudah diumumkan ke semua teknisi.</div>
                @endforelse

                @if ($mintaBantuan ?? null)
                    <div class="alert alert-danger small py-2 mt-3 mb-0"><i class="bx bx-error-alt"></i> <strong>{{ $mintaBantuan->user_nama }} minta tim tambahan</strong> ({{ $mintaBantuan->created_at?->format('d-m H:i') }})
                        <div style="white-space: pre-line">{{ $mintaBantuan->catatan }}</div></div>
                @endif
                @if (in_array($wo->status, \App\Services\AlurWorkOrder::BERJALAN, true) && $wo->penugasan->isNotEmpty())
                    <details class="border-top mt-3 pt-2" @if ($mintaBantuan ?? null) open @endif>
                        <summary class="small text-primary" style="cursor: pointer">Tambah tim (perintah gabung)</summary>
                        <form method="POST" action="{{ route('work-order.tambah-tim', $wo->id) }}" class="mt-2">
                            @csrf
                            <div class="small text-muted mb-1">Teknisi yang diperintahkan bergabung (tim yang ada tetap)</div>
                            <div class="border rounded p-2 mb-2" style="max-height: 160px; overflow-y: auto">
                                @forelse (collect($teknisi)->reject(fn ($t) => in_array($t['id'], $dipilih)) as $t)
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="tambahan[]" value="{{ $t['id'] }}" id="tt{{ $t['id'] }}">
                                        <label class="form-check-label" for="tt{{ $t['id'] }}">{{ $t['nama'] }} <span class="small text-muted">({{ $t['peran'] }})</span></label>
                                    </div>
                                @empty
                                    <div class="small text-muted">Semua teknisi sudah ada di tim.</div>
                                @endforelse
                            </div>
                            <input type="text" class="form-control mb-2" name="catatan" maxlength="255" placeholder="pesan untuk teknisi (opsional), mis. bawa tangga">
                            <button class="btn btn-outline-primary w-100"><i class="bx bx-user-plus me-1"></i> Perintahkan gabung & kabari via Telegram</button>
                        </form>
                    </details>
                @endif

                @includeWhen($wo->penugasan->isNotEmpty() && $wo->status !== 'dibatalkan', 'admin.fsm.partials.ganti_teknisi')
                @if ($bisaTugaskan)
                    <details class="border-top mt-3 pt-2">
                        <summary class="small text-primary" style="cursor: pointer">Tugaskan langsung (jika tidak ada yang mengambil)</summary>
                        <form method="POST" action="{{ route('work-order.tugaskan', $wo->id) }}" class="mt-2">
                            @csrf
                            <select class="form-select mb-2" name="teknisi_utama" required>
                                <option value="">Pilih teknisi utama</option>
                                @foreach ($teknisi as $t)
                                    <option value="{{ $t['id'] }}" {{ $utama == $t['id'] ? 'selected' : '' }}>{{ $t['nama'] }} ({{ $t['peran'] }})</option>
                                @endforeach
                            </select>
                            <div class="small text-muted mb-1">Pendamping</div>
                            <div class="border rounded p-2 mb-2" style="max-height: 140px; overflow-y: auto">
                                @foreach ($teknisi as $t)
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="pendamping[]" value="{{ $t['id'] }}" id="pd{{ $t['id'] }}" {{ in_array($t['id'], $dipilih) && $t['id'] != $utama ? 'checked' : '' }}>
                                        <label class="form-check-label" for="pd{{ $t['id'] }}">{{ $t['nama'] }}</label>
                                    </div>
                                @endforeach
                            </div>
                            <input type="text" class="form-control mb-2" name="catatan" maxlength="255" placeholder="catatan (opsional)">
                            <button class="btn btn-outline-primary w-100"><i class="bx bx-send me-1"></i> Tugaskan & kabari via Telegram</button>
                        </form>
                    </details>
                @endif
            </div>
        </div>

        <div class="card">
            <h5 class="card-header">Tiket pelanggan <span class="badge bg-label-primary">{{ $wo->tiket->count() }}</span></h5>
            <div class="card-body">
                @forelse ($wo->tiket as $t)
                    <div class="d-flex justify-content-between gap-2 small py-1">
                        <span>@if (punyaIzin('tiket'))<a href="{{ route('tiket.show', $t->id) }}">{{ $t->nomor }}</a>@else{{ $t->nomor }}@endif · {{ $t->namaPelanggan() }}</span>
                        {!! $t->badgeStatus() !!}
                    </div>
                @empty
                    <div class="text-muted small">Tidak ada tiket yang ditautkan.</div>
                @endforelse

                @if ($berjalan && $tiketTerbuka->isNotEmpty())
                    <details class="border-top mt-3 pt-2">
                        <summary class="small text-primary" style="cursor: pointer">Tautkan tiket terbuka ({{ $tiketTerbuka->count() }})</summary>
                        <form method="POST" action="{{ route('work-order.tautkan-tiket', $wo->id) }}" class="mt-2">
                            @csrf
                            <div class="border rounded mb-2" style="max-height: 220px; overflow-y: auto">
                                @foreach ($tiketTerbuka as $t)
                                    <label class="d-flex gap-2 p-2 border-bottom small">
                                        <input class="form-check-input mt-1" type="checkbox" name="tiket_ids[]" value="{{ $t->id }}" {{ $wo->cakupan === 'desa' && $t->desa && mb_strtolower($t->desa) === mb_strtolower($wo->desa) ? 'checked' : '' }}>
                                        <span><strong>{{ $t->nomor }}</strong> · {{ $t->namaPelanggan() }} <span class="text-muted">{{ $t->desa }}</span>
                                            <span class="d-block text-muted">{{ \Illuminate\Support\Str::limit($t->keluhan, 70) }}</span></span>
                                    </label>
                                @endforeach
                            </div>
                            <button class="btn btn-sm btn-outline-primary w-100">Tautkan ke {{ $wo->nomor }}</button>
                        </form>
                    </details>
                @endif
            </div>
        </div>
    </div>
</div>

@if ($berjalan)
<div class="modal fade" id="ubahWo" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" action="{{ route('work-order.update', $wo->id) }}" class="modal-content">
            @csrf
            @method('PUT')
            <div class="modal-header"><h5 class="modal-title">Ubah {{ $wo->nomor }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button></div>
            <div class="modal-body">
                <div class="row g-2 mb-2">
                    <div class="col-6">
                        <label class="form-label">Prioritas</label>
                        <select class="form-select" name="prioritas">
                            @foreach (\App\Models\WorkOrder::PRIORITAS as $k => $v)
                                <option value="{{ $k }}" {{ $wo->prioritas === $k ? 'selected' : '' }}>{{ $v }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-6">
                        <label class="form-label">Jadwal</label>
                        <input type="datetime-local" class="form-control" name="jadwal" value="{{ $wo->jadwal?->format('Y-m-d\TH:i') }}">
                    </div>
                </div>
                <label class="form-label">Keterangan</label>
                <textarea class="form-control mb-2" name="deskripsi" rows="3" maxlength="2000" required>{{ $wo->deskripsi }}</textarea>
                <label class="form-label">Lokasi / alamat</label>
                <div class="mb-2">@include('partials.lokasi_wo', ['nilai' => $wo->alamat, 'idLokasi' => 'alamatWo'])</div>
                <label class="form-label">Titik lokasi (koordinat)</label>
                <input type="text" class="form-control" name="titik" maxlength="500" value="{{ $wo->lat !== null ? $wo->lat . ', ' . $wo->lng : '' }}" placeholder="-7.12345, 112.12345 atau tautan Google Maps">
                <div class="form-text">Isi bila lokasi bukan rumah pelanggan (mis. tiang / ODP / tarik kabel). Dipakai memeriksa lokasi GPS teknisi saat Mulai & Selesai.</div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button><button class="btn btn-primary">Simpan</button></div>
        </form>
    </div>
</div>
<div class="modal fade" id="batalWo" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" action="{{ route('work-order.batalkan', $wo->id) }}" class="modal-content">
            @csrf
            <div class="modal-header"><h5 class="modal-title">Batalkan {{ $wo->nomor }}?</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button></div>
            <div class="modal-body">
                <label class="form-label">Alasan</label>
                <input type="text" class="form-control" name="alasan" maxlength="255" required>
                <div class="small text-muted mt-2">Work order tidak dihapus, hanya ditandai dibatalkan. Tiket yang ditautkan kembali terbuka.</div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Tutup</button><button class="btn btn-danger">Batalkan work order</button></div>
        </form>
    </div>
</div>
@php
    $alamatBawaan = $wo->alamatBawaan();
    $aturanLokasi = $alamatBawaan ? ['teks' => $alamatBawaan, 'ket' => $wo->cakupan === 'desa' ? 'Sesuai desa terdampak' : 'Sesuai alamat pelanggan'] : ['petunjuk' => 'Opsional. Isi bila pekerjaan punya lokasi tertentu.'];
@endphp
<script src="{{ asset('js/pilih-fsm.js') }}?v={{ filemtime(public_path('js/pilih-fsm.js')) }}"></script>
<script>LokasiOtomatis(document.querySelector('#ubahWo [data-lokasi]')).atur(@json($aturanLokasi));</script>
@endif
@include('admin.fsm.partials.modal_selesai_wo')
@endsection
