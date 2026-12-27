@extends('layouts.app_sneat')

@section('content')
@php
    $aksi = $ikut ? collect(\App\Services\AlurWorkOrder::AKSI_TEKNISI)->filter(fn ($a) => in_array($wo->status, $a[0], true))->keys() : collect();
@endphp
@php
    $komentarWo = \App\Services\KomentarWorkOrder::adaTabel() && \App\Services\KomentarWorkOrder::bolehAkses($wo);
    $belumKomentarWo = $komentarWo ? \App\Services\KomentarWorkOrder::belumDibaca($wo->id) : 0;
@endphp
<div class="d-flex justify-content-between align-items-center mb-3 gap-2">
    <h4 class="fw-bold mb-0">{{ $wo->nomor }}</h4>
    <div class="d-flex align-items-center gap-2">
        @if ($komentarWo)
            <button type="button" class="btn btn-outline-primary btn-sm position-relative" data-chat-wo="{{ $wo->id }}" title="Komentar work order">
                <i class="bx bx-message-rounded-dots me-1"></i> Komentar
                @if ($belumKomentarWo)<span class="notif-chat badge rounded-pill bg-danger ms-1">{{ $belumKomentarWo }}</span>@endif
            </button>
        @endif
        {!! $wo->badgeStatus() !!}
    </div>
</div>

<div class="card mb-3">
    <div class="card-body">
        <div class="fw-semibold">{{ $wo->jenis->nama ?? '-' }}
            @if (in_array($wo->prioritas, ['tinggi', 'darurat'], true))
                <span class="badge {{ $wo->prioritas === 'darurat' ? 'bg-danger' : 'bg-label-danger' }}">{{ \App\Models\WorkOrder::PRIORITAS[$wo->prioritas] }}</span>
            @endif
        </div>
        <div class="small {{ $wo->terlambat() ? 'text-danger fw-semibold' : 'text-muted' }}"><i class="bx bx-time-five"></i> {{ $wo->jadwal?->format('d-m-Y H:i') ?? 'tanpa jadwal' }}</div>
        <div class="small"><i class="bx bx-map-pin"></i> {{ $wo->alamatTampil() }}</div>
        <div class="mt-2" style="white-space: pre-line">{{ $wo->deskripsi }}</div>
        <div class="small text-muted mt-2">Tim: {{ $wo->penugasan->isEmpty() ? 'belum ada' : $wo->penugasan->map(fn ($t) => ($nama[$t->user_id] ?? '#' . $t->user_id) . ($t->utama ? ' (utama)' : ''))->implode(', ') }}</div>

        @if ($mintaBantuan ?? null)
            <div class="alert alert-danger small py-2 mt-3 mb-0"><i class="bx bx-error-alt"></i> <strong>{{ $mintaBantuan->user_nama }} minta tim tambahan</strong> ({{ $mintaBantuan->created_at?->format('d-m H:i') }})
                <div style="white-space: pre-line">{{ $mintaBantuan->catatan }}</div></div>
        @endif
        @if (! $ikut)
            <div class="mt-3">
                @if ($wo->status === 'baru' && $wo->penugasan->isEmpty())
                    <form method="POST" action="{{ route('tugas.ambil', $wo->id) }}">
                        @csrf
                        <button class="btn btn-primary w-100"><i class="bx bx-hand me-1"></i> Ambil pekerjaan ini</button>
                    </form>
                @elseif (in_array($wo->status, ['ditugaskan', 'dikerjakan', 'tertunda'], true))
                    <form method="POST" action="{{ route('tugas.gabung', $wo->id) }}">
                        @csrf
                        <button class="btn btn-outline-primary w-100"><i class="bx bx-group me-1"></i> Gabung membantu</button>
                    </form>
                @endif
            </div>
        @endif
    </div>
</div>

@include('admin.fsm.partials.prioritas_wo', ['wo' => $wo, 'admin' => false])

