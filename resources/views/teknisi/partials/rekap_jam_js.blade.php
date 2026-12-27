{{-- Dipakai modal detail laporan (teknisi & admin): jam bersih per orang dan nama pencatat barang. --}}
<script>
    function isiRekapJam(wadah, rekap) {
        const el = (tag, cls, teks) => { const e = document.createElement(tag); if (cls) e.className = cls; if (teks !== undefined) e.textContent = teks; return e; };
        const orang = (rekap && rekap.orang) || [];
        wadah.innerHTML = '';
        wadah.classList.toggle('d-none', !orang.length);
        if (!orang.length) return;
        const kotak = el('div', 'border rounded p-2 small');
        kotak.appendChild(el('div', 'fw-semibold mb-1', 'Jam kerja bersih per orang'));
        const baris = (kiri, kanan, cls) => {
            const b = el('div', 'd-flex justify-content-between gap-2 ' + (cls || ''));
            b.appendChild(kiri);
            b.appendChild(el('strong', 'text-nowrap', kanan));
            kotak.appendChild(b);
        };
        orang.forEach((o) => {
            const nama = el('span', '', o.nama + ' ');
            nama.appendChild(el('span', 'text-muted', '(' + o.peran + ')'));
            if (o.menunggu) nama.appendChild(el('span', 'badge bg-label-warning ms-1', 'belum mengisi jam'));
            baris(nama, o.bersih);
            const rinci = el('div', 'text-muted mb-1', o.jam + (o.tunda ? ' · dikurangi tunda ' + o.tunda : '') + (o.alasan ? ' · pulang lebih awal: ' + o.alasan : ''));
            if (o.lembur) {
                rinci.append(' · ');
                rinci.appendChild(el('span', o.lembur === 'tanpa lembur' ? '' : 'text-warning fw-semibold', o.lembur));
            }
            kotak.appendChild(rinci);
        });
        if (rekap.total) baris(el('span', '', 'Total ' + orang.length + ' orang'), rekap.total, 'border-top pt-1');
        if (rekap.total_lembur) baris(el('span', '', 'Total lembur (tagihan dibulatkan ke atas per jam)'), rekap.total_lembur, 'text-warning' + (rekap.total ? '' : ' border-top pt-1'));
        wadah.appendChild(kotak);
    }
    function tandaiOleh(wadah, barang) {
        if (!barang.oleh_nama) return;
        const s = document.createElement('small');
        s.className = 'text-muted';
        s.textContent = ' · ' + barang.oleh_nama;
        wadah.appendChild(s);
    }
</script>
