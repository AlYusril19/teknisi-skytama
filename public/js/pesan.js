/**
 * Pesan pribadi antar user.
 * - satu komponen untuk popup (pojok kanan bawah, semua halaman) dan halaman /pesan
 * - teks, balas (reply), foto (dikompres di browser: maks 1280 px WebP/JPEG, lalu dikompres ulang di server),
 *   voice note (Opus 16 kbps mono, maks 3 menit)
 * - polling: isi percakapan 3 dtk saat terbuka, daftar 10 dtk, badge 20 dtk; berhenti saat tab tidak aktif
 * - semua teks memakai textContent (tidak ada innerHTML dari input user)
 * API global: Pesan.buka(userId), Pesan.kirimPrivat({penerima_id, laporan_id, isi})
 */
(function () {
  'use strict';

  const cfg = window.AppConfig || {};
  const url = p => (cfg.baseUrl || '') + p;
  const SISI_MAKS = 1280;
  const SUARA_MAKS_DETIK = 180;
  const POLL_THREAD = 3000, POLL_DAFTAR = 10000, POLL_BADGE = 20000;
  const WARNA = ['primary', 'success', 'info', 'warning', 'danger', 'secondary'];

  function el(tag, cls, text) {
    const n = document.createElement(tag);
    if (cls) n.className = cls;
    if (text !== undefined && text !== null) n.textContent = text;
    return n;
  }
  function icon(cls) { return el('i', 'bx ' + cls); }
  function inisial(nama) { return (nama || '?').trim().split(/\s+/).slice(0, 2).map(w => w[0]).join('').toUpperCase(); }
  function avatar(user) {
    const fallback = () => {
      const s = el('span', 'pesan-ava bg-label-' + WARNA[Math.abs(Number(user && user.id) || 0) % WARNA.length], inisial(user && user.name));
      return s;
    };
    if (user && user.photo) {
      const img = el('img', 'pesan-ava');
      img.src = user.photo; img.alt = '';
      img.onerror = function () { this.replaceWith(fallback()); };
      return img;
    }
    return fallback();
  }
  /** Avatar + titik hijau bila user sedang online. */
  function avatarStatus(user) {
    const w = el('span', 'pesan-ava-wrap');
    w.appendChild(avatar(user));
    if (user && user.status && user.status.online) {
      const d = el('span', 'pesan-online'); d.title = 'Online';
      w.appendChild(d);
    }
    return w;
  }

  function mmss(detik) {
    detik = Math.max(0, Math.round(detik || 0));
    return Math.floor(detik / 60) + ':' + String(detik % 60).padStart(2, '0');
  }
  function labelTanggal(iso) {
    if (!iso) return '';
    const d = new Date(iso + 'T00:00:00');
    const hari = new Date(); hari.setHours(0, 0, 0, 0);
    const beda = Math.round((hari - d) / 86400000);
    if (beda === 0) return 'Hari ini';
    if (beda === 1) return 'Kemarin';
    return d.toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
  }
  async function getJson(path) {
    const res = await fetch(url(path), { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
    if (!res.ok) throw new Error(res.status);
    return res.json();
  }
  async function kirimForm(fd) {
    const res = await fetch(url('/pesan'), {
      method: 'POST', body: fd, credentials: 'same-origin',
      headers: { Accept: 'application/json', 'X-CSRF-TOKEN': cfg.csrf, 'X-Requested-With': 'XMLHttpRequest' },
    });
    const data = await res.json().catch(() => ({}));
    if (!res.ok) {
      const pesan = data.message || (data.errors ? Object.values(data.errors)[0][0] : 'Gagal mengirim pesan.');
      throw new Error(pesan);
    }
    return data;
  }

  /** Kompres foto di browser sebelum diunggah (hemat kuota & storage). */
  async function kompresFoto(file) {
    let sumber;
    try {
      sumber = await createImageBitmap(file, { imageOrientation: 'from-image' });
    } catch (e) {
      sumber = await new Promise((ok, gagal) => {
        const img = new Image();
        img.onload = () => ok(img);
        img.onerror = gagal;
        img.src = URL.createObjectURL(file);
      });
    }
    const w = sumber.width || sumber.naturalWidth, h = sumber.height || sumber.naturalHeight;
    const skala = Math.min(1, SISI_MAKS / Math.max(w, h));
    const c = document.createElement('canvas');
    c.width = Math.max(1, Math.round(w * skala));
    c.height = Math.max(1, Math.round(h * skala));
    const ctx = c.getContext('2d');
    ctx.fillStyle = '#fff';
    ctx.fillRect(0, 0, c.width, c.height);
    ctx.drawImage(sumber, 0, 0, c.width, c.height);
    if (sumber.close) sumber.close();
    let hasil = await new Promise(ok => c.toBlob(ok, 'image/webp', 0.6));
    if (!hasil || hasil.type !== 'image/webp') hasil = await new Promise(ok => c.toBlob(ok, 'image/jpeg', 0.65));
    return hasil && hasil.size < file.size ? hasil : file;
  }

  function tipeRekam() {
    if (!window.MediaRecorder) return null;
    const opsi = ['audio/webm;codecs=opus', 'audio/ogg;codecs=opus', 'audio/mp4;codecs=mp4a.40.2', 'audio/mp4', 'audio/webm'];
    return opsi.find(t => MediaRecorder.isTypeSupported && MediaRecorder.isTypeSupported(t)) || '';
  }

  let pemutarAktif = null;

  /** Pemutar voice note sederhana (durasi dari server; webm hasil MediaRecorder sering tanpa durasi). */
  function pemutarSuara(src, durasi) {
    const box = el('div', 'pesan-audio');
    const tombol = el('button'); tombol.type = 'button'; tombol.setAttribute('aria-label', 'Putar pesan suara');
    tombol.appendChild(icon('bx-play'));
    const jalur = el('div', 'jalur'); const isi = el('i'); jalur.appendChild(isi);
    const waktu = el('span', 'durasi', mmss(durasi));
    box.append(tombol, jalur, waktu);
    let audio = null;
    const total = () => (audio && isFinite(audio.duration) && audio.duration > 0 ? audio.duration : durasi || 1);
    function siapkan() {
      if (audio) return audio;
      audio = new Audio(src);
      audio.preload = 'auto';
      audio.addEventListener('timeupdate', () => {
        isi.style.width = Math.min(100, (audio.currentTime / total()) * 100) + '%';
        waktu.textContent = mmss(audio.currentTime);
      });
      audio.addEventListener('ended', () => { tombol.firstChild.className = 'bx bx-play'; isi.style.width = '0'; waktu.textContent = mmss(durasi); });
      audio.addEventListener('pause', () => { tombol.firstChild.className = 'bx bx-play'; });
      audio.addEventListener('play', () => { tombol.firstChild.className = 'bx bx-pause'; });
      return audio;
    }
    tombol.addEventListener('click', () => {
      const a = siapkan();
      if (a.paused) {
        if (pemutarAktif && pemutarAktif !== a) pemutarAktif.pause();
        pemutarAktif = a;
        a.play().catch(() => {});
      } else a.pause();
    });
    jalur.addEventListener('click', e => {
      const a = siapkan();
      const r = jalur.getBoundingClientRect();
      const t = ((e.clientX - r.left) / r.width) * total();
      if (isFinite(t)) a.currentTime = t;
    });
    return box;
  }

  function lightbox(src) {
    const o = el('div', 'pesan-lightbox');
    const img = el('img'); img.src = src; img.alt = 'Foto';
    o.appendChild(img);
    o.addEventListener('click', () => o.remove());
    document.addEventListener('keydown', function esc(e) { if (e.key === 'Escape') { o.remove(); document.removeEventListener('keydown', esc); } });
    document.body.appendChild(o);
  }

  // ===================================================================================

  class PesanApp {
    constructor(root) {
      this.root = root;
      this.mode = root.dataset.mode || 'popup';
      this.lawan = null;        // id user lawan bicara
      this.lastId = 0;
      this.firstId = 0;
      this.lastDate = null;
      this.dibacaLawan = 0;
      this.replyTo = null;
      this.foto = null;         // Blob foto siap kirim
      this.rekam = null;        // {recorder, stream, chunks, mulai, timer}
      this.timerThread = null;
      this.timerDaftar = null;
      this.cariTimer = null;
      this.modeBaru = false;
      this.daftarCache = [];
      this.bangun();
    }

    bangun() {
      const r = this.root;
      r.textContent = '';
      r.dataset.view = 'daftar';

      // ---------- daftar percakapan ----------
      const daftar = el('div', 'pesan-daftar');
      const head = el('div', 'pesan-head');
      const judul = el('h6', 'flex-grow-1', 'Pesan');
      this.tombolBaru = el('button', 'btn btn-sm btn-icon btn-label-primary');
      this.tombolBaru.type = 'button'; this.tombolBaru.title = 'Pesan baru'; this.tombolBaru.setAttribute('aria-label', 'Pesan baru');
      this.tombolBaru.appendChild(icon('bx-edit'));
      head.append(judul, this.tombolBaru);
      if (this.mode === 'popup') {
        const halaman = el('a', 'btn btn-sm btn-icon btn-text-secondary');
        halaman.href = url('/pesan'); halaman.title = 'Buka halaman pesan'; halaman.setAttribute('aria-label', 'Buka halaman pesan');
        halaman.appendChild(icon('bx-expand-alt'));
        const tutup = el('button', 'btn-close ms-1'); tutup.type = 'button'; tutup.setAttribute('aria-label', 'Tutup');
        tutup.addEventListener('click', () => Pesan.tutupPopup());
        head.append(halaman, tutup);
      }
      const cari = el('div', 'pesan-cari');
      this.inputCari = el('input', 'form-control form-control-sm');
      this.inputCari.type = 'search'; this.inputCari.placeholder = 'Cari percakapan...'; this.inputCari.setAttribute('aria-label', 'Cari');
      cari.appendChild(this.inputCari);
      this.list = el('div', 'pesan-list');
      daftar.append(head, cari, this.list);

      // ---------- isi percakapan ----------
      const thread = el('div', 'pesan-thread');
      const th = el('div', 'pesan-head');
      const kembali = el('button', 'btn btn-sm btn-icon btn-text-secondary'); kembali.type = 'button'; kembali.setAttribute('aria-label', 'Kembali');
      kembali.appendChild(icon('bx-arrow-back'));
      kembali.addEventListener('click', () => this.keDaftar());
      this.thAva = el('span');
      const thTeks = el('div', 'flex-grow-1 min-w-0');
      this.thNama = el('div', 'pesan-nama text-truncate', '');
      this.thRole = el('small', 'text-muted text-truncate', '');
      thTeks.append(this.thNama, this.thRole);
      th.append(kembali, this.thAva, thTeks);
      if (this.mode === 'popup') {
        const tutup = el('button', 'btn-close'); tutup.type = 'button'; tutup.setAttribute('aria-label', 'Tutup');
        tutup.addEventListener('click', () => Pesan.tutupPopup());
        th.appendChild(tutup);
      }
      this.body = el('div', 'pesan-body');
      this.lebih = el('div', 'pesan-lebih d-none');
      const tombolLebih = el('button', 'btn btn-xs btn-sm btn-label-secondary rounded-pill', 'Muat pesan sebelumnya');
      tombolLebih.type = 'button';
      tombolLebih.addEventListener('click', () => this.muatLama());
      this.lebih.appendChild(tombolLebih);
      this.pesanEl = el('div');
      this.body.append(this.lebih, this.pesanEl);

      const kaki = el('div', 'pesan-kaki');
      this.barBalas = el('div', 'pesan-bar d-none');
      this.barFoto = el('div', 'pesan-bar d-none');
      this.info = el('div', 'small text-danger px-1 mb-1 d-none');
      this.form = el('form', 'pesan-form');
      this.form.autocomplete = 'off';
      this.tombolFoto = el('button', 'btn btn-icon btn-text-secondary'); this.tombolFoto.type = 'button';
      this.tombolFoto.title = 'Kirim foto'; this.tombolFoto.setAttribute('aria-label', 'Kirim foto');
      this.tombolFoto.appendChild(icon('bx-image-add'));
      this.inputFile = el('input'); this.inputFile.type = 'file'; this.inputFile.accept = 'image/*'; this.inputFile.hidden = true;
      // kamera: di HP langsung membuka kamera belakang; di laptop memakai webcam (lihat bukaKamera)
      this.tombolKamera = el('button', 'btn btn-icon btn-text-secondary'); this.tombolKamera.type = 'button';
      this.tombolKamera.title = 'Ambil foto dengan kamera'; this.tombolKamera.setAttribute('aria-label', 'Ambil foto dengan kamera');
      this.tombolKamera.appendChild(icon('bx-camera'));
      this.inputKamera = el('input'); this.inputKamera.type = 'file'; this.inputKamera.accept = 'image/*';
      this.inputKamera.setAttribute('capture', 'environment'); this.inputKamera.hidden = true;
      this.input = el('textarea', 'form-control'); this.input.rows = 1; this.input.maxLength = 4000;
      this.input.placeholder = 'Tulis pesan...'; this.input.setAttribute('aria-label', 'Tulis pesan');
      this.tombolKirim = el('button', 'btn btn-icon btn-primary'); this.tombolKirim.type = 'submit';
      this.tombolKirim.setAttribute('aria-label', 'Kirim');
      this.tombolKirim.appendChild(icon('bxs-send'));
      this.tombolRekam = el('button', 'btn btn-icon btn-label-primary'); this.tombolRekam.type = 'button';
      this.tombolRekam.title = 'Rekam pesan suara'; this.tombolRekam.setAttribute('aria-label', 'Rekam pesan suara');
      this.tombolRekam.appendChild(icon('bx-microphone'));
      this.tombolPenting = el('button', 'btn btn-icon btn-text-secondary'); this.tombolPenting.type = 'button';
      this.tombolPenting.setAttribute('aria-pressed', 'false');
      this.tombolPenting.title = 'Tandai penting (penerima juga dikabari lewat Telegram)';
      this.tombolPenting.setAttribute('aria-label', 'Tandai pesan penting');
      this.tombolPenting.appendChild(icon('bx-error-circle'));
      this.penting = false;
      this.form.append(this.tombolKamera, this.tombolFoto, this.tombolPenting, this.inputFile, this.inputKamera, this.input, this.tombolRekam, this.tombolKirim);
      this.barRekam = el('div', 'pesan-rekam d-none');
      kaki.append(this.info, this.barBalas, this.barFoto, this.form, this.barRekam);
      this.kaki = kaki;

      thread.append(th, this.body, kaki);
      r.append(daftar, thread);
      this.kosongThread();

      // ---------- event ----------
      this.tombolBaru.addEventListener('click', () => (this.modeBaru ? this.selesaiBaru() : this.mulaiBaru()));
      this.inputCari.addEventListener('input', () => {
        clearTimeout(this.cariTimer);
        this.cariTimer = setTimeout(() => (this.modeBaru ? this.muatKontak() : this.renderDaftar()), 250);
      });
      this.form.addEventListener('submit', e => { e.preventDefault(); this.kirimTeks(); });
      this.input.addEventListener('keydown', e => {
        if (e.key === 'Enter' && !e.shiftKey && !e.isComposing && window.matchMedia('(hover: hover)').matches) {
          e.preventDefault(); this.kirimTeks();
        }
      });
      this.input.addEventListener('input', () => { this.ukurInput(); this.aturTombol(); });
      this.tombolFoto.addEventListener('click', () => this.inputFile.click());
      this.tombolPenting.addEventListener('click', () => this.aturPenting(!this.penting));
      this.inputFile.addEventListener('change', () => { const f = this.inputFile.files[0]; this.inputFile.value = ''; this.pilihFoto(f); });
      this.inputKamera.addEventListener('change', () => { const f = this.inputKamera.files[0]; this.inputKamera.value = ''; this.pilihFoto(f); });
      this.tombolKamera.addEventListener('click', () => this.bukaKamera());
      this.tombolRekam.addEventListener('click', () => this.mulaiRekam());
      this.body.addEventListener('click', e => {
        const b = e.target.closest('.pesan-balas');
        if (b) this.balas(Number(b.dataset.id));
        const k = e.target.closest('.pesan-kutip');
        if (k) this.lompat(k.dataset.id);
        const f = e.target.closest('.pesan-foto');
        if (f) lightbox(f.src);
      });
      this.aturTombol();
    }

    // ---------------- daftar ----------------
    async muatDaftar() {
      try {
        const data = await getJson('/pesan/daftar');
        this.daftarCache = data.percakapan || [];
        Pesan.setBadge(data.belum || 0);
        if (!this.modeBaru) this.renderDaftar();
      } catch (e) { /* diamkan, coba lagi di polling berikut */ }
    }

    renderDaftar() {
      const q = this.inputCari.value.trim().toLowerCase();
      const items = this.daftarCache.filter(p => !q || (p.user.name || '').toLowerCase().includes(q));
      this.list.textContent = '';
      if (!items.length) {
        const k = el('div', 'pesan-kosong');
        k.append(el('div', 'mb-2', q ? 'Tidak ada percakapan yang cocok.' : 'Belum ada percakapan.'));
        const b = el('button', 'btn btn-sm btn-primary', 'Mulai pesan baru'); b.type = 'button';
        b.addEventListener('click', () => this.mulaiBaru());
        k.appendChild(b);
        this.list.appendChild(k);
        return;
      }
      items.forEach(p => {
        const b = el('button', 'pesan-item' + (p.belum ? ' belum' : '') + (p.user.id === this.lawan ? ' aktif' : ''));
        b.type = 'button';
        const teks = el('div', 'min-w-0');
        const atas = el('div', 'd-flex justify-content-between gap-2');
        atas.append(el('span', 'fw-semibold text-truncate', p.user.name), el('span', 'pesan-waktu flex-shrink-0', p.waktu));
        const bawah = el('div', 'd-flex justify-content-between gap-2 align-items-center');
        bawah.append(el('div', 'pesan-prev', p.terakhir || ''));
        if (p.belum) bawah.append(el('span', 'badge rounded-pill bg-primary flex-shrink-0', String(p.belum)));
        teks.append(atas, bawah);
        b.append(avatarStatus(p.user), teks);
        b.addEventListener('click', () => this.buka(p.user.id));
        this.list.appendChild(b);
      });
    }

    async mulaiBaru() {
      this.modeBaru = true;
      this.inputCari.placeholder = 'Cari nama user...';
      this.inputCari.value = '';
      this.inputCari.focus();
      const head = this.root.querySelector('.pesan-daftar h6');
      head.textContent = 'Pesan baru';
      this.tombolBaru.querySelector('i').className = 'bx bx-x';
      this.tombolBaru.title = 'Batal';
      await this.muatKontak();
    }

    selesaiBaru() {
      this.modeBaru = false;
      this.inputCari.placeholder = 'Cari percakapan...';
      this.inputCari.value = '';
      this.root.querySelector('.pesan-daftar h6').textContent = 'Pesan';
      this.tombolBaru.querySelector('i').className = 'bx bx-edit';
      this.tombolBaru.title = 'Pesan baru';
      this.renderDaftar();
    }

    async muatKontak() {
      const q = this.inputCari.value.trim();
      try {
        const data = await getJson('/pesan/kontak?q=' + encodeURIComponent(q));
        this.list.textContent = '';
        if (!data.length) { this.list.appendChild(el('div', 'pesan-kosong', 'User tidak ditemukan.')); return; }
        data.forEach(u => {
          const b = el('button', 'pesan-item'); b.type = 'button';
          const teks = el('div', 'min-w-0');
          const online = u.status && u.status.online;
          teks.append(el('div', 'fw-semibold text-truncate', u.name), el('div', 'pesan-prev', (u.role || '') + (online ? ' · Online' : '')));
          b.append(avatarStatus(u), teks);
          b.addEventListener('click', () => { this.selesaiBaru(); this.buka(u.id); });
          this.list.appendChild(b);
        });
      } catch (e) {
        this.list.textContent = '';
        this.list.appendChild(el('div', 'pesan-kosong', 'Gagal memuat daftar user.'));
      }
    }

    // ---------------- percakapan ----------------
    kosongThread() {
      this.thAva.textContent = '';
      this.thNama.textContent = 'Pilih percakapan';
      this.thRole.textContent = '';
      this.pesanEl.textContent = '';
      this.pesanEl.appendChild(el('div', 'pesan-kosong', 'Pilih percakapan di kiri, atau mulai pesan baru.'));
      this.kaki.classList.add('d-none');
    }

    keDaftar() {
      this.root.dataset.view = 'daftar';
      this.berhentiThread();
      this.batalRekam();
      this.lawan = null;
      if (this.mode === 'page') {
        this.kosongThread();
        history.replaceState(null, '', url('/pesan'));
      }
      this.muatDaftar();
    }

    async buka(userId) {
      userId = Number(userId);
      if (!userId) return;
      if (this.lawan !== userId) this.batalRekam();
      this.lawan = userId;
      this.thUser = null; this.thStatus = null;
      this.lastId = 0; this.firstId = 0; this.lastDate = null; this.dibacaLawan = 0;
      this.batalBalas(); this.batalFoto(); this.setInfo(''); this.aturPenting(false);
      this.root.dataset.view = 'thread';
      this.pesanEl.textContent = '';
      this.pesanEl.appendChild(el('div', 'pesan-kosong', 'Memuat...'));
      this.kaki.classList.remove('d-none');
      if (this.mode === 'page') history.replaceState(null, '', url('/pesan?dengan=' + userId));
      this.list.querySelectorAll('.pesan-item').forEach(n => n.classList.remove('aktif'));
      try {
        const data = await getJson('/pesan/dengan/' + userId);
        if (this.lawan !== userId) return;
        this.thUser = data.user;
        this.thNama.textContent = data.user.name;
        this.aturStatus(data.status || data.user.status);
        this.pesanEl.textContent = '';
        this.dibacaLawan = data.dibaca_lawan || 0;
        this.lebih.classList.toggle('d-none', !data.ada_lagi);
        if (!data.pesan.length) this.pesanEl.appendChild(el('div', 'pesan-kosong pesan-sapa', 'Belum ada pesan. Kirim pesan pertama Anda.'));
        this.tambah(data.pesan);
        this.gulirBawah();
        this.kaki.classList.toggle('d-none', !data.bisa_kirim);
        if (!data.bisa_kirim) this.setInfo('User ini tidak bisa menerima pesan (akun nonaktif).');
        if (window.matchMedia('(hover: hover)').matches) this.input.focus();
        this.mulaiThread();
        this.muatDaftar();
      } catch (e) {
        this.pesanEl.textContent = '';
        this.pesanEl.appendChild(el('div', 'pesan-kosong', 'Gagal memuat percakapan.'));
      }
    }

    async muatBaru() {
      if (!this.lawan || document.hidden) return;
      const lawan = this.lawan;
      try {
        const data = await getJson('/pesan/dengan/' + lawan + '?after=' + this.lastId);
        if (this.lawan !== lawan) return;
        const dekat = this.dekatBawah();
        if (data.pesan.length) { this.tambah(data.pesan); if (dekat) this.gulirBawah(true); }
        if (data.status) this.aturStatus(data.status);
        if (data.dibaca_lawan !== this.dibacaLawan) { this.dibacaLawan = data.dibaca_lawan; this.tandaBaca(); }
      } catch (e) { /* coba lagi */ }
    }

    async muatLama() {
      if (!this.lawan || !this.firstId) return;
      const tinggiLama = this.body.scrollHeight;
      try {
        const data = await getJson('/pesan/dengan/' + this.lawan + '?before=' + this.firstId);
        const potongan = document.createDocumentFragment();
        let tanggal = null;
        data.pesan.forEach(m => {
          if (m.date !== tanggal) { tanggal = m.date; potongan.appendChild(this.pemisah(m.date)); }
          potongan.appendChild(this.bubble(m));
        });
        // hapus pemisah tanggal pertama yang sekarang dobel
        const pertama = this.pesanEl.firstElementChild;
        if (pertama && pertama.classList.contains('pesan-tanggal') && pertama.dataset.date === tanggal) pertama.remove();
        this.pesanEl.prepend(potongan);
        if (data.pesan.length) this.firstId = data.pesan[0].id;
        this.lebih.classList.toggle('d-none', !data.ada_lagi);
        this.body.scrollTop = this.body.scrollHeight - tinggiLama;
      } catch (e) { /* abaikan */ }
    }

    /** Baris di bawah nama: "Online" (hijau) atau "Terakhir online ...", lalu role. */
    aturStatus(status) {
      if (!this.thUser) return;
      const kunci = JSON.stringify(status || {});
      if (this.thStatus === kunci) return;
      this.thStatus = kunci;
      this.thUser.status = status;
      this.thAva.textContent = '';
      this.thAva.appendChild(avatarStatus(this.thUser));
      this.thRole.textContent = '';
      const online = status && status.online;
      this.thRole.appendChild(el('span', online ? 'text-success fw-semibold' : '', status ? status.label : ''));
      if (this.thUser.role) this.thRole.appendChild(document.createTextNode((status ? ' · ' : '') + this.thUser.role));
    }

    pemisah(date) {
      const d = el('div', 'pesan-tanggal'); d.dataset.date = date;
      d.appendChild(el('span', null, labelTanggal(date)));
      return d;
    }

    tambah(list) {
      const sapa = this.pesanEl.querySelector('.pesan-sapa');
      list.forEach(m => {
        if (this.pesanEl.querySelector('.pesan-row[data-id="' + m.id + '"]')) return;
        if (sapa) sapa.remove();
        if (m.date !== this.lastDate) { this.lastDate = m.date; this.pesanEl.appendChild(this.pemisah(m.date)); }
        this.pesanEl.appendChild(this.bubble(m));
        this.lastId = Math.max(this.lastId, m.id);
        if (!this.firstId || m.id < this.firstId) this.firstId = m.id;
      });
      this.tandaBaca();
    }

    bubble(m) {
      const row = el('div', 'pesan-row' + (m.is_me ? ' saya' : '') + (m.pending ? ' kirim' : ''));
      row.dataset.id = m.id;
      const b = el('div', 'pesan-bubble');
      if (m.laporan) {
        const a = el('a', 'pesan-laporan'); a.href = m.laporan.url;
        a.append(icon('bx-lock-alt'), document.createTextNode(' Private · ' + m.laporan.judul));
        b.appendChild(a);
      }
      if (m.penting) {
        const t = el('div', 'pesan-penting');
        t.append(icon('bx-error-circle'), document.createTextNode(' Penting'));
        b.appendChild(t);
      }
      if (m.reply_to) {
        const k = el('div', 'pesan-kutip', (m.reply_to.is_me ? 'Anda: ' : '') + m.reply_to.ringkas);
        k.dataset.id = m.reply_to.id;
        b.appendChild(k);
      }
      if (m.jenis === 'foto' && m.lampiran) {
        const img = el('img', 'pesan-foto'); img.src = m.lampiran; img.loading = 'lazy'; img.alt = 'Foto';
        b.appendChild(img);
      }
      if (m.jenis === 'suara' && m.lampiran) b.appendChild(pemutarSuara(m.lampiran, m.durasi));
      if (m.isi) b.appendChild(el('div', 'pesan-teks' + (m.jenis !== 'teks' ? ' mt-1' : ''), m.isi));
      const meta = el('div', 'pesan-meta');
      meta.appendChild(el('span', null, m.time || ''));
      if (m.is_me) {
        const st = icon(m.pending ? 'bx-time-five' : 'bx-check');
        st.classList.add('pesan-status');
        meta.appendChild(st);
      }
      b.appendChild(meta);
      if (!m.pending) {
        const balas = el('button', 'pesan-balas'); balas.type = 'button'; balas.dataset.id = m.id;
        balas.title = 'Balas'; balas.setAttribute('aria-label', 'Balas pesan ini');
        balas.appendChild(icon('bx-reply'));
        b.appendChild(balas);
      }
      row.appendChild(b);
      row._data = m;
      return row;
    }

    tandaBaca() {
      this.pesanEl.querySelectorAll('.pesan-row.saya').forEach(r => {
        const st = r.querySelector('.pesan-status');
        const id = Number(r.dataset.id);
        if (!st || !id) return;
        const dibaca = id <= this.dibacaLawan;
        st.className = 'bx pesan-status ' + (dibaca ? 'bx-check-double dibaca' : 'bx-check');
        st.title = dibaca ? 'Dibaca' : 'Terkirim';
      });
    }

    lompat(id) {
      const r = this.pesanEl.querySelector('.pesan-row[data-id="' + id + '"]');
      if (!r) return;
      r.scrollIntoView({ behavior: 'smooth', block: 'center' });
      r.classList.remove('sorot'); void r.offsetWidth; r.classList.add('sorot');
    }

    dekatBawah() { return this.body.scrollHeight - this.body.scrollTop - this.body.clientHeight < 120; }
    gulirBawah(halus) { this.body.scrollTo({ top: this.body.scrollHeight, behavior: halus ? 'smooth' : 'auto' }); }

    mulaiThread() { this.berhentiThread(); this.timerThread = setInterval(() => this.muatBaru(), POLL_THREAD); }
    berhentiThread() { clearInterval(this.timerThread); this.timerThread = null; }
    mulaiDaftar() {
      clearInterval(this.timerDaftar);
      this.timerDaftar = setInterval(() => { if (!document.hidden && !this.modeBaru) this.muatDaftar(); }, POLL_DAFTAR);
    }
    berhenti() { this.berhentiThread(); clearInterval(this.timerDaftar); this.timerDaftar = null; }

    // ---------------- menyusun pesan ----------------
    setInfo(teks) { this.info.textContent = teks; this.info.classList.toggle('d-none', !teks); }

    ukurInput() {
      this.input.style.height = 'auto';
      this.input.style.height = Math.min(120, this.input.scrollHeight + 2) + 'px';
    }

    aturTombol() {
      const ada = this.input.value.trim() !== '' || !!this.foto;
      this.tombolKirim.classList.toggle('d-none', !ada);
      this.tombolRekam.classList.toggle('d-none', ada || tipeRekam() === null);
    }

    /** Pesan biasa hanya muncul di aplikasi; yang ditandai penting juga dikirim ke Telegram penerima. */
    aturPenting(nyala) {
      this.penting = !!nyala;
      this.tombolPenting.className = 'btn btn-icon ' + (this.penting ? 'btn-warning' : 'btn-text-secondary');
      this.tombolPenting.setAttribute('aria-pressed', this.penting ? 'true' : 'false');
      this.input.placeholder = this.penting ? 'Pesan penting (dikabari juga lewat Telegram)...' : 'Tulis pesan...';
    }

    balas(id) {
      const row = this.pesanEl.querySelector('.pesan-row[data-id="' + id + '"]');
      if (!row || !row._data) return;
      const m = row._data;
      const ringkas = m.jenis === 'foto' ? '📷 Foto' + (m.isi ? ': ' + m.isi : '') : m.jenis === 'suara' ? '🎤 Pesan suara' : m.isi;
      this.replyTo = { id: m.id, is_me: m.is_me, ringkas: (ringkas || '').slice(0, 120) };
      this.barBalas.textContent = '';
      const teks = el('div', 'min-w-0');
      teks.append(el('div', 'fw-semibold text-primary', m.is_me ? 'Membalas pesan Anda' : 'Membalas ' + this.thNama.textContent), el('div', 'text-truncate', this.replyTo.ringkas));
      const x = el('button', 'btn-close btn-sm'); x.type = 'button'; x.setAttribute('aria-label', 'Batal membalas');
      x.addEventListener('click', () => this.batalBalas());
      this.barBalas.append(icon('bx-reply text-primary'), teks, x);
      this.barBalas.classList.remove('d-none');
      this.input.focus();
    }
    batalBalas() { this.replyTo = null; this.barBalas.classList.add('d-none'); this.barBalas.textContent = ''; }

    /** HP / tablet: input capture (kamera bawaan). Laptop: webcam lewat getUserMedia; gagal → pilih file. */
    async bukaKamera() {
      if (window.matchMedia('(pointer: coarse)').matches || !navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
        this.inputKamera.click();
        return;
      }
      let stream;
      try {
        stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment', width: { ideal: 1280 } }, audio: false });
      } catch (e) {
        this.setInfo('Kamera tidak bisa dibuka (izin ditolak / tidak ada kamera). Pilih foto dari file.');
        this.inputFile.click();
        return;
      }
      const o = el('div', 'pesan-kamera');
      o.setAttribute('role', 'dialog'); o.setAttribute('aria-label', 'Kamera');
      const video = el('video'); video.autoplay = true; video.playsInline = true; video.muted = true; video.srcObject = stream;
      const bar = el('div', 'pesan-kamera-bar');
      const batal = el('button', 'btn btn-label-secondary', 'Batal'); batal.type = 'button';
      const jepret = el('button', 'btn btn-primary'); jepret.type = 'button';
      jepret.append(icon('bx-camera'), document.createTextNode(' Ambil foto'));
      bar.append(batal, jepret);
      o.append(video, bar);
      document.body.appendChild(o);
      const tutup = () => { stream.getTracks().forEach(t => t.stop()); o.remove(); document.removeEventListener('keydown', esc); };
      const esc = e => { if (e.key === 'Escape') { e.stopPropagation(); tutup(); } };
      document.addEventListener('keydown', esc);
      batal.addEventListener('click', tutup);
      jepret.addEventListener('click', () => {
        const c = document.createElement('canvas');
        c.width = video.videoWidth || 1280; c.height = video.videoHeight || 720;
        c.getContext('2d').drawImage(video, 0, 0, c.width, c.height);
        c.toBlob(b => { tutup(); if (b) this.pilihFoto(new File([b], 'kamera.jpg', { type: 'image/jpeg' })); }, 'image/jpeg', 0.9);
      });
      jepret.focus();
    }

    async pilihFoto(file) {
      if (!file) return;
      if (!file.type.startsWith('image/')) { this.setInfo('Pilih file gambar.'); return; }
      this.setInfo('');
      this.barFoto.textContent = '';
      this.barFoto.append(el('span', 'spinner-border spinner-border-sm'), el('div', 'min-w-0', 'Mengompres foto...'));
      this.barFoto.classList.remove('d-none');
      try {
        this.foto = await kompresFoto(file);
      } catch (e) {
        this.foto = file; // browser tidak bisa membaca (mis. HEIC di desktop): server yang mengompres/menolak
      }
      const img = el('img'); img.src = URL.createObjectURL(this.foto); img.alt = 'Pratinjau';
      const teks = el('div', 'min-w-0');
      teks.append(el('div', 'fw-semibold', 'Foto siap dikirim'), el('div', 'text-muted', Math.max(1, Math.round(this.foto.size / 1024)) + ' KB · tambahkan keterangan bila perlu'));
      const x = el('button', 'btn-close btn-sm'); x.type = 'button'; x.setAttribute('aria-label', 'Batal kirim foto');
      x.addEventListener('click', () => this.batalFoto());
      this.barFoto.textContent = '';
      this.barFoto.append(img, teks, x);
      this.aturTombol();
      this.input.focus();
    }
    batalFoto() { this.foto = null; this.barFoto.classList.add('d-none'); this.barFoto.textContent = ''; this.aturTombol(); }

    sekarang() {
      const d = new Date(), p = n => String(n).padStart(2, '0');
      return { time: p(d.getHours()) + ':' + p(d.getMinutes()), date: d.getFullYear() + '-' + p(d.getMonth() + 1) + '-' + p(d.getDate()) };
    }

    async kirimTeks() {
      const isi = this.input.value.trim();
      if ((!isi && !this.foto) || !this.lawan) return;
      const fd = new FormData();
      fd.append('penerima_id', this.lawan);
      if (isi) fd.append('isi', isi);
      if (this.replyTo) fd.append('reply_to_id', this.replyTo.id);
      if (this.penting) fd.append('penting', '1');
      const foto = this.foto;
      if (foto) fd.append('foto', foto, 'foto.' + (foto.type === 'image/webp' ? 'webp' : 'jpg'));
      const sementara = {
        id: 'tmp-' + Date.now(), is_me: true, pending: true, jenis: foto ? 'foto' : 'teks', isi: isi || null,
        lampiran: foto ? URL.createObjectURL(foto) : null, reply_to: this.replyTo, penting: this.penting, ...this.sekarang(),
      };
      this.aturPenting(false);
      this.input.value = ''; this.ukurInput();
      this.batalBalas(); this.batalFoto();
      await this.kirim(fd, sementara, () => { this.input.value = isi; this.ukurInput(); this.aturTombol(); });
    }

    async kirim(fd, sementara, kembalikan) {
      this.setInfo('');
      const sapa = this.pesanEl.querySelector('.pesan-sapa'); if (sapa) sapa.remove();
      if (sementara.date !== this.lastDate) { this.lastDate = sementara.date; this.pesanEl.appendChild(this.pemisah(sementara.date)); }
      const row = this.bubble(sementara);
      this.pesanEl.appendChild(row);
      this.gulirBawah(true);
      try {
        const data = await kirimForm(fd);
        if (this.pesanEl.querySelector('.pesan-row[data-id="' + data.pesan.id + '"]')) row.remove();
        else row.replaceWith(this.bubble(data.pesan));
        this.lastId = Math.max(this.lastId, data.pesan.id);
        this.tandaBaca();
        this.muatDaftar();
      } catch (e) {
        row.classList.add('gagal');
        const st = row.querySelector('.pesan-status'); if (st) { st.className = 'bx bx-error-circle pesan-status'; st.title = 'Gagal terkirim'; }
        this.setInfo(e.message || 'Gagal mengirim pesan.');
        if (kembalikan) kembalikan();
        setTimeout(() => row.remove(), 6000);
      }
    }

    // ---------------- voice note ----------------
    async mulaiRekam() {
      if (this.rekam || !this.lawan) return;
      const tipe = tipeRekam();
      if (tipe === null || !navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
        this.setInfo('Browser ini tidak mendukung rekam suara' + (window.isSecureContext ? '.' : ' (butuh alamat https).'));
        return;
      }
      let stream;
      try {
        stream = await navigator.mediaDevices.getUserMedia({ audio: { channelCount: 1, echoCancellation: true, noiseSuppression: true, autoGainControl: true } });
      } catch (e) {
        this.setInfo('Izin mikrofon ditolak. Aktifkan mikrofon untuk situs ini di pengaturan browser.');
        return;
      }
      this.setInfo('');
      const opsi = { audioBitsPerSecond: 16000 };
      if (tipe) opsi.mimeType = tipe;
      let recorder;
      try { recorder = new MediaRecorder(stream, opsi); } catch (e) { recorder = new MediaRecorder(stream); }
      const rekam = { recorder, stream, chunks: [], mulai: Date.now(), batal: false };
      this.rekam = rekam;
      recorder.addEventListener('dataavailable', e => { if (e.data && e.data.size) rekam.chunks.push(e.data); });
      recorder.addEventListener('stop', () => this.selesaiRekam(rekam));
      recorder.start(1000);

      this.form.classList.add('d-none');
      this.barRekam.textContent = '';
      const batal = el('button', 'btn btn-icon btn-text-danger'); batal.type = 'button'; batal.setAttribute('aria-label', 'Batalkan rekaman'); batal.title = 'Batal';
      batal.appendChild(icon('bx-trash'));
      const waktu = el('span', 'fw-semibold', '0:00');
      const ket = el('span', 'text-muted small flex-grow-1', 'Merekam... (maks ' + mmss(SUARA_MAKS_DETIK) + ')');
      const kirim = el('button', 'btn btn-icon btn-primary'); kirim.type = 'button'; kirim.setAttribute('aria-label', 'Kirim pesan suara'); kirim.title = 'Kirim';
      kirim.appendChild(icon('bxs-send'));
      this.barRekam.append(batal, el('span', 'titik'), waktu, ket, kirim);
      this.barRekam.classList.remove('d-none');
      batal.addEventListener('click', () => this.batalRekam());
      kirim.addEventListener('click', () => { if (recorder.state !== 'inactive') recorder.stop(); });
      rekam.timer = setInterval(() => {
        const d = (Date.now() - rekam.mulai) / 1000;
        waktu.textContent = mmss(d);
        if (d >= SUARA_MAKS_DETIK && recorder.state !== 'inactive') recorder.stop();
      }, 250);
    }

    tutupRekam(rekam) {
      clearInterval(rekam.timer);
      rekam.stream.getTracks().forEach(t => t.stop());
      if (this.rekam === rekam) this.rekam = null;
      this.barRekam.classList.add('d-none');
      this.barRekam.textContent = '';
      this.form.classList.remove('d-none');
    }

    batalRekam() {
      const r = this.rekam;
      if (!r) return;
      r.batal = true;
      if (r.recorder.state !== 'inactive') r.recorder.stop(); else this.tutupRekam(r);
    }

    async selesaiRekam(rekam) {
      const durasi = Math.max(1, Math.round((Date.now() - rekam.mulai) / 1000));
      this.tutupRekam(rekam);
      if (rekam.batal || !rekam.chunks.length || !this.lawan) return;
      if (durasi < 1) return;
      const tipe = (rekam.recorder.mimeType || rekam.chunks[0].type || 'audio/webm').split(';')[0];
      const blob = new Blob(rekam.chunks, { type: tipe });
      const ext = tipe.includes('ogg') ? 'ogg' : tipe.includes('mp4') ? 'm4a' : 'webm';
      const fd = new FormData();
      fd.append('penerima_id', this.lawan);
      fd.append('suara', blob, 'suara.' + ext);
      fd.append('durasi', durasi);
      if (this.replyTo) fd.append('reply_to_id', this.replyTo.id);
      if (this.penting) fd.append('penting', '1');
      const sementara = { id: 'tmp-' + Date.now(), is_me: true, pending: true, jenis: 'suara', lampiran: URL.createObjectURL(blob), durasi, reply_to: this.replyTo, penting: this.penting, ...this.sekarang() };
      this.batalBalas();
      this.aturPenting(false);
      await this.kirim(fd, sementara);
    }
  }

  // ===================================================================================

  const Pesan = {
    app: null,
    popup: null,
    fab: null,
    badgeTimer: null,

    setBadge(n) {
      document.querySelectorAll('[data-pesan-badge]').forEach(b => {
        b.textContent = n > 99 ? '99+' : String(n);
        b.classList.toggle('d-none', !n);
      });
    },

    async badge() {
      if (document.hidden) return;
      try { const d = await getJson('/pesan/jumlah'); this.setBadge(d.belum || 0); } catch (e) { /* abaikan */ }
    },

    bukaPopup(userId) {
      if (!this.popup) { if (userId) location.href = url('/pesan?dengan=' + userId); return; }
      this.popup.hidden = false;
      this.fab && this.fab.setAttribute('aria-expanded', 'true');
      if (!this.app) this.app = new PesanApp(this.popup.querySelector('.pesan-app'));
      this.app.mulaiDaftar();
      if (userId) this.app.buka(userId); else { this.app.muatDaftar(); if (this.app.lawan) this.app.mulaiThread(); }
    },

    tutupPopup() {
      if (!this.popup) return;
      this.popup.hidden = true;
      this.fab && this.fab.setAttribute('aria-expanded', 'false');
      if (this.app) { this.app.berhenti(); this.app.batalRekam(); }
      this.fab && this.fab.focus();
    },

    /** Buka percakapan dengan user (dipakai tombol di halaman lain). */
    buka(userId) {
      if (this.halaman) this.halaman.buka(userId); else this.bukaPopup(userId);
    },

    /** Komentar private dari modal komentar laporan. */
    async kirimPrivat(data) {
      const fd = new FormData();
      Object.keys(data).forEach(k => { if (data[k] !== null && data[k] !== undefined) fd.append(k, data[k]); });
      return kirimForm(fd);
    },

    init() {
      const halaman = document.querySelector('.pesan-app[data-mode="page"]');
      if (halaman) {
        this.halaman = new PesanApp(halaman);
        this.halaman.muatDaftar();
        this.halaman.mulaiDaftar();
        const dengan = Number(halaman.dataset.dengan || 0);
        if (dengan) this.halaman.buka(dengan);
      }
      this.popup = document.getElementById('pesanPopup');
      this.fab = document.getElementById('pesanFab');
      if (this.fab) {
        this.fab.addEventListener('click', () => (this.popup.hidden ? this.bukaPopup() : this.tutupPopup()));
        document.addEventListener('keydown', e => { if (e.key === 'Escape' && this.popup && !this.popup.hidden && !document.querySelector('.pesan-lightbox')) this.tutupPopup(); });
      }
      document.addEventListener('click', e => {
        const t = e.target.closest('[data-pesan-ke]');
        if (t) { e.preventDefault(); this.buka(t.dataset.pesanKe); }
      });
      if (!halaman) {
        this.badge();
        this.badgeTimer = setInterval(() => { if (!this.popup || this.popup.hidden) this.badge(); }, POLL_BADGE);
      }
      document.addEventListener('visibilitychange', () => {
        if (document.hidden) return;
        const app = this.halaman || this.app;
        if (app && app.lawan) app.muatBaru();
      });
    },
  };

  window.Pesan = Pesan;
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', () => Pesan.init());
  else Pesan.init();
})();
