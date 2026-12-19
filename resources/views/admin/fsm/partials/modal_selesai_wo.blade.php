{{-- Admin menandai WO selesai (kendala sudah terselesaikan). Dipakai di daftar & detail WO.
     Tombol pemicu: class "tombol-selesai-wo" dengan data-url, data-nomor, data-sasaran, data-tiket (jumlah tiket aktif tertaut). --}}
<div class="modal fade" id="modalSelesaiWo" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" action="#" class="modal-content" id="formSelesaiWo">
            @csrf
            <div class="modal-header"><h5 class="modal-title">Close <span data-isi="nomor"></span> sebagai selesai?</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button></div>
            <div class="modal-body">
                <p class="mb-2 small text-muted" data-isi="sasaran"></p>
                <label class="form-label" for="catatanSelesaiWo">Catatan penyelesaian <span class="text-danger">*</span></label>
                <textarea class="form-control" id="catatanSelesaiWo" name="catatan" rows="3" maxlength="2000" required placeholder="mis. Sudah normal setelah teknisi ganti konektor; teknisi lupa menekan Selesai"></textarea>
                <ul class="small text-muted mt-2 mb-0 ps-3">
                    <li>Status menjadi <strong>Selesai</strong>, sama seperti teknisi menekan Selesai (KPI, garansi, draf laporan kerja).</li>
                    <li>Tiket aktif yang tertaut ikut selesai<span data-isi="tiket"></span>.</li>
                    <li>Teknisi dikabari untuk melengkapi laporan kerja.</li>
                </ul>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button><button class="btn btn-success">Tandai selesai</button></div>
        </form>
    </div>
</div>
<script>
(function () {
    const modal = document.getElementById('modalSelesaiWo');
    document.querySelectorAll('.tombol-selesai-wo').forEach((b) => b.addEventListener('click', () => {
        document.getElementById('formSelesaiWo').action = b.dataset.url;
        modal.querySelector('[data-isi=nomor]').textContent = b.dataset.nomor || '';
        modal.querySelector('[data-isi=sasaran]').textContent = b.dataset.sasaran || '';
        const n = parseInt(b.dataset.tiket || '0', 10);
        modal.querySelector('[data-isi=tiket]').textContent = n > 0 ? ' (' + n + ' tiket)' : ' (tidak ada)';
        document.getElementById('catatanSelesaiWo').value = '';
        bootstrap.Modal.getOrCreateInstance(modal).show();
    }));
})();
</script>
