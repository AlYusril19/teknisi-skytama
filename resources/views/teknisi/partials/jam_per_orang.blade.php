{{--
  Jam per orang: PIC cukup men-tag rekan. Hanya yang jamnya berbeda (datang menyusul / pulang lebih awal)
  dicentang "Beda jam". Mengikuti daftar tag teknisi & helper secara otomatis.
  Variabel opsional: $laporan (form edit).
--}}
@php
    $pelaporId = (string) (isset($laporan) && $laporan ? $laporan->user_id : session('user_id'));
    $pelaporNama = isset($laporan) && $laporan && (string) $laporan->user_id !== (string) session('user_id')
        ? \App\Services\KehadiranLaporan::nama($laporan->user_id) . ' (PIC)'
        : 'Saya (PIC)';
    $jamTersimpan = [];
    if (isset($laporan) && $laporan) {
        foreach (\App\Services\KehadiranLaporan::baris($laporan) as $uid => $b) {
            $jamTersimpan[$uid] = [
                'datang' => $b->mulai->format('H:i'),
                'pulang' => $b->selesai->format('H:i'),
                'alasan' => $b->alasan_keluar,
            ];
        }
    }
    $jamTersimpan = old('jam_orang') ? collect(old('jam_orang'))->except('_')->filter(fn ($v) => ! empty($v['beda']))->all() : $jamTersimpan;
@endphp
<div class="row mb-3" id="jam-per-orang">
    <label class="col-sm-2 col-form-label">Jam per orang</label>
    <div class="col-sm-10">
        <input type="hidden" name="jam_orang[_]" value="1">
        <div class="form-text mt-0 mb-2">Semua orang ikut jam di atas. Centang <strong>Beda jam</strong> hanya untuk yang datang menyusul atau pulang lebih awal.</div>
        <div id="jam-orang-daftar" class="d-flex flex-column gap-2"></div>
        <div class="form-text">Tim susulan/pengganti yang belum di-tag bisa mengisi jamnya sendiri lewat menu <strong>Gabung Laporan</strong>.</div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const wadah = document.getElementById('jam-orang-daftar');
    const tersimpan = @json((object) $jamTersimpan);
    const pelapor = { id: @json($pelaporId), nama: @json($pelaporNama), peran: '' };
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const jamLaporan = (id) => { const el = document.getElementById(id); return el ? (el.value || '').substring(0, 5) : ''; };

    function orangSaatIni() {
        const hasil = [pelapor];
        document.querySelectorAll('#daftar-teknisi tbody tr[data-teknisi-id]').forEach((tr) => {
            hasil.push({ id: String(tr.dataset.teknisiId), nama: tr.cells[0].textContent.trim(), peran: 'Teknisi' });
        });
        document.querySelectorAll('#daftar-helper tbody tr[data-helper-id]').forEach((tr) => {
            hasil.push({ id: String(tr.dataset.helperId), nama: tr.cells[0].textContent.trim(), peran: 'Helper' });
        });
        const unik = new Map();
        hasil.forEach((o) => { if (!unik.has(o.id)) unik.set(o.id, o); });
        return [...unik.values()];
    }

    function baris(o) {
        const lama = tersimpan[o.id] || null;
        const n = 'jam_orang[' + o.id + ']';
        const div = document.createElement('div');
        div.className = 'border rounded px-2 py-1';
        div.dataset.orang = o.id;
        div.innerHTML =
            '<div class="d-flex align-items-center justify-content-between">' +
                '<span class="small fw-semibold">' + esc(o.nama) + (o.peran ? ' <span class="text-muted fw-normal">(' + o.peran + ')</span>' : '') + '</span>' +
                '<div class="form-check form-switch mb-0"><input class="form-check-input jam-beda" type="checkbox" value="1" name="' + n + '[beda]" id="beda-' + esc(o.id) + '"' + (lama ? ' checked' : '') + '>' +
                '<label class="form-check-label small" for="beda-' + esc(o.id) + '">Beda jam</label></div>' +
            '</div>' +
            '<div class="jam-isi row g-2 mt-1 pb-1' + (lama ? '' : ' d-none') + '">' +
                '<div class="col-6 col-md-3"><label class="form-label small mb-0">Datang</label><input type="time" class="form-control form-control-sm" name="' + n + '[datang]" value="' + esc(lama ? lama.datang : '') + '"></div>' +
                '<div class="col-6 col-md-3"><label class="form-label small mb-0">Pulang</label><input type="time" class="form-control form-control-sm" name="' + n + '[pulang]" value="' + esc(lama ? lama.pulang : '') + '"></div>' +
                '<div class="col-12 col-md-6"><label class="form-label small mb-0">Alasan pulang lebih awal <span class="text-muted">(opsional)</span></label><input type="text" maxlength="250" class="form-control form-control-sm" name="' + n + '[alasan]" placeholder="mis. lembur terlalu lama, digantikan tim B" value="' + esc(lama ? lama.alasan : '') + '"></div>' +
            '</div>';
        return div;
    }

    function render() {
        const orang = orangSaatIni();
        const ada = new Set(orang.map((o) => o.id));
        wadah.querySelectorAll('[data-orang]').forEach((el) => { if (!ada.has(el.dataset.orang)) el.remove(); });
        orang.forEach((o) => { if (!wadah.querySelector('[data-orang="' + CSS.escape(o.id) + '"]')) wadah.appendChild(baris(o)); });
    }

    wadah.addEventListener('change', function (e) {
        if (!e.target.matches('.jam-beda')) return;
        const isi = e.target.closest('[data-orang]').querySelector('.jam-isi');
        isi.classList.toggle('d-none', !e.target.checked);
        if (e.target.checked) { // isi awal dari jam laporan agar tinggal mengubah satu kolom
            const [datang, pulang] = isi.querySelectorAll('input[type=time]');
            if (!datang.value) datang.value = jamLaporan('jam_mulai');
            if (!pulang.value) pulang.value = jamLaporan('jam_selesai');
        }
    });

    ['#daftar-teknisi tbody', '#daftar-helper tbody'].forEach((s) => {
        const el = document.querySelector(s);
        if (el) new MutationObserver(render).observe(el, { childList: true });
    });
    render();
});
</script>
