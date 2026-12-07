@extends('layouts.app_sneat')

@section('title', 'Laporan Kegiatan')

@section('content')
<div class="card">
    <div class="card-header card-header-toolbar">
        <div class="d-flex gap-2">
            <a href="{{ route('laporan.create') }}" class="btn btn-primary flex-grow-1"><i class="bx bx-plus me-1"></i> Buat Laporan</a>
            <a href="{{ route('laporan-gabung.index') }}" class="btn btn-outline-primary flex-grow-1" title="Tim susulan / pengganti: ikut laporan yang sudah dibuat PIC pertama"><i class="bx bx-group me-1"></i> Gabung</a>
        </div>
        <form action="{{ route('laporan.index') }}" method="GET" class="d-flex flex-wrap gap-2">
            <div class="input-group flex-grow-1" style="min-width: 12rem;">
                <input type="search" name="search" class="form-control" placeholder="Cari jenis / kegiatan" value="{{ request('search') }}">
                <button type="submit" class="btn btn-primary" title="Cari"><i class="bx bx-search"></i></button>
            </div>
            <select name="filter" class="form-select w-auto flex-grow-1" onchange="this.form.submit()">
                <option value="">Semua Laporan</option>
                <option value="lembur" {{ request('filter') == 'lembur' ? 'selected' : '' }}>Laporan Lembur</option>
            </select>
        </form>
    </div>
    <div class="table-responsive">
        <table class="table table-stack align-middle">
            <thead>
                <tr>
                    <th class="text-center">Tanggal</th>
                    <th>Jenis</th>
                    <th>Kegiatan</th>
                    <th class="text-center">Status</th>
                    <th class="text-center">Aksi</th>
                </tr>
            </thead>
            <tbody class="table-border-bottom-0">
                @forelse($laporan as $data)
                    <tr>
                        <td class="text-center text-nowrap" data-label="Tanggal">{{ $data->tanggal_kegiatan }}</td>
                        <td data-label="Jenis"><span class="text-capitalize">{{ $data->jenis_kegiatan }}</span> {{ $data->mitra['nama'] ?? ''}}</td>
                        <td class="ts-full">
                            <div>{!! nl2br(e($data->keterangan_kegiatan)) !!}</div>
                            @foreach ($data->support as $item)
                              <span class="d-inline-block me-2 text-primary small">&commat;{{ $item['name'] }}</span>
                            @endforeach
                            @foreach ($data->supportHelper as $helper)
                              <span class="d-inline-block me-2 text-primary small">&commat;{{ $helper['name'] }} <span class="text-muted">~ Helper</span></span>
                            @endforeach
                            @if ($data->kendaraan)
                                <div class="small text-muted mt-1">
                                    {{ $data->kendaraan->jenis === 'Mobil' ? '🚗' : ($data->kendaraan->jenis === 'Motor' ? '🛵' : '🚲') }}
                                    {{ $data->kendaraan->jenis }} {{ $data->kendaraan->nama }}
                                </div>
                            @endif
                        </td>
                        <td class="text-center" data-label="Status">
                          <div class="d-flex flex-wrap flex-md-column align-items-center gap-1">
                            <span class="badge bg-label-{{ \App\Models\LaporanKerja::warnaStatus($data->status) }} badge-status">
                              {{ $data->status ?? 'null' }}
                            </span>
                            @if ($wo = ($woAsal ?? [])[$data->id] ?? null)
                              <span class="badge bg-label-info" title="Laporan dari work order">Dari {{ $wo->nomor }}</span>
                              @if ($wo->jumlah_mulai > 1 && in_array($data->status, ['draft', 'reject'], true))
                                <span class="badge bg-label-warning" title="Work order sempat ditunda: jam laporan perlu diperiksa">Periksa jam</span>
                              @endif
                            @endif

                            @if ($data->status === 'reject' || $data->status === 'pending')
                              <button type="button" class="btn badge bg-label-primary px-2 py-1" data-chat-laporan="{{ $data->id }}">
                                <span class="d-flex align-items-center" data-laporan-id="{{ $data->id }}">
                                  <i class="bx bx-comment-detail me-1"></i>
                                  <span>Komentar</span>
                                  <span class="notif-chat badge rounded-pill bg-danger ms-1"
                                        style="{{ $data->chatCount > 0 ? '' : 'display:none' }}">
                                    {{ $data->chatCount ?: '' }}
                                  </span>
                                </span>
                              </button>
                            @endif
                          </div>
                        </td>

                        <td class="text-center ts-aksi">
                            <button type="button" class="btn btn-sm btn-outline-primary d-md-none" data-bs-toggle="modal" data-bs-target="#laporanModal" data-id="{{ $data->id }}"><i class="bx bx-show-alt me-1"></i> Detail</button>
                            @if ($data->status != 'selesai' && $data->status != 'pending')
                                <a class="btn btn-sm btn-outline-secondary d-md-none" href="{{ route('laporan.edit', $data->id) }}"><i class="bx bx-edit-alt me-1"></i> Edit</a>
                            @endif
                            <div class="dropdown {{ $data->status != 'selesai' && $data->status != 'pending' && (string) $data->user_id === (string) session('user_id') ? '' : 'd-none d-md-block' }}">
                                <button type="button" class="btn p-0 dropdown-toggle hide-arrow" data-bs-toggle="dropdown">
                                    <i class="bx bx-dots-vertical-rounded"></i>
                                </button>
                                <div class="dropdown-menu">
                                    {{-- <a class="dropdown-item" href="{{ route('laporan.show', $data->id) }}"><i class="bx bx-show-alt me-2"></i> Show</a> --}}
                                    <button type="button" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#laporanModal" data-id="{{ $data->id }}">
                                        <i class="bx bx-show-alt me-2"></i> Show
                                    </button>
                                    @if ($data->status != 'selesai' && $data->status != 'pending')
                                        <a class="dropdown-item" href="{{ route('laporan.edit', $data->id) }}"><i class="bx bx-edit-alt me-2"></i> Edit</a>
                                    @endif
                                    @if ($data->status != 'selesai' && $data->status != 'pending')
                                        @if ((string) $data->user_id === (string) session('user_id'))
                                            <form action="{{ route('laporan.destroy', $data->id) }}" method="POST" onsubmit="return confirm('Apakah Anda yakin ingin menghapus data ini?');">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="dropdown-item"><i class="bx bx-trash me-1"></i> Delete</button>
                                            </form>
                                        @endif
                                    @endif
                                </div>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-center text-muted py-4 ts-full">Belum ada laporan.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
