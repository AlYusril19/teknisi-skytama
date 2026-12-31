@extends('layouts.app_sneat_admin')

@section('content')
@php
    use App\Services\Performa\PerformaTeknisi as P;
    $a = $hasil['akurasi'];
    $persen = $a['uji'] ? round(100 * $a['cocok'] / $a['uji']) : null;
    $minimal = (int) $atur['performa_min_laporan'];
@endphp
<div class="d-flex justify-content-between align-items-start mb-4 flex-wrap gap-2">
    <div>
        <h4 class="fw-bold mb-1">Performa Teknisi</h4>
        <p class="text-muted mb-0">Kecepatan pada pekerjaan serupa, termasuk dari kerja tim, dan disiplin kerja. Hanya untuk analisis: tidak masuk KPI atau gaji, dan tidak terlihat oleh teknisi.</p>
    </div>
    <div class="d-flex gap-2">
        <a href="{{ route('rekap-tim') }}" class="btn btn-outline-secondary btn-sm"><i class="bx bx-printer me-1"></i> Rekap / PDF</a>
        <button class="btn btn-outline-secondary btn-sm" type="button" data-bs-toggle="modal" data-bs-target="#aturPerforma"><i class="bx bx-cog me-1"></i> Pengaturan</button>
    </div>
</div>

@include('admin.performa.filter', ['aksi' => route('performa.index')])

@if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
@if ($hasil['belum_barang'])
    <div class="alert alert-warning">{{ $hasil['belum_barang'] }} barang lama belum terbaca dari Gudang, jadi sebagian kabel atau barang belum ikut dihitung. Muat ulang halaman ini beberapa saat lagi.</div>
@endif

<div class="card mb-4" id="akurasiPerforma">
    <div class="card-body">
        @if (! $hasil['siap'])
            <h6 class="mb-1">Data belum cukup untuk membandingkan</h6>
            <p class="mb-0 text-muted">Ada {{ $hasil['jumlah'] }} laporan pada filter ini. Perlu minimal {{ \App\Services\Performa\ModelPerforma::LAPORAN_MIN }} laporan dan dua orang dengan {{ $minimal }} laporan. Perpanjang periode atau longgarkan filter.</p>
        @elseif ($a['batas'] !== null)
            <h6 class="mb-1"><i class="bx bx-check-shield text-success me-1"></i> Kesimpulan cocok {{ $persen }}% saat diuji</h6>
            <p class="mb-0 text-muted">Kesimpulan dari separuh laporan dicocokkan dengan separuh lainnya: {{ $a['cocok'] }} dari {{ $a['uji'] }} benar. Cepat / lama hanya ditulis bila keyakinannya minimal {{ round($a['batas'] * 100) }}%.</p>
        @else
            <h6 class="mb-1"><i class="bx bx-error text-warning me-1"></i> Belum layak disimpulkan</h6>
            <p class="mb-0 text-muted">
                @if ($a['uji'] < P::UJI_MIN) Pengujiannya terlalu sedikit ({{ $a['uji'] }}).
                @else Saat diuji, kesimpulannya hanya cocok {{ $persen }}% ({{ $a['cocok'] }} dari {{ $a['uji'] }}), di bawah {{ round(P::AKURASI_TARGET * 100) }}%. @endif
                Karena itu tidak ada yang ditandai lebih cepat atau lebih lama. Coba periode lebih panjang atau filter lain.
            </p>
        @endif
        @if ($hasil['siap'] && $a['waktu']['uji'])
            <p class="mb-0 mt-1 small text-muted">Bila data lama dipakai menebak data terbaru: {{ $a['waktu']['cocok'] }} dari {{ $a['waktu']['uji'] }} cocok{{ $a['waktu']['uji'] < P::UJI_MIN ? ' (terlalu sedikit untuk disimpulkan)' : '' }}.</p>
        @endif
    </div>
</div>

