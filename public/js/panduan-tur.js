/*
 * Tur singkat Panduan: menyorot elemen di halaman asli satu per satu.
 * Dimuat di semua halaman (navbar). Tur dimulai dari halaman Panduan; bila halamannya lain,
 * data tur dititipkan di sessionStorage lalu dijalankan setelah halaman tujuan terbuka.
 * Elemen yang tidak ada / tersembunyi (hak akses, data kosong, layar HP) dilewati.
 */
(function () {
    'use strict';
    if (window.PanduanTur) return;

    var KUNCI = 'panduan-tur';
    var gayaDipasang = false;
    var keadaan = null;

    function pasangGaya() {
        if (gayaDipasang) return;
        gayaDipasang = true;
        var css = '' +
            '.pt-lapis{position:fixed;inset:0;z-index:2000;}' +
            '.pt-sorot{position:fixed;z-index:2001;border-radius:8px;box-shadow:0 0 0 4px #696cff,0 0 0 9999px rgba(20,22,40,.55);' +
            'transition:all .25s ease;pointer-events:none;}' +
            '.pt-kartu{position:fixed;z-index:2002;width:320px;max-width:calc(100vw - 24px);background:#fff;color:#566a7f;border-radius:10px;' +
            'box-shadow:0 8px 30px rgba(0,0,0,.25);padding:14px 16px;font-size:.95rem;transition:top .25s ease,left .25s ease;}' +
            '.pt-kartu .pt-judul{font-size:.75rem;text-transform:uppercase;letter-spacing:.03em;color:#8592a3;margin-bottom:4px;padding-right:24px;}' +
            '.pt-kartu .pt-teks{color:#384551;margin-bottom:12px;line-height:1.45;}' +
            '.pt-kartu .pt-tutup{position:absolute;top:6px;right:8px;border:0;background:none;font-size:1.4rem;line-height:1;color:#8592a3;cursor:pointer;}' +
            '.pt-kartu .pt-bawah{display:flex;align-items:center;gap:8px;}' +
            '.pt-kartu .pt-hitung{font-size:.8rem;color:#8592a3;margin-right:auto;}' +
            '@media (max-width:575.98px){.pt-kartu{left:12px!important;right:12px;width:auto;top:auto!important;bottom:12px;}}';
        var s = document.createElement('style');
        s.textContent = css;
        document.head.appendChild(s);
    }

    function terlihat(el) {
        if (!el) return false;
        var r = el.getBoundingClientRect();
        if (r.width < 2 || r.height < 2) return false;
        if (r.right <= 0 || r.left >= window.innerWidth) return false; // menu samping tertutup di HP
        var g = window.getComputedStyle(el);
        return g.visibility !== 'hidden' && g.display !== 'none';
    }

    /** Elemen pertama yang terlihat; submenu sidebar yang tertutup diganti induknya. */
    function cari(sel) {
        var daftar;
        try { daftar = document.querySelectorAll(sel); } catch (e) { return null; }
        for (var i = 0; i < daftar.length; i++) {
            if (terlihat(daftar[i])) return daftar[i];
        }
        for (i = 0; i < daftar.length; i++) {
            var sub = daftar[i].closest('.menu-sub');
            var induk = sub && sub.parentElement ? sub.parentElement.querySelector(':scope > .menu-toggle') : null;
            if (terlihat(induk)) return induk;
        }
        return null;
    }

    function buat(tag, kelas, html) {
        var el = document.createElement(tag);
        if (kelas) el.className = kelas;
        if (html !== undefined) el.innerHTML = html;
        return el;
    }

    function teksAman(s) {
        var d = document.createElement('div');
        d.textContent = s || '';
        return d.innerHTML;
    }

    function tutup() {
        if (!keadaan) return;
        ['lapis', 'sorot', 'kartu'].forEach(function (k) { if (keadaan[k]) keadaan[k].remove(); });
        window.removeEventListener('resize', atur);
        window.removeEventListener('scroll', atur, true);
        document.removeEventListener('keydown', tombol);
        var kembali = keadaan.fokusAwal;
        keadaan = null;
        if (kembali && kembali.focus) kembali.focus();
    }

    function atur() {
        if (!keadaan) return;
        var l = keadaan.langkah[keadaan.i];
        var kartu = keadaan.kartu, sorot = keadaan.sorot;
        if (!l || !l.node) {
            sorot.style.display = 'none';
            kartu.style.top = Math.max(12, window.innerHeight / 2 - kartu.offsetHeight / 2) + 'px';
            kartu.style.left = Math.max(12, window.innerWidth / 2 - kartu.offsetWidth / 2) + 'px';
            return;
        }
        var r = l.node.getBoundingClientRect(), jarak = 6;
        sorot.style.display = 'block';
        sorot.style.top = (r.top - jarak) + 'px';
        sorot.style.left = (r.left - jarak) + 'px';
        sorot.style.width = (r.width + jarak * 2) + 'px';
        sorot.style.height = (r.height + jarak * 2) + 'px';
        if (window.innerWidth < 576) return; // HP: kartu menempel di bawah (CSS)
        var kh = kartu.offsetHeight, kw = kartu.offsetWidth;
        // elemen tinggi (mis. menu samping): kartu di sebelahnya
        if (r.height > window.innerHeight * 0.5) {
            var kanan = r.right + 18, kiri = r.left - kw - 18;
            kartu.style.left = (kanan + kw < window.innerWidth - 8 ? kanan : Math.max(8, kiri)) + 'px';
            kartu.style.top = Math.min(window.innerHeight - kh - 8, Math.max(80, r.top + 40)) + 'px';
            return;
        }
        var top = r.bottom + 14;
        if (top + kh > window.innerHeight - 8) top = r.top - kh - 14;
        if (top < 8) top = Math.min(window.innerHeight - kh - 8, Math.max(8, r.top + 8));
        var left = Math.min(Math.max(8, r.left), window.innerWidth - kw - 8);
        if (r.width > window.innerWidth * 0.6) left = Math.max(8, r.left + 16);
        kartu.style.top = top + 'px';
        kartu.style.left = left + 'px';
    }

    function tampil(i) {
        if (!keadaan) return;
        keadaan.i = i;
        var l = keadaan.langkah[i], n = keadaan.langkah.length;
        var k = keadaan.kartu;
        k.querySelector('.pt-teks').innerHTML = teksAman(l.teks);
        k.querySelector('.pt-hitung').textContent = n > 1 ? (i + 1) + ' / ' + n : '';
        var mundur = k.querySelector('[data-pt="mundur"]'), maju = k.querySelector('[data-pt="maju"]');
        mundur.classList.toggle('d-none', i === 0);
        maju.textContent = i === n - 1 ? 'Selesai' : 'Lanjut';
        if (l.node) {
            var r = l.node.getBoundingClientRect();
            var dalamLayar = r.top >= 70 && r.bottom <= window.innerHeight - 20;
            if (!dalamLayar) l.node.scrollIntoView({ block: 'center', behavior: 'smooth' });
        }
        atur();
        setTimeout(atur, 350);
        maju.focus();
    }

    function tombol(e) {
        if (!keadaan) return;
        if (e.key === 'Escape') { e.preventDefault(); tutup(); }
        else if (e.key === 'ArrowRight') { e.preventDefault(); lanjut(); }
        else if (e.key === 'ArrowLeft' && keadaan.i > 0) { e.preventDefault(); tampil(keadaan.i - 1); }
    }

    function lanjut() {
        if (keadaan.i >= keadaan.langkah.length - 1) tutup(); else tampil(keadaan.i + 1);
    }

    function mulaiDiSini(tur) {
        tutup();
        pasangGaya();
        var langkah = (tur.langkah || []).map(function (l) { return { teks: l.teks, node: cari(l.el) }; })
            .filter(function (l) { return l.node; });
        if (!langkah.length) {
            langkah = [{ teks: 'Bagian yang ingin ditunjukkan tidak tampil di layar ini (bisa karena layar HP, hak akses, atau datanya masih kosong). Silakan baca langkah-langkahnya di halaman Panduan.', node: null }];
        }
        var lapis = buat('div', 'pt-lapis');
        var sorot = buat('div', 'pt-sorot');
        var kartu = buat('div', 'pt-kartu',
            '<button type="button" class="pt-tutup" aria-label="Tutup tur">&times;</button>' +
            '<div class="pt-judul">Tur: ' + teksAman(tur.judul || 'Panduan') + '</div>' +
            '<div class="pt-teks"></div>' +
            '<div class="pt-bawah"><span class="pt-hitung"></span>' +
            '<button type="button" class="btn btn-sm btn-outline-secondary d-none" data-pt="mundur">Kembali</button>' +
            '<button type="button" class="btn btn-sm btn-primary" data-pt="maju">Lanjut</button></div>');
        kartu.setAttribute('role', 'dialog');
        kartu.setAttribute('aria-live', 'polite');
        document.body.appendChild(lapis);
        document.body.appendChild(sorot);
        document.body.appendChild(kartu);
        keadaan = { langkah: langkah, i: 0, lapis: lapis, sorot: sorot, kartu: kartu, fokusAwal: document.activeElement };
        kartu.querySelector('.pt-tutup').addEventListener('click', tutup);
        kartu.querySelector('[data-pt="mundur"]').addEventListener('click', function () { tampil(keadaan.i - 1); });
        kartu.querySelector('[data-pt="maju"]').addEventListener('click', lanjut);
        window.addEventListener('resize', atur);
        window.addEventListener('scroll', atur, true);
        document.addEventListener('keydown', tombol);
        tampil(0);
    }

    function samaHalaman(url) {
        if (!url) return true;
        try { return new URL(url, window.location.href).pathname === window.location.pathname; } catch (e) { return false; }
    }

    window.PanduanTur = {
        /** Jalankan tur: {url, langkah:[{el, teks}], judul}. */
        jalankan: function (tur) {
            if (samaHalaman(tur.url)) { mulaiDiSini(tur); return; }
            try { sessionStorage.setItem(KUNCI, JSON.stringify(tur)); } catch (e) { /* mode privat: buka saja */ }
            window.location.href = tur.url;
        },
        tutup: tutup
    };

    // lanjutan tur dari halaman Panduan
    function cekTitipan() {
        var data;
        try { data = sessionStorage.getItem(KUNCI); } catch (e) { return; }
        if (!data) return;
        try { sessionStorage.removeItem(KUNCI); } catch (e) { /* abaikan */ }
        var tur;
        try { tur = JSON.parse(data); } catch (e) { return; }
        if (!samaHalaman(tur.url)) return; // dialihkan ke halaman lain (mis. tidak berhak): jangan jalan
        setTimeout(function () { mulaiDiSini(tur); }, 400);
    }
    if (document.readyState === 'complete') cekTitipan(); else window.addEventListener('load', cekTitipan);
})();
