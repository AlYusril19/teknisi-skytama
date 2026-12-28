/*
 * Kotak pilihan dengan daftar yang langsung muncul saat diklik (tanpa harus mengetik dulu).
 * - PilihPelanggan: data dari server (Billing), dimuat per halaman saat daftar di-scroll.
 * - PilihDesa: daftar desa sudah ada di halaman, disaring di browser.
 * - LokasiOtomatis: lokasi WO mengikuti alamat pelanggan, bisa diubah.
 * Tanpa library tambahan.
 */
(function () {
    'use strict';

    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    function pasangGaya() {
        if (document.getElementById('gaya-pilih-fsm')) return;
        const st = document.createElement('style');
        st.id = 'gaya-pilih-fsm';
        st.textContent = `
.pilih-wadah{position:relative}
.pilih-panel{position:absolute;top:calc(100% + 4px);left:0;right:0;z-index:1060;background:var(--tm-kartu,var(--bs-body-bg,#fff));border:1px solid rgba(67,89,113,.15);border-radius:.5rem;box-shadow:0 .5rem 1.5rem rgba(67,89,113,.18);max-height:340px;overflow-y:auto;display:none}
.pilih-panel.buka{display:block}
.pilih-kepala{position:sticky;top:0;background:inherit;padding:.45rem .85rem;font-size:.75rem;color:var(--tm-redup,#8592a3);border-bottom:1px solid rgba(67,89,113,.1);z-index:1}
.pilih-item{display:flex;align-items:center;gap:.65rem;padding:.5rem .85rem;cursor:pointer;border-bottom:1px solid rgba(67,89,113,.06)}
.pilih-item:last-child{border-bottom:0}
.pilih-item.aktif,.pilih-item:hover{background:rgba(var(--bs-primary-rgb),.08)}
.pilih-item.sudah{opacity:.55}
.pilih-avatar{flex:0 0 2rem;height:2rem;border-radius:50%;display:flex;align-items:center;justify-content:center;font-weight:600;font-size:.8rem;background:rgba(var(--bs-primary-rgb),.14);color:var(--bs-primary)}
.pilih-isi{flex:1;min-width:0}
.pilih-nama{font-weight:600;font-size:.875rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.pilih-sub{font-size:.75rem;color:var(--tm-redup,#8592a3);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.pilih-kanan{flex:0 0 auto;text-align:right;font-size:.75rem}
.pilih-batang{height:4px;border-radius:2px;background:rgba(var(--bs-primary-rgb),.15);margin-top:.25rem;overflow:hidden}
.pilih-batang>span{display:block;height:100%;background:var(--bs-primary)}
.pilih-info{padding:.75rem .85rem;font-size:.8rem;color:var(--tm-redup,#8592a3);text-align:center}
`;
        document.head.appendChild(st);
    }

    /** Panel dropdown di bawah input + navigasi keyboard. */
    function buatPanel(input, opsi) {
        pasangGaya();
        let wadah = input.closest('.pilih-wadah');
        if (!wadah) {
            wadah = document.createElement('div');
            wadah.className = 'pilih-wadah';
            const induk = input.closest('.input-group') || input;
            induk.parentNode.insertBefore(wadah, induk);
            wadah.appendChild(induk);
        }
        const panel = document.createElement('div');
        panel.className = 'pilih-panel';
        wadah.appendChild(panel);
        input.setAttribute('autocomplete', 'off');

        let aktif = -1;
        const item = () => Array.from(panel.querySelectorAll('.pilih-item'));
        const sorot = (i) => {
            const semua = item();
            if (!semua.length) return;
            aktif = Math.max(0, Math.min(i, semua.length - 1));
            semua.forEach((el, n) => el.classList.toggle('aktif', n === aktif));
            semua[aktif].scrollIntoView({ block: 'nearest' });
        };
        const api = {
            panel,
            buka() { panel.classList.add('buka'); },
            tutup() { panel.classList.remove('buka'); aktif = -1; },
            terbuka: () => panel.classList.contains('buka'),
            resetSorot() { aktif = -1; },
        };

        input.addEventListener('focus', () => opsi.saatBuka());
        input.addEventListener('click', () => { if (!api.terbuka()) opsi.saatBuka(); });
        input.addEventListener('keydown', (e) => {
            if (e.key === 'ArrowDown') { e.preventDefault(); if (!api.terbuka()) opsi.saatBuka(); sorot(aktif + 1); }
            else if (e.key === 'ArrowUp') { e.preventDefault(); sorot(aktif - 1); }
            else if (e.key === 'Enter') {
                e.preventDefault(); // jangan kirim form
                const el = item()[aktif] || (item().length === 1 ? item()[0] : null);
                if (el) el.dispatchEvent(new MouseEvent('mousedown', { bubbles: true, cancelable: true }));
            } else if (e.key === 'Escape') { api.tutup(); }
        });
        // mousedown (bukan click) agar input tidak kehilangan fokus sebelum item terpilih
        panel.addEventListener('mousedown', (e) => {
            e.preventDefault();
            const el = e.target.closest('.pilih-item');
            if (el) opsi.saatPilih(el);
        });
        document.addEventListener('mousedown', (e) => { if (!wadah.contains(e.target)) api.tutup(); });

        return api;
    }

    /**
     * @param {HTMLInputElement} input
     * @param {{url:string, saatPilih:(p:object)=>void, sudahDipilih?:(kode:string)=>boolean, tetapTerbuka?:boolean, minHuruf?:number, pesanGalat?:string}} opsi
     */
    window.PilihPelanggan = function (input, opsi) {
        let q = null, halaman = 0, terakhir = 1, total = 0, memuat = false, urutan = 0, galat = null;
        let data = [];
        let jeda;

        const panel = buatPanel(input, {
            saatBuka() { panel.buka(); if (q !== input.value.trim()) muat(true); else gambar(); },
            saatPilih(el) {
                const p = data[+el.dataset.i];
                if (!p || (opsi.sudahDipilih && opsi.sudahDipilih(p.kode))) return;
                opsi.saatPilih(p);
                if (opsi.tetapTerbuka) gambar(); else { panel.tutup(); input.value = ''; q = null; }
            },
        });

        function gambar() {
            const P = panel.panel;
            if (opsi.minHuruf && input.value.trim().length < opsi.minHuruf) { P.innerHTML = '<div class="pilih-info">Ketik minimal ' + opsi.minHuruf + ' huruf.</div>'; panel.resetSorot(); return; }
            const atas = P.scrollTop;
            let html = '<div class="pilih-kepala">' + (galat ? '' : (q ? 'Hasil "' + esc(q) + '": ' : 'Semua pelanggan: ') + total + (halaman < terakhir ? ' · scroll untuk memuat lagi' : '')) + '</div>';
            if (galat) html += '<div class="pilih-info text-danger">' + esc(galat) + '</div>';
            html += data.map((p, i) => {
                const sudah = opsi.sudahDipilih && opsi.sudahDipilih(p.kode);
                const aktifStatus = (p.status || '').toLowerCase() === 'active' || (p.status || '').toLowerCase() === 'aktif';
                return '<div class="pilih-item' + (sudah ? ' sudah' : '') + '" data-i="' + i + '">' +
                    '<div class="pilih-avatar">' + esc((p.nama || '?').trim().charAt(0).toUpperCase()) + '</div>' +
                    '<div class="pilih-isi"><div class="pilih-nama">' + esc(p.nama) + (p.alias && p.alias !== p.nama ? ' <span class="fw-normal text-muted">(' + esc(p.alias) + ')</span>' : '') + '</div>' +
                    '<div class="pilih-sub">' + esc([p.kode, p.desa, p.telepon].filter(Boolean).join(' · ')) + '</div></div>' +
                    '<div class="pilih-kanan">' + (sudah ? '<span class="text-success">✓ dipilih</span>'
                        : '<span class="badge ' + (aktifStatus ? 'bg-label-success' : 'bg-label-secondary') + '">' + esc(p.status || '-') + '</span>') + '</div></div>';
            }).join('');
            if (memuat) html += '<div class="pilih-info">Memuat...</div>';
            else if (!galat && !data.length) html += '<div class="pilih-info">Tidak ditemukan.</div>';
            else if (halaman >= terakhir && data.length) html += '<div class="pilih-info">— akhir daftar —</div>';
            P.innerHTML = html;
            P.scrollTop = atas;
            panel.resetSorot();
        }

        async function muat(dariAwal) {
            if (opsi.minHuruf && input.value.trim().length < opsi.minHuruf) { q = null; urutan++; data = []; memuat = false; gambar(); return; }
            if (dariAwal) { q = input.value.trim(); halaman = 0; terakhir = 1; data = []; galat = null; panel.panel.scrollTop = 0; }
            if (halaman >= terakhir) return;
            const ke = ++urutan;
            memuat = true; gambar();
            try {
                const res = await fetch(opsi.url + '?q=' + encodeURIComponent(q) + '&page=' + (halaman + 1), { headers: { Accept: 'application/json' } });
                const d = await res.json();
                if (ke !== urutan) return; // sudah ada pencarian yang lebih baru
                if (!d.ok) { galat = d.pesan || 'Gagal memuat pelanggan.'; terakhir = 0; }
                else { data = data.concat(d.data); halaman = d.halaman || halaman + 1; terakhir = d.terakhir || halaman; total = d.total ?? data.length; }
            } catch (e) {
                if (ke !== urutan) return;
                galat = opsi.pesanGalat || 'Billing tidak bisa dihubungi. Gunakan isi manual.';
                terakhir = 0;
            }
            memuat = false; gambar();
        }

        input.addEventListener('input', () => { clearTimeout(jeda); jeda = setTimeout(() => { panel.buka(); muat(true); }, 300); });
        panel.panel.addEventListener('scroll', () => {
            const P = panel.panel;
            if (!memuat && halaman < terakhir && P.scrollTop + P.clientHeight >= P.scrollHeight - 60) muat(false);
        });

        return { segarkan: gambar };
    };

    /**
     * @param {HTMLInputElement} input  input teks bernama "desa" (boleh diketik bebas)
     * @param {{nama:string, jumlah:number}[]} daftar
     * @param {{info?:(nama:string)=>string, saatPilih?:(nama:string)=>void}} opsi
     */
    window.PilihDesa = function (input, daftar, opsi = {}) {
        const maks = Math.max(1, ...daftar.map((d) => d.jumlah || 0));
        let tampil = [];
        const panel = buatPanel(input, {
            saatBuka() { panel.buka(); gambar(''); },
            saatPilih(el) {
                const d = tampil[+el.dataset.i];
                input.value = d.nama;
                input.dispatchEvent(new Event('change', { bubbles: true }));
                panel.tutup();
                if (opsi.saatPilih) opsi.saatPilih(d.nama);
            },
        });

        function gambar(saring) {
            const s = saring.trim().toLowerCase();
            tampil = daftar.filter((d) => !s || d.nama.toLowerCase().includes(s));
            const dipilih = input.value.trim().toLowerCase();
            panel.panel.innerHTML = '<div class="pilih-kepala">' + daftar.length + ' desa dari Billing' + (s ? ' · cocok ' + tampil.length : '') + '</div>' +
                (tampil.length ? tampil.map((d, i) =>
                    '<div class="pilih-item" data-i="' + i + '">' +
                    '<div class="pilih-avatar"><i class="bx bx-map-pin"></i></div>' +
                    '<div class="pilih-isi"><div class="pilih-nama">' + esc(d.nama) + (d.nama.toLowerCase() === dipilih ? ' <span class="text-success">✓</span>' : '') + '</div>' +
                    '<div class="pilih-batang"><span style="width:' + Math.round((d.jumlah || 0) / maks * 100) + '%"></span></div></div>' +
                    '<div class="pilih-kanan">' + (opsi.info ? opsi.info(d.nama) : '') + '<div class="text-muted">' + (d.jumlah || 0) + ' pelanggan</div></div></div>'
                ).join('') : '<div class="pilih-info">Tidak ada desa yang cocok. Nama yang diketik tetap bisa dipakai.</div>');
            panel.resetSorot();
        }

        input.addEventListener('input', () => { panel.buka(); gambar(input.value); });
    };

    /**
     * Lokasi work order (partials/lokasi_wo). Selama tidak diubah, kolom ketik tidak dikirim: server memakai alamat pelanggan.
     * atur({teks, ket}) = alamat yang diikuti; atur({tunggu}) = belum ada, mis. pelanggan belum dipilih;
     * atur({petunjuk, wajib}) = tidak ada alamat, langsung diketik.
     * @param {HTMLElement} el elemen [data-lokasi]
     */
    window.LokasiOtomatis = function (el) {
        const $ = (n) => el.querySelector('[data-lokasi-' + n + ']');
        const input = el.querySelector('input'), batal = $('batal');
        let kini = {}, sendiri = input.value.trim() !== '', salinan = null;

        function gambar() {
            const ikut = !sendiri && !!(kini.teks || kini.tunggu);
            $('auto').hidden = !ikut;
            $('isi').hidden = ikut;
            input.disabled = ikut;
            input.required = !ikut && !!kini.wajib;
            $('teks').textContent = kini.teks || kini.tunggu || '';
            $('teks').classList.toggle('text-muted', !kini.teks);
            $('ket').textContent = kini.teks ? (kini.ket || '') : '';
            $('petunjuk').textContent = kini.teks || kini.tunggu ? '' : (kini.petunjuk || '');
            batal.hidden = !(sendiri && (kini.teks || kini.tunggu));
            batal.textContent = kini.teks ? 'Pakai alamat pelanggan: ' + kini.teks : 'Ikuti alamat pelanggan';
        }
        const ikuti = () => { sendiri = false; salinan = null; input.value = ''; gambar(); };

        $('ubah').addEventListener('click', () => {
            sendiri = true;
            salinan = kini.teks || '';
            input.value = salinan.slice(0, 255);
            gambar();
            input.focus();
        });
        batal.addEventListener('click', ikuti);
        input.addEventListener('input', () => { if (input.value.trim() !== '') { sendiri = true; gambar(); } });

        return {
            atur(baru) {
                // kolom dibuka tapi isinya belum diganti: tetap ikuti pelanggan yang baru
                const belumDiganti = salinan !== null && input.value === salinan.slice(0, 255) && (baru.teks || '') !== salinan;
                kini = baru;
                if (belumDiganti) ikuti(); else gambar();
            },
            ikuti,
        };
    };
})();
