/**
 * Tagihan di halaman approval laporan (admin).
 * - Live update: setiap pilihan di form Accept berubah (kendaraan, shift, diskon, transport ...),
 *   form dikirim ke GET laporan-admin/{id}/pratinjau lalu ringkasan tagihan & rumus perjalanan diperbarui.
 * - Tombol "Tagihan": rincian lengkap di modal.
 * Tidak menyimpan apa pun. Rumus yang dipakai = rumus yang aktif (lama / mesin baru).
 */
(function () {
    const rupiah = (n) => 'Rp ' + Math.round(Number(n) || 0).toLocaleString('id-ID');
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    function modal() {
        let el = document.getElementById('pratinjauTagihanModal');
        if (!el) {
            el = document.createElement('div');
            el.className = 'modal fade';
            el.id = 'pratinjauTagihanModal';
            el.tabIndex = -1;
            el.innerHTML =
                '<div class="modal-dialog modal-lg modal-dialog-scrollable"><div class="modal-content">' +
                '<div class="modal-header"><h5 class="modal-title">Rincian tagihan</h5>' +
                '<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button></div>' +
                '<div class="modal-body"></div></div></div>';
            document.body.appendChild(el);
        }
        return el;
    }

    /** " · dari Kantor Cabang 12 km": hanya ada bila timnya berangkat dari kantor cabang. */
    const dari = (x) => x.kantor ? '<div class="text-muted">dari ' + esc(x.kantor) + ', ' + esc(String(x.km).replace('.', ',')) + ' km' +
        (x.jarak_cadangan ? ' <span class="text-warning">(jarak kantor pusat)</span>' : '') + '</div>' : '';

    /** Rumus perjalanan: kendaraan + ganti waktu perjalanan per orang. */
    function renderPerjalanan(p, ringkas) {
        if (!p) return '';
        if (!(p.jarak_km > 0)) {
            return '<div class="text-muted">Biaya customer belum punya jarak tempuh, jadi tidak ada biaya perjalanan.</div>';
        }
        let h = '<div class="text-muted mb-1">' + esc(p.keterangan) + '</div><div class="fw-semibold">Kendaraan</div>';
        (p.kendaraan_list || []).forEach((k) => {
            h += '<div class="d-flex justify-content-between gap-2"><div>' + esc(k.kendaraan) + ' · ' + esc(k.nama) +
                (k.kepemilikan === 'mandiri' ? ' <span class="badge bg-label-warning">Mandiri</span>' : '') +
                (k.dikoreksi ? ' <span class="badge bg-label-info">dikoreksi</span>' : '') +
                '<div class="text-muted">BBM ' + rupiah(k.bbm) + ' (' + esc(k.sumber_bbm) + ')' +
                (k.penyusutan > 0 ? ' + penyusutan ' + rupiah(k.penyusutan) : '') + '</div>' + dari(k) + '</div>' +
                '<div class="text-nowrap">' + rupiah(k.subtotal) + '</div></div>';
        });
        h += '<div class="fw-semibold border-top pt-1 mt-1">Ganti waktu perjalanan <span class="fw-normal text-muted">(gaji per jam ÷ 60 × menit)</span></div>';
        (p.waktu_list || []).forEach((w) => {
            h += '<div class="d-flex justify-content-between gap-2"><div>' + esc(w.nama) + ' <span class="text-muted">(' + esc(w.naik) + ')</span>' +
                '<div class="text-muted">' + rupiah(w.tarif_jam) + '/jam × ' + esc(w.menit) + ' menit</div>' + dari(w) + '</div>' +
                '<div class="text-nowrap">' + rupiah(w.waktu) + '</div></div>';
        });
        if (p.potongan_waktu > 0) {
            h += '<div class="d-flex justify-content-between gap-2 text-danger"><span>Diskon ganti waktu ' + esc(p.diskon_waktu_persen) + '%</span>' +
                '<span class="text-nowrap">-' + rupiah(p.potongan_waktu) + '</span></div>';
        }
        h += '<div class="d-flex justify-content-between border-top pt-1 fw-semibold"><span>Total perjalanan (' +
            esc(p.jumlah_kendaraan) + ' kendaraan, ' + esc((p.waktu_list || []).length) + ' orang)</span><span>' + rupiah(p.total) + '</span></div>';
        if (ringkas) h += '<div class="text-muted">Masuk ke baris Biaya Transport.</div>';
        (p.peringatan || []).forEach((x) => { h += '<div class="text-warning">⚠️ ' + esc(x) + '</div>'; });
        return h;
    }

    function render(d) {
        const r = d.ringkasan || {};
        let h = d.mesin_baru_aktif
            ? '<div class="alert alert-success py-2 small mb-3">Memakai <strong>mesin hitung baru</strong> (aktif): angka ini yang disimpan saat Accept.</div>'
            : '<div class="alert alert-info py-2 small mb-3">Memakai <strong>rumus lama</strong> (aktif): angka ini yang disimpan saat Accept.</div>';

        if (!d.ok) {
            return h + '<div class="alert alert-danger mb-0">' + esc(d.error) + '</div>';
        }
        (d.peringatan || []).forEach((p) => {
            h += '<div class="alert alert-secondary py-2 small mb-2"><i class="bx bx-info-circle me-1"></i>' + esc(p) + '</div>';
        });

        const info = [];
        if (r.jam_normal !== undefined) info.push('<span><span class="text-muted">Jam normal:</span> <strong>' + esc(r.jam_normal) + ' jam</strong></span>');
        if (r.jam_lembur !== undefined) info.push('<span><span class="text-muted">Jam lembur:</span> <strong>' + esc(r.jam_lembur) + ' jam</strong></span>');
        if (r.hari_libur) info.push('<span class="text-danger"><i class="bx bx-calendar-star"></i> ' + esc(r.hari_libur) + '</span>');
        if (r.markup_persen !== undefined) info.push('<span><span class="text-muted">Markup:</span> <strong>' + esc(r.markup_persen) + '%</strong></span>');
        if (info.length) h += '<div class="d-flex flex-wrap gap-3 small mb-3">' + info.join('') + '</div>';

        h += '<table class="table table-sm mb-3"><thead><tr><th>Baris tagihan</th><th class="text-end">Jumlah</th></tr></thead><tbody>';
        if (!(d.baris || []).length) h += '<tr><td colspan="2" class="text-muted">Tidak ada baris tagihan.</td></tr>';
        (d.baris || []).forEach((b) => {
            h += '<tr><td>' + esc(b.nama) + '</td><td class="text-end">' + rupiah(b.total) + '</td></tr>';
        });
        h += '</tbody><tfoot><tr><th>Total</th><th class="text-end">' + rupiah(d.total) + '</th></tr></tfoot></table>';

        const orang = r.orang || [];
        if (orang.length) {
            h += '<h6 class="mb-2">Per orang</h6><div class="table-responsive"><table class="table table-sm small mb-3"><thead><tr>' +
                '<th>Nama</th><th class="text-end">Tarif/jam</th><th class="text-end">Kerja</th><th class="text-end">Lembur</th><th class="text-end">Transport</th>' +
                '</tr></thead><tbody>';
            orang.forEach((o) => {
                h += '<tr><td>' + esc(o.nama) + '<div class="text-muted">' + esc(o.peran) + '</div></td>' +
                    '<td class="text-end">' + rupiah(o.tarif_per_jam) + '</td>' +
                    '<td class="text-end">' + rupiah(o.biaya_kerja) + '</td>' +
                    '<td class="text-end">' + rupiah(o.biaya_lembur) + '</td>' +
                    '<td class="text-end">' + rupiah(o.transport) + '<div class="text-muted">' + esc(o.sumber_transport) + '</div></td></tr>';
            });
            h += '</tbody></table></div><p class="small text-muted">Kerja & lembur per orang belum termasuk markup dan diskon.</p>';
        }

        if (r.perjalanan && r.perjalanan.jarak_km > 0) {
            h += '<h6 class="mb-2">Perjalanan</h6><div class="small">' + renderPerjalanan(r.perjalanan, false) + '</div>';
        }
        return h;
    }

    /** Ringkasan singkat di bawah form (live). */
    function renderRingkas(d) {
        if (!d.ok) return '<span class="text-danger"><i class="bx bx-error-circle"></i> ' + esc(d.error) + '</span>';
        const baris = (d.baris || []).map((b) => esc(b.nama) + ' <strong>' + rupiah(b.total) + '</strong>');
        return '<div class="d-flex justify-content-between flex-wrap gap-2"><span>' + (baris.length ? baris.join(' · ') : '<span class="text-muted">Tidak ada baris tagihan</span>') +
            '</span><span class="fw-semibold">Total ' + rupiah(d.total) + '</span></div>' +
            '<div class="text-muted">' + (d.mesin_baru_aktif ? 'mesin hitung baru' : 'rumus lama') + ' · diperbarui otomatis</div>';
    }

    async function ambil(url, form) {
        const params = new URLSearchParams();
        new FormData(form).forEach((nilai, kunci) => {
            if (kunci !== '_token' && kunci !== '_method' && typeof nilai === 'string') params.append(kunci, nilai);
        });
        const res = await fetch(url + '?' + params.toString(), {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        });
        const data = await res.json().catch(() => null);
        if (res.status === 422 && data) {
            const pesan = Object.values(data.errors || {}).flat().join(' ') || data.message;
            return { ok: false, error: pesan, baris: [], total: 0 };
        }
        if (!res.ok || !data) throw new Error('HTTP ' + res.status);
        return data;
    }

    // ---------- live update per form ----------
    const urutan = new WeakMap(); // abaikan respons lama jika pilihan berubah cepat
    async function perbarui(form) {
        const ringkas = form.querySelector('[data-live-tagihan]');
        if (!ringkas) return;
        const ke = (urutan.get(form) || 0) + 1;
        urutan.set(form, ke);
        ringkas.classList.add('opacity-50');
        try {
            const d = await ambil(ringkas.dataset.liveTagihan, form);
            if (urutan.get(form) !== ke) return;
            ringkas.innerHTML = renderRingkas(d);
            const blok = form.querySelector('[data-live-perjalanan]');
            const p = d.ringkasan && d.ringkasan.perjalanan;
            if (blok && d.ok && p) blok.innerHTML = renderPerjalanan(p, true);
        } catch (err) {
            if (urutan.get(form) === ke) ringkas.innerHTML = '<span class="text-danger">Gagal menghitung (' + esc(err.message) + ')</span>';
        } finally {
            if (urutan.get(form) === ke) ringkas.classList.remove('opacity-50');
        }
    }

    const tunda = new WeakMap();
    function jadwalkan(form, ms) {
        clearTimeout(tunda.get(form));
        tunda.set(form, setTimeout(() => perbarui(form), ms));
    }

    document.addEventListener('change', (e) => {
        const form = e.target.closest('form');
        if (form && form.querySelector('[data-live-tagihan]')) jadwalkan(form, 50);
    });
    document.addEventListener('input', (e) => {
        if (e.target.type !== 'number' && e.target.type !== 'text') return;
        const form = e.target.closest('form');
        if (form && form.querySelector('[data-live-tagihan]')) jadwalkan(form, 500);
    });

    // hitung awal: hanya kartu yang terlihat di layar
    document.addEventListener('DOMContentLoaded', () => {
        const forms = Array.from(document.querySelectorAll('[data-live-tagihan]')).map((el) => el.closest('form'));
        if (!('IntersectionObserver' in window)) {
            forms.forEach((f) => perbarui(f));
            return;
        }
        const io = new IntersectionObserver((entri) => {
            entri.forEach((x) => {
                if (x.isIntersecting) {
                    io.unobserve(x.target);
                    perbarui(x.target);
                }
            });
        });
        forms.forEach((f) => io.observe(f));
    });

    // ---------- tombol "Tagihan": rincian lengkap ----------
    document.addEventListener('click', async function (e) {
        const tombol = e.target.closest('[data-pratinjau-tagihan]');
        if (!tombol) return;
        const el = modal();
        const body = el.querySelector('.modal-body');
        body.innerHTML = '<div class="text-center py-4"><div class="spinner-border text-primary" role="status"></div></div>';
        bootstrap.Modal.getOrCreateInstance(el).show();
        try {
            body.innerHTML = render(await ambil(tombol.dataset.pratinjauTagihan, tombol.closest('form')));
        } catch (err) {
            body.innerHTML = '<div class="alert alert-danger mb-0">Rincian gagal dimuat (' + esc(err.message) + '). Coba muat ulang halaman.</div>';
        }
    });
})();
