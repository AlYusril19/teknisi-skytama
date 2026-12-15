@extends($layout)

@section('content')
<div class="row justify-content-center">
        <div class="col-xl-12">
            @include('profil_kepala')
            <div class="card">
                <h5 class="card-header">Data akun</h5>
                <div class="card-body">
                    <form method="POST" action="{{ route($routePrefix.'.store') }}" enctype="multipart/form-data">
                        @csrf
                        {{-- @method('PUT') --}}
                        <div class="row g-3">
                            <div class="mb-3 col-md-6">
                                <label class="form-label" for="name">Nama</label>
                                <input type="text" class="form-control" id="name" name="name" placeholder="Budiono Siregar" value="{{ old('name', $user['name']) }}" required>
                            </div>
                            <div class="mb-3 col-md-6">
                                <label class="form-label" for="email">Email</label>
                                <input type="text" class="form-control" id="email" name="email" placeholder="budiono@skytama.com" value="{{ old('email', $user['email']) }}" required>
                            </div>
                            <div class="mb-3 col-md-6">
                                <label class="form-label" for="nohp">No HP</label>
                                <input type="tel" inputmode="numeric" class="form-control" id="nohp" name="nohp" placeholder="085712345678" value="{{ old('nohp', $user['nohp'] ?? "") }}" required>
                            </div>
                            <div class="mb-3 col-md-6">
                                <label class="form-label" for="alamat">Alamat</label>
                                <input type="text" class="form-control" id="alamat" name="alamat" placeholder="RT.05 RW.02 Ds. Kalikatir Kec. Gondang Mojokerto" value="{{ old('alamat', $user['alamat'] ?? "") }}" required>
                            </div>
                            <div class="mb-3 col-md-6">
                                <label class="form-label" for="tanggal_lahir">Tanggal Lahir</label>
                                <input type="date" class="form-control" id="tanggal_lahir" name="tanggal_lahir" value="{{ old('tanggal_lahir', $user['tanggal_lahir'] ?? "") }}" required>
                            </div>
                        </div>
                        <div class="mt-4">
                            <button type="submit" class="btn btn-primary me-2">Simpan</button>
                            <button type="reset" class="btn btn-outline-secondary">Batal</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endsection