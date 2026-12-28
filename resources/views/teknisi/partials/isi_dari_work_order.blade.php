{{-- Mengisi form laporan kerja dari work order yang sudah selesai. Teknisi tetap bisa mengubah semuanya. --}}
@php
    $mulai = $wo->mulai_at ?? $wo->selesai_at ?? now();
    $jamWo = \App\Services\LaporanDariWorkOrder::jamKerja($wo);
    if ($jamWo['jeda']) { // ada break: jam mulai harus cocok dengan waktu tunda yang ikut terisi
        $mulai = $jamWo['mulai'];
    }
    $selesai = $wo->selesai_at ?? now();
    $isi = [
        'jenis_kegiatan' => \App\Models\JenisPekerjaan::KEGIATAN_LAPORAN[$wo->jenis->kode ?? ''] ?? 'project',
        'tanggal_kegiatan' => $mulai->toDateString(),
        'jam_mulai' => $mulai->format('H:i'),
        'jam_selesai' => $selesai->format('H:i'),
        'tanggal_selesai' => $selesai->toDateString(),
        'keterangan_kegiatan' => \App\Services\LaporanDariWorkOrder::keterangan($wo),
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
