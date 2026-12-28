@extends('layouts.app_sneat_admin')

@section('title', 'Dashboard')

@section('content')
    @include('modal_himbauan')

    @php
        $gayaBaru = \App\Services\Tema::gayaBaru(); // tampilan baru: grafik & kartu, lihat public/css/tampilan-baru.css
        $p = $periode;
        $teksPeriode = \App\Services\PeriodeKerja::teks(\App\Services\PeriodeKerja::mulai($p['bulan'], \App\Services\PeriodeKerja::ADMIN));
        $judulChart = [
            'laporan' => 'Tren laporan kerja selesai',
            'kinerja' => 'Kinerja teknisi teratas',
            'work_order' => 'Status work order',
            'gangguan' => 'Gangguan jaringan',
            'tagihan' => 'Tagihan dibayar vs belum',
            'pembayaran' => 'Pembayaran masuk',
            'reimburse' => 'Reimburse BBM',
            'absensi' => 'Kehadiran (absensi)',
        ];
        // lebar kolom tiap chart di layar besar
        $lebar = ['laporan' => 'col-xl-8', 'kinerja' => 'col-xl-4', 'work_order' => 'col-xl-4', 'gangguan' => 'col-xl-8',
            'tagihan' => 'col-xl-6', 'pembayaran' => 'col-xl-6', 'reimburse' => 'col-xl-6', 'absensi' => 'col-xl-6'];
    @endphp

    {{-- ====== kepala + filter periode (satu baris) ====== --}}
    <div class="card mb-4 dash-kepala">
        <div class="card-body">
            <div class="d-flex flex-wrap align-items-start justify-content-between gap-3 {{ $gayaBaru ? 'dash-sambut flex-xl-column' : '' }}">
                @if ($gayaBaru)<img src="{{ asset('sneat/assets/img/illustrations/man-with-laptop-light.png') }}" alt="" class="gambar" loading="lazy">@endif
                <div>
                    <h4 class="mb-1">Dashboard</h4>
                    <p class="mb-0 text-muted">
                        Halo, {{ $userName }}. Ringkasan <strong data-periode-label>{{ $awal['periode']['label'] }}</strong>
                        (<span data-periode-rentang>{{ \Carbon\Carbon::parse($awal['periode']['dari'])->translatedFormat('j M Y') }} – {{ \Carbon\Carbon::parse($awal['periode']['sampai'])->translatedFormat('j M Y') }}</span>),
                        dibanding periode sebelumnya.
                    </p>
                </div>
                <div class="d-flex gap-2">
                    @if (punyaIzin('laporan.approve'))
                        <a href="{{ route('laporan-admin.create') }}" class="btn btn-sm btn-outline-primary"><i class="bx bx-check-double me-1"></i>Approval laporan</a>
                    @endif
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-segarkan title="Ambil data terbaru (data disimpan sementara 2 menit)">
                        <i class="bx bx-refresh"></i><span class="d-none d-sm-inline ms-1">Muat ulang</span>
                    </button>
                </div>
            </div>

            <form id="formFilterDashboard" action="{{ route('admin.index') }}" method="GET" class="row g-2 align-items-end {{ $gayaBaru ? 'dash-saring pt-2 mt-3' : 'mt-2' }}">
                <div class="col-12 col-lg-auto">
                    <label class="form-label mb-1 small">Periode</label>
                    <div class="btn-group btn-group-sm flex-wrap dash-periode" role="group" aria-label="Pilih periode">
                        @foreach (\App\Services\DashboardAnalitik::PERIODE as $kode => $label)
                            <input type="radio" class="btn-check" name="periode" id="periode_{{ $kode }}" value="{{ $kode }}" @checked($p['kode'] === $kode) autocomplete="off">
                            <label class="btn btn-outline-primary" for="periode_{{ $kode }}">{{ $kode === 'siklus' ? 'Periode ' . $teksPeriode : $label }}</label>
                        @endforeach
                    </div>
                </div>
                <div class="col-6 col-md-3 col-lg-auto" data-hanya="siklus">
                    <label for="bulan" class="form-label mb-1 small">Bulan periode</label>
                    <div class="input-group input-group-sm">
                        <select name="bulan" id="bulan" class="form-select form-select-sm">
                            @for ($i = 1; $i <= 12; $i++)
                                <option value="{{ $i }}" @selected($p['bulan']->month == $i)>{{ \Carbon\Carbon::create(null, $i, 1)->translatedFormat('F') }}</option>
                            @endfor
                        </select>
                        <select name="tahun" id="tahun" class="form-select form-select-sm">
                            @for ($y = date('Y') - 5; $y <= date('Y') + 1; $y++)
                                <option value="{{ $y }}" @selected($p['bulan']->year == $y)>{{ $y }}</option>
                            @endfor
                        </select>
                    </div>
                </div>
                <div class="col-6 col-md-3 col-lg-auto" data-hanya="rentang">
                    <label for="dari" class="form-label mb-1 small">Dari</label>
                    <input type="date" name="dari" id="dari" class="form-control form-control-sm" value="{{ $p['dari']->toDateString() }}">
                </div>
                <div class="col-6 col-md-3 col-lg-auto" data-hanya="rentang">
                    <label for="sampai" class="form-label mb-1 small">Sampai</label>
                    <input type="date" name="sampai" id="sampai" class="form-control form-control-sm" value="{{ $p['sampai']->toDateString() }}">
                </div>
                <div class="col-6 col-md-3 col-lg-auto">
                    <label for="report" class="form-label mb-1 small">Jenis laporan</label>
                    <select name="report" id="report" class="form-select form-select-sm">
                        <option value="semua" @selected($jenisReport === 'semua')>Semua</option>
                        @foreach (\App\Services\DashboardAnalitik::JENIS_LAPORAN as $nilai => $label)
                            <option value="{{ $nilai }}" @selected($jenisReport === $nilai)>{{ $label }}{{ $nilai === 'mitra' ? ' (semua)' : '' }}</option>
                        @endforeach
                        <optgroup label="Mitra per jenis pekerjaan">
                            @foreach (\App\Models\LaporanKerja::JENIS_MITRA as $nilai => $label)
                                <option value="mitra:{{ $nilai }}" @selected($jenisReport === 'mitra:' . $nilai)>Mitra · {{ $label }}</option>
                            @endforeach
                            <option value="mitra:kosong" @selected($jenisReport === 'mitra:kosong')>Mitra · Belum ditentukan</option>
                        </optgroup>
                    </select>
                </div>
                <div class="col-auto" data-hanya="rentang">
                    <button type="submit" class="btn btn-sm btn-primary">Terapkan</button>
                </div>
                <noscript><div class="col-auto"><button type="submit" class="btn btn-sm btn-primary">Terapkan</button></div></noscript>
            </form>
        </div>
    </div>

    {{-- ====== kartu ringkasan ====== --}}
    <div class="row g-3 mb-4" id="dashRingkasan" aria-live="polite">
        @include('admin.partials.dashboard_kartu', ['ringkasan' => $awal['ringkasan']])
    </div>

    {{-- ====== chart, hanya bagian yang diizinkan ====== --}}
    <div class="row g-4" id="dashChart">
        @foreach ($bagian as $b)
            <div class="col-12 {{ $lebar[$b] ?? 'col-xl-6' }}" data-bagian="{{ $b }}">
                <div class="card h-100">
                    <div class="card-header d-flex align-items-start justify-content-between pb-1">
                        <div>
                            <h5 class="card-title mb-1">{{ $judulChart[$b] ?? $b }}</h5>
                            <small class="text-muted" data-keterangan></small>
                        </div>
                    </div>
                    <div class="card-body pt-2">
                        <div class="dash-chart" data-chart="{{ $b }}"></div>
                        <div class="dash-kosong text-center text-muted py-4 d-none" data-kosong>
                            <i class="bx bx-bar-chart-alt-2 fs-1 d-block mb-1 opacity-50"></i>
                            Belum ada data pada periode ini.
                        </div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <p class="text-muted small mt-3 mb-0">
        <i class="bx bx-info-circle"></i>
        Data diambil <span data-dibuat>{{ $awal['dibuat'] }}</span> dan disimpan sementara 2 menit. Arahkan kursor ke chart untuk melihat angka, klik untuk membuka daftarnya.
    </p>
