{{-- Jadwal anak magang per kantor: PIC (portal teknisi) & admin magang. App\Services\JadwalKantor --}}
@extends($pic ? 'layouts.app_sneat' : 'layouts.app_sneat_admin')

@section('title', 'Jadwal Magang per Kantor')

@section('content')
@php
    $lewat = $tanggal->lt(today());
    $hariNama = [1 => 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'];
    $nav = fn ($d) => route($indeks, ['tanggal' => $d->toDateString()]);
    // PIC: rekan di kantornya dulu, lalu yang belum masuk, lalu kantor lain
    $urut = $anak->sortBy(fn ($u) => ($pic ? (! $keadaan[$u->id]['area'] ? 1 : ($keadaan[$u->id]['area']->id === $kantor->id ? 0 : 2)) : 0) . mb_strtolower($u->name));
@endphp
<h4 class="fw-bold mb-1">{{ $pic ? 'Jadwal Magang ' . $kantor->nama : 'Jadwal Magang per Kantor' }}</h4>
<p class="text-muted small mb-3">
    @if (! $pic) Jadwalkan anak magang ke kantor mana pun. Jadwal buatan PIC langsung diambil alih, dan PIC-nya dikabari.
    @elseif ($kuasa) Anda PIC kantor pusat. Anak yang sudah dijadwalkan di kantor cabang bisa langsung Anda ambil alih; PIC cabangnya dikabari.
    @else Anda PIC kantor ini. Anak yang sudah dijadwalkan di kantor lain perlu izin PIC kantor itu dulu. @endif
    Anak magang tetap absen sendiri. @unless ($pic)<a href="{{ route('magang-jadwal.index') }}">Buka kalender &amp; jadwal tetap</a>@endunless
</p>

@if ($izinMasuk->isNotEmpty())
<div class="card mb-3 border border-warning">
    <div class="card-header pb-2"><h6 class="mb-0">Meminta izin Anda <span class="badge rounded-pill bg-warning">{{ $izinMasuk->count() }}</span></h6></div>
    <div class="card-body pt-0">
        @foreach ($izinMasuk as $m)
            <div class="border-top py-2">
                <strong>{{ $nama[$m->user_id] ?? '' }}</strong> diminta <strong>{{ $daftarKantor->get($m->ke_area_id)->nama ?? 'kantor yang sudah dihapus' }}</strong>
                @unless ($pic)<span class="text-muted">dari {{ $daftarKantor->get($m->dari_area_id)->nama ?? '' }}</span>@endunless
                <div class="small">{{ $m->labelTanggal() }} · {{ $m->shift->nama ?? 'shift dihapus' }} · oleh {{ $nama[$m->diajukan_oleh] ?? '' }}</div>
                @if ($m->alasan)<div class="small text-muted">"{{ $m->alasan }}"</div>@endif
                <form method="POST" action="{{ route($rp . 'putuskan', $m->id) }}" class="d-flex flex-wrap gap-2 mt-2">
                    @csrf
                    <input type="text" name="catatan" class="form-control form-control-sm" maxlength="255" style="max-width: 260px" placeholder="catatan (wajib bila tolak)" aria-label="Catatan untuk {{ $nama[$m->user_id] ?? '' }}">
                    <button name="keputusan" value="setujui" class="btn btn-sm btn-success">Izinkan</button>
                    <button name="keputusan" value="tolak" class="btn btn-sm btn-outline-danger">Tolak</button>
                </form>
            </div>
        @endforeach
    </div>
</div>
@endif

<form method="POST" action="{{ route($rp . 'simpan') }}" id="formJadwalKantor">
@csrf
<input type="hidden" name="dari" value="{{ $tanggal->toDateString() }}">
<div class="card mb-3">
    <div class="card-header d-flex flex-wrap gap-2 align-items-center">
        <a class="btn btn-sm btn-outline-secondary" href="{{ $nav($tanggal->copy()->subDay()) }}" aria-label="Hari sebelumnya">‹</a>
        <input type="date" value="{{ $tanggal->toDateString() }}" class="form-control form-control-sm w-auto" aria-label="Pilih tanggal" onchange="if (this.value) location.href = @js(route($indeks)) + '?tanggal=' + this.value">
        <a class="btn btn-sm btn-outline-secondary" href="{{ $nav($tanggal->copy()->addDay()) }}" aria-label="Hari berikutnya">›</a>
        <span class="small text-muted">{{ $tanggal->translatedFormat('l, d F Y') }}</span>
    </div>
    <div class="list-group list-group-flush">
        @forelse ($urut as $u)
            @php
                $k = $keadaan[$u->id];
                $diri = $pic && (int) $u->id === $saya;
                $lain = $pic && $k['area'] && $k['area']->id !== $kantor->id;
                $tutup = $k['kunci'] !== null || $diri;
            @endphp
            <label class="list-group-item d-flex gap-3 align-items-start {{ $tutup ? 'text-muted' : '' }}">
                <input class="form-check-input mt-1" type="checkbox" name="user_id[]" value="{{ $u->id }}" @disabled($tutup) @checked(! $tutup && in_array((string) $u->id, (array) old('user_id', []), true))
                    data-nama="{{ $u->name }}" @if ($k['area']) data-area="{{ $k['area']->id }}" data-kantor="{{ $k['area']->nama }}" @endif>
                <span class="flex-grow-1">
                    <span class="fw-semibold">{{ $u->name }}</span>
                    <span class="d-block small">{{ $k['label'] }} {{ $k['jam'] }}
                        @if ($k['area'])<span class="badge bg-label-{{ $lain ? 'warning' : 'success' }}">{{ $k['area']->nama }}</span>@endif
                        @if ($k['oleh'])<span class="text-muted">dijadwalkan {{ $k['oleh'] }}</span>@endif</span>
                    @if ($diri)<span class="d-block small">Jadwal Anda sendiri diatur admin magang.</span>
                    @elseif ($k['kunci'])<span class="d-block small">Tidak bisa diubah: {{ strtolower($k['kunci']) }}.</span>
                    @elseif ($lain)<span class="d-block small text-warning">{{ $kuasa ? 'Bisa langsung diambil alih.' : 'Perlu izin ' . $k['area']->nama . '.' }}</span>@endif
                </span>
            </label>
        @empty
            <div class="list-group-item text-muted">Belum ada anak magang aktif.</div>
        @endforelse
    </div>
</div>

@if ($lewat)
    <div class="alert alert-secondary small">Tanggal ini sudah lewat, hanya bisa dilihat.</div>
@elseif ($shift->isEmpty())
    <div class="alert alert-warning small">Belum ada shift kerja aktif. Minta admin Skytama menambahkannya.</div>
@elseif ($anak->isNotEmpty())
<div class="card mb-3">
    <div class="card-header pb-2"><h6 class="mb-0">Jadwalkan yang dicentang</h6></div>
    <div class="card-body">
        <div class="row g-3">
            @unless ($pic)
            <div class="col-md-4">
                <label class="form-label small mb-1" for="jkKantor">Kantor</label>
                <select name="kantor_id" id="jkKantor" class="form-select form-select-sm">
                    @foreach ($daftarKantor as $a)<option value="{{ $a->id }}" @selected((int) old('kantor_id') === $a->id)>{{ $a->nama }}</option>@endforeach
                </select>
            </div>
            @endunless
            <div class="col-md-4">
                <label class="form-label small mb-1" for="jkNilai">Shift</label>
                <select name="nilai" id="jkNilai" class="form-select form-select-sm">
                    @foreach ($shift as $s)<option value="shift:{{ $s->id }}" @selected(old('nilai') === 'shift:' . $s->id)>{{ $s->nama }} {{ substr($s->jam_mulai, 0, 5) }}–{{ substr($s->jam_selesai, 0, 5) }}</option>@endforeach
                    <option value="libur" @selected(old('nilai') === 'libur')>Tidak masuk</option>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label small mb-1" for="jkSampai">Sampai tanggal (opsional)</label>
                <input type="date" name="sampai" id="jkSampai" class="form-control form-control-sm" min="{{ $tanggal->toDateString() }}" value="{{ old('sampai') }}">
            </div>
            <div class="col-12 d-none" id="jkHari">
                <div class="small mb-1">Hanya hari (kosong = semua hari)</div>
                @foreach ($hariNama as $no => $h)
                    <div class="form-check form-check-inline"><input class="form-check-input" type="checkbox" name="hari[]" value="{{ $no }}" id="jkHari{{ $no }}" @checked(in_array((string) $no, (array) old('hari', []), true))><label class="form-check-label small" for="jkHari{{ $no }}">{{ $h }}</label></div>
                @endforeach
            </div>
            @if (! $kuasa)
            <div class="col-12">
                <label class="form-label small mb-1" for="jkAlasan">Alasan bila perlu izin kantor lain (opsional)</label>
                <input type="text" name="alasan" id="jkAlasan" class="form-control form-control-sm" maxlength="255" value="{{ old('alasan') }}" placeholder="mis. kekurangan orang untuk pasang baru">
            </div>
            @endif
        </div>
        @if ($errors->any())<div class="text-danger small mt-2">{{ $errors->first() }}</div>@endif
        <button class="btn btn-primary btn-sm mt-3">Simpan jadwal</button>
    </div>
</div>
@endif
</form>

@if ($izinSaya->isNotEmpty())
<div class="card mb-3">
    <div class="card-header pb-2"><h6 class="mb-0">Permintaan kantor Anda</h6></div>
    <div class="card-body pt-0">
        @foreach ($izinSaya as $m)
            @php [$l, $w] = \App\Models\JadwalKantorIzin::STATUS[$m->status]; @endphp
            <div class="border-top py-2 d-flex flex-wrap gap-2 align-items-center">
                <div class="me-auto"><strong>{{ $nama[$m->user_id] ?? '' }}</strong> dari {{ $daftarKantor->get($m->dari_area_id)->nama ?? '' }}
                    <div class="small">{{ $m->labelTanggal() }} · {{ $m->shift->nama ?? '' }}@if ($m->catatan_putus) · {{ $m->catatan_putus }}@endif</div></div>
                <span class="badge bg-label-{{ $w }}">{{ $l }}</span>
                @if ($m->status === 'menunggu')
                    <form method="POST" action="{{ route($rp . 'batal', $m->id) }}">@csrf<button class="btn btn-sm btn-link text-danger p-0">batalkan</button></form>
                @endif
            </div>
        @endforeach
    </div>
</div>
@endif
@endsection

@section('js')
<script>
(function () {
    const f = document.getElementById('formJadwalKantor'), sampai = document.getElementById('jkSampai'), hari = document.getElementById('jkHari');
    if (!f || !sampai) return;
    const cek = () => hari.classList.toggle('d-none', !sampai.value || sampai.value === f.dari.value);
    sampai.addEventListener('change', cek); cek();
    f.addEventListener('submit', e => {
        const tujuan = f.kantor_id ? f.kantor_id.value : @js((string) ($kantor->id ?? ''));
        const lain = [...f.querySelectorAll('input[name="user_id[]"]:checked')].filter(c => c.dataset.area && c.dataset.area !== tujuan);
        if (!lain.length || f.nilai.value === 'libur') return;
        const daftar = lain.map(c => c.dataset.nama + ' (' + c.dataset.kantor + ')').join(', ');
        if (!confirm(daftar + @js($kuasa ? ' sudah dijadwalkan di kantor lain. Ambil alih?' : ' sudah dijadwalkan di kantor lain. Kirim permintaan izin?'))) e.preventDefault();
    });
})();
</script>
@endsection
