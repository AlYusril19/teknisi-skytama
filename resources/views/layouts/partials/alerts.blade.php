{{-- Pesan flash bersama untuk semua layout.
     Pesan sukses hilang sendiri (assets/js/main_js); peringatan & error tetap tampil (alert-tetap) sampai ditutup,
     supaya sempat dibaca dan diperbaiki. --}}
@foreach (['success' => 'success', 'warning' => 'warning', 'error' => 'danger'] as $key => $type)
  @if (session($key))
    <div class="alert alert-{{ $type }} alert-dismissible fade show {{ $key === 'success' ? '' : 'alert-tetap' }}" role="alert">
      {{ session($key) }}
      <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
  @endif
@endforeach

@if ($errors->any())
  <div class="alert alert-danger alert-dismissible fade show alert-tetap" role="alert" id="alert-messages">
    @foreach ($errors->all() as $error)
      <div>{{ $error }}</div>
    @endforeach
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
  </div>
@endif
