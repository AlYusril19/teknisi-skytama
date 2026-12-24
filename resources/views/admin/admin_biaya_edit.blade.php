@extends('layouts.app_sneat_admin')

@section('content')
<div class="row justify-content-center">
    <div class="col-xl-12">
        <div class="card">
            <div class="card-header d-flex align-items-center justify-content-between">
                <h5 class="mb-0">Edit Biaya</h5>
                <small class="text-muted float-end">Form Edit Biaya</small>
            </div>
            <div class="card-body">
                <form method="POST" action="{{ route('biaya-admin.update', $biaya->id) }}" enctype="multipart/form-data">
                    @method('PUT')
                    @csrf
                    <div class="row mb-3" id="customer_input">
                        <label class="col-sm-2 col-form-label" for="customer">Customer</label>
                        <div class="col-sm-10">
                            <select name="customer_id" id="customer_id" class="form-control" disabled>
                                @if ($biaya->customer_id === null)
                                    <option value="">Pilih Customer</option>
                                @else
                                    @foreach($customers as $cust)
                                        <option value="{{ $cust['id'] }}" {{ $cust['id'] == $biaya->customer_id ? 'selected' : '' }}>{{ $cust['nama'] }}</option>
                                    @endforeach
                                @endif
                            </select>
                        </div>
                    </div>

                    {{-- <div class="row mb-3">
                        <label class="col-sm-2 col-form-label" for="jam_kerja">Biaya Jam Kerja</label>
                        <div class="col-sm-10">
                            <input type="number" class="form-control" id="jam_kerja" name="jam_kerja" placeholder="biaya jam kerja" value="{{ $biaya->jam_kerja }}" required>
                        </div>
                    </div>

                    <div class="row mb-3">
                        <label class="col-sm-2 col-form-label" for="jam_lembur">Biaya Jam Lembur</label>
                        <div class="col-sm-10">
                            <input type="number" class="form-control" id="jam_lembur" name="jam_lembur" placeholder="biaya jam lembur" value="{{ $biaya->jam_lembur }}" required>
                        </div>
                    </div> --}}

                    {{-- <div class="row mb-3">
                        <label class="col-sm-2 col-form-label" for="kabel">Biaya Penarikan Fiber</label>
                        <div class="col-sm-10">
                            <input type="number" class="form-control" id="kabel" name="kabel" placeholder="biaya penarikan fiber optik" value="{{ $biaya->kabel }}" required>
                        </div>
                    </div> --}}

                    <div class="row mb-3">
                        <label class="col-sm-2 col-form-label" for="transport">Biaya Transport</label>
                        <div class="col-sm-10">
                            <input type="number" class="form-control" id="transport" name="transport" placeholder="biaya Transport (uang makan)" value="{{ $biaya->transport }}">
                        </div>
                    </div>

                    <div class="row mb-3">
                        <label class="col-sm-2 col-form-label" for="jarak_tempuh">Jarak Tempuh</label>
                        <div class="col-sm-10">
                            <div class="input-group">
                                <input type="number" class="form-control" id="jarak_tempuh" name="jarak_tempuh" placeholder="Jarak tempuh rumah ke mitra" value="{{ $biaya->jarak_tempuh }}" value="0">
                                <span class="input-group-text">KM</span>
                            </div>
                        </div>
                    </div>

                    @if (\App\Services\MinimumTransport::adaKolom())
                    <div class="row mb-3">
                        <label class="col-sm-2 col-form-label" for="transport_min_km">Minimum Jarak Transport</label>
                        <div class="col-sm-10">
                            <div class="input-group">
                                <input type="number" class="form-control" id="transport_min_km" name="transport_min_km" step="0.01" min="0" max="1000" placeholder="kosongkan = ikut pengaturan umum" value="{{ old('transport_min_km', $biaya->transport_min_km) }}">
                                <span class="input-group-text">KM</span>
                            </div>
                            <div class="form-text">Jarak Tempuh di bawah angka ini: transport tidak ditagih (Rp0). Kosongkan agar ikut Pengaturan Tagihan (sekarang {{ ($m = \App\Services\PengaturanTagihan::angka('transport_min_km')) > 0 ? \App\Services\MinimumTransport::km($m) . ' km' : 'tanpa minimum' }}). Isi 0 agar mitra ini selalu ditagih.</div>
                        </div>
                    </div>
                    @endif

                    <div class="row mb-3">
                        <label class="col-sm-2 col-form-label" for="markup_persen">Markup Tenaga</label>
                        <div class="col-sm-10">
                            <div class="input-group">
                                <input type="number" class="form-control" id="markup_persen" name="markup_persen" step="0.01" min="0" placeholder="kosongkan = ikut pengaturan global" value="{{ old('markup_persen', $biaya->markup_persen) }}">
                                <span class="input-group-text">%</span>
                            </div>
                            <div class="form-text">Hanya dipakai mesin hitung tagihan baru (lihat Pengaturan Tagihan). Kosongkan agar mengikuti markup global.</div>
                        </div>
                    </div>

                    <div class="mt-4">
                        <button type="submit" class="btn btn-primary me-2">Simpan</button>
                        <a href="{{ route('biaya-admin.index') }}" class="btn btn-outline-secondary">Batal</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

@endsection