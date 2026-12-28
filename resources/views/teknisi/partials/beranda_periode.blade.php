{{-- Kinerja satu periode kerja di beranda teknisi. Perlu $periode dan $kinerja dari App\Services\BerandaTeknisi. --}}
@php
    $tautan = fn ($b) => route('teknisi.index', ['bulan' => $b->month, 'tahun' => $b->year]);
    $nama = fn ($b) => $b->copy()->locale('id')->translatedFormat('F Y');
    $durasi = fn ($d) => \App\Services\JedaLaporan::teksDurasi((int) $d);
    $pendek = fn ($d) => ($j = intdiv((int) $d, 3600)) . 'j' . (($m = intdiv((int) $d % 3600, 60)) ? ' ' . $m . 'm' : ''); // ringkas untuk kartu di HP
    // 24 periode terakhir; periode yang lebih lama tetap bisa dibuka lewat tombol panah
    $pilihan = collect(range(0, 23))->map(fn ($i) => $periode['terbaru']->copy()->subMonths($i));
    if (! $pilihan->contains(fn ($b) => $b->equalTo($periode['bulan']))) {
        $pilihan->push($periode['bulan']);
    }
    // periode berjalan belum lengkap: tulis angka periode lalu saja, persentase baru setelah periodenya selesai
    $banding = function ($kini, $lalu, $teks) use ($periode) {
        if (! $lalu) {
            return 'periode lalu kosong';
        }
        $persen = (int) round(($kini - $lalu) / $lalu * 100);

        return $periode['berjalan'] ? 'periode lalu ' . $teks : ($persen === 0 ? 'sama dengan' : ($persen > 0 ? '▲ ' : '▼ ') . abs($persen) . '% dari') . ' periode lalu';
    };
@endphp
<div class="card-body">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h5 class="bt-judul mb-0">Kinerja saya</h5>
            <small class="text-muted">{{ $periode['dari']->copy()->locale('id')->translatedFormat('j M') }} – {{ $periode['sampai']->copy()->locale('id')->translatedFormat('j M Y') }}, laporan yang sudah disetujui</small>
        </div>
        <div class="d-flex align-items-center gap-1">
            <a href="{{ $tautan($periode['lalu']) }}" data-periode class="btn btn-icon btn-outline-secondary" aria-label="Periode sebelumnya"><i class="bx bx-chevron-left"></i></a>
            <select class="form-select w-auto" aria-label="Pilih periode">
                @foreach ($pilihan as $b)
                    <option value="{{ $tautan($b) }}" @selected($b->equalTo($periode['bulan']))>{{ $nama($b) }}</option>
                @endforeach
            </select>
            @if ($periode['berikut'])
                <a href="{{ $tautan($periode['berikut']) }}" data-periode class="btn btn-icon btn-outline-secondary" aria-label="Periode berikutnya"><i class="bx bx-chevron-right"></i></a>
            @endif
        </div>
    </div>

    @if (! $kinerja)
        <p class="text-muted mb-0">Data kinerja belum bisa dimuat. Coba buka lagi sebentar lagi.</p>
    @else
        <div class="bt-ringkas mb-3">
            <div><small>Laporan</small><div class="bt-angka">{{ $kinerja['laporan'] }}</div><small>{{ $banding($kinerja['laporan'], $kinerja['lalu']['laporan'], $kinerja['lalu']['laporan']) }}</small></div>
            <div><small>Jam kerja</small><div class="bt-angka">{{ $pendek($kinerja['kerja']) }}</div><small>{{ $banding($kinerja['kerja'], $kinerja['lalu']['kerja'], $pendek($kinerja['lalu']['kerja'])) }}</small></div>
            <div><small>Lembur</small><div class="bt-angka">{{ $pendek($kinerja['lembur']) }}</div><small>{{ $banding($kinerja['lembur'], $kinerja['lalu']['lembur'], $pendek($kinerja['lalu']['lembur'])) }}</small></div>
        </div>

        @if (! $kinerja['laporan'])
            <p class="text-muted mb-0">Belum ada laporan yang disetujui di periode ini.</p>
        @else
            <div class="d-flex flex-wrap gap-3 small mb-1">
                <span><span class="bt-kunci" style="background: var(--bt-kerja)"></span>Jam normal</span>
                <span><span class="bt-kunci" style="background: var(--bt-lembur)"></span>Lembur</span>
            </div>
            <p class="small mb-2 bt-baca" data-baca aria-live="polite">Bekerja {{ $kinerja['aktif'] }} hari, rata-rata {{ $durasi($kinerja['rata']) }} per hari. Sentuh grafik untuk angka tiap hari.</p>
            <div class="bt-grafik" tabindex="0" role="group" aria-label="Grafik jam kerja per hari. Pakai panah kiri dan kanan untuk membaca tiap hari.">
                @foreach ([0, .5, 1] as $t)
                    <div class="garis" style="bottom: {{ $t * 100 }}%"><span>{{ $kinerja['puncak'] * $t }}j</span></div>
                @endforeach
                <div class="bt-batang">
                    @foreach ($kinerja['hari'] as $i => $h)
                        @php
                            $tinggi = fn ($d) => round($d / 36 / $kinerja['puncak'], 2);
                            $tgl = $h['tanggal']->locale('id');
                        @endphp
                        <div data-teks="{{ $tgl->translatedFormat('l, j F') }}: {{ $h['laporan'] ? $durasi($h['kerja']) . ' kerja' . ($h['lembur'] ? ', termasuk lembur ' . $durasi($h['lembur']) : '') . ' (' . $h['laporan'] . ' laporan)' : 'tidak ada laporan' }}">
                            @if ($h['lembur'])<b class="l" style="height: {{ $tinggi($h['lembur']) }}%"></b>@endif
                            @if ($h['kerja'] > $h['lembur'])<b class="k" style="height: {{ $tinggi($h['kerja'] - $h['lembur']) }}%"></b>@endif
                            @if ($i % 7 === 0)<time datetime="{{ $h['tanggal']->toDateString() }}">{{ $tgl->translatedFormat('j M') }}</time>@endif
                        </div>
                    @endforeach
                </div>
            </div>

            <h6 class="mb-2">Menurut jenis kegiatan</h6>
            <div class="bt-jenis small mb-3">
                @php $terbanyak = max(1, max(array_column($kinerja['jenis'], 'kerja'))); @endphp
                @foreach ($kinerja['jenis'] as $jenis => $x)
                    <span>{{ $jenis }}</span>
                    <span><i style="width: {{ round($x['kerja'] / $terbanyak * 100, 1) }}%"></i></span>
                    <span class="text-end">{{ $pendek($x['kerja']) }} · {{ $x['laporan'] }} laporan</span>
                @endforeach
            </div>

            <details class="small">
                <summary>Lihat angka per hari</summary>
                <div class="table-responsive mt-2">
                    <table class="table table-sm mb-0">
                        <thead><tr><th>Tanggal</th><th class="text-end">Laporan</th><th class="text-end">Jam kerja</th><th class="text-end">Lembur</th></tr></thead>
                        <tbody>
                            @foreach ($kinerja['hari'] as $h)
                                @continue(! $h['laporan'])
                                <tr><td>{{ $h['tanggal']->locale('id')->translatedFormat('D, j M') }}</td><td class="text-end">{{ $h['laporan'] }}</td><td class="text-end">{{ $durasi($h['kerja']) }}</td><td class="text-end">{{ $h['lembur'] ? $durasi($h['lembur']) : '–' }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </details>
        @endif
    @endif
</div>
