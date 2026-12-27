{{--
    Modal detail laporan kerja (portal teknisi), dipakai daftar "Laporan saya" & "Riwayat laporan selesai".
    Dibuka oleh tombol [data-bs-target="#laporanModal"][data-id]; isi diambil dari GET /laporan/{id} (JSON, sama seperti dulu).
    $komentar = true: tombol Komentar di footer (modal chat global, layouts/partials/chat_laporan).
--}}
@php $komentar = $komentar ?? false; @endphp
<div class="modal fade" id="laporanModal" tabindex="-1" aria-labelledby="laporanModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-scrollable modal-fullscreen-sm-down">
    <div class="modal-content">
      <div class="modal-header">
        <div>
          <h5 class="modal-title mb-1" id="laporanModalLabel">Detail laporan</h5>
          <span class="badge d-none" data-dl="status"></span>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body">
        <div class="text-center text-muted py-5" data-dl-muat><span class="spinner-border spinner-border-sm me-2"></span> Memuat laporan…</div>
        <div class="alert alert-danger d-none" data-dl-gagal></div>

        <div class="d-none" data-dl-isi>
          <div class="row g-3 mb-3">
            @foreach ([['user', 'Teknisi', 'bx-user'], ['tanggal', 'Tanggal', 'bx-calendar'], ['jam', 'Jam kerja', 'bx-time-five'], ['jenis', 'Kegiatan', 'bx-briefcase']] as [$kunci, $label, $ikon])
              <div class="col-6 col-md-3">
                <div class="d-flex gap-2 align-items-start">
                  <span class="avatar avatar-sm flex-shrink-0"><span class="avatar-initial rounded bg-label-primary"><i class="bx {{ $ikon }}"></i></span></span>
                  <div class="min-w-0">
                    <small class="text-muted d-block">{{ $label }}</small>
                    <span class="fw-semibold text-break" data-dl="{{ $kunci }}">-</span>
                  </div>
                </div>
              </div>
            @endforeach
          </div>

          <div class="mb-3">
            <small class="text-muted d-block mb-1"><i class="bx bx-map me-1"></i>Alamat</small>
            <div data-dl="alamat">-</div>
          </div>
          <div class="mb-3">
            <small class="text-muted d-block mb-1"><i class="bx bx-detail me-1"></i>Keterangan</small>
            <div class="border rounded p-3 bg-lighter" style="white-space: pre-line" data-dl="keterangan">-</div>
          </div>
          <div class="mb-3" data-dl="rekap"></div>
          <div class="mb-3 d-none" data-dl-blok="tunda">
            <small class="text-muted d-block mb-1"><i class="bx bx-pause-circle me-1"></i>Waktu tunda / break (tidak dihitung jam kerja)</small>
            <div data-dl="tunda"></div>
          </div>
          <div class="mb-3 d-none" data-dl-blok="tim">
            <small class="text-muted d-block mb-1"><i class="bx bx-group me-1"></i>Tim support</small>
            <div class="d-flex flex-wrap gap-1" data-dl="tim"></div>
          </div>

          <div class="row g-3 mb-3">
            <div class="col-md-6 d-none" data-dl-blok="barang">
              <div class="card shadow-none border h-100">
                <h6 class="card-header py-2 mb-0"><i class="bx bx-cart me-1 text-primary"></i>Barang keluar</h6>
                <ul class="list-group list-group-flush" data-dl="barang"></ul>
              </div>
            </div>
            <div class="col-md-6 d-none" data-dl-blok="kembali">
              <div class="card shadow-none border border-warning h-100">
                <h6 class="card-header py-2 mb-0"><i class="bx bx-undo me-1 text-warning"></i>Barang kembali</h6>
                <ul class="list-group list-group-flush" data-dl="kembali"></ul>
              </div>
            </div>
          </div>

          <div>
            <small class="text-muted d-block mb-2"><i class="bx bx-images me-1"></i>Dokumentasi</small>
            <div class="d-flex flex-wrap gap-2" data-dl="galeri"></div>
          </div>
        </div>
      </div>
      <div class="modal-footer">
        @if ($komentar)
          <button type="button" class="btn btn-outline-primary me-auto" id="laporanKomentar" data-chat-laporan=""><i class="bx bx-comment-detail me-1"></i> Komentar</button>
        @endif
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Tutup</button>
      </div>
    </div>
  </div>
</div>

{{-- foto besar --}}
<div class="modal fade" id="imageModal" tabindex="-1" aria-labelledby="imageModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-lg">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="imageModalLabel">Dokumentasi</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body text-center">
        <img id="popupImage" src="" alt="Dokumentasi" class="img-fluid rounded">
      </div>
    </div>
  </div>
</div>

