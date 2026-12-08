{{-- Isian rekening bank (dipakai form tambah & modal ubah). $v = nilai, $id = akhiran id unik --}}
<div class="row g-2 mb-3">
    <div class="col-7">
        <label class="form-label" for="nama_bank_{{ $id }}">Nama bank <span class="text-danger">*</span></label>
        <input type="text" class="form-control" id="nama_bank_{{ $id }}" name="nama_bank" maxlength="60" required value="{{ $v['nama_bank'] }}" placeholder="mis. BCA" list="daftar-bank">
    </div>
    <div class="col-5">
        <label class="form-label" for="kode_bank_{{ $id }}">Kode bank</label>
        <input type="text" class="form-control" id="kode_bank_{{ $id }}" name="kode_bank" maxlength="20" value="{{ $v['kode_bank'] }}" placeholder="mis. bca / 014">
    </div>
</div>
<div class="form-text mt-n2 mb-3">Kode bank opsional, untuk mencocokkan dengan API mutasi bank.</div>
<div class="mb-3">
    <label class="form-label" for="nomor_rekening_{{ $id }}">Nomor rekening <span class="text-danger">*</span></label>
    <input type="text" class="form-control font-monospace" id="nomor_rekening_{{ $id }}" name="nomor_rekening" maxlength="40" required inputmode="numeric" value="{{ $v['nomor_rekening'] }}" placeholder="1234567890">
</div>
<div class="mb-3">
    <label class="form-label" for="atas_nama_{{ $id }}">Atas nama <span class="text-danger">*</span></label>
    <input type="text" class="form-control" id="atas_nama_{{ $id }}" name="atas_nama" maxlength="100" required value="{{ $v['atas_nama'] }}" placeholder="Nama pemilik rekening">
</div>
<div class="mb-3">
    <label class="form-label" for="cabang_{{ $id }}">Cabang</label>
    <input type="text" class="form-control" id="cabang_{{ $id }}" name="cabang" maxlength="100" value="{{ $v['cabang'] }}">
</div>
<div class="mb-3">
    <label class="form-label" for="catatan_{{ $id }}">Catatan untuk mitra</label>
    <input type="text" class="form-control" id="catatan_{{ $id }}" name="catatan" maxlength="255" value="{{ $v['catatan'] }}" placeholder="mis. cantumkan nomor invoice di berita transfer">
</div>
<div class="row g-2 mb-3 align-items-end">
    <div class="col-5">
        <label class="form-label" for="urutan_{{ $id }}">Urutan</label>
        <input type="number" class="form-control" id="urutan_{{ $id }}" name="urutan" min="0" max="999" value="{{ $v['urutan'] }}">
    </div>
    <div class="col-7">
        <input type="hidden" name="aktif" value="0">
        <div class="form-check form-switch mb-2">
            <input class="form-check-input" type="checkbox" role="switch" id="aktif_{{ $id }}" name="aktif" value="1" @checked($v['aktif'])>
            <label class="form-check-label" for="aktif_{{ $id }}">Tampilkan ke mitra</label>
        </div>
    </div>
</div>
@once
    <datalist id="daftar-bank">
        @foreach (['BCA', 'BRI', 'BNI', 'Mandiri', 'BSI', 'CIMB Niaga', 'Permata', 'Danamon', 'BTN', 'Bank Jatim', 'SeaBank', 'Bank Jago'] as $b)<option value="{{ $b }}">@endforeach
    </datalist>
@endonce
