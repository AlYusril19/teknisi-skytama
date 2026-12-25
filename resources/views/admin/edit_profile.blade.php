@extends('layouts.app_sneat_admin')

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/croppie/2.6.5/croppie.min.css" />

@section('content')
<div class="row justify-content-center">
        <div class="col-xl-12">
            <div class="card">
                <h5 class="card-header">Profile Details</h5>
                <!-- Account -->
                <div class="card-body">
                    <form id="formUploadPhoto" enctype="multipart/form-data">
                        @csrf
                        <div class="d-flex align-items-start align-items-sm-center gap-4">
                            <img
                                src="{{ $userProfil ? config('api.base_url').'/storage/'.$userProfil : asset('sneat/assets/img/avatars/1.png') }}"
                                alt="user-avatar"
                                class="d-block rounded"
                                height="100"
                                width="100"
                                id="uploadedAvatar"
                                />
                            <div class="button-wrapper">
                                <label for="photo" class="btn btn-primary me-2 mb-2" tabindex="0">
                                    <span class="d-none d-sm-block">Upload new photo</span>
                                    <i class="bx bx-upload d-block d-sm-none"></i>
                                    <input
                                    type="file"
                                    id="photo"
                                    name="photo"
                                    class="account-file-input"
                                    hidden
                                    accept="image/*" data-url="{{ route('profil.foto') }}"
                                    />
                                </label>

                                <button type="button" class="account-image-reset" hidden> </button>

                                <p class="mb-0">JPG, PNG, WebP atau GIF, ukuran berapa pun: foto otomatis dipotong &amp; dikompres.</p>
                            </div>
                        </div>
                        <hr>
                    </form>
                </div>
                <div class="card-body">
                    <form method="POST" action="{{ route('admin.store') }}" enctype="multipart/form-data">
                        @csrf
                        {{-- @method('PUT') --}}
                        <div class="row g-3">
                            <div class="mb-3 col-md-6">
                                <label class="form-label" for="name">Nama</label>
                                <input type="text" class="form-control" id="name" name="name" placeholder="Budiono Siregar" value="{{ old('name', $user['name']) }}" required>
                            </div>
                            <div class="mb-3 col-md-6">
                                <label for="password" class="form-label">Password (biarkan kosong jika tidak diganti)</label>
                                <input type="password" class="form-control" id="password" name="password" placeholder="&#xb7;&#xb7;&#xb7;&#xb7;&#xb7;&#xb7;&#xb7;&#xb7;&#xb7;&#xb7;&#xb7;&#xb7;">
                            </div>
                            <div class="mb-3 col-md-6">
                                <label for="password_confirmation" class="form-label">Konfirmasi Password</label>
                                <input type="password" class="form-control" id="password_confirmation" name="password_confirmation" placeholder="&#xb7;&#xb7;&#xb7;&#xb7;&#xb7;&#xb7;&#xb7;&#xb7;&#xb7;&#xb7;&#xb7;&#xb7;">
                            </div>
                            <div class="mb-3 col-md-6">
                                <label class="form-label" for="nohp">No HP</label>
                                <input type="numeric" class="form-control" id="nohp" name="nohp" placeholder="085712345678" value="{{ old('nohp', $user['nohp'] ?? "") }}" required>
                            </div>
                            <div class="mb-3 col-md-6">
                                <label class="form-label" for="id_telegram">ID Telegram</label>
                                <input type="text" inputmode="numeric" pattern="-?[0-9 ]{5,20}" class="form-control @error('id_telegram') is-invalid @enderror" id="id_telegram" name="id_telegram" placeholder="1234567890" value="{{ old('id_telegram', $user['id_telegram'] ?? '') }}" required>
                                @error('id_telegram')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                <small class="form-text text-muted">Buka bot Telegram Skytama dan tekan <b>Start</b> terlebih dahulu. ID akun bisa dilihat lewat bot <b>@userinfobot</b>. Saat disimpan, sistem mengirim pesan uji ke ID ini.</small>
                            </div>
                        </div>
                        <div class="mt-4">
                            <button type="submit" class="btn btn-primary me-2">Simpan</button>
                            <button type="reset" class="btn btn-outline-secondary">Batal</button>
                        </div>
                    </form>
                </div>
            </div>
            <!-- Modal crop -->
            <div id="cropModal" style="display:none; position:fixed; top:50%; left:50%; transform:translate(-50%, -50%);
                background:var(--tm-kartu, #fff); padding:20px; z-index:9999; border-radius:10px; box-shadow:0 0 12px rgba(0,0,0,0.3);">
                <div id="cropContainer"></div>
                <button id="cropSaveBtn">Simpan Crop & Upload</button>
                <button id="cropCancelBtn">Batal</button>
            </div>

        </div>
    </div>

    @if(session('success'))
        <p>{{ session('success') }}</p>
    @endif

    @if($errors->any())
        <ul>
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif
@endsection

@section('js')
    <script src="https://cdnjs.cloudflare.com/ajax/libs/croppie/2.6.5/croppie.min.js"></script>
@endsection