@include('teknisi.partials.rekap_jam_js')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const modal = document.getElementById('laporanModal');
    if (!modal) return;
    const urlLaporan = @json(url('/laporan'));
    const urlFoto = @json(asset('storage'));
    const warna = { selesai: 'success', pending: 'warning', reject: 'danger', draft: 'secondary' };
    const fotoModal = new bootstrap.Modal(document.getElementById('imageModal'));
    const q = (k) => modal.querySelector('[data-dl="' + k + '"]');
    const blok = (k, tampil) => modal.querySelector('[data-dl-blok="' + k + '"]').classList.toggle('d-none', !tampil);
    const jam = (t) => String(t || '').slice(0, 5);
    const tgl = (t) => String(t || '').slice(0, 10);
    const el = (tag, cls, teks) => { const e = document.createElement(tag); if (cls) e.className = cls; if (teks !== undefined) e.textContent = teks; return e; };
    const muat = modal.querySelector('[data-dl-muat]');
    const gagal = modal.querySelector('[data-dl-gagal]');
    const isi = modal.querySelector('[data-dl-isi]');

    function isiBarang(kunci, daftar) {
        const ul = q(kunci);
        ul.innerHTML = '';
        (daftar || []).forEach((b) => {
            const li = el('li', 'list-group-item d-flex justify-content-between gap-2 py-2');
            const nama = el('span', '', b.nama);
            tandaiOleh(nama, b);
            li.appendChild(nama);
            li.appendChild(el('span', 'text-muted text-nowrap', 'x' + b.jumlah + (b.satuan ? ' ' + b.satuan : '')));
            ul.appendChild(li);
        });
        blok(kunci, (daftar || []).length > 0);
    }

    modal.addEventListener('show.bs.modal', function (event) {
        const tombol = event.relatedTarget;
        if (!tombol || !tombol.getAttribute('data-id')) return; // dibuka ulang dari modal foto: isi tetap
        const id = tombol.getAttribute('data-id');
        const komentar = document.getElementById('laporanKomentar');
        if (komentar) komentar.setAttribute('data-chat-laporan', id);
        muat.classList.remove('d-none');
        isi.classList.add('d-none');
        gagal.classList.add('d-none');
        q('status').classList.add('d-none');

        fetch(urlLaporan + '/' + id, { headers: { 'Accept': 'application/json' } })
            .then((r) => r.json().then((data) => ({ ok: r.ok, data })))
            .then(({ ok, data }) => {
                if (!ok) throw new Error(data.message || 'Laporan tidak bisa dibuka.');
                const l = data.laporan;
                q('user').textContent = (l.user && l.user.name) || '-';
                q('tanggal').textContent = tgl(l.tanggal_kegiatan);
                const selesaiLain = l.tanggal_selesai && tgl(l.tanggal_selesai) !== tgl(l.tanggal_kegiatan);
                q('jam').textContent = jam(l.jam_mulai) + '–' + jam(l.jam_selesai) + (selesaiLain ? ' (selesai ' + tgl(l.tanggal_selesai) + ')' : '');
                q('jenis').textContent = (l.jenis_kegiatan ? l.jenis_kegiatan.charAt(0).toUpperCase() + l.jenis_kegiatan.slice(1) : '-') + (l.mitra ? ' · ' + l.mitra : '');
                q('alamat').textContent = l.alamat_kegiatan || '-';
                q('keterangan').textContent = l.keterangan_kegiatan || '-';
                const status = q('status');
                status.className = 'badge bg-label-' + (warna[l.status] || 'secondary') + ' text-capitalize';
                status.textContent = l.status || '';

                const tunda = q('tunda');
                tunda.innerHTML = '';
                const daftarTunda = (data.jeda && data.jeda.daftar) || [];
                daftarTunda.forEach((t) => tunda.appendChild(el('div', '', t.jam + ' · ' + t.alasan + (t.catatan ? ': ' + t.catatan : '') + ' (' + (t.nama || 'tim') + ') · ' + t.lama)));
                isiRekapJam(q('rekap'), data.rekapJam);
                blok('tunda', daftarTunda.length > 0);

                const tim = q('tim');
                tim.innerHTML = '';
                (data.teknisi || []).forEach((t) => tim.appendChild(el('span', 'badge bg-label-primary', '@' + t.name)));
                blok('tim', (data.teknisi || []).length > 0);

                isiBarang('barang', data.barangKeluarView);
                isiBarang('kembali', data.barangKembaliView);

                const galeri = q('galeri');
                galeri.innerHTML = '';
                (data.galeri || []).forEach((f) => {
                    const img = el('img', 'rounded border');
                    img.src = urlFoto + '/' + f.file_path;
                    img.alt = 'Dokumentasi';
                    img.loading = 'lazy';
                    img.width = 88; img.height = 88;
                    img.style.objectFit = 'cover';
                    img.style.cursor = 'pointer';
                    img.addEventListener('click', () => { document.getElementById('popupImage').src = img.src; fotoModal.show(); });
                    galeri.appendChild(img);
                });
                if (!(data.galeri || []).length) galeri.appendChild(el('span', 'text-muted small', 'Tidak ada foto.'));

                muat.classList.add('d-none');
                status.classList.remove('d-none');
                isi.classList.remove('d-none');
            })
            .catch((e) => {
                muat.classList.add('d-none');
                gagal.textContent = e.message || 'Laporan gagal dimuat. Periksa koneksi lalu coba lagi.';
                gagal.classList.remove('d-none');
            });
    });
});
</script>
