{{--
    Popup "Detail pembayaran" (satu modal per halaman). Tombol pemicu:
    <button type="button" data-detail-bayar='@json($bayar->detailTampil())'>...</button>
    Isi diisi lewat textContent (aman dari HTML).
--}}
<div class="modal fade" id="modalDetailBayar" tabindex="-1" aria-labelledby="judulDetailBayar" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title mb-1" id="judulDetailBayar">Detail pembayaran</h5>
                    <span class="fs-5 fw-bold" data-isi="nominal"></span>
                    <span class="badge ms-1" data-isi="status"></span>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body pt-2">
                <div data-isi="grup"></div>
                <div data-isi="bukti" class="mt-3 d-none">
                    <div class="small text-muted text-uppercase fw-semibold mb-1">Bukti bayar</div>
                    <a href="#" target="_blank" data-foto rel="noopener"><img src="" alt="Bukti bayar" class="img-fluid rounded border" style="max-height: 320px"></a>
                </div>
            </div>
        </div>
    </div>
</div>
<script>
    document.addEventListener('click', function (e) {
        const tombol = e.target.closest('[data-detail-bayar]');
        if (!tombol) return;
        e.preventDefault();
        let d;
        try { d = JSON.parse(tombol.getAttribute('data-detail-bayar')); } catch (err) { return; }
        const modal = document.getElementById('modalDetailBayar');
        const isi = (n) => modal.querySelector('[data-isi="' + n + '"]');

        isi('nominal').textContent = d.nominal || '';
        isi('status').textContent = d.status || '';
        isi('status').className = 'badge ms-1 bg-label-' + (d.warna || 'secondary');

        const wadah = isi('grup');
        wadah.replaceChildren();
        (d.grup || []).forEach(function (g) {
            const judul = document.createElement('div');
            judul.className = 'small text-muted text-uppercase fw-semibold mt-3 mb-1';
            judul.textContent = g.judul;
            const dl = document.createElement('dl');
            dl.className = 'row mb-0 small';
            g.baris.forEach(function (b) {
                const dt = document.createElement('dt');
                dt.className = 'col-5 fw-normal text-muted';
                dt.textContent = b[0];
                const dd = document.createElement('dd');
                dd.className = 'col-7 mb-1 text-break';
                dd.textContent = b[1];
                dl.append(dt, dd);
            });
            wadah.append(judul, dl);
        });

        const bukti = isi('bukti');
        bukti.classList.toggle('d-none', !d.bukti);
        if (d.bukti) {
            bukti.querySelector('a').href = d.bukti;
            bukti.querySelector('img').src = d.bukti;
        }
        bootstrap.Modal.getOrCreateInstance(modal).show();
    });
</script>
