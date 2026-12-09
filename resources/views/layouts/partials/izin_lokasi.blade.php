{{--
    Ajakan mengaktifkan lokasi untuk portal teknisi. Web memakai lokasi saat teknisi memulai / menyelesaikan
    work order (cek posisi di lokasi pelanggan). Tidak memblokir halaman: hanya banner + jendela ajakan
    (sekali per sesi browser) sampai izin lokasi diberikan. Tombol "Izinkan lokasi" memicu permintaan izin
    bawaan browser; bila izin sudah ditolak, ditampilkan cara membukanya kembali.
--}}
<div id="izinLokasiBanner" class="alert alert-warning d-none d-flex flex-wrap align-items-center gap-2 mb-3" role="alert" data-izin-lokasi>
    <i class="bx bx-map-pin fs-4"></i>
    <div class="me-auto">
        <strong>Lokasi belum aktif.</strong>
        <span id="izinLokasiTeks">Web ini memerlukan lokasi Anda saat memulai &amp; menyelesaikan pekerjaan.</span>
    </div>
    <button type="button" class="btn btn-sm btn-warning" data-izin-lokasi-minta><i class="bx bx-current-location me-1"></i> Izinkan lokasi</button>
    <button type="button" class="btn btn-sm btn-outline-warning" data-izin-lokasi-cara>Cara mengaktifkan</button>
</div>

<div class="modal fade" id="izinLokasiModal" tabindex="-1" aria-labelledby="izinLokasiJudul" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="izinLokasiJudul"><i class="bx bx-map-pin text-warning me-1"></i> Aktifkan lokasi</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <p class="mb-2" id="izinLokasiPesan">Web ini memerlukan lokasi Anda untuk mencatat posisi saat memulai dan menyelesaikan pekerjaan di lokasi pelanggan.
                    Tekan <strong>Izinkan lokasi</strong>, lalu pilih <strong>Izinkan / Allow</strong> pada jendela browser.</p>
                <div id="izinLokasiCara" class="d-none">
                    <div class="alert alert-danger small mb-2" id="izinLokasiAlasan"></div>
                    <div class="small">
                        <div class="fw-semibold mb-1">Chrome / browser Android</div>
                        <ol class="ps-3 mb-2">
                            <li>Ketuk ikon <i class="bx bx-lock-alt"></i> / <i class="bx bx-slider-alt"></i> di samping alamat web.</li>
                            <li>Pilih <em>Izin</em> (Permissions) → <em>Lokasi</em> → <strong>Izinkan</strong>.</li>
                            <li>Pastikan <strong>Lokasi / GPS</strong> di HP menyala (tarik panel notifikasi atas).</li>
                            <li>Muat ulang halaman ini.</li>
                        </ol>
                        <div class="fw-semibold mb-1">iPhone (Safari)</div>
                        <ol class="ps-3 mb-0">
                            <li>Buka <em>Pengaturan</em> → <em>Privasi &amp; Keamanan</em> → <em>Layanan Lokasi</em>: nyalakan, lalu <em>Situs Web Safari</em> → <strong>Saat Digunakan</strong>.</li>
                            <li>Di Safari ketuk <em>aA</em> → <em>Pengaturan Situs Web</em> → <em>Lokasi</em> → <strong>Izinkan</strong>, lalu muat ulang.</li>
                        </ol>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Nanti</button>
                <button type="button" class="btn btn-primary" data-izin-lokasi-minta><i class="bx bx-current-location me-1"></i> Izinkan lokasi</button>
            </div>
        </div>
    </div>
</div>

<script>
window.addEventListener('load', function () { // setelah Bootstrap (modal) dimuat
    const banner = document.getElementById('izinLokasiBanner');
    const modalEl = document.getElementById('izinLokasiModal');
    if (!banner || !modalEl) return;
    const teks = document.getElementById('izinLokasiTeks');
    const cara = document.getElementById('izinLokasiCara');
    const alasan = document.getElementById('izinLokasiAlasan');
    const KUNCI = 'izinLokasiDitawarkan';
    const modal = () => (window.bootstrap ? bootstrap.Modal.getOrCreateInstance(modalEl) : null);

    const tampil = (pesan, tunjukkanCara) => {
        banner.classList.remove('d-none');
        if (pesan) teks.textContent = pesan;
        if (tunjukkanCara) { alasan.textContent = pesan; cara.classList.remove('d-none'); }
    };
    const sembunyi = () => { banner.classList.add('d-none'); cara.classList.add('d-none'); modal()?.hide(); };
    const tawarkan = () => { // jendela ajakan sekali per sesi browser
        try { if (sessionStorage.getItem(KUNCI)) return; sessionStorage.setItem(KUNCI, '1'); } catch (e) {}
        modal()?.show();
    };

    // lokasi hanya tersedia di HTTPS (atau localhost)
    if (!window.isSecureContext || !navigator.geolocation) {
        tampil(!navigator.geolocation ? 'Browser ini tidak mendukung lokasi. Gunakan Chrome / Safari terbaru.'
            : 'Lokasi hanya bisa dipakai lewat alamat https://. Buka web ini dengan alamat https.', true);
        banner.querySelectorAll('[data-izin-lokasi-minta]').forEach((b) => b.classList.add('d-none'));
        return;
    }

    const minta = () => {
        document.querySelectorAll('[data-izin-lokasi-minta]').forEach((b) => { b.disabled = true; });
        navigator.geolocation.getCurrentPosition(() => {
            sembunyi();
        }, (err) => {
            const pesan = err.code === 1 ? 'Izin lokasi ditolak browser. Buka kembali izinnya lewat pengaturan situs.'
                : err.code === 2 ? 'Lokasi perangkat (GPS) mati atau sinyal tidak ada. Nyalakan Lokasi / GPS di HP lalu coba lagi.'
                : 'Lokasi belum didapat (waktu habis). Pastikan GPS menyala lalu coba lagi.';
            tampil(pesan, true);
            modal()?.show();
        }, { enableHighAccuracy: true, timeout: 15000, maximumAge: 300000 });
        setTimeout(() => document.querySelectorAll('[data-izin-lokasi-minta]').forEach((b) => { b.disabled = false; }), 3000);
    };
    document.querySelectorAll('[data-izin-lokasi-minta]').forEach((b) => b.addEventListener('click', minta));
    banner.querySelector('[data-izin-lokasi-cara]').addEventListener('click', () => { cara.classList.remove('d-none'); if (!alasan.textContent) alasan.textContent = teks.textContent; modal()?.show(); });

    const terapkan = (state) => {
        if (state === 'granted') {
            sembunyi();
            navigator.geolocation.getCurrentPosition(() => {}, (err) => { if (err.code === 2) tampil('Lokasi perangkat (GPS) mati. Nyalakan Lokasi / GPS di HP.', true); }, { timeout: 15000, maximumAge: 300000 });
        } else if (state === 'denied') {
            tampil('Izin lokasi ditolak browser. Buka kembali izinnya lewat pengaturan situs.', true);
            tawarkan();
        } else {
            tampil(null, false);
            tawarkan();
        }
    };

    if (navigator.permissions && navigator.permissions.query) {
        navigator.permissions.query({ name: 'geolocation' }).then((st) => {
            terapkan(st.state);
            st.onchange = () => terapkan(st.state);
        }).catch(() => terapkan('prompt'));
    } else {
        terapkan('prompt'); // browser lama tanpa Permissions API: tawarkan tombol saja
    }
});
</script>
