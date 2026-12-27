{{--
  [tahu] = form ini sudah menampilkan jam yang diisi rekan, jadi melepas centang memang disengaja.
  Hanya tampil bila ada rekan yang di-tag; laporan sendirian selalu memakai jam laporan.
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
                'sumber' => $b->sumber,
                'tunda' => (($d = \App\Services\JedaLaporan::detik($laporan, $uid, $b->mulai, $b->selesai)) ? \App\Services\JedaLaporan::teksDurasi($d) : null),
            ];
        }
    }
    $jamDb = $jamTersimpan; // keadaan jam rekan yang sudah tersimpan (tetap benar setelah validasi gagal)
    $konfirmasiJam = \App\Services\KehadiranLaporan::konfirmasiAktif();
    $jamTersimpan = old('jam_orang') ? collect(old('jam_orang'))->except('_')->filter(fn ($v) => ! empty($v['beda']))->all() : $jamTersimpan;
@endphp
<div class="row mb-3 d-none" id="jam-per-orang">
    <label class="col-sm-2 col-form-label">Jam per orang</label>
    <div class="col-sm-10">
        <input type="hidden" name="jam_orang[_]" value="1">
        <div class="form-text mt-0 mb-2">Rekan ikut jam dan tunda Anda. Centang <strong>Beda jam</strong> bila ada yang berbeda{{ $konfirmasiJam ? '; rekan itu mengisinya sendiri' : '' }}.</div>
        <div id="jam-orang-daftar" class="d-flex flex-column gap-2"></div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const wadah = document.getElementById('jam-orang-daftar');
    const tersimpan = @json((object) $jamTersimpan);
    const tersimpanDb = @json((object) $jamDb);
    const konfirmasi = @json($konfirmasiJam);
    const pelapor = { id: @json($pelaporId), nama: @json($pelaporNama), peran: '' };
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const jamLaporan = (id) => { const el = document.getElementById(id); return el ? (el.value || '').substring(0, 5) : ''; };

    function orangSaatIni() {
        // jam laporan = jam PIC; baris PIC hanya perlu bila jamnya sudah tercatat terpisah (ada tim yang gabung)
        const hasil = tersimpan[pelapor.id] || !konfirmasi ? [pelapor] : [];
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

    // jam rekan diisi rekan itu sendiri: PIC hanya melihat statusnya
    function statusRekan(o) {
        const d = tersimpanDb[o.id];
        if (!d) return '<span class="text-warning"><i class="bx bx-time-five"></i> Setelah laporan disimpan, ' + esc(o.nama) + ' diminta mengisi jam dan tundanya sendiri.</span>';
        if (d.sumber === 'menunggu') return '<span class="text-warning"><i class="bx bx-time-five"></i> Belum mengisi jam. Laporan belum bisa di-Post.</span>';
        return '<span class="text-success"><i class="bx bx-check"></i> ' + esc(d.datang) + '–' + esc(d.pulang) + (d.tunda ? ' · tunda ' + esc(d.tunda) : '') + (d.sumber === 'otomatis' ? ' (mengikuti jam Anda)' : '') + '</span>';
    }

    function baris(o) {
        const lama = tersimpan[o.id] || null;
        const n = 'jam_orang[' + o.id + ']';
        const rekan = konfirmasi && o.id !== pelapor.id;
        const div = document.createElement('div');
        div.className = 'border rounded px-2 py-1';
        div.dataset.orang = o.id;
        div.innerHTML =
            '<div class="d-flex align-items-center justify-content-between">' +
                '<span class="small fw-semibold">' + esc(o.nama) + (o.peran ? ' <span class="text-muted fw-normal">(' + o.peran + ')</span>' : '') + '</span>' +
                '<div class="form-check form-switch mb-0"><input class="form-check-input jam-beda" type="checkbox" value="1" name="' + n + '[beda]" id="beda-' + esc(o.id) + '"' + (lama ? ' checked' : '') + '>' +
                '<label class="form-check-label small" for="beda-' + esc(o.id) + '">Beda jam</label></div>' +
            '</div>' +
            (rekan && tersimpanDb[o.id] && tersimpanDb[o.id].sumber !== 'menunggu' ? '<input type="hidden" name="' + n + '[tahu]" value="1">' : '') +
            (rekan ? '<div class="jam-isi small pb-1' + (lama ? '' : ' d-none') + '">' + statusRekan(o) + '</div>' : '<div class="jam-isi row g-2 mt-1 pb-1' + (lama ? '' : ' d-none') + '">' +
                '<div class="col-6 col-md-3"><label class="form-label small mb-0">Datang</label><input type="time" class="form-control form-control-sm" name="' + n + '[datang]" value="' + esc(lama ? lama.datang : '') + '"></div>' +
                '<div class="col-6 col-md-3"><label class="form-label small mb-0">Pulang</label><input type="time" class="form-control form-control-sm" name="' + n + '[pulang]" value="' + esc(lama ? lama.pulang : '') + '"></div>' +
                '<div class="col-12 col-md-6"><label class="form-label small mb-0">Alasan pulang lebih awal <span class="text-muted">(opsional)</span></label><input type="text" maxlength="250" class="form-control form-control-sm" name="' + n + '[alasan]" placeholder="mis. lembur terlalu lama, digantikan tim B" value="' + esc(lama ? lama.alasan : '') + '"></div>' +
            '</div>');
        return div;
    }

    function render() {
        const orang = orangSaatIni();
        const ada = new Set(orang.map((o) => o.id));
        wadah.querySelectorAll('[data-orang]').forEach((el) => { if (!ada.has(el.dataset.orang)) el.remove(); });
        orang.forEach((o) => { if (!wadah.querySelector('[data-orang="' + CSS.escape(o.id) + '"]')) wadah.appendChild(baris(o)); });
        // sendirian: tidak ada jam yang bisa berbeda, bagian ini disembunyikan dan isiannya tidak ikut terkirim
        const sendirian = !orang.some((o) => o.id !== pelapor.id);
        document.getElementById('jam-per-orang').classList.toggle('d-none', sendirian);
        wadah.querySelectorAll('input').forEach((i) => { i.disabled = sendirian; });
    }

    wadah.addEventListener('change', function (e) {
        if (!e.target.matches('.jam-beda')) return;
        const isi = e.target.closest('[data-orang]').querySelector('.jam-isi');
        isi.classList.toggle('d-none', !e.target.checked);
        if (e.target.checked && isi.querySelector('input[type=time]')) { // isi awal dari jam laporan agar tinggal mengubah satu kolom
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
