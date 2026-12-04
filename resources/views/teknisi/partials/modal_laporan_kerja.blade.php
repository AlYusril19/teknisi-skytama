{{--
    Modal barang keluar, barang kembali, tag teknisi, tag helper untuk form laporan (buat & edit).
    Variabel: $barangs, $barangsKembali, $teknisi, $helper; opsional (edit) $laporan, $barangKeluarView,
    $barangKembaliView, $existingTeknisi, $existingHelper.
    Nama field & id elemen dipakai JS form dan partial jam_per_orang / kendaraan_per_orang: jangan diubah.
--}}
@php
    $pemilikBarang = isset($laporan) && $laporan ? (string) $laporan->user_id : (string) session('user_id');
    $modalBarang = [
        [
            'modal' => 'barangModal', 'judul' => 'Barang Keluar', 'select' => 'barang_id', 'pilihan' => $barangs ?? [],
            'tambah' => 'btn-tambah-barang', 'simpan' => 'btn-simpan-barang', 'tabel' => 'daftar-barang',
            'isi' => $barangKeluarView ?? [], 'input' => 'jumlah-barang-input', 'kurang' => 'btn-kurang-barang',
            'plus' => 'btn-tambah-barang', 'hapus' => 'btn-hapus-barang',
            'nama' => ['ids' => 'barang_ids[]', 'jumlah' => 'jumlah[]', 'oleh' => 'barang_oleh[]'],
        ],
        [
            'modal' => 'barangKembaliModal', 'judul' => 'Barang Kembali', 'select' => 'barang_kembali_id', 'pilihan' => $barangsKembali ?? [],
            'tambah' => 'btn-tambah-barang-kembali', 'simpan' => 'btn-simpan-barang-kembali', 'tabel' => 'daftar-barang-kembali',
            'isi' => $barangKembaliView ?? [], 'input' => 'jumlah-barang-input-kembali', 'kurang' => 'btn-kurang-barang-kembali',
            'plus' => 'btn-tambah-barang-kembali', 'hapus' => 'btn-hapus-barang-kembali',
            'nama' => ['ids' => 'barang_kembali_ids[]', 'jumlah' => 'jumlah_kembali[]', 'oleh' => 'barang_kembali_oleh[]'],
        ],
    ];
    $modalOrang = [
        ['modal' => 'teknisiModal', 'judul' => 'Tag Teknisi', 'label' => 'Teknisi', 'select' => 'teknisi_id', 'pilihan' => $teknisi ?? [],
         'tambah' => 'btn-tambah-teknisi', 'simpan' => 'btn-simpan-teknisi', 'tabel' => 'daftar-teknisi', 'data' => 'teknisi-id',
         'isi' => $existingTeknisi ?? [], 'hapus' => 'btn-hapus-teknisi', 'nama' => 'teknisi_ids[]'],
        ['modal' => 'helperModal', 'judul' => 'Tag Helper', 'label' => 'Helper', 'select' => 'helper_id', 'pilihan' => $helper ?? [],
         'tambah' => 'btn-tambah-helper', 'simpan' => 'btn-simpan-helper', 'tabel' => 'daftar-helper', 'data' => 'helper-id',
         'isi' => $existingHelper ?? [], 'hapus' => 'btn-hapus-helper', 'nama' => 'helper_ids[]'],
    ];
@endphp

