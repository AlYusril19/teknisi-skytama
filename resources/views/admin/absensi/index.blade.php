@extends($pic ? 'layouts.app_sneat' : 'layouts.app_sneat_admin')

@section('title', $lingkup === 'magang' ? 'Absensi Magang' : 'Absensi')

@section('content')
@php
    $tabs = ['hari' => 'Harian', 'bulan' => 'Bulanan', 'menunggu' => 'Menunggu persetujuan'];
    if ($izinSiap) { $tabs['izin'] = 'Izin telat'; $tabs['catatan'] = 'Catatan disiplin'; }
    if ($wajahSiap) { $tabs['wajah'] = 'Data wajah'; }
    if (! $bacaSaja && ! $pic) { $tabs['area'] = 'Area kerja'; }
    if ($bolehPic) { $tabs['pic'] = 'PIC kantor'; }
    if ($bolehAtur && $sapaanSiap) { $tabs['sapaan'] = 'Sapaan'; }
    if ($bolehAtur) { $tabs['pengaturan'] = 'Pengaturan'; }
    $keadaanLabel = [
        'hadir' => ['Hadir', 'success'], 'menunggu' => ['Menunggu persetujuan', 'warning'], 'tidak_hadir' => ['Tidak hadir', 'danger'],
        'belum_absen' => ['Belum absen', 'warning'], 'izin' => ['Izin telat / setengah hari', 'info'], 'belum_mulai' => ['Belum mulai', 'secondary'], 'libur' => ['Libur', 'secondary'],
        'sebelum_aktif' => ['Sebelum absensi aktif', 'secondary'], 'tidak_wajib' => ['Tidak wajib', 'secondary'],
    ];
    $statusBadge = ['awal' => 'primary', 'tepat' => 'success', 'telat' => 'warning', 'tidak_hadir' => 'danger'];
    $sahBadge = ['sah' => 'success', 'menunggu' => 'warning', 'disetujui' => 'info', 'ditolak' => 'danger'];
    $peta = fn ($lat, $lng) => $lat !== null ? 'https://www.google.com/maps?q=' . $lat . ',' . $lng : null;
    $menungguJml = $menunggu->count();
    $wajahBadge = ['cocok' => 'success', 'tidak_cocok' => 'danger', 'belum_daftar' => 'secondary', 'kedaluwarsa' => 'warning', 'tidak_terdeteksi' => 'warning'];
@endphp

<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
    <div>
        <h4 class="fw-bold mb-1">{{ $pic ? 'Absensi Magang ' . $pic->nama : ($lingkup === 'magang' ? 'Absensi Divisi Magang' : 'Absensi Staf') }}
            @if ($bacaSaja)<span class="badge bg-label-secondary align-middle">hanya baca</span>@endif</h4>
        <p class="text-muted mb-0 small">Absen masuk / pulang dengan selfie + lokasi, dibandingkan dengan jadwal shift.
            @if ($pic) Anda PIC anak magang di kantor ini. Absen Anda sendiri diputuskan admin magang.
            @elseif ($lingkup === 'magang') Persetujuan absen anak magang dilakukan admin magang, atau PIC di kantornya. @endif</p>
    </div>
    <span class="badge {{ $aktif ? 'bg-success' : 'bg-secondary' }} fs-6">Absensi {{ $aktif ? 'aktif' : 'belum aktif' }}</span>
</div>

@if (! $aktif)
    <div class="alert alert-info small">Absensi belum dinyalakan: staf belum melihat menu <strong>Absen Saya</strong>.
        @if ($bolehAtur) Tambahkan area kerja, lalu nyalakan di tab <a href="{{ route($rp . '.index', ['tab' => 'pengaturan']) }}">Pengaturan</a>. @endif</div>
@endif

@if ($cronMati && ! $bacaSaja)
    <div class="alert alert-warning small"><i class="bx bx-error"></i> Scheduler (cron <code>schedule:run</code>) tidak berjalan 5 menit terakhir:
        pengingat absen, teguran, dan penandaan tidak hadir / lupa pulang tidak jalan. Absen tetap bisa dipakai.</div>
@endif

<ul class="nav nav-pills mb-3 flex-wrap gap-1">
    @foreach ($tabs as $k => $label)
        <li class="nav-item"><a class="nav-link {{ $tab === $k ? 'active' : '' }}" href="{{ route($rp . '.index', ['tab' => $k]) }}">{{ $label }}
            @if ($k === 'menunggu' && $menungguJml)<span class="badge rounded-pill bg-warning ms-1">{{ $menungguJml }}</span>@endif
            @if ($k === 'izin' && $izinMenunggu->count())<span class="badge rounded-pill bg-warning ms-1">{{ $izinMenunggu->count() }}</span>@endif
            @if ($k === 'catatan' && $catatanDiajukan->count())<span class="badge rounded-pill bg-warning ms-1">{{ $catatanDiajukan->count() }}</span>@endif
            @if ($k === 'wajah' && $wajahMenunggu->count())<span class="badge rounded-pill bg-warning ms-1">{{ $wajahMenunggu->count() }}</span>@endif</a></li>
    @endforeach
</ul>

{{-- PIC memutuskan lewat HP: baris yang punya tombol keputusan disusun ke bawah supaya tombolnya langsung terlihat --}}
@if ($pic && in_array($tab, ['menunggu', 'izin', 'catatan', 'wajah'], true))
<style>
@media (max-width: 767.98px) {
    table:has(td form) thead { display: none; }
    table:has(td form) tr { display: block; padding: .5rem 0; }
    table:has(td form) td { display: block; border: 0; padding: .2rem 1rem; }
}
</style>
@endif

