/**
 * Lonceng notifikasi di navbar.
 * - polling /notifikasi tiap 30 detik (berhenti saat tab tidak aktif)
 * - memperbarui badge lonceng + badge "Comment" ([data-laporan-id] .notif-chat) di halaman
 * - item chat menuju halaman laporan yang dikomentari (diskusi langsung terbuka); tanpa url: buka modal di tempat
 * - jumlah riwayat belum dibaca di tautan "Lihat semua notifikasi" (pusat notifikasi)
 */
(function () {
  'use strict';

  const cfg = window.AppConfig || {};
  const POLL_MS = 30000;
  let timer = null;
  let busy = false;
  let lastTotal = null;

  const url = path => (cfg.baseUrl || '') + path;

  function el(tag, className, text) {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined && text !== null) node.textContent = text;
    return node;
  }

  function renderBadge(total) {
    const badge = document.getElementById('notif-badge');
    if (!badge) return;
    if (total > 0) {
      badge.textContent = total > 99 ? '99+' : total;
      badge.classList.remove('d-none');
      if (lastTotal !== null && total > lastTotal) {
        badge.classList.remove('notif-pulse');
        void badge.offsetWidth; // restart animasi
        badge.classList.add('notif-pulse');
      }
    } else {
      badge.classList.add('d-none');
    }
    lastTotal = total;
  }

  function renderPageBadges(perLaporan) {
    document.querySelectorAll('[data-laporan-id]').forEach(node => {
      const badge = node.querySelector('.notif-chat');
      if (!badge) return;
      const count = Number((perLaporan || {})[node.dataset.laporanId] || 0);
      badge.textContent = count > 0 ? count : '';
      badge.style.display = count > 0 ? 'inline-block' : 'none';
    });
  }

  function renderRiwayat(jumlah) {
    const badge = document.getElementById('notif-riwayat-badge');
    if (!badge) return;
    badge.textContent = (jumlah > 99 ? '99+' : jumlah) + ' belum dibaca';
    badge.classList.toggle('d-none', !jumlah);
  }

  function renderList(items, chatTotal) {
    const list = document.getElementById('notif-list');
    const readAll = document.getElementById('notif-read-all');
    if (!list) return;

    list.innerHTML = '';
    if (readAll) readAll.classList.toggle('d-none', !chatTotal);

    if (!items.length) {
      const empty = el('div', 'notif-empty text-center text-muted py-4');
      empty.appendChild(el('i', 'bx bx-bell-off d-block mb-1'));
      empty.appendChild(el('small', null, 'Tidak ada notifikasi baru'));
      list.appendChild(empty);
      return;
    }

    items.forEach(item => {
      const link = el(item.type === 'chat' && !item.url ? 'button' : 'a', 'notif-item d-flex gap-3 w-100 text-start');
      if (item.type === 'chat' && !item.url) {
        link.type = 'button';
        link.addEventListener('click', () => {
          const toggle = document.getElementById('notif-toggle');
          if (toggle && window.bootstrap) bootstrap.Dropdown.getOrCreateInstance(toggle).hide();
          if (window.ChatLaporan) window.ChatLaporan.open(item.laporan_id);
        });
      } else {
        link.href = item.url;
      }

      const icon = el('span', 'avatar avatar-sm flex-shrink-0');
      const iconInner = el('span', 'avatar-initial rounded-circle bg-label-' + (item.color || 'primary'));
      iconInner.appendChild(el('i', 'bx ' + (item.icon || 'bx-bell')));
      icon.appendChild(iconInner);
      link.appendChild(icon);

      const body = el('div', 'flex-grow-1 min-w-0');
      const head = el('div', 'd-flex justify-content-between align-items-start gap-2');
      head.appendChild(el('h6', 'mb-0 text-truncate', item.title));
      if (item.count) head.appendChild(el('span', 'badge rounded-pill bg-danger flex-shrink-0', item.count));
      body.appendChild(head);
      body.appendChild(el('small', 'notif-text text-muted d-block', item.text));
      if (item.time) body.appendChild(el('small', 'notif-time', item.time));
      link.appendChild(body);

      list.appendChild(link);
    });
  }

  async function refresh() {
    if (busy) return;
    busy = true;
    try {
      // X-Idle-Ignore: polling otomatis tidak dihitung sebagai aktivitas user
      const res = await fetch(url('/notifikasi'), {
        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-Idle-Ignore': '1' },
        credentials: 'same-origin',
      });
      if (window.SesiIdle && window.SesiIdle.handle(res)) return;
      if (!res.ok) return;
      const data = await res.json();
      renderBadge(data.total || 0);
      renderList(data.items || [], data.chat_total || 0);
      renderPageBadges(data.per_laporan);
      renderRiwayat(data.riwayat_belum || 0);
    } catch (e) {
      // jaringan putus: coba lagi di siklus berikutnya
    } finally {
      busy = false;
    }
  }

  async function readAll() {
    await fetch(url('/notifikasi/baca-semua'), {
      method: 'POST',
      headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': cfg.csrf, 'X-Requested-With': 'XMLHttpRequest' },
      credentials: 'same-origin',
    });
    refresh();
  }

  function start() {
    if (timer) clearInterval(timer);
    timer = setInterval(() => { if (!document.hidden) refresh(); }, POLL_MS);
  }

  function init() {
    if (!document.getElementById('notif-toggle')) return;
    refresh();
    start();
    document.getElementById('notif-toggle').addEventListener('show.bs.dropdown', refresh);
    const btn = document.getElementById('notif-read-all');
    if (btn) btn.addEventListener('click', e => { e.stopPropagation(); readAll(); });
    document.addEventListener('visibilitychange', () => { if (!document.hidden) refresh(); });
  }

  window.Notifikasi = { refresh };

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
