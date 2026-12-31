{{-- Pesan flash bersama untuk semua layout.
     Pesan sukses hilang sendiri (assets/js/main_js); peringatan & error tetap tampil (alert-tetap) sampai ditutup,
     supaya sempat dibaca dan diperbaiki. --}}
@foreach (['success' => 'success', 'warning' => 'warning', 'error' => 'danger'] as $key => $type)
  @if (session($key))
    <div class="alert alert-{{ $type }} alert-dismissible fade show {{ $key === 'success' ? '' : 'alert-tetap' }}" role="alert">
      {{ session($key) }}
      <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
  @endif
@endforeach

{{-- jarak di luar batas KM & Biaya Transport mitra kosong (setelah laporan disetujui): minta admin mengisi manual --}}
@if (is_array($tm = session('transportManual')))
  <div class="alert alert-warning alert-dismissible fade show alert-tetap d-flex flex-wrap align-items-center gap-2" role="alert">
    <span class="me-auto"><i class="bx bx-error me-1"></i> Uang transport laporan #{{ $tm['laporan_id'] }} masih Rp 0: jarak {{ $tm['jarak'] }} km di luar batas dan Biaya Transport mitra belum diisi. Harap isi manual.</span>
    @if (punyaIzin('tagihan.ubah'))<a href="{{ route('tagihan-laporan.edit', $tm['laporan_id']) }}" class="btn btn-sm btn-outline-primary me-4">Ubah tagihan</a>@endif
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
  </div>
@endif

{{-- laporan yang baru disetujui memakai kendaraan pribadi: klaimnya ada di halaman detail laporan --}}
@if (is_numeric($kk = session('klaimKendaraan')) && punyaIzin('reimburse'))
  <div class="alert alert-info alert-dismissible fade show alert-tetap d-flex flex-wrap align-items-center gap-2" role="alert">
    <span class="me-auto"><i class="bx bx-gas-pump me-1"></i> Laporan #{{ $kk }} memakai kendaraan pribadi.</span>
    <a href="{{ route('laporan-admin.show', $kk) }}#klaim-kendaraan" class="btn btn-sm btn-outline-primary me-4">Buka klaim</a>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
  </div>
@endif

{{-- invoice mitra tidak terdaftar baru terbit (setelah laporan disetujui): tawarkan kirim ke mitra --}}
@if (is_array($inv = session('invoiceTerbit')))
  <div class="alert alert-info alert-dismissible fade show alert-tetap d-flex flex-wrap align-items-center gap-2" role="alert">
    <span class="me-auto"><i class="bx bx-receipt me-1"></i> Invoice <strong>{{ $inv['nomor'] }}</strong> untuk {{ $inv['mitra'] }} sudah terbit.@unless ($inv['adaWa']) No. WhatsApp mitra belum diisi.@endunless</span>
    <a href="{{ $inv['whatsapp'] }}" target="_blank" rel="noopener" class="btn btn-sm btn-success"><i class="bx bxl-whatsapp me-1"></i> Kirim ke mitra</a>
    <a href="{{ $inv['detail'] }}" class="btn btn-sm btn-outline-primary me-4">Buka tagihan</a>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
  </div>
@endif

@if ($errors->any())
  <div class="alert alert-danger alert-dismissible fade show alert-tetap" role="alert" id="alert-messages">
    @foreach ($errors->all() as $error)
      <div>{{ $error }}</div>
    @endforeach
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
  </div>
@endif