@endsection

@section('js')
<link rel="stylesheet" href="{{ asset('sneat') }}/assets/vendor/libs/apex-charts/apex-charts.css" />
<style>
    .dash-kartu { transition: box-shadow .15s ease, transform .15s ease; }
    a.dash-kartu:hover { transform: translateY(-2px); box-shadow: 0 .25rem 1rem rgba(var(--bs-primary-rgb),.18); }
    .dash-kartu .dash-nilai { font-size: 1.35rem; font-weight: 600; color: var(--tm-judul, #384551); line-height: 1.2; }
    .dash-chart { min-height: 300px; }
    .dash-memuat { opacity: .55; pointer-events: none; transition: opacity .15s; }
    .dash-periode .btn { white-space: nowrap; }
    .dash-tabel td, .dash-tabel th { padding-top: .45rem; padding-bottom: .45rem; }
    .dash-bar { height: 6px; border-radius: 3px; background: rgba(var(--bs-primary-rgb),.16); }
    .dash-bar > span { display: block; height: 100%; border-radius: 3px; background: var(--bs-primary); }
    @media (max-width: 575.98px) {
        .dash-chart { min-height: 260px; }
        .dash-periode { width: 100%; }
        .dash-periode .btn { flex: 1 1 auto; font-size: .75rem; padding: .3rem .4rem; }
    }
</style>
<script src="{{ asset('sneat') }}/assets/vendor/libs/apex-charts/apexcharts.js"></script>
<script>
(function () {
    const URL_DATA = @json(route('dashboard.data'));
    const URL_HALAMAN = @json(route('admin.index'));
    const form = document.getElementById('formFilterDashboard');
    const c = (window.config && config.colors) || {};
    // warna status Sneat; warna jenis laporan tetap per jenis (tidak bergeser saat filter)
    const WARNA = {
        primary: c.primary || '#696cff', success: c.success || '#71dd37', info: c.info || '#03c3ec',
        warning: c.warning || '#ffab00', danger: c.danger || '#ff3e1d', secondary: c.secondary || '#8592a3', dark: c.dark || '#233446',
    };
    const WARNA_JENIS = { pemasangan: '#696cff', perbaikan: '#ff8a3d', pemutusan: '#8592a3', migrasi: '#03c3ec', mitra: '#71b839', '': '#c3c9d0' };
    const teks = c.headingColor || '#566a7f', sumbu = c.axisColor || '#a1acb8', garis = c.borderColor || '#eceef1';
    const grafik = {};
    const BARU = @json($gayaBaru);

    const rupiah = (n) => 'Rp ' + Math.round(n || 0).toLocaleString('id-ID');
    const ringkas = (n) => {
        const a = Math.abs(n);
        if (a >= 1e9) return (n / 1e9).toLocaleString('id-ID', { maximumFractionDigits: 1 }) + ' M';
        if (a >= 1e6) return (n / 1e6).toLocaleString('id-ID', { maximumFractionDigits: 1 }) + ' jt';
        if (a >= 1e3) return (n / 1e3).toLocaleString('id-ID', { maximumFractionDigits: 0 }) + ' rb';
        return Math.round(n).toLocaleString('id-ID');
    };
    const angka = (n) => (n || 0).toLocaleString('id-ID');

    let dasar = (tinggi) => ({
        chart: { height: tinggi || 300, fontFamily: 'Public Sans, sans-serif', foreColor: sumbu, toolbar: { show: false }, zoom: { enabled: false },
            animations: { enabled: true, speed: 350 } },
        grid: { borderColor: garis, strokeDashArray: 4, padding: { top: -10, left: 4, right: 8 } },
        dataLabels: { enabled: false },
        legend: { position: 'top', horizontalAlign: 'left', fontSize: '13px', labels: { colors: teks }, markers: { width: 10, height: 10, radius: 3 }, itemMargin: { horizontal: 8 } },
        xaxis: { axisBorder: { show: false }, axisTicks: { show: false }, labels: { style: { fontSize: '12px' }, hideOverlappingLabels: true, rotate: -45, rotateAlways: false } },
        tooltip: { theme: 'light', shared: true, intersect: false },
    });

    if (BARU) {
        // tampilan baru: batang ramping membulat, legenda titik, sumbu tipis
        const lama = dasar;
        dasar = (tinggi) => {
            const o = lama(tinggi);
            o.grid.strokeDashArray = 8;
            o.legend.markers = { width: 8, height: 8, radius: 12, offsetX: -3 };
            o.legend.itemMargin = { horizontal: 10 };
            o.states = { hover: { filter: { type: 'lighten', value: 0.04 } }, active: { filter: { type: 'none' } } };
            return o;
        };
    }
    const kartuWarna = () => getComputedStyle(document.documentElement).getPropertyValue('--tm-kartu').trim() || '#fff';

    const buka = (url) => { if (url) window.location.href = url; };

    function gambar(kunci, opsi) {
        const el = document.querySelector('[data-chart="' + kunci + '"]');
        if (!el) return;
        if (grafik[kunci]) { grafik[kunci].destroy(); delete grafik[kunci]; }
        el.innerHTML = '';
        grafik[kunci] = new ApexCharts(el, opsi);
        grafik[kunci].render();
    }

    function kosong(kunci, ya) {
        const kolom = document.querySelector('[data-bagian="' + kunci + '"]');
        if (!kolom) return;
        kolom.querySelector('[data-kosong]').classList.toggle('d-none', !ya);
        kolom.querySelector('[data-chart]').classList.toggle('d-none', ya);
    }

    function totalSeri(seri) { return (seri || []).reduce((t, s) => t + s.data.reduce((a, b) => a + (+b || 0), 0), 0); }

    function batangBertumpuk(kunci, d, opsiTambahan) {
        const o = dasar();
        Object.assign(o.chart, { type: 'bar', stacked: true });
        o.series = d.seri.map(s => ({ name: s.nama, data: s.data }));
        o.colors = d.seri.map(s => s.jenis !== undefined ? (WARNA_JENIS[s.jenis] || WARNA_JENIS['']) : (WARNA[s.warna] || WARNA.secondary));
        o.plotOptions = { bar: { columnWidth: d.label.length > 20 ? '70%' : '45%', borderRadius: 3, borderRadiusApplication: 'end', borderRadiusWhenStacked: 'last' } };
        o.stroke = { show: true, width: 1, colors: ['#fff'] }; // celah tipis antarsegmen
        if (BARU) {
            // lebar batang kira-kira 10px berapa pun jumlah harinya
            const lebar = (document.querySelector('[data-chart="' + kunci + '"]') || {}).clientWidth || 600;
            const persen = Math.round(Math.min(70, Math.max(12, 1200 / (lebar / Math.max(1, d.label.length)))));
            o.plotOptions.bar = { columnWidth: persen + '%', borderRadius: 4, startingShape: d.seri.length < 2 ? 'flat' : 'rounded', endingShape: 'rounded' }; // opsi ApexCharts 3.28
            o.stroke = { show: true, width: d.seri.length < 2 ? 0 : 2, colors: [kartuWarna()] };
        }
        o.xaxis.categories = d.label;
        o.yaxis = { labels: { formatter: (v) => ringkas(v) }, forceNiceScale: true, min: 0 };
        o.tooltip.y = { formatter: (v) => angka(v) };
        if (d.seri.length < 2) o.legend.show = false;
        return Object.assign(o, opsiTambahan || {});
    }

    const penggambar = {
        laporan(d) {
            const o = batangBertumpuk('laporan', d);
            if (BARU && window.innerWidth >= 1200) o.chart.height = 350; // sejajar dengan daftar teknisi di sebelahnya
            o.chart.events = { dataPointSelection: (e, ctx, cfg) => {
                const url = (d.tautan || [])[cfg.dataPointIndex];
                const jenis = (d.seri[cfg.seriesIndex] || {}).jenis;
                buka(url && jenis ? url + '&jenis=' + encodeURIComponent(jenis) : url);
            } };
            o.tooltip.y = { formatter: (v) => angka(v) + ' laporan' };
            return o;
        },
        gangguan(d) {
            const o = batangBertumpuk('gangguan', d);
            o.chart.events = { dataPointSelection: () => buka(d.tautan_umum) };
            o.tooltip.y = { formatter: (v) => angka(v) + ' kejadian' };
            return o;
        },
        absensi(d) {
            const o = batangBertumpuk('absensi', d);
            o.chart.events = { dataPointSelection: () => buka(d.tautan_umum) };
            o.tooltip.y = { formatter: (v) => angka(v) + ' orang' };
            return o;
        },
        tagihan(d) {
            const o = batangBertumpuk('tagihan', d);
            o.yaxis.labels.formatter = (v) => ringkas(v);
            o.tooltip.y = { formatter: (v) => rupiah(v) };
            o.chart.events = { dataPointSelection: () => buka(d.tautan_umum) };
            return o;
        },
        reimburse(d) {
            const o = batangBertumpuk('reimburse', d);
            o.tooltip.y = { formatter: (v) => rupiah(v) };
            o.chart.events = { dataPointSelection: (e, ctx, cfg) => buka((d.tautan_status || {})[(d.seri[cfg.seriesIndex] || {}).status]) };
            return o;
        },
        pembayaran(d) {
            const o = batangBertumpuk('pembayaran', d); // batang: hari tanpa pembayaran tetap terbaca 0, tidak ada lonjakan palsu
            o.yaxis.labels.formatter = (v) => ringkas(v);
            o.tooltip.y = { formatter: (v) => rupiah(v) };
            o.chart.events = { dataPointSelection: () => buka(d.tautan_umum) };
            if (BARU) {
                // hari dengan pembayaran terbesar ditonjolkan, sisanya pucat
                const nilai = (d.seri[0] || { data: [] }).data, maks = Math.max(...nilai);
                o.colors = nilai.map(v => v === maks ? WARNA.success : '#71dd3759');
                o.plotOptions.bar.distributed = true;
                o.legend.show = false;
            }
            return o;
        },
        work_order(d) {
            const isi = d.irisan.filter(i => i.nilai > 0);
            const o = dasar(310);
            o.chart.type = 'donut';
            o.series = isi.map(i => i.nilai);
            o.labels = isi.map(i => i.nama);
            o.colors = isi.map(i => WARNA[i.warna] || WARNA.secondary);
            o.stroke = { width: 2, colors: ['#fff'] };
            if (BARU) o.stroke = { width: 5, colors: [kartuWarna()] };
            o.legend = Object.assign(o.legend, { position: 'bottom', horizontalAlign: 'center' });
            o.plotOptions = { pie: { donut: { size: BARU ? '76%' : '68%', labels: { show: true,
                value: { fontSize: '1.4rem', color: teks, formatter: (v) => angka(+v) },
                total: { show: true, label: 'Dibuat', color: sumbu, formatter: (w) => angka(w.globals.seriesTotals.reduce((a, b) => a + b, 0)) } } } } };
            o.tooltip = { y: { formatter: (v) => angka(v) + ' WO' } };
            o.chart.events = { dataPointSelection: (e, ctx, cfg) => buka((isi[cfg.dataPointIndex] || {}).tautan) };
            delete o.xaxis; delete o.grid;
            return isi.length ? o : null;
        },
    };

    function gambarKinerja(d) {
        const el = document.querySelector('[data-chart="kinerja"]');
        if (!el) return;
        if (!d.baris.length) { kosong('kinerja', true); return; }
        kosong('kinerja', false);
        const maks = Math.max(...d.baris.map(b => b.jam), 1);
        if (BARU) {
            const warna = ['primary', 'success', 'info', 'warning', 'danger', 'secondary'];
            el.innerHTML = d.baris.map((b, i) => {
                const selisih = b.jam - b.jam_lalu, naik = selisih >= 0;
                const inisial = String(b.nama || '?').trim().split(/\s+/).slice(0, 2).map(k => k[0]).join('');
                const nama = b.tautan ? '<a class="text-body fw-semibold" href="' + b.tautan + '">' + escapeHtml(b.nama) + '</a>' : '<span class="fw-semibold">' + escapeHtml(b.nama) + '</span>';
                return '<div class="dash-orang"><span class="avatar"><span class="avatar-initial rounded-circle bg-label-' + warna[i % warna.length] + '">' + escapeHtml(inisial) + '</span></span>'
                    + '<div class="flex-grow-1 min-w-0"><div class="d-flex justify-content-between gap-2"><span class="text-truncate">' + nama + '</span><span class="text-nowrap fw-semibold">' + b.jam.toLocaleString('id-ID') + ' j</span></div>'
                    + '<div class="dash-bar my-1"><span style="width:' + Math.max(3, b.jam / maks * 100) + '%"></span></div>'
                    + '<div class="d-flex justify-content-between"><small class="text-muted">' + b.laporan + ' laporan</small><small class="' + (b.jam_lalu ? (naik ? 'text-success' : 'text-danger') : 'text-muted') + '">'
                    + (b.jam_lalu ? '<i class="bx bx-chevron-' + (naik ? 'up' : 'down') + '"></i>' + Math.abs(selisih).toLocaleString('id-ID', { maximumFractionDigits: 1 }) + ' j' : 'baru') + '</small></div></div></div>';
            }).join('');
            return;
        }
        const baris = d.baris.map((b, i) => {
            const selisih = b.jam - b.jam_lalu;
            const panah = b.jam_lalu ? (selisih >= 0 ? '<span class="text-success">▲ ' : '<span class="text-danger">▼ ') + Math.abs(selisih).toLocaleString('id-ID', { maximumFractionDigits: 1 }) + ' j</span>' : '<span class="text-muted">baru</span>';
            const nama = b.tautan ? '<a href="' + b.tautan + '">' + escapeHtml(b.nama) + '</a>' : escapeHtml(b.nama);
            return '<tr><td class="text-muted" style="width:1.5rem">' + (i + 1) + '</td><td><div class="fw-semibold text-truncate" style="max-width:11rem">' + nama + '</div>'
                + '<div class="dash-bar mt-1" title="' + b.jam + ' jam"><span style="width:' + Math.max(3, b.jam / maks * 100) + '%"></span></div></td>'
                + '<td class="text-end text-nowrap"><div class="fw-semibold">' + b.jam.toLocaleString('id-ID') + ' j</div><small>' + panah + '</small></td>'
                + '<td class="text-end text-muted text-nowrap"><small>' + b.laporan + ' lap.</small></td></tr>';
        }).join('');
        el.innerHTML = '<div class="table-responsive"><table class="table table-borderless dash-tabel mb-0"><caption class="visually-hidden">Jam kerja per teknisi</caption><tbody>' + baris + '</tbody></table></div>';
    }

    function escapeHtml(s) { const d = document.createElement('div'); d.textContent = s == null ? '' : s; return d.innerHTML; }

    /** Garis kecil di kartu ringkasan, dari data grafik yang sama (tanpa permintaan tambahan). */
    function garisKartu(chart) {
        Object.entries({ laporan_selesai: 'laporan', gangguan: 'gangguan', pembayaran_masuk: 'pembayaran', reimburse_disetujui: 'reimburse' }).forEach(([kartu, kunci]) => {
            const badan = document.querySelector('[data-kartu-dash="' + kartu + '"] .card-body');
            const seri = ((chart || {})[kunci] || {}).seri;
            if (!badan || !seri || !seri.length) return;
            const jumlah = seri[0].data.map((_, i) => seri.reduce((t, s) => t + (+s.data[i] || 0), 0)), maks = Math.max(...jumlah);
            if (jumlah.length < 2 || !maks) return;
            const titik = jumlah.map((v, i) => (i / (jumlah.length - 1) * 100).toFixed(1) + ',' + (38 - v / maks * 34).toFixed(1)).join(' L');
            const ikon = badan.querySelector('.avatar-initial');
            badan.insertAdjacentHTML('beforeend', '<svg class="dash-garis" viewBox="0 0 100 40" preserveAspectRatio="none" aria-hidden="true"><path d="M0,40 L' + titik + ' L100,40 Z" fill="currentColor" opacity=".12"/><path d="M' + titik + '"/></svg>');
            badan.lastElementChild.style.color = getComputedStyle(ikon).color;
        });
    }

    function terapkan(data) {
        if (BARU) garisKartu(data.chart);
        document.querySelector('[data-periode-label]').textContent = data.periode.label;
        const f = (t) => new Date(t + 'T00:00:00').toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' });
        document.querySelector('[data-periode-rentang]').textContent = f(data.periode.dari) + ' – ' + f(data.periode.sampai);
        document.querySelector('[data-dibuat]').textContent = data.dibuat;

        document.querySelectorAll('[data-bagian]').forEach(kolom => {
            const kunci = kolom.dataset.bagian;
            const d = (data.chart || {})[kunci];
            kolom.classList.toggle('d-none', !d);
            if (!d) return;
            kolom.querySelector('[data-keterangan]').textContent = d.keterangan || '';
            if (kunci === 'kinerja') { gambarKinerja(d); return; }
            const opsi = penggambar[kunci] ? penggambar[kunci](d) : null;
            const tanpaData = !opsi || !!(d.seri && totalSeri(d.seri) === 0); // harus boolean: toggle(…, undefined) membalik kelas
            kosong(kunci, tanpaData);
            if (!tanpaData) gambar(kunci, opsi);
        });
    }

    function parameter() {
        const fd = new FormData(form);
        const p = new URLSearchParams();
        const kode = fd.get('periode') || 'siklus';
        p.set('periode', kode);
        if (kode === 'siklus') { p.set('bulan', fd.get('bulan')); p.set('tahun', fd.get('tahun')); }
        if (kode === 'rentang') { p.set('dari', fd.get('dari')); p.set('sampai', fd.get('sampai')); }
        if ((fd.get('report') || 'semua') !== 'semua') p.set('report', fd.get('report'));
        return p;
    }

    function aturIsian() {
        const kode = (form.querySelector('[name=periode]:checked') || {}).value || 'siklus';
        form.querySelectorAll('[data-hanya]').forEach(el => el.classList.toggle('d-none', el.dataset.hanya !== kode));
    }

    let permintaan = 0;
    async function muat(segar) {
        const p = parameter();
        if (p.get('periode') === 'rentang' && (!p.get('dari') || !p.get('sampai'))) return;
        history.replaceState(null, '', URL_HALAMAN + '?' + p.toString());
        const no = ++permintaan;
        const wadah = [document.getElementById('dashRingkasan'), document.getElementById('dashChart')];
        wadah.forEach(w => w.classList.add('dash-memuat'));
        try {
            if (segar) p.set('segar', '1');
            p.set('kartu', '1');
            const res = await fetch(URL_DATA + '?' + p.toString(), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
            if (res.status === 401 || res.redirected) { window.location.reload(); return; }
            if (!res.ok) throw new Error('HTTP ' + res.status);
            const data = await res.json();
            if (no !== permintaan) return; // sudah ada permintaan yang lebih baru
            if (data.kartu_html !== undefined) document.getElementById('dashRingkasan').innerHTML = data.kartu_html;
            terapkan(data);
        } catch (e) {
            console.error(e);
            alert('Data dashboard gagal dimuat. Coba lagi.');
        } finally {
            if (no === permintaan) wadah.forEach(w => w.classList.remove('dash-memuat'));
        }
    }

    form.addEventListener('change', (e) => {
        aturIsian();
        if (e.target.name === 'dari' || e.target.name === 'sampai') return; // rentang: tunggu tombol Terapkan
        muat(false);
    });
    form.addEventListener('submit', (e) => { e.preventDefault(); muat(false); });
    document.querySelector('[data-segarkan]').addEventListener('click', () => muat(true));

    aturIsian();
    terapkan(@json($awal));
})();
</script>
@endsection
