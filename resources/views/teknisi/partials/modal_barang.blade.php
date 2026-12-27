{{--
    Popup barang keluar & barang kembali (HTML + gaya + skrip). Dipakai form laporan PIC, form Gabung, dan "Jam & barang saya".
    Harus berada di dalam <form>. Tombol pembuka: data-bs-target="#barangModal" / "#barangKembaliModal";
    jumlah barang ditulis ke #total-barang / #total-barang-kembali.
    Variabel: $barangs, $barangsKembali; opsional $laporan, $barangKeluarView, $barangKembaliView, $barangsSecond
    (saklar api.kondisi_barang), $tanpaKembali (kegiatan mitra).
    Nama field & id elemen dipakai skrip di bawah: jangan diubah.
--}}
@php
    $pemilikBarang = isset($laporan) && $laporan ? (string) $laporan->user_id : (string) session('user_id');
    $modalBarang = [
        [
            'modal' => 'barangModal', 'judul' => 'Barang Keluar', 'select' => 'barang_id', 'pilihan' => $barangs ?? [],
            'tambah' => 'btn-tambah-barang', 'simpan' => 'btn-simpan-barang', 'tabel' => 'daftar-barang',
            'isi' => $barangKeluarView ?? [], 'input' => 'jumlah-barang-input', 'kurang' => 'btn-kurang-barang',
            'plus' => 'btn-tambah-barang', 'hapus' => 'btn-hapus-barang',
            'nama' => ['ids' => 'barang_ids[]', 'jumlah' => 'jumlah[]', 'oleh' => 'barang_oleh[]', 'kondisi' => 'barang_kondisi[]'],
            // barang keluar second dipilih dari daftar Gudang (optgroup), bukan select kondisi
            'kondisi' => [], 'second' => $barangsSecond ?? [],
        ],
        [
            'modal' => 'barangKembaliModal', 'judul' => 'Barang Kembali', 'select' => 'barang_kembali_id', 'pilihan' => $barangsKembali ?? [],
            'tambah' => 'btn-tambah-barang-kembali', 'simpan' => 'btn-simpan-barang-kembali', 'tabel' => 'daftar-barang-kembali',
            'isi' => $barangKembaliView ?? [], 'input' => 'jumlah-barang-input-kembali', 'kurang' => 'btn-kurang-barang-kembali',
            'plus' => 'btn-tambah-barang-kembali', 'hapus' => 'btn-hapus-barang-kembali',
            'nama' => ['ids' => 'barang_kembali_ids[]', 'jumlah' => 'jumlah_kembali[]', 'oleh' => 'barang_kembali_oleh[]', 'kondisi' => 'barang_kembali_kondisi[]'],
            'kondisi' => \App\Services\KehadiranLaporan::KONDISI_KEMBALI, 'second' => [],
        ],
    ];
    if (! empty($tanpaKembali)) {
        unset($modalBarang[1]);
    }
    $pakaiKondisi = (bool) config('api.kondisi_barang'); // saklar Gudang v1.8; mati = modal seperti dulu
@endphp

