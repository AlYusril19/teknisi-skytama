{{--
  Waktu tunda / break (bisa beberapa kali), mengurangi jam kerja. Dipakai form laporan, Isi jam saya, dan Gabung.
  Variabel: $jeda (JedaLaporan::untukForm), $idTanggal, $idMulai, $idSelesai, $idTanggalSelesai (opsional).
--}}
@if (\App\Services\JedaLaporan::tersedia())
@php
    $jedaAwal = old('jeda') !== null
        ? collect((array) old('jeda'))->except('_')->filter(fn ($j) => is_array($j))->values()->all()
        : ($jeda ?? []);
@endphp
<input type="hidden" name="jeda[_]" value="1">
<div id="jeda-daftar" class="d-flex flex-column gap-2 mb-2"></div>
<button type="button" class="btn btn-sm btn-outline-primary" id="jeda-tambah"><i class="bx bx-plus"></i> Tambah tunda / break</button>
<div class="form-text" id="jeda-info" role="status">Untuk istirahat, hujan, atau menunggu barang.</div>

<template id="tpl-jeda">
    <div class="border rounded p-2" data-jeda>
        <div class="row g-2 align-items-end">
            <div class="col-12 col-md-3 d-none" data-jeda-tanggal>
                <label class="form-label small mb-0">Tanggal</label>
                <input type="date" class="form-control form-control-sm" data-f="tanggal">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small mb-0">Mulai tunda</label>
                <input type="time" class="form-control form-control-sm" data-f="mulai" required>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small mb-0">Lanjut kerja</label>
                <input type="time" class="form-control form-control-sm" data-f="selesai" required>
            </div>
            <div class="col-12 col-md-3">
                <label class="form-label small mb-0">Alasan</label>
                <select class="form-select form-select-sm" data-f="alasan">
                    @foreach (\App\Services\JedaLaporan::ALASAN as $nilai => $label)
                        <option value="{{ $nilai }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col">
                <label class="form-label small mb-0">Catatan <span class="text-muted">(opsional)</span></label>
                <input type="text" maxlength="250" class="form-control form-control-sm" data-f="catatan">
            </div>
            <div class="col-auto">
                <button type="button" class="btn btn-sm btn-outline-danger" data-jeda-hapus title="Hapus tunda ini" aria-label="Hapus tunda ini"><i class="bx bx-trash"></i></button>
            </div>
        </div>
    </div>
</template>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const wadah = document.getElementById('jeda-daftar');
    const tpl = document.getElementById('tpl-jeda');
    const info = document.getElementById('jeda-info');
    const infoAwal = info.textContent;
    const el = (id) => id ? document.getElementById(id) : null;
    const tgl = el(@json($idTanggal)), mulai = el(@json($idMulai)), selesai = el(@json($idSelesai)), tglSelesai = el(@json($idTanggalSelesai ?? null));
    let nomor = 0;
    const HARI = 86400000;
    const teks = (menit) => ([Math.floor(menit / 60) ? Math.floor(menit / 60) + ' jam' : '', menit % 60 ? (menit % 60) + ' menit' : ''].filter(Boolean).join(' ') || '0 menit');

    function jendela() {
        if (!tgl || !tgl.value || !mulai.value || !selesai.value) return null;
        const a = new Date(tgl.value + 'T' + mulai.value);
        let b = new Date((tglSelesai && tglSelesai.value ? tglSelesai.value : tgl.value) + 'T' + selesai.value);
        if (b <= a) b = new Date(b.getTime() + HARI);
        return [a.getTime(), b.getTime()];
    }

    function perbarui() {
        const w = jendela();
        const panjang = !!w && w[1] - w[0] > HARI; // > 24 jam: jam yang sama terjadi beberapa kali, tanggal perlu dipilih
        const potongan = [];
        let salah = '';
        wadah.querySelectorAll('[data-jeda]').forEach((b) => {
            const f = (n) => b.querySelector('[data-f="' + n + '"]');
            const it = f('tanggal');
            b.querySelector('[data-jeda-tanggal]').classList.toggle('d-none', !panjang);
            it.disabled = !panjang;
            it.required = panjang;
            if (panjang && !it.value) it.value = tgl.value;
            if (!w || !f('mulai').value || !f('selesai').value) return;
            let a = new Date((panjang ? it.value : tgl.value) + 'T' + f('mulai').value).getTime();
            if (!panjang && a < w[0]) a += HARI;
            let z = new Date(new Date(a).toDateString() + ' ' + f('selesai').value).getTime();
            if (z <= a) z += HARI;
            const luar = a < w[0] || z > w[1];
            b.classList.toggle('border-danger', luar);
            if (luar) salah = 'Ada waktu tunda di luar jam kerja. Periksa jam yang bergaris merah.';
            else potongan.push([a, z]);
        });
        let total = 0, akhir = 0;
        potongan.sort((x, y) => x[0] - y[0]).forEach(([a, z]) => { a = Math.max(a, akhir); if (z > a) { total += z - a; akhir = z; } });
        info.classList.toggle('text-danger', !!salah);
        if (salah) info.textContent = salah;
        else if (total && w) {
            const penuh = (w[1] - w[0]) / 60000, tunda = total / 60000;
            info.textContent = teks(penuh) + ' − tunda ' + teks(tunda) + ' = ' + teks(penuh - tunda) + ' dihitung sebagai jam kerja.';
        } else info.textContent = infoAwal;
    }

    function tambah(isi, fokus) {
        const b = tpl.content.firstElementChild.cloneNode(true);
        const n = nomor++;
        b.querySelectorAll('[data-f]').forEach((i) => {
            i.name = 'jeda[' + n + '][' + i.dataset.f + ']';
            i.id = 'jeda-' + n + '-' + i.dataset.f;
            i.closest('div').querySelector('label').htmlFor = i.id;
            if (isi && isi[i.dataset.f]) i.value = isi[i.dataset.f];
        });
        wadah.appendChild(b);
        perbarui();
        if (fokus) b.querySelector('[data-f="mulai"]').focus();
    }

    document.getElementById('jeda-tambah').addEventListener('click', () => tambah(null, true));
    wadah.addEventListener('click', (e) => { const t = e.target.closest('[data-jeda-hapus]'); if (t) { t.closest('[data-jeda]').remove(); perbarui(); } });
    wadah.addEventListener('input', perbarui);
    [tgl, mulai, selesai, tglSelesai].forEach((i) => i && i.addEventListener('change', () => setTimeout(perbarui)));
    @json(array_values($jedaAwal)).forEach((j) => tambah(j));
    perbarui();
});
</script>
@endif