<div class="mt-4">
    {{ $laporan->withQueryString()->links('pagination::bootstrap-5') }}
</div>

<!-- Modal -->
<div class="modal fade" id="laporanModal" tabindex="-1" aria-labelledby="laporanModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-scrollable modal-fullscreen-sm-down">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="laporanModalLabel">Detail Laporan Kerja</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <!-- Data Laporan -->
        <p><strong>Teknisi:</strong> <span id="laporanUser"></span></p>
        <p id="titleTeknisi" style="display: none;" class="mb-0"><strong>Team Support:</strong> <ul id="laporanTeknisi"></ul></p>
        <p><strong>Tanggal:</strong> <span id="laporanTanggal"></span></p>
        <p><strong>Jenis Kegiatan:</strong> <span id="laporanJenis"></span> <span id="laporanMitra"></span></p>
        <p><strong>Keterangan Kegiatan:</strong> <span id="laporanKeterangan"></span></p>
        <p><strong>Jam Mulai:</strong> <span id="laporanJamMulai"></span></p>
        <p><strong>Jam Selesai:</strong> <span id="laporanJamSelesai"></span></p>
        <p><strong>Alamat:</strong> <span id="laporanAlamat"></span></p>

        <!-- Daftar Barang -->
        <div class="col-md-6">
            <div class="card h-100 mb-0" id="titleBarang" style="display: none;">
                <h6 class="card-header mb-0">Daftar Barang Keluar</h6>
                <div class="card-body">
                    <ul id="laporanBarang"></ul>
                </div>
            </div>
        </div>

        <!-- Daftar Barang Kembali -->
        <div class="col-md-6">
            <div class="card border-warning mt-1" id="titleBarangKembali" style="display: none;">
                <h6 class="card-header mb-0">Daftar Barang Kembali</h6>
                <div class="card-body">
                    <ul id="laporanBarangKembali"></ul>
                </div>
            </div>
        </div>

        <!-- Galeri Foto -->
        <h6 class="mt-3">Galeri Foto</h6>
        <ul id="laporanGaleri" class="list-unstyled d-flex align-items-center avatar-group mb-0 z-2"></ul>
      </div>
      
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-primary me-auto" id="laporanKomentar" data-chat-laporan=""><i class="bx bx-comment-detail me-1"></i> Komentar</button>
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Tutup</button>
      </div>
    </div>
  </div>
</div>
{{-- end Modal --}}

{{-- modal image --}}
<!-- Modal untuk gambar besar -->
<div class="modal fade" id="imageModal" tabindex="-1" aria-labelledby="imageModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="imageModalLabel">Dokumentasi</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <img id="popupImage" src="" alt="Dokumentasi" class="img-fluid">
      </div>
    </div>
  </div>
</div>

{{-- end modal image --}}

@endsection

@section('js')
{{-- Redirect to Chat Whastapp (dulu tercetak di luar section = sebelum <html>) --}}
@if (session('whatsappLink'))
    <script>
        window.open(@json(session('whatsappLink')), '_blank');
    </script>
@endif

