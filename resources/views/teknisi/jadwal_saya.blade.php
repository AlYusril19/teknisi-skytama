@extends($admin ? 'layouts.app_sneat_admin' : 'layouts.app_sneat')

@section('content')
@php
    $hariNama = [1 => 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'];
    $awal = $bulan->copy()->startOfMonth();
    $mulaiGrid = $awal->copy()->subDays($awal->dayOfWeekIso - 1);
    $nav = fn ($b) => route($r . '.index', ['bulan' => $b->format('Y-m')]);
@endphp
<h4 class="fw-bold mb-1">Jadwal Saya</h4>
@if (($adminMagang ?? null) !== null)
    <p class="small mb-2"><span class="badge bg-label-info">Divisi Magang</span> Jadwal & pengajuan cuti diatur admin magang{{ $adminMagang !== '' ? ': ' . $adminMagang : '' }}.</p>
@endif
@if (! $terdaftar)
    <div class="alert alert-info">Anda belum terdaftar di Jadwal Kerja. Hubungi {{ ($adminMagang ?? null) !== null ? 'admin magang' : 'admin' }} untuk diatur jadwalnya.</div>
@else
<p class="text-muted mb-3">Jadwal tetap: <strong>{{ $label }}</strong>. Pengingat jadwal esok hari dikirim ke Telegram. Ajukan cuti / izin / sakit di bawah (izin & sakit wajib bukti).</p>

<div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div class="d-flex align-items-center gap-2">
            <a class="btn btn-sm btn-outline-secondary" href="{{ $nav($bulan->copy()->subMonth()) }}">‹</a>
            <h5 class="mb-0">{{ $bulan->translatedFormat('F Y') }}</h5>
            <a class="btn btn-sm btn-outline-secondary" href="{{ $nav($bulan->copy()->addMonth()) }}">›</a>
            <a class="btn btn-sm btn-link" href="{{ $nav(now()) }}">Bulan ini</a>
        </div>
        <small class="text-muted">Kotak hijau = jadwal Anda. Klik tanggal untuk melihat siapa saja yang masuk.</small>
    </div>
    <div class="table-responsive">
        <table class="table table-bordered mb-0" style="table-layout: fixed; min-width: 640px">
            <thead><tr>@foreach ($hariNama as $h)<th class="text-center small py-2">{{ $h }}</th>@endforeach</tr></thead>
            <tbody>
            @for ($d = $mulaiGrid->copy(); $d->lte($awal->copy()->endOfMonth()) || $d->dayOfWeekIso !== 1; $d->addDay())
                @if ($d->dayOfWeekIso === 1)<tr>@endif
                @if ($d->month !== $awal->month)
                    <td class="bg-lighter"></td>
                @else
                    @php
                        $isi = collect($kalender[$d->toDateString()] ?? []);
                        $saya = $isi[$uid] ?? null;
                        $masuk = $isi->where('status', 'kerja')->count();
                    @endphp
                    <td class="p-1 align-top js-hari {{ $saya && $saya['status'] === 'kerja' ? 'bg-label-success' : '' }} {{ $d->isToday() ? 'border-primary border-2' : '' }}" data-tgl="{{ $d->toDateString() }}" style="height: 84px; cursor: pointer">
                        <strong class="{{ $d->dayOfWeekIso === 7 || ($saya['sumber'] ?? '') === 'hari_libur' ? 'text-danger' : '' }}">{{ $d->day }}</strong>
                        @if ($saya)
                            <div class="small fw-semibold">{{ $saya['label'] }}{{ $saya['terkunci'] ? ' 🔒' : '' }}</div>
                            @if ($saya['jam'])<div class="small">{{ $saya['jam'] }}</div>@endif
                            @if ($saya['kantor'] ?? null)<div class="small text-truncate" title="{{ $saya['kantor'] }}">{{ \Illuminate\Support\Str::beforeLast($saya['kantor'], ', oleh ') }}</div>@endif
                        @endif
                        <div class="small text-muted">{{ $masuk }} masuk</div>
                    </td>
                @endif
                @if ($d->dayOfWeekIso === 7)</tr>@endif
            @endfor
            </tbody>
        </table>
    </div>
</div>

<div class="modal fade" id="modalTim" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-scrollable"><div class="modal-content">
        <div class="modal-header"><h5 class="modal-title" id="timJudul">Tim</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body"><table class="table table-sm mb-0"><tbody id="timBaris"></tbody></table></div>
    </div></div>
</div>

@php $perluBukti = \App\Models\PengajuanIzin::adaKolomMenyusul() ? $pengajuan->filter->bolehUnggahBukti() : collect(); @endphp
@foreach ($perluBukti as $pb)
    <div class="alert alert-warning d-flex flex-wrap align-items-center gap-2">
        <i class="bx bx-file"></i>
        <span class="me-auto">Bukti {{ strtolower(\App\Models\PengajuanIzin::JENIS[$pb->jenis] ?? $pb->jenis) }} {{ $pb->mulai->format('d-m-Y') }} belum dikirim. Unggah surat dokter paling lambat <strong>{{ $pb->bukti_tenggat->translatedFormat('l, d M Y') }}</strong> di daftar "Pengajuan saya".</span>
    </div>
@endforeach
<div class="row g-4">
    <div class="col-lg-5">
        <div class="card">
            <h5 class="card-header">Ajukan cuti / izin / sakit</h5>
            <div class="card-body">
                <form method="POST" action="{{ route($r . '.ajukan') }}" enctype="multipart/form-data">
                    @csrf
                    <div class="mb-2">
                        <label class="form-label small mb-1">Jenis</label>
                        <select name="jenis" id="pjJenis" class="form-select form-select-sm">
                            @foreach (\App\Models\PengajuanIzin::JENIS as $k => $v)
                                @php $tutup = $k === 'cuti' && $aturanHakCuti && (! $hakCuti || $sisaCuti <= 0); @endphp
                                <option value="{{ $k }}" @selected(old('jenis') === $k && ! $tutup) @disabled($tutup)>{{ $v }}{{ $k === 'cuti' && $aturanHakCuti ? (! $hakCuti ? ' (belum punya hak cuti)' : ' (sisa ' . $sisaCuti . ' hari)') : '' }}</option>
                            @endforeach
                        </select>
                        @if ($aturanHakCuti)
                            <div class="form-text">{{ $hakCuti ? 'Jatah cuti ' . now()->year . ': ' . $hakCuti->jatah_hari . ' hari, sisa ' . $sisaCuti . ' hari (pengajuan yang masih menunggu ikut dihitung).' : 'Cuti hanya untuk pengguna yang sudah diberi hak cuti oleh admin. Izin & sakit tetap bisa diajukan.' }}</div>
                        @endif
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-6"><label class="form-label small mb-1">Dari</label><input type="date" name="mulai" class="form-control form-control-sm" value="{{ old('mulai') }}" required></div>
                        <div class="col-6"><label class="form-label small mb-1">Sampai</label><input type="date" name="selesai" class="form-control form-control-sm" value="{{ old('selesai') }}" required></div>
                    </div>
                    <div class="mb-2"><label class="form-label small mb-1">Alasan</label><textarea name="alasan" class="form-control form-control-sm" rows="2" maxlength="500" required>{{ old('alasan') }}</textarea></div>
                    <div class="mb-3">
                        <label class="form-label small mb-1">Bukti <span id="pjWajib" class="text-danger">(wajib untuk izin & sakit)</span></label>
                        <input type="file" name="bukti" id="pjBukti" class="form-control form-control-sm" accept="image/*,application/pdf">
                        <div class="form-text">Foto / PDF surat dokter atau keterangan, maks 5 MB.</div>
                        @if (\App\Models\PengajuanIzin::adaKolomMenyusul())
                            <div class="form-check mt-2 d-none" id="pjMenyusulKotak">
                                <input class="form-check-input" type="checkbox" name="bukti_menyusul" value="1" id="pjMenyusul" @checked(old('bukti_menyusul'))>
                                <label class="form-check-label small" for="pjMenyusul">Bukti menyusul (belum periksa ke dokter)</label>
                                <div class="form-text mt-0">Pengajuan tetap bisa langsung disetujui admin. Unggah surat dokter paling lambat <strong>{{ \App\Models\PengajuanIzin::batasHariMenyusul() }} hari</strong> sejak tanggal mulai sakit lewat daftar "Pengajuan saya".</div>
                            </div>
                        @endif
                    </div>
                    @if ($errors->any())<div class="small text-danger mb-2">{{ $errors->first() }}</div>@endif
                    <button class="btn btn-primary btn-sm">Kirim pengajuan</button>
                </form>
            </div>
        </div>
    </div>
    <div class="col-lg-7">
        <div class="card">
            <h5 class="card-header">Pengajuan saya</h5>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead><tr><th>Jenis</th><th>Tanggal</th><th>Status</th><th></th></tr></thead>
                    <tbody>
                    @forelse ($pengajuan as $p)
                        <tr>
                            <td class="small">{{ \App\Models\PengajuanIzin::JENIS[$p->jenis] ?? $p->jenis }}<div class="text-muted">{{ \Illuminate\Support\Str::limit($p->alasan, 60) }}</div></td>
                            <td class="small">{{ $p->mulai->format('d-m-Y') }}@if ($p->jumlahHari() > 1) s/d {{ $p->selesai->format('d-m-Y') }}@endif</td>
                            <td>{!! $p->badge() !!}@if (\App\Models\PengajuanIzin::adaKolomMenyusul() && ($b = $p->badgeBukti())) {!! $b !!}@endif
                                @if ($p->catatan_admin)<div class="small text-muted">{{ $p->catatan_admin }}</div>@endif
                                @if (\App\Models\PengajuanIzin::adaKolomMenyusul() && $p->bolehUnggahBukti())
                                    <form method="POST" action="{{ route($r . '.bukti', $p->id) }}" enctype="multipart/form-data" class="d-flex gap-1 mt-1" style="max-width: 18rem">
                                        @csrf
                                        <input type="file" name="bukti" class="form-control form-control-sm" accept="image/*,application/pdf" required aria-label="Bukti surat">
                                        <button class="btn btn-sm btn-primary text-nowrap">Kirim bukti</button>
                                    </form>
                                @endif
                            </td>
                            <td class="small text-nowrap">
                                @if ($p->bukti)<a href="{{ route('pengajuan-izin.bukti', $p->id) }}" target="_blank" {{ str_ends_with(strtolower($p->bukti), '.pdf') ? '' : 'data-foto' }}>bukti</a>@endif
                                @if ($p->status === 'menunggu')
                                    <form method="POST" action="{{ route($r . '.batal', $p->id) }}" class="d-inline" onsubmit="return confirm('Batalkan pengajuan ini?')">
                                        @csrf <button class="btn btn-sm btn-link text-danger p-0 ms-1">batalkan</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-center text-muted">Belum ada pengajuan.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endif
@endsection

@section('js')
@if ($terdaftar)
<script>
(function () {
    const kal = @json($kalender);
    const nama = @json($anggota->pluck('name', 'id'));
    const hari = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
    const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'}[c]));
    const modal = new bootstrap.Modal(document.getElementById('modalTim'));
    document.querySelectorAll('.js-hari').forEach(td => td.addEventListener('click', () => {
        const tgl = td.dataset.tgl, isi = Object.entries(kal[tgl] || {});
        isi.sort((a, b) => (a[1].status === 'kerja' ? 0 : 1) - (b[1].status === 'kerja' ? 0 : 1) || a[1].jam.localeCompare(b[1].jam));
        document.getElementById('timJudul').textContent = hari[new Date(tgl + 'T00:00:00').getDay()] + ', ' + tgl.split('-').reverse().join('-');
        document.getElementById('timBaris').innerHTML = isi.map(([id, x]) => '<tr class="' + (x.status === 'kerja' ? '' : 'text-muted') + '"><td>' + esc(nama[id] || ('#' + id))
            + (x.kantor ? '<div class="small text-muted">' + esc(x.kantor) + '</div>' : '') + '</td><td>' + esc(x.label) + '</td><td>' + esc(x.jam) + '</td></tr>').join('') || '<tr><td class="text-muted">Tidak ada data.</td></tr>';
        modal.show();
    }));
    const j = document.getElementById('pjJenis'), w = document.getElementById('pjWajib');
    const kotak = document.getElementById('pjMenyusulKotak'), menyusul = document.getElementById('pjMenyusul'), bukti = document.getElementById('pjBukti');
    const cek = () => {
        const bolehMenyusul = kotak && j.value === 'sakit';
        if (kotak) { kotak.classList.toggle('d-none', !bolehMenyusul); if (!bolehMenyusul) menyusul.checked = false; }
        const tunda = bolehMenyusul && menyusul.checked;
        w.style.display = ['izin', 'sakit'].includes(j.value) && !tunda ? '' : 'none';
        if (bukti) bukti.disabled = tunda;
    };
    j.addEventListener('change', cek); if (menyusul) menyusul.addEventListener('change', cek); cek();
})();
</script>
@endif
@endsection
