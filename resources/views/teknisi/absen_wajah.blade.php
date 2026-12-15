@extends($admin ? 'layouts.app_sneat_admin' : 'layouts.app_sneat')

@section('title', 'Daftarkan Wajah')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-2">
    <h4 class="fw-bold mb-0">Daftarkan Wajah</h4>
    <a href="{{ route($r . '.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bx bx-arrow-back"></i> Absen Saya</a>
</div>

@php $t = $wajah['terdaftar']; @endphp
@if ($wajah['menunggu'])
    <div class="alert alert-info small py-2">Pendaftaran {{ $wajah['menunggu']->created_at->format('d-m-Y H:i') }} sedang menunggu persetujuan {{ $magang ? 'admin magang' : 'admin' }}. Rekam ulang dibuka lagi bila pendaftaran ini ditolak.</div>
@elseif ($t)
    <div class="alert alert-{{ $wajah['kedaluwarsa'] ? 'danger' : ($wajah['segera'] ? 'warning' : 'success') }} small py-2">
        Wajah terdaftar, berlaku sampai {{ $t->berlaku_sampai?->format('d-m-Y') }}{{ $wajah['kedaluwarsa'] ? ' (sudah kedaluwarsa)' : '' }}.
        @if ($wajah['kedaluwarsa'] || $wajah['segera']) Silakan daftar ulang; data lama tetap dipakai sampai pendaftaran baru disetujui. @else Rekam ulang dibuka {{ \App\Services\Absensi::angka('absen_wajah_ingat_hari') }} hari sebelum masa berlaku habis. @endif</div>
@elseif ($wajah['ditolak'])
    <div class="alert alert-danger small py-2">Pendaftaran terakhir ditolak{{ $wajah['ditolak']->catatan_putus ? ': ' . $wajah['ditolak']->catatan_putus : '' }}. Silakan rekam ulang.</div>
@endif

@if ($wajah['boleh_daftar'])
<div class="card">
    <div class="card-body">
        <form method="POST" action="{{ route($r . '.wajah.daftar') }}" enctype="multipart/form-data" id="formWajah">
            @csrf
            <input type="hidden" name="ciri" id="wajahCiri">
            <input type="hidden" name="kedip" id="wajahKedip" value="0">
            <input type="file" name="foto" id="wajahFoto" class="d-none">

            {{-- langkah 1: persetujuan --}}
            <div id="wajahAwal">
                <p class="small mb-2">Perekaman dipandu otomatis, kurang dari 30 detik: <strong>lihat lurus</strong>, <strong>toleh sedikit ke satu sisi</strong>,
                    lalu <strong>ke sisi sebaliknya</strong>, lalu <strong>kedipkan mata</strong>.</p>
                <ul class="small text-muted ps-3 mb-3">
                    <li>Pegang HP setinggi mata, wajah memenuhi oval.</li>
                    <li>Cari tempat terang (cahaya dari depan, bukan dari belakang).</li>
                    <li>Lepas masker / kacamata hitam. Kalau sulit menoleh, cukup lihat lurus; langkahnya lanjut sendiri.</li>
                </ul>
                <div class="form-check mb-3">
                    <input class="form-check-input" type="checkbox" name="setuju" value="1" id="wajahSetuju">
                    <label class="form-check-label small" for="wajahSetuju">
                        Saya setuju data ciri wajah saya dipakai <strong>hanya untuk absensi</strong>. Yang disimpan berupa angka ciri wajah
                        (terenkripsi), bukan foto. Foto cek hanya dilihat admin lalu dihapus setelah diputuskan. Data dihapus bila akun saya nonaktif.
                        Setelah disetujui {{ $magang ? 'admin magang' : 'admin' }}, berlaku {{ $berlakuHari }} hari.
                    </label>
                </div>
                <button type="button" class="btn btn-primary w-100" id="btnRekam" disabled><i class="bx bx-video me-1"></i> Mulai rekam wajah</button>
                <div class="small text-muted mt-2" id="wajahMuat"></div>
            </div>

            {{-- langkah 2: kamera dengan petunjuk di atas video --}}
            <div class="aw-wadah d-none" id="wajahWadah">
                <video id="wajahVideo" autoplay playsinline muted></video>
                <img id="wajahHasil" class="d-none" alt="Hasil rekam">
            </div>

            {{-- langkah 3: kirim --}}
            <div class="d-flex gap-2 mt-3 d-none" id="wajahAkhir">
                <button type="button" class="btn btn-outline-secondary" id="btnUlang"><i class="bx bx-refresh me-1"></i> Rekam ulang</button>
                <button type="submit" class="btn btn-success flex-grow-1" id="btnKirimWajah"><i class="bx bx-check me-1"></i> Kirim pendaftaran</button>
            </div>
        </form>
    </div>
