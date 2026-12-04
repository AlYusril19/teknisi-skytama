@extends('layouts.app_sneat')

@section('title', 'Riwayat Laporan')

@section('content')
<div class="card">
    <div class="card-header card-header-toolbar">
        <h5 class="mb-0">Riwayat Laporan Selesai</h5>
        <form action="{{ route('laporan-all.index') }}" method="GET" class="d-flex flex-wrap gap-2">
            @if (request('transaksi'))
                <input type="hidden" name="transaksi" value="{{ request('transaksi') }}">
            @endif
            <div class="input-group flex-grow-1" style="min-width: 12rem;">
                <input type="search" name="search" class="form-control" placeholder="Cari kegiatan" value="{{ request('search') }}">
                <button type="submit" class="btn btn-primary" title="Cari"><i class="bx bx-search"></i></button>
            </div>
            <select name="filter" class="form-select w-auto flex-grow-1" onchange="this.form.submit()">
                <option value="">Semua Laporan</option>
                <option value="lembur" {{ request('filter') == 'lembur' ? 'selected' : '' }}>Laporan Lembur</option>
            </select>
        </form>
    </div>
    <div class="px-4 pb-2 small text-muted">
        <span class="badge bg-label-warning">kuning</span> selesai di atas 17:00 &nbsp;
        <span class="badge bg-label-danger">merah</span> lewat tengah malam
    </div>
    <div class="table-responsive">
        <table class="table table-stack align-middle">
            <thead>
                <tr>
                    <th class="text-center" width="5%">No</th>
                    <th>Teknisi</th>
                    <th class="text-center">Tanggal</th>
                    <th>Kegiatan</th>
                    <th class="text-center">Jam Kerja</th>
                    <th class="text-center">Aksi</th>
                </tr>
            </thead>
            <tbody class="table-border-bottom-0">
                @forelse($laporan as $data)
                    <tr class="{{ $data->jam_selesai < $data->jam_mulai ? 'table-danger' : ($data->jam_selesai > '17:00' ? 'table-warning' : '') }}">
                        <td class="text-center d-none d-md-table-cell"><strong>{{ $laporan->firstItem() + $loop->index }}</strong></td>
                        <td data-label="Teknisi" class="fw-semibold">{{ $data->user['name'] ?? '-' }}</td>
                        <td class="text-center text-nowrap" data-label="Tanggal">
                            {{ $data->tanggal_kegiatan }}
                            @if ($data->jam_selesai < $data->jam_mulai)
                                <br class="d-none d-md-inline"><span class="d-md-none">→</span> {{ \Carbon\Carbon::parse($data->tanggal_kegiatan)->addDay()->format('Y-m-d') }}
                            @endif
                        </td>
                        <td class="ts-full">
                            <div>{!! nl2br(e($data->keterangan_kegiatan)) !!}</div>
                            @foreach ($data->support as $item)
                                <span class="d-inline-block me-2 text-primary small">&commat;{{ $item['name'] }}</span>
                            @endforeach
                            @if ($data->diskon != null)
                                <span class="badge bg-danger rounded-pill">{{ $data->diskon }}% Off</span>
                            @endif
                        </td>
                        <td class="text-center text-nowrap" data-label="Jam Kerja">{{ formatTime($data->jam_mulai) }} - {{ formatTime($data->jam_selesai) }}{{ $data->labelLewatHari() }}</td>
                        <td class="text-center ts-aksi">
                            <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#laporanModal" data-id="{{ $data->id }}">
                                <i class="bx bx-show-alt me-1"></i> Detail
                            </button>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-muted py-4 ts-full">Tidak ada laporan.</td></tr>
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
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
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
@if (session('whatsappLink'))
    <script>
        window.open(@json(session('whatsappLink')), '_blank');
    </script>
@endif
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
@endsection