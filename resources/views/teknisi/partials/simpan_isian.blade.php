{{--
    Salinan isian form laporan di HP (App\Services\IsianLaporan, public/js/simpan-isian.js).
    $mode 'form'   : di form laporan; menyimpan dan memulihkan isian. Butuh $isEdit, $laporan, $woLaporan dari form.
    $mode 'daftar' : daftar isian yang belum terkirim + pembersihan salinan yang sudah tersimpan.
--}}
@php
    $cfgIsian = [
        'mode' => $mode,
        'user' => (string) session('user_id'),
        'hari' => \App\Services\IsianLaporan::HARI,
        'beres' => \App\Services\IsianLaporan::beres(),
        'urlBaru' => route('laporan.create'),
        'urlEdit' => route('laporan.edit', '__ID__'),
    ];
    if ($mode === 'form') {
        $cfgIsian += [
            'kunci' => \App\Services\IsianLaporan::kunci($laporan ?? null, $woLaporan ?? null),
            // laporan berubah sejak isian disimpan (mis. rekan mengisi barangnya) = tanya dulu sebelum memulihkan
            'versi' => ! empty($laporan) ? (string) $laporan->updated_at : '',
            'pemilik' => ! empty($laporan) ? (string) $laporan->user_id : (string) session('user_id'),
            'gagal' => session()->hasOldInput(), // server menolak kiriman barusan: langsung pulihkan
        ];
    }
@endphp
@if ($mode === 'daftar')
    <div id="isian-tertunda"></div>
@else
    <div class="modal fade" id="modalIsian" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false" aria-labelledby="modalIsianLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header"><h5 class="modal-title" id="modalIsianLabel">Ada isian yang belum terkirim</h5></div>
                <div class="modal-body">
                    <p class="mb-2" id="isian-ringkas"></p>
                    <p class="small text-muted mb-0" id="isian-catatan"></p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" id="isian-buang">Hapus isian itu</button>
                    <button type="button" class="btn btn-primary" id="isian-lanjut">Lanjutkan isian</button>
                </div>
            </div>
        </div>
    </div>
@endif
<script>window.IsianLaporan = @json($cfgIsian);</script>
<script src="{{ asset('js/simpan-isian.js') }}?v={{ filemtime(public_path('js/simpan-isian.js')) }}"></script>