{{-- menampilkan show button --}}
<script>
    function timeFormat(timeString) {
        // Asumsikan timeString dalam format "HH:MM:SS"
        var timeParts = timeString.split(':');
        var hour = timeParts[0];
        var minute = timeParts[1];
        return `${hour}:${minute}`;  // format 24 jam, hanya jam dan menit
    }
    document.addEventListener('DOMContentLoaded', function () {
        var laporanModal = document.getElementById('laporanModal');
        var imageModal = new bootstrap.Modal(document.getElementById('imageModal'));
        var popupImage = document.getElementById('popupImage');
        
        laporanModal.addEventListener('show.bs.modal', function (event) {
            // Ambil tombol yang memicu modal
            var button = event.relatedTarget;
            var laporanId = button.getAttribute('data-id');
            document.getElementById('laporanKomentar').setAttribute('data-chat-laporan', laporanId);
            
            // Lakukan ajax untuk mengambil data laporan
            fetch(@json(url('/laporan')) + '/' + laporanId, { headers: { 'Accept': 'application/json' } })
                .then(response => response.json())
                .then(data => {
                    // Isi data laporan
                    document.getElementById('laporanUser').textContent = data.laporan.user.name;
                    document.getElementById('laporanTanggal').textContent = data.laporan.tanggal_kegiatan;
                    document.getElementById('laporanJenis').textContent = data.laporan.jenis_kegiatan;
                    document.getElementById('laporanMitra').textContent = data.laporan.mitra;
                    document.getElementById('laporanKeterangan').textContent = data.laporan.keterangan_kegiatan;
                    document.getElementById('laporanJamMulai').textContent = timeFormat(data.laporan.jam_mulai);
                    document.getElementById('laporanJamSelesai').textContent = timeFormat(data.laporan.jam_selesai) + ((data.laporan.tanggal_selesai && String(data.laporan.tanggal_selesai).slice(0, 10) !== String(data.laporan.tanggal_kegiatan).slice(0, 10)) ? ' (selesai ' + String(data.laporan.tanggal_selesai).slice(0, 10) + ')' : '');
                    document.getElementById('laporanAlamat').textContent = data.laporan.alamat_kegiatan;

                    // Isi daftar barang keluar
                    var teknisiList = document.getElementById('laporanTeknisi');
                    var titleTeknisi = document.getElementById('titleTeknisi');

                    // Kosongkan list barang
                    teknisiList.innerHTML = '';

                    if (data.teknisi.length > 0) {
                        // Jika ada data barang kembali, tampilkan judul dan list barang
                        titleTeknisi.style.display = 'block';

                        data.teknisi.forEach(function(teknisi) {
                            var li = document.createElement('li');
                            li.textContent = `${teknisi.name}`;
                            teknisiList.appendChild(li);
                        });
                    } else {
                        // Jika tidak ada data barang, sembunyikan judul
                        titleTeknisi.style.display = 'none';
                    }

                    // Isi daftar barang keluar
                    var barangList = document.getElementById('laporanBarang');
                    var titleBarang = document.getElementById('titleBarang');

                    // Kosongkan list barang
                    barangList.innerHTML = '';

                    if (data.barangKeluarView.length > 0) {
                        // Jika ada data barang kembali, tampilkan judul dan list barang
                        titleBarang.style.display = 'block';

                        data.barangKeluarView.forEach(function(barang) {
                            var li = document.createElement('li');
                            li.textContent = `${barang.nama} | x${barang.jumlah} ${barang.satuan}`;
                            barangList.appendChild(li);
                        });
                    } else {
                        // Jika tidak ada data barang, sembunyikan judul
                        titleBarang.style.display = 'none';
                    }

                    // Isi daftar barang kembali
                    var barangList = document.getElementById('laporanBarangKembali');
                    var titleBarangKembali = document.getElementById('titleBarangKembali');

                    // Kosongkan list barang
                    barangList.innerHTML = '';

                    if (data.barangKembaliView.length > 0) {
                        // Jika ada data barang kembali, tampilkan judul dan list barang
                        titleBarangKembali.style.display = 'block';

                        data.barangKembaliView.forEach(function(barang) {
                            var li = document.createElement('li');
                            li.textContent = `${barang.nama} | x${barang.jumlah} ${barang.satuan}`;
                            barangList.appendChild(li);
                        });
                    } else {
                        // Jika tidak ada data barang, sembunyikan judul
                        titleBarangKembali.style.display = 'none';
                    }


                    // Isi galeri foto
                    var galeriList = document.getElementById('laporanGaleri');
                    galeriList.innerHTML = '';
                    data.galeri.forEach(function(foto) {
                        var li = document.createElement('li');
                        li.setAttribute('data-bs-toggle', 'tooltip');
                        li.setAttribute('data-popup', 'tooltip-custom');
                        li.setAttribute('data-bs-placement', 'top');
                        li.setAttribute('aria-label', 'Dokumentasi');
                        li.setAttribute('data-bs-original-title', 'Dokumentasi');
                        li.classList.add('avatar', 'avatar-sm', 'pull-up');

                        var img = document.createElement('img');
                        img.src = @json(asset('storage')) + '/' + foto.file_path;
                        img.alt = 'Dokumentasi';
                        img.style.cursor = 'pointer';
                        img.onclick = function() {
                            popupImage.src = img.src;  // Set gambar di modal
                            imageModal.show();  // Tampilkan modal
                        };

                        li.appendChild(img);
                        galeriList.appendChild(li);
                    });
                });
        });
    });
</script>

{{-- komentar laporan: modal live chat & badge di-handle global oleh layouts/partials/chat_laporan --}}
@endsection