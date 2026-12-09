@extends($layout)

@section('content')
{{-- Halaman pesan pribadi: daftar percakapan + isi percakapan (komponen sama dengan popup, public/js/pesan.js). --}}
<div class="container-xxl flex-grow-1 container-p-y">
  <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
    <div>
      <h4 class="fw-bold mb-0">Pesan</h4>
      <small class="text-muted">Pesan pribadi antar user: teks, balas, foto, dan pesan suara. Foto & suara dikompres otomatis.</small>
    </div>
  </div>
  <div class="pesan-app" data-mode="page" data-dengan="{{ $dengan }}"></div>
</div>
@endsection
