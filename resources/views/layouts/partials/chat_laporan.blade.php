{{--
  Modal live chat komentar laporan (satu modal global untuk semua laporan).
  Buka dari mana saja dengan: <button data-chat-laporan="{{ $laporan->id }}">...</button>
  atau dari JS: ChatLaporan.open(id)
--}}
<div class="modal fade chat-laporan-modal" id="chatLaporanModal" tabindex="-1" aria-labelledby="chatLaporanTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header chat-header">
        <div class="d-flex align-items-center gap-2 min-w-0">
          <span class="avatar avatar-sm flex-shrink-0">
            <span class="avatar-initial rounded-circle bg-label-primary"><i class="bx bx-message-rounded-dots"></i></span>
          </span>
          <div class="min-w-0">
            <h6 class="modal-title mb-0 text-truncate" id="chatLaporanTitle">Komentar</h6>
            <small class="text-muted d-flex align-items-center gap-1">
              <span class="chat-live-dot"></span>
              <span id="chatLaporanSubtitle">Memuat...</span>
            </small>
          </div>
        </div>
        <a href="#" class="btn btn-sm btn-outline-primary d-none ms-auto me-2 flex-shrink-0" id="chatLaporanLihat">
          <i class="bx bx-file me-1"></i> Lihat laporan
        </a>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>

      <div class="modal-body chat-body" id="chatLaporanBody">
        <div class="chat-messages" id="chatLaporanMessages"></div>
        <button type="button" class="btn btn-sm btn-primary rounded-pill chat-new-indicator d-none" id="chatLaporanNew">
          <i class="bx bx-down-arrow-alt"></i> Pesan baru
        </button>
      </div>

      <div class="modal-footer chat-footer">
        <div class="chat-reply-bar d-none w-100" id="chatLaporanReply">
          <i class="bx bx-reply text-primary"></i>
          <div class="min-w-0 flex-grow-1">
            <div class="chat-reply-name" id="chatLaporanReplyName"></div>
            <div class="chat-reply-text text-truncate" id="chatLaporanReplyText"></div>
          </div>
          <button type="button" class="btn-close btn-sm" id="chatLaporanReplyCancel" aria-label="Batal membalas"></button>
        </div>

        {{-- admin: komentar terbuka (semua peserta) atau private (pesan pribadi ke satu orang, terkait laporan ini) --}}
        <div class="chat-privat-bar d-none" id="chatLaporanPrivat">
          <span class="text-muted">Kirim sebagai:</span>
          <div class="btn-group btn-group-sm" role="group" aria-label="Jenis komentar">
            <input type="radio" class="btn-check" name="chatLaporanMode" id="chatModeTerbuka" value="terbuka" checked>
            <label class="btn btn-outline-primary" for="chatModeTerbuka"><i class="bx bx-group me-1"></i>Terbuka</label>
            <input type="radio" class="btn-check" name="chatLaporanMode" id="chatModePrivat" value="privat">
            <label class="btn btn-outline-primary" for="chatModePrivat"><i class="bx bx-lock-alt me-1"></i>Private</label>
          </div>
          <select class="form-select form-select-sm d-none" id="chatLaporanPenerima" aria-label="Penerima komentar private"></select>
        </div>
        <form class="w-100 d-flex align-items-end gap-2 m-0 position-relative" id="chatLaporanForm" autocomplete="off">
          <div class="chat-mention-box d-none" id="chatLaporanMention" role="listbox"></div>
          <button type="button" class="btn btn-icon btn-label-secondary rounded-circle flex-shrink-0 chat-send" id="chatLaporanMentionBtn" title="Sebut user (@)">
            <i class="bx bx-at"></i>
          </button>
          <textarea class="form-control chat-input" id="chatLaporanInput" rows="1" maxlength="2000"
                    placeholder="Tulis komentar... ketik @ untuk menyebut user"></textarea>
          <button type="submit" class="btn btn-primary btn-icon rounded-circle flex-shrink-0 chat-send" id="chatLaporanSend" title="Kirim (Enter)">
            <i class="bx bxs-send"></i>
          </button>
        </form>
      </div>
    </div>
  </div>
</div>

<script>
  window.AppConfig = Object.assign(window.AppConfig || {}, {
    baseUrl: @json(rtrim(url('/'), '/')),
    csrf: @json(csrf_token()),
    idleTimeout: @json((int) config('session.idle_timeout', 10)),
    portal: @json(\App\Services\HakAkses::portal(session('user_role'))),
  });
</script>
<script src="{{ asset('js/sesi-idle.js') }}?v={{ filemtime(public_path('js/sesi-idle.js')) }}"></script>
<script src="{{ asset('js/chat-laporan.js') }}?v={{ filemtime(public_path('js/chat-laporan.js')) }}"></script>
<script src="{{ asset('js/notifikasi.js') }}?v={{ filemtime(public_path('js/notifikasi.js')) }}"></script>
