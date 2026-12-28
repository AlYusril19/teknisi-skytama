/**
 * Salinan isian form laporan di HP (localStorage), supaya tidak hilang saat sesi habis, halaman tertutup,
 * unggah gagal, atau kiriman ditolak server. Foto tidak ikut (terlalu besar), teknisi memilih ulang.
 * Konfigurasi: window.IsianLaporan dari teknisi/partials/simpan_isian.blade.php.
 * Semua akses penyimpanan dibungkus try/catch: penyimpanan penuh / diblokir = form berjalan seperti biasa.
 */
(function () {
  'use strict';
  const cfg = window.IsianLaporan;
  if (!cfg || !cfg.user) return;
  const AWALAN = 'isian-laporan:';
  const milik = AWALAN + cfg.user + ':';
  const UMUR = cfg.hari * 86400000;

  const baca = (k) => { try { return JSON.parse(localStorage.getItem(k)); } catch (e) { return null; } };
  const hapus = (k) => { try { localStorage.removeItem(k); } catch (e) { /* abaikan */ } };
  const waktu = (t) => new Date(t).toLocaleString('id-ID', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
  const ringkas = (d) => ((d.isi && d.isi.kolom && d.isi.kolom.keterangan_kegiatan) || '').trim().slice(0, 90);

  // buang salinan yang kedaluwarsa (semua akun di HP ini) dan yang sudah tersimpan di server
  function bersihkan() {
    let kunci = [];
    try { kunci = Object.keys(localStorage).filter((k) => k.startsWith(AWALAN)); } catch (e) { return; }
    kunci.forEach((k) => {
      const d = baca(k);
      if (!d || !d.isi || Date.now() - d.waktu > UMUR || (k.startsWith(milik) && cfg.beres.includes(d.id))) hapus(k);
    });
  }

  // ================================================================ daftar laporan
  function daftar() {
    const wadah = document.getElementById('isian-tertunda');
    let kunci = [];
    try { kunci = Object.keys(localStorage).filter((k) => k.startsWith(milik)); } catch (e) { return; }
    kunci.forEach((k) => {
      const d = baca(k), nama = k.slice(milik.length), id = nama.replace(/^\D+/, '');
      const url = nama === 'baru' ? cfg.urlBaru : nama.startsWith('wo-') ? cfg.urlBaru + '?wo=' + id : cfg.urlEdit.replace('__ID__', id);
      const kotak = document.createElement('div');
      kotak.className = 'alert alert-warning alert-tetap d-flex flex-wrap justify-content-between align-items-center gap-2 py-2';
      const teks = document.createElement('span');
      teks.textContent = 'Isian laporan ' + waktu(d.waktu) + ' belum terkirim' + (ringkas(d) ? ': ' + ringkas(d) : '.');
      const aksi = document.createElement('span');
      aksi.className = 'd-flex gap-2';
      const buang = document.createElement('button');
      buang.type = 'button'; buang.className = 'btn btn-sm btn-outline-secondary'; buang.textContent = 'Hapus';
      buang.addEventListener('click', () => { if (confirm('Hapus isian yang belum terkirim ini?')) { hapus(k); kotak.remove(); } });
      const lanjut = document.createElement('a');
      lanjut.href = url; lanjut.className = 'btn btn-sm btn-warning'; lanjut.textContent = 'Lanjutkan';
      aksi.append(buang, lanjut);
      kotak.append(teks, aksi);
      wadah.appendChild(kotak);
    });
  }

  // ================================================================ form laporan
  const TABEL = { keluar: ['#daftar-barang', '#barang_id', '#btn-tambah-barang'], kembali: ['#daftar-barang-kembali', '#barang_kembali_id', '#btn-tambah-barang-kembali'] };
  const ORANG = { teknisi: ['#daftar-teknisi', '#teknisi_id', '#btn-tambah-teknisi', 'teknisi_ids[]'], helper: ['#daftar-helper', '#helper_id', '#btn-tambah-helper', 'helper_ids[]'] };

  function form() {
    const f = document.getElementById('form-laporan');
    if (!f) return;
    const kunci = milik + cfg.kunci;
    const $ = window.jQuery;
    const satu = (s) => document.querySelector(s);
    const picu = (el, nama) => el.dispatchEvent(new Event(nama, { bubbles: true }));
    // id isian ikut terkirim: server menandainya setelah laporan tersimpan
    const idIsian = document.createElement('input');
    idIsian.type = 'hidden'; idIsian.name = 'isian_id';
    const idBaru = () => Array.from({ length: 4 }, () => Math.random().toString(36).slice(2, 8).padEnd(6, '0')).join('');
    idIsian.value = idBaru();
    f.appendChild(idIsian);

    /** Baris barang rekan tidak disalin: barang itu milik rekan, yang di halaman selalu lebih baru. */
    const barisRekan = (tr) => { const o = tr.querySelector('input[name$="_oleh[]"]'); return !!(o && o.value && o.value !== cfg.pemilik); };
    const nilaiBaris = (tr, akhiran) => { const i = tr.querySelector('input[name' + akhiran + ']'); return i ? i.value : ''; };

    function ambil() {
      const isi = { kolom: {}, cek: {}, barang: {}, orang: {}, jeda: [] };
      Array.from(f.elements).forEach((el) => {
        if (!el.name || el.disabled || ['hidden', 'file', 'submit', 'button'].includes(el.type) || el.closest('#jeda-daftar')) return;
        if (el.type === 'checkbox') isi.cek[el.name] = el.checked; else isi.kolom[el.name] = el.value;
      });
      Object.entries(TABEL).forEach(([k, [tabel]]) => {
        isi.barang[k] = Array.from(document.querySelectorAll(tabel + ' tbody tr')).filter((tr) => !barisRekan(tr)).map((tr) => ({
          id: tr.dataset.barangId, kondisi: tr.dataset.kondisi || 'normal', jumlah: nilaiBaris(tr, '^="jumlah"'),
        }));
      });
      Object.entries(ORANG).forEach(([k, [tabel, , , nama]]) => {
        isi.orang[k] = Array.from(document.querySelectorAll(tabel + ' input[name="' + nama + '"]')).map((i) => i.value);
      });
      document.querySelectorAll('#jeda-daftar [data-jeda]').forEach((b) => {
        const j = {};
        b.querySelectorAll('[data-f]').forEach((i) => { j[i.dataset.f] = i.value; });
        isi.jeda.push(j);
      });
      const alamat = satu('#alamat_ikut_wo'), ts = satu('#tanggal_selesai');
      isi.alamatWo = !!(alamat && !alamat.disabled);
      isi.selesaiDiubah = !!(ts && ts.dataset.diubah === '1');
      isi.foto = satu('#fotos').files.length;
      return isi;
    }

    /** Memakai tombol form yang sudah ada, jadi hitungan, kendaraan rekan, dan jam per orang ikut diperbarui. */
    function pulihkan(isi) {
      const hilang = [];
      const kolom = (nama) => f.elements[nama];
      const atur = (nama) => { const el = kolom(nama); if (el && nama in isi.kolom && el.value !== isi.kolom[nama]) { el.value = isi.kolom[nama]; picu(el, 'change'); } };
      atur('jenis_kegiatan');

      Object.entries(TABEL).forEach(([k, [tabel, pilih, tambah]]) => {
        const tb = satu(tabel + ' tbody'), sel = satu(pilih);
        if (!tb || !sel) return;
        const rekan = Array.from(tb.children).filter(barisRekan);
        tb.replaceChildren();
        (isi.barang[k] || []).forEach((b) => {
          const kondisi = satu(pilih + '_kondisi');
          const nilai = b.kondisi === 'second' && !kondisi ? 'second:' + b.id : b.id;
          if (!Array.from(sel.options).some((o) => o.value === String(nilai))) { hilang.push('barang'); return; }
          sel.value = nilai;
          if (kondisi) kondisi.value = b.kondisi;
          $(tambah).trigger('click');
          $(tb.lastElementChild).find('input[type=number]').val(b.jumlah).trigger('input');
        });
        sel.value = '';
        rekan.forEach((tr) => tb.appendChild(tr));
        // hitung ulang jumlah di tombol Barang (juga saat daftarnya menjadi kosong)
        const total = Array.from(tb.querySelectorAll('input[type=number]')).reduce((n, i) => n + (parseInt(i.value) || 0), 0);
        satu(k === 'keluar' ? '#total-barang' : '#total-barang-kembali').textContent = total;
      });

      Object.entries(ORANG).forEach(([k, [tabel, pilih, tambah, nama]]) => {
        const tb = satu(tabel + ' tbody'), sel = satu(pilih), mau = isi.orang[k] || [];
        if (!tb || !sel) return;
        tb.querySelectorAll('input[name="' + nama + '"]').forEach((i) => { if (!mau.includes(i.value)) $(i.closest('tr')).find('button').trigger('click'); });
        const ada = Array.from(tb.querySelectorAll('input[name="' + nama + '"]')).map((i) => i.value);
        mau.filter((id) => !ada.includes(id)).forEach((id) => {
          if (!Array.from(sel.options).some((o) => o.value === id)) { hilang.push('rekan'); return; }
          sel.value = id;
          $(tambah).trigger('click');
        });
        sel.value = '';
        if (mau.length) { satu('#btn-tambah-rekan').classList.add('d-none'); satu('#pilihan-rekan').classList.remove('d-none'); }
      });

      ['tanggal_kegiatan', 'jam_mulai', 'jam_selesai'].forEach(atur);
      if (isi.selesaiDiubah) atur('tanggal_selesai');
      const ubah = satu('#alamat-ubah');
      if (ubah && !isi.alamatWo) ubah.click();

      document.querySelectorAll('#jeda-daftar [data-jeda-hapus]').forEach((b) => b.click());
      isi.jeda.forEach((j) => {
        const tombol = satu('#jeda-tambah');
        if (!tombol) return;
        tombol.click();
        const b = satu('#jeda-daftar').lastElementChild;
        Object.entries(j).forEach(([n, v]) => { const i = b.querySelector('[data-f="' + n + '"]'); if (i) i.value = v; });
        picu(b.querySelector('[data-f="mulai"]'), 'input');
      });

      // kendaraan rekan & jam per orang dibuat form setelah daftar rekan berubah (MutationObserver)
      return new Promise((ok) => setTimeout(() => {
        const lewati = ['tanggal_selesai'].concat(isi.alamatWo ? ['alamat_kegiatan'] : []);
        const sudahDiisiRekan = (nama) => { const m = /^jam_orang\[([^\]]+)\]/.exec(nama); return !!(m && kolom('jam_orang[' + m[1] + '][tahu]')); };
        // status "Beda jam" rekan yang sudah mengisi jamnya tidak disentuh, supaya jamnya tidak terhapus
        Object.entries(isi.cek).forEach(([nama, nilai]) => {
          const el = kolom(nama);
          if (el && el.checked !== nilai && !sudahDiisiRekan(nama)) { el.checked = nilai; picu(el, 'change'); }
        });
        Object.keys(isi.kolom).forEach((nama) => { if (!lewati.includes(nama)) atur(nama); });
        if (document.activeElement) document.activeElement.blur(); // tombol "Ubah"/"Tambah" memindahkan fokus: tutup papan ketik
        ok([...new Set(hilang)]);
      }, 60));
    }

    function kabar(d, hilang) {
      const a = document.createElement('div');
      a.className = 'alert alert-info alert-tetap small';
      a.id = 'isian-kabar';
      a.setAttribute('role', 'status');
      a.textContent = 'Isian ' + waktu(d.waktu) + ' dipulihkan.' + (d.isi.foto ? ' Pilih ulang ' + d.isi.foto + ' foto.' : '')
        + (hilang.length ? ' Sebagian ' + hilang.join(' dan ') + ' tidak ada lagi di daftar, periksa kembali.' : '');
      f.prepend(a);
    }

    let awal = '', aktif = false, jeda = 0, terkirim = false;
    function simpan() {
      clearTimeout(jeda);
      if (!aktif) return;
      const isi = ambil(), teks = JSON.stringify(isi);
      if (teks === awal) { hapus(kunci); return; }
      try { localStorage.setItem(kunci, JSON.stringify({ id: idIsian.value, waktu: Date.now(), versi: cfg.versi, terkirim, isi })); } catch (e) { /* penuh / diblokir */ }
    }
    const nanti = () => { clearTimeout(jeda); jeda = setTimeout(simpan, 400); };
    ['input', 'change', 'click'].forEach((n) => f.addEventListener(n, nanti));
    window.addEventListener('pagehide', simpan);
    document.addEventListener('visibilitychange', () => { if (document.hidden) simpan(); });
    window.addEventListener('pageshow', () => { terkirim = false; });

    // Post laporan mitra: ingatkan kolom wajib sebelum mengirim, supaya foto tidak perlu dipilih ulang
    document.addEventListener('submit', (e) => {
      if (e.target !== f) return;
      const el = kosong(e.submitter);
      if (el) {
        e.preventDefault(); e.stopImmediatePropagation();
        el[0].setCustomValidity(el[1]);
        el[0].addEventListener('input', () => el[0].setCustomValidity(''), { once: true });
        el[0].addEventListener('change', () => el[0].setCustomValidity(''), { once: true });
        el[0].reportValidity();
        // validasi bawaan browser tidak boleh menahan tombol Draft
        setTimeout(() => el[0].setCustomValidity(''), 4000);
        return;
      }
      terkirim = true;
      simpan();
    }, true);
    function kosong(tombol) {
      if (!tombol || tombol.value !== 'pending' || f.elements.jenis_kegiatan.value !== 'mitra') return null;
      const jenis = satu('#jenis_pekerjaan_mitra'), mobil = satu('#kendaraan_id'), luar = satu('#mitra_luar_nama');
      if (satu('#customer_id').value === 'luar' && luar && !luar.value.trim()) return [luar, 'Tulis nama mitra.'];
      if (jenis && !jenis.value) return [jenis, 'Pilih jenis pekerjaan.'];
      if (mobil && mobil.options.length > 1 && !mobil.value) return [mobil, 'Pilih kendaraan yang Anda pakai.'];
      return null;
    }

    const mulai = () => { aktif = true; };
    const pakai = (d) => { idIsian.value = d.id; return pulihkan(d.isi).then((hilang) => { kabar(d, hilang); mulai(); simpan(); }); };

    awal = JSON.stringify(ambil());
    const d = baca(kunci);
    if (!d) { mulai(); return; }
    // kiriman barusan ditolak, atau laporan/WO yang sama dan belum berubah: langsung pulihkan
    if (cfg.gagal || (cfg.kunci !== 'baru' && d.versi === cfg.versi)) { pakai(d); return; }
    satu('#isian-ringkas').textContent = 'Disimpan ' + waktu(d.waktu) + (ringkas(d) ? ': ' + ringkas(d) : '.');
    satu('#isian-catatan').textContent = cfg.kunci !== 'baru' ? 'Laporan ini sudah berubah sejak isian itu disimpan. Periksa lagi sebelum dikirim.'
      : d.terkirim ? 'Isian ini sempat dikirim tetapi belum ada kabar dari server. Bila laporannya sudah ada di daftar, hapus isian ini.' : 'Foto tidak ikut tersimpan.';
    const modal = new bootstrap.Modal(satu('#modalIsian'));
    satu('#isian-lanjut').addEventListener('click', () => { modal.hide(); pakai(d); }, { once: true });
    satu('#isian-buang').addEventListener('click', () => { hapus(kunci); modal.hide(); mulai(); }, { once: true });
    modal.show();
  }

  bersihkan();
  if (cfg.mode === 'daftar') { daftar(); return; }
  // setelah semua skrip form (DOMContentLoaded & jQuery ready) selesai menyiapkan isian awal
  const siap = () => setTimeout(form, 100);
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', siap); else siap();
})();
