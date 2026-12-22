/**
 * Logout otomatis jika tidak ada aktivitas (gerak kursor, klik, keyboard, scroll, sentuh).
 * - batas waktu dari server: window.AppConfig.idleTimeout (menit)
 * - peringatan muncul 60 detik sebelum logout, gerakkan kursor untuk tetap login
 * - aktivitas dibagi antar-tab lewat localStorage, jadi aktif di satu tab menjaga tab lain
 * - aktivitas dilaporkan ke server (POST /sesi/ping) maksimal sekali per menit
 * - SesiIdle.tahan = true: logout dijeda selama tab ini terlihat (layar monitoring NMS, tombol di sidebar NMS)
 */
(function () {
  'use strict';

  const cfg = window.AppConfig || {};
  const IDLE_MS = (Number(cfg.idleTimeout) || 0) * 60 * 1000;
  if (!IDLE_MS) return;

  const WARN_MS = Math.min(60 * 1000, IDLE_MS / 2);
  const PING_EVERY_MS = 60 * 1000;
  const KEY = 'teknisi:lastActivity';
  const url = path => (cfg.baseUrl || '') + path;

  let lastLocal = Date.now();
  let lastPing = Date.now();
  let loggingOut = false;
  let warnEl = null;

  function shared() {
    try { return Number(localStorage.getItem(KEY)) || 0; } catch (e) { return 0; }
  }

  function lastActivity() {
    return Math.max(lastLocal, shared());
  }

  function ping() {
    lastPing = Date.now();
    fetch(url('/sesi/ping'), {
      method: 'POST',
      headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': cfg.csrf, 'X-Requested-With': 'XMLHttpRequest' },
      credentials: 'same-origin',
    }).then(res => { if (res.status === 401 || res.status === 419) toLogin(); }).catch(() => {});
  }

  let throttle = 0;
  function onActivity() {
    const now = Date.now();
    if (now - throttle < 1000 || loggingOut) return;
    throttle = now;
    lastLocal = now;
    try { localStorage.setItem(KEY, String(now)); } catch (e) { /* mode privat */ }
    hideWarning();
    if (now - lastPing >= PING_EVERY_MS) ping();
  }

  function showWarning(seconds) {
    if (!warnEl) {
      warnEl = document.createElement('div');
      warnEl.className = 'sesi-idle-warning shadow';
      warnEl.setAttribute('role', 'alert');
      const icon = document.createElement('i');
      icon.className = 'bx bx-time-five';
      const text = document.createElement('div');
      text.className = 'sesi-idle-text';
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'btn btn-sm btn-primary';
      btn.textContent = 'Tetap login';
      btn.addEventListener('click', () => { throttle = 0; onActivity(); ping(); });
      warnEl.append(icon, text, btn);
      document.body.appendChild(warnEl);
    }
    warnEl.querySelector('.sesi-idle-text').textContent =
      'Tidak ada aktivitas. Anda akan logout otomatis dalam ' + seconds + ' detik.';
    warnEl.classList.add('show');
  }

  function hideWarning() {
    if (warnEl) warnEl.classList.remove('show');
  }

  function toLogin() {
    if (loggingOut) return;
    loggingOut = true;
    window.location.href = url('/login');
  }

  function logout() {
    if (loggingOut) return;
    loggingOut = true;
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = url('/logout');
    form.style.display = 'none';
    [['_token', cfg.csrf], ['reason', 'idle']].forEach(([name, value]) => {
      const input = document.createElement('input');
      input.type = 'hidden';
      input.name = name;
      input.value = value || '';
      form.appendChild(input);
    });
    document.body.appendChild(form);
    form.submit();
  }

  function tick() {
    if (loggingOut) return;
    if (window.SesiIdle.tahan && !document.hidden) { onActivity(); return; }
    const idle = Date.now() - lastActivity();
    if (idle >= IDLE_MS) {
      logout();
    } else if (idle >= IDLE_MS - WARN_MS) {
      showWarning(Math.ceil((IDLE_MS - idle) / 1000));
    } else {
      hideWarning();
    }
  }

  // dipakai script lain: jika server membalas sesi habis (401), arahkan ke login
  window.SesiIdle = {
    tahan: false,
    handle(res) {
      if (res && res.status === 401) { toLogin(); return true; }
      return false;
    },
  };

  ['mousemove', 'mousedown', 'keydown', 'wheel', 'touchstart', 'scroll'].forEach(evt =>
    window.addEventListener(evt, onActivity, { passive: true, capture: true })
  );
  window.addEventListener('storage', e => { if (e.key === KEY) hideWarning(); });

  // membuka halaman = aktivitas
  try { localStorage.setItem(KEY, String(Date.now())); } catch (e) { /* abaikan */ }
  setInterval(tick, 1000);
})();