<div class="card mb-3">
    <h6 class="card-header">
        @if ($wo->cakupan === 'desa')
            Gangguan desa {{ $wo->desa }} @if ($wo->jumlah_pelanggan_desa)<span class="text-muted small">(±{{ $wo->jumlah_pelanggan_desa }} pelanggan)</span>@endif
        @else
            Pelanggan ({{ $wo->pelanggan->count() }})
        @endif
    </h6>
    @php $pppoe = \App\Services\PppoePelanggan::untuk($wo->pelanggan); @endphp
    <ul class="list-group list-group-flush">
        @forelse ($wo->pelanggan as $p)
            @php
                $s = $p->snapshot;
                $telepon = preg_replace('/\D/', '', (string) ($s['telepon'] ?? ''));
                $wa = $telepon ? preg_replace('/^0/', '62', $telepon) : null;
            @endphp
            <li class="list-group-item">
                <div class="fw-semibold">{{ $s['nama'] ?? '-' }}@if ($p->alias()) <span class="text-primary">({{ $p->alias() }})</span>@endif <span class="small text-muted">{{ $s['kode'] ?? '' }}</span>
                    @if (! empty($s['rating']['score']))<span class="badge {{ $s['rating']['score'] >= (int) config('fsm.rating_tinggi', 8) ? 'bg-warning text-dark' : 'bg-label-secondary' }}">★ {{ $s['rating']['score'] }}</span>@endif</div>
                <div class="small">{{ $s['alamat'] ?? '' }}{{ ! empty($s['desa']) ? ', ' . $s['desa'] : '' }}</div>
                @if (! empty($s['layanan']['paket']))<div class="small text-muted">Paket {{ $s['layanan']['paket'] }}</div>@endif
                @if (! empty($pppoe[$p->id]))<div class="small">PPPoE: <code class="user-select-all">{{ $pppoe[$p->id] }}</code></div>@endif
                <div class="d-flex flex-wrap gap-2 mt-1">
                    @if ($telepon)
                        <a href="tel:{{ $telepon }}" class="btn btn-sm btn-outline-primary"><i class="bx bx-phone"></i></a>
                        <a href="https://wa.me/{{ $wa }}" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-success"><i class="bx bxl-whatsapp"></i></a>
                    @endif
                    @if (! empty($s['latitude']) && ! empty($s['longitude']))
                        <a href="https://www.google.com/maps/search/?api=1&query={{ urlencode($s['latitude'] . ',' . $s['longitude']) }}" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-secondary"><i class="bx bx-map"></i></a>
                    @endif
                </div>
            </li>
        @empty
            <li class="list-group-item small text-muted">{{ $wo->cakupan === 'desa' ? 'Semua pelanggan di desa ini dianggap terdampak.' : 'Tanpa pelanggan.' }}</li>
        @endforelse
    </ul>
</div>

@php
    $catatan = $catatan ?? collect();
    $perluPenyebab = $ikut && ($garansiDari ?? null) && $wo->status === 'dikerjakan' && $catatan->where('jenis', 'garansi')->where('referensi_wo_id', $wo->id)->isNotEmpty();
@endphp
@if ($garansiDari ?? null)
    <div class="alert alert-warning small mb-3">
        <i class="bx bx-shield-x"></i> <strong>Keluhan berulang (masa garansi).</strong>
        Pelanggan ini dikerjakan di {{ $garansiDari->nomor }} ({{ $garansiDari->jenis->nama ?? '-' }}), selesai {{ $garansiDari->selesai_at?->format('d-m-Y H:i') }}
        oleh {{ $garansiDari->penugasan->map(fn ($t) => $t->user->name ?? '#' . $t->user_id)->implode(', ') }}.
        @if ($garansiDari->catatan_teknisi)<div class="text-muted">Catatan lalu: {{ \Illuminate\Support\Str::limit($garansiDari->catatan_teknisi, 160) }}</div>@endif
        <div class="mt-1">Saat <strong>Selesai</strong>, pilih penyebab kendala. Bila bukan kelalaian (mis. petir, pohon tumbang), tulis alasan jelas dan lampirkan foto bukti; admin yang memutuskan.</div>
        @if ($wo->garansi_penyebab)<div class="mt-1">Penyebab tercatat: <strong>{{ \App\Models\WorkOrderCatatan::PENYEBAB[$wo->garansi_penyebab] ?? $wo->garansi_penyebab }}</strong></div>@endif
    </div>
