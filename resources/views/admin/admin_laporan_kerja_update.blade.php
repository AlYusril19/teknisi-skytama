@extends('layouts.app_sneat_admin')

@section('content')

<div class="row">
  <div class="col-md-12">
    @include('admin.navbar_laporan_admin')

    <div class="row g-6 mt-3">
      @foreach($laporans as $laporan)
        <div class="col-xl-4 col-lg-6 col-md-6 mb-3">
          <div class="card 
            {{ $laporan->customer_name ? 'alert-primary' : '' }}
            {{ $laporan->jam_selesai < $laporan->jam_mulai ? 'alert-danger' : '' }}
          ">
            <div class="card-body">
              <div class="d-flex align-items-start">
                {{-- keterangan staff kerja --}}
                <div class="flex-grow-1 me-3">
                  <div class="me-2">
                    <h5 class="mb-0 text-heading">{{ $laporan->jenis_kegiatan }}</h5>
                    <small class="fw-medium">Staff: </small>
                    <small>{{ $laporan->user['name'] ?? '-' }}</small>

                    <div class="client-info text-body">
                      @foreach ($laporan->support as $item)
                        <small class="mb-0 text-primary">&commat;{{ $item['name'] }}</small>
                      @endforeach
                      @foreach ($laporan->supportHelper as $item)
                        <small class="mb-0 text-primary">&commat;{{ $item['name'] }} ~ helper</small>
                      @endforeach
                    </div>

                    <div class="client-info text-body">
                      <small class="fw-medium">Alamat: </small>
                      <small>{{ $laporan->alamat_kegiatan ?? '-' }}</small>
                    </div>
                  </div>
                </div>

                {{-- keterangan date time dan mitra --}}
                <div class="flex-shrink-0 text-end">
                  <p class="mb-0">Date: {{ $laporan->tanggal_kegiatan ?? '-' }}</p>
                  <p class="mb-0 {{ $laporan->jam_selesai < $laporan->jam_mulai ? 'alert-danger' : '' }}">
                    Time:
                    {{ \Carbon\Carbon::parse($laporan->jam_mulai)->format('H:i') ?? '-' }}
                    -
                    {{ \Carbon\Carbon::parse($laporan->jam_selesai)->format('H:i') }}
                  </p>

                  @if ($laporan->customer_name)
                    <p class="mb-0">Mitra: {{ $laporan->customer_name }}</p>
                  @endif
                </div>
              </div>

              <h6 class="mb-0 mt-3">Keterangan Kegiatan :</h6>
              <p class="mb-2 pb-1">
                {!! nl2br(e($laporan->keterangan_kegiatan ?? '-')) !!}
                @if ($laporan->kendaraan)
                  @if ($laporan->kendaraan->jenis === 'Mobil')
                  <h4 class="d-inline-block me-1">🚗</h4><small>{{ $laporan->kendaraan->jenis }} {{ $laporan->kendaraan->nama }}</small>
                  @endif
                  @if ($laporan->kendaraan->jenis === 'Motor')
                  <h4 class="d-inline-block me-1">🛵</h4><small>{{ $laporan->kendaraan->jenis }} {{ $laporan->kendaraan->nama }}</small>
                  @else
                  <h4 class="d-inline-block me-1">🚲</h4><small>{{ $laporan->kendaraan->jenis }} {{ $laporan->kendaraan->nama }}</small>
                  @endif
                  <br>
                @endif
              </p>

              {{-- barang keluar --}}
              @if ($laporan->barangKeluarView)
                <div class="bg-info text-dark">
                  <h6 class="mb-0 text-dark">Daftar Barang Keluar</h6>
                  <ul class="mb-0">
                    @foreach ($laporan->barangKeluarView as $barang)
                      <li>{{ $barang['nama'] ?? '-' }} | x{{ $barang['jumlah'] ?? '-' }} {{ $barang['satuan'] ?? '' }}</li>
                    @endforeach
                  </ul>
                </div>
              @endif

              {{-- barang kembali --}}
              @if ($laporan->barangKembaliView)
                <div class="bg-warning text-dark mt-2">
                  <h6 class="mb-0 text-dark">Daftar Barang Kembali</h6>
                  <ul class="mb-0">
                    @foreach ($laporan->barangKembaliView as $barang)
                      <li>{{ $barang['nama'] ?? '-' }} | x{{ $barang['jumlah'] ?? '-' }} {{ $barang['satuan'] ?? '' }}</li>
                    @endforeach
                  </ul>
                </div>
              @endif
            </div>

            {{-- FORM --}}
            <form method="POST" action="{{ route('laporan-admin.update', $laporan->id) }}" enctype="multipart/form-data">
              @csrf
              @method('PUT')

              <div class="card-body border-top">
                @if ($laporan->customer_id)
                  <div class="row mb-2">
                    <div class="col-6">
                      <div class="input-group mt-0">
                        <input type="number" class="form-control" name="diskon" placeholder="diskon"
                          value="{{ $laporan->diskon ?? '' }}">
                        <span class="input-group-text">%</span>
                      </div>
                    </div>
                    @if ($laporan->transport_hari_ini)
                      <div class="kendaraan-wrapper d-none col-6">
                        <input type="number" class="form-control" name="kendaraan" placeholder="jumlah kendaraan" min="0">
                      </div>
                      @else
                        <div class="col-6">
                          <input type="number" class="form-control" name="kendaraan" placeholder="jumlah kendaraan" min="0">
                        </div>
                    @endif
                  </div>
                @endif
                {{--  --}}
                <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
                  {{-- Foto dokumentasi --}}
                  <div class="d-flex flex-wrap gap-2 mb-2" style="flex: 1 1;">
                    @php $maxFoto = 3; @endphp
                    @foreach ($laporan->galeri as $foto)
                      @php $fotoUrl = asset('storage/' . $foto->file_path); @endphp
                      @if ($loop->index < $maxFoto)
                        <div class="avatar avatar-sm" style="cursor: pointer;" title="Dokumentasi" onclick="openImageModal('{{ $fotoUrl }}')">
                          <img src="{{ $fotoUrl }}" alt="Dokumentasi" loading="lazy" decoding="async">
                        </div>
                      @else
                        {{-- foto tambahan baru diunduh setelah tombol "Lihat semua" diklik --}}
                        <div class="avatar avatar-sm d-none foto-extra" style="cursor: pointer;" title="Dokumentasi" onclick="openImageModal('{{ $fotoUrl }}')">
                          <img data-src="{{ $fotoUrl }}" alt="Dokumentasi" decoding="async">
                        </div>
                      @endif
                    @endforeach
                    @if ($laporan->galeri->count() > $maxFoto)
                      <button type="button" class="btn btn-sm btn-outline-secondary btn-foto-toggle align-self-center"
                        data-label-more="+{{ $laporan->galeri->count() - $maxFoto }} foto"
                        onclick="toggleFotoExtra(this)">
                        +{{ $laporan->galeri->count() - $maxFoto }} foto
                      </button>
                    @endif
                  </div>

                  {{-- Shift, Mobil, Transport --}}
                  <div class="d-flex flex-column">
                    @if($laporan->customer_id)
                      <div class="d-flex gap-1 mb-1">
                        <input type="checkbox" name="libur_nasional"> <span>LibNas</span>
                      </div>
                    @endif
                    @if (!$laporan->customer_id)
                      <div class="d-flex gap-1 mb-1">
                        <input type="checkbox" name="transport"> <span>Transport</span>
                      </div>
                    @elseif($laporan->transport_hari_ini)
                      <div class="d-flex gap-1 mb-1">
                        <input type="checkbox" name="transport_mitra" class="transport-checkbox"
                          data-sudah-transport="{{ $laporan->transport_hari_ini ? 1 : 0 }}">
                        <span>Transport</span>
                      </div>
                      <div class="mobil-wrapper d-none gap-1 mb-1"> 
                        <input type="checkbox" name="mobil">
                        <span>Mobil</span>
                      </div>
                      <small class="text-danger ms-2">
                        (Sudah ada Transport ⚠️)
                      </small>
                    @else
                      <div class="d-flex gap-1 mb-1">
                        <input type="checkbox" name="mobil"> <span>Mobil</span>
                      </div>
                    @endif
                    <div class="d-flex gap-1 mb-1">
                      {{-- <input type="checkbox" name="shift" value="2"> <span>Shift 2</span> --}}
                      <input type="time" class="form-control" id="shift" name="shift" placeholder="Jam Masuk">
                    </div>
                  </div>
                </div>
                {{--  --}}
                <div class="card-body border-top">
                  <div class="d-flex justify-content-between">
                    <div class="d-flex gap-1">
                      <button type="submit" name="status" value="selesai" class="btn badge bg-label-success">Accept</button>
                      <button type="submit" name="status" value="reject" class="btn badge bg-label-danger">Reject</button>

                      <button type="button" class="btn badge bg-label-primary"
                        data-chat-laporan="{{ $laporan->id }}">
                        <span class="d-flex align-items-center" data-laporan-id="{{ $laporan->id }}">
                          <i class="bx bx-comment-detail me-1"></i>
                          Comment
                          <span class="notif-chat badge rounded-pill bg-danger ms-1"
                            style="{{ $laporan->chatCount > 0 ? '' : 'display:none' }}">
                            {{ $laporan->chatCount ?: '' }}
                          </span>
                        </span>
                      </button>
                    </div>
                  </div>
                </div>
              </div>
            </form>
          </div>
        </div>
      @endforeach
      <div class="mt-4 d-flex justify-content-center">
        {{ $laporans->links('pagination::bootstrap-5') }}
      </div>
    </div>
  </div>