<div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <h5 class="mb-0">Per orang</h5>
        @if ($jumlahArsip)
            <a class="small" href="{{ route('performa.index', $filter + ($arsip ? [] : ['arsip' => 1])) }}">{{ $arsip ? 'Sembunyikan akun arsip' : "Tampilkan {$jumlahArsip} akun arsip" }}</a>
        @endif
    </div>
    <div class="table-responsive">
        <table class="table" id="tabelPerforma">
            <thead><tr><th>Nama</th><th>Dibanding rata-rata tim</th><th class="text-end">Keyakinan</th><th class="text-end">Laporan</th><th class="text-end">Rekan</th><th class="text-end">Tarik kabel</th><th class="text-end">Garansi</th><th>Disiplin</th></tr></thead>
            <tbody>
                @forelse ($dinilai as $u => $o)
                    <tr>
                        <td>
                            <a class="fw-semibold" href="{{ route('performa.show', ['user' => $u] + $filter) }}">{{ $o['nama'] }}</a>
                            <div class="small text-muted">{{ $o['peran'] === 'helper' ? 'Helper' : 'Teknisi' }}{{ $o['aktif'] ? '' : ' · arsip' }}@if ($o['pasangan']) · <span class="text-warning">selalu berpasangan dengan {{ $hasil['orang'][$o['pasangan']]['nama'] }}</span>@endif</div>
                        </td>
                        <td>@include('admin.performa.hasil', ['b' => $o])</td>
                        <td class="text-end">{{ $o['yakin'] !== null ? round(min(0.99, $o['yakin']) * 100) . '%' : '-' }}</td>
                        <td class="text-end">{{ $o['laporan'] }}</td>
                        <td class="text-end">{{ count($o['rekan']) }}</td>
                        <td class="text-end">{{ $o['tarik'] ? number_format($o['meter'], 0, ',', '.') . ' m' : '-' }}</td>
                        <td class="text-end">{{ $o['garansi'] ?: '-' }}</td>
                        <td>@include('admin.performa.nilai_disiplin', ['nilai' => $disiplin['orang'][$u]['nilai'] ?? null, 'kosong' => '-'])</td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-center text-muted">Belum ada orang dengan minimal {{ $minimal }} laporan pada filter ini.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="card-body pt-3 small text-muted">
        @if ($kurang->isNotEmpty())
            <p class="mb-1">Data belum cukup (di bawah {{ $minimal }} laporan): {{ $kurang->map(fn ($o) => $o['nama'] . ' (' . $o['laporan'] . ')')->implode(', ') }}.</p>
        @endif
        <p class="mb-0">Tarik kabel = panjang kabel di laporan yang diikuti. Garansi = pekerjaan yang dikeluhkan lagi dalam masa garansi; cepat tetapi sering diulang bukan performa yang baik.</p>
    </div>
</div>

@include('admin.performa.disiplin')

<div class="row">
    <div class="col-lg-6 mb-4">
        <div class="card h-100">
            <h5 class="card-header">Lama per jenis pekerjaan</h5>
            <div class="table-responsive">
                <table class="table table-sm">
                    <thead><tr><th>Jenis</th><th class="text-end">Laporan</th><th class="text-end">Nilai tengah</th><th class="text-end">Umumnya</th></tr></thead>
                    <tbody>
                        @forelse ($hasil['jenis'] as $j => $d)
                            <tr><td>{{ P::JENIS[$j] }}</td><td class="text-end">{{ $d['jumlah'] }}</td><td class="text-end fw-semibold">{{ P::lama($d['median']) }}</td><td class="text-end text-muted">{{ P::lama($d['q1']) }} – {{ P::lama($d['q3']) }}</td></tr>
                        @empty
                            <tr><td colspan="4" class="text-center text-muted">Tidak ada laporan.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-lg-6 mb-4">
        <div class="card h-100">
            <h5 class="card-header">Tarik kabel ({{ (int) $atur['performa_kabel_min_meter'] }} m ke atas)</h5>
            <div class="table-responsive">
                <table class="table table-sm" id="tabelKabel">
                    <thead><tr><th>Panjang</th><th class="text-end">Laporan</th><th class="text-end">Total</th><th class="text-end">Tarik kabel</th></tr></thead>
                    <tbody>
                        @forelse ($hasil['kabel'] as $d)
                            <tr><td class="text-nowrap">{{ $d['label'] }}<div class="small text-muted">umumnya {{ round($d['meter']) }} m</div></td><td class="text-end">{{ $d['jumlah'] }}</td><td class="text-end">{{ P::lama($d['median']) }}</td><td class="text-end fw-semibold">{{ $d['tarik'] !== null ? P::lama($d['tarik']) : '-' }}</td></tr>
                        @empty
                            <tr><td colspan="4" class="text-center text-muted">Tidak ada tarik kabel pada filter ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="card-body pt-3 small text-muted">Total = lama seluruh pekerjaan (nilai tengah). Tarik kabel = perkiraan dari selisihnya dengan pekerjaan sejenis tanpa tarik kabel, karena yang tercatat hanya jam seluruh pekerjaan.</div>
        </div>
    </div>
