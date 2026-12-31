@extends('layouts.app_sneat_admin')

@section('content')

<div class="row">
  <div class="col-md-12">
    @include('admin.navbar_laporan_admin')
    <div class="card mt-3">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <h5 class="mb-0">Daftar Laporan Kerja</h5>
            <form action="{{ route('laporan-admin.index') }}" method="GET">
                <div class="d-flex flex-wrap gap-2" data-filter-laporan>
                    @php $adaFilter = request('filter') || $pekerjaan || $kelompok || request('mitra') || $kantorDipilih; @endphp
                    <div class="input-group w-auto flex-grow-1">
                        <input type="search" name="search" class="form-control" style="min-width: 10rem" placeholder="{{ $adaFilter ? 'Cari di hasil filter' : 'Cari kegiatan' }}" aria-label="Cari laporan" value="{{ request('search') }}">
                        <button type="submit" class="btn btn-outline-primary" title="Cari" aria-label="Cari"><i class="bx bx-search"></i></button>
                    </div>
                    {{-- filter dari dashboard ikut terbawa saat pilihan lain diubah --}}
                    @foreach (['dari', 'sampai', 'jenis', 'teknisi'] as $kunci)
                        @if (request()->filled($kunci))<input type="hidden" name="{{ $kunci }}" value="{{ request($kunci) }}">@endif
                    @endforeach
                    <select name="filter" class="form-select w-auto flex-grow-1" onchange="this.form.submit()" aria-label="Lembur / kegiatan keluar">
                        <option value="">Semua Laporan</option>
                        <option value="lembur" {{ request('filter') == 'lembur' ? 'selected' : '' }}>Laporan Lembur</option>
                        <option value="transport" {{ request('filter') == 'transport' ? 'selected' : '' }}>Kegiatan Keluar</option>
                    </select>
                    {{-- jenis pekerjaan berlaku untuk laporan biasa dan mitra; kelompok memisahkan keduanya --}}
                    <select name="pekerjaan" class="form-select w-auto flex-grow-1" onchange="this.form.submit()" aria-label="Jenis pekerjaan">
                        <option value="">Semua Jenis Pekerjaan</option>
                        @foreach (\App\Models\LaporanKerja::JENIS_PEKERJAAN as $nilai => $label)
                            <option value="{{ $nilai }}" @selected($pekerjaan === $nilai)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <select name="kelompok" class="form-select w-auto flex-grow-1" onchange="this.form.submit()" aria-label="Laporan biasa atau mitra">
                        <option value="">Biasa &amp; Mitra</option>
                        <option value="biasa" @selected($kelompok === 'biasa')>Hanya Biasa</option>
                        <option value="mitra" @selected($kelompok === 'mitra')>Hanya Mitra</option>
                    </select>
                    <select name="mitra" class="form-select w-auto flex-grow-1" onchange="this.form.submit()" aria-label="Mitra">
                        <option value="">Pilih Mitra</option>
                        @foreach (collect($customers)->filter(fn ($c) => pelangganDipilih($c, request('mitra'))) as $cust)
                            <option value="{{ $cust['id'] }}" {{ request('mitra') == $cust['id'] ? 'selected' : '' }}>{{ $cust['nama'] }}</option>
                        @endforeach
                        @if (\App\Models\LaporanKerja::adaKolomMitraLuar())
                            <option value="luar" @selected(request('mitra') === 'luar')>Mitra tidak terdaftar</option>
                        @endif
                    </select>
                    @if ($kantorPilihan->isNotEmpty())
                        <select name="kantor" class="form-select w-auto flex-grow-1" onchange="this.form.submit()" aria-label="Kantor keberangkatan">
                            <option value="">Semua Kantor</option>
                            @foreach ($kantorPilihan as $k)
                                <option value="{{ $k->id }}" @selected($kantorDipilih?->id === $k->id)>{{ $k->nama }}</option>
                            @endforeach
                        </select>
                    @endif
                    @if ($terkunci)
                        <button type="submit" name="kunci" value="0" class="btn btn-primary" title="Filter terkunci. Klik untuk membuka kunci"><i class="bx bx-lock-alt me-1"></i>Terkunci</button>
                    @elseif ($adaFilter)
                        <button type="submit" name="kunci" value="1" class="btn btn-outline-primary" title="Tetap pakai filter ini setiap halaman ini dibuka"><i class="bx bx-lock-open-alt me-1"></i>Kunci</button>
                    @endif
                </div>
            </form>
        </div>
        @if (request()->filled('dari') || request()->filled('sampai') || request()->filled('jenis') || request()->filled('teknisi'))
            <div class="alert alert-primary alert-tetap mx-4 mb-0 py-2 d-flex flex-wrap align-items-center gap-2" data-filter-dashboard>
                <i class="bx bx-filter-alt"></i>
                <span>
                    Filter dari dashboard:
                    @if (request()->filled('dari') || request()->filled('sampai'))
                        tanggal <strong>{{ request('dari', '…') }}</strong> s/d <strong>{{ request('sampai', '…') }}</strong>
                    @endif
                    @if (request()->filled('jenis')) · jenis <strong>{{ ucfirst(request('jenis')) }}</strong>@endif
                    @if (request()->filled('teknisi')) · teknisi <strong>{{ \App\Models\User::whereKey(request('teknisi'))->value('name') ?? ('#' . request('teknisi')) }}</strong>@endif
                </span>
                <a href="{{ route('laporan-admin.index', request()->except(['dari', 'sampai', 'jenis', 'teknisi', 'page'])) }}" class="btn btn-sm btn-outline-primary ms-auto">Hapus filter</a>
            </div>
        @endif
        <div class="table-responsive">
            <table class="table">
                <caption class="ms-4">
                    Data Laporan
                </caption>
                <thead>
                    <tr align="center">
                        <th width="5%">No</th>
                        <th>Teknisi</th>
                        <th>Tanggal</th>
                        <th>Jenis</th>
                        <th>Kegiatan</th>
                        <th>status</th>
                        <th>Jam Kerja</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody class="table-border-bottom-0">
                    @foreach($laporan as $data)
                        <tr class="
                         {{ $data->jam_selesai < $data->jam_mulai ? 'table-danger' : '' }}
                         {{ $data->jenis_kegiatan === 'mitra' ? 'table-primary' : '' }}
                         ">
                            <td align="center"><i class="fab fa-angular fa-lg text-danger"></i> <strong>{{ $loop->iteration }}</strong></td>
                            <td align="center">{{ $data->user['name'] ?? '-' }}</td>
                            @if ($data->lewatHari() > 0)
                                <td>{{ $data->tanggal_kegiatan }} <br> {{ $data->waktuSelesai()->format('Y-m-d') }}</td>
                            @else
                                <td>{{ $data->tanggal_kegiatan }}</td>
                            @endif

                            <td>
                                {{ $data->jenis_kegiatan }}
                                {{ $data->mitra['nama'] ?? '' }}
                                @if ($data->isMitraLuar())
                                    {{ $data->mitraLuar->nama ?? '' }} <span class="badge bg-label-warning">tidak terdaftar</span>
                                @endif
                                @if ($data->jenis_kegiatan === 'mitra')
                                    <br><span class="badge bg-label-{{ \App\Models\LaporanKerja::warnaJenisMitra($data->jenis_pekerjaan_mitra) }}">{{ \App\Models\LaporanKerja::labelJenisMitra($data->jenis_pekerjaan_mitra) }}</span>
                                @endif
                            </td>
                            <td>
                                {!! nl2br(e($data->keterangan_kegiatan)) !!}
                                @include('layouts.partials.wo_laporan', ['wo' => $data->workOrder, 'ket' => $data->keterangan_kegiatan])
                                @foreach ($data->support as $item)
                                    <p class="mb-0 text-primary">&commat;{{ $item['name'] }}</p>
                                @endforeach
                                @foreach ($data->supportHelper as $helper)
                                    <p class="mb-0 text-primary">&commat;{{ $helper['name'] }} ~ <small>Helper</small></p>
                                @endforeach
                                @if ($data->kendaraan)
                                    @if ($data->kendaraan->jenis === 'Mobil')
                                    <br>
                                    <h4 class="d-inline-block me-1">🚗</h4><small>{{ $data->kendaraan->jenis }} {{ $data->kendaraan->nama }}</small>
                                    @endif
                                    @if ($data->kendaraan->jenis === 'Motor')
                                    <br>
                                    <h4 class="d-inline-block me-1">🛵</h4><small>{{ $data->kendaraan->jenis }} {{ $data->kendaraan->nama }}</small>
                                    @else
                                    <br>
                                    <h4 class="d-inline-block me-1">🚲</h4><small>{{ $data->kendaraan->jenis }} {{ $data->kendaraan->nama }}</small>
                                    @endif
                                @endif
                                @if ($kantorPilihan->isNotEmpty() && $data->kantorOrang->isNotEmpty())
                                    <div class="small text-muted"><i class="bx bx-buildings"></i> {{ $data->kantorOrang->pluck('nama')->unique()->implode(', ') }}</div>
                                @endif
                                @if ($data->diskon != null)
                                    <div class="badge bg-danger rounded-pill ms-auto">{{ $data->diskon }}% Off</div>
                                @endif
                            </td>
                            <td align="center">
                                <span class="badge bg-label-{{ \App\Models\LaporanKerja::warnaStatus($data->status) }} badge-status">{{ $data->status ?? 'null' }}</span>
                            </td>
                            <td>{{ formatTime($data->jam_mulai) }} - {{  formatTime($data->jam_selesai) }}{{ $data->labelLewatHari() }}
                                {{-- jam bersih per orang (sudah dikurangi tunda) --}}
                                @foreach ($data->rekapJam['orang'] ?? [] as $o)
                                    <div class="small text-nowrap lh-sm mt-1" title="{{ $o['jam'] }}{{ $o['tunda'] ? ', dikurangi tunda ' . $o['tunda'] : '' }}"><span class="text-muted">{{ $o['nama'] }}</span> {{ $o['bersih'] }}</div>
                                @endforeach
                            </td>
                            <td align="center">
                                <div class="dropdown d-inline-flex align-items-center gap-1">
                                    {{-- jumlah komentar belum dibaca (diisi public/js/notifikasi.js) --}}
                                    <button type="button" class="btn p-0 text-primary" data-chat-laporan="{{ $data->id }}" title="Komentar / revisi">
                                        <span class="d-flex align-items-center" data-laporan-id="{{ $data->id }}">
                                            <i class="bx bx-comment-detail"></i>
                                            <span class="notif-chat badge rounded-pill bg-danger ms-1" style="display:none"></span>
                                        </span>
                                    </button>
                                    <button type="button" class="btn p-0 dropdown-toggle hide-arrow" data-bs-toggle="dropdown">
                                        <i class="bx bx-dots-vertical-rounded"></i>
                                    </button>
                                    <div class="dropdown-menu">
                                        <button type="button" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#laporanModal" data-id="{{ $data->id }}">
                                            <i class="bx bx-show-alt me-2"></i> Show
                                        </button>
                                        <a class="dropdown-item" href="{{ route('laporan-admin.show', $data->id) }}">
                                            <i class="bx bx-detail me-2"></i> Halaman detail
                                        </a>
                                        <button type="button" class="dropdown-item" data-chat-laporan="{{ $data->id }}">
                                            <i class="bx bx-comment-detail me-2"></i> Komentar / revisi
                                        </button>
                                        @if ($data->status === 'selesai' && (($data->customer_id && ! $data->penagihan_id) || $data->isMitraLuar()) && punyaIzin('tagihan.ubah'))
                                            <a class="dropdown-item" href="{{ route('tagihan-laporan.edit', $data->id) }}">
                                                <i class="bx bx-receipt me-2"></i> Ubah tagihan
                                            </a>
                                        @endif
                                        @if (punyaIzin('laporan.approve'))
                                        <div class="ms-auto">
                                            <form method="POST" action="{{ route('laporan-admin.update', $data->id) ?? '-' }}" enctype="multipart/form-data">
                                                @csrf
                                                @method('PUT')
                                                <button type="submit" name="status" value="cancel" class="dropdown-item" data-bs-toggle="modal">
                                                    <i class="bx bx-x-circle me-2"></i> Reject
                                                </button>
                                            </form>
                                        </div>
                                        @endif
                                    </div>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                    @if ($laporan->isEmpty())
                        <tr>
                            <td colspan="8" class="text-center text-muted py-4">
                                Tidak ada laporan yang cocok{{ request('search') ? ' dengan "' . request('search') . '"' : '' }}{{ $terkunci ? ' di filter yang terkunci' : '' }}.
                                @if ($adaFilter && request('search'))
                                    <br><a href="{{ route('laporan-admin.index', ['search' => request('search'), 'filter' => '', 'kunci' => '0']) }}">{{ $terkunci ? 'Buka kunci dan cari' : 'Cari' }} di semua laporan</a>
                                @endif
                            </td>
                        </tr>
                    @endif
                </tbody>
            </table>
        </div>
    </div>
  </div>
