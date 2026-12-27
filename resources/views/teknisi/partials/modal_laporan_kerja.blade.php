{{--
    Modal barang keluar, barang kembali, tag teknisi, tag helper untuk form laporan (buat & edit).
    Variabel: $barangs, $barangsKembali, $teknisi, $helper; opsional (edit) $laporan, $barangKeluarView,
    $barangKembaliView, $existingTeknisi, $existingHelper, $barangsSecond (saklar api.kondisi_barang).
    Nama field & id elemen dipakai JS form dan partial jam_per_orang / kendaraan_per_orang: jangan diubah.
--}}
@php
    $modalOrang = [
        ['modal' => 'teknisiModal', 'judul' => 'Tag Teknisi', 'label' => 'Teknisi', 'select' => 'teknisi_id', 'pilihan' => $teknisi ?? [],
         'tambah' => 'btn-tambah-teknisi', 'simpan' => 'btn-simpan-teknisi', 'tabel' => 'daftar-teknisi', 'data' => 'teknisi-id',
         'isi' => $existingTeknisi ?? [], 'hapus' => 'btn-hapus-teknisi', 'nama' => 'teknisi_ids[]'],
        ['modal' => 'helperModal', 'judul' => 'Tag Helper', 'label' => 'Helper', 'select' => 'helper_id', 'pilihan' => $helper ?? [],
         'tambah' => 'btn-tambah-helper', 'simpan' => 'btn-simpan-helper', 'tabel' => 'daftar-helper', 'data' => 'helper-id',
         'isi' => $existingHelper ?? [], 'hapus' => 'btn-hapus-helper', 'nama' => 'helper_ids[]'],
    ];
@endphp

@include('teknisi.partials.modal_barang')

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
