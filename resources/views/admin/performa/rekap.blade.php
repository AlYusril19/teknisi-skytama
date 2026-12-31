{{-- Rekap KPI & performa tim satu bulan, A4 mendatar. Berdiri sendiri (tanpa menu) supaya hasil cetak / PDF bersih. --}}
@php
    use App\Services\Performa\PerformaTeknisi as P;
    use App\Services\Performa\DisiplinTeknisi as D;
    use App\Services\Performa\RekapTim as R;
    $judul = ['semua' => 'Rekap KPI dan Performa Tim', 'kpi' => 'Rekap KPI', 'performa' => 'Rekap Performa Tim'][$bagian];
    $namaBulan = $bulan->copy()->locale('id')->translatedFormat('F Y');
    $angka = fn ($n, $d = 0) => rtrim(rtrim(number_format((float) $n, $d, ',', '.'), $d ? '0' : ''), $d ? ',' : '');
    $jam = fn ($menit) => $angka($menit / 60, 1);
    $kembali = $bagian === 'performa' || ! $bolehKpi ? route('performa.index') : ($kpi ? route('kpi.show', $kpi['periode']->id) : route('kpi.index'));
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    {{-- judul = nama berkas saat disimpan sebagai PDF --}}
    <title>{{ $judul }} - {{ $namaBulan }}</title>
    <style>
        @page { size: A4 landscape; margin: 12mm; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #eceef1; color: #1f2933; font: 13px/1.45 "Segoe UI", Roboto, Arial, sans-serif; }
        .alat { position: sticky; top: 0; z-index: 2; background: #fff; border-bottom: 1px solid #d5d9de; padding: 12px 16px; }
        .alat form { display: flex; flex-wrap: wrap; gap: 10px 12px; align-items: flex-end; max-width: 1120px; margin: 0 auto; }
        .alat label { font-size: 12px; color: #52606d; }
        .alat label > select, .alat label > input[type=month] { display: block; margin-top: 3px; height: 38px; padding: 0 8px; border: 1px solid #b8c0c8; border-radius: 6px; background: #fff; font: inherit; font-size: 14px; color: #1f2933; }
        .alat .centang { display: flex; align-items: center; gap: 6px; height: 38px; font-size: 14px; color: #1f2933; }
        .alat .tombol { display: inline-flex; align-items: center; height: 38px; padding: 0 14px; border: 1px solid #b8c0c8; border-radius: 6px; background: #fff; color: #1f2933; font: inherit; font-size: 14px; text-decoration: none; cursor: pointer; }
        .alat .utama { background: #4f51d8; border-color: #4f51d8; color: #fff; font-weight: 600; }
        .alat .kanan { margin-left: auto; display: flex; gap: 8px; }
        .alat .info { max-width: 1120px; margin: 8px auto 0; font-size: 12px; color: #52606d; }
        .lembar { max-width: 1120px; margin: 20px auto; background: #fff; padding: 32px 36px; }
        .kepala { display: flex; align-items: center; gap: 14px; border-bottom: 2px solid #1f2933; padding-bottom: 12px; }
        .kepala img { max-height: 46px; max-width: 120px; object-fit: contain; }
        h1 { font-size: 20px; line-height: 1.2; margin: 0; }
        h2 { font-size: 16px; margin: 24px 0 4px; }
        h3 { font-size: 13px; margin: 16px 0 6px; }
        p { margin: 0 0 8px; }
        .redup { color: #52606d; }
        .kecil { font-size: 11.5px; }
        .ringkas { display: flex; flex-wrap: wrap; gap: 8px 32px; margin: 14px 0 0; padding: 0; }
        .ringkas div { min-width: 110px; }
        .ringkas dt { font-size: 11.5px; color: #52606d; }
        .ringkas dd { margin: 0; font-size: 18px; font-weight: 600; font-variant-numeric: tabular-nums; }
        .gulung { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; font-size: 12px; }
        th, td { padding: 5px 7px; border-bottom: 1px solid #d5d9de; text-align: left; vertical-align: top; }
        thead th { border-bottom: 1.5px solid #1f2933; vertical-align: bottom; font-weight: 600; line-height: 1.25; }
        .a { text-align: right; font-variant-numeric: tabular-nums; }
        td.a { white-space: nowrap; }
        .tebal { font-weight: 600; }
        .ttd { display: flex; justify-content: flex-end; gap: 80px; margin-top: 32px; break-inside: avoid; }
        .ttd div { width: 180px; text-align: center; }
        .ttd span { display: block; margin-top: 56px; border-top: 1px solid #1f2933; }
        @media (max-width: 700px) { .lembar { margin: 0; padding: 20px 14px; } .alat { position: static; } .alat .kanan { margin-left: 0; } .gulung table { min-width: 760px; } }
        @media print {
            body { background: #fff; font-size: 11px; }
            .alat { display: none; }
            .lembar { max-width: none; margin: 0; padding: 0; }
            .gulung { overflow: visible; }
            .gulung table { min-width: 0; font-size: 10.5px; }
            thead { display: table-header-group; }
            th, td { padding: 3.5px 6px; }
            h2 { margin-top: 16px; }
            tr, .ringkas { break-inside: avoid; }
            h2, h3 { break-after: avoid; }
            .halaman-baru { break-before: page; }
        }
    </style>
</head>
<body>
<div class="alat">
    <form method="GET" action="{{ route('rekap-tim') }}">
        <label>Bulan<input type="month" name="bulan" value="{{ $bulan->format('Y-m') }}" max="{{ now()->format('Y-m') }}" required></label>
        @if ($bolehKpi && $bolehPerforma)
            <label>Isi<select name="bagian">@foreach (R::BAGIAN as $k => $t)<option value="{{ $k }}" @selected($bagian === $k)>{{ $t }}</option>@endforeach</select></label>
        @endif
        @if ($bagian !== 'kpi')
            <label>Kecepatan dari<select name="rentang">@foreach (R::RENTANG as $k => $t)<option value="{{ $k }}" @selected($rentang === $k)>{{ $t }}</option>@endforeach</select></label>
            <label>Pelanggan<select name="kelompok">@foreach (P::KELOMPOK as $k => $t)<option value="{{ $k }}" @selected($kelompok === $k)>{{ $t }}</option>@endforeach</select></label>
        @endif
        @if ($bagian !== 'performa')
            <label class="centang"><input type="checkbox" name="insentif" value="1" @checked($denganInsentif)> Tampilkan insentif (Rp)</label>
        @endif
        <button class="tombol">Terapkan</button>
        <div class="kanan">
            <a class="tombol" href="{{ $kembali }}">Kembali</a>
            <button type="button" class="tombol utama" onclick="window.print()">Cetak / simpan PDF</button>
        </div>
    </form>
    <p class="info">Untuk PDF: klik Cetak, lalu pilih tujuan "Simpan sebagai PDF".@if ($performa) Bagian performa tidak untuk teknisi. Bila rekap akan dibagikan ke tim, {{ $bolehKpi ? 'pilih isi "KPI saja".' : 'jangan sertakan bagian ini.' }}@endif</p>
</div>

<main class="lembar">
    <header class="kepala">
        @if ($logo)<img src="{{ $logo }}" alt="">@endif
        <div>
            <h1>{{ $judul }}</h1>
            <div>{{ $usaha }} · {{ $namaBulan }}</div>
        </div>
    </header>

    @if ($bagian !== 'performa')
        <section id="rekapKpi">
            <h2>KPI</h2>
            @if (! $kpi)
                <p>KPI {{ $namaBulan }} belum dihitung. Hitung dulu di menu KPI.</p>
            @else
                <p class="redup">{{ $kpi['periode']->terkunci() ? 'Nilai final, dikunci ' . $kpi['periode']->dikunci_at?->format('d-m-Y') . '.' : 'DRAF, nilai masih bisa berubah. Dihitung ' . $kpi['periode']->dihitung_at?->format('d-m-Y H:i') . '.' }}{{ $kpi['periode']->nilai->contains(fn ($n) => $n->koreksi !== null) ? ' Tanda * = nilai dikoreksi admin.' : '' }}</p>
                <dl class="ringkas">
                    <div><dt>Orang dinilai</dt><dd>{{ $kpi['orang'] }}</dd></div>
                    <div><dt>Rata-rata nilai</dt><dd>{{ $kpi['rata'] !== null ? $angka($kpi['rata'], 1) : '-' }}</dd></div>
                    <div><dt>Rata-rata bulan lalu</dt><dd>{{ $kpi['rata_lalu'] !== null ? $angka($kpi['rata_lalu'], 1) : '-' }}</dd></div>
                    @if ($denganInsentif)<div><dt>Total insentif</dt><dd>Rp {{ $angka($kpi['insentif']) }}</dd></div>@endif
                </dl>
                @forelse ($kpi['skema'] as $s)
                    <h3>{{ $s['judul'] }}</h3>
                    <div class="gulung">
                        <table>
                            <thead><tr><th>No</th><th>Nama</th>
                                @foreach ($s['kolom'] as $k)<th class="a">{{ $k['label'] }}@if ($k['bobot'] !== null)<br><span class="redup">maks {{ $k['bobot'] + 0 }}</span>@endif</th>@endforeach
                                <th class="a">Bonus</th><th class="a">Pengurangan</th><th class="a">Nilai akhir</th><th class="a">Bulan lalu</th>
                                @if ($denganInsentif)<th class="a">Insentif</th>@endif</tr></thead>
                            <tbody>
                                @foreach ($s['daftar'] as $i => $x)
                                    @php $n = $x['n']; $r = $n->rincian ?? []; $kurang = array_sum($r['pengurangan'] ?? []); @endphp
                                    <tr><td>{{ $i + 1 }}</td><td class="tebal">{{ $n->nama }}</td>
                                        @foreach (array_keys($s['kolom']) as $k)<td class="a">{{ isset($r['komponen'][$k]) ? $angka($r['komponen'][$k], 2) : '-' }}</td>@endforeach
                                        <td class="a">{{ ($bonus = ($r['bonus'] ?? 0) + ($r['bonus_luar_batas'] ?? 0)) ? '+' . $angka($bonus, 2) : '-' }}</td>
                                        <td class="a">{{ $kurang ? '−' . $angka($kurang, 2) : '-' }}</td>
                                        <td class="a tebal">{{ $angka($n->nilai_akhir, 2) }}{{ $n->koreksi !== null ? '*' : '' }}</td>
                                        <td class="a">{{ $x['lalu'] !== null ? $angka($x['lalu'], 2) : '-' }}</td>
                                        @if ($denganInsentif)<td class="a">Rp {{ $angka($n->insentif) }}</td>@endif</tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @empty
                    <p>Tidak ada orang yang dinilai di bulan ini.</p>
                @endforelse
            @endif
        </section>
    @endif

    @if ($performa)
        @php $t = $performa['tim']; $ak = $performa['akurasi']; @endphp
        <section id="rekapPerforma" class="{{ $bagian === 'semua' ? 'halaman-baru' : '' }}">
            <h2>Performa tim</h2>
            <p class="redup">Khusus manajemen. Pekerjaan dan disiplin dihitung untuk {{ $namaBulan }}; kecepatan dari {{ $rentang }} bulan terakhir sampai akhir bulan itu{{ $kelompok === 'semua' ? '' : ', ' . ($kelompok === 'mitra' ? 'pekerjaan mitra' : 'pelanggan sendiri') }}.</p>
            <dl class="ringkas">
                <div><dt>Laporan selesai</dt><dd>{{ $angka($t['laporan']) }}</dd></div>
                <div><dt>Total jam kerja orang</dt><dd>{{ $jam($t['menit']) }}</dd></div>
                <div><dt>Tarik kabel</dt><dd>{{ $angka($t['meter']) }} m</dd></div>
                @foreach ($performa['jenis'] as $j => $d)<div><dt>{{ P::JENIS[$j] }}</dt><dd>{{ $d['jumlah'] }} <span class="redup kecil" style="font-weight: 400">umumnya {{ P::lama($d['median']) }}</span></dd></div>@endforeach
            </dl>
            <h3>Per orang</h3>
            <div class="gulung">
                <table id="tabelRekapPerforma">
                    <thead><tr><th>No</th><th>Nama</th><th class="a">Laporan</th><th class="a">Jam kerja</th><th class="a">Tarik kabel</th><th>Kecepatan dibanding rata-rata tim</th><th class="a">Keyakinan</th>
                        <th>Disiplin</th><th class="a">Telat</th><th class="a">Tidak hadir</th><th class="a">WO bercatatan</th></tr></thead>
                    <tbody>
                        @forelse ($performa['orang']->values() as $i => $o)
                            @php $k = $o['kerja']; $c = $o['cepat']; $d = $o['disiplin']; $h = $d['hadir'] ?? null; $w = $d['wo'] ?? null; @endphp
                            <tr><td>{{ $i + 1 }}</td>
                                <td class="tebal">{{ $o['nama'] }}@if ($o['peran'] === 'helper')<span class="redup" style="font-weight: 400"> (helper)</span>@endif</td>
                                <td class="a">{{ $k['laporan'] ?? '-' }}</td>
                                <td class="a">{{ $k ? $jam($k['menit']) : '-' }}</td>
                                <td class="a">{{ $k && $k['meter'] ? $angka($k['meter']) . ' m' : '-' }}</td>
                                <td>{{ match ($c['hasil'] ?? 'kurang') { 'cepat', 'lambat' => ucfirst(P::selisih($c['rasio'])), 'setara' => 'Belum bisa dibedakan', default => 'Data belum cukup' } }}@if ($c['pasangan'] ?? null)<span class="redup"> (pasangan tetap)</span>@endif</td>
                                <td class="a">{{ isset($c['yakin']) ? round(min(0.99, $c['yakin']) * 100) . '%' : '-' }}</td>
                                <td>{{ isset($d['nilai']) ? $d['nilai'] . ' (' . D::tingkat($d['nilai'])[0] . ')' : 'Data belum cukup' }}</td>
                                <td class="a">{{ $h ? $h['telat'] + $h['telat_ringan'] : '-' }}</td>
                                <td class="a">{{ $h['alpa'] ?? '-' }}</td>
                                <td class="a">{{ $w ? $w['bercatatan'] . ' dari ' . $w['jumlah'] : '-' }}</td></tr>
                        @empty
                            <tr><td colspan="11">Tidak ada pekerjaan atau data disiplin di bulan ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <p class="redup kecil" style="margin-top: 8px">
                @if ($performa['siap'] && $ak['batas'] !== null)Kesimpulan kecepatan cocok {{ round(100 * $ak['cocok'] / $ak['uji']) }}% saat diuji ({{ $ak['cocok'] }} dari {{ $ak['uji'] }}).
                @else Kecepatan belum layak disimpulkan pada rentang ini, jadi tidak ada yang ditandai lebih cepat atau lebih lama.@endif
                Laporan dan jam kerja tim dihitung untuk tiap orang yang ikut. Tarik kabel per orang = panjang kabel di laporan yang diikuti, jadi jumlahnya bisa melebihi total tim.
                @if ($performa['belum_barang']) {{ $performa['belum_barang'] }} barang belum terbaca dari Gudang, jadi angka kabel bisa kurang. @endif
            </p>
        </section>
    @endif

    <div class="ttd"><div>Dibuat oleh<span></span></div><div>Mengetahui<span></span></div></div>
    <p class="redup kecil" style="margin-top: 20px">Dicetak {{ now()->format('d-m-Y H:i') }} oleh {{ session('user_name') }}.</p>
</main>
</body>
</html>