{{-- ======================= HARIAN ======================= --}}
@if ($tab === 'hari')
<div class="card">
    <div class="card-header d-flex flex-wrap gap-2 align-items-center">
        <form class="d-flex gap-2 align-items-center" method="GET">
            <input type="hidden" name="tab" value="hari">
            <a class="btn btn-sm btn-outline-secondary" href="{{ route($rp . '.index', ['tab' => 'hari', 'tanggal' => $tanggal->copy()->subDay()->toDateString()]) }}">‹</a>
            <input type="date" name="tanggal" value="{{ $tanggal->toDateString() }}" class="form-control form-control-sm" onchange="this.form.submit()">
            <a class="btn btn-sm btn-outline-secondary" href="{{ route($rp . '.index', ['tab' => 'hari', 'tanggal' => $tanggal->copy()->addDay()->toDateString()]) }}">›</a>
        </form>
        <span class="text-muted small">{{ $tanggal->translatedFormat('l, d F Y') }} · {{ $pengguna->count() }} orang wajib absen</span>
    </div>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <thead><tr><th>Nama</th><th>Jadwal</th><th>Keadaan</th><th>Masuk</th><th>Pulang</th></tr></thead>
            <tbody>
            @forelse ($pengguna as $u)
                @php $x = $rekap[$u->id]; $a = $x['absen']; [$kl, $kw] = $keadaanLabel[$x['keadaan']] ?? [$x['keadaan'], 'secondary']; @endphp
                <tr>
                    <td>{{ $u->name }}</td>
                    <td class="small">{{ $x['jadwal']['label'] ?? '-' }}</td>
                    <td>
                        <span class="badge bg-label-{{ $kw }}">{{ $kl }}</span>
                        @if ($x['lupa_pulang'])<span class="badge bg-label-warning">Lupa absen pulang</span>@endif
                        @if ($a && $a->izin_id)<span class="badge bg-label-info">Pakai izin</span>@endif
                        @if ($a && $a->urgensi)<span class="badge bg-label-primary" title="{{ $a->urgensi_catatan }}">Urgensi</span>@endif
                        @if ($bolehUrgensi && $a && $a->masuk_at)
                            <form method="POST" action="{{ route($rp . '.urgensi', $a->id) }}" class="d-inline" @if (! $a->urgensi) onsubmit="const c = prompt('Catatan urgensi (opsional), mis. diminta datang lebih awal untuk gangguan massal:'); if (c === null) return false; this.catatan.value = c;" @endif>
                                @csrf <input type="hidden" name="nyala" value="{{ $a->urgensi ? 0 : 1 }}"><input type="hidden" name="catatan">
                                <button class="btn btn-link btn-sm p-0 ms-1">{{ $a->urgensi ? 'hapus urgensi' : 'tandai urgensi' }}</button>
                            </form>
                        @endif
                    </td>
                    @foreach (['masuk', 'pulang'] as $j)
                    <td class="small">
                        @if ($a && $a->{$j . '_at'})
                            <div class="d-flex align-items-center gap-2">
                                @if ($a->{$j . '_foto'})<a href="{{ route('absensi.foto', [$a->id, $j]) }}" class="foto-absen" data-judul="{{ $u->name }} · absen {{ $j }} {{ $a->{$j . '_at'}->format('d-m-Y H:i') }}"><img src="{{ route('absensi.foto', [$a->id, $j]) }}" alt="Selfie absen {{ $j }} {{ $u->name }}" width="36" height="36" class="rounded" style="object-fit:cover" loading="lazy"></a>@endif
                                <div>
                                    <strong>{{ $a->{$j . '_at'}->format('H:i') }}</strong>
                                    @if ($j === 'masuk' && $a->status)<span class="badge bg-label-{{ $statusBadge[$a->status] ?? 'secondary' }}">{{ $a->status === 'telat' ? 'Telat ' . $a->menit_telat . 'm' : ($a->status === 'awal' ? 'Awal ' . $a->menit_awal . 'm' : \App\Models\Absensi::STATUS[$a->status]) }}</span>@endif
                                    @if ($j === 'pulang' && $a->menit_pulang_cepat > 0)<span class="badge bg-label-warning">Cepat {{ $a->menit_pulang_cepat }}m</span>@endif
                                    @if ($a->{$j . '_sah'} !== 'sah')<span class="badge bg-label-{{ $sahBadge[$a->{$j . '_sah'}] ?? 'secondary' }}">{{ \App\Models\Absensi::SAH[$a->{$j . '_sah'}] ?? '' }}</span>@endif
                                    @if ($a->{$j . '_wajah'})<span class="badge bg-label-{{ $wajahBadge[$a->{$j . '_wajah'}] ?? 'secondary' }}" title="jarak {{ $a->{$j . '_wajah_jarak'} ?? '-' }}{{ $a->{$j . '_kedip'} ? ', kedip OK' : ', tanpa kedip' }}">{{ \App\Models\Absensi::WAJAH[$a->{$j . '_wajah'}] ?? '' }}</span>@endif
                                    <div class="text-muted">
                                        @if ($a->{$j . '_lat'} !== null)<a href="{{ $peta($a->{$j . '_lat'}, $a->{$j . '_lng'}) }}" target="_blank" rel="noopener">{{ \App\Services\Absensi::meter($a->{$j . '_jarak_m'}) }}</a> dari area @else tanpa lokasi @endif
                                        @if ($a->{$j . '_akurasi'}) · ±{{ $a->{$j . '_akurasi'} }} m @endif
                                    </div>
                                </div>
                            </div>
                        @else - @endif
                    </td>
                    @endforeach
                </tr>
            @empty
                <tr><td colspan="5" class="text-center text-muted py-3">{{ $pic ? 'Belum ada anak magang di kantor ini. Anak magang muncul di sini setelah dijadwalkan atau absen di kantor ini, atau setelah kantor tetapnya diisi admin.' : 'Belum ada yang wajib absen. Yang wajib absen = pengguna aktif yang punya jadwal kerja.' }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
@endif

{{-- ======================= BULANAN ======================= --}}
@if ($tab === 'bulan')
<div class="card">
    <div class="card-header d-flex flex-wrap gap-2 align-items-center">
        <form class="d-flex gap-2" method="GET">
            <input type="hidden" name="tab" value="bulan">
            <input type="month" name="bulan" value="{{ $bulan->format('Y-m') }}" class="form-control form-control-sm" onchange="this.form.submit()">
        </form>
        <span class="text-muted small">Dihitung sampai hari ini. Telat = lewat toleransi {{ $pengaturan['absen_toleransi_menit'] }} menit.</span>
    </div>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0 text-center">
            <thead><tr><th class="text-start">Nama</th><th>Hari wajib</th><th>Hadir</th><th>Lebih awal</th><th>Tepat</th><th>Telat</th><th>Menit telat</th><th>Tidak hadir</th><th>Menunggu</th><th>Lupa pulang</th><th>Pulang cepat</th></tr></thead>
            <tbody>
            @forelse ($pengguna as $u)
                @php $r = $rekapBulan[$u->id]; @endphp
                <tr>
                    <td class="text-start">{{ $u->name }}</td>
                    <td>{{ $r['wajib'] }}</td><td>{{ $r['hadir'] }}</td><td>{{ $r['awal'] }}</td><td>{{ $r['tepat'] }}</td>
                    <td class="{{ $r['telat'] ? 'text-warning fw-semibold' : '' }}">{{ $r['telat'] }}</td><td>{{ $r['menit_telat'] }}</td>
                    <td class="{{ $r['tidak_hadir'] ? 'text-danger fw-semibold' : '' }}">{{ $r['tidak_hadir'] }}</td>
                    <td>{{ $r['menunggu'] }}</td><td>{{ $r['lupa_pulang'] }}</td><td>{{ $r['pulang_cepat'] }}</td>
                </tr>
            @empty
                <tr><td colspan="11" class="text-muted py-3">Belum ada yang wajib absen.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
@endif

{{-- ======================= MENUNGGU ======================= --}}
@if ($tab === 'menunggu')
<div class="card">
    <div class="card-header"><h6 class="mb-0">Absen yang menunggu persetujuan</h6>
        <div class="small text-muted">Di luar area kerja, tanpa lokasi, akurasi GPS lemah, foto bukan dari kamera langsung, atau wajah tidak cocok / belum terdaftar. Ditolak = dianggap tidak absen.</div></div>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <thead><tr><th>Nama</th><th>Tanggal / shift</th><th>Absen</th><th>Selfie</th><th>Alasan</th>@if ($bolehPutus)<th style="min-width:280px">Keputusan</th>@endif</tr></thead>
            <tbody>
            @forelse ($menunggu as $a)
                @foreach (['masuk', 'pulang'] as $j)
                    @continue($a->{$j . '_sah'} !== 'menunggu')
                    <tr>
                        <td>{{ $nama[$a->user_id] ?? '#' . $a->user_id }}</td>
                        <td class="small">{{ $a->tanggal->format('d-m-Y') }}<div class="text-muted">{{ $a->jadwal_label }}</div></td>
                        <td class="small"><span class="badge bg-label-primary">{{ ucfirst($j) }}</span> {{ $a->{$j . '_at'}->format('H:i') }}
                            @if ($j === 'masuk' && $a->status)<div><span class="badge bg-label-{{ $statusBadge[$a->status] ?? 'secondary' }}">{{ \App\Models\Absensi::STATUS[$a->status] }}</span></div>@endif</td>
                        <td>@if ($a->{$j . '_foto'})<a href="{{ route('absensi.foto', [$a->id, $j]) }}" class="foto-absen" data-judul="{{ $nama[$a->user_id] ?? '#' . $a->user_id }} · absen {{ $j }} {{ $a->{$j . '_at'}->format('d-m-Y H:i') }}"><img src="{{ route('absensi.foto', [$a->id, $j]) }}" alt="Selfie absen {{ $j }}" width="64" height="64" class="rounded" style="object-fit:cover" loading="lazy"></a>@endif</td>
                        <td class="small">{{ $a->{$j . '_alasan'} }}
                            @if ($a->{$j . '_wajah_jarak'} !== null)<div class="text-muted">Jarak wajah {{ number_format($a->{$j . '_wajah_jarak'}, 2) }} (batas {{ $pengaturan['absen_wajah_ambang'] }})</div>@endif
                            @if ($a->{$j . '_lat'} !== null)<div><a href="{{ $peta($a->{$j . '_lat'}, $a->{$j . '_lng'}) }}" target="_blank" rel="noopener"><i class="bx bx-map"></i> Lihat lokasi</a></div>@endif
                            @if ($a->{$j . '_catatan'})<div class="text-muted">Catatan: {{ $a->{$j . '_catatan'} }}</div>@endif</td>
                        @if ($bolehPutus)
                        <td>
                            <form method="POST" action="{{ route($rp . '.putuskan', [$a->id, $j]) }}" class="d-flex flex-wrap gap-1">
                                @csrf
                                <input type="text" name="catatan" class="form-control form-control-sm" style="max-width:170px" maxlength="255" placeholder="catatan (wajib bila tolak)">
                                <button name="keputusan" value="disetujui" class="btn btn-sm btn-outline-success">Setujui</button>
                                <button name="keputusan" value="ditolak" class="btn btn-sm btn-outline-danger">Tolak</button>
                            </form>
                        </td>
                        @endif
                    </tr>
                @endforeach
            @empty
                <tr><td colspan="6" class="text-center text-muted py-3">Tidak ada absen yang menunggu persetujuan.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
@endif

{{-- ======================= IZIN TELAT ======================= --}}
@if ($tab === 'izin' && $izinSiap)
<div class="card mb-4">
    <div class="card-header"><h6 class="mb-0">Izin telat / setengah hari menunggu persetujuan</h6>
        <div class="small text-muted">Izin yang belum diputuskan sudah mencegah staf dianggap tidak hadir. Setujui tanpa potongan atau dengan potongan ringan (KPI).</div></div>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <thead><tr><th>Nama</th><th>Shift</th><th>Jenis</th><th>Alasan</th>@if ($bolehPutus)<th style="min-width:300px">Keputusan</th>@endif</tr></thead>
            <tbody>
            @forelse ($izinMenunggu as $iz)
                <tr>
                    <td>{{ $nama[$iz->user_id] ?? '#' . $iz->user_id }}</td>
                    <td class="small">{{ $iz->tanggal->format('d-m-Y') }}</td>
                    <td class="small">{{ \App\Models\AbsenIzin::JENIS[$iz->jenis] }}@if ($iz->jam_tiba)<div class="text-muted">tiba ± {{ substr($iz->jam_tiba, 0, 5) }}</div>@endif</td>
                    <td class="small">{{ $iz->alasan }}
                        @if ($iz->lat !== null)<div><a href="{{ $peta($iz->lat, $iz->lng) }}" target="_blank" rel="noopener"><i class="bx bx-map"></i> lokasi saat mengajukan</a></div>@endif
                        <div class="text-muted">diajukan {{ $iz->created_at->format('d-m H:i') }}</div></td>
                    @if ($bolehPutus)
                    <td>
                        <form method="POST" action="{{ route($rp . '.izin.putuskan', $iz->id) }}" class="d-flex flex-wrap gap-1">
                            @csrf
                            <input type="text" name="catatan" class="form-control form-control-sm" style="max-width:160px" maxlength="255" placeholder="catatan (wajib bila tolak)">
                            <button name="keputusan" value="tanpa" class="btn btn-sm btn-outline-success">Setujui, tanpa potongan</button>
                            <button name="keputusan" value="ringan" class="btn btn-sm btn-outline-warning">Setujui, potongan ringan</button>
                            <button name="keputusan" value="ditolak" class="btn btn-sm btn-outline-danger">Tolak</button>
                        </form>
                    </td>
                    @endif
                </tr>
            @empty
                <tr><td colspan="5" class="text-center text-muted py-3">Tidak ada izin yang menunggu.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
@if ($bolehPutus)
<div class="card mb-4">
    <div class="card-header"><h6 class="mb-0">Catat izin lewat telepon</h6>
        <div class="small text-muted">Untuk staf yang izin lewat telepon / chat. Langsung disetujui, boleh untuk shift yang sudah berjalan, tidak dihitung ke batas bulanan.</div></div>
    <div class="card-body">
        <form method="POST" action="{{ route($rp . '.izin.telepon') }}" class="row g-2 align-items-end">
            @csrf
            <div class="col-md-3"><label class="form-label small">Staf</label>
                <select name="user_id" class="form-select form-select-sm" required>
                    @foreach ($pengguna as $u)<option value="{{ $u->id }}" @selected((string) old('user_id') === (string) $u->id)>{{ $u->name }}</option>@endforeach
                </select></div>
            <div class="col-md-2"><label class="form-label small">Tanggal shift</label><input type="date" name="tanggal" class="form-control form-control-sm" value="{{ old('tanggal', today()->toDateString()) }}" required></div>
            <div class="col-md-2"><label class="form-label small">Jenis</label>
                <select name="jenis" class="form-select form-select-sm">@foreach (\App\Models\AbsenIzin::JENIS as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
            <div class="col-md-2"><label class="form-label small">Potongan</label>
                <select name="potongan" class="form-select form-select-sm">@foreach (\App\Models\AbsenIzin::POTONGAN as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
            <div class="col-md-3"><label class="form-label small">Alasan</label><input type="text" name="alasan" class="form-control form-control-sm" maxlength="500" value="{{ old('alasan') }}" required></div>
            <div class="col-12"><button class="btn btn-sm btn-primary">Catat izin</button></div>
        </form>
    </div>
</div>
@endif
<div class="card">
    <div class="card-header"><h6 class="mb-0">Izin terbaru</h6></div>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <thead><tr><th>Nama</th><th>Shift</th><th>Jenis</th><th>Status</th><th>Alasan</th></tr></thead>
            <tbody>
            @forelse ($izinTerbaru as $iz)
                <tr>
                    <td>{{ $nama[$iz->user_id] ?? '#' . $iz->user_id }}</td>
                    <td class="small">{{ $iz->tanggal->format('d-m-Y') }}</td>
                    <td class="small">{{ \App\Models\AbsenIzin::JENIS[$iz->jenis] }}{{ $iz->dicatat_oleh ? ' · telepon' : '' }}</td>
                    <td><span class="badge bg-label-{{ \App\Models\AbsenIzin::STATUS[$iz->status][1] }}">{{ \App\Models\AbsenIzin::STATUS[$iz->status][0] }}</span>
                        @if ($iz->potongan)<div class="small text-muted">{{ \App\Models\AbsenIzin::POTONGAN[$iz->potongan] }}</div>@endif</td>
                    <td class="small">{{ $iz->alasan }}@if ($iz->catatan_putus)<div class="text-muted">Admin: {{ $iz->catatan_putus }}</div>@endif</td>
                </tr>
            @empty
                <tr><td colspan="5" class="text-center text-muted py-3">Belum ada.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
@endif

{{-- ======================= CATATAN DISIPLIN ======================= --}}
@if ($tab === 'catatan' && $izinSiap)
<div class="card mb-4">
    <div class="card-header"><h6 class="mb-0">Alasan yang diajukan staf</h6>
        <div class="small text-muted">Dikecualikan = tidak mengurangi KPI (dihitung di tahap KPI absensi).</div></div>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <thead><tr><th>Nama</th><th>Tanggal</th><th>Catatan</th><th>Alasan</th>@if ($bolehPutus)<th style="min-width:280px">Keputusan</th>@endif</tr></thead>
            <tbody>
            @forelse ($catatanDiajukan as $c)
                <tr>
                    <td>{{ $nama[$c->user_id] ?? '#' . $c->user_id }}</td>
                    <td class="small">{{ $c->tanggal->format('d-m-Y') }}</td>
                    <td class="small">{{ $c->uraian() }}</td>
                    <td class="small">{{ $c->alasan }}</td>
                    @if ($bolehPutus)
                    <td>
                        <form method="POST" action="{{ route($rp . '.catatan.putuskan', $c->id) }}" class="d-flex flex-wrap gap-1">
                            @csrf
                            <input type="text" name="catatan" class="form-control form-control-sm" style="max-width:160px" maxlength="255" placeholder="catatan (wajib bila tetap)">
                            <button name="keputusan" value="dikecualikan" class="btn btn-sm btn-outline-success">Kecualikan</button>
                            <button name="keputusan" value="aktif" class="btn btn-sm btn-outline-danger">Tetap berlaku</button>
                        </form>
                    </td>
                    @endif
                </tr>
            @empty
                <tr><td colspan="5" class="text-center text-muted py-3">Tidak ada alasan yang menunggu putusan.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
<div class="card">
    <div class="card-header d-flex flex-wrap gap-2 align-items-center">
        <h6 class="mb-0 me-2">Catatan bulan</h6>
        <form method="GET"><input type="hidden" name="tab" value="catatan">
            <input type="month" name="bulan" value="{{ $bulan->format('Y-m') }}" class="form-control form-control-sm" onchange="this.form.submit()"></form>
        <span class="small text-muted">Diperbarui otomatis tiap jam (perintah <code>absen:catatan</code>) dan saat absen / izin diputuskan.</span>
    </div>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <thead><tr><th>Nama</th><th>Tanggal</th><th>Catatan</th><th>Status</th></tr></thead>
            <tbody>
            @forelse ($catatanBulan as $c)
                <tr>
                    <td>{{ $nama[$c->user_id] ?? '#' . $c->user_id }}</td>
                    <td class="small">{{ $c->tanggal->format('d-m-Y') }}</td>
                    <td class="small">{{ $c->uraian() }}</td>
                    <td><span class="badge bg-label-{{ \App\Models\AbsenCatatan::STATUS[$c->status][1] }}">{{ \App\Models\AbsenCatatan::STATUS[$c->status][0] }}</span>
                        @if ($c->catatan_putus)<div class="small text-muted">{{ $c->catatan_putus }}</div>@endif</td>
                </tr>
            @empty
                <tr><td colspan="4" class="text-center text-muted py-3">Tidak ada catatan pada bulan ini.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
@endif

{{-- ======================= DATA WAJAH ======================= --}}
@if ($tab === 'wajah' && $wajahSiap)
@if (! $wajahAktif)
    <div class="alert alert-info small">Pencocokan wajah belum dinyalakan{{ $bolehAtur ? ' (tab Pengaturan)' : '' }}. Selama mati, menu pendaftaran wajah tidak muncul untuk staf.</div>
@endif
<div class="card mb-4">
    <div class="card-header"><h6 class="mb-0">Pendaftaran wajah menunggu persetujuan</h6>
        <div class="small text-muted">Cocokkan foto cek dengan orangnya. Setelah diputuskan, foto cek dihapus; yang disimpan hanya angka ciri wajah (terenkripsi).</div></div>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <thead><tr><th>Nama</th><th>Direkam</th><th>Foto cek</th><th>Sampel</th>@if ($bolehPutus)<th style="min-width:280px">Keputusan</th>@endif</tr></thead>
            <tbody>
            @forelse ($wajahMenunggu as $w)
                <tr>
                    <td>{{ $nama[$w->user_id] ?? '#' . $w->user_id }}</td>
                    <td class="small">{{ $w->created_at->format('d-m-Y H:i') }}</td>
                    <td>@if ($w->foto)<a href="{{ route('absensi.foto-wajah', $w->id) }}" class="foto-absen" data-judul="{{ $nama[$w->user_id] ?? '#' . $w->user_id }} · foto cek wajah {{ $w->created_at->format('d-m-Y H:i') }}"><img src="{{ route('absensi.foto-wajah', $w->id) }}" alt="Foto cek wajah" width="72" height="72" class="rounded" style="object-fit:cover" loading="lazy"></a>@endif</td>
                    <td>{{ $w->jumlah_sampel }}</td>
                    @if ($bolehPutus)
                    <td>
                        <form method="POST" action="{{ route($rp . '.wajah.putuskan', $w->id) }}" class="d-flex flex-wrap gap-1">
                            @csrf
                            <input type="text" name="catatan" class="form-control form-control-sm" style="max-width:170px" maxlength="255" placeholder="catatan (wajib bila tolak)">
                            <button name="keputusan" value="disetujui" class="btn btn-sm btn-outline-success">Setujui</button>
                            <button name="keputusan" value="ditolak" class="btn btn-sm btn-outline-danger">Tolak</button>
                        </form>
                    </td>
                    @endif
                </tr>
            @empty
                <tr><td colspan="5" class="text-center text-muted py-3">Tidak ada pendaftaran wajah yang menunggu.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
<div class="card">
    <div class="card-header"><h6 class="mb-0">Wajah terdaftar</h6>
        <div class="small text-muted">Lewat masa berlaku, absen orang itu menunggu persetujuan sampai ia daftar ulang.</div></div>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <thead><tr><th>Nama</th><th>Disetujui</th><th>Berlaku sampai</th>@if ($bolehPutus)<th></th>@endif</tr></thead>
            <tbody>
            @forelse ($wajahTerdaftar as $w)
                @php $habis = $w->berlaku_sampai && $w->berlaku_sampai->lt(today()); @endphp
                <tr>
                    <td>{{ $nama[$w->user_id] ?? '#' . $w->user_id }}</td>
                    <td class="small">{{ optional($w->putus_at)->format('d-m-Y') }} oleh {{ $nama[$w->putus_oleh] ?? '-' }}</td>
                    <td><span class="badge bg-label-{{ $habis ? 'danger' : 'success' }}">{{ optional($w->berlaku_sampai)->format('d-m-Y') }}{{ $habis ? ' (kedaluwarsa)' : '' }}</span></td>
                    @if ($bolehPutus)
                    <td class="text-end">
                        <form method="POST" action="{{ route($rp . '.wajah.hapus', $w->id) }}" onsubmit="return confirm('Hapus data wajah {{ e($nama[$w->user_id] ?? '') }}? Ia harus mendaftar ulang.')">
                            @csrf @method('DELETE')
                            <button class="btn btn-sm btn-outline-danger">Hapus</button>
                        </form>
                    </td>
                    @endif
                </tr>
            @empty
                <tr><td colspan="4" class="text-center text-muted py-3">Belum ada wajah terdaftar.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
@endif

{{-- ======================= AREA ======================= --}}
@if ($tab === 'area' && ! $bacaSaja)
@php $adaKantor = \App\Services\KantorLaporan::tersedia(); @endphp
@if ($adaKantor && \App\Services\KantorLaporan::pusatBelumDitandai())
<div class="alert alert-warning">Belum ada area yang ditandai sebagai kantor pusat, jadi jarak dari kantor cabang belum dipakai di tagihan mitra. Tekan <strong>Ubah</strong> pada area kantor pusat, lalu pilih "Kantor pusat".</div>
@endif
<div class="card mb-4">
    <div class="card-header"><h6 class="mb-0">Area kerja</h6>
        <div class="small text-muted">Absen di dalam radius salah satu area = sah. {{ $lingkup === 'magang' ? 'Area kerja diatur admin Skytama. Hubungi admin Skytama bila perlu menambah atau mengubah area.' : 'Area berlabel "Semua" berlaku untuk semua staf, termasuk anak magang.' }}</div></div>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <thead><tr><th>Nama</th><th>Titik</th><th>Radius</th><th>Berlaku</th>@if ($adaKantor)<th>Kantor</th>@endif<th>Status</th>@if ($bolehArea)<th></th>@endif</tr></thead>
            <tbody>
            @forelse ($area as $ar)
                <tr>
                    <td>{{ $ar->nama }}</td>
                    <td class="small"><a href="{{ $peta($ar->lat, $ar->lng) }}" target="_blank" rel="noopener">{{ $ar->lat }}, {{ $ar->lng }}</a></td>
                    <td>{{ $ar->radius_m }} m</td>
                    <td><span class="badge bg-label-{{ $ar->divisi === 'magang' ? 'info' : 'primary' }}">{{ $ar->divisi === 'magang' ? 'Anak magang' : 'Semua' }}</span></td>
                    @if ($adaKantor)
                    <td class="small">{{ $ar->jenisKantor() === 'bagian' ? 'Bagian dari ' . (\App\Services\KantorLaporan::kantorArea($ar->id)->nama ?? 'kantor yang sudah dihapus') : \App\Services\KantorLaporan::JENIS[$ar->jenisKantor()] }}</td>
                    @endif
                    <td><span class="badge bg-label-{{ $ar->aktif ? 'success' : 'secondary' }}">{{ $ar->aktif ? 'Aktif' : 'Nonaktif' }}</span></td>
                    @if ($bolehArea)
                    <td class="text-end text-nowrap">
                        <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="collapse" data-bs-target="#ubahArea{{ $ar->id }}">Ubah</button>
                        <form method="POST" action="{{ route($rp . '.area.destroy', $ar->id) }}" class="d-inline" onsubmit="return confirm('Hapus area {{ e($ar->nama) }}?')">
                            @csrf @method('DELETE')
                            <button class="btn btn-sm btn-outline-danger">Hapus</button>
                        </form>
                    </td>
                    @endif
                </tr>
                @if ($bolehArea)
                <tr class="collapse" id="ubahArea{{ $ar->id }}"><td colspan="7">
                    @include('admin.absensi.partials.form_area', ['aksi' => route($rp . '.area.update', $ar->id), 'metode' => 'PUT', 'ar' => $ar])
                </td></tr>
                @endif
            @empty
                <tr><td colspan="7" class="text-center text-muted py-3">Belum ada area kerja.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
@if ($bolehArea)
<div class="card">
    <div class="card-header"><h6 class="mb-0">Tambah area</h6></div>
    <div class="card-body">
        @include('admin.absensi.partials.form_area', ['aksi' => route($rp . '.area.store'), 'metode' => 'POST', 'ar' => null])
    </div>
</div>
@endif
@includeWhen($stafKantor->isNotEmpty(), 'admin.absensi.partials.kantor_tetap')
@endif

@includeWhen($tab === 'pic' && $bolehPic, 'admin.absensi.partials.pic_cabang')

{{-- ======================= SAPAAN ======================= --}}
@if ($tab === 'sapaan' && $bolehAtur && $sapaanSiap)
<div class="card mb-4">
    <div class="card-header"><h6 class="mb-0">Sapaan di halaman Absen Saya</h6>
        <div class="small text-muted">Hanya tampil di web (tanpa notifikasi), dipilih acak per jenis. Isian: <code>{nama}</code> <code>{shift}</code> <code>{jam}</code> <code>{tanggal}</code> <code>{sampai}</code>. Divisi magang memakai bank yang sama.</div></div>
    <div class="card-body">
        <form method="POST" action="{{ route('absensi.sapaan.store') }}" class="d-flex flex-wrap gap-3 align-items-center">
            @csrf <input type="hidden" name="saklar" value="1">
            @foreach (\App\Models\AbsenSapaan::JENIS as $k => $v)
                <div class="form-check form-switch mb-0">
                    <input class="form-check-input" type="checkbox" name="nyala[]" value="{{ $k }}" id="sapaan_{{ $k }}" @checked($pengaturan['absen_sapaan_' . $k] === '1')>
                    <label class="form-check-label small" for="sapaan_{{ $k }}">{{ $v }}</label>
                </div>
            @endforeach
            <button class="btn btn-sm btn-primary">Simpan saklar</button>
        </form>
    </div>
</div>
@foreach (\App\Models\AbsenSapaan::JENIS as $k => $v)
<div class="card mb-3">
    <div class="card-header py-2 d-flex align-items-center gap-2"><h6 class="mb-0">{{ $v }}</h6>
        @if ($pengaturan['absen_sapaan_' . $k] !== '1')<span class="badge bg-label-secondary">mati</span>@endif</div>
    <ul class="list-group list-group-flush">
        @foreach ($sapaan[$k] ?? [] as $s)
        <li class="list-group-item">
            <form method="POST" action="{{ route('absensi.sapaan.update', $s->id) }}" class="d-flex flex-wrap gap-2 align-items-center">
                @csrf @method('PUT')
                <input type="text" name="teks" class="form-control form-control-sm flex-grow-1" style="min-width:240px" maxlength="300" value="{{ $s->teks }}" required>
                <div class="form-check form-switch mb-0"><input type="hidden" name="aktif" value="0">
                    <input class="form-check-input" type="checkbox" name="aktif" value="1" id="sapaanAktif{{ $s->id }}" @checked($s->aktif)>
                    <label class="form-check-label small" for="sapaanAktif{{ $s->id }}">aktif</label></div>
                <button class="btn btn-sm btn-outline-primary">Simpan</button>
                <button class="btn btn-sm btn-outline-danger" form="hapusSapaan{{ $s->id }}" onclick="return confirm('Hapus kalimat ini?')">Hapus</button>
            </form>
            <form method="POST" action="{{ route('absensi.sapaan.destroy', $s->id) }}" id="hapusSapaan{{ $s->id }}" class="d-none">@csrf @method('DELETE')</form>
        </li>
        @endforeach
        <li class="list-group-item">
            <form method="POST" action="{{ route('absensi.sapaan.store') }}" class="d-flex flex-wrap gap-2">
                @csrf <input type="hidden" name="jenis" value="{{ $k }}">
                <input type="text" name="teks" class="form-control form-control-sm flex-grow-1" style="min-width:240px" maxlength="300" placeholder="Tambah kalimat baru…" required>
                <button class="btn btn-sm btn-outline-success">Tambah</button>
            </form>
        </li>
    </ul>
</div>
@endforeach
@endif

{{-- ======================= PENGATURAN ======================= --}}
@if ($tab === 'pengaturan' && $bolehAtur)
<div class="card">
    <div class="card-body">
        <form method="POST" action="{{ route('absensi.pengaturan') }}">
            @csrf
            <div class="form-check form-switch mb-3">
                <input type="hidden" name="absen_aktif" value="0">
                <input class="form-check-input" type="checkbox" name="absen_aktif" value="1" id="absenAktif" @checked(old('absen_aktif', $pengaturan['absen_aktif']) === '1')>
                <label class="form-check-label fw-semibold" for="absenAktif">Absensi aktif (menu Absen Saya muncul untuk staf yang punya jadwal kerja)</label>
                @if ($pengaturan['absen_mulai'])<div class="form-text">Pertama dinyalakan {{ \Carbon\Carbon::parse($pengaturan['absen_mulai'])->format('d-m-Y') }}; hari sebelumnya tidak dihitung tidak hadir.</div>@endif
            </div>
            <div class="row g-3">
                @foreach (['absen_toleransi_menit', 'absen_awal_min', 'absen_buka_menit', 'absen_batas_pulang_jam', 'absen_akurasi_maks_m'] as $kunci)
                <div class="col-md-6">
                    <label class="form-label small" for="{{ $kunci }}">{{ \App\Services\Absensi::LABEL[$kunci] }}</label>
                    <input type="number" class="form-control" name="{{ $kunci }}" id="{{ $kunci }}" value="{{ old($kunci, $pengaturan[$kunci]) }}" required>
                </div>
                @endforeach
            </div>
            <div class="form-check form-switch mt-3">
                <input type="hidden" name="absen_tanpa_jadwal" value="0">
                <input class="form-check-input" type="checkbox" name="absen_tanpa_jadwal" value="1" id="absenTanpaJadwal" @checked(old('absen_tanpa_jadwal', $pengaturan['absen_tanpa_jadwal']) === '1')>
                <label class="form-check-label" for="absenTanpaJadwal">{{ \App\Services\Absensi::LABEL['absen_tanpa_jadwal'] }}</label>
                <div class="form-text">Mati = hanya pengguna yang terdaftar di Jadwal Kerja yang wajib absen.</div>
            </div>
            <hr class="my-4">
            <h6 class="mb-2">Wajah &amp; penyimpanan selfie</h6>
            <div class="form-check form-switch mb-3">
                <input type="hidden" name="absen_wajah_aktif" value="0">
                <input class="form-check-input" type="checkbox" name="absen_wajah_aktif" value="1" id="absenWajahAktif" @checked(old('absen_wajah_aktif', $pengaturan['absen_wajah_aktif']) === '1') @disabled(! $wajahSiap)>
                <label class="form-check-label fw-semibold" for="absenWajahAktif">{{ \App\Services\Absensi::LABEL['absen_wajah_aktif'] }}</label>
                <div class="form-text">Menyala = staf mendaftarkan wajah (disetujui admin), lalu setiap absen dicek kedip dan dicocokkan. Wajah tidak cocok / belum terdaftar tetap tercatat, menunggu persetujuan.@if (! $wajahSiap) <strong>Jalankan migrasi dulu.</strong>@endif</div>
            </div>
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label small" for="absen_wajah_ambang">{{ \App\Services\Absensi::LABEL['absen_wajah_ambang'] }}</label>
                    <input type="number" step="0.01" min="0.3" max="0.8" class="form-control" name="absen_wajah_ambang" id="absen_wajah_ambang" value="{{ old('absen_wajah_ambang', $pengaturan['absen_wajah_ambang']) }}" required>
                </div>
                @foreach (['absen_wajah_berlaku_hari', 'absen_wajah_ingat_hari', 'absen_foto_simpan_hari', 'absen_maks_izin_telat'] as $kunci)
                <div class="col-md-6">
                    <label class="form-label small" for="{{ $kunci }}">{{ \App\Services\Absensi::LABEL[$kunci] }}</label>
                    <input type="number" class="form-control" name="{{ $kunci }}" id="{{ $kunci }}" value="{{ old($kunci, $pengaturan[$kunci]) }}" required>
                </div>
                @endforeach
            </div>
            <div class="form-text">Selfie lebih tua dari batas simpan dihapus otomatis tiap malam (perintah <code>absen:bersihkan</code>); catatan jam, lokasi, dan hasil wajah tetap ada.</div>
            <hr class="my-4">
            <h6 class="mb-2">Pengingat &amp; sapaan</h6>
            <div class="row g-3">
                @foreach (['absen_ingat_menit', 'absen_sapaan_pagi_menit'] as $kunci)
                <div class="col-md-6">
                    <label class="form-label small" for="{{ $kunci }}">{{ \App\Services\Absensi::LABEL[$kunci] }}</label>
                    <input type="number" class="form-control" name="{{ $kunci }}" id="{{ $kunci }}" value="{{ old($kunci, $pengaturan[$kunci]) }}" required>
                </div>
                @endforeach
            </div>
            <div class="form-check form-switch mt-3">
                <input type="hidden" name="absen_tegur_aktif" value="0">
                <input class="form-check-input" type="checkbox" name="absen_tegur_aktif" value="1" id="absenTegur" @checked(old('absen_tegur_aktif', $pengaturan['absen_tegur_aktif']) === '1')>
                <label class="form-check-label" for="absenTegur">{{ \App\Services\Absensi::LABEL['absen_tegur_aktif'] }}</label>
            </div>
            <div class="form-check form-switch mt-2">
                <input type="hidden" name="absen_arahkan" value="0">
                <input class="form-check-input" type="checkbox" name="absen_arahkan" value="1" id="absenArahkan" @checked(old('absen_arahkan', $pengaturan['absen_arahkan']) === '1')>
                <label class="form-check-label" for="absenArahkan">{{ \App\Services\Absensi::LABEL['absen_arahkan'] }}</label>
                <div class="form-text">Selama absen masuk sudah dibuka dan staf belum absen (tanpa izin telat), halaman apa pun yang dibuka diarahkan dulu ke Absen Saya. Staf bisa memilih "Lewati dulu" untuk shift itu.</div>
            </div>
            <div class="form-text">Pengingat dan teguran dikirim lewat notifikasi push (staf mengaktifkannya di Absen Saya) dan lonceng web, sekali per shift, oleh perintah <code>absen:jalankan</code> tiap menit.
                @if (! $pushSiap) <strong>Push belum siap:</strong> isi VAPID_PUBLIC_KEY / VAPID_PRIVATE_KEY di .env (buat dengan <code>php artisan absen:vapid</code>); sampai saat itu pesan hanya masuk lonceng. @endif</div>
            <div class="small text-muted mt-3">Lewat setengah shift tanpa absen dihitung tidak hadir. Pengaturan ini berlaku juga untuk divisi magang.</div>
            <button class="btn btn-primary mt-3">Simpan pengaturan</button>
        </form>
    </div>
</div>
@endif

{{-- foto selfie / foto cek wajah dibuka sebagai popup, bukan tab baru (tanpa JS: tautan tetap membuka fotonya) --}}
<div class="modal fade" id="modalFotoAbsen" tabindex="-1" aria-labelledby="judulFotoAbsen" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header py-2">
                <h6 class="modal-title" id="judulFotoAbsen">Foto absen</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body p-2 text-center">
                <img id="gambarFotoAbsen" src="" alt="" class="img-fluid rounded" style="max-height:75vh">
            </div>
        </div>
    </div>
</div>
@endsection

@section('js')
<script>
(function () {
    const el = document.getElementById('modalFotoAbsen');
    if (!el || !window.bootstrap) return;
    const modal = bootstrap.Modal.getOrCreateInstance(el);
    const gambar = document.getElementById('gambarFotoAbsen');
    const judul = document.getElementById('judulFotoAbsen');
    document.addEventListener('click', function (e) {
        const a = e.target.closest('a.foto-absen');
        if (!a || e.ctrlKey || e.metaKey || e.shiftKey) return;
        e.preventDefault();
        judul.textContent = a.dataset.judul || 'Foto absen';
        gambar.alt = a.dataset.judul || 'Foto absen';
        gambar.src = a.href;
        modal.show();
    });
    el.addEventListener('hidden.bs.modal', () => { gambar.src = ''; });
})();
</script>
@endsection
