{{-- Keterangan tagihan yang dibatalkan. Variabel: $penagihan (trashed). --}}
@if ($penagihan->trashed())
    <div class="alert alert-secondary" role="status">
        <strong>Tagihan ini dibatalkan</strong>{{ $penagihan->dibatalkan_at ? ' pada ' . $penagihan->dibatalkan_at->translatedFormat('d M Y H:i') : '' }}.
        @if ($penagihan->alasan_batal) Alasan: {{ $penagihan->alasan_batal }}. @endif
        <span class="d-block small">Laporan dan barangnya sudah dilepas dan bisa ditagih ulang di tagihan lain.</span>
    </div>
@endif
