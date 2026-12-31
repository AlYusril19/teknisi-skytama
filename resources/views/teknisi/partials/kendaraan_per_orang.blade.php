{{--
  Kendaraan per orang: wajib untuk kegiatan mitra, boleh kosong untuk kegiatan lain.
  Variabel: $kendaraans, opsional $laporan, $kendaraanOrang [user_id => kendaraan_id|null]
--}}
@php
    $pelaporId = (string) session('user_id');
    $kendaraanOrang = $kendaraanOrang ?? [];
    $pilihanPelapor = old('kendaraan_id', $kendaraanOrang[$pelaporId] ?? ($laporan->kendaraan_id ?? null));
@endphp
<div id="kendaraan_input" class="mb-3">
    <div class="row mb-2">
        <label class="col-sm-2 col-form-label" for="kendaraan_id">Kendaraan Anda <span class="text-muted small" id="kendaraan-opsional">(opsional)</span></label>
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
    const opsional = document.getElementById('kendaraan-opsional');
    const jenis = document.getElementById('jenis_kegiatan');
    const selectPelapor = document.getElementById('kendaraan_id');
    const daftarRekan = document.getElementById('kendaraan-rekan');
    const barisRekan = document.getElementById('kendaraan-rekan-row');
    const tersimpan = @json((object) $kendaraanOrang);
    const pelaporId = @json($pelaporId);
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    function tampil() {
        opsional.classList.toggle('d-none', !!jenis && jenis.value === 'mitra');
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
            daftarRekan.appendChild(baris);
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

    document.addEventListener('change', function (e) {
        if (e.target.matches('.pilih-kendaraan, #kendaraan-rekan select')) rapikanGanda();
    });

    ['#daftar-teknisi tbody', '#daftar-helper tbody'].forEach((s) => {
        const el = document.querySelector(s);
        if (el) new MutationObserver(renderRekan).observe(el, { childList: true });
    });
    if (jenis) jenis.addEventListener('change', tampil);
    tampil();
    renderRekan();
});
</script>
