{{--
    Tanggal selesai kegiatan (untuk pekerjaan yang lewat hari).
    Terisi otomatis: sama dengan tanggal kegiatan, atau besoknya jika jam selesai <= jam mulai.
    Selesai di hari yang sama: kolomnya disembunyikan, cukup baris durasi + tombol "Selesai beda hari?".
    Teknisi bisa mengubahnya bila kegiatan berlangsung lebih lama. $nilai = tanggal tersimpan (form edit) atau null.
--}}
<div class="row mb-3">
    <label class="col-sm-2 col-form-label" for="tanggal_selesai" id="label_tanggal_selesai">Tanggal Selesai</label>
    <div class="col-sm-10">
        <input type="date" class="form-control" id="tanggal_selesai" name="tanggal_selesai"
            value="{{ old('tanggal_selesai', $nilai ?? '') }}" data-diubah="{{ !empty($nilai) ? '1' : '0' }}">
        <div class="form-text" id="info_durasi">Terisi otomatis. Ubah jika kegiatan selesai di hari berikutnya atau lebih.</div>
        <button type="button" class="btn btn-link btn-sm p-0 d-none" id="buka_tanggal_selesai">Selesai beda hari?</button>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const tgl = document.getElementById('tanggal_kegiatan');
    const mulai = document.getElementById('jam_mulai');
    const selesai = document.getElementById('jam_selesai');
    const tglSelesai = document.getElementById('tanggal_selesai');
    const info = document.getElementById('info_durasi');
    if (!tgl || !mulai || !selesai || !tglSelesai) return;

    const buka = document.getElementById('buka_tanggal_selesai');
    const label = document.getElementById('label_tanggal_selesai');
    let dibuka = false;
    function ringkas() { // hari yang sama = cukup baris durasi
        const tutup = !dibuka && (!tgl.value || !tglSelesai.value || tglSelesai.value === tgl.value);
        tglSelesai.classList.toggle('d-none', tutup);
        label.classList.toggle('invisible', tutup);
        label.classList.toggle('d-none', tutup);
        label.classList.toggle('d-sm-block', tutup);
        buka.classList.toggle('d-none', !tutup);
    }
    buka.addEventListener('click', () => { dibuka = true; ringkas(); tglSelesai.focus(); });

    const tambahHari = (iso, n) => {
        const d = new Date(iso + 'T00:00:00');
        d.setDate(d.getDate() + n);
        return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
    };

    function perbarui(dariTanggalSelesai) {
        if (!tgl.value) return;
        tglSelesai.min = tgl.value;
        tglSelesai.max = tambahHari(tgl.value, {{ \App\Models\LaporanKerja::MAKS_HARI }});

        const lewatMalam = mulai.value && selesai.value && selesai.value <= mulai.value;
        if (!dariTanggalSelesai && tglSelesai.dataset.diubah !== '1') {
            tglSelesai.value = lewatMalam ? tambahHari(tgl.value, 1) : tgl.value;
        }
        if (!tglSelesai.value || tglSelesai.value < tgl.value) {
            tglSelesai.value = lewatMalam ? tambahHari(tgl.value, 1) : tgl.value;
        }

        if (mulai.value && selesai.value) {
            const awal = new Date(tgl.value + 'T' + mulai.value);
            let akhir = new Date(tglSelesai.value + 'T' + selesai.value);
            if (akhir <= awal) { // tanggal sama & jam selesai <= jam mulai = besoknya
                akhir = new Date(akhir.getTime() + 86400000);
            }
            const menit = Math.round((akhir - awal) / 60000);
            const hari = Math.round((new Date(akhir.toDateString()) - new Date(awal.toDateString())) / 86400000);
            info.textContent = 'Durasi ' + Math.floor(menit / 60) + ' jam ' + (menit % 60) + ' menit' +
                (hari > 0 ? ' — selesai ' + hari + ' hari setelah tanggal kegiatan.' : '.');
            info.classList.toggle('text-warning', menit > 24 * 60);
        }
        ringkas();
    }

    tglSelesai.addEventListener('change', function () {
        tglSelesai.dataset.diubah = '1';
        perbarui(true);
    });
    [tgl, mulai, selesai].forEach(el => el.addEventListener('change', () => perbarui(false)));
    perbarui(false);
    ringkas();
});
</script>