@endif

@if ($catatan->isNotEmpty())
    <div class="card mb-3 border border-danger">
        <div class="card-body">
            <h6 class="mb-2"><i class="bx bx-error"></i> Catatan KPI di work order ini</h6>
            @foreach ($catatan as $c)
                <div class="border rounded p-2 mb-2">
                    <div class="d-flex justify-content-between flex-wrap gap-1">
                        <strong class="small">{{ $c->label() }}{{ (int) $c->user_id !== (int) session('user_id') ? ' · ' . ($c->user->name ?? '') : '' }}</strong>
                        {!! $c->badge() !!}
                    </div>
                    <div class="small text-muted">{{ $c->keterangan }}</div>
                    @if ($c->alasan)<div class="small">Alasan: {{ $c->alasan }} @if ($c->bukti)<a href="{{ asset('storage/' . $c->bukti) }}" target="_blank">foto bukti</a>@endif</div>@endif
                    @if ($c->catatan_admin)<div class="small">Admin: {{ $c->catatan_admin }}</div>@endif
                    @if ($c->status === 'aktif')
                        <details class="mt-1">
                            <summary class="small text-primary">Ajukan pengecualian</summary>
                            <form method="POST" action="{{ route('tugas.catatan.ajukan', $c->id) }}" enctype="multipart/form-data" class="mt-2">
                                @csrf
                                @if ($c->jenis === 'garansi')
                                    <select name="penyebab" class="form-select form-select-sm mb-2" required>
                                        @foreach (\App\Models\WorkOrderCatatan::PENYEBAB as $k => $l)@if ($k !== 'kelalaian')<option value="{{ $k }}">{{ $l }}</option>@endif @endforeach
                                    </select>
                                @endif
                                <textarea name="alasan" class="form-control form-control-sm mb-2" rows="2" minlength="10" maxlength="1000" required placeholder="Alasan jelas, mis. tidak ada sinyal di lokasi, status diperbarui setelah dapat sinyal"></textarea>
                                <label class="form-label small mb-1">Foto bukti {{ $c->jenis === 'garansi' ? '(wajib)' : '(opsional)' }}</label>
                                <input type="file" name="bukti" class="form-control form-control-sm mb-2 foto-tunggal" accept="image/*" capture="environment" @required($c->jenis === 'garansi')>
                                <button class="btn btn-sm btn-outline-primary w-100">Kirim pengajuan</button>
                            </form>
                        </details>
                    @endif
                </div>
            @endforeach
        </div>
    </div>
@endif