</div>
@endif
@endsection

@section('js')
@if ($wajah['boleh_daftar'])
@include('teknisi.partials.absen_wajah_js')
<script>
(function () {
    const SAMPEL_MIN = {{ \App\Services\AbsenWajah::SAMPEL_MIN }};
    const A = window.AbsenWajah;
    const video = document.getElementById('wajahVideo');
    const wadah = document.getElementById('wajahWadah');
    const hasil = document.getElementById('wajahHasil');
    const setuju = document.getElementById('wajahSetuju');
    const btnRekam = document.getElementById('btnRekam');
    const muatTeks = document.getElementById('wajahMuat');
    const akhir = document.getElementById('wajahAkhir');
    let stream = null, pantauan = null, pg = null;

    if (! navigator.mediaDevices || ! navigator.mediaDevices.getUserMedia || ! window.isSecureContext) {
        muatTeks.innerHTML = '<span class="text-danger">Kamera tidak bisa dibuka di browser ini (butuh HTTPS). Pendaftaran wajah harus memakai kamera langsung.</span>';
        setuju.disabled = true;
        return;
    }
    muatTeks.innerHTML = '<i class="bx bx-loader-alt bx-spin"></i> Menyiapkan pengenal wajah…';
    let modelSiap = false;
    const siapModel = A.muat().then(() => { modelSiap = true; muatTeks.textContent = ''; btnRekam.disabled = ! setuju.checked; })
        .catch(e => { muatTeks.innerHTML = '<span class="text-danger">Pengenal wajah tidak bisa dijalankan di HP ini (' + e.message + '). Coba Chrome terbaru.</span>'; });
    setuju.addEventListener('change', () => { btnRekam.disabled = ! (setuju.checked && modelSiap); });

    // urutan langkah seperti aplikasi pendaftaran wajah pada umumnya. Dibuat longgar (masukan staf: dulu sulit lolos):
    // - toleh boleh ke sisi mana saja dulu (layar dicerminkan, "kiri" sering membingungkan), lalu ke sisi sebaliknya;
    // - saat menoleh, wajah boleh agak keluar dari tengah oval;
    // - langkah toleh yang macet 12 detik cukup diganti wajah lurus (kedip / admin tetap memeriksa foto).
    const TOLEH = 0.14, LURUS = 0.16, MACET_MS = 12000;
    let sisiPertama = 0;
    const LANGKAH = [
        { teks: 'Lihat lurus ke kamera', sub: 'Tahan sebentar…', cek: m => Math.abs(m.yaw) < LURUS, ambil: 2 },
        { teks: 'Toleh pelan ke samping', sub: 'Kiri atau kanan, sedikit saja', toleh: true,
            cek: m => Math.abs(m.yaw) > TOLEH, catat: m => { sisiPertama = Math.sign(m.yaw); }, ambil: 1 },
        { teks: 'Sekarang toleh ke sisi sebaliknya', sub: 'Pelan-pelan, sedikit saja', toleh: true,
            cek: m => Math.abs(m.yaw) > TOLEH && Math.sign(m.yaw) === -sisiPertama, ambil: 1 },
        { teks: 'Lihat lurus, lalu kedipkan mata', sub: 'Kedip pelan-pelan', kedip: true, ambil: 1 },
    ];
    const TOTAL = LANGKAH.reduce((s, l) => s + l.ambil, 0);

    async function mulai() {
        await siapModel;
        document.getElementById('wajahAwal').classList.add('d-none');
        akhir.classList.add('d-none');
        wadah.classList.remove('d-none');
        hasil.classList.add('d-none'); video.classList.remove('d-none');
        if (! pg) { pg = A.panggung(wadah); }
        pg.tampil(true); pg.progres(0); pg.sub(''); pg.teks('Menyalakan kamera…');
        wadah.scrollIntoView({ behavior: 'smooth', block: 'center' });
        try {
            if (! stream) {
                stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'user', width: { ideal: 640 }, height: { ideal: 480 } }, audio: false });
                video.srcObject = stream;
                await new Promise(r => { if (video.readyState >= 2) { r(); } else { video.onloadeddata = r; } });
            }
        } catch (e) {
            pg.teks('Izin kamera ditolak. Izinkan kamera di pengaturan browser lalu muat ulang halaman.', 'warn');
            return;
        }

        const sampel = [];
        let fotoCek = null, i = 0, stabil = 0, kedip = A.detektorKedip(), mulaiKedip = 0, sibuk = false, kedipOk = false, mulaiLangkah = Date.now();
        sisiPertama = 0;
        const macet = () => LANGKAH[i].toleh && Date.now() - mulaiLangkah > MACET_MS;
        const tampilLangkah = () => {
            if (macet()) { pg.teks('Tidak apa-apa, lihat lurus saja'); pg.sub('Tahan sebentar…'); return; }
            pg.teks(LANGKAH[i].teks); pg.sub(LANGKAH[i].sub);
        };
        tampilLangkah();
        document.getElementById('wajahKedip').value = '0';

        pantauan = A.pantau(video, wadah, pg, async (m) => {
            if (sibuk) { return false; }
            const L = LANGKAH[i];
            let lolos;
            if (L.kedip) {
                if (! mulaiKedip) { mulaiKedip = Date.now(); }
                lolos = Math.abs(m.yaw) < 0.22 && kedip(m.ear);
                if (lolos) { kedipOk = true; }
                // kedip sulit terbaca di sebagian HP: toleh tadi sudah membuktikan wajah hidup
                if (! lolos && Date.now() - mulaiKedip > 6000 && Math.abs(m.yaw) < LURUS) { lolos = true; }
                tampilLangkah();
            } else {
                const ok = macet() ? Math.abs(m.yaw) < LURUS : L.cek(m);
                stabil = ok ? stabil + 1 : 0;
                lolos = stabil >= (L.toleh ? 1 : 2);
                if (lolos && L.catat && ! macet()) { L.catat(m); }
                tampilLangkah();
            }
            if (! lolos) { return false; }

            sibuk = true;
            pg.teks('Merekam…', 'ok');
            for (let n = 0; n < L.ambil; n++) {
                const c = await A.ciri(video);
                if (! c) { sibuk = false; stabil = 0; pg.sub('Wajah kurang jelas, tahan sebentar…'); return false; }
                sampel.push(c);
                if (! fotoCek && i === 0) { fotoCek = await A.foto(video, 480); }
                pg.progres(sampel.length / TOTAL);
            }
            A.getar();
            i++; stabil = 0; sibuk = false; mulaiLangkah = Date.now();
            if (i >= LANGKAH.length) { return true; }
            tampilLangkah();
            return false;
        }, null, () => i < LANGKAH.length && !! LANGKAH[i].toleh);

        const ok = await pantauan.selesai;
        if (! ok) { return; }
        if (sampel.length < SAMPEL_MIN || ! fotoCek) {
            pg.teks('Wajah kurang jelas, ulangi di tempat lebih terang', 'warn');
            akhir.classList.remove('d-none');
            return;
        }
        document.getElementById('wajahKedip').value = '1';
        document.getElementById('wajahCiri').value = JSON.stringify(sampel);
        const dt = new DataTransfer();
        dt.items.add(new File([fotoCek], 'wajah.jpg', { type: 'image/jpeg' }));
        document.getElementById('wajahFoto').files = dt.files;

        hasil.src = URL.createObjectURL(fotoCek);
        hasil.classList.remove('d-none'); video.classList.add('d-none');
        pg.oval('ok'); pg.progres(1);
        pg.teks('<i class="bx bx-check-circle"></i> Wajah terekam (' + sampel.length + ' sampel)', 'ok');
        pg.sub(kedipOk ? 'Tekan Kirim pendaftaran di bawah' : 'Kedip tidak terbaca, tapi gerakan toleh sudah cukup. Tekan Kirim di bawah');
        akhir.classList.remove('d-none');
        akhir.scrollIntoView({ behavior: 'smooth', block: 'end' });
    }

    btnRekam.addEventListener('click', () => { if (setuju.checked) { mulai(); } });
    document.getElementById('btnUlang').addEventListener('click', () => { if (pantauan) { pantauan.berhenti(); } mulai(); });

    document.getElementById('formWajah').addEventListener('submit', (e) => {
        if (! document.getElementById('wajahCiri').value) { e.preventDefault(); return; }
        const b = document.getElementById('btnKirimWajah');
        b.disabled = true;
        b.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Mengirim…';
        if (stream) { stream.getTracks().forEach(t => t.stop()); }
    });
})();
</script>
@endif
@endsection