<style>
    /* jumlah barang: tombol -/+ cukup besar untuk jari */
    .lk-qty { flex-wrap: nowrap; width: auto; }
    .lk-qty .form-control { max-width: 64px; text-align: center; padding-left: .25rem; padding-right: .25rem; }
    .lk-qty .btn { min-width: 44px; }
    /* tombol pemilih (barang / tag) */
    .lk-pilih { display: flex; align-items: center; justify-content: space-between; gap: .5rem; text-align: left; }
    @media (max-width: 575.98px) {
        .lk-pilih { width: 100%; }
        .row > [class^="col"] > .lk-pilih { padding-left: .75rem; padding-right: .75rem; white-space: nowrap; }
        .lk-penuh { flex: 1 0 100%; } /* pilihan barang satu baris penuh, kondisi + tombol di bawahnya */
        .lk-sebaris { flex: 1 1 0; }
        .lk-daftar thead { display: none; }
        .lk-daftar tr { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; padding: .5rem 0; border-bottom: 1px solid var(--app-border, #e4e6e8); }
        .lk-daftar td { display: block; border: 0 !important; padding: 0 !important; }
        .lk-daftar td:first-child { flex: 1 0 100%; font-weight: 500; }
        .lk-daftar td:last-child { margin-left: auto; }
    }
</style>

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
                <div class="d-flex flex-wrap flex-sm-nowrap gap-2 align-items-start">
                    <div class="flex-grow-1 min-w-0 {{ $pakaiKondisi && ! empty($m['kondisi']) ? 'lk-penuh' : 'lk-sebaris' }}">
                        <select id="{{ $m['select'] }}" class="form-select">
                            <option value="">Pilih barang</option>
                            @foreach ($m['pilihan'] as $b)
                                <option value="{{ $b['id'] }}">{{ $b['nama_barang'] }}</option>
                            @endforeach
                            @if ($pakaiKondisi && ! empty($m['second']))
                                {{-- nilai "second:ID": JS memecahnya jadi barang_ids[] = ID + kondisi second --}}
                                <optgroup label="Barang second (bekas layak pakai)">
                                    @foreach ($m['second'] as $b)
                                        <option value="second:{{ $b['id'] }}" data-nama="{{ $b['nama_barang'] }}">{{ $b['nama_barang'] }} (second, stok {{ $b['stok_second'] ?? 0 }})</option>
                                    @endforeach
                                </optgroup>
                            @endif
                        </select>
                    </div>
                    @if ($pakaiKondisi && ! empty($m['kondisi']))
                        <select id="{{ $m['select'] }}_kondisi" class="form-select flex-grow-1 flex-sm-grow-0 flex-shrink-0 w-auto" aria-label="Kondisi barang">
                            @foreach ($m['kondisi'] as $nilai => $label)
                                <option value="{{ $nilai }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    @endif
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
                            <tr data-barang-id="{{ $barang['id'] }}" data-kondisi="{{ $barang['kondisi'] ?? 'normal' }}">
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
                                    @if ($pakaiKondisi)
                                        <input type="hidden" name="{{ $m['nama']['kondisi'] }}" value="{{ $barang['kondisi'] ?? 'normal' }}">
                                    @endif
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

<script>
document.addEventListener('DOMContentLoaded', function () {
    const $ = window.jQuery;
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    // ---------- barang keluar & barang kembali (logika sama, beda nama field) ----------
    function daftarBarang(cfg) {
        const tbody = () => $(cfg.tabel + ' tbody');
        function hitung() {
            let total = 0;
            tbody().find('tr').each(function () { total += parseInt($(this).find(cfg.input).val()) || 0; });
            $(cfg.total).text(total);
        }
        $(cfg.tombolTambah).on('click', function () {
            let id = $(cfg.select).val();
            if (!id) { alert(cfg.pesanKosong); return; }
            // kondisi (saklar Gudang v1.8): select kondisi (barang kembali) atau opsi "second:ID" (barang keluar
            // dari daftar barang second Gudang). Saklar mati = tidak ada keduanya = normal seperti dulu.
            const pilihKondisi = $(cfg.select + '_kondisi');
            const opsi = $(cfg.select + ' option:selected');
            let kondisi = pilihKondisi.length ? (pilihKondisi.val() || 'normal') : 'normal';
            if (String(id).indexOf('second:') === 0) { id = String(id).substring(7); kondisi = 'second'; }
            const kirimKondisi = cfg.kondisiAktif;
            const nama = (opsi.data('nama') || opsi.text()) + (kondisi !== 'normal' ? ' (' + kondisi + ')' : '');
            let ada = false;
            tbody().find('tr').each(function () {
                if (String($(this).data('barang-id')) === String(id) && String($(this).data('kondisi') || 'normal') === kondisi) {
                    ada = true;
                    const inp = $(this).find(cfg.input);
                    inp.val((parseInt(inp.val()) || 0) + 1).trigger('input');
                    return false;
                }
            });
            if (!ada) {
                tbody().append(
                    '<tr data-barang-id="' + esc(id) + '" data-kondisi="' + esc(kondisi) + '">' +
                        '<td>' + esc(nama) + '</td>' +
                        '<td><div class="input-group lk-qty">' +
                            '<button type="button" class="btn btn-outline-secondary ' + cfg.kurang + '">−</button>' +
                            '<input type="number" inputmode="numeric" class="form-control ' + cfg.input.substring(1) + '" value="1" min="1">' +
                            '<button type="button" class="btn btn-outline-secondary ' + cfg.tambah + '">+</button>' +
                        '</div>' +
                        '<input type="hidden" name="' + cfg.nama.ids + '" value="' + esc(id) + '">' +
                        '<input type="hidden" name="' + cfg.nama.jumlah + '" value="1">' +
                        '<input type="hidden" name="' + cfg.nama.oleh + '" value="">' +
                        (kirimKondisi ? '<input type="hidden" name="' + cfg.nama.kondisi + '" value="' + esc(kondisi) + '">' : '') + '</td>' +
                        '<td><button type="button" class="btn btn-sm btn-outline-danger ' + cfg.hapus + '"><i class="bx bx-trash"></i><span class="d-none d-sm-inline"> Hapus</span></button></td>' +
                    '</tr>');
            }
            hitung();
        });
        $(document).on('click', '.' + cfg.hapus, function () { $(this).closest('tr').remove(); hitung(); });
        $(document).on('input', cfg.input, function () {
            const v = parseInt($(this).val());
            if (!(v >= 1)) $(this).val(1);
            $(this).closest('tr').find('input[name="' + cfg.nama.jumlah + '"]').val(Math.max(1, v || 1));
            hitung();
        });
        $(document).on('click', '.' + cfg.tambah, function () {
            const inp = $(this).closest('tr').find(cfg.input);
            inp.val((parseInt(inp.val()) || 0) + 1).trigger('input');
        });
        $(document).on('click', '.' + cfg.kurang, function () {
            const tr = $(this).closest('tr');
            const inp = tr.find(cfg.input);
            const v = parseInt(inp.val()) || 1;
            if (v > 1) inp.val(v - 1).trigger('input'); else { tr.remove(); hitung(); }
        });
        $(cfg.tombolSimpan).on('click', function () { $(cfg.modal).modal('hide'); });
        $(cfg.modal).on('shown.bs.modal', function () { $(cfg.select).select2({ dropdownParent: $(cfg.modal), width: '100%' }); });
        hitung();
    }

        daftarBarang({
            modal: '#barangModal', tabel: '#daftar-barang', select: '#barang_id', total: '#total-barang',
            tombolTambah: '#btn-tambah-barang', tombolSimpan: '#btn-simpan-barang', input: '.jumlah-barang-input',
            tambah: 'btn-tambah-barang', kurang: 'btn-kurang-barang', hapus: 'btn-hapus-barang',
            nama: { ids: 'barang_ids[]', jumlah: 'jumlah[]', oleh: 'barang_oleh[]', kondisi: 'barang_kondisi[]' },
            kondisiAktif: @json((bool) config('api.kondisi_barang')),
            pesanKosong: 'Pilih barang terlebih dahulu!',
        });
        daftarBarang({
            modal: '#barangKembaliModal', tabel: '#daftar-barang-kembali', select: '#barang_kembali_id', total: '#total-barang-kembali',
            tombolTambah: '#btn-tambah-barang-kembali', tombolSimpan: '#btn-simpan-barang-kembali', input: '.jumlah-barang-input-kembali',
            tambah: 'btn-tambah-barang-kembali', kurang: 'btn-kurang-barang-kembali', hapus: 'btn-hapus-barang-kembali',
            nama: { ids: 'barang_kembali_ids[]', jumlah: 'jumlah_kembali[]', oleh: 'barang_kembali_oleh[]', kondisi: 'barang_kembali_kondisi[]' },
            kondisiAktif: @json((bool) config('api.kondisi_barang')),
            pesanKosong: 'Pilih barang kembali terlebih dahulu!',
        });
});
</script>
