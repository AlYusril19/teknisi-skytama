{{--
  Kendaraan per orang (khusus kegiatan mitra) + reimburse BBM kendaraan mandiri.
  Variabel: $kendaraans, opsional $laporan, $kendaraanOrang [user_id => kendaraan_id|null], $reimburseOrang (koleksi keyBy user_id)
--}}
@php
    $pelaporId = (string) session('user_id');
    $kendaraanOrang = $kendaraanOrang ?? [];
    $reimburseOrang = $reimburseOrang ?? collect();
    $pilihanPelapor = old('kendaraan_id', $kendaraanOrang[$pelaporId] ?? ($laporan->kendaraan_id ?? null));
    $dataReimburse = collect($reimburseOrang)->map(fn ($r) => [
        'nominal' => (float) $r->nominal,
        'status' => $r->status,
        'label' => \App\Models\Reimburse::STATUS[$r->status] ?? $r->status,
        'url' => $r->urlNota(),
        'catatan' => $r->catatan_admin,
    ]);
@endphp
<div id="kendaraan_input" class="mb-3" style="display: none;">
    <div class="row mb-2">
        <label class="col-sm-2 col-form-label" for="kendaraan_id">Kendaraan Anda</label>
        <div class="col-sm-10">
            <select name="kendaraan_id" id="kendaraan_id" class="form-control pilih-kendaraan" data-user="{{ $pelaporId }}">
                <option value="">Pilih Kendaraan</option>
                @foreach ($kendaraans as $kendaraan)
                    <option value="{{ $kendaraan->id }}" data-pribadi="{{ $kendaraan->kepemilikan === 'pribadi' ? 1 : 0 }}"
                        {{ (string) $pilihanPelapor === (string) $kendaraan->id ? 'selected' : '' }}>
                        {{ $kendaraan->nama }} ({{ $kendaraan->jenis }} · {{ $kendaraan->kepemilikan === 'pribadi' ? 'Mandiri' : 'Kantor' }})
                    </option>
                @endforeach
            </select>
            <div class="slot-reimburse" data-user="{{ $pelaporId }}"></div>
        </div>
    </div>
    <div class="row mb-2" id="kendaraan-rekan-row" style="display: none;">
        <label class="col-sm-2 col-form-label">Kendaraan rekan</label>
        <div class="col-sm-10">
            <div id="kendaraan-rekan" class="d-flex flex-column gap-2"></div>
            <div class="form-text">Untuk teknisi/helper yang di-tag: pilih <strong>Bersama</strong> jika ikut kendaraan orang lain, atau pilih kendaraan yang dibawa sendiri.</div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const wadah = document.getElementById('kendaraan_input');
    const jenis = document.getElementById('jenis_kegiatan');
    const selectPelapor = document.getElementById('kendaraan_id');
    const daftarRekan = document.getElementById('kendaraan-rekan');
    const barisRekan = document.getElementById('kendaraan-rekan-row');
    const tersimpan = @json((object) $kendaraanOrang);
    const reimburseLama = @json((object) $dataReimburse->all());
    const pelaporId = @json($pelaporId);
    const rupiah = (n) => 'Rp ' + Math.round(n || 0).toLocaleString('id-ID');
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    function tampil() {
        wadah.style.display = jenis && jenis.value === 'mitra' ? '' : 'none';
    }

    // ---------- kotak reimburse (hanya kendaraan mandiri) ----------
    function kotakReimburse(uid) {
        const lama = reimburseLama[uid];
        const div = document.createElement('div');
        div.className = 'kotak-reimburse border rounded p-2 mt-2 d-none';
        div.innerHTML =
            '<div class="small fw-semibold mb-1"><i class="bx bx-gas-pump"></i> Reimburse BBM kendaraan mandiri <span class="text-muted fw-normal">(opsional)</span></div>' +
            (lama ? '<div class="small mb-1">Pengajuan tersimpan: ' + rupiah(lama.nominal) + ' · <span class="badge bg-label-' +
                ({ diajukan: 'warning', disetujui: 'success', ditolak: 'danger', dicairkan: 'info' }[lama.status] || 'secondary') + '">' + esc(lama.label) + '</span>' +
                (lama.url ? ' · <a href="' + esc(lama.url) + '" target="_blank" data-foto>lihat nota</a>' : '') +
                (lama.catatan ? '<div class="text-danger">Catatan admin: ' + esc(lama.catatan) + '</div>' : '') + '</div>' : '') +
            (lama && (lama.status === 'disetujui' || lama.status === 'dicairkan') ? '<div class="small text-muted">Sudah disetujui admin, tidak bisa diubah.</div>' :
            '<div class="row g-2">' +
                '<div class="col-md-5"><div class="input-group input-group-sm"><span class="input-group-text">Rp</span>' +
                    '<input type="number" class="form-control" name="reimburse[' + esc(uid) + '][nominal]" min="0" step="1" placeholder="nominal nota" value="' + (lama ? Math.round(lama.nominal) : '') + '"></div></div>' +
                '<div class="col-md-7"><input type="file" class="form-control form-control-sm nota-input" accept="image/*" name="reimburse[' + esc(uid) + '][nota]">' +
                    '<div class="form-text">Foto nota otomatis dikecilkan sebelum diunggah.' + (lama && lama.url ? ' Kosongkan jika tidak mengganti nota.' : '') + '</div></div>' +
            '</div>' +
            '<div class="form-text">Kosongkan nominal jika tidak mengajukan reimburse.</div>');
        return div;
    }

    function sinkronReimburse(select) {
        const uid = select.dataset.user;
        let slot = document.querySelector('.slot-reimburse[data-user="' + CSS.escape(uid) + '"]');
        if (!slot) return;
        if (!slot.firstChild) slot.appendChild(kotakReimburse(uid));
        const opsi = select.options[select.selectedIndex];
        const mandiri = opsi && opsi.dataset.pribadi === '1';
        slot.firstChild.classList.toggle('d-none', !mandiri);
        slot.firstChild.querySelectorAll('input').forEach((i) => { i.disabled = !mandiri; });
    }

    // ---------- baris kendaraan rekan (mengikuti daftar tag teknisi & helper) ----------
    function rekanSaatIni() {
        const hasil = [];
        document.querySelectorAll('#daftar-teknisi tbody tr[data-teknisi-id]').forEach((tr) => {
            hasil.push({ id: String(tr.dataset.teknisiId), nama: tr.cells[0].textContent.trim(), peran: 'Teknisi' });
        });
        document.querySelectorAll('#daftar-helper tbody tr[data-helper-id]').forEach((tr) => {
            hasil.push({ id: String(tr.dataset.helperId), nama: tr.cells[0].textContent.trim(), peran: 'Helper' });
        });
        return hasil.filter((r) => r.id !== pelaporId);
    }

    function buatSelectRekan(r) {
        const sel = selectPelapor.cloneNode(true);
        sel.removeAttribute('id');
        sel.name = 'kendaraan_rekan[' + r.id + ']';
        sel.dataset.user = r.id;
        sel.options[0].textContent = 'Bersama (ikut kendaraan rekan)';
        const awal = tersimpan[r.id] ?? '';
        sel.value = awal === null ? '' : String(awal);
        return sel;
    }

    function renderRekan() {
        const rekan = rekanSaatIni();
        const ada = new Set(rekan.map((r) => r.id));
        daftarRekan.querySelectorAll('[data-rekan]').forEach((el) => { if (!ada.has(el.dataset.rekan)) el.remove(); });
        rekan.forEach((r) => {
            if (daftarRekan.querySelector('[data-rekan="' + CSS.escape(r.id) + '"]')) return;
            const baris = document.createElement('div');
            baris.dataset.rekan = r.id;
            baris.innerHTML = '<div class="small fw-semibold mb-1">' + esc(r.nama) + ' <span class="text-muted fw-normal">(' + r.peran + ')</span></div>';
            const sel = buatSelectRekan(r);
            baris.appendChild(sel);
            const slot = document.createElement('div');
            slot.className = 'slot-reimburse';
            slot.dataset.user = r.id;
            baris.appendChild(slot);
            daftarRekan.appendChild(baris);
            sinkronReimburse(sel);
        });
        barisRekan.style.display = rekan.length ? '' : 'none';
        rapikanGanda();
    }

    // ---------- satu kendaraan dipakai berdua (boncengan) = rekan otomatis "Bersama" ----------
    function rapikanGanda() {
        const dipakai = new Map(); // kendaraan_id -> nama pembawa (pelapor dulu, lalu urutan rekan)
        const semua = [selectPelapor, ...daftarRekan.querySelectorAll('select')];
        semua.forEach((sel) => {
            const wadahSel = sel.parentElement;
            let catatan = wadahSel.querySelector('.catatan-bersama');
            if (catatan) catatan.remove();
            if (!sel.value) return;
            if (dipakai.has(sel.value)) {
                const nama = dipakai.get(sel.value);
                sel.value = '';
                sinkronReimburse(sel);
                catatan = document.createElement('div');
                catatan.className = 'form-text text-info catatan-bersama';
                catatan.textContent = 'Kendaraan ini sudah dibawa ' + nama + ', dicatat Bersama.';
                sel.insertAdjacentElement('afterend', catatan);
                return;
            }
            const baris = sel.closest('[data-rekan]');
            dipakai.set(sel.value, baris ? (baris.querySelector('.fw-semibold')?.firstChild?.textContent || 'rekan').trim() : 'Anda');
        });
    }

    // ---------- kompres foto nota di browser (hemat kuota & storage) ----------
    function kompres(file) {
        return new Promise((resolve) => {
            if (!file.type.startsWith('image/') || file.size <= 300 * 1024) return resolve(file);
            const img = new Image();
            const url = URL.createObjectURL(file);
            img.onload = () => {
                const maks = 1280;
                const skala = Math.min(1, maks / Math.max(img.width, img.height));
                const c = document.createElement('canvas');
                c.width = Math.round(img.width * skala);
                c.height = Math.round(img.height * skala);
                const ctx = c.getContext('2d');
                ctx.fillStyle = '#fff';
                ctx.fillRect(0, 0, c.width, c.height);
                ctx.drawImage(img, 0, 0, c.width, c.height);
                URL.revokeObjectURL(url);
                c.toBlob((blob) => {
                    if (!blob || blob.size >= file.size) return resolve(file);
                    resolve(new File([blob], file.name.replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg' }));
                }, 'image/jpeg', 0.7);
            };
            img.onerror = () => { URL.revokeObjectURL(url); resolve(file); };
            img.src = url;
        });
    }

    document.addEventListener('change', async function (e) {
        if (e.target.matches('.pilih-kendaraan, #kendaraan-rekan select')) {
            rapikanGanda();
            sinkronReimburse(e.target);
        }
        if (e.target.matches('.nota-input') && e.target.files.length) {
            const input = e.target;
            const hasil = await kompres(input.files[0]);
            if (hasil !== input.files[0] && window.DataTransfer) {
                const dt = new DataTransfer();
                dt.items.add(hasil);
                input.files = dt.files;
            }
        }
    });

    ['#daftar-teknisi tbody', '#daftar-helper tbody'].forEach((s) => {
        const el = document.querySelector(s);
        if (el) new MutationObserver(renderRekan).observe(el, { childList: true });
    });
    if (jenis) jenis.addEventListener('change', tampil);
    tampil();
    sinkronReimburse(selectPelapor);
    renderRekan();
});
</script>