</div>
<div class="mt-4 justify-content-center">
    {{ $laporan->links('pagination::bootstrap-5') }}
</div>

<!-- Modal Laporan -->
<div class="modal fade" id="laporanModal" tabindex="-1" aria-labelledby="laporanModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="laporanModalLabel">Detail Laporan Kerja</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <!-- Data Laporan -->
        <p><strong>Teknisi:</strong> <span id="laporanUser"></span></p>
        <p><strong>Tanggal:</strong> <span id="laporanTanggal"></span></p>
        <p><strong>Jenis Kegiatan:</strong> <span id="laporanJenis"></span></p>
        <p><strong>Keterangan Kegiatan:</strong> <span id="laporanKeterangan"></span></p>
        <p><strong>Jam Mulai:</strong> <span id="laporanJamMulai"></span></p>
        <p><strong>Jam Selesai:</strong> <span id="laporanJamSelesai"></span></p>
        <div class="mb-3" id="laporanRekapJam"></div>
        <div class="mb-3 d-none" id="laporanTunda"></div>
        <div class="mb-3 d-none" id="laporanKantor"></div>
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

        <div class="col-md-6 mt-1">
            <div class="card h-100 mb-0" id="titleTagihan" style="display: none;">
                <h6 class="card-header">Jumlah Biaya Kerja</h6>
                <div class="card-body">
                    <table class="table table-bordered table-sm">
                        <thead>
                            <tr align="center">
                                <th width="5%">No</th>
                                <th>Jenis Biaya</th>
                                <th>Total</th>
                            </tr>
                        </thead>
                        <tbody id="laporanTagihan" class="table-border-bottom-0">
                            {{-- isi tagihan --}}
                        </tbody>
                    </table>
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
{{-- Redirect to Chat Whastapp --}}
@if (session('whatsappLink'))
    <script>
        window.open('{{ session('whatsappLink') }}', '_blank');
    </script>
