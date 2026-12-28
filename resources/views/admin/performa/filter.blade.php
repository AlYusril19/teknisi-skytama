{{-- Filter bersama halaman daftar & rincian orang. $aksi = alamat tujuan form. --}}
@php use App\Services\Performa\PerformaTeknisi as P; use App\Services\Performa\BarangPerforma as B; @endphp
<div class="card mb-4">
    <div class="card-body">
        <form method="GET" action="{{ $aksi }}" class="row g-2 align-items-end" id="filterPerforma">
            @foreach ([['periode', 'Periode', P::PERIODE, null], ['kelompok', 'Pelanggan', P::KELOMPOK, null], ['jenis', 'Jenis pekerjaan', P::JENIS, 'Semua jenis'],
                ['kasus', 'Kasus / barang', B::KASUS, 'Semua kasus'], ['kabel', 'Panjang kabel', array_map(fn ($k) => $k[0], P::KABEL), 'Semua']] as [$k, $label, $isi, $kosong])
                <div class="col-6 col-lg">
                    <label class="form-label" for="f_{{ $k }}">{{ $label }}</label>
                    <select class="form-select" id="f_{{ $k }}" name="{{ $k }}">
                        @if ($kosong)<option value="">{{ $kosong }}</option>@endif
                        @foreach ($isi as $v => $t)<option value="{{ $v }}" @selected((string) $filter[$k] === (string) $v)>{{ $t }}</option>@endforeach
                    </select>
                </div>
            @endforeach
            <div class="col-12 col-lg-auto d-flex gap-2">
                <button class="btn btn-primary">Terapkan</button>
                <a href="{{ $aksi }}" class="btn btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>
</div>
