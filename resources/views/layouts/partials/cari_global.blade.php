{{-- Pencarian navbar admin: menu (di browser), data lokal (cari.index), dan pelanggan Billing.
     Perilaku: public/js/cari-global.js. Gaya: public/css/app.css bagian "Pencarian global". --}}
@php
  $aksiCari = array_values(array_filter([
      punyaIzin('work_order') ? ['judul' => 'Buat work order', 'url' => route('work-order.create'), 'ikon' => 'bx-plus-circle', 'kata' => 'tambah wo baru tugas'] : null,
      punyaIzin('tiket') ? ['judul' => 'Catat tiket pelanggan', 'url' => route('tiket.create'), 'ikon' => 'bx-plus-circle', 'kata' => 'tambah buat keluhan baru'] : null,
  ]));
  $bisaData = punyaIzin(...\App\Services\PencarianAdmin::IZIN);
  $bisaPelanggan = punyaIzin('pelanggan.lihat') && filled(config('services.billing.url')) && filled(config('services.billing.key'));
  $contohCari = $bisaData ? 'Cari menu, laporan, WO, tagihan…' : 'Cari menu…';
@endphp
<button type="button" class="cari-buka" id="cariBuka" aria-haspopup="dialog" aria-keyshortcuts="Control+K">
  <i class="bx bx-search"></i><span class="teks">{{ $contohCari }}</span><kbd>Ctrl K</kbd>
</button>
<dialog class="cari-dialog" id="cariDialog" aria-label="Pencarian"
        data-pengguna="{{ session('user_id') }}"
        data-url="{{ $bisaData ? route('cari.index') : '' }}"
        data-pelanggan="{{ $bisaPelanggan ? route('pelanggan-billing.cari') : '' }}"
        data-pelanggan-buka="{{ $bisaPelanggan ? route('pelanggan-billing.show', '__ID__') : '' }}"
        data-pelanggan-semua="{{ $bisaPelanggan ? route('pelanggan-billing.index') : '' }}"
        data-aksi='@json($aksiCari, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP)'>
  <div class="cari-kepala">
    <i class="bx bx-search" aria-hidden="true"></i>
    <input type="search" id="cariKotak" placeholder="{{ $contohCari }}" maxlength="100" autocomplete="off" spellcheck="false" enterkeyhint="go"
           role="combobox" aria-label="Cari" aria-expanded="true" aria-autocomplete="list" aria-controls="cariHasil">
    <span class="spinner-border spinner-border-sm" id="cariMemuat" hidden></span>
    <button type="button" class="cari-tutup" id="cariTutup" aria-label="Tutup pencarian"><kbd>Esc</kbd><i class="bx bx-x"></i></button>
  </div>
  <div class="cari-hasil" id="cariHasil" role="listbox" aria-label="Hasil pencarian"></div>
  <div class="cari-kaki" id="cariStatus" role="status"></div>
</dialog>
<script src="{{ asset('js/cari-global.js') }}?v={{ filemtime(public_path('js/cari-global.js')) }}" defer></script>
