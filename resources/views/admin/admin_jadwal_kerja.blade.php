@extends('layouts.app_sneat_admin')

@section('content')
@php
    $rp = $rp ?? 'jadwal-kerja'; // magang-jadwal = Divisi Magang
    $magang = $magang ?? false;
    $hariNama = [1 => 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'];
    $menunggu = $pengajuan->where('status', 'menunggu')->count();
    $menyusul = \App\Models\PengajuanIzin::adaKolomMenyusul() ? $pengajuan->filter->buktiMenyusul() : collect();
    $lewatBatas = $menyusul->filter->buktiLewatBatas();
    $opsi = collect($shift)->map(fn ($s) => ['v' => 'shift:' . $s->id, 't' => $s->nama . ' ' . substr($s->jam_mulai, 0, 5) . '–' . substr($s->jam_selesai, 0, 5) . ($s->aktif ? '' : ' (nonaktif)')])
        ->merge([['v' => 'libur', 't' => 'Libur'], ['v' => 'cuti', 't' => 'Cuti'], ['v' => 'izin', 't' => 'Izin'], ['v' => 'sakit', 't' => 'Sakit']])->values();
    $cekKabari = fn ($id, $teks = 'Kirim notifikasi Telegram ke staf yang jadwalnya berubah') => new \Illuminate\Support\HtmlString(
        '<div class="form-check mb-2"><input class="form-check-input" type="checkbox" name="kabari" value="1" id="' . $id . '"><label class="form-check-label small" for="' . $id . '">📨 ' . e($teks) . '</label>'
        . '<div class="form-text mt-0">Tidak dicentang = tidak ada pesan. Bila dicentang, hanya <strong>perubahan</strong> jadwal yang sudah ada (tukar shift, jadi libur, dll.) yang dikabari; isian baru pada tanggal yang sebelumnya kosong tidak dikabari.</div></div>');
    $q = fn ($t, $extra = []) => route($rp . '.index', array_merge(['tab' => $t, 'bulan' => $bulan->format('Y-m')], $semua ? ['semua' => 1] : [], $extra));
@endphp
<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div>
        <h4 class="fw-bold mb-1">{{ $magang ? 'Jadwal Divisi Magang' : 'Jadwal Kerja' }}</h4>
        @if ($magang)<p class="mb-1"><span class="badge bg-label-info">Divisi Magang</span> <span class="text-muted small">Hanya anggota magang; terpisah dari jadwal kerja Skytama.</span></p>@endif
        <p class="text-muted mb-0">Isi jadwal lewat <strong>kalender</strong> (klik tanggal), <strong>batch</strong> rentang tanggal, atau <strong>Excel (CSV)</strong>. Dasarnya jadwal tetap mingguan dari daftar @if ($magang)<strong>Shift Kerja</strong> (diatur admin Skytama)@else<a href="{{ route('shift-kerja.index') }}">Shift Kerja</a>@endif.
            Staf yang terdaftar melihat jadwalnya di menu <em>Jadwal Saya</em>, menerima pengingat H-1 di Telegram, dan bisa mengajukan cuti / izin / sakit.
            Orang tanpa jadwal mengikuti jam kantor bawaan @if ($magang)perusahaan@else di <a href="{{ route('kpi.pengaturan') }}">Pengaturan KPI</a>@endif.</p>
    </div>
    @if ($magang && \App\Services\JadwalKantor::tersedia())
        @php $izinKantor = \App\Services\JadwalKantor::izinMasuk(null)->count(); @endphp
        <a href="{{ route('magang-jadwal.kantor') }}" class="btn btn-outline-primary btn-sm"><i class="bx bx-buildings"></i> Jadwal per kantor @if ($izinKantor)<span class="badge rounded-pill bg-danger ms-1" title="permintaan izin antar kantor">{{ $izinKantor }}</span>@endif</a>
    @endif
    @unless ($magang)<a href="{{ route($rp . '.index', array_merge(['tab' => $tab], $semua ? [] : ['semua' => 1])) }}" class="btn btn-outline-secondary btn-sm">{{ $semua ? 'Hanya operator & yang berjadwal' : 'Tampilkan semua pengguna' }}</a>@endunless
</div>

<ul class="nav nav-pills mb-3 flex-wrap gap-1">
    @foreach (array_merge(['kalender' => 'Kalender', 'tetap' => 'Jadwal tetap', 'batch' => 'Batch & Excel', 'pengajuan' => 'Pengajuan cuti/izin'], $hakCuti !== null ? ['hak_cuti' => 'Hak cuti'] : [], ['tanggal' => 'Per tanggal']) as $k => $v)
        <li class="nav-item"><a class="nav-link {{ $tab === $k ? 'active' : '' }}" href="{{ $q($k) }}">{{ $v }}
            @if ($k === 'pengajuan' && $menunggu)<span class="badge rounded-pill bg-danger ms-1">{{ $menunggu }}</span>@endif
            @if ($k === 'pengajuan' && $lewatBatas->isNotEmpty())<span class="badge rounded-pill bg-warning ms-1" title="Bukti menyusul lewat batas">{{ $lewatBatas->count() }}</span>@endif</a></li>
    @endforeach
</ul>

@if ($tab === 'kalender')
@php
    $awal = $bulan->copy()->startOfMonth();
    $mulaiGrid = $awal->copy()->subDays($awal->dayOfWeekIso - 1);
    $namaShift = collect($shift)->keyBy('id');
@endphp
<div class="card mb-3" id="kartuCepat">
    <h5 class="card-header pb-2">Isi cepat
        <small class="text-muted d-block fw-normal mt-1">① Centang staf → ② pilih shift / status → ③ klik tanggal-tanggal di kalender (atau klik nama hari untuk memilih satu kolom) → ④ Simpan. Tidak perlu diisi satu per satu.</small>
    </h5>
    <div class="card-body">
        <form method="POST" action="{{ route($rp . '.pilih') }}" id="formCepat" class="row g-3">
            @csrf
            <div class="col-lg-5">
                <div class="d-flex gap-2 mb-1 align-items-center">
                    <input type="search" id="cariStaf" class="form-control form-control-sm" placeholder="cari staf…">
                    <a href="#" class="small text-nowrap" id="stafSemua">pilih semua</a>
                    <a href="#" class="small text-nowrap" id="stafKosong">kosongkan</a>
                </div>
                <div class="border rounded p-2" style="max-height: 190px; overflow: auto">
                    @foreach ($pengguna as $u)
                        <div class="form-check jk-staf" data-n="{{ strtolower($u->name) }}">
                            <input class="form-check-input jk-cu" type="checkbox" name="user_id[]" value="{{ $u->id }}" id="cu{{ $u->id }}">
                            <label class="form-check-label small" for="cu{{ $u->id }}">{{ $u->name }}
                                @if (in_array($u->id, $piket, true))<span class="badge bg-label-primary">piket</span>@endif
                                @if (! $anggota->contains('id', $u->id))<span class="badge bg-label-warning" title="Setelah diisi, hari lain tanpa jadwal tetap dianggap libur">belum berjadwal</span>@endif
                            </label>
                        </div>
                    @endforeach
                </div>
                @if (! $semua)<div class="form-text">Staf lain: klik "Tampilkan semua pengguna" di kanan atas.</div>@endif
            </div>
            <div class="col-lg-7">
                <div class="row g-2 mb-2">
                    <div class="col-md-6">
                        <label class="form-label small mb-1">Jadwal</label>
                        <select name="nilai" class="form-select form-select-sm" required>
                            @foreach ($opsi as $o)<option value="{{ $o['v'] }}">{{ $o['t'] }}</option>@endforeach
                            <option value="pola">Ikut jadwal tetap (hapus isian)</option>
                        </select>
                    </div>
                    <div class="col-md-6"><label class="form-label small mb-1">Catatan</label><input type="text" name="catatan" class="form-control form-control-sm" maxlength="255"></div>
                </div>
                <div class="d-flex flex-wrap gap-1 mb-2 small align-items-center">
                    <span class="text-muted">Pilih tanggal cepat:</span>
                    <button type="button" class="btn btn-xs btn-outline-secondary btn-sm py-0" data-pilih="semua">semua</button>
                    <button type="button" class="btn btn-xs btn-outline-secondary btn-sm py-0" data-pilih="kerja">Sen–Jum</button>
                    <button type="button" class="btn btn-xs btn-outline-secondary btn-sm py-0" data-pilih="akhir">Sab–Min</button>
                    <button type="button" class="btn btn-xs btn-outline-danger btn-sm py-0" data-pilih="hapus">hapus pilihan</button>
                </div>
                {{ $cekKabari('kabariCepat') }}
                <div id="tanggalTerpilih"></div>
                <div class="d-flex align-items-center gap-2">
                    <button class="btn btn-primary btn-sm" id="simpanCepat" disabled>Simpan</button>
                    <span class="small" id="ringkasCepat">Belum ada staf / tanggal dipilih.</span>
                </div>
            </div>
        </form>
    </div>
</div>

<div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div class="d-flex align-items-center gap-2">
            <a class="btn btn-sm btn-outline-secondary" href="{{ $q('kalender', ['bulan' => $bulan->copy()->subMonth()->format('Y-m')]) }}">‹</a>
            <h5 class="mb-0">{{ $bulan->translatedFormat('F Y') }}</h5>
            <a class="btn btn-sm btn-outline-secondary" href="{{ $q('kalender', ['bulan' => $bulan->copy()->addMonth()->format('Y-m')]) }}">›</a>
            <a class="btn btn-sm btn-link" href="{{ $q('kalender', ['bulan' => now()->format('Y-m')]) }}">Bulan ini</a>
        </div>
        <div class="btn-group btn-group-sm" role="group">
            <input type="radio" class="btn-check" name="jkMode" id="modeCepat" value="cepat" checked><label class="btn btn-outline-primary" for="modeCepat">Isi cepat (pilih tanggal)</label>
            <input type="radio" class="btn-check" name="jkMode" id="modeAtur" value="atur"><label class="btn btn-outline-primary" for="modeAtur">Lihat / atur per tanggal</label>
        </div>
    </div>
    <div class="table-responsive">
        <table class="table table-bordered mb-0" style="table-layout: fixed; min-width: 760px">
            <thead><tr>@foreach ($hariNama as $no => $h)<th class="text-center small py-2 jk-kol" data-h="{{ $no }}" role="button" title="pilih semua {{ $h }}">{{ $h }}</th>@endforeach</tr></thead>
            <tbody>
            @for ($d = $mulaiGrid->copy(); $d->lte($awal->copy()->endOfMonth()) || $d->dayOfWeekIso !== 1; $d->addDay())
                @if ($d->dayOfWeekIso === 1)<tr>@endif
                @if ($d->month !== $awal->month)
                    <td class="bg-lighter"></td>
                @else
                    @php
                        $isi = collect($kalender[$d->toDateString()] ?? []);
                        $kerja = $isi->where('status', 'kerja')->groupBy('label')->map->count();
                        $off = $isi->where('status', '!=', 'kerja')->groupBy('label')->map->count();
                        $libNas = $isi->contains(fn ($x) => $x['sumber'] === 'hari_libur');
                    @endphp
                    <td data-h="{{ $d->dayOfWeekIso }}" class="p-1 align-top jk-hari {{ $d->isToday() ? 'border-primary border-2' : '' }}" role="button" data-tgl="{{ $d->toDateString() }}" style="height: 96px; cursor: pointer">
                        <div class="d-flex justify-content-between">
                            <strong class="{{ $d->dayOfWeekIso === 7 || $libNas ? 'text-danger' : '' }}">{{ $d->day }}</strong>
                            @if ($libNas)<span class="badge bg-label-danger" style="font-size: .65rem">libur nasional</span>@endif
                        </div>
                        @foreach ($kerja as $l => $n)<div class="small text-truncate"><span class="badge bg-label-success">{{ $n }}</span> {{ $l }}</div>@endforeach
                        @foreach ($off as $l => $n)<div class="small text-truncate text-muted"><span class="badge bg-label-secondary">{{ $n }}</span> {{ $l }}</div>@endforeach
                    </td>
                @endif
                @if ($d->dayOfWeekIso === 7)</tr>@endif
            @endfor
            </tbody>
        </table>
    </div>
</div>

<div class="card mb-4">
    <h5 class="card-header">Roster {{ $bulan->translatedFormat('F Y') }}<small class="text-muted d-block fw-normal mt-1">Huruf tebal = diatur per tanggal; 🔒 = dari absensi / pengajuan yang disetujui.@if ($magang) * = sudah ditugaskan ke satu kantor (arahkan kursor untuk melihat kantor dan yang menjadwalkan).@endif</small></h5>
    <div class="table-responsive">
        <table class="table table-sm table-bordered mb-0 small text-center" style="white-space: nowrap">
            <thead><tr><th class="text-start">Nama</th>
                @for ($d = $awal->copy(); $d->month === $awal->month; $d->addDay())<th class="{{ $d->dayOfWeekIso === 7 ? 'text-danger' : '' }}">{{ $d->day }}<br><span class="fw-normal">{{ $hariNama[$d->dayOfWeekIso] }}</span></th>@endfor
            </tr></thead>
            <tbody>
            @foreach ($anggota as $u)
                <tr><td class="text-start">{{ $u->name }}</td>
                @for ($d = $awal->copy(); $d->month === $awal->month; $d->addDay())
                    @php $x = $kalender[$d->toDateString()][$u->id] ?? null; @endphp
                    <td class="{{ ! $x ? '' : ($x['status'] === 'kerja' ? 'bg-label-success' : 'bg-label-secondary') }} {{ $x && $x['sumber'] !== 'pola' && $x['sumber'] !== 'hari_libur' ? 'fw-bold' : '' }}" title="{{ $x ? $x['label'] . ' ' . $x['jam'] . (($x['kantor'] ?? null) ? ' · ' . $x['kantor'] : '') . ($x['catatan'] ? ' · ' . $x['catatan'] : '') : '' }}">
                        {{ ! $x ? '' : ($x['status'] === 'kerja' ? (str_starts_with($x['nilai'], 'shift:') ? substr($x['nilai'], 6) : 'J') : strtoupper(substr($x['status'], 0, 1))) }}{{ $x && $x['terkunci'] ? '🔒' : '' }}{{ $x['kantor'] ?? null ? '*' : '' }}
                    </td>
                @endfor
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    <div class="card-body small text-muted pt-2">Kode: @foreach ($shift as $s)<strong>{{ $s->id }}</strong> = {{ $s->nama }} ({{ substr($s->jam_mulai, 0, 5) }}–{{ substr($s->jam_selesai, 0, 5) }}) · @endforeach J = jam khusus · L libur · C cuti · I izin · S sakit</div>
</div>

<div class="modal fade" id="modalHari" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <form method="POST" action="{{ route($rp . '.hari') }}" class="modal-content">
            @csrf
            <input type="hidden" name="tanggal" id="jkTanggal">
            <div class="modal-header"><h5 class="modal-title" id="jkJudul">Jadwal</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <div class="d-flex gap-2 align-items-center mb-2 flex-wrap">
                    <span class="small">Isi semua:</span>
                    <select id="jkSemua" class="form-select form-select-sm w-auto"><option value="">—</option><option value="pola">Ikut jadwal tetap</option>@foreach ($opsi as $o)<option value="{{ $o['v'] }}">{{ $o['t'] }}</option>@endforeach</select>
                </div>
                <table class="table table-sm align-middle"><thead><tr><th>Staf</th><th>Sekarang</th><th style="width: 45%">Ubah ke</th></tr></thead><tbody id="jkBaris"></tbody></table>
                <input type="text" name="catatan" class="form-control form-control-sm mb-2" maxlength="255" placeholder="Catatan (opsional), mis. tukar shift dengan Sukma">
                {{ $cekKabari('kabariHari') }}
            </div>
            <div class="modal-footer justify-content-between">
                <div class="small" id="jkRingkas"></div>
                <button class="btn btn-primary">Simpan tanggal ini</button>
            </div>
        </form>
    </div>
</div>
@endif

@if ($tab === 'tetap')
<div class="card mb-4">
    <h5 class="card-header">Jadwal tetap mingguan
        <small class="text-muted d-block fw-normal mt-1">Kosong = tidak bekerja hari itu. Semua hari kosong = ikut jam kantor bawaan. Tanggal di menu Hari Libur otomatis libur.</small>
    </h5>
    <div class="table-responsive">
        <table class="table table-sm align-middle">
            <thead><tr><th>Nama</th>@foreach ($hariNama as $h)<th>{{ $h }}</th>@endforeach<th></th></tr></thead>
            <tbody>
                @forelse ($pengguna as $u)
                    @php $pu = $pola[$u->id] ?? collect(); @endphp
                    <tr>
                        <td style="min-width: 160px">{{ $u->name }}
                            @if (in_array($u->id, $piket, true))<span class="badge bg-label-primary">operator piket</span>@endif
                            @if (in_array($u->id, $bertugas, true))<span class="badge bg-label-success">sedang bekerja</span>@endif
                            @if ($pu->isEmpty())<div class="small text-muted">jam kantor bawaan</div>@endif
                        </td>
                        <form method="POST" action="{{ route($rp . '.pola', $u->id) }}">
                            @csrf
                            @foreach ($hariNama as $no => $h)
                                <td>
                                    <select name="hari[{{ $no }}]" class="form-select form-select-sm" style="min-width: 110px">
                                        <option value="">—</option>
                                        @foreach ($shift as $s)
                                            <option value="{{ $s->id }}" @selected((int) optional($pu->get($no))->shift_kerja_id === $s->id)>{{ $s->nama }} {{ substr($s->jam_mulai, 0, 5) }}–{{ substr($s->jam_selesai, 0, 5) }}{{ $s->aktif ? '' : ' (nonaktif)' }}</option>
                                        @endforeach
                                    </select>
                                </td>
                            @endforeach
                            <td><button class="btn btn-sm btn-outline-primary">Simpan</button></td>
                        </form>
                    </tr>
                @empty
                    <tr><td colspan="9" class="text-center text-muted">Belum ada operator piket (atur di Skema KPI) atau pengguna berjadwal. Klik "Tampilkan semua pengguna".</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

@endif

@if ($tab === 'batch')
<div class="row g-4 mb-4">
    <div class="col-lg-7">
        <div class="card h-100">
            <h5 class="card-header">Batch rentang tanggal
                <small class="text-muted d-block fw-normal mt-1">Contoh: Ani & Budi masuk Shift 2 tiap Sen–Jum selama 1–15 Januari. Tanggal yang terkunci (absensi / pengajuan disetujui) dilewati. Pilih <em>Ikut jadwal tetap</em> untuk menghapus isian per tanggal.</small>
            </h5>
            <div class="card-body">
                <form method="POST" action="{{ route($rp . '.batch') }}">
                    @csrf
                    <label class="form-label small mb-1">Staf <a href="#" class="ms-2 small" onclick="document.querySelectorAll('.jk-u').forEach(c => c.checked = !c.checked); return false">balik pilihan</a></label>
                    <div class="border rounded p-2 mb-3" style="max-height: 220px; overflow: auto">
                        @foreach ($pengguna as $u)
                            <div class="form-check">
                                <input class="form-check-input jk-u" type="checkbox" name="user_id[]" value="{{ $u->id }}" id="bu{{ $u->id }}" @checked(in_array($u->id, (array) old('user_id', []), false))>
                                <label class="form-check-label" for="bu{{ $u->id }}">{{ $u->name }}
                                    @if (in_array($u->id, $piket, true))<span class="badge bg-label-primary">operator piket</span>@endif
                                    @if (! $anggota->contains('id', $u->id))<span class="badge bg-label-warning" title="Setelah diisi, hari lain tanpa jadwal tetap dianggap libur">belum berjadwal</span>@endif
                                </label>
                            </div>
                        @endforeach
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-6"><label class="form-label small mb-1">Dari</label><input type="date" name="dari" class="form-control form-control-sm" value="{{ old('dari', $bulan->copy()->startOfMonth()->toDateString()) }}" required></div>
                        <div class="col-6"><label class="form-label small mb-1">Sampai</label><input type="date" name="sampai" class="form-control form-control-sm" value="{{ old('sampai', $bulan->copy()->endOfMonth()->toDateString()) }}" required></div>
                    </div>
                    <label class="form-label small mb-1">Hari</label>
                    <div class="mb-3">
                        @foreach ($hariNama as $no => $h)
                            <div class="form-check form-check-inline"><input class="form-check-input" type="checkbox" name="hari[]" value="{{ $no }}" id="bh{{ $no }}" @checked(in_array($no, (array) old('hari', [1, 2, 3, 4, 5, 6, 7])))><label class="form-check-label" for="bh{{ $no }}">{{ $h }}</label></div>
                        @endforeach
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-md-5">
                            <label class="form-label small mb-1">Jadwal</label>
                            <select name="nilai" class="form-select form-select-sm" required>
                                @foreach ($opsi as $o)<option value="{{ $o['v'] }}" @selected(old('nilai') === $o['v'])>{{ $o['t'] }}</option>@endforeach
                                <option value="pola" @selected(old('nilai') === 'pola')>Ikut jadwal tetap (hapus isian)</option>
                            </select>
                        </div>
                        <div class="col-md-7"><label class="form-label small mb-1">Catatan</label><input type="text" name="catatan" class="form-control form-control-sm" maxlength="255" value="{{ old('catatan') }}"></div>
                    </div>
                    @if ($errors->any())<div class="small text-danger mb-2">{{ $errors->first() }}</div>@endif
                    {{ $cekKabari('kabariBatch') }}
                    <button class="btn btn-primary btn-sm">Terapkan batch</button>
                </form>
            </div>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="card h-100">
            <h5 class="card-header">Excel (CSV)
                <small class="text-muted d-block fw-normal mt-1">Unduh templat satu bulan, isi di Excel, simpan sebagai <strong>CSV</strong>, lalu unggah.</small>
            </h5>
            <div class="card-body">
                <form method="GET" action="{{ route($rp . '.ekspor') }}" class="mb-4">
                    <label class="form-label small mb-1">Bulan</label>
                    <div class="input-group input-group-sm">
                        <input type="month" name="bulan" class="form-control" value="{{ $bulan->format('Y-m') }}" required>
                        <button class="btn btn-outline-primary">Unduh templat / jadwal</button>
                    </div>
                    <div class="form-check mt-1"><input class="form-check-input" type="checkbox" name="semua" value="1" id="ekSemua"><label class="form-check-label small" for="ekSemua">semua pengguna (bukan hanya yang berjadwal / operator piket)</label></div>
                </form>
                <form method="POST" action="{{ route($rp . '.impor') }}" enctype="multipart/form-data">
                    @csrf
                    <label class="form-label small mb-1">Unggah CSV untuk bulan</label>
                    <input type="month" name="bulan" class="form-control form-control-sm mb-2" value="{{ $bulan->format('Y-m') }}" required>
                    <input type="file" name="berkas" class="form-control form-control-sm mb-2" accept=".csv,text/csv" required>
                    {{ $cekKabari('kabariImpor') }}
                    <button class="btn btn-primary btn-sm">Impor</button>
                </form>
                <ul class="small text-muted mt-3 mb-0 ps-3">
                    <li>Baris = staf (kolom <code>user_id</code> / nama), kolom = tanggal 1–31.</li>
                    <li>Isi sel: nomor atau nama shift, <code>L</code> libur, <code>C</code> cuti, <code>I</code> izin, <code>S</code> sakit, <code>-</code> ikut jadwal tetap. Sel kosong = tidak diubah.</li>
                    <li>Kode shift: @foreach ($shift as $s)<strong>{{ $s->id }}</strong> {{ $s->nama }}@if (! $loop->last), @endif @endforeach.</li>
                </ul>
            </div>
        </div>
    </div>
</div>
@endif

@if ($tab === 'pengajuan')
<div class="card mb-4">
    <h5 class="card-header">Pengajuan cuti / izin / sakit
        <small class="text-muted d-block fw-normal mt-1">Disetujui → tanggalnya tercatat di jadwal (terkunci, sumber pengajuan). Centang 📨 bila hasil keputusan perlu dikirim ke Telegram staf; tanpa centang staf hanya melihatnya di menu Jadwal Saya. Izin & sakit wajib bukti; khusus sakit, bukti boleh menyusul dan pengajuannya tetap bisa langsung disetujui.</small>
    </h5>
    @if (\App\Models\PengajuanIzin::adaKolomMenyusul())
        <div class="card-body border-bottom py-3 d-flex flex-wrap align-items-center gap-3">
            @unless ($magang)
            <form method="POST" action="{{ route('jadwal-kerja.pengajuan.batas-bukti') }}" class="d-flex flex-wrap align-items-center gap-2 m-0">
                @csrf
                <label class="small text-nowrap" for="batasBukti">Batas unggah bukti menyusul (sakit)</label>
                <div class="input-group input-group-sm" style="width: 8.5rem">
                    <input type="number" class="form-control" id="batasBukti" name="hari" min="1" max="30" value="{{ \App\Models\PengajuanIzin::batasHariMenyusul() }}" required>
                    <span class="input-group-text">hari</span>
                </div>
                <button class="btn btn-sm btn-outline-primary">Simpan</button>
            </form>
            <small class="text-muted">Dihitung dari tanggal mulai sakit (atau hari pengajuan bila lebih akhir).</small>
            @else
            <small class="text-muted">Batas unggah bukti menyusul (sakit): {{ \App\Models\PengajuanIzin::batasHariMenyusul() }} hari (diatur admin Skytama).</small>
            @endunless
            @if ($menyusul->isNotEmpty())
                <span class="ms-auto small">
                    <span class="badge bg-label-warning">{{ $menyusul->count() }} menunggu bukti</span>
                    @if ($lewatBatas->isNotEmpty())<span class="badge bg-label-danger ms-1">{{ $lewatBatas->count() }} lewat batas</span>@endif
                </span>
            @endif
        </div>
    @endif
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <thead><tr><th>Diajukan</th><th>Nama</th><th>Jenis</th><th>Tanggal</th><th>Alasan</th><th>Bukti</th><th>Status</th><th style="min-width: 260px">Keputusan</th></tr></thead>
            <tbody>
            @forelse ($pengajuan as $p)
                <tr>
                    <td class="small">{{ $p->created_at->format('d-m H:i') }}</td>
                    <td class="small">{{ $p->user_nama ?: ($nama[$p->user_id] ?? '#' . $p->user_id) }}</td>
                    <td><span class="badge bg-label-info">{{ \App\Models\PengajuanIzin::JENIS[$p->jenis] ?? $p->jenis }}</span></td>
                    <td class="small">{{ $p->mulai->format('d-m-Y') }}@if ($p->jumlahHari() > 1) s/d {{ $p->selesai->format('d-m-Y') }} ({{ $p->jumlahHari() }} hari)@endif</td>
                    <td class="small" style="max-width: 260px">{{ $p->alasan }}</td>
                    <td class="small">
                        @if ($p->bukti)<a href="{{ route('pengajuan-izin.bukti', $p->id) }}" target="_blank" {{ str_ends_with(strtolower($p->bukti), '.pdf') ? '' : 'data-foto' }}>lihat</a>@elseif (! $p->bukti_tenggat) - @endif
                        @if (\App\Models\PengajuanIzin::adaKolomMenyusul() && ($b = $p->badgeBukti()))<div>{!! $b !!}</div>@endif
                    </td>
                    <td>{!! $p->badge() !!}</td>
                    <td class="small">
                        @if ($p->status === 'menunggu')
                            <form method="POST" action="{{ route($rp . '.pengajuan.setujui', $p->id) }}" class="d-flex gap-1 mb-1">
                                @csrf
                                <input type="text" name="catatan" class="form-control form-control-sm" placeholder="catatan (opsional)" maxlength="500">
                                <button class="btn btn-sm btn-success">Setujui</button>
                                <label class="text-nowrap small d-flex align-items-center gap-1" title="Kirim hasil keputusan ke Telegram staf"><input type="checkbox" name="kabari" value="1" class="form-check-input mt-0">📨</label>
                            </form>
                            <form method="POST" action="{{ route($rp . '.pengajuan.tolak', $p->id) }}" class="d-flex gap-1">
                                @csrf
                                <input type="text" name="catatan" class="form-control form-control-sm" placeholder="alasan penolakan" maxlength="500" required>
                                <button class="btn btn-sm btn-outline-danger">Tolak</button>
                                <label class="text-nowrap small d-flex align-items-center gap-1" title="Kirim hasil keputusan ke Telegram staf"><input type="checkbox" name="kabari" value="1" class="form-check-input mt-0">📨</label>
                            </form>
                        @else
                            {{ $nama[$p->diputuskan_oleh] ?? '' }} {{ $p->diputuskan_at?->format('d-m H:i') }}
                            @if ($p->catatan_admin)<div class="text-muted">{{ $p->catatan_admin }}</div>@endif
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="8" class="text-center text-muted">Belum ada pengajuan.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
@endif

@if ($tab === 'hak_cuti' && $hakCuti !== null)
@php $tahun = now()->year; @endphp
<div class="card mb-4">
    <h5 class="card-header">Hak cuti {{ $magang ? 'anggota magang' : 'staf' }}
        <small class="text-muted d-block fw-normal mt-1">Hanya pengguna yang dicentang bisa mengajukan <strong>cuti</strong>, maksimal jatah hari per tahun (dihitung per hari kalender).
            Pengajuan cuti yang menunggu & disetujui mengurangi sisa; yang ditolak / dibatalkan tidak. Izin & sakit tetap bisa diajukan semua orang.
            Mencabut hak tidak membatalkan pengajuan yang sudah ada.</small>
    </h5>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <thead><tr><th>Nama</th><th>Hak cuti</th><th class="text-center">Terpakai {{ $tahun }}</th><th class="text-center">Sisa</th><th style="min-width: 380px">Atur</th></tr></thead>
            <tbody>
            @forelse ($semuaPengguna as $u)
                @php
                    $h = $hakCuti[$u->id] ?? null;
                    $pakai = $h ? \App\Models\HakCuti::terpakai($u->id, $tahun) : null;
                @endphp
                <tr>
                    <td class="small fw-semibold">{{ $u->name }}</td>
                    <td>{!! $h ? '<span class="badge bg-label-success">' . $h->jatah_hari . ' hari/tahun</span>' : '<span class="badge bg-label-secondary">Belum berhak</span>' !!}
                        @if ($h?->catatan)<div class="small text-muted">{{ $h->catatan }}</div>@endif</td>
                    <td class="text-center small">{{ $h ? $pakai . ' hari' : '-' }}</td>
                    <td class="text-center small {{ $h && $h->jatah_hari - $pakai <= 0 ? 'text-danger fw-semibold' : '' }}">{{ $h ? max(0, $h->jatah_hari - $pakai) . ' hari' : '-' }}</td>
                    <td>
                        <form method="POST" action="{{ route($rp . '.hak-cuti', $u->id) }}" class="d-flex flex-wrap align-items-center gap-2 m-0">
                            @csrf
                            <div class="form-check m-0">
                                <input class="form-check-input" type="checkbox" name="berhak" value="1" id="hak{{ $u->id }}" @checked($h)>
                                <label class="form-check-label small" for="hak{{ $u->id }}">Berhak</label>
                            </div>
                            <div class="input-group input-group-sm" style="width: 7.5rem">
                                <input type="number" name="jatah_hari" class="form-control" min="1" max="{{ \App\Models\HakCuti::JATAH_MAKS }}" value="{{ $h->jatah_hari ?? \App\Models\HakCuti::JATAH_BAWAAN }}" aria-label="Jatah hari {{ $u->name }}">
                                <span class="input-group-text">hari</span>
                            </div>
                            <input type="text" name="catatan" class="form-control form-control-sm" style="max-width: 10rem" maxlength="255" value="{{ $h->catatan ?? '' }}" placeholder="catatan (opsional)">
                            <button class="btn btn-sm btn-outline-primary">Simpan</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="text-center text-muted py-3">Belum ada pengguna.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
@endif

@if ($tab === 'tanggal')
<div class="card">
    <h5 class="card-header">Per tanggal (tukar shift, libur, cuti)
        <small class="text-muted d-block fw-normal mt-1">Menimpa jadwal tetap pada tanggal itu. Kelak jam hadir dari web absensi juga tercatat di sini (sumber absensi).</small>
    </h5>
    <div class="card-body border-bottom">
        <form method="POST" action="{{ route($rp . '.tanggal.store') }}" class="row g-2 align-items-end">
            @csrf
            <div class="col-md-2">
                <label class="form-label small mb-1">Pengguna</label>
                <select name="user_id" class="form-select form-select-sm" required>
                    @foreach ($semuaPengguna as $u)<option value="{{ $u->id }}" @selected((int) old('user_id') === $u->id)>{{ $u->name }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-2"><label class="form-label small mb-1">Tanggal</label><input type="date" name="tanggal" class="form-control form-control-sm" value="{{ old('tanggal') }}" required></div>
            <div class="col-md-1">
                <label class="form-label small mb-1">Status</label>
                <select name="status" class="form-select form-select-sm">
                    @foreach (\App\Models\JadwalKerjaTanggal::STATUS as $k => $v)<option value="{{ $k }}" @selected(old('status') === $k)>{{ $v }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small mb-1">Shift (bila kerja)</label>
                <select name="shift_kerja_id" class="form-select form-select-sm">
                    <option value="">ikut jadwal tetap / jam di samping</option>
                    @foreach ($shift as $s)<option value="{{ $s->id }}">{{ $s->label() }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-1"><label class="form-label small mb-1">Jam mulai</label><input type="time" name="jam_mulai" class="form-control form-control-sm" value="{{ old('jam_mulai') }}"></div>
            <div class="col-md-1"><label class="form-label small mb-1">Jam selesai</label><input type="time" name="jam_selesai" class="form-control form-control-sm" value="{{ old('jam_selesai') }}"></div>
            <div class="col-md-2"><label class="form-label small mb-1">Catatan</label><input type="text" name="catatan" class="form-control form-control-sm" maxlength="255" value="{{ old('catatan') }}" placeholder="mis. tukar dengan Sukma"></div>
            <div class="col-md-1"><button class="btn btn-primary btn-sm w-100">Simpan</button></div>
            @if ($errors->any())<div class="col-12 small text-danger">{{ $errors->first() }}</div>@endif
        </form>
    </div>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <thead><tr><th>Tanggal</th><th>Nama</th><th>Status</th><th>Jam</th><th>Sumber</th><th>Catatan</th><th></th></tr></thead>
            <tbody>
                @forelse ($tanggal as $t)
                    <tr>
                        <td class="small">{{ $t->tanggal->format('d-m-Y') }} ({{ $hariNama[$t->tanggal->dayOfWeekIso] }})</td>
                        <td class="small">{{ $nama[$t->user_id] ?? '#' . $t->user_id }}</td>
                        <td><span class="badge {{ $t->status === 'kerja' ? 'bg-label-success' : 'bg-label-secondary' }}">{{ \App\Models\JadwalKerjaTanggal::STATUS[$t->status] ?? $t->status }}</span></td>
                        <td class="small">
                            @if ($t->mulai_at){{ $t->mulai_at->format('H:i') }}–{{ $t->selesai_at?->format('H:i') }}
                            @elseif ($t->shift){{ $t->shift->label() }}
                            @elseif ($t->status === 'kerja') ikut jadwal tetap @else - @endif
                        </td>
                        <td class="small">{{ $t->sumber }}</td>
                        <td class="small">{{ $t->catatan }}</td>
                        <td>
                            @if ($t->sumber !== 'absensi')
                                <form method="POST" action="{{ route($rp . '.tanggal.destroy', $t->id) }}" onsubmit="return confirm('Hapus jadwal tanggal ini?')">
                                    @csrf @method('DELETE')
                                    <button class="btn btn-sm btn-outline-danger">Hapus</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center text-muted">Belum ada jadwal per tanggal (7 hari terakhir dan ke depan).</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endif
@endsection

@section('js')
@if ($tab === 'kalender')
<script>
(function () {
    const kal = @json($kalender);
    const anggota = @json($anggota->map(fn ($u) => ['id' => $u->id, 'n' => $u->name])->values());
    const opsi = @json($opsi);
    const label = Object.fromEntries(opsi.map(o => [o.v, o.t.split(' ')[0] === 'Shift' ? o.t.replace(/ \d.*$/, '') : o.t]));
    const hari = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
    const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'}[c]));
    const modal = new bootstrap.Modal(document.getElementById('modalHari'));
    const baris = document.getElementById('jkBaris');
    function ringkas() {
        const n = {};
        baris.querySelectorAll('select').forEach(s => {
            let v = s.value === 'pola' ? s.dataset.pola : (s.value || s.dataset.kini);
            const t = (opsi.find(o => o.v === v) || {t: v === 'jam' ? 'Jam khusus' : v}).t.replace(/ \d\d:\d\d.*$/, '');
            n[t] = (n[t] || 0) + 1;
        });
        document.getElementById('jkRingkas').innerHTML = Object.entries(n).map(([k, v]) => '<span class="badge bg-label-primary me-1">' + esc(k) + ': ' + v + '</span>').join('');
    }
    // ---- mode isi cepat: pilih staf + jadwal, lalu klik banyak tanggal
    const dipilih = new Set();
    const mode = () => document.querySelector('input[name=jkMode]:checked').value;
    const sel = (td, on) => { on ? dipilih.add(td.dataset.tgl) : dipilih.delete(td.dataset.tgl); td.classList.toggle('bg-label-primary', on); td.style.outline = on ? '2px solid #696cff' : ''; };
    function ringkasCepat() {
        const n = document.querySelectorAll('.jk-cu:checked').length, t = dipilih.size;
        document.getElementById('tanggalTerpilih').innerHTML = [...dipilih].map(x => '<input type="hidden" name="tanggal[]" value="' + x + '">').join('');
        document.getElementById('ringkasCepat').textContent = n + ' staf × ' + t + ' tanggal' + (t ? ' (' + [...dipilih].sort().map(x => +x.slice(8)).join(', ') + ')' : '') + (n && t ? '' : ' — pilih staf dan klik tanggal.');
        document.getElementById('simpanCepat').disabled = !(n && t);
    }
    document.querySelectorAll('.jk-cu').forEach(c => c.addEventListener('change', ringkasCepat));
    document.getElementById('cariStaf').addEventListener('input', e => document.querySelectorAll('.jk-staf').forEach(x => x.style.display = x.dataset.n.includes(e.target.value.toLowerCase()) ? '' : 'none'));
    document.getElementById('stafSemua').addEventListener('click', e => { e.preventDefault(); document.querySelectorAll('.jk-staf').forEach(x => { if (x.style.display !== 'none') x.querySelector('input').checked = true; }); ringkasCepat(); });
    document.getElementById('stafKosong').addEventListener('click', e => { e.preventDefault(); document.querySelectorAll('.jk-cu').forEach(c => c.checked = false); ringkasCepat(); });
    document.querySelectorAll('[data-pilih]').forEach(b => b.addEventListener('click', () => {
        const p = b.dataset.pilih;
        document.querySelectorAll('.jk-hari').forEach(td => { const h = +td.dataset.h; sel(td, p === 'semua' || (p === 'kerja' && h <= 5) || (p === 'akhir' && h >= 6) ? true : (p === 'hapus' ? false : dipilih.has(td.dataset.tgl))); });
        ringkasCepat();
    }));
    document.querySelectorAll('.jk-kol').forEach(th => th.addEventListener('click', () => {
        const kol = [...document.querySelectorAll('.jk-hari[data-h="' + th.dataset.h + '"]')], semua = kol.every(td => dipilih.has(td.dataset.tgl));
        kol.forEach(td => sel(td, !semua)); ringkasCepat();
    }));
    document.querySelectorAll('input[name=jkMode]').forEach(r => r.addEventListener('change', () => document.getElementById('kartuCepat').style.display = mode() === 'cepat' ? '' : 'none'));
    document.getElementById('formCepat').addEventListener('submit', e => { if (!confirm('Simpan ' + document.getElementById('ringkasCepat').textContent + '?')) e.preventDefault(); });
    ringkasCepat();

    document.querySelectorAll('.jk-hari').forEach(td => td.addEventListener('click', () => {
        if (mode() === 'cepat') { sel(td, !dipilih.has(td.dataset.tgl)); ringkasCepat(); return; }
        if (!anggota.length) { alert('Belum ada staf berjadwal. Pakai mode Isi cepat.'); return; }
        const tgl = td.dataset.tgl, isi = kal[tgl] || {};
        const d = new Date(tgl + 'T00:00:00');
        document.getElementById('jkTanggal').value = tgl;
        document.getElementById('jkJudul').textContent = 'Jadwal ' + hari[d.getDay()] + ', ' + tgl.split('-').reverse().join('-');
        baris.innerHTML = anggota.map(u => {
            const x = isi[u.id] || {nilai: 'libur', label: 'Libur', jam: '', sumber: 'pola', terkunci: false};
            const pilih = opsi.map(o => '<option value="' + o.v + '"' + (o.v === x.nilai ? ' selected' : '') + '>' + esc(o.t) + '</option>').join('');
            return '<tr><td>' + esc(u.n) + '</td><td class="small">' + esc(x.label) + ' ' + esc(x.jam)
                + (x.sumber !== 'pola' && x.sumber !== 'hari_libur' ? ' <span class="badge bg-label-info">' + esc(x.sumber) + '</span>' : '')
                + (x.kantor ? '<div class="text-primary">Sudah ditugaskan di ' + esc(x.kantor) + '</div>' : '')
                + (x.catatan ? '<div class="text-muted">' + esc(x.catatan) + '</div>' : '') + '</td><td>'
                + (x.terkunci ? '<span class="small text-muted">🔒 terkunci (' + esc(x.sumber) + ')</span>'
                    : '<select name="nilai[' + u.id + ']" class="form-select form-select-sm" data-kini="' + esc(x.nilai) + '" data-pola="' + esc(x.pola || x.nilai) + '">'
                    + (x.nilai === 'jam' ? '<option value="" selected>Jam khusus (tidak diubah)</option>' : '')
                    + '<option value="pola">Ikut jadwal tetap</option>' + pilih + '</select>')
                + '</td></tr>';
        }).join('');
        baris.querySelectorAll('select').forEach(s => s.addEventListener('change', ringkas));
        ringkas();
        modal.show();
    }));
    document.getElementById('jkSemua').addEventListener('change', e => {
        if (!e.target.value) return;
        baris.querySelectorAll('select').forEach(s => s.value = e.target.value);
        ringkas();
    });
})();
</script>
@endif
@endsection
