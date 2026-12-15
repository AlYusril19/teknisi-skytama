/**
 * Live chat komentar laporan.
 * - satu modal global (#chatLaporanModal), dibuka via [data-chat-laporan] atau ChatLaporan.open(id)
 * - polling inkremental (?after=lastId) tiap 3 detik saat modal terbuka, berhenti saat tab tidak aktif
 * - @mention user yang terkait laporan (pembuat, teknisi, helper, peserta diskusi)
 * - balas (reply) komentar tertentu
 * - semua teks di-escape (tidak ada innerHTML dari input user)
 */
(function () {
  'use strict';

  const cfg = window.AppConfig || {};
  const POLL_MS = 3000;

  // jenis percakapan: 'laporan' (komentar laporan kerja) atau 'reimburse' (komentar pengajuan reimburse)
  const JENIS = {
    laporan: { fetch: id => '/chat-laporan/' + id + '/fetch', store: '/chat-laporan', kunci: 'laporan_id', mention: true },
    reimburse: { fetch: id => '/chat-reimburse/' + id + '/fetch', store: '/chat-reimburse', kunci: 'reimburse_id', mention: false },
    // komentar work order (tim WO + admin); admin bisa memilih Private seperti di laporan
    wo: { fetch: id => '/chat-wo/' + id + '/fetch', store: '/chat-wo', kunci: 'work_order_id', mention: false, privat: 'work_order_id' },
  };

  const state = {
    jenis: 'laporan',
    laporanId: null,
    lastId: 0,
    lastDate: null,
    lastSender: null,
    timer: null,
    loading: false,
    sending: false,
    pendingSeq: 0,
    participants: [],
    messages: new Map(),
    replyTo: null,
    mention: { open: false, start: 0, items: [], active: 0 },
  };

  let modalEl, modal, listEl, bodyEl, inputEl, sendBtn, titleEl, subtitleEl, newBtn, lihatBtn;
  let replyBar, replyName, replyText, mentionBox, mentionBtn;
  let privatBar, privatSelect, modePrivat = false;

  // ---- komentar private (admin): dikirim sebagai pesan pribadi terkait laporan, tidak tampil di diskusi terbuka ----
  function privatTersedia() {
    return cfg.portal === 'admin' && window.Pesan && ['laporan', 'wo'].includes(state.jenis) && state.participants.length > 0;
  }

  function aturPrivat() {
    if (!privatBar) return;
    const ada = privatTersedia();
    privatBar.classList.toggle('d-none', !ada);
    if (!ada) modePrivat = false;
    privatSelect.classList.toggle('d-none', !modePrivat);
    document.getElementById(modePrivat ? 'chatModePrivat' : 'chatModeTerbuka').checked = true;
    modalEl.classList.toggle('chat-mode-privat', modePrivat);
    if (mentionBtn) mentionBtn.classList.toggle('d-none', modePrivat);
    if (inputEl && (JENIS[state.jenis].mention || JENIS[state.jenis].privat)) {
      const nama = privatSelect.selectedOptions[0] ? privatSelect.selectedOptions[0].dataset.nama : '';
      inputEl.placeholder = modePrivat ? 'Pesan private untuk ' + nama + ' (hanya dia yang melihat)...'
        : (JENIS[state.jenis].mention ? 'Tulis komentar... ketik @ untuk menyebut user' : 'Tulis komentar...');
    }
  }

  function isiPenerimaPrivat() {
    if (!privatSelect) return;
    const pilihan = privatSelect.value;
    privatSelect.textContent = '';
    state.participants.forEach(p => {
      const o = document.createElement('option');
      o.value = p.id; o.textContent = p.name + (p.label ? ' · ' + p.label : ''); o.dataset.nama = p.name;
      privatSelect.appendChild(o);
    });
    if (pilihan && privatSelect.querySelector('option[value="' + pilihan + '"]')) privatSelect.value = pilihan;
    aturPrivat();
  }

  function catatanPrivat(teks, nama, gagal, penerimaId) {
    const n = el('div', 'text-center small my-2 ' + (gagal ? 'text-danger' : 'text-muted'));
    n.appendChild(el('i', 'bx ' + (gagal ? 'bx-error-circle' : 'bx-lock-alt') + ' me-1'));
    n.appendChild(document.createTextNode(gagal ? teks : 'Terkirim private ke ' + nama + ': "' + teks.slice(0, 80) + (teks.length > 80 ? '…' : '') + '" · '));
    if (!gagal) {
      const a = el('a', null, 'buka percakapan');
      a.href = '#'; a.dataset.pesanKe = penerimaId;
      a.addEventListener('click', () => modal && modal.hide());
      n.appendChild(a);
    }
    listEl.appendChild(n);
    scrollToBottom(true);
  }

  async function sendPrivat() {
    const text = inputEl.value.trim();
    const opt = privatSelect.selectedOptions[0];
    if (!text || !opt || state.sending) return;
    state.sending = true;
    sendBtn.disabled = true;
    try {
      await window.Pesan.kirimPrivat({ penerima_id: opt.value, [JENIS[state.jenis].privat || 'laporan_id']: state.laporanId, isi: text });
      inputEl.value = '';
      autoResize();
      catatanPrivat(text, opt.dataset.nama, false, opt.value);
    } catch (err) {
      catatanPrivat(err.message || 'Pesan private gagal dikirim.', '', true);
    } finally {
      state.sending = false;
      sendBtn.disabled = false;
      inputEl.focus();
    }
  }

  const url = path => (cfg.baseUrl || '') + path;

  function initials(name) {
    return (name || '?').trim().split(/\s+/).slice(0, 2).map(w => w[0]).join('').toUpperCase();
  }

  const AVATAR_COLORS = ['primary', 'success', 'info', 'warning', 'danger', 'secondary'];
  function avatarColor(userId) {
    return AVATAR_COLORS[Math.abs(Number(userId) || 0) % AVATAR_COLORS.length];
  }

  function formatDateLabel(isoDate) {
    if (!isoDate) return '';
    const d = new Date(isoDate + 'T00:00:00');
    const today = new Date(); today.setHours(0, 0, 0, 0);
    const diff = Math.round((today - d) / 86400000);
    if (diff === 0) return 'Hari ini';
    if (diff === 1) return 'Kemarin';
    return d.toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
  }

  function el(tag, className, text) {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined && text !== null) node.textContent = text;
    return node;
  }

  function avatarNode(userId, name, photo, size) {
    const wrap = el('span', 'avatar ' + (size || 'avatar-sm') + ' flex-shrink-0');
    const fallback = () => el('span', 'avatar-initial rounded-circle bg-label-' + avatarColor(userId), initials(name));
    if (photo) {
      const img = el('img', 'rounded-circle');
      img.src = photo;
      img.alt = name || '';
      img.loading = 'lazy';
      img.onerror = function () { this.replaceWith(fallback()); };
      wrap.appendChild(img);
    } else {
      wrap.appendChild(fallback());
    }
    return wrap;
  }

  function isNearBottom() {
    return bodyEl.scrollHeight - bodyEl.scrollTop - bodyEl.clientHeight < 80;
  }

  function scrollToBottom(smooth) {
    bodyEl.scrollTo({ top: bodyEl.scrollHeight, behavior: smooth ? 'smooth' : 'auto' });
    newBtn.classList.add('d-none');
  }

  function renderEmpty() {
    listEl.innerHTML = '';
    const empty = el('div', 'chat-empty text-center text-muted');
    empty.appendChild(el('i', 'bx bx-chat d-block mb-2'));
    empty.appendChild(el('div', 'fw-semibold', 'Belum ada komentar'));
    empty.appendChild(el('small', null, 'Mulai diskusi tentang laporan ini. Ketik @ untuk menyebut user.'));
    listEl.appendChild(empty);
  }

  /** Teks komentar dengan @Nama disorot (aman: hanya textContent). */
  function renderText(text, mentions) {
    const box = el('div', 'chat-text');
    const names = (mentions || []).map(m => '@' + m.name).filter(Boolean)
      .sort((a, b) => b.length - a.length); // nama terpanjang dulu
    if (!names.length) {
      box.textContent = text;
      return box;
    }
    let i = 0;
    while (i < text.length) {
      let found = null, at = -1;
      names.forEach(n => {
        const pos = text.indexOf(n, i);
        if (pos !== -1 && (at === -1 || pos < at)) { at = pos; found = n; }
      });
      if (found === null) {
        box.appendChild(document.createTextNode(text.slice(i)));
        break;
      }
      if (at > i) box.appendChild(document.createTextNode(text.slice(i, at)));
      box.appendChild(el('span', 'chat-mention', found));
      i = at + found.length;
    }
    return box;
  }

  function jumpTo(id) {
    const target = listEl.querySelector('.chat-row[data-id="' + id + '"]');
    if (!target) return;
    target.scrollIntoView({ behavior: 'smooth', block: 'center' });
    target.classList.remove('chat-row-flash');
    void target.offsetWidth;
    target.classList.add('chat-row-flash');
  }

  function buildMessage(msg) {
    const sameSender = state.lastSender === msg.user_id && state.lastDate === msg.date && !msg.reply_to;

    const row = el('div', 'chat-row ' + (msg.is_me ? 'chat-row-me' : 'chat-row-other')
      + (sameSender ? ' chat-row-grouped' : '')
      + (msg.mentions_me ? ' chat-row-mentioned' : ''));
    row.dataset.id = msg.id;

    if (!msg.is_me) {
      const avatar = el('div', 'chat-avatar');
      if (!sameSender) {
        // klik foto = popup profil rekan (layouts/partials/profil_rekan)
        const tombol = el('button', 'chat-profil-btn');
        tombol.type = 'button';
        tombol.dataset.profilRekan = msg.user_id;
        tombol.title = 'Lihat profil ' + msg.name;
        tombol.setAttribute('aria-label', 'Lihat profil ' + msg.name);
        tombol.appendChild(avatarNode(msg.user_id, msg.name, msg.photo));
        avatar.appendChild(tombol);
      }
      row.appendChild(avatar);
    }

    const bubble = el('div', 'chat-bubble');
    if (!msg.is_me && !sameSender) {
      const meta = el('div', 'chat-name');
      const nama = el('span', 'chat-profil-nama', msg.name);
      nama.dataset.profilRekan = msg.user_id;
      nama.title = 'Lihat profil';
      meta.appendChild(nama);
      if (msg.role) meta.appendChild(el('span', 'chat-role', msg.role));
      bubble.appendChild(meta);
    }

    if (msg.reply_to) {
      const quote = el('button', 'chat-quote');
      quote.type = 'button';
      quote.title = 'Lihat komentar yang dibalas';
      quote.appendChild(el('span', 'chat-quote-name', msg.reply_to.name || 'Komentar'));
      quote.appendChild(el('span', 'chat-quote-text', msg.reply_to.komentar || ''));
      quote.addEventListener('click', () => jumpTo(msg.reply_to.id));
      bubble.appendChild(quote);
    }

    bubble.appendChild(renderText(msg.komentar, msg.mentions));

    const time = el('div', 'chat-time', msg.time || '');
    time.title = msg.created_at || '';
    if (msg.is_me) {
      time.appendChild(el('i', 'bx ' + (msg.pending ? 'bx-time-five' : 'bx-check-double') + ' chat-status'));
    }
    bubble.appendChild(time);
    row.appendChild(bubble);

    const reply = el('button', 'chat-reply-btn');
    reply.type = 'button';
    reply.title = 'Balas';
    reply.appendChild(el('i', 'bx bx-reply'));
    reply.addEventListener('click', () => setReply(row.dataset.id));
    row.appendChild(reply);

    return row;
  }

  function appendMessages(messages) {
    if (!messages.length) return;

    const empty = listEl.querySelector('.chat-empty');
    if (empty) empty.remove();

    const stick = isNearBottom();
    let hasIncoming = false;

    messages.forEach(msg => {
      if (listEl.querySelector('.chat-row[data-id="' + msg.id + '"]')) return;
      state.messages.set(String(msg.id), msg);

      if (msg.date && msg.date !== state.lastDate) {
        const sep = el('div', 'chat-date-separator');
        sep.appendChild(el('span', null, formatDateLabel(msg.date)));
        listEl.appendChild(sep);
        state.lastDate = msg.date;
        state.lastSender = null;
      }
      listEl.appendChild(buildMessage(msg));
      state.lastSender = msg.user_id;
      if (!msg.is_me) hasIncoming = true;
    });

    if (stick) {
      scrollToBottom(true);
    } else if (hasIncoming) {
      newBtn.classList.remove('d-none');
    }
  }

  /* ---------------- Reply ---------------- */

  function setReply(id) {
    if (modePrivat) { modePrivat = false; aturPrivat(); } // balasan selalu di diskusi terbuka
    const msg = state.messages.get(String(id));
    if (!msg || String(id).startsWith('tmp-')) return;
    state.replyTo = { id: msg.id, name: msg.is_me ? 'Anda' : msg.name, komentar: msg.komentar };
    replyName.textContent = 'Membalas ' + state.replyTo.name;
    replyText.textContent = msg.komentar.length > 120 ? msg.komentar.slice(0, 120) + '…' : msg.komentar;
    replyBar.classList.remove('d-none');
    inputEl.focus();
  }

  function clearReply() {
    state.replyTo = null;
    replyBar.classList.add('d-none');
  }

  /* ---------------- Mention ---------------- */

  function mentionQuery() {
    const caret = inputEl.selectionStart;
    const before = inputEl.value.slice(0, caret);
    const m = before.match(/(^|\s)@([^\s@]{0,30})$/);
    if (!m) return null;
    return { start: caret - m[2].length - 1, query: m[2].toLowerCase() };
  }

  function closeMention() {
    state.mention.open = false;
    mentionBox.classList.add('d-none');
  }

  function renderMention() {
    mentionBox.innerHTML = '';
    const { items, active } = state.mention;

    if (!state.participants.length) {
      mentionBox.appendChild(el('div', 'chat-mention-empty', 'Tidak ada user lain yang terkait laporan ini.'));
    } else if (!items.length) {
      mentionBox.appendChild(el('div', 'chat-mention-empty', 'User tidak ditemukan.'));
    }

    items.forEach((p, idx) => {
      const opt = el('button', 'chat-mention-option' + (idx === active ? ' active' : ''));
      opt.type = 'button';
      opt.appendChild(avatarNode(p.id, p.name, p.photo, 'avatar-xs'));
      const info = el('span', 'd-flex flex-column min-w-0');
      info.appendChild(el('span', 'fw-semibold text-truncate', p.name));
      info.appendChild(el('small', 'text-muted', p.label));
      opt.appendChild(info);
      opt.addEventListener('mousedown', e => { e.preventDefault(); pickMention(idx); });
      mentionBox.appendChild(opt);
    });
    mentionBox.classList.remove('d-none');
  }

  function updateMention() {
    if (modePrivat) return closeMention();
    const q = mentionQuery();
    if (!q) return closeMention();

    const items = state.participants.filter(p =>
      !q.query || p.name.toLowerCase().split(/\s+/).some(w => w.startsWith(q.query))
        || p.name.toLowerCase().startsWith(q.query)
    ).slice(0, 8);

    state.mention = { open: true, start: q.start, items, active: 0 };
    renderMention();
  }

  function pickMention(idx) {
    const p = state.mention.items[idx];
    if (!p) return;
    const caret = inputEl.selectionStart;
    const value = inputEl.value;
    const insert = '@' + p.name + ' ';
    inputEl.value = value.slice(0, state.mention.start) + insert + value.slice(caret);
    const pos = state.mention.start + insert.length;
    inputEl.setSelectionRange(pos, pos);
    closeMention();
    autoResize();
    inputEl.focus();
  }

  function mentionKeydown(e) {
    if (!state.mention.open) return false;
    const n = state.mention.items.length;
    if (e.key === 'ArrowDown' && n) {
      state.mention.active = (state.mention.active + 1) % n; renderMention();
    } else if (e.key === 'ArrowUp' && n) {
      state.mention.active = (state.mention.active - 1 + n) % n; renderMention();
    } else if ((e.key === 'Enter' || e.key === 'Tab') && n) {
      pickMention(state.mention.active);
    } else if (e.key === 'Escape') {
      closeMention();
    } else {
      return false;
    }
    e.preventDefault();
    e.stopPropagation();
    return true;
  }

  function mentionsInText(text) {
    return state.participants.filter(p => text.includes('@' + p.name));
  }

  /* ---------------- Load & kirim ---------------- */

  async function load(initial) {
    // saat mengirim, polling ditahan agar pesan sendiri tidak muncul dobel
    if (!state.laporanId || state.loading || (state.sending && !initial)) return;
    state.loading = true;
    const laporanId = state.laporanId;

    try {
      const headers = { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
      if (!initial) headers['X-Idle-Ignore'] = '1'; // polling otomatis bukan aktivitas user
      const res = await fetch(url(JENIS[state.jenis].fetch(laporanId) + '?after=' + (initial ? 0 : state.lastId)), {
        headers,
        credentials: 'same-origin',
      });
      if (window.SesiIdle && window.SesiIdle.handle(res)) return;
      if (!res.ok) throw new Error(res.status === 403 ? 'Anda tidak memiliki akses ke ' + (state.jenis === 'reimburse' ? 'pengajuan' : 'laporan') + ' ini.' : 'Gagal memuat komentar.');
      const data = await res.json();
      if (laporanId !== state.laporanId) return; // modal sudah pindah laporan

      if (initial) {
        titleEl.textContent = 'Komentar · ' + data.laporan.title;
        subtitleEl.textContent = 'Live · status ' + (data.laporan.status || '-') + (data.laporan.tanggal ? ' · ' + data.laporan.tanggal : '');
        aturTombolLihat(data.laporan);
        listEl.innerHTML = '';
        state.lastDate = null;
        state.lastSender = null;
        state.messages.clear();
        state.participants = data.participants || [];
        isiPenerimaPrivat();
        if (!data.messages.length) renderEmpty();
      }

      appendMessages(data.messages);
      if (initial) scrollToBottom(false);
      state.lastId = Math.max(state.lastId, data.last_id || 0);

      if (data.messages.length && window.Notifikasi && state.jenis === 'laporan') window.Notifikasi.refresh();
    } catch (err) {
      if (initial) {
        listEl.innerHTML = '';
        listEl.appendChild(el('div', 'alert alert-danger m-3', err.message));
      }
    } finally {
      state.loading = false;
    }
  }

  function startPolling() {
    stopPolling();
    state.timer = setInterval(() => {
      if (!document.hidden) load(false);
    }, POLL_MS);
  }

  function stopPolling() {
    if (state.timer) clearInterval(state.timer);
    state.timer = null;
  }

  function autoResize() {
    inputEl.style.height = 'auto';
    inputEl.style.height = Math.min(inputEl.scrollHeight, 140) + 'px';
  }

  async function send(e) {
    if (e) e.preventDefault();
    if (modePrivat && privatTersedia()) return sendPrivat();
    const text = inputEl.value.trim();
    if (!text || state.sending || !state.laporanId) return;

    state.sending = true;
    sendBtn.disabled = true;
    closeMention();

    const mentions = mentionsInText(text);
    const replyTo = state.replyTo;

    // tampilkan langsung (optimistic), diganti data server setelah tersimpan
    const tempId = 'tmp-' + (++state.pendingSeq);
    const now = new Date();
    const pad = n => String(n).padStart(2, '0');
    appendMessages([{
      id: tempId, user_id: 'me', is_me: true, pending: true, komentar: text,
      mentions: mentions.map(p => ({ id: p.id, name: p.name })),
      reply_to: replyTo,
      time: pad(now.getHours()) + ':' + pad(now.getMinutes()),
      date: now.getFullYear() + '-' + pad(now.getMonth() + 1) + '-' + pad(now.getDate()),
    }]);
    scrollToBottom(true);
    inputEl.value = '';
    clearReply();
    autoResize();

    try {
      const res = await fetch(url(JENIS[state.jenis].store), {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'Accept': 'application/json',
          'X-CSRF-TOKEN': cfg.csrf,
          'X-Requested-With': 'XMLHttpRequest',
        },
        credentials: 'same-origin',
        body: JSON.stringify({
          [JENIS[state.jenis].kunci]: state.laporanId,
          komentar: text,
          reply_to_id: replyTo ? replyTo.id : null,
          mention_ids: mentions.map(p => p.id),
        }),
      });
      if (!res.ok) throw new Error();
      const data = await res.json();

      const tmp = listEl.querySelector('.chat-row[data-id="' + tempId + '"]');
      if (tmp) {
        tmp.dataset.id = data.message.id;
        const icon = tmp.querySelector('.chat-status');
        if (icon) icon.className = 'bx bx-check-double chat-status';
      }
      state.messages.delete(tempId);
      state.messages.set(String(data.message.id), data.message);
      state.lastSender = data.message.user_id;
      state.lastId = Math.max(state.lastId, data.message.id);
    } catch (err) {
      const tmp = listEl.querySelector('.chat-row[data-id="' + tempId + '"]');
      if (tmp) {
        tmp.classList.add('chat-row-failed');
        const icon = tmp.querySelector('.chat-status');
        if (icon) { icon.className = 'bx bx-error-circle chat-status'; icon.title = 'Gagal terkirim'; }
      }
      inputEl.value = text;
      if (replyTo) setReply(replyTo.id);
      autoResize();
    } finally {
      state.sending = false;
      sendBtn.disabled = false;
      inputEl.focus();
    }
  }

  /**
   * Tombol "Lihat laporan" agar jelas laporan mana yang dikomentari:
   * panel admin → halaman detail; teknisi / mitra → modal detail (#laporanModal) di halaman daftar laporan.
   */
  function aturTombolLihat(laporan) {
    if (!lihatBtn || state.jenis !== 'laporan') return;
    const diDetail = document.querySelector('[data-laporan-detail="' + laporan.id + '"]');
    const modalDetail = document.getElementById('laporanModal');
    lihatBtn.dataset.laporanId = laporan.id;
    if (laporan.url && !diDetail) {
      lihatBtn.href = laporan.url;
      lihatBtn.dataset.mode = 'tautan';
    } else if (!laporan.url && modalDetail) {
      lihatBtn.href = '#';
      lihatBtn.dataset.mode = 'modal';
    } else {
      lihatBtn.classList.add('d-none');
      return;
    }
    lihatBtn.classList.remove('d-none');
  }

  function bukaDetail(e) {
    if (lihatBtn.dataset.mode !== 'modal') return; // tautan biasa
    e.preventDefault();
    const detail = document.getElementById('laporanModal');
    const pemicu = document.createElement('button');
    pemicu.setAttribute('data-id', lihatBtn.dataset.laporanId); // modal detail membaca data-id dari tombol pemicu
    modalEl.addEventListener('hidden.bs.modal', () => bootstrap.Modal.getOrCreateInstance(detail).show(pemicu), { once: true });
    modal.hide();
  }

  function open(laporanId, jenis) {
    if (!modal) return;
    // modal lain (mis. detail laporan) ditutup dulu agar tidak bertumpuk
    const lain = document.querySelector('.modal.show:not(#chatLaporanModal)');
    if (lain) {
      lain.addEventListener('hidden.bs.modal', () => open(laporanId, jenis), { once: true });
      bootstrap.Modal.getOrCreateInstance(lain).hide();
      return;
    }
    if (lihatBtn) lihatBtn.classList.add('d-none');
    state.jenis = JENIS[jenis] ? jenis : 'laporan';
    // reimburse: tanpa @mention & balas-kutip (cukup percakapan admin <-> teknisi)
    modalEl.classList.toggle('chat-sederhana', !JENIS[state.jenis].mention);
    if (inputEl) inputEl.placeholder = JENIS[state.jenis].mention ? 'Tulis komentar... ketik @ untuk menyebut user' : 'Tulis komentar...';
    state.laporanId = Number(laporanId);
    state.lastId = 0;
    state.participants = [];
    modePrivat = false;
    aturPrivat();
    titleEl.textContent = 'Komentar';
    subtitleEl.textContent = 'Memuat...';
    listEl.innerHTML = '<div class="text-center text-muted py-5"><span class="spinner-border spinner-border-sm"></span></div>';
    inputEl.value = '';
    clearReply();
    closeMention();
    autoResize();
    modal.show();
    load(true);
  }

  function init() {
    modalEl = document.getElementById('chatLaporanModal');
    if (!modalEl || typeof bootstrap === 'undefined') return;

    modal = bootstrap.Modal.getOrCreateInstance(modalEl);
    listEl = document.getElementById('chatLaporanMessages');
    bodyEl = document.getElementById('chatLaporanBody');
    inputEl = document.getElementById('chatLaporanInput');
    sendBtn = document.getElementById('chatLaporanSend');
    titleEl = document.getElementById('chatLaporanTitle');
    subtitleEl = document.getElementById('chatLaporanSubtitle');
    newBtn = document.getElementById('chatLaporanNew');
    lihatBtn = document.getElementById('chatLaporanLihat');
    if (lihatBtn) lihatBtn.addEventListener('click', bukaDetail);
    replyBar = document.getElementById('chatLaporanReply');
    replyName = document.getElementById('chatLaporanReplyName');
    replyText = document.getElementById('chatLaporanReplyText');
    mentionBox = document.getElementById('chatLaporanMention');
    mentionBtn = document.getElementById('chatLaporanMentionBtn');
    privatBar = document.getElementById('chatLaporanPrivat');
    privatSelect = document.getElementById('chatLaporanPenerima');
    if (privatBar) {
      privatBar.addEventListener('change', e => {
        if (e.target.name === 'chatLaporanMode') { modePrivat = e.target.value === 'privat'; if (modePrivat) clearReply(); }
        aturPrivat();
        inputEl.focus();
      });
    }

    document.getElementById('chatLaporanForm').addEventListener('submit', send);
    document.getElementById('chatLaporanReplyCancel').addEventListener('click', () => { clearReply(); inputEl.focus(); });

    inputEl.addEventListener('input', () => { autoResize(); updateMention(); });
    inputEl.addEventListener('click', updateMention);
    inputEl.addEventListener('blur', () => setTimeout(closeMention, 150));
    inputEl.addEventListener('keydown', e => {
      if (mentionKeydown(e)) return;
      if (e.key === 'Escape' && state.replyTo) { e.preventDefault(); e.stopPropagation(); clearReply(); return; }
      if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) send(e);
    });

    mentionBtn.addEventListener('click', () => {
      const pos = inputEl.selectionStart ?? inputEl.value.length;
      const before = inputEl.value.slice(0, pos);
      const prefix = before && !/\s$/.test(before) ? ' @' : '@';
      inputEl.value = before + prefix + inputEl.value.slice(pos);
      const caret = pos + prefix.length;
      inputEl.focus();
      inputEl.setSelectionRange(caret, caret);
      updateMention();
    });

    newBtn.addEventListener('click', () => scrollToBottom(true));
    bodyEl.addEventListener('scroll', () => { if (isNearBottom()) newBtn.classList.add('d-none'); });

    modalEl.addEventListener('shown.bs.modal', () => { startPolling(); inputEl.focus(); });
    modalEl.addEventListener('hidden.bs.modal', () => { stopPolling(); state.laporanId = null; closeMention(); });
    document.addEventListener('visibilitychange', () => {
      if (!document.hidden && state.laporanId) load(false);
    });

    // tombol "Comment" di halaman mana pun
    document.addEventListener('click', e => {
      const trigger = e.target.closest('[data-chat-laporan], [data-chat-reimburse], [data-chat-wo]');
      if (!trigger) return;
      e.preventDefault();
      if (trigger.dataset.chatWo) {
        open(trigger.dataset.chatWo, 'wo');
        trigger.querySelectorAll('.notif-chat').forEach(b => { b.style.display = 'none'; b.textContent = ''; });
      } else if (trigger.dataset.chatReimburse) {
        open(trigger.dataset.chatReimburse, 'reimburse');
        // badge belum dibaca pada tombol langsung hilang setelah dibuka
        trigger.querySelectorAll('.notif-chat').forEach(b => { b.style.display = 'none'; b.textContent = ''; });
      } else {
        open(trigger.dataset.chatLaporan);
      }
    });
  }

  // tautan notifikasi komentar: ?diskusi=ID membuka diskusi laporan itu begitu halaman siap
  function bukaDariTautan() {
    const params = new URLSearchParams(window.location.search);
    const woId = Number(params.get('komentar_wo'));
    const id = Number(params.get('diskusi'));
    if (!modal || !(id > 0 || woId > 0)) return;
    params.delete('diskusi');
    params.delete('komentar_wo');
    const sisa = params.toString();
    window.history.replaceState(null, '', window.location.pathname + (sisa ? '?' + sisa : '') + window.location.hash);
    if (woId > 0) open(woId, 'wo'); else open(id);
  }

  window.ChatLaporan = { open };
  window.ChatReimburse = { open: id => open(id, 'reimburse') };

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => { init(); bukaDariTautan(); });
  } else {
    init();
    bukaDariTautan();
  }
})();
