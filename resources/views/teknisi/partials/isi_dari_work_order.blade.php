{{-- Mengisi form laporan kerja dari work order yang sudah selesai. Teknisi tetap bisa mengubah semuanya. --}}
@php
    $mulai = $wo->mulai_at ?? $wo->selesai_at ?? now();
    $selesai = $wo->selesai_at ?? now();
    $isi = [
        'jenis_kegiatan' => \App\Models\JenisPekerjaan::KEGIATAN_LAPORAN[$wo->jenis->kode ?? ''] ?? 'project',
        'tanggal_kegiatan' => $mulai->toDateString(),
        'jam_mulai' => $mulai->format('H:i'),
        'jam_selesai' => $selesai->format('H:i'),
        'tanggal_selesai' => $selesai->toDateString(),
        'keterangan_kegiatan' => '[' . $wo->nomor . '] ' . ($wo->jenis->nama ?? '') . ' - ' . $wo->sasaran()
            . ($wo->pelanggan->isNotEmpty() ? ' (' . $wo->pelanggan->map(fn ($p) => $p->snapshot['kode'] ?? $p->snapshot['nama'] ?? '')->filter()->implode(', ') . ')' : '')
            . "\n" . $wo->deskripsi
            . ($wo->catatan_teknisi ? "\nHasil: " . $wo->catatan_teknisi : ''),
        'alamat_kegiatan' => $wo->alamatTampil() === '-' ? '' : $wo->alamatTampil(),
    ];
    // WO dari booking mitra: laporan menjadi laporan Mitra untuk pelanggan & jenis pekerjaan booking
    $bookingWo = \App\Models\BookingMitra::untukWorkOrder($wo->id);
    if ($bookingWo) {
        $isi = ['jenis_kegiatan' => 'mitra', 'customer_id' => (string) $bookingWo->customer_id, 'jenis_pekerjaan_mitra' => $bookingWo->jenis_pekerjaan] + $isi;
    }
@endphp
<script>
document.addEventListener('DOMContentLoaded', function () {
    const isi = @json($isi);
    Object.entries(isi).forEach(([id, nilai]) => {
        const el = document.getElementById(id);
        if (!el || nilai === null || nilai === '') return;
        el.value = nilai;
        if (id === 'tanggal_selesai') el.dataset.diubah = '1';
        el.dispatchEvent(new Event('change', { bubbles: true }));
    });
});
</script>
