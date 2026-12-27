@extends('layouts.app_sneat_blank')

@section('content')

@php
    $jenisMitra = \App\Models\LaporanKerja::JENIS_MITRA;
    $namaBulan = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    $jamRekap = fn ($detik) => $detik > 0 ? floor($detik / 3600) . 'j ' . str_pad(floor(($detik % 3600) / 60), 2, '0', STR_PAD_LEFT) . 'm' : '-';
    $ada = $rekap['total']['total'] ?? 0;
@endphp

<div class="row">
    <div class="col-md-12">
        {{-- Monitoring mandiri: pekerjaan selesai per bulan x jenis pekerjaan --}}
        <div class="card mb-4" id="monitoring-jenis">
            <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div>
                    <h5 class="mb-0">Monitoring Pekerjaan {{ $rekap['tahun'] }}</h5>
                    <small class="text-muted">Pekerjaan selesai (sudah diverifikasi) per jenis. Klik angka untuk melihat daftarnya.</small>
                </div>
                <form method="GET" action="{{ route('laporan-mitra.index') }}" class="d-flex gap-2">
                    <select name="tahun" class="form-select form-select-sm" onchange="this.form.submit()" aria-label="Tahun">
                        @foreach (collect(range(now()->year, now()->year - 4))->push($rekap['tahun'])->unique()->sortDesc() as $t)
                            <option value="{{ $t }}" @selected($rekap['tahun'] == $t)>{{ $t }}</option>
                        @endforeach
                    </select>
                </form>
            </div>
            <div class="card-body pb-2">
                <div class="d-flex flex-wrap gap-2 mb-3">
                    @foreach ($jenisMitra as $kode => $label)
                        <a href="{{ route('laporan-mitra.index', ['jenis' => $kode, 'tahun' => $rekap['tahun']]) }}" class="badge bg-label-{{ \App\Models\LaporanKerja::warnaJenisMitra($kode) }} fs-6 text-decoration-none">
                            {{ $label }}: {{ $rekap['total']['jumlah'][$kode] ?? 0 }}
                        </a>
                    @endforeach
                    @if (($rekap['total']['jumlah']['kosong'] ?? 0) > 0)
                        <a href="{{ route('laporan-mitra.index', ['jenis' => 'kosong', 'tahun' => $rekap['tahun']]) }}" class="badge bg-label-secondary fs-6 text-decoration-none" title="Laporan sebelum ada pilihan jenis pekerjaan">
                            Belum ditentukan: {{ $rekap['total']['jumlah']['kosong'] }}
                        </a>
                    @endif
                    <span class="badge bg-primary fs-6">Total: {{ $ada }} · {{ $jamRekap($rekap['total']['detik'] ?? 0) }}</span>
                </div>
                @if ($ada > 0)
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered text-center align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th class="text-start">Bulan</th>
                                    @foreach ($jenisMitra as $label)
                                        <th>{{ $label }}</th>
                                    @endforeach
                                    @if (($rekap['total']['jumlah']['kosong'] ?? 0) > 0)
                                        <th>Belum ditentukan</th>
                                    @endif
                                    <th>Total</th>
                                    <th>Jam kerja</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($rekap['baris'] as $b => $r)
                                    @continue($r['total'] === 0)
                                    @php $kodeBulan = $rekap['tahun'] . '-' . str_pad($b, 2, '0', STR_PAD_LEFT); @endphp
                                    <tr>
                                        <td class="text-start"><a href="{{ route('laporan-mitra.index', ['bulan' => $kodeBulan]) }}">{{ $namaBulan[$b] }}</a></td>
                                        @foreach ($jenisMitra as $kode => $label)
                                            <td>
                                                @if ($r['jumlah'][$kode] > 0)
                                                    <a href="{{ route('laporan-mitra.index', ['bulan' => $kodeBulan, 'jenis' => $kode]) }}">{{ $r['jumlah'][$kode] }}</a>
                                                @else
                                                    <span class="text-muted">0</span>
                                                @endif
                                            </td>
                                        @endforeach
                                        @if (($rekap['total']['jumlah']['kosong'] ?? 0) > 0)
                                            <td>{{ $r['jumlah']['kosong'] ?: '' }}</td>
                                        @endif
                                        <td class="fw-semibold">{{ $r['total'] }}</td>
                                        <td class="text-nowrap">{{ $jamRekap($r['detik']) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <p class="text-muted mb-0">Belum ada pekerjaan selesai di tahun {{ $rekap['tahun'] }}.</p>
                @endif
            </div>
        </div>

        <div class="card">
            <div class="card-header card-header-toolbar">
                <div>
                    {{-- @if (request('transaksi'))
                        <button onclick="window.history.back();" class="btn btn-secondary me-2">Back</button>
                    @else
                        <h5 class="mb-0">Daftar Laporan Kerja</h5>
                    @endif --}}
                    <button onclick="window.history.back();" class="btn btn-secondary"><i class="bx bx-arrow-back me-1"></i> Kembali</button>
                </div>
                <form action="{{ route('laporan-mitra.index') }}" method="GET" class="d-flex flex-wrap gap-2">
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
                    <select name="jenis" class="form-select w-auto flex-grow-1" onchange="this.form.submit()" aria-label="Jenis pekerjaan">
                        <option value="">Semua Jenis</option>
                        @foreach ($jenisMitra as $kode => $label)
                            <option value="{{ $kode }}" @selected($jenisDipilih === $kode)>{{ $label }}</option>
                        @endforeach
                        <option value="kosong" @selected($jenisDipilih === 'kosong')>Belum ditentukan</option>
                    </select>
                    <input type="month" name="bulan" class="form-control w-auto flex-grow-1" value="{{ $bulanDipilih }}" onchange="this.form.submit()" aria-label="Bulan">
                    @if ($jenisDipilih || $bulanDipilih)
                        <a href="{{ route('laporan-mitra.index', request('transaksi') ? ['transaksi' => request('transaksi')] : []) }}" class="btn btn-outline-secondary" title="Hapus filter"><i class="bx bx-x"></i></a>
                    @endif
                </form>
            </div>
            <div class="table-responsive">
                <table class="table table-stack align-middle">
                    <thead>
                        <tr align="center">
                            <th width="5%">No</th>
                            <th>Teknisi</th>
                            <th>Tanggal</th>
                            <th>Jenis</th>
                            <th>Kegiatan</th>
                            <th>Jam Kerja</th>
                            <th>Tagihan</th>
                            <th>Aksi</th>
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
                                <td class="text-center" data-label="Jenis">
                                    <span class="badge bg-label-{{ \App\Models\LaporanKerja::warnaJenisMitra($data->jenis_pekerjaan_mitra) }}">{{ \App\Models\LaporanKerja::labelJenisMitra($data->jenis_pekerjaan_mitra) }}</span>
                                </td>
                                <td class="ts-full">
                                    {{ $data->keterangan_kegiatan }}
                                    @foreach ($data->support as $item)
                                        <p class="mb-0 text-primary">&commat;{{ $item['name'] }}</p>
                                    @endforeach
                                    @foreach ($data->supportHelper as $helper)
                                        <p class="mb-0 text-primary">&commat;{{ $helper['name'] }} ~ <small>Helper</small></p>
                                    @endforeach
                                    @if ($data->diskon != null)
                                        <div class="badge bg-danger rounded-pill ms-auto">{{ $data->diskon }}% Off</div>
                                    @endif
                                </td>
                                
                                <td class="text-center text-nowrap" data-label="Jam Kerja">{{ formatTime($data->jam_mulai) }} - {{ formatTime($data->jam_selesai) }}{{ $data->labelLewatHari() }}</td>
                                <td class="text-center" data-label="Tagihan">
                                    @if ($data->penagihan)
                                        @php $warnaTagih = ['lunas' => 'success', 'angsur' => 'info', 'baru' => 'warning'][$data->penagihan->status] ?? 'secondary'; @endphp
                                        <a href="{{ route('penagihan-mitra.show', $data->penagihan->id) }}" class="badge bg-label-{{ $warnaTagih }} text-capitalize">{{ $data->penagihan->status }}</a>
                                    @else
                                        <span class="badge bg-label-secondary">Belum ditagih</span>
                                    @endif
                                </td>
                                <td class="text-center ts-aksi">
                                    <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#laporanModal" data-id="{{ $data->id }}">
                                        <i class="bx bx-show-alt me-1"></i> Detail
                                    </button>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="text-center text-muted py-4 ts-full">Tidak ada laporan.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        <div class="mt-4">{{ $laporan->withQueryString()->links('pagination::bootstrap-5') }}</div>
    </div>
    </div>

    <!-- Modal -->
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
            <p><strong>Jenis Pekerjaan:</strong> <span id="laporanJenis"></span></p>
            <p><strong>Keterangan Kegiatan:</strong> <span id="laporanKeterangan"></span></p>
            <p><strong>Jam Mulai:</strong> <span id="laporanJamMulai"></span></p>
            <p><strong>Jam Selesai:</strong> <span id="laporanJamSelesai"></span></p>
            <div class="mb-3 d-none" id="laporanTunda"></div>
            <p><strong>Alamat:</strong> <span id="laporanAlamat"></span></p>

            <!-- Daftar Barang -->
            <div class="col-md-6">
                <div class="card h-100 mb-0" id="titleBarang" style="display: none;">
                    <h6 class="card-header mb-0">Daftar Barang</h6>
                    <div class="card-body">
                        <ul id="laporanBarang"></ul>
                    </div>
                </div>
            </div>

            <div class="col-md-6 mt-1">
                <div class="card h-100 mb-0" id="titleTagihan" style="display: none;">
                    <h6 class="card-header">Jumlah Biaya Kerja & Barang</h6>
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
            <a href="{{ route('aduan-mitra.index') }}" id="laporanAduan" class="btn btn-outline-danger me-auto" title="Laporkan kejanggalan pekerjaan ini"><i class="bx bx-error me-1"></i> Ajukan aduan</a>
            <button type="button" class="btn btn-outline-primary" id="laporanKomentar" data-chat-laporan=""><i class="bx bx-comment-detail me-1"></i> Komentar</button>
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
{{-- layout blank tidak memuat modul komentar; dimuat di sini agar tombol Komentar berfungsi --}}
@include('layouts.partials.chat_laporan')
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
            fetch(@json(url('/laporan-mitra')) + '/' + laporanId, { headers: { 'Accept': 'application/json' } })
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

                    // Isi data laporan
                    document.getElementById('laporanUser').textContent = data.laporan.user.name;
                    document.getElementById('laporanTanggal').textContent = rentangTanggal;
                    document.getElementById('laporanJenis').textContent = data.laporan.jenis_pekerjaan_label || data.laporan.jenis_kegiatan;
                    document.getElementById('laporanKeterangan').textContent = data.laporan.keterangan_kegiatan;
                    document.getElementById('laporanJamMulai').textContent = timeFormat(data.laporan.jam_mulai);
                    document.getElementById('laporanJamSelesai').textContent = timeFormat(data.laporan.jam_selesai) + ((data.laporan.tanggal_selesai && String(data.laporan.tanggal_selesai).slice(0, 10) !== String(data.laporan.tanggal_kegiatan).slice(0, 10)) ? ' (selesai ' + String(data.laporan.tanggal_selesai).slice(0, 10) + ')' : '');
                    const tunda = document.getElementById('laporanTunda');
                    const daftarTunda = (data.jeda && data.jeda.daftar) || [];
                    tunda.innerHTML = '<strong>Waktu tunda (tidak dihitung jam kerja):</strong>';
                    daftarTunda.forEach((t) => { const d = document.createElement('div'); d.textContent = t.jam + ' · ' + t.alasan + (t.catatan ? ': ' + t.catatan : '') + (t.nama ? ' (' + t.nama + ')' : '') + ' · ' + t.lama; tunda.appendChild(d); });
                    if (data.jeda && data.jeda.bersih) { const d = document.createElement('div'); d.className = 'fw-semibold'; d.textContent = 'Jam kerja bersih: ' + data.jeda.bersih; tunda.appendChild(d); }
                    tunda.classList.toggle('d-none', !daftarTunda.length);
                    document.getElementById('laporanAlamat').textContent = data.laporan.alamat_kegiatan;
                    document.getElementById('laporanAduan').href = @json(route('aduan-mitra.index')) + '?laporan=' + encodeURIComponent(data.laporan.id);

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
                            li.textContent = `${barang.nama} | x${barang.jumlah} ${barang.satuan ?? ''} = ${formatRupiahJS(barang.harga_jual)}`;
                            barangList.appendChild(li);
                        });
                    } else {
                        // Jika tidak ada data barang, sembunyikan judul
                        titleBarang.style.display = 'none';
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

                    // Isi daftar barang kembali
                    var tagihanList = document.getElementById('laporanTagihan');
                    var titleTagihan = document.getElementById('titleTagihan');

                    // Kosongkan list barang
                    tagihanList.innerHTML = '';

                    if (data.tagihan.length > 0 || data.barangKeluarView.length > 0) {
                        // Tampilkan judul tagihan jika ada data barang kembali atau barang keluar
                        titleTagihan.style.display = 'block';

                        let totalBiaya = 0;
                        let no = 0;
                        
                        // Iterasi data tagihan
                        data.tagihan.forEach(function(tagihan) {
                            var tr = document.createElement('tr');
                            tagihanList.appendChild(tr);
                            var tdNo = document.createElement('td');
                            tdNo.setAttribute('align', 'center');
                            tdNo.textContent = no += 1;
                            tagihanList.appendChild(tdNo);
                            var tdNama = document.createElement('td');
                            tdNama.textContent = tagihan.nama_biaya;
                            tagihanList.appendChild(tdNama);
                            var tdBiaya = document.createElement('td');
                            tdBiaya.setAttribute('align', 'right');
                            tdBiaya.textContent = formatRupiahJS(tagihan.total_biaya);
                            tagihanList.appendChild(tdBiaya);
                            totalBiaya += parseInt(tagihan.total_biaya);
                        });

                        // Tambahkan total keseluruhan biaya
                        var trTotal = document.createElement('tr');
                        tagihanList.appendChild(trTotal);
                        var tdTotalLabel = document.createElement('td');
                        tdTotalLabel.setAttribute('colspan', '2');
                        tdTotalLabel.setAttribute('align', 'right');
                        tdTotalLabel.textContent = 'Total Biaya';
                        tagihanList.appendChild(tdTotalLabel);
                        var tdTotalBiaya = document.createElement('td');
                        tdTotalBiaya.setAttribute('align', 'right');
                        tdTotalBiaya.textContent = formatRupiahJS(totalBiaya);
                        tagihanList.appendChild(tdTotalBiaya);
                    } else {
                        // Jika tidak ada data, sembunyikan judul tagihan
                        titleTagihan.style.display = 'none';
                    }
                });
        });
    });
</script>
@endsection