@endif

@section('js')
@include('teknisi.partials.rekap_jam_js')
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
            fetch(`/laporan-admin/${laporanId}`, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
                .then(response => response.json())
                .then(data => {
                    // isi data laporan
                    let tanggalKegiatan = new Date(data.laporan.tanggal_kegiatan);
                    let jamMulai = data.laporan.jam_mulai;
                    let jamSelesai = data.laporan.jam_selesai;

                    // Konversi waktu ke format jam:menit
                    let jamMulaiDate = new Date(`1970-01-01T${jamMulai}`);
                    let jamSelesaiDate = new Date(`1970-01-01T${jamSelesai}`);

                    // Tentukan tanggal awal dan tanggal akhir
                    let tanggalAwal = new Date(tanggalKegiatan);
                    let tanggalAkhir = new Date(tanggalKegiatan);

                    // Jika jam selesai lebih kecil dari jam mulai, tambahkan satu hari ke tanggal akhir
                    if (jamSelesaiDate < jamMulaiDate) {
                        tanggalAkhir.setDate(tanggalAkhir.getDate() + 1);
                    }

                    // Format tanggal menjadi "DD-MM-YYYY"
                    const formatTanggal = (date) => {
                        let day = date.getDate().toString().padStart(2, '0');
                        let month = (date.getMonth() + 1).toString().padStart(2, '0'); // Month is 0-indexed
                        let year = date.getFullYear();
                        return `${day}-${month}-${year}`;
                    };

                    // Buat rentang tanggal
                    let rentangTanggal;
                    if (tanggalAwal.getTime() !== tanggalAkhir.getTime()) {
                        // Jika melewati hari, tambahkan kata "sampai"
                        rentangTanggal = `${formatTanggal(tanggalAwal)} sampai ${formatTanggal(tanggalAkhir)}`;
                    } else {
                        // Jika tidak melewati hari, tampilkan satu tanggal saja
                        rentangTanggal = `${formatTanggal(tanggalAwal)}`;
                    }

                    // Tampilkan data
                    document.getElementById('laporanTanggal').textContent = rentangTanggal;
                    document.getElementById('laporanUser').textContent = data.laporan.user.name;
                    document.getElementById('laporanJenis').textContent = data.laporan.jenis_kegiatan;
                    document.getElementById('laporanKeterangan').innerHTML = data.laporan.keterangan_kegiatan.replace(/\n/g, '<br/>');
                    document.getElementById('laporanJamMulai').textContent = timeFormat(data.laporan.jam_mulai);
                    document.getElementById('laporanJamSelesai').textContent = timeFormat(data.laporan.jam_selesai) + ((data.laporan.tanggal_selesai && String(data.laporan.tanggal_selesai).slice(0, 10) !== String(data.laporan.tanggal_kegiatan).slice(0, 10)) ? ' (selesai ' + String(data.laporan.tanggal_selesai).slice(0, 10) + ')' : '');
                    isiRekapJam(document.getElementById('laporanRekapJam'), data.rekapJam);
                    const tunda = document.getElementById('laporanTunda');
                    const daftarTunda = (data.jeda && data.jeda.daftar) || [];
                    tunda.innerHTML = '<strong>Waktu tunda (tidak dihitung jam kerja):</strong>';
                    daftarTunda.forEach((t) => { const d = document.createElement('div'); d.textContent = t.jam + ' · ' + t.alasan + (t.catatan ? ': ' + t.catatan : '') + (t.nama ? ' (' + t.nama + ')' : '') + ' · ' + t.lama; tunda.appendChild(d); });
                    tunda.classList.toggle('d-none', !daftarTunda.length);
                    const kantor = document.getElementById('laporanKantor');
                    kantor.innerHTML = '<strong>Kantor keberangkatan:</strong>';
                    (data.kantor || []).forEach((t) => { const d = document.createElement('div'); d.textContent = t; kantor.appendChild(d); });
                    kantor.classList.toggle('d-none', !(data.kantor || []).length);
                    document.getElementById('laporanAlamat').textContent = data.laporan.alamat_kegiatan;


                    // Isi daftar barang keluar
                    var barangList = document.getElementById('laporanBarang');
                    var titleBarang = document.getElementById('titleBarang');

                    // Kosongkan list barang
                    barangList.innerHTML = '';

                    if (data.barangKeluarView.length > 0) {
                        // Jika ada data barang kembali, tampilkan judul dan list barang
                        titleBarang.style.display = 'block';

                        if (data.laporan.customer_id !== null || data.laporan.mitra_luar_id) {
                            data.barangKeluarView.forEach(function(barang) {
                                var li = document.createElement('li');
                                li.textContent = `${barang.nama} | x${barang.jumlah} ${barang.satuan} = ${formatRupiahJS(barang.harga_jual)}`;
                                tandaiOleh(li, barang);
                                barangList.appendChild(li);
                            });
                        } else {
                            data.barangKeluarView.forEach(function(barang) {
                                var li = document.createElement('li');
                                li.textContent = `${barang.nama} | x${barang.jumlah} ${barang.satuan}`;
                                tandaiOleh(li, barang);
                                barangList.appendChild(li);
                            });
                        }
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
                            tandaiOleh(li, barang);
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
                        img.src = `/storage/${foto.file_path}`;
                        img.alt = 'Dokumentasi';
                        img.style.cursor = 'pointer';
                        img.onclick = function() {
                            popupImage.src = img.src;  // Set gambar di modal
                            imageModal.show();  // Tampilkan modal
                        };

                        li.appendChild(img);
                        galeriList.appendChild(li);
                    });

                    // Isi daftar barang kembali
                    var tagihanList = document.getElementById('laporanTagihan');
                    var titleTagihan = document.getElementById('titleTagihan');

                    // Kosongkan list barang
                    tagihanList.innerHTML = '';

                    if (data.tagihan.length > 0 && (data.laporan.customer_id !== null || data.laporan.mitra_luar_id)) {
                        // Jika ada data barang kembali, tampilkan judul dan list barang
                        titleTagihan.style.display = 'block';

                        let totalBiaya = 0;
                        let no = 0;
                        data.tagihan.forEach(function(tagihan) {
                            var tr = document.createElement('tr');
                            tagihanList.appendChild(tr);
                            var tdNo = document.createElement('td');
                            tdNo.setAttribute('align', 'center');
                            tdNo.textContent = no+=1;
                            tagihanList.appendChild(tdNo);
                            var tdNama = document.createElement('td');
                            tdNama.textContent = tagihan.nama_biaya;
                            var batas = tagihan.rincian && !tagihan.rincian.manual && (tagihan.rincian.batas_transport || tagihan.rincian.bebas_transport);
                            var perjalanan = tagihan.rincian && !tagihan.rincian.manual && tagihan.rincian.perjalanan;
                            var catatan = [batas && batas.alasan, perjalanan && perjalanan.catatan_diskon].filter(Boolean).join('. ');
                            if (catatan) { // jarak di luar batas KM transport / diskon ganti waktu
                                var alasan = document.createElement('div');
                                alasan.className = 'small text-muted';
                                alasan.textContent = catatan;
                                tdNama.appendChild(alasan);
                            }
                            tagihanList.appendChild(tdNama);
                            var tdBiaya = document.createElement('td');
                            tdBiaya.setAttribute('align', 'right');
                            tdBiaya.textContent = formatRupiahJS(tagihan.total_biaya);
                            tagihanList.appendChild(tdBiaya);
                            totalBiaya += parseInt(tagihan.total_biaya);
                        });
                        var trTotal = document.createElement('tr');
                        tagihanList.appendChild(trTotal);
                        var td = document.createElement('td');
                        td.setAttribute('colspan', '2');
                        td.setAttribute('align', 'right');
                        td.textContent = 'Total Biaya';
                        tagihanList.appendChild(td);
                        var tdTotalBiaya = document.createElement('td');
                        tdTotalBiaya.setAttribute('align', 'right');
                        tdTotalBiaya.textContent = formatRupiahJS(totalBiaya);
                        tagihanList.appendChild(tdTotalBiaya);
                    } else {
                        // Jika tidak ada data barang, sembunyikan judul
                        titleTagihan.style.display = 'none';
                    }
                });
        });
    });
</script>
@endsection