@foreach ($modalBarang as $m)
<div class="modal fade" id="{{ $m['modal'] }}" tabindex="-1" aria-labelledby="{{ $m['modal'] }}Label" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable modal-fullscreen-sm-down">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="{{ $m['modal'] }}Label">{{ $m['judul'] }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <label class="form-label" for="{{ $m['select'] }}">Pilih barang</label>
                <div class="d-flex gap-2 align-items-start">
                    <div class="flex-grow-1 min-w-0">
                        <select id="{{ $m['select'] }}" class="form-select">
                            <option value="">Pilih barang</option>
                            @foreach ($m['pilihan'] as $b)
                                <option value="{{ $b['id'] }}">{{ $b['nama_barang'] }}</option>
                            @endforeach
                        </select>
                    </div>
                    <button type="button" id="{{ $m['tambah'] }}" class="btn btn-primary flex-shrink-0" title="Tambah"><i class="bx bx-plus"></i><span class="d-none d-sm-inline"> Tambah</span></button>
                </div>
                <table class="table table-sm align-middle mt-3 mb-0 lk-daftar" id="{{ $m['tabel'] }}">
                    <thead>
                        <tr>
                            <th>Nama Barang</th>
                            <th>Jumlah</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($m['isi'] as $barang)
                            <tr data-barang-id="{{ $barang['id'] }}">
                                <td>{{ $barang['nama'] }}@if (! empty($barang['oleh']) && (string) $barang['oleh'] !== $pemilikBarang)<br><small class="text-muted">oleh {{ \App\Services\KehadiranLaporan::nama($barang['oleh']) }}</small>@endif</td>
                                <td>
                                    <div class="input-group lk-qty">
                                        <button type="button" class="btn btn-outline-secondary {{ $m['kurang'] }}">−</button>
                                        <input type="number" inputmode="numeric" class="form-control {{ $m['input'] }}" value="{{ $barang['jumlah'] ?? 1 }}" min="1">
                                        <button type="button" class="btn btn-outline-secondary {{ $m['plus'] }}">+</button>
                                    </div>
                                    <input type="hidden" name="{{ $m['nama']['ids'] }}" value="{{ $barang['id'] }}">
                                    <input type="hidden" name="{{ $m['nama']['jumlah'] }}" value="{{ $barang['jumlah'] ?? 1 }}">
                                    <input type="hidden" name="{{ $m['nama']['oleh'] }}" value="{{ $barang['oleh'] ?? '' }}">
                                </td>
                                <td><button type="button" class="btn btn-sm btn-outline-danger {{ $m['hapus'] }}"><i class="bx bx-trash"></i><span class="d-none d-sm-inline"> Hapus</span></button></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-primary" id="{{ $m['simpan'] }}">Selesai</button>
            </div>
        </div>
    </div>
</div>
@endforeach

@foreach ($modalOrang as $m)
<div class="modal fade" id="{{ $m['modal'] }}" tabindex="-1" aria-labelledby="{{ $m['modal'] }}Label" aria-hidden="true">
    <div class="modal-dialog modal-dialog-scrollable modal-fullscreen-sm-down">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="{{ $m['modal'] }}Label">{{ $m['judul'] }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <label for="{{ $m['select'] }}" class="form-label">Pilih {{ strtolower($m['label']) }}</label>
                <div class="d-flex gap-2">
                    <select id="{{ $m['select'] }}" class="form-select">
                        <option value="" selected>Pilih {{ $m['label'] }}</option>
                        @foreach ($m['pilihan'] as $staff)
                            <option value="{{ $staff['id'] }}">{{ $staff['name'] }}</option>
                        @endforeach
                    </select>
                    <button type="button" id="{{ $m['tambah'] }}" class="btn btn-primary flex-shrink-0" title="Tambah"><i class="bx bx-plus"></i><span class="d-none d-sm-inline"> Tambah</span></button>
                </div>
                <table class="table table-sm align-middle mt-3 mb-0" id="{{ $m['tabel'] }}">
                    <thead>
                        <tr>
                            <th>Nama {{ $m['label'] }}</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($m['isi'] as $item)
                            <tr data-{{ $m['data'] }}="{{ $item['id'] }}">
                                <td>{{ $item['name'] }}</td>
                                <td class="text-end">
                                    <input type="hidden" name="{{ $m['nama'] }}" value="{{ $item['id'] }}">
                                    <button type="button" class="btn btn-sm btn-outline-danger {{ $m['hapus'] }}"><i class="bx bx-trash"></i><span class="d-none d-sm-inline"> Hapus</span></button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="modal-footer">
                <button type="button" id="{{ $m['simpan'] }}" class="btn btn-primary">Selesai</button>
            </div>
        </div>
    </div>
</div>
@endforeach
