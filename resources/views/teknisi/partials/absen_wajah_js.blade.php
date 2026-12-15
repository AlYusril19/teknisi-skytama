{{-- Pembantu pengenalan wajah di browser (face-api, di-host sendiri). Tahap A2 docs/RANCANGAN-ABSENSI.md
     Panggung kamera ala aplikasi pendaftaran wajah: bingkai oval, petunjuk besar di atas video, cincin progres,
     umpan balik posisi (dekatkan / jauhkan / ke tengah / terlalu gelap), cek gerak (kedip atau toleh). --}}
<style>
    .aw-wadah { position: relative; width: 100%; max-width: 420px; aspect-ratio: 3 / 4; margin: 0 auto; background: #111; border-radius: .75rem; overflow: hidden; }
    .aw-wadah > video, .aw-wadah > img { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; }
    .aw-wadah > video { transform: scaleX(-1); }
    .aw-lapis { position: absolute; inset: 0; width: 100%; height: 100%; pointer-events: none; }
    .aw-teks { position: absolute; left: 50%; top: 4%; transform: translateX(-50%); width: 92%; text-align: center; color: #fff; font-weight: 600;
        font-size: 1.05rem; line-height: 1.3; padding: .45rem .75rem; border-radius: .6rem; background: rgba(0,0,0,.55); text-shadow: 0 1px 2px rgba(0,0,0,.6); }
    .aw-teks.aw-ok { background: rgba(25,135,84,.85); }
    .aw-teks.aw-warn { background: rgba(220,120,0,.85); }
    .aw-sub { position: absolute; left: 50%; bottom: 3%; transform: translateX(-50%); width: 92%; text-align: center; color: #fff; font-size: .85rem;
        padding: .3rem .6rem; border-radius: .5rem; background: rgba(0,0,0,.45); }
    .aw-sub:empty { display: none; }
    .aw-cincin { transition: stroke-dashoffset .35s ease; }
</style>
<script src="{{ asset('vendor/face-api/face-api.js') }}"></script>
<script>
window.AbsenWajah = (function () {
    const MODEL = @json(asset('vendor/face-api/model'));
    // oval dalam koordinat panggung 300 x 400
    const OVAL = { cx: 150, cy: 190, rx: 100, ry: 132 };
    let siap = null;

    function muat() {
        if (! siap) {
            siap = (async () => {
                if (typeof faceapi === 'undefined') { throw new Error('library wajah tidak termuat'); }
                // ukuran tensor sebagai uniform = jauh lebih sedikit shader yang disusun (uji: muat pertama 23 dtk -> 6 dtk, berikutnya 3,3 -> 1,3 dtk)
                try { faceapi.tf.env().set('WEBGL_USE_SHAPES_UNIFORMS', true); } catch (e) { /* versi lain: abaikan */ }
                await faceapi.tf.ready();
                await Promise.all([
                    faceapi.nets.tinyFaceDetector.loadFromUri(MODEL),
                    faceapi.nets.faceLandmark68Net.loadFromUri(MODEL),
                    faceapi.nets.faceRecognitionNet.loadFromUri(MODEL),
                ]);
                // pemanasan: inferensi pertama di WebGL lambat (menyusun shader); lakukan sekarang, bukan saat wajah di depan kamera
                try {
                    const k = Object.assign(document.createElement('canvas'), { width: 160, height: 160 });
                    const g = k.getContext('2d'); g.fillStyle = '#888'; g.fillRect(0, 0, 160, 160);
                    await faceapi.detectSingleFace(k, opsiCepat());
                    await faceapi.nets.faceLandmark68Net.detectLandmarks(k);
                    await faceapi.nets.faceRecognitionNet.computeFaceDescriptor(k);
                } catch (e) { /* pemanasan boleh gagal */ }
            })();
        }
        return siap;
    }
    // pelacakan cukup gambar kecil (cepat); frame yang diambil ciri wajahnya memakai gambar lebih besar
    const opsiCepat = () => new faceapi.TinyFaceDetectorOptions({ inputSize: 160, scoreThreshold: 0.4 });
    const opsiCiri = () => new faceapi.TinyFaceDetectorOptions({ inputSize: 224, scoreThreshold: 0.4 });
    const opsiTeliti = () => new faceapi.TinyFaceDetectorOptions({ inputSize: 320, scoreThreshold: 0.4 });

    /** Lapisan oval + petunjuk di atas video. wadah = elemen .aw-wadah yang berisi <video>. */
    function panggung(wadah) {
        const ns = 'http://www.w3.org/2000/svg';
        const id = 'awMask' + Math.random().toString(36).slice(2, 8);
        const svg = document.createElementNS(ns, 'svg');
        svg.setAttribute('viewBox', '0 0 300 400');
        svg.setAttribute('preserveAspectRatio', 'none');
        svg.setAttribute('class', 'aw-lapis');
        svg.innerHTML = '<defs><mask id="' + id + '"><rect width="300" height="400" fill="#fff"/>'
            + '<ellipse cx="' + OVAL.cx + '" cy="' + OVAL.cy + '" rx="' + OVAL.rx + '" ry="' + OVAL.ry + '" fill="#000"/></mask></defs>'
            + '<rect width="300" height="400" fill="rgba(0,0,0,.5)" mask="url(#' + id + ')"/>'
            + '<ellipse class="aw-garis" cx="' + OVAL.cx + '" cy="' + OVAL.cy + '" rx="' + OVAL.rx + '" ry="' + OVAL.ry + '" fill="none" stroke="#fff" stroke-width="3" stroke-dasharray="6 6"/>'
            + '<ellipse class="aw-cincin" cx="' + OVAL.cx + '" cy="' + OVAL.cy + '" rx="' + (OVAL.rx + 7) + '" ry="' + (OVAL.ry + 7) + '" fill="none" stroke="#20c997" stroke-width="6" stroke-linecap="round" pathLength="100" stroke-dasharray="100" stroke-dashoffset="100" transform="rotate(-90 ' + OVAL.cx + ' ' + OVAL.cy + ')"/>';
        const teks = document.createElement('div');
        teks.className = 'aw-teks';
        const sub = document.createElement('div');
        sub.className = 'aw-sub';
        wadah.append(svg, teks, sub);
        const garis = svg.querySelector('.aw-garis');
        const cincin = svg.querySelector('.aw-cincin');
        return {
            teks(t, jenis) { teks.innerHTML = t; teks.className = 'aw-teks' + (jenis ? ' aw-' + jenis : ''); },
            sub(t) { sub.innerHTML = t || ''; },
            oval(jenis) {
                garis.setAttribute('stroke', jenis === 'ok' ? '#20c997' : (jenis === 'warn' ? '#ffb020' : '#fff'));
                garis.setAttribute('stroke-dasharray', jenis === 'ok' ? '0' : '6 6');
            },
            progres(p) { cincin.setAttribute('stroke-dashoffset', String(100 - Math.max(0, Math.min(1, p)) * 100)); },
            tampil(b) { [svg, teks, sub].forEach(e => { e.style.display = b ? '' : 'none'; }); },
        };
    }

    const jarak = (a, b) => Math.hypot(a.x - b.x, a.y - b.y);
    const tengah = t => ({ x: t.reduce((s, p) => s + p.x, 0) / t.length, y: t.reduce((s, p) => s + p.y, 0) / t.length });
    const ear = m => (jarak(m[1], m[5]) + jarak(m[2], m[4])) / (2 * jarak(m[0], m[3]));

    /** Ukuran wajah di layar: posisi terhadap oval, mata (EAR), arah toleh (yaw, negatif = ke kiri layar). */
    function ukur(r, video, wadah, longgar) {
        const vw = video.videoWidth, vh = video.videoHeight, cw = wadah.clientWidth, ch = wadah.clientHeight;
        const s = Math.max(cw / vw, ch / vh), ox = (vw * s - cw) / 2, oy = (vh * s - ch) / 2;
        const b = r.detection.box;
        const cx = cw - ((b.x + b.width / 2) * s - ox); // video dicerminkan
        const cy = (b.y + b.height / 2) * s - oy;
        const lebar = b.width * s / cw; // relatif lebar panggung
        const L = r.landmarks.getLeftEye(), R = r.landmarks.getRightEye();
        const kiri = tengah(L), kanan = tengah(R), hidung = r.landmarks.positions[30];
        const yaw = -((hidung.x - (kiri.x + kanan.x) / 2) / (jarak(kiri, kanan) || 1));
        const dx = cx / cw - OVAL.cx / 300, dy = cy / ch - OVAL.cy / 400;
        let letak = 'ok';
        // longgar: saat menoleh, kotak wajah ikut bergeser; jangan langsung dianggap keluar oval
        const geser = longgar ? 0.26 : 0.16;
        if (lebar < (longgar ? 0.26 : 0.3)) { letak = 'kecil'; } else if (lebar > 0.8) { letak = 'besar'; } else if (Math.abs(dx) > geser || Math.abs(dy) > geser) { letak = 'geser'; }
        return { ear: (ear(L) + ear(R)) / 2, yaw, letak };
    }

    let kanvasTerang = null, terangTerakhir = 0, gelapTerakhir = false;
    function gelap(video) {
        const t = Date.now();
        if (t - terangTerakhir < 1000) { return gelapTerakhir; }
        terangTerakhir = t;
        kanvasTerang = kanvasTerang || Object.assign(document.createElement('canvas'), { width: 32, height: 32 });
        const g = kanvasTerang.getContext('2d', { willReadFrequently: true });
        g.drawImage(video, 0, 0, 32, 32);
        const d = g.getImageData(0, 0, 32, 32).data;
        let jml = 0;
        for (let i = 0; i < d.length; i += 4) { jml += 0.299 * d[i] + 0.587 * d[i + 1] + 0.114 * d[i + 2]; }
        gelapTerakhir = jml / (d.length / 4) < 55;
        return gelapTerakhir;
    }

    const PESAN_LETAK = { kecil: 'Dekatkan wajah ke kamera', besar: 'Jauhkan sedikit', geser: 'Posisikan wajah di tengah oval' };

    /**
     * Pantau video terus. Posisi salah = petunjuk otomatis. Posisi pas = onFrame(ukuran, deteksi); kembalikan true untuk berhenti.
     * Hasil: objek berisi selesai (Promise) dan berhenti().
     */
    function pantau(video, wadah, pg, onFrame, perluCiri, longgar) {
        let jalan = true;
        const selesai = new Promise(resolve => {
            async function langkah() {
                if (! jalan) { resolve(false); return; }
                try {
                    const ciriKah = perluCiri && perluCiri();
                    const r = video.readyState < 2 ? null : (ciriKah
                        ? await faceapi.detectSingleFace(video, opsiCiri()).withFaceLandmarks().withFaceDescriptor()
                        : await faceapi.detectSingleFace(video, opsiCepat()).withFaceLandmarks());
                    if (! jalan) { resolve(false); return; }
                    if (! r) {
                        pg.oval(); pg.teks(gelap(video) ? 'Terlalu gelap, cari tempat lebih terang' : 'Posisikan wajah di dalam oval', 'warn');
                    } else {
                        const m = ukur(r, video, wadah, longgar && longgar());
                        if (m.letak !== 'ok') {
                            pg.oval('warn'); pg.teks(PESAN_LETAK[m.letak], 'warn');
                        } else if (gelap(video)) {
                            pg.oval('warn'); pg.teks('Terlalu gelap, cari tempat lebih terang', 'warn');
                        } else {
                            pg.oval('ok');
                            if (await onFrame(m, r)) { jalan = false; resolve(true); return; }
                        }
                    }
                } catch (e) {
                    pg.teks('Pendeteksi wajah bermasalah, mencoba lagi…', 'warn');
                }
                requestAnimationFrame(langkah);
            }
            langkah();
        });
        return { selesai, berhenti: () => { jalan = false; } };
    }

    /** Pendeteksi kedip: panggil dengan EAR tiap frame, hasil true saat satu kedip selesai. */
    function detektorKedip() {
        const riwayat = [];
        let tertutup = false;
        return function (e) {
            const dasar = riwayat.length ? [...riwayat].sort((a, b) => a - b)[Math.floor(riwayat.length / 2)] : e;
            if (riwayat.length >= 4 && ! tertutup && e < dasar * 0.8) { tertutup = true; return false; }
            if (tertutup) {
                if (e > dasar * 0.9) { tertutup = false; return true; }
                return false;
            }
            riwayat.push(e);
            if (riwayat.length > 20) { riwayat.shift(); }
            return false;
        };
    }

    const bulatkan = d => Array.from(d, v => Math.round(v * 100000) / 100000);

    /** Ciri wajah (128 angka, dibulatkan) dari video; null bila wajah tidak terlihat. */
    async function ciri(video) {
        // ukuran besar dulu (lebih teliti); bila wajah miring/gelap tidak terbaca, coba ukuran lebih kecil
        for (const opsi of [opsiTeliti, opsiCiri, opsiCepat]) {
            const r = await faceapi.detectSingleFace(video, opsi()).withFaceLandmarks().withFaceDescriptor();
            if (r) { return Array.from(r.descriptor, v => Math.round(v * 100000) / 100000); }
        }
        return null;
    }

    /** Foto JPEG dari video, sisi terpanjang maks `sisi`, dicerminkan seperti yang terlihat di layar. */
    function foto(video, sisi) {
        const k = document.createElement('canvas');
        const w = video.videoWidth || 640, h = video.videoHeight || 480, s = Math.min(1, sisi / Math.max(w, h));
        k.width = Math.round(w * s); k.height = Math.round(h * s);
        const g = k.getContext('2d');
        g.translate(k.width, 0); g.scale(-1, 1);
        g.drawImage(video, 0, 0, k.width, k.height);
        return new Promise(r => k.toBlob(r, 'image/jpeg', 0.85));
    }

    function getar(ms) { try { if (navigator.vibrate) { navigator.vibrate(ms || 40); } } catch (e) { /* abaikan */ } }

    return { muat, panggung, pantau, detektorKedip, ciri, foto, getar, bulatkan };
})();
</script>