@if ($aksi->isNotEmpty())
    <div class="card mb-3">
        <div class="card-body">
            <form method="POST" action="{{ route('tugas.aksi', $wo->id) }}" enctype="multipart/form-data" id="formAksi">
                @csrf
                <input type="hidden" name="lat"><input type="hidden" name="lng"><input type="hidden" name="akurasi"><input type="hidden" name="aksi" id="aksiDipilih">
                @if ($perluPenyebab)
                    <div class="border border-warning rounded p-2 mb-3">
                        <label class="form-label small mb-1" for="garansi_penyebab">Penyebab kendala berulang <span class="text-danger">(wajib saat Selesai)</span></label>
                        <select class="form-select form-select-sm mb-2" id="garansi_penyebab" name="garansi_penyebab">
                            <option value="">— pilih —</option>
                            @foreach (\App\Models\WorkOrderCatatan::PENYEBAB as $k => $l)<option value="{{ $k }}" @selected(old('garansi_penyebab') === $k)>{{ $l }}</option>@endforeach
                        </select>
                        <textarea class="form-control form-control-sm mb-2" name="garansi_alasan" rows="2" maxlength="1000" placeholder="Alasan jelas (wajib bila bukan kelalaian), mis. kabel putus tertimpa dahan saat hujan angin">{{ old('garansi_alasan') }}</textarea>
                        <label class="form-label small mb-1">Foto bukti (wajib bila bukan kelalaian)</label>
                        <input type="file" class="form-control form-control-sm foto-tunggal" name="garansi_bukti" accept="image/*" capture="environment">
                    </div>
                @endif                <label class="form-label" for="catatan">Catatan <span class="text-muted small">(wajib untuk Tunda & Selesai)</span></label>
                <textarea class="form-control mb-2" id="catatan" name="catatan" rows="3" maxlength="2000" placeholder="mis. Kabel disambung ulang, 12 pelanggan normal kembali">{{ old('catatan') }}</textarea>
                {{-- foto dari kamera (opsional), ikut tercatat di riwayat; dikompres di HP & server --}}
                <div class="mb-3">
                    <label class="btn btn-sm btn-outline-secondary mb-0" for="fotoAksi"><i class="bx bx-camera me-1"></i> Ambil foto</label>
                    <input type="file" class="d-none" id="fotoAksi" name="foto[]" accept="image/*" capture="environment" multiple>
                    <span class="small text-muted ms-1">opsional, maks {{ \App\Models\WorkOrderLog::FOTO_MAKS }} foto (mis. kondisi sebelum / sesudah)</span>
                    <div class="foto-pratinjau-list mt-2" id="fotoAksiPratinjau"></div>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    @foreach ($aksi as $a)
                        <button type="button" data-aksi="{{ $a }}" class="btn btn-aksi {{ $a === 'selesai' ? 'btn-success' : ($a === 'tunda' ? 'btn-outline-warning' : 'btn-primary') }}">
                            {{ \App\Services\AlurWorkOrder::LABEL_AKSI[$a] }}
                        </button>
                    @endforeach
                </div>
                <div class="small text-muted mt-2" id="infoLokasi"><i class="bx bx-current-location"></i> Tombol Mulai & Selesai mencatat lokasi GPS Anda. Tekan saat berada di lokasi pekerjaan.</div>
            </form>
        </div>
    </div>
@endif

@if ($ikut && in_array($wo->status, \App\Services\AlurWorkOrder::BERJALAN, true))
    <div class="card mb-3">
        <div class="card-body">
            <h6 class="mb-1"><i class="bx bx-group"></i> Butuh tim tambahan?</h6>
            <p class="small text-muted mb-2">Kendala di lapangan dan perlu bantuan? Kirim permintaan: teknisi yang dipilih (atau semua teknisi bila tidak dipilih) dan admin dikabari via Telegram. Teknisi yang bisa akan bergabung lewat tombol Gabung; admin juga bisa langsung menambahkan.</p>
            <form method="POST" action="{{ route('tugas.minta-bantuan', $wo->id) }}">
                @csrf
                <textarea class="form-control form-control-sm mb-2" name="kendala" rows="2" minlength="5" maxlength="500" required placeholder="Kendala, mis. kabel feeder putus 300 m, perlu 2 orang lagi untuk tarik kabel">{{ old('kendala') }}</textarea>
                @if (($calonBantuan ?? collect())->isNotEmpty())
                    <details class="mb-2">
                        <summary class="small text-primary" style="cursor: pointer">Pilih teknisi tertentu (opsional)</summary>
                        <div class="border rounded p-2 mt-1" style="max-height: 160px; overflow-y: auto">
                            @foreach ($calonBantuan as $id => $n)
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="diminta[]" value="{{ $id }}" id="mb{{ $id }}" @checked(in_array($id, (array) old('diminta', [])))>
                                    <label class="form-check-label small" for="mb{{ $id }}">{{ $n }}</label>
                                </div>
                            @endforeach
                        </div>
                    </details>
                @endif
                <button class="btn btn-outline-danger btn-sm" onclick="return confirm('Kirim permintaan bantuan?')"><i class="bx bx-error-alt me-1"></i> Minta bantuan</button>
            </form>
        </div>
    </div>
@endif

