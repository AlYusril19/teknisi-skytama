{{--
    Modal konfirmasi & pembatalan pembayaran (admin). Dipicu tombol:
    - [data-konfirmasi-bayar] data-action, data-nominal, data-nomor_referensi / bank_pengirim / rekening_pengirim / waktu_transfer (isi awal dari mitra);
    - [data-batal-bayar] data-action, data-method (PUT = action cancel, DELETE = destroy, POST), data-nominal,
      data-ajukan (diajukan ke superadmin), data-wajib-alasan.
--}}
<div class="modal fade" id="modalKonfirmasiBayar" tabindex="-1" aria-labelledby="judulKonfirmasiBayar" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" class="modal-content" data-satu-kali>
            @csrf
            @method('PUT')
            <input type="hidden" name="action" value="accept">
            <div class="modal-header">
                <h5 class="modal-title" id="judulKonfirmasiBayar">Setujui pembayaran <span data-isi-nominal></span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted">Cocokkan dengan mutasi bank. Lengkapi data transfer bila ada; boleh dikosongkan.</p>
                @include('partials.isian_pengirim', ['awalan' => 'konfirmasi', 'ringkas' => true])
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-success"><i class="bx bx-check me-1"></i> Setujui</button>
            </div>
        </form>
    </div>
</div>

<div class="modal fade" id="modalBatalBayar" tabindex="-1" aria-labelledby="judulBatalBayar" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" class="modal-content" data-satu-kali>
            @csrf
            <input type="hidden" name="_method" value="PUT">
            <input type="hidden" name="action" value="cancel">
            <div class="modal-header">
                <h5 class="modal-title" id="judulBatalBayar">Batalkan pembayaran <span data-isi-nominal></span>?</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted mb-2">Pembayaran tidak dihapus: tetap tersimpan dengan status <strong>Dibatalkan</strong> dan status tagihan dihitung ulang.
                    @unless (\App\Services\PersetujuanPembayaran::aktif()) Untuk koreksi nominal, batalkan lalu catat ulang. @endunless</p>
                <div class="alert alert-warning py-2 small d-none" data-info-ajukan>Tagihan ini sudah lunas. Pembatalan dikirim ke superadmin, dan pembayaran tetap berlaku sampai disetujui.</div>
                <label class="form-label" for="alasan_batal">Alasan</label>
                <input type="text" class="form-control" id="alasan_batal" name="alasan_batal" maxlength="255" placeholder="Opsional, mis. nominal salah / transfer tidak masuk">
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Kembali</button>
                <button type="submit" class="btn btn-danger"><i class="bx bx-x me-1"></i> <span data-teks-batal>Batalkan pembayaran</span></button>
            </div>
        </form>
    </div>
</div>

<script>
    (function () {
        var kolom = ['nomor_referensi', 'bank_pengirim', 'rekening_pengirim', 'waktu_transfer'];
        document.addEventListener('click', function (e) {
            var t = e.target.closest('[data-konfirmasi-bayar]');
            if (t) {
                var m = document.getElementById('modalKonfirmasiBayar');
                var f = m.querySelector('form');
                f.setAttribute('action', t.dataset.action); // bukan f.action: tertutup input bernama "action"
                m.querySelector('[data-isi-nominal]').textContent = t.dataset.nominal || '';
                kolom.forEach(function (k) { f.querySelector('[name="' + k + '"]').value = t.dataset[k] || ''; });
                bootstrap.Modal.getOrCreateInstance(m).show();
                return;
            }
            t = e.target.closest('[data-batal-bayar]');
            if (t) {
                var mb = document.getElementById('modalBatalBayar');
                var fb = mb.querySelector('form');
                var metode = t.dataset.method || 'PUT';
                fb.setAttribute('action', t.dataset.action);
                fb.querySelector('[name="_method"]').value = metode;
                fb.querySelector('[name="_method"]').disabled = metode === 'POST';
                fb.querySelector('[name="action"]').disabled = metode !== 'PUT';
                var alasan = fb.querySelector('[name="alasan_batal"]');
                alasan.value = '';
                alasan.required = !!t.dataset.wajibAlasan;
                alasan.placeholder = (alasan.required ? 'Wajib' : 'Opsional') + ', mis. nominal salah / transfer tidak masuk';
                mb.querySelector('[data-info-ajukan]').classList.toggle('d-none', !t.dataset.ajukan);
                mb.querySelector('[data-teks-batal]').textContent = t.dataset.ajukan ? 'Ajukan pembatalan' : 'Batalkan pembayaran';
                mb.querySelector('[data-isi-nominal]').textContent = t.dataset.nominal || '';
                bootstrap.Modal.getOrCreateInstance(mb).show();
            }
        });
    })();
</script>
