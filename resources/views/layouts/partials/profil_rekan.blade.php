{{--
  Popup profil rekan (satu modal global). Buka dengan elemen apa pun yang punya
  data-profil-rekan="{id user}" — dipakai di foto/nama pengirim komentar (public/js/chat-laporan.js).
  Data diambil dari route profil-rekan.show (ProfilRekanController). Bisa tampil di atas modal komentar.
--}}
<div class="modal fade" id="modalProfilRekan" tabindex="-1" aria-labelledby="profilRekanNama" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-sm">
    <div class="modal-content">
      <div class="modal-body text-center pt-4">
        <button type="button" class="btn-close position-absolute top-0 end-0 m-3" data-bs-dismiss="modal" aria-label="Tutup"></button>
        <div class="profil-rekan-foto mx-auto mb-3" id="profilRekanFoto"></div>
        <h5 class="mb-1" id="profilRekanNama">Memuat...</h5>
        <div class="d-flex justify-content-center flex-wrap gap-1 mb-3" id="profilRekanBadge"></div>
        <ul class="list-unstyled text-start small mb-0" id="profilRekanKontak"></ul>
        <p class="small text-danger mb-0 d-none" id="profilRekanGagal">Profil gagal dimuat. Coba lagi.</p>
      </div>
    </div>
  </div>
</div>
<style>
  #modalProfilRekan { z-index: 1100; }
  .profil-rekan-foto { width: 120px; height: 120px; border-radius: 50%; overflow: hidden; }
  .profil-rekan-foto img { width: 100%; height: 100%; object-fit: cover; cursor: zoom-in; }
  .profil-rekan-foto .avatar-initial { width: 100%; height: 100%; display: flex; align-items: center; justify-content: center; font-size: 2.5rem; }
  #profilRekanKontak li { display: flex; gap: .5rem; align-items: center; padding: .4rem 0; border-top: 1px solid var(--bs-border-color, #eceef1); word-break: break-all; }
  [data-profil-rekan] { cursor: pointer; }
  .chat-profil-nama[data-profil-rekan]:hover { text-decoration: underline; }
  .chat-profil-btn, .chat-profil-btn > .avatar { display: block; }
  button[data-profil-rekan] { background: none; border: 0; padding: 0; color: inherit; font: inherit; text-align: inherit; }
</style>
<script>
  (function () {
    const url = @json(url('/profil-rekan'));
    const modalEl = document.getElementById('modalProfilRekan');
        // pindah ke <body> agar tidak tertutup backdrop bila disisipkan di dalam kontainer layout
        if (modalEl.parentElement !== document.body) document.body.appendChild(modalEl);
    const q = (id) => document.getElementById(id);
    const el = (tag, cls, text) => { const n = document.createElement(tag); if (cls) n.className = cls; if (text != null) n.textContent = text; return n; };
    const inisial = (nama) => (nama || '?').trim().split(/\s+/).slice(0, 2).map(w => w[0]).join('').toUpperCase();
    let minta = 0;

    function baris(ikon, isi, href) {
      const li = el('li');
      li.appendChild(el('i', 'bx ' + ikon + ' text-muted'));
      if (href) { const a = el('a', null, isi); a.href = href; a.target = '_blank'; a.rel = 'noopener'; li.appendChild(a); }
      else li.appendChild(el('span', null, isi));
      return li;
    }

    function isi(p) {
      const foto = q('profilRekanFoto'); foto.replaceChildren();
      if (p.photo) {
        const a = el('a'); a.href = p.photo; a.target = '_blank'; a.rel = 'noopener'; a.dataset.foto = ''; a.title = 'Buka foto ukuran penuh';
        const img = el('img'); img.src = p.photo; img.alt = 'Foto ' + p.name;
        img.onerror = () => foto.replaceChildren(el('span', 'avatar-initial bg-label-primary', inisial(p.name)));
        a.appendChild(img); foto.appendChild(a);
      } else {
        foto.appendChild(el('span', 'avatar-initial bg-label-primary', inisial(p.name)));
      }
      q('profilRekanNama').textContent = p.name;
      const badge = q('profilRekanBadge'); badge.replaceChildren();
      if (p.role) badge.appendChild(el('span', 'badge bg-label-primary', p.role));
      if (p.status) badge.appendChild(el('span', 'badge ' + (p.status === 'aktif' ? 'bg-label-success' : 'bg-label-secondary'), p.status === 'aktif' ? 'Aktif' : 'Arsip'));
      const kontak = q('profilRekanKontak'); kontak.replaceChildren();
      if (p.email) kontak.appendChild(baris('bx-envelope', p.email, 'mailto:' + p.email));
      if (p.nohp) {
        const wa = String(p.nohp).replace(/\D/g, '').replace(/^0/, '62');
        kontak.appendChild(baris('bx-phone', p.nohp, 'tel:' + p.nohp));
        kontak.appendChild(baris('bxl-whatsapp', 'Chat WhatsApp', 'https://wa.me/' + wa));
      }
    }

    function buka(id) {
      const nomor = ++minta;
      q('profilRekanFoto').replaceChildren(el('span', 'avatar-initial bg-label-secondary', '…'));
      q('profilRekanNama').textContent = 'Memuat...';
      q('profilRekanBadge').replaceChildren(); q('profilRekanKontak').replaceChildren();
      q('profilRekanGagal').classList.add('d-none');
      bootstrap.Modal.getOrCreateInstance(modalEl).show();
      fetch(url + '/' + encodeURIComponent(id), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
        .then(r => r.ok ? r.json() : Promise.reject(r))
        .then(p => { if (nomor === minta) isi(p); })
        .catch(() => { if (nomor === minta) { q('profilRekanNama').textContent = 'Profil'; q('profilRekanGagal').classList.remove('d-none'); } });
    }

    document.addEventListener('click', function (e) {
      const t = e.target.closest('[data-profil-rekan]');
      if (!t || !t.dataset.profilRekan) return;
      e.preventDefault();
      buka(t.dataset.profilRekan);
    });
    // tampil di atas modal komentar: backdrop di atasnya, dan modal komentar berhenti menahan fokus
    // (kalau tidak, Escape/ketikan masuk ke modal komentar) sampai popup ditutup
    let ditumpuk = [];
    modalEl.addEventListener('show.bs.modal', () => {
      ditumpuk = [...document.querySelectorAll('.modal.show')].filter(m => m !== modalEl)
        .map(m => bootstrap.Modal.getInstance(m)).filter(Boolean);
      ditumpuk.forEach(m => m._focustrap && m._focustrap.deactivate());
    });
    modalEl.addEventListener('shown.bs.modal', () => {
      const b = document.querySelectorAll('.modal-backdrop'); if (b.length) b[b.length - 1].style.zIndex = 1099;
    });
    modalEl.addEventListener('hidden.bs.modal', () => {
      ditumpuk.forEach(m => m._focustrap && m._focustrap.activate());
      if (ditumpuk.length) { document.body.classList.add('modal-open'); document.body.style.overflow = 'hidden'; } // modal komentar masih terbuka
      ditumpuk = [];
    });
    window.ProfilRekan = { open: buka };
  })();
</script>