@if ($ikut && in_array($wo->status, ['ditugaskan', 'dikerjakan', 'tertunda'], true))
    @php
        $maksJu = (int) \App\Services\Kpi\PengaturanKpi::get('kpi_maks_jadwal_ulang');
        $sisaJu = max(0, $maksJu - $wo->jadwalUlang->count());
    @endphp
    <div class="card mb-3">
        <div class="card-body">
            <h6 class="mb-1"><i class="bx bx-calendar-x"></i> Pelanggan tidak di rumah?</h6>
            <p class="small text-muted mb-2">Jadwalkan ulang dengan foto bukti (mis. depan rumah). Tidak mengurangi KPI: tepat jadwal dihitung dari jadwal baru.
                Admin dikabari dan bisa menolak bila tidak sesuai. Sisa {{ $sisaJu }} dari {{ $maksJu }} kali untuk WO ini.</p>
            @if ($sisaJu > 0)
                <form method="POST" action="{{ route('tugas.jadwal-ulang', $wo->id) }}" enctype="multipart/form-data" class="row g-2">
                    @csrf
                    <div class="col-md-4">
                        <label class="form-label small mb-1">Jadwal baru</label>
                        <input type="datetime-local" class="form-control form-control-sm" name="jadwal_baru" value="{{ old('jadwal_baru') }}" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small mb-1">Foto bukti (wajib)</label>
                        <input type="file" class="form-control form-control-sm foto-tunggal" name="foto" accept="image/*" capture="environment" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small mb-1">Alasan</label>
                        <input type="text" class="form-control form-control-sm" name="alasan" maxlength="500" value="{{ old('alasan') }}" required placeholder="mis. rumah kosong, ditelepon tidak aktif">
                    </div>
                    <div class="col-12"><button class="btn btn-outline-warning btn-sm" onclick="return confirm('Jadwalkan ulang WO ini?')">Jadwalkan ulang</button></div>
                </form>
            @else
                <div class="small text-danger">Batas jadwal ulang tercapai. Hubungi admin untuk mengubah jadwal.</div>
            @endif
        </div>
    </div>
@endif

@if ($ikut && $wo->status === 'selesai')
    <div class="card mb-3">
        <div class="card-body">
            @if ($wo->laporan && in_array($wo->laporan->status, ['draft', 'reject'], true))
                {{-- C4: draf dibuat otomatis saat WO selesai; teknisi memeriksa lalu mengirim --}}
                <p class="mb-2">
                    Draf laporan kerja <strong>#{{ $wo->laporan->id }}</strong> sudah dibuat dari work order ini
                    <span class="badge bg-label-{{ \App\Models\LaporanKerja::warnaStatus($wo->laporan->status) }}">{{ $wo->laporan->status }}</span>.
                    Periksa jam & keterangan, lengkapi barang, kendaraan, dan foto, lalu kirim.
                </p>
                @if (\App\Services\LaporanDariWorkOrder::perluPeriksaJam($wo))
                    <div class="alert alert-warning small py-2"><i class="bx bx-time-five me-1"></i> Pekerjaan ini sempat ditunda. Jam laporan memakai sesi kerja terakhir; sesi sebelumnya ditulis di keterangan. <strong>Periksa jam.</strong></div>
                @endif
                @if ((string) $wo->laporan->user_id === (string) session('user_id'))
                    <a href="{{ route('laporan.edit', $wo->laporan->id) }}" class="btn btn-primary"><i class="bx bx-edit me-1"></i> Periksa & kirim laporan</a>
                @else
                    <a href="{{ route('laporan-jam-saya.edit', $wo->laporan->id) }}" class="btn btn-primary"><i class="bx bx-time-five me-1"></i> Jam & barang saya</a>
                    <div class="form-text">Laporan dilengkapi dan dikirim oleh {{ \App\Services\KehadiranLaporan::nama($wo->laporan->user_id) }}.</div>
                @endif
            @elseif ($wo->laporan)
                Laporan kerja sudah dibuat: <a href="{{ route('laporan.index') }}">#{{ $wo->laporan->id }}</a> ({{ $wo->laporan->status }})
            @else
                <p class="mb-2">Pekerjaan selesai. Buat laporan kerja agar masuk approval admin (data dari work order sudah terisi).</p>
                <a href="{{ route('laporan.create', ['wo' => $wo->id]) }}" class="btn btn-primary"><i class="bx bx-file me-1"></i> Buat laporan kerja</a>
            @endif
        </div>
    </div>
