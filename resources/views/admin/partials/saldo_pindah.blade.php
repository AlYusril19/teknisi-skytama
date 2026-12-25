{{-- Modal "Pindahkan ke saldo". Pemicu: [data-pindah-saldo] data-action, data-jumlah. --}}
@if (\App\Services\SaldoMitraLayanan::aktif())
<div class="modal fade" id="modalPindahSaldo" tabindex="-1" aria-labelledby="judulPindahSaldo" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" class="modal-content" data-satu-kali>
            @csrf
            <div class="modal-header">
                <h5 class="modal-title" id="judulPindahSaldo">Pindahkan ke saldo mitra</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted">Untuk uang yang salah ditransfer. Pembayaran di tagihan ini berkurang, jadi statusnya bisa kembali diangsur atau belum dibayar.</p>
                <div class="mb-3">
                    <label class="form-label" for="pindah_jumlah">Nominal</label>
                    <div class="input-group"><span class="input-group-text">Rp</span><input type="number" class="form-control" id="pindah_jumlah" name="jumlah" min="1" required></div>
                </div>
                <label class="form-label" for="pindah_alasan">Alasan</label>
                <input type="text" class="form-control" id="pindah_alasan" name="alasan" maxlength="255" required>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-primary">Pindahkan</button>
            </div>
        </form>
    </div>
</div>
<script>
    document.addEventListener('click', function (e) {
        var t = e.target.closest('[data-pindah-saldo]');
        if (!t) return;
        var m = document.getElementById('modalPindahSaldo'), n = m.querySelector('[name="jumlah"]');
        m.querySelector('form').setAttribute('action', t.dataset.action);
        n.max = n.value = t.dataset.jumlah;
        m.querySelector('[name="alasan"]').value = '';
        bootstrap.Modal.getOrCreateInstance(m).show();
    });
</script>
@endif