</div>

{{-- Modal --}}
<!-- Modal untuk menampilkan gambar -->
<div class="modal fade" id="imageModal" tabindex="-1" aria-labelledby="imageModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="imageModalLabel">Dokumentasi</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <img id="modalImage" src="" alt="Dokumentasi" class="img-fluid">
            </div>
        </div>
    </div>
</div>


@endsection
{{-- Redirect to Chat Whastapp --}}
@if (session('whatsappLink'))
    <script>
        window.open('{{ session('whatsappLink') }}', '_blank');
    </script>
@endif
@section('js')
{{-- script galeri laporan --}}
<script>
    function openImageModal(imageSrc) {
        // Set the src of the image inside the modal to the clicked image
        document.getElementById('modalImage').src = imageSrc;

        // Show the modal
        var imageModal = new bootstrap.Modal(document.getElementById('imageModal'));
        imageModal.show();
    }

    // Tampilkan / sembunyikan foto ke-4 dan seterusnya dalam satu laporan
    function toggleFotoExtra(button) {
        const container = button.parentElement;
        const extras = container.querySelectorAll('.foto-extra');
        const showing = button.dataset.showing === '1';

        extras.forEach(function (el) {
            const img = el.querySelector('img[data-src]');
            if (img) { // unduh gambar hanya saat pertama kali ditampilkan
                img.src = img.dataset.src;
                img.removeAttribute('data-src');
            }
            el.classList.toggle('d-none', showing);
        });

        button.dataset.showing = showing ? '0' : '1';
        button.textContent = showing ? button.dataset.labelMore : 'Sembunyikan';
    }