@endif

<div class="card">
    <h6 class="card-header">Riwayat</h6>
    <ul class="list-group list-group-flush small">
        @foreach ($wo->log as $l)
            <li class="list-group-item">
                <strong>{{ ucfirst(str_replace('_', ' ', $l->aksi)) }}</strong> · {{ $l->user_nama }} · {{ $l->created_at?->format('d-m H:i') }}
                @if ($l->catatan)<div class="text-muted" style="white-space: pre-line">{{ $l->catatan }}</div>@endif
                @include('layouts.partials.foto_log', ['log' => $l])
            </li>
        @endforeach
    </ul>
</div>
@endsection

@section('js')
<style>
    .foto-pratinjau-list { display: flex; flex-wrap: wrap; gap: .5rem; }
    .foto-pratinjau { position: relative; width: 84px; }
    .foto-pratinjau img { width: 84px; height: 84px; object-fit: cover; border-radius: .4rem; border: 1px solid #ddd; }
    .foto-pratinjau .btn-close { position: absolute; top: 2px; right: 2px; background-color: #fff; border-radius: 50%; padding: .3rem; font-size: .6rem; }
    .foto-pratinjau small { display: block; text-align: center; color: #8592a3; font-size: .7rem; }
</style>
<script src="{{ asset('js/kompres-foto.js') }}?v={{ filemtime(public_path('js/kompres-foto.js')) }}"></script>
<script>
window.KompresFoto && KompresFoto.pasang(document.getElementById('fotoAksi'), document.getElementById('fotoAksiPratinjau'), {{ \App\Models\WorkOrderLog::FOTO_MAKS }});
// foto bukti satu file (jadwal ulang, garansi, pengecualian): dikompres di HP; pilih ulang = mengganti foto
document.querySelectorAll('input.foto-tunggal').forEach((input) => input.addEventListener('change', async () => {
    const f = input.files && input.files[0];
    if (!window.KompresFoto || !f || f.__kompres) return;
    try {
        const b = await KompresFoto.blob(f);
        if (b === f) return;
        const nama = (f.name || 'foto').replace(/\.[^.]+$/, '') + (b.type === 'image/webp' ? '.webp' : '.jpg');
        const hasil = new File([b], nama, { type: b.type });
        hasil.__kompres = true;
        const dt = new DataTransfer();
        dt.items.add(hasil);
        input.files = dt.files;
    } catch (e) { /* gagal kompres / browser lama: kirim file asli, server tetap mengompres */ }
}));
</script>
<script>
(function () {
    const form = document.getElementById('formAksi');
    if (!form) return;
    const kirim = (aksi) => { document.getElementById('aksiDipilih').value = aksi; form.submit(); };
    form.querySelectorAll('.btn-aksi').forEach((b) => b.addEventListener('click', () => {
        const aksi = b.dataset.aksi;
        if (!['mulai', 'selesai'].includes(aksi) || !navigator.geolocation) { kirim(aksi); return; }
        form.querySelectorAll('.btn-aksi').forEach((x) => x.disabled = true);
        b.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Mengambil lokasi…';
        let selesai = false;
        const lanjut = () => { if (!selesai) { selesai = true; kirim(aksi); } };
        setTimeout(lanjut, 15000); // GPS lambat: tetap kirim (tercatat tanpa lokasi)
        navigator.geolocation.getCurrentPosition((p) => {
            form.lat.value = p.coords.latitude; form.lng.value = p.coords.longitude; form.akurasi.value = Math.round(p.coords.accuracy || 0);
            lanjut();
        }, lanjut, { enableHighAccuracy: true, timeout: 12000, maximumAge: 60000 });
    }));
})();
</script>
@endsection
