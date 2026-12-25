/**
 * Kompres foto di browser sebelum diunggah (hemat kuota & waktu kirim di lapangan).
 * Maks 1280 px, WebP q0.6 (JPEG q0.65 bila browser tidak bisa WebP). Server tetap mengompres ulang.
 *  - KompresFoto.blob(file)          → Promise<Blob|File>
 *  - KompresFoto.pasang(input, box)  → input[type=file] otomatis dikompres + pratinjau di box
 *  - KompresFoto.ganti(input)       → input satu berkas: isinya diganti versi kecil
 */
(function () {
  'use strict';
  const SISI = 1280;

  async function blob(file) {
    if (!file || !file.type || !file.type.startsWith('image/')) return file;
    let src;
    try {
      src = await createImageBitmap(file, { imageOrientation: 'from-image' });
    } catch (e) {
      src = await new Promise((ok, gagal) => { const i = new Image(); i.onload = () => ok(i); i.onerror = gagal; i.src = URL.createObjectURL(file); });
    }
    const w = src.width || src.naturalWidth, h = src.height || src.naturalHeight;
    const k = Math.min(1, SISI / Math.max(w, h));
    const c = document.createElement('canvas');
    c.width = Math.max(1, Math.round(w * k)); c.height = Math.max(1, Math.round(h * k));
    const ctx = c.getContext('2d');
    ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, c.width, c.height);
    ctx.drawImage(src, 0, 0, c.width, c.height);
    if (src.close) src.close();
    let hasil = await new Promise(ok => c.toBlob(ok, 'image/webp', 0.6));
    if (!hasil || hasil.type !== 'image/webp') hasil = await new Promise(ok => c.toBlob(ok, 'image/jpeg', 0.65));
    return hasil && hasil.size < file.size ? hasil : file;
  }

  function pasang(input, box, maks) {
    if (!input || input.dataset.kompres) return;
    input.dataset.kompres = '1';
    const kumpulan = []; // file yang sudah dikompres (bisa ditambah dari beberapa kali jepret)
    const tulis = () => {
      const dt = new DataTransfer();
      kumpulan.forEach(f => dt.items.add(f));
      input.files = dt.files;
      if (!box) return;
      box.textContent = '';
      kumpulan.forEach((f, i) => {
        const w = document.createElement('div'); w.className = 'foto-pratinjau';
        const img = document.createElement('img'); img.src = URL.createObjectURL(f); img.alt = 'Foto ' + (i + 1);
        const x = document.createElement('button'); x.type = 'button'; x.className = 'btn-close'; x.setAttribute('aria-label', 'Hapus foto ' + (i + 1));
        x.addEventListener('click', () => { kumpulan.splice(i, 1); tulis(); });
        const uk = document.createElement('small'); uk.textContent = Math.max(1, Math.round(f.size / 1024)) + ' KB';
        w.append(img, x, uk);
        box.appendChild(w);
      });
    };
    input.addEventListener('change', async () => {
      const baru = Array.from(input.files || []).filter(f => !kumpulan.includes(f));
      for (const f of baru) {
        if (maks && kumpulan.length >= maks) break;
        let b;
        try { b = await blob(f); } catch (e) { b = f; }
        const nama = (f.name || 'foto').replace(/\.[^.]+$/, '') + (b.type === 'image/webp' ? '.webp' : b.type === 'image/jpeg' ? '.jpg' : '');
        kumpulan.push(b instanceof File ? b : new File([b], nama || 'foto.jpg', { type: b.type }));
      }
      try { tulis(); } catch (e) { /* browser lama tanpa DataTransfer: kirim file asli */ }
    });
  }

  /** Satu berkas: ganti isi input dengan versi kecil. Gagal / browser lama = berkas asli tetap dikirim. */
  async function ganti(input) {
    const asli = input.files[0];
    if (!asli) return;
    try {
      const kecil = await blob(asli);
      if (kecil === asli || input.files[0] !== asli) return;
      const wadah = new DataTransfer();
      wadah.items.add(new File([kecil], asli.name.replace(/\.[^.]+$/, '') + (kecil.type === 'image/webp' ? '.webp' : '.jpg'), { type: kecil.type }));
      input.files = wadah.files;
    } catch (e) { /* kirim berkas asli */ }
  }

  window.KompresFoto = { blob, pasang, ganti };
})();
