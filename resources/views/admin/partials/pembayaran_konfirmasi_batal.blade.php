{{--
    Modal konfirmasi & pembatalan pembayaran (admin). Dipicu tombol:
    - [data-konfirmasi-bayar] data-action, data-nominal, data-metode & data-bank (yang kosong harus dipilih admin), data-nomor_referensi / bank_pengirim / rekening_pengirim / waktu_transfer (isi awal dari mitra);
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
                <div class="mb-3" data-lengkapi="metode">
                    <label class="form-label" for="konfirmasi_metode">Cara bayar</label>
                    <select class="form-select" id="konfirmasi_metode" name="metode">
                        <option value="">Pilih cara bayar</option>
                        @foreach (\App\Models\Pembayaran::METODE as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach
                    </select>
                </div>
                <div class="mb-3" data-lengkapi="bank">
                    <label class="form-label" for="konfirmasi_bank">Uang masuk ke rekening</label>
                    <select class="form-select" id="konfirmasi_bank" name="bank_id">
                        <option value="">Pilih rekening</option>
                        @foreach (\App\Models\RekeningBank::aktif()->urut()->get() as $rek)<option value="{{ $rek->id }}">{{ $rek->label() }}</option>@endforeach
                    </select>
                </div>
                <div class="mb-3" data-lengkapi="kas">
                    <label class="form-label" for="konfirmasi_kas">Uang tunai masuk ke kas</label>
                    <select class="form-select" id="konfirmasi_kas" name="kas_id">
                        <option value="">Pilih kas</option>
                        @foreach (\App\Models\KasTunai::aktif()->urut()->get() as $kas)<option value="{{ $kas->id }}">{{ $kas->nama }}</option>@endforeach

                    </select>
                </div>
                @if (\App\Services\SaldoMitraLayanan::aktif())
                    <div class="mb-3">
                        <label class="form-label" for="konfirmasi_diterima">Uang yang diterima</label>
                        <div class="input-group"><span class="input-group-text">Rp</span><input type="number" class="form-control" id="konfirmasi_diterima" name="jumlah_diterima" min="1" required></div>
                        <div class="form-text">Ubah bila mitra mengirim lebih dari yang ditulisnya. Sisa tagihan dipenuhi dulu, kelebihannya masuk saldo atau ditransfer kembali.</div>
                    </div>
                    @include('admin.partials.pilih_kelebihan', ['nominal' => 'konfirmasi_diterima', 'batas' => 0])
                @endif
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
        // tampilkan hanya yang belum diisi mitra: cara bayar, rekening tujuan (transfer), kas (tunai)
        var konfirmasi = document.getElementById('modalKonfirmasiBayar'), kiriman = {};
        function aturLengkapi() {
            var metode = kiriman.metode || konfirmasi.querySelector('[name="metode"]').value;
            var perlu = { metode: !kiriman.metode, bank: metode === 'transfer' && !kiriman.bank, kas: metode === 'tunai' };
            konfirmasi.querySelectorAll('[data-lengkapi]').forEach(function (el) {
                var ya = perlu[el.dataset.lengkapi], pilih = el.querySelector('select');
                el.classList.toggle('d-none', !ya);
                pilih.required = ya;
                pilih.disabled = !ya;
            });
        }
        konfirmasi.querySelector('[name="metode"]').addEventListener('change', aturLengkapi);
        var kolom = ['nomor_referensi', 'bank_pengirim', 'rekening_pengirim', 'waktu_transfer'];
        document.addEventListener('click', function (e) {
            var t = e.target.closest('[data-konfirmasi-bayar]');
            if (t) {
                var m = document.getElementById('modalKonfirmasiBayar');
                var f = m.querySelector('form');
                f.setAttribute('action', t.dataset.action); // bukan f.action: tertutup input bernama "action"
                m.querySelector('[data-isi-nominal]').textContent = t.dataset.nominal || '';
                kiriman = { metode: t.dataset.metode, bank: t.dataset.bank };
                ['metode', 'bank_id', 'kas_id'].forEach(function (k) { f.querySelector('[name="' + k + '"]').value = ''; });
                aturLengkapi();
                var diterima = f.querySelector('[name="jumlah_diterima"]');
                if (diterima) {
                    var kotak = f.querySelector('[data-kelebihan]');
                    diterima.value = diterima.min = t.dataset.jumlah;
                    kotak.dataset.batas = t.dataset.maks;
                    kotak.dispatchEvent(new Event('atur'));
                }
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
@include('admin.partials.saldo_pindah')
