{{-- Modal batalkan tagihan (penagihan). Dipicu tombol [data-batal-tagihan] dengan data-action dan data-nama. --}}
<div class="modal fade" id="modalBatalTagihan" tabindex="-1" aria-labelledby="judulBatalTagihan" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" class="modal-content" data-satu-kali>
            @csrf
            @method('DELETE')
            <div class="modal-header">
                <h5 class="modal-title" id="judulBatalTagihan">Batalkan tagihan <span data-isi-nama></span>?</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted mb-2">Laporan dan barangnya kembali ke daftar belum ditagihkan dan bisa ditagih ulang. Tagihan yang masih punya pembayaran tidak bisa dibatalkan.</p>
                <label class="form-label" for="alasan_batal_tagihan">Alasan</label>
                <input type="text" class="form-control" id="alasan_batal_tagihan" name="alasan_batal" maxlength="255" placeholder="Mis. salah periode" required>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Kembali</button>
                <button type="submit" class="btn btn-danger"><i class="bx bx-x me-1"></i> Batalkan tagihan</button>
            </div>
        </form>
    </div>
</div>
<script>
    document.addEventListener('click', function (e) {
        var t = e.target.closest('[data-batal-tagihan]');
        if (!t) return;
        var m = document.getElementById('modalBatalTagihan'), f = m.querySelector('form');
        f.setAttribute('action', t.dataset.action);
        f.querySelector('[name="alasan_batal"]').value = '';
        m.querySelector('[data-isi-nama]').textContent = t.dataset.nama || '';
        bootstrap.Modal.getOrCreateInstance(m).show();
    });
</script>
