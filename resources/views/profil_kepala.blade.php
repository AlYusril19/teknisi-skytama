{{--
  Kepala halaman profil (semua tab: Akun, Notifikasi, Keamanan, Rekening).
  Tata letak sama dengan profil web Gudang & Billing: kartu foto + identitas, tab, lalu isi tab.
  Klik foto = popup foto besar. Unggah foto tetap lewat crop (public/js/post_profil.js, id elemen dipertahankan).
--}}
@php
    $fotoProfil = $userProfil ? config('api.base_url') . '/storage/' . $userProfil : asset('sneat/assets/img/avatars/1.png');
    $statusAkun = $user['status'] ?? null;
@endphp

{{-- pesan sukses & error ditampilkan layout (layouts.partials.alerts) --}}
<div class="card mb-4">
    <div class="card-body">
        <form id="formUploadPhoto" enctype="multipart/form-data" class="d-flex flex-column flex-sm-row align-items-center gap-4">
            @csrf
            <button type="button" class="profil-foto-tombol" data-bs-toggle="modal" data-bs-target="#modalFotoProfil" title="Lihat foto profil" aria-label="Lihat foto profil">
                <img src="{{ $fotoProfil }}" alt="Foto profil" class="d-block rounded" height="100" width="100" id="uploadedAvatar" />
                <span class="profil-foto-zoom"><i class="bx bx-zoom-in"></i></span>
            </button>
            <div class="flex-grow-1 text-center text-sm-start">
                <h5 class="mb-1">{{ $user['name'] ?? $userName }}</h5>
                <div class="text-muted small mb-2">{{ $user['email'] ?? '' }}</div>
                <span class="badge bg-label-primary text-capitalize">{{ str_replace('_', ' ', (string) $userRole) }}</span>
                @if ($statusAkun)
                    <span class="badge bg-label-{{ $statusAkun === 'aktif' ? 'success' : 'secondary' }} text-capitalize">{{ $statusAkun }}</span>
                @endif
            </div>
            <div class="text-center text-sm-end">
                <label for="photo" class="btn btn-primary mb-1" tabindex="0">
                    <i class="bx bx-upload me-1"></i> Ganti foto
                    <input type="file" id="photo" name="photo" class="account-file-input" hidden accept="image/*" data-url="{{ route('profil.foto') }}" />
                </label>
                <button type="button" class="account-image-reset" hidden></button>
                <div class="small text-muted">JPG, PNG, WebP atau GIF, ukuran berapa pun:<br class="d-none d-sm-inline"> foto otomatis dipotong &amp; dikompres.</div>
            </div>
        </form>
    </div>
</div>

@include('navbar_profile_user')

{{-- Popup foto profil --}}
<div class="modal fade" id="modalFotoProfil" tabindex="-1" aria-labelledby="judulFotoProfil" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="judulFotoProfil">{{ $user['name'] ?? $userName }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body text-center">
                <img src="{{ $fotoProfil }}" alt="Foto profil {{ $user['name'] ?? $userName }}" class="img-fluid rounded profil-foto-besar">
            </div>
            <div class="modal-footer">
                <label for="photo" class="btn btn-primary mb-0" data-bs-dismiss="modal"><i class="bx bx-upload me-1"></i> Ganti foto</label>
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

{{-- Potong foto sebelum diunggah (id dipakai post_profil.js; ditampilkan dengan style.display) --}}
<div id="cropModal" class="profil-crop" style="display:none;">
    <div class="card profil-crop-kartu">
        <h5 class="card-header">Potong foto</h5>
        <div class="card-body"><div id="cropContainer"></div></div>
        <div class="card-footer d-flex justify-content-end gap-2">
            <button type="button" id="cropCancelBtn" class="btn btn-outline-secondary">Batal</button>
            <button type="button" id="cropSaveBtn" class="btn btn-primary">Simpan &amp; unggah</button>
        </div>
    </div>
</div>

<style>
    .profil-foto-tombol { position: relative; padding: 0; border: 0; background: none; border-radius: .5rem; cursor: zoom-in; }
    .profil-foto-tombol img { object-fit: cover; }
    .profil-foto-zoom { position: absolute; inset: 0; display: flex; align-items: center; justify-content: center; border-radius: .5rem;
        background: rgba(0, 0, 0, .35); color: #fff; font-size: 1.75rem; opacity: 0; transition: opacity .15s; }
    .profil-foto-tombol:hover .profil-foto-zoom, .profil-foto-tombol:focus-visible .profil-foto-zoom { opacity: 1; }
    .profil-foto-besar { max-height: 70vh; object-fit: contain; }
    .profil-crop { position: fixed; inset: 0; z-index: 2000; background: rgba(0, 0, 0, .5); overflow-y: auto; }
    .profil-crop-kartu { max-width: 380px; margin: 8vh auto; }
</style>
