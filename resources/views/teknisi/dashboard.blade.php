@extends('layouts.app_sneat')

@section('title', 'Beranda')

@section('content')
@include('modal_himbauan')
@php
    $jamKini = now()->hour;
    $salam = $jamKini < 4 ? 'Selamat malam' : ($jamKini < 11 ? 'Selamat pagi' : ($jamKini < 15 ? 'Selamat siang' : ($jamKini < 18 ? 'Selamat sore' : 'Selamat malam')));
    $absen = $hariIni['absen'] ?? null;
    $aksiAbsen = in_array($absen['aksi'] ?? null, ['masuk', 'pulang'], true) ? $absen['aksi'] : null;
@endphp

<div class="bt">
    <div class="row g-3 mb-3">
        {{-- ===== Hari ini: shift berjalan, absen, aksi cepat ===== --}}
        <div class="{{ $perlu ? 'col-xl-8' : 'col-12' }}">
            <section class="bt-hari h-100" aria-label="Hari ini">
                <div class="d-flex justify-content-between align-items-start gap-3">
                    <div>
                        <div class="bt-tanggal">{{ now()->locale('id')->translatedFormat('l, j F Y') }}</div>
                        <h4 class="mb-0">{{ $salam }}, {{ $userName }}</h4>
                    </div>
                    @if ($aksiAbsen)
                        <a href="{{ route('absen-saya.index') }}" class="btn btn-light flex-shrink-0"><i class="bx bx-fingerprint me-1"></i>Absen {{ $aksiAbsen }}</a>
                    @endif
                </div>

                @if ($hariIni && $hariIni['mulai'])
                    <div class="bt-shift" data-mulai="{{ $hariIni['mulai']->getTimestamp() }}" data-selesai="{{ $hariIni['selesai']->getTimestamp() }}" data-kini="{{ now()->getTimestamp() }}">
                        <div class="d-flex flex-wrap justify-content-between align-items-baseline column-gap-3">
                            <span class="text-nowrap">{{ $hariIni['label'] }}</span>
                            <strong class="text-nowrap" data-sisa></strong>
                        </div>
                        <div class="bt-jalur" aria-hidden="true"><span data-isi></span></div>
                        @if ($absen && $absen['masuk'])
                            <div class="bt-kecil">Absen masuk {{ $absen['masuk']->format('H:i') }}{{ $absen['pulang'] ? ', pulang ' . $absen['pulang']->format('H:i') : '' }}</div>
                        @elseif ($aksiAbsen === 'masuk')
                            <div class="bt-kecil">Anda belum absen masuk</div>
                        @endif
                    </div>
                @elseif ($hariIni && $hariIni['label'])
                    <div class="bt-shift"><strong>{{ $hariIni['label'] }}</strong><div class="bt-kecil">Tidak ada shift hari ini. Bila tetap bekerja, jamnya dihitung lembur.</div></div>
                @endif

                <nav class="bt-cepat" aria-label="Aksi cepat">
                    @php $buat = \App\Services\PengajuanWo::tombol(); @endphp
                    <a href="{{ $buat['url'] }}"><i class="bx {{ $buat['ikon'] }}"></i><span>{{ $buat['teks'] }}</span></a>
                    <a href="{{ route('laporan-gabung.index') }}"><i class="bx bx-group"></i><span>Gabung tim</span></a>
                    @if ($tugas)
                        <a href="{{ route('tugas.index') }}"><i class="bx bx-task"></i><span>Tugas</span></a>
                    @endif
                    <a href="{{ route('reimburse-saya.index') }}"><i class="bx bx-gas-pump"></i><span>Reimburse</span></a>
                </nav>
            </section>
        </div>

        {{-- ===== Perlu ditindaklanjuti: hanya muncul bila ada ===== --}}
        @if ($perlu)
            <div class="col-xl-4">
                <div class="card h-100">
                    <div class="card-body">
                        <h5 class="bt-judul">Perlu ditindaklanjuti</h5>
                        @foreach ($perlu as $p)
                            <a href="{{ $p['url'] }}" class="bt-baris">
                                <span class="avatar avatar-sm flex-shrink-0"><span class="avatar-initial rounded bg-label-{{ $p['warna'] }}"><i class="bx {{ $p['ikon'] }}"></i></span></span>
                                <span class="flex-grow-1 bt-ciut"><strong>{{ $p['judul'] }}</strong><small>{{ $p['ket'] }}</small></span>
                                <i class="bx bx-chevron-right"></i>
                            </a>
                        @endforeach
                    </div>
                </div>
            </div>
        @endif
    </div>

    <div class="row g-3">
        <div class="col-xl-8">
            {{-- ===== Tugas ===== --}}
            @if ($tugas)
                <div class="card mb-3">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <h5 class="bt-judul mb-0">Tugas saya @if ($tugas['jumlah'])<span class="badge bg-label-primary">{{ $tugas['jumlah'] }}</span>@endif</h5>
                            <a href="{{ route('tugas.index') }}" class="small">Lihat semua</a>
                        </div>
                        @forelse ($tugas['daftar'] as $w)
                            <a href="{{ route('tugas.show', $w->id) }}" class="bt-baris">
                                <span class="flex-grow-1 bt-ciut">
                                    <strong class="text-truncate">{{ $w->jenis->nama ?? 'Work order' }} · {{ $w->sasaran() }}</strong>
                                    <small class="text-truncate">{{ $w->alamatTampil() }}</small>
                                    <small class="{{ $w->terlambat() ? 'text-danger fw-semibold' : '' }}">{{ $w->jadwal ? $w->jadwal->locale('id')->translatedFormat('D, j M H:i') : 'Tanpa jadwal' }}{{ $w->terlambat() ? ' · lewat jadwal' : '' }}</small>
                                </span>
                                <span class="flex-shrink-0">{!! $w->badgeStatus() !!}</span>
                            </a>
                        @empty
                            <p class="text-muted mb-0 mt-2">Tidak ada tugas yang sedang Anda pegang.</p>
                        @endforelse
                        @if ($tugas['tersedia'])
                            <a href="{{ route('tugas.index') }}" class="bt-tersedia"><i class="bx bx-hand"></i> {{ $tugas['tersedia'] }} tugas belum diambil siapa pun</a>
                        @endif
                    </div>
                </div>
            @endif

            {{-- ===== Kinerja per periode: ganti bulan tanpa memuat ulang halaman ===== --}}
            <div class="card mb-3" id="btPeriode" aria-live="polite">
                @include('teknisi.partials.beranda_periode')
            </div>
        </div>

        <div class="col-xl-4">
            @if ($jadwal)
                <div class="card mb-3">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <h5 class="bt-judul mb-0">Jadwal 7 hari</h5>
                            <a href="{{ route('jadwal-saya.index') }}" class="small">Kalender</a>
                        </div>
                        <ul class="bt-jadwal">
                            @foreach ($jadwal as $j)
                                <li class="{{ $loop->first ? 'kini' : '' }} {{ $j['kerja'] ? '' : 'libur' }}">
                                    <span>{{ $loop->first ? 'Hari ini' : $j['tanggal']->locale('id')->translatedFormat('D, j M') }}</span>
                                    <span class="text-truncate">{{ $j['nama'] }}</span>
                                    <span>{{ $j['jam'] }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                </div>
            @endif

            <div class="row g-3 mb-3">
                @if ($kpi)
                    <div class="col-6 col-xl-12">
                        <a href="{{ route('kpi-saya.index') }}" class="card h-100 bt-tautan">
                            <div class="card-body">
                                <h5 class="bt-judul">KPI terakhir</h5>
                                <div class="bt-angka">{{ rtrim(rtrim(number_format($kpi['nilai'], 1, ',', '.'), '0'), ',') }}</div>
                                <small class="text-muted">{{ $kpi['periode']->label() }}{{ $kpi['periode']->terkunci() ? '' : ' (draf)' }}</small>
                                @if ($kpi['selisih'])
                                    <div class="small {{ $kpi['selisih'] > 0 ? 'text-success' : 'text-danger' }}">{{ $kpi['selisih'] > 0 ? '▲ naik' : '▼ turun' }} {{ str_replace('.', ',', abs($kpi['selisih'])) }} poin</div>
                                @endif
                            </div>
                        </a>
                    </div>
                @endif
                <div class="{{ $kpi ? 'col-6' : 'col-12' }} col-xl-12">
                    <a href="{{ route('reimburse-saya.index') }}" class="card h-100 bt-tautan">
                        <div class="card-body">
                            <h5 class="bt-judul">Reimburse belum cair</h5>
                            <div class="bt-angka">Rp {{ number_format($reimburse->sum('total'), 0, ',', '.') }}</div>
                            <small class="text-muted">
                                @if ($reimburse->isEmpty())
                                    Tidak ada yang menunggu
                                @else
                                    {{ collect(['diajukan' => 'diperiksa admin', 'disetujui' => 'disetujui'])->filter(fn ($t, $s) => isset($reimburse[$s]))->map(fn ($t, $s) => $reimburse[$s]->jumlah . ' ' . $t)->implode(', ') }}
                                @endif
                            </small>
                        </div>
                    </a>
                </div>
            </div>

            <div class="card mb-3">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <h5 class="bt-judul mb-0">Laporan terakhir</h5>
                        <a href="{{ route('laporan.index') }}" class="small">Lihat semua</a>
                    </div>
                    @forelse ($terakhir as $l)
                        @php $bisaUbah = in_array($l->status, ['draft', 'reject'], true) && (string) $l->user_id === (string) session('user_id'); @endphp
                        <a href="{{ $bisaUbah ? route('laporan.edit', $l->id) : route('laporan.index', ['status' => $l->status]) }}" class="bt-baris">
                            <span class="flex-grow-1 bt-ciut">
                                <strong class="text-truncate">{{ $l->keterangan_kegiatan ?: ucfirst((string) $l->jenis_kegiatan) }}</strong>
                                <small>{{ \Carbon\Carbon::parse($l->tanggal_kegiatan)->locale('id')->translatedFormat('j M') }} · {{ substr((string) $l->jam_mulai, 0, 5) }}–{{ substr((string) $l->jam_selesai, 0, 5) }}</small>
                            </span>
                            <span class="badge bg-label-{{ \App\Models\LaporanKerja::warnaStatus($l->status) }} flex-shrink-0">{{ ['draft' => 'Draft', 'pending' => 'Diperiksa', 'reject' => 'Ditolak', 'selesai' => 'Selesai', 'ditutup' => 'Ditutup'][$l->status] ?? $l->status }}</span>
                        </a>
                    @empty
                        <p class="text-muted mb-0 mt-2">Belum ada laporan. <a href="{{ $buat['url'] }}">{{ \App\Services\PengajuanWo::aktif() ? 'Ajukan WO' : 'Buat laporan pertama' }}</a></p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@section('js')
<style>
    .bt { --bt-kerja: #696cff; --bt-lembur: #eb6834; --bt-garis: var(--tm-garis, #e4e6e8); --bt-judul: var(--tm-judul, #435971); --bt-redup: var(--tm-redup, #7a838b); --bt-kartu: var(--tm-kartu, #fff); }
    html[data-tema=gelap] .bt { --bt-lembur: #d95926; }
    @media (prefers-color-scheme: dark) { html[data-tema=sistem] .bt { --bt-lembur: #d95926; } }
    .bt-judul { font-size: 1rem !important; font-weight: 600; margin-bottom: .75rem; }
    .bt-angka { font-size: 1.375rem; font-weight: 600; line-height: 1.25; color: var(--bt-judul); font-variant-numeric: tabular-nums; }
    .bt-ciut { min-width: 0; }
    .bt-ciut > * { display: block; }

    /* kartu hari ini: warna mengikuti tema pengguna, digelapkan supaya tulisan putih selalu terbaca */
    .bt-hari { border-radius: .5rem; padding: 1.25rem; color: #fff; background: #43459f; background: color-mix(in srgb, var(--bs-primary, #696cff) 52%, #171a3a); display: flex; flex-direction: column; gap: 1.1rem; }
    .bt-hari h4 { color: #fff !important; font-weight: 600 !important; font-size: 1.25rem; }
    .bt-tanggal, .bt-kecil { font-size: .8125rem; opacity: .85; }
    .bt-shift { font-size: .9375rem; }
    .bt-jalur { height: 10px; border-radius: 5px; background: rgba(255, 255, 255, .22); margin: .5rem 0; overflow: hidden; }
    .bt-jalur > span { display: block; height: 100%; width: 0; background: #fff; border-radius: 5px; transition: width .8s ease; }
    .bt-cepat { display: flex; gap: .5rem; margin-top: auto; }
    .bt-cepat a { flex: 1 1 0; min-width: 0; min-height: 64px; padding: .6rem .25rem; border-radius: .5rem; background: rgba(255, 255, 255, .13); color: #fff; text-align: center; font-size: .75rem; line-height: 1.2; transition: background .15s; }
    .bt-cepat a:hover, .bt-cepat a:focus-visible { background: rgba(255, 255, 255, .26); color: #fff; }
    .bt-cepat i { display: block; font-size: 1.4rem; margin-bottom: .25rem; }

    .bt-baris { display: flex; align-items: center; gap: .75rem; padding: .7rem 0; color: inherit; border-top: 1px solid var(--bt-garis); }
    h5 + .bt-baris, div + .bt-baris { border-top: 0; }
    .bt-baris:hover strong { color: var(--tm-utama-teks, var(--bs-primary)); }
    .bt-baris strong { font-weight: 600; color: var(--bt-judul); }
    .bt-baris small { color: var(--bt-redup); }
    .bt-baris small.text-danger { color: #d92d0f !important; }
    html[data-tema=gelap] .bt-baris small.text-danger { color: #ff8c78 !important; }
    .bt-tersedia { display: block; margin-top: .5rem; padding: .65rem .75rem; border-radius: .375rem; background: rgba(var(--bs-primary-rgb, 105, 108, 255), .1); font-weight: 500; }
    .bt-tautan { color: inherit; }
    .bt-tautan:hover { color: inherit; }

    .bt-jadwal { list-style: none; margin: 0 -.5rem; padding: 0; }
    .bt-jadwal li { display: grid; grid-template-columns: 5.25rem 1fr auto; gap: .5rem; padding: .4rem .5rem; border-radius: .375rem; font-variant-numeric: tabular-nums; }
    .bt-jadwal li.kini { background: rgba(var(--bs-primary-rgb, 105, 108, 255), .1); color: var(--bt-judul); font-weight: 600; }
    .bt-jadwal li.libur { color: var(--bt-redup); }

    .bt-ringkas { display: grid; grid-template-columns: repeat(3, 1fr); gap: .75rem; }
    .bt-ringkas > div { min-width: 0; }
    .bt-ringkas small { display: block; color: var(--bt-redup); }
    @media (max-width: 575.98px) { .bt-ringkas .bt-angka { font-size: 1.0625rem; } .bt-ringkas { gap: .5rem; } }

    .bt-grafik { position: relative; height: 180px; margin: .5rem 0 2.5rem 2rem; outline-offset: 4px; touch-action: pan-y; }
    .bt-grafik .garis { position: absolute; left: 0; right: 0; border-top: 1px solid var(--bt-garis); }
    .bt-grafik .garis span { position: absolute; right: 100%; top: -.6em; padding-right: .4rem; font-size: .75rem; line-height: 1.2; color: var(--bt-redup); white-space: nowrap; }
    .bt-batang { position: absolute; inset: 0; display: flex; }
    .bt-batang > div { flex: 1 1 0; position: relative; display: flex; flex-direction: column; justify-content: flex-end; align-items: center; gap: 2px; }
    .bt-batang > div.pilih { background: rgba(var(--bs-primary-rgb, 105, 108, 255), .1); }
    .bt-batang b { display: block; width: calc(100% - 2px); max-width: 14px; transform-origin: bottom; animation: bt-naik .45s ease-out both; }
    .bt-batang .k { background: var(--bt-kerja); }
    .bt-batang .l { background: var(--bt-lembur); }
    .bt-batang b:first-child { border-radius: 4px 4px 0 0; }
    .bt-batang time { position: absolute; top: calc(100% + .35rem); font-size: .75rem; color: var(--bt-redup); white-space: nowrap; }
    @keyframes bt-naik { from { transform: scaleY(0); } }
    .bt-kunci { display: inline-block; width: 10px; height: 10px; border-radius: 3px; margin-right: .35rem; }
    .bt-baca { min-height: 2.9em; }
    .bt-jenis { display: grid; grid-template-columns: minmax(5.5rem, auto) 1fr auto; gap: .5rem .75rem; align-items: center; }
    .bt-jenis i { display: block; height: 8px; border-radius: 0 4px 4px 0; background: var(--bt-kerja); min-width: 2px; }
    #btPeriode.memuat { opacity: .55; pointer-events: none; }
    @media (prefers-reduced-motion: reduce) { .bt-batang b { animation: none; } .bt-jalur > span { transition: none; } }
</style>
<script>
(function () {
    // ---- sisa waktu shift, dihitung dari jam server supaya jam HP yang meleset tidak berpengaruh
    const shift = document.querySelector('.bt-shift[data-mulai]');
    if (shift) {
        const mulai = +shift.dataset.mulai, selesai = +shift.dataset.selesai, awal = +shift.dataset.kini, dibuka = Date.now();
        const lama = (d) => { const m = Math.max(1, Math.ceil(d / 60)), j = Math.floor(m / 60); return [j ? j + ' jam' : '', m % 60 ? (m % 60) + ' menit' : ''].filter(Boolean).join(' '); };
        const segarkan = () => {
            const kini = awal + (Date.now() - dibuka) / 1000;
            shift.querySelector('[data-sisa]').textContent = kini < mulai ? 'Mulai ' + lama(mulai - kini) + ' lagi' : (kini < selesai ? 'Pulang ' + lama(selesai - kini) + ' lagi' : 'Shift selesai');
            shift.querySelector('[data-isi]').style.width = Math.min(100, Math.max(0, (kini - mulai) / (selesai - mulai) * 100)) + '%';
        };
        segarkan();
        setInterval(segarkan, 30000);
        document.addEventListener('visibilitychange', () => { if (!document.hidden) segarkan(); });
    }

    // ---- kartu kinerja: baca angka per hari & ganti periode
    const wadah = document.getElementById('btPeriode');
    function pasang() {
        const grafik = wadah.querySelector('.bt-grafik');
        if (grafik) {
            const kolom = Array.from(grafik.querySelectorAll('.bt-batang > div')), baca = wadah.querySelector('[data-baca]'), asal = baca.textContent;
            let ke = -1;
            const pilih = (i) => {
                if (i === ke) return;
                if (kolom[ke]) kolom[ke].classList.remove('pilih');
                ke = i;
                if (kolom[i]) kolom[i].classList.add('pilih');
                baca.textContent = kolom[i] ? kolom[i].dataset.teks : asal;
            };
            const dari = (e) => { const r = grafik.getBoundingClientRect(); pilih(Math.min(kolom.length - 1, Math.max(0, Math.floor((e.clientX - r.left) / r.width * kolom.length)))); };
            grafik.addEventListener('pointermove', dari);
            grafik.addEventListener('pointerdown', dari);
            grafik.addEventListener('pointerleave', (e) => { if (e.pointerType === 'mouse') pilih(-1); });
            grafik.addEventListener('keydown', (e) => {
                const geser = { ArrowRight: 1, ArrowLeft: -1 }[e.key];
                if (!geser) return;
                e.preventDefault();
                pilih(Math.min(kolom.length - 1, Math.max(0, ke + geser)));
            });
        }
        const bulan = wadah.querySelector('select');
        if (bulan) bulan.addEventListener('change', () => muat(bulan.value));
        wadah.querySelectorAll('a[data-periode]').forEach((a) => a.addEventListener('click', (e) => {
            if (e.ctrlKey || e.metaKey || e.shiftKey) return;
            e.preventDefault();
            muat(a.href);
        }));
    }
    async function muat(url, catat = true) {
        wadah.classList.add('memuat');
        try {
            const r = await fetch(url, { headers: { Accept: 'text/html' } });
            const baru = r.ok && new DOMParser().parseFromString(await r.text(), 'text/html').getElementById('btPeriode');
            if (!baru) throw new Error('gagal');
            wadah.innerHTML = baru.innerHTML;
            if (catat) history.pushState({}, '', url);
            pasang();
            wadah.classList.remove('memuat');
        } catch (e) {
            window.location.href = url; // sesi habis / jaringan putus: buka seperti biasa
        }
    }
    window.addEventListener('popstate', () => muat(window.location.href, false));
    pasang();
})();
</script>
@endsection
