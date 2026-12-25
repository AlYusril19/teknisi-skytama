{{-- Modal edit pembayaran (hanya saat saklar persetujuan aktif). Dipicu [data-edit-bayar] = JSON nilai sekarang, data-action. --}}
@if (\App\Services\PersetujuanPembayaran::aktif())
@php $langsungEdit = \App\Services\PersetujuanPembayaran::superadmin(); @endphp
<div class="modal fade" id="modalEditBayar" tabindex="-1" aria-labelledby="judulEditBayar" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <form method="POST" class="modal-content" data-satu-kali>
            @csrf
            <div class="modal-header">
                <h5 class="modal-title" id="judulEditBayar">Edit pembayaran</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted">{{ $langsungEdit ? 'Perubahan langsung berlaku dan status tagihan dihitung ulang.' : 'Perubahan dikirim ke superadmin. Data lama tetap berlaku sampai disetujui.' }}</p>
                <div class="row g-2 mb-3">
                    <div class="col-sm-6">
                        <label class="form-label" for="edit_jumlah">Nominal</label>
                        <div class="input-group"><span class="input-group-text">Rp</span>
                            <input type="number" class="form-control" id="edit_jumlah" name="jumlah_dibayar" min="1" step="1" required></div>
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label" for="edit_tanggal">Tanggal bayar</label>
                        <input type="date" class="form-control" id="edit_tanggal" name="tanggal_bayar" required>
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label" for="edit_metode">Cara bayar</label>
                        <select class="form-select" id="edit_metode" name="metode">
                            <option value="">Tidak dicatat</option>
                            @foreach (\App\Models\Pembayaran::METODE as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach
                        </select>
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label" for="edit_referensi">No. referensi</label>
                        <input type="text" class="form-control" id="edit_referensi" name="nomor_referensi" maxlength="64">
                    </div>
                </div>
                <div class="mb-3" data-khusus-tunai>
                    <label class="form-label" for="edit_kas">Kas penerima</label>
                    <select class="form-select" id="edit_kas" name="kas_id">
                        <option value="">Tidak dicatat</option>
                        @foreach (\App\Models\KasTunai::urut()->get() as $kas)<option value="{{ $kas->id }}">{{ $kas->nama }}{{ $kas->aktif ? '' : ' (nonaktif)' }}</option>@endforeach
                    </select>
                </div>
                <div class="row g-2 mb-3" data-khusus-transfer>
                    <div class="col-12">
                        <label class="form-label" for="edit_bank">Rekening tujuan</label>
                        <select class="form-select" id="edit_bank" name="bank_id">
                            <option value="">Tidak dicatat</option>
                            @foreach (\App\Models\RekeningBank::urut()->get() as $rek)<option value="{{ $rek->id }}">{{ $rek->label() }}{{ $rek->aktif ? '' : ' (nonaktif)' }}</option>@endforeach
                        </select>
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label" for="edit_nama_pengirim">Nama pengirim</label>
                        <input type="text" class="form-control" id="edit_nama_pengirim" name="nama_pengirim" maxlength="100">
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label" for="edit_waktu">Jam transfer</label>
                        <input type="datetime-local" class="form-control" id="edit_waktu" name="waktu_transfer">
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label" for="edit_bank_pengirim">Bank / e-wallet pengirim</label>
                        <input type="text" class="form-control" id="edit_bank_pengirim" name="bank_pengirim" maxlength="60">
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label" for="edit_rekening">Rekening pengirim</label>
                        <input type="text" class="form-control" id="edit_rekening" name="rekening_pengirim" maxlength="40">
                    </div>
                </div>
                <label class="form-label" for="edit_alasan">Alasan perubahan</label>
                <input type="text" class="form-control" id="edit_alasan" name="alasan" maxlength="255" placeholder="Mis. salah ketik nominal" required>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Kembali</button>
                <button type="submit" class="btn btn-primary">{{ $langsungEdit ? 'Simpan perubahan' : 'Ajukan perubahan' }}</button>
            </div>
        </form>
    </div>
</div>
<script>
    (function () {
        var m = document.getElementById('modalEditBayar'), f = m.querySelector('form'), metode = f.querySelector('[name="metode"]');
        function aturTransfer() { m.querySelector('[data-khusus-transfer]').classList.toggle('d-none', metode.value === 'tunai');
            m.querySelector('[data-khusus-tunai]').classList.toggle('d-none', metode.value !== 'tunai'); }
        metode.addEventListener('change', aturTransfer);
        document.addEventListener('click', function (e) {
            var t = e.target.closest('[data-edit-bayar]');
            if (!t) return;
            var nilai = JSON.parse(t.dataset.editBayar);
            f.setAttribute('action', t.dataset.action);
            Object.keys(nilai).forEach(function (k) {
                var v = nilai[k] === null ? '' : String(nilai[k]);
                f.querySelector('[name="' + k + '"]').value = k === 'waktu_transfer' ? v.replace(' ', 'T') : v;
            });
            f.querySelector('[name="alasan"]').value = '';
            aturTransfer();
            bootstrap.Modal.getOrCreateInstance(m).show();
        });
    })();
</script>
@endif