</div>

<p class="small text-muted">
    {{ $hasil['jumlah'] }} laporan selesai dihitung. Tidak dihitung: {{ $hasil['lewat']['durasi'] }} dengan jam janggal, {{ $hasil['lewat']['otomatis'] }} dari work order yang ditutup otomatis{{ $filter['jenis'] === 'project' ? '' : ', ' . $hasil['lewat']['proyek'] . ' project atau kabel 1.000 m ke atas (project bisa dilihat lewat filter jenis)' }}.
    Satu pekerjaan yang lama bukan bukti teknisinya lambat; yang bermakna adalah polanya.
</p>

<div class="modal fade" id="aturPerforma" tabindex="-1" aria-labelledby="aturPerformaJudul" aria-hidden="true">
    <div class="modal-dialog modal-dialog-scrollable">
        <form method="POST" action="{{ route('performa.pengaturan') }}" class="modal-content">
            @csrf
            <div class="modal-header"><h5 class="modal-title" id="aturPerformaJudul">Pengaturan performa teknisi</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button></div>
            <div class="modal-body">
                @foreach (['performa_kabel_min_meter' => ['Batas tarik kabel (meter)', 1, 500, 'Kabel sepanjang ini ke atas dianggap penarikan kabel.'],
                    'performa_min_laporan' => ['Laporan minimal per orang', 3, 100, 'Di bawah ini tertulis "data belum cukup".'],
                    'performa_yakin_persen' => ['Keyakinan minimal (%)', 70, 99, 'Di bawah ini tertulis "belum bisa dibedakan". Sistem menaikkannya sendiri bila uji akurasinya di bawah 80%.']] as $k => [$label, $min, $maks, $ket])
                    <div class="mb-3">
                        <label class="form-label" for="{{ $k }}">{{ $label }}</label>
                        <input type="number" class="form-control" id="{{ $k }}" name="{{ $k }}" min="{{ $min }}" max="{{ $maks }}" value="{{ old($k, $atur[$k]) }}" required>
                        <div class="form-text">{{ $ket }}</div>
                    </div>
                @endforeach
                <fieldset>
                    <legend class="form-label fs-6">Akun yang dipakai bergantian</legend>
                    <div class="form-text mb-2">Misalnya akun "Magang" lama. Tetap dihitung sebagai rekan kerja, tetapi tidak dinilai sebagai orang.</div>
                    @foreach ($akun as $u)
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="akun_bersama[]" value="{{ $u->id }}" id="bersama{{ $u->id }}" @checked(in_array((int) $u->id, $bersama, true))>
                            <label class="form-check-label" for="bersama{{ $u->id }}">{{ $u->name }}{{ $u->status === 'arsip' ? ' (arsip)' : '' }}</label>
                        </div>
                    @endforeach
                </fieldset>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button><button class="btn btn-primary">Simpan</button></div>
        </form>
    </div>
</div>
@endsection
