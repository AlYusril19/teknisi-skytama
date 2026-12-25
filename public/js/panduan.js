/*
 * Halaman Panduan: pencarian langsung (judul, isi, kata kunci, sinonim), sorot kata,
 * ?q= dan #topik yang bisa dibagikan, salin tautan, dan tombol tur.
 * Tidak memakai library; isi panduan ada di config/panduan.php.
 */
(function () {
    'use strict';

    var input = document.getElementById('panduan-cari');
    if (!input) return;

    var sinonim = window.PANDUAN_SINONIM || {};
    var info = document.getElementById('panduan-info');
    var kosong = document.getElementById('panduan-kosong');
    var tombolSalinCari = document.getElementById('panduan-salin-cari');
    var topik = Array.prototype.slice.call(document.querySelectorAll('[data-topik]'));
    var faq = Array.prototype.slice.call(document.querySelectorAll('[data-faq]'));
    var semua = topik.concat(faq);
    var bagian = Array.prototype.slice.call(document.querySelectorAll('[data-kelompok]'));
    var jumlahAwal = info ? info.textContent : '';

    // simpan HTML asli setiap bagian yang boleh disorot
    var sorotan = Array.prototype.slice.call(document.querySelectorAll('[data-sorot]'));
    sorotan.forEach(function (el) { el.dataset.asli = el.innerHTML; });

    // kelompok sinonim: [kunci, ...nilai]
    var grupSinonim = Object.keys(sinonim).map(function (k) { return [k].concat(sinonim[k]); });

    function normal(s) { return (s || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').trim(); }
    function escapeRe(s) { return s.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'); }

    /** Kata yang dicari + sinonimnya (kata yang diketik boleh sebagian, minimal 3 huruf untuk sinonim). */
    function perluas(kata) {
        var hasil = [kata];
        grupSinonim.forEach(function (g) {
            var kena = g.some(function (w) {
                w = normal(w);
                return w === kata || (kata.length >= 3 && w.indexOf(kata) === 0);
            });
            if (kena) hasil = hasil.concat(g.map(normal));
        });
        return hasil.filter(function (w, i, a) { return w && a.indexOf(w) === i; });
    }

    function kembalikan() {
        sorotan.forEach(function (el) { if (el.innerHTML !== el.dataset.asli) el.innerHTML = el.dataset.asli; });
    }

    /** Bungkus kata yang cocok dengan <mark> pada teks (bukan atribut/tag). */
    function sorot(el, re) {
        var walker = document.createTreeWalker(el, NodeFilter.SHOW_TEXT, null);
        var node, daftar = [];
        while ((node = walker.nextNode())) daftar.push(node);
        daftar.forEach(function (n) {
            var teks = n.nodeValue;
            re.lastIndex = 0;
            if (!re.test(teks)) return;
            re.lastIndex = 0;
            var frag = document.createDocumentFragment(), akhir = 0, m;
            while ((m = re.exec(teks))) {
                if (m.index > akhir) frag.appendChild(document.createTextNode(teks.slice(akhir, m.index)));
                var mark = document.createElement('mark');
                mark.textContent = m[0];
                frag.appendChild(mark);
                akhir = m.index + m[0].length;
                if (m[0].length === 0) re.lastIndex++;
            }
            if (akhir < teks.length) frag.appendChild(document.createTextNode(teks.slice(akhir)));
            n.parentNode.replaceChild(frag, n);
        });
    }

    function buka(item, terbuka) {
        var isi = item.querySelector('.accordion-collapse');
        if (!isi || !window.bootstrap) return;
        var c = bootstrap.Collapse.getOrCreateInstance(isi, { toggle: false });
        terbuka ? c.show() : c.hide();
    }

    /** Saran "Maksud Anda" dari kata-kata yang ada di panduan (jarak edit kecil). */
    var kosakata = null;
    function jarak(a, b) {
        if (Math.abs(a.length - b.length) > 2) return 9;
        var d = [];
        for (var i = 0; i <= a.length; i++) { d[i] = [i]; }
        for (var j = 1; j <= b.length; j++) { d[0][j] = j; }
        for (i = 1; i <= a.length; i++) {
            for (j = 1; j <= b.length; j++) {
                d[i][j] = Math.min(d[i - 1][j] + 1, d[i][j - 1] + 1, d[i - 1][j - 1] + (a[i - 1] === b[j - 1] ? 0 : 1));
            }
        }
        return d[a.length][b.length];
    }
    function maksud(kata) {
        if (!kosakata) {
            var set = {};
            semua.forEach(function (el) {
                normal(el.dataset.cari).split(/[^a-z0-9]+/).forEach(function (w) { if (w.length >= 4) set[w] = 1; });
            });
            Object.keys(sinonim).forEach(function (k) { set[normal(k)] = 1; });
            kosakata = Object.keys(set);
        }
        var terbaik = null, nilai = 3;
        kosakata.forEach(function (w) {
            var j = jarak(kata, w);
            if (j < nilai) { nilai = j; terbaik = w; }
        });
        return terbaik;
    }

    // urutan asli untuk dikembalikan saat pencarian dikosongkan
    semua.forEach(function (el, i) { el.dataset.urut = i; });
    function urutAsli() {
        document.querySelectorAll('.accordion').forEach(function (acc) {
            Array.prototype.slice.call(acc.children)
                .sort(function (a, b) { return a.dataset.urut - b.dataset.urut; })
                .forEach(function (el) { acc.appendChild(el); });
        });
    }

    /** Nilai kecocokan: kata asli > sinonim, judul > isi. */
    function nilai(el, kata, grup) {
        var judul = normal((el.querySelector('[data-sorot]') || {}).textContent);
        var hay = normal(el.dataset.cari);
        var n = 0;
        kata.forEach(function (k, i) {
            if (judul.indexOf(k) !== -1) n += 10; else if (hay.indexOf(k) !== -1) n += 4;
            grup[i].forEach(function (w) {
                if (w === k) return;
                if (judul.indexOf(w) !== -1) n += 3; else if (hay.indexOf(w) !== -1) n += 1;
            });
        });
        return n;
    }

    function saring(q, dariKetik) {
        var kata = normal(q).split(/\s+/).filter(function (w) { return w.length >= 2; });
        kembalikan();

        if (!kata.length) {
            semua.forEach(function (el) { el.classList.remove('d-none'); el.dataset.nilai = 0; });
            urutAsli();
            bagian.forEach(function (b) { b.classList.remove('d-none'); });
            kosong.classList.add('d-none');
            if (info) info.textContent = jumlahAwal;
            tombolSalinCari.classList.add('d-none');
            if (dariKetik) semua.forEach(function (el) { buka(el, false); });
            return;
        }

        var grup = kata.map(perluas);
        var cocok = [];
        semua.forEach(function (el) {
            var hay = normal(el.dataset.cari);
            var ok = grup.every(function (alt) { return alt.some(function (w) { return hay.indexOf(w) !== -1; }); });
            el.classList.toggle('d-none', !ok);
            el.dataset.nilai = ok ? nilai(el, kata, grup) : 0;
            if (ok) cocok.push(el);
        });
        // urutkan hasil di tiap kelompok: paling cocok di atas
        document.querySelectorAll('.accordion').forEach(function (acc) {
            Array.prototype.slice.call(acc.children)
                .sort(function (a, b) { return (b.dataset.nilai || 0) - (a.dataset.nilai || 0) || a.dataset.urut - b.dataset.urut; })
                .forEach(function (el) { acc.appendChild(el); });
        });
        cocok.sort(function (a, b) { return b.dataset.nilai - a.dataset.nilai; });
        bagian.forEach(function (b) {
            b.classList.toggle('d-none', !b.querySelector('[data-topik]:not(.d-none), [data-faq]:not(.d-none)'));
        });

        // sorot semua bentuk kata yang dicari, terpanjang dulu
        var pola = [].concat.apply([], grup).sort(function (a, b) { return b.length - a.length; }).map(escapeRe);
        var re = new RegExp('(' + pola.join('|') + ')', 'gi');
        cocok.forEach(function (el) {
            el.querySelectorAll('[data-sorot]').forEach(function (s) { sorot(s, re); });
        });

        var jmlTopik = cocok.filter(function (el) { return el.hasAttribute('data-topik'); }).length;
        var jmlFaq = cocok.length - jmlTopik;
        if (info) {
            info.textContent = cocok.length
                ? jmlTopik + ' topik' + (jmlFaq ? ' dan ' + jmlFaq + ' tanya jawab' : '') + ' cocok dengan “' + q.trim() + '”.'
                : 'Tidak ada yang cocok.';
        }
        tombolSalinCari.classList.remove('d-none');

        kosong.classList.toggle('d-none', cocok.length > 0);
        if (!cocok.length) {
            document.getElementById('panduan-kosong-kata').textContent = q.trim();
            var usul = maksud(kata[kata.length - 1]);
            var p = document.getElementById('panduan-maksud');
            p.classList.toggle('d-none', !usul);
            if (usul) document.getElementById('panduan-maksud-kata').textContent = usul;
        }

        // hasil sedikit = semua dibuka; banyak = hanya yang paling cocok
        cocok.forEach(function (el, i) { buka(el, cocok.length <= 3 || i === 0); });
    }

    function simpanUrl(q) {
        var url = new URL(window.location.href);
        if (q.trim()) url.searchParams.set('q', q.trim()); else url.searchParams.delete('q');
        url.hash = '';
        history.replaceState(null, '', url.pathname + url.search);
    }

    var tunda;
    input.addEventListener('input', function () {
        clearTimeout(tunda);
        saring(input.value, true);
        tunda = setTimeout(function () { simpanUrl(input.value); }, 300);
    });
    input.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') { input.value = ''; saring('', true); simpanUrl(''); }
        if (e.key === 'Enter') {
            e.preventDefault();
            var pertama = document.querySelector('[data-topik]:not(.d-none), [data-faq]:not(.d-none)');
            if (pertama) { buka(pertama, true); pertama.scrollIntoView({ behavior: 'smooth', block: 'start' }); }
        }
    });

    document.getElementById('panduan-reset').addEventListener('click', function () {
        input.value = ''; saring('', true); simpanUrl(''); input.focus();
    });
    document.getElementById('panduan-maksud-kata').addEventListener('click', function (e) {
        e.preventDefault();
        input.value = this.textContent; saring(input.value, true); simpanUrl(input.value);
    });

    // klik saran / daftar kelompok saat pencarian aktif: kosongkan cari dulu agar tujuan terlihat
    document.querySelectorAll('[data-saran-topik], #panduan-kelompok a').forEach(function (a) {
        a.addEventListener('click', function () {
            if (input.value) { input.value = ''; saring('', false); simpanUrl(''); }
        });
    });

    // salin tautan
    function salin(teks, tombol) {
        var selesai = function () {
            var asli = tombol.innerHTML;
            tombol.innerHTML = '<i class="bx bx-check me-1"></i>Tersalin';
            setTimeout(function () { tombol.innerHTML = asli; }, 1500);
        };
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(teks).then(selesai, function () { window.prompt('Salin tautan ini:', teks); });
        } else {
            window.prompt('Salin tautan ini:', teks);
        }
    }
    var dasar = window.location.origin + window.location.pathname;
    document.querySelectorAll('[data-salin]').forEach(function (b) {
        b.addEventListener('click', function () { salin(dasar + '#' + b.dataset.salin, b); });
    });
    tombolSalinCari.addEventListener('click', function () {
        salin(dasar + '?q=' + encodeURIComponent(input.value.trim()), tombolSalinCari);
    });

    // topik yang dibuka masuk ke alamat (#topik) agar bisa dibagikan
    topik.forEach(function (el) {
        var isi = el.querySelector('.accordion-collapse');
        isi.addEventListener('shown.bs.collapse', function () {
            if (!input.value.trim()) history.replaceState(null, '', window.location.pathname + '#' + el.id);
        });
    });

    function bukaHash() {
        var id = decodeURIComponent((window.location.hash || '').slice(1));
        if (!id) return;
        var el = document.getElementById(id);
        if (!el || !el.hasAttribute('data-topik')) return;
        buka(el, true);
        // gulir setelah animasi buka selesai agar posisi tidak bergeser
        setTimeout(function () {
            el.scrollIntoView({ behavior: 'smooth', block: 'start' });
            el.classList.add('pd-sorot');
            setTimeout(function () { el.classList.remove('pd-sorot'); }, 2100);
        }, 450);
    }
    window.addEventListener('hashchange', bukaHash);

    // tombol tur
    document.querySelectorAll('[data-tur]').forEach(function (b) {
        b.addEventListener('click', function () {
            var tur;
            try { tur = JSON.parse(b.dataset.tur); } catch (e) { return; }
            tur.judul = b.dataset.turJudul || '';
            if (window.PanduanTur) window.PanduanTur.jalankan(tur);
        });
    });

    // awal halaman (?q= dari server, atau dari alamat bila halaman disimpan/di-cache)
    if (!input.value) {
        try { input.value = new URLSearchParams(window.location.search).get('q') || ''; } catch (e) { /* browser lama */ }
    }
    if (input.value.trim()) saring(input.value, false);
    // tunggu halaman selesai dimuat: skrip lain (mis. gulir menu aktif) tidak lagi menggeser posisi
    if (document.readyState === 'complete') bukaHash();
    else window.addEventListener('load', function () { setTimeout(bukaHash, 50); });
})();