</script>

{{-- komentar laporan: modal live chat & badge di-handle global oleh layouts/partials/chat_laporan --}}

 {{-- Script Transport Exist Mitra --}}
{{-- <script>
  document.querySelectorAll('input[name="transport_mitra"]').forEach(el => {
    el.addEventListener('change', function() {
      if (this.checked && this.dataset.sudahTransport === "1") {
        if (!confirm("Transport sudah pernah dihitung hari ini. Yakin ingin tambah lagi?")) {
          this.checked = false;
        }
      }
    });
  });
</script> --}}

{{-- Script Transport Mobil Mitra --}}
<script>
document.addEventListener('DOMContentLoaded', function () {

  document.querySelectorAll('.transport-checkbox').forEach(function (checkbox) {
    const card = checkbox.closest('.card');
    const mobilWrapper = card.querySelector('.mobil-wrapper');
    const kendaraanWrapper = card.querySelector('.kendaraan-wrapper');
    
    // Selector untuk input di dalamnya agar bisa di-reset
    const mobilInput = mobilWrapper?.querySelector('input[name="mobil"]');
    const kendaraanInput = kendaraanWrapper?.querySelector('input[name="kendaraan"]');

    // Fungsi sakti untuk muncul/sembunyi
    const toggleTransportExtras = (isChecked) => {
      if (isChecked) {
        // Munculkan semua
        mobilWrapper?.classList.remove('d-none');
        kendaraanWrapper?.classList.remove('d-none');
      } else {
        // Sembunyikan semua
        mobilWrapper?.classList.add('d-none');
        kendaraanWrapper?.classList.add('d-none');
        
        // Reset data agar tidak terkirim ke server saat hidden
        if (mobilInput) mobilInput.checked = false;
        if (kendaraanInput) kendaraanInput.value = ''; 
      }
    };

    // 1. Cek kondisi awal (saat page load)
    toggleTransportExtras(checkbox.checked);

    // 2. Event Listener saat klik checkbox transport
    checkbox.addEventListener('change', function () {
      // Logika konfirmasi jika sudah pernah transport hari ini
      if (this.checked && this.dataset.sudahTransport === "1") {
        if (!confirm("Transport sudah pernah dihitung hari ini. Yakin ingin tambah lagi?")) {
          this.checked = false;
          toggleTransportExtras(false);
          return;
        }
      }
      
      toggleTransportExtras(this.checked);
    });
  });
});
</script>

@endsection
