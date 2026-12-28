{{-- Popup untuk tautan <a data-foto href="...">; lihat public/js/foto-popup.js --}}
<style>
    .foto-popup { width: 100vw; height: 100vh; height: 100dvh; max-width: none; max-height: none; margin: 0; padding: 0; border: 0; background: transparent; overflow: hidden; }
    .foto-popup::backdrop { background: rgba(0, 0, 0, .85); }
    .foto-popup[open] { display: flex; align-items: center; justify-content: center; }
    .foto-popup img { max-width: 96vw; max-height: 86vh; border-radius: .35rem; }
    .foto-popup-info { position: absolute; bottom: 1rem; left: 0; right: 0; text-align: center; color: #fff; font-size: .875rem; pointer-events: none; }
    .foto-popup-info a { color: #fff; text-decoration: underline; pointer-events: auto; }
    .foto-popup button { position: absolute; width: 44px; height: 44px; border: 0; border-radius: 50%; background: rgba(0, 0, 0, .55); color: #fff; font-size: 1.75rem; line-height: 1; }
    .foto-popup-tutup { top: .75rem; right: .75rem; }
    .foto-popup-mundur { left: .5rem; top: calc(50% - 22px); }
    .foto-popup-maju { right: .5rem; top: calc(50% - 22px); }
    .foto-popup-satu .foto-popup-mundur, .foto-popup-satu .foto-popup-maju { display: none; }
</style>
<script src="{{ asset('js/foto-popup.js') }}?v={{ filemtime(public_path('js/foto-popup.js')) }}"></script>
