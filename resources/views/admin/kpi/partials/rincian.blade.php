{{-- Rincian KPI satu pengguna menurut skema-nya. $n (KpiNilai), $p (pengaturan global saat dihitung) --}}
@php
    $r = $n->rincian ?? [];
    $k = $r['komponen'] ?? [];
    $b = $r['bobot'] ?? [];
    $h = $r['hitungan'] ?? [];
    $o = $r['hitungan_op'] ?? [];
    $ha = $r['hitungan_absen'] ?? [];
    $kurang = $r['pengurangan'] ?? [];
    $komp = \App\Services\Kpi\SkemaKpi::KOMPONEN;
    $dasar = [
        'kecepatan' => ($h['diambil'] ?? 0) . ' WO diambil sendiri, ' . ($h['tepat'] ?? 0) . ' tepat target' . (($h['diambil'] ?? 0) == 0 ? ' (tidak ada data: nilai penuh)' : ''),
        'penyelesaian' => ($h['wo_selesai'] ?? 0) . ' WO selesai, poin ' . ($h['poin'] ?? 0) . ' dari tertinggi ' . ($h['poin_tertinggi'] ?? 0) . ' (sesama skema)',
        'jadwal' => ($h['tepat_jadwal'] ?? 0) . ' dari ' . ($h['berjadwal'] ?? 0) . ' WO berjadwal' . (($h['berjadwal'] ?? 0) == 0 ? ' (tidak ada: nilai penuh)' : ''),
        'kualitas' => 'tiket dibuka kembali ' . ($h['buka_ulang'] ?? 0) . ', keluhan berulang (garansi) ' . ($h['garansi'] ?? 0) . ', laporan direvisi ' . ($h['revisi'] ?? 0) . ', aduan mitra terbukti ' . ($r['aduan'] ?? 0),
        'respon' => ($o['tepat'] ?? 0) . ' tepat dari ' . ($o['tindakan'] ?? 0) . ' tindakan' . (($o['terlewat'] ?? 0) > 0 ? ' + ' . $o['terlewat'] . ' bagian tugas terlewat' : ''),
        'volume' => ($o['tindakan'] ?? 0) . ' dari tertinggi ' . ($o['tindakan_tertinggi'] ?? 0) . ' (sesama skema)',
        'kualitas_op' => 'tiket ditutup lalu dibuka kembali ' . ($o['tutup_ulang'] ?? 0) . (isset($b['kualitas']) ? '' : ', aduan mitra terbukti ' . ($r['aduan'] ?? 0)),
        'kehadiran' => $ha ? ($ha['wajib'] - $ha['alpa']) . ' dari ' . $ha['wajib'] . ' hari wajib (tidak hadir ' . $ha['alpa'] . ')' . ($ha['menunggu'] ? ', ' . $ha['menunggu'] . ' absen masih menunggu persetujuan' : '') : 'tidak ada hari wajib absen (nilai penuh)',
        'ketepatan' => $ha ? ($ha['hadir'] - $ha['telat']) . ' dari ' . $ha['hadir'] . ' hari hadir tanpa telat' : 'tidak ada data (nilai penuh)',
    ];
    $labelKurang = [
        'telat' => 'telat ambil WO (' . ($h['telat'] ?? 0) . ')', 'telat_urgen' => 'telat WO urgen (' . ($h['telat_urgen'] ?? 0) . ')',
        'buka_ulang' => 'tiket dibuka kembali', 'revisi' => 'laporan direvisi',
        'telat_op' => 'telat menindak (' . ($o['telat'] ?? 0) . ')', 'terlewat' => 'tugas terlewat', 'tutup_ulang' => 'tiket ditutup lalu dibuka kembali',
        'aduan' => 'aduan mitra (' . ($r['aduan'] ?? 0) . ')',
        'garansi' => 'keluhan berulang / garansi (' . ($h['garansi'] ?? 0) . ')', 'telat_mulai' => 'terlambat mulai (' . ($h['telat_mulai'] ?? 0) . ')',
        'lama_kerja' => 'status tidak diperbarui (' . ($h['lama_kerja'] ?? 0) . ')', 'sekaligus' => 'status dibuat sekaligus (' . ($h['sekaligus'] ?? 0) . ')',
        'lokasi' => 'di luar lokasi / tanpa GPS (' . ($h['lokasi'] ?? 0) . ')', 'laporan' => 'laporan terlambat (' . ($h['laporan'] ?? 0) . ')',
        'absen_telat' => 'telat absen (' . ($ha['telat'] ?? 0) . ')', 'absen_telat_menit' => 'menit telat absen (' . ($ha['menit_telat'] ?? 0) . ')',
        'absen_telat_ringan' => 'izin telat potongan ringan (' . ($ha['telat_ringan'] ?? 0) . ')', 'absen_alpa' => 'tidak hadir (' . ($ha['alpa'] ?? 0) . ')',
        'tutup_kerja' => 'WO dikerjakan ditutup otomatis (' . ($h['tutup_kerja'] ?? 0) . ')', 'tutup_tunda' => 'WO tertunda ditutup otomatis (' . ($h['tutup_tunda'] ?? 0) . ')',
        'wo_terlantar' => 'WO belum diambil dibatalkan otomatis (' . ($o['wo_terlantar'] ?? 0) . ')', 'tiket_terlantar' => 'tiket ditutup otomatis (' . ($o['tiket_terlantar'] ?? 0) . ')',
        'absen_lupa_pulang' => 'lupa absen pulang (' . ($ha['lupa_pulang'] ?? 0) . ')', 'absen_pulang_cepat' => 'pulang cepat (' . ($ha['pulang_cepat'] ?? 0) . ')',
    ];
    $bonusDasar = collect([
        isset($r['hitungan']) ? ($h['luar_jam'] ?? 0) . ' kali ambil / gabung di luar jam kerja' : null,
        isset($r['hitungan_op']) ? ($o['luar_kantor'] ?? 0) . ' tindakan di luar jam kerja / shift' : null,
        ! empty($ha['awal']) ? $ha['awal'] . ' hari datang lebih awal (+' . ($ha['bonus_awal'] ?? 0) . ')' : null,
    ])->filter()->implode(', ');
@endphp
@if (! empty($r['kosong']))
    <div class="text-muted small">Tidak ada kegiatan yang dinilai pada periode ini (nilai dari koreksi admin).</div>
@else
@if (! empty($r['skema']))
    <div class="small text-muted mb-2">Skema: <strong>{{ $r['skema']['nama'] }}</strong>
        @isset($r['jam_kantor']) · jadwal kerja: {{ $r['jam_kantor'] }} @endisset
        @if (($r['rupiah'] ?? null) !== null) · Rp {{ number_format($r['rupiah'], 0, ',', '.') }} per poin @endif
    </div>
@endif
<table class="table table-sm mb-3">
    <thead><tr><th>Tanggung jawab</th><th>Dasar</th><th class="text-end">Nilai</th></tr></thead>
    <tbody>
        @foreach ($k as $kode => $nilai)
            <tr><td>{{ $komp[$kode]['label'] ?? $kode }}</td>
                <td class="small">{{ $dasar[$kode] ?? '' }}</td>
                <td class="text-end">{{ $nilai }}@isset($b[$kode]) / {{ $b[$kode] + 0 }}@endisset</td></tr>
        @endforeach
        <tr class="table-success"><td>Bonus</td><td class="small">{{ $bonusDasar ?: '-' }}@isset($r['bonus_maks']) (maks {{ $r['bonus_maks'] + 0 }})@endisset</td><td class="text-end">+{{ $r['bonus'] ?? 0 }}</td></tr>
        @if (! empty($r['bonus_luar_batas']))
            <tr class="table-success"><td>Bonus urgensi</td><td class="small">{{ $ha['urgensi'] ?? 0 }} kali diminta datang (urgensi), di luar batas bonus</td><td class="text-end">+{{ $r['bonus_luar_batas'] }}</td></tr>
        @endif
        <tr class="table-danger"><td>Pengurangan</td>
            <td class="small">{{ collect($kurang)->map(fn ($v, $x) => ($labelKurang[$x] ?? $x) . ' −' . $v)->implode(', ') }}</td>
            <td class="text-end">−{{ array_sum($kurang) }}</td></tr>
        <tr class="fw-semibold"><td colspan="2">Nilai sistem</td><td class="text-end">{{ $n->nilai_sistem }}</td></tr>
        @if ($n->koreksi !== null)
            <tr class="table-warning"><td>Koreksi admin</td><td class="small">{{ $n->koreksi_alasan }} @if ($n->koreksi_at)<span class="text-muted">({{ $n->koreksi_at->format('d-m-Y H:i') }})</span>@endif</td>
                <td class="text-end fw-semibold">{{ $n->koreksi }}</td></tr>
        @endif
    </tbody>
</table>

@if (! empty($r['telat_daftar']))
    <div class="small fw-semibold">Terlambat mengambil WO (menit di dalam jam kerja)</div>
    <ul class="small mb-3">@foreach ($r['telat_daftar'] as $t)<li>{{ $t['nomor'] }}: {{ $t['menit'] }} menit (target {{ $t['target'] }})</li>@endforeach</ul>
@endif
@if (! empty($r['telat_op_daftar']))
    <div class="small fw-semibold">Terlambat menindak (menit di dalam jam kerja / shift pelaku)</div>
    <ul class="small mb-3">@foreach ($r['telat_op_daftar'] as $t)<li>{{ $t['tugas'] }}: {{ $t['menit'] }} menit (target {{ $t['target'] }})</li>@endforeach</ul>
@endif
@if (! empty($r['terlewat_daftar']))
    <div class="small fw-semibold">Tugas terlewat bulan ini ({{ $r['jumlah_terlewat'] ?? count($r['terlewat_daftar']) }}, dibagi ke yang bertugas kantor)</div>
    <ul class="small mb-3">@foreach ($r['terlewat_daftar'] as $t)<li>{{ $t }}</li>@endforeach</ul>
@endif
@if (! empty($r['kecuali_op_daftar']))
    <div class="small fw-semibold">Gangguan sengaja dimatikan / dijadwalkan / dikecualikan bulan ini ({{ $r['jumlah_kecuali_op'] ?? count($r['kecuali_op_daftar']) }}) — tidak dihitung terlewat</div>
    <ul class="small mb-3">@foreach ($r['kecuali_op_daftar'] as $t)<li>{{ $t['sasaran'] }} · {{ $t['jenis'] }}@if (! empty($t['alasan'])): <span class="text-muted">{{ $t['alasan'] }}</span>@endif</li>@endforeach</ul>
@endif
@if (! empty($r['terlantar_daftar']))
    <div class="small fw-semibold">WO / tiket terbengkalai yang ditutup otomatis</div>
    <ul class="small mb-3">@foreach ($r['terlantar_daftar'] as $t)<li>{{ $t['tanggal'] }} · {{ $t['tugas'] }}</li>@endforeach</ul>
@endif
@if (! empty($r['disiplin_daftar']))
    <div class="small fw-semibold">Catatan disiplin & garansi (mengurangi nilai; bisa diajukan pengecualian di halaman tugas)</div>
    <ul class="small mb-3">@foreach ($r['disiplin_daftar'] as $t)
        <li>{{ $t['tanggal'] }} · {{ $t['nomor'] }} · <strong>{{ $t['jenis'] }}</strong>@if ($t['bobot'] != 1) (porsi {{ $t['bobot'] * 100 }}%)@endif @if ($t['status'] === 'diajukan')<span class="badge bg-label-warning">pengecualian diajukan</span>@endif<div class="text-muted">{{ $t['ket'] }}</div></li>
    @endforeach</ul>
@endif

@if (! empty($r['absen_daftar']))
    <div class="small fw-semibold">Catatan absensi (yang dikecualikan admin tidak dihitung; alasan diajukan di halaman Absen Saya)</div>
    <ul class="small mb-3">@foreach ($r['absen_daftar'] as $t)
        <li>{{ $t['tanggal'] }} · <strong>{{ $t['jenis'] }}</strong>@if ($t['status'] === 'diajukan') <span class="badge bg-label-warning">alasan diajukan</span>@endif
            @if (! empty($t['ket']))<div class="text-muted">{{ $t['ket'] }}</div>@endif</li>
    @endforeach</ul>
@endif

@if (! empty($r['jadwal_ulang_daftar']))
    <div class="small fw-semibold">Jadwal ulang WO (pelanggan tidak di rumah) — tepat jadwal dihitung dari jadwal baru</div>
    <ul class="small mb-3">@foreach ($r['jadwal_ulang_daftar'] as $t)
        <li>{{ $t['nomor'] }}: {{ $t['jadwal_lama'] ?? 'tanpa jadwal' }} → {{ $t['jadwal_baru'] }} · {{ $t['alasan'] }}
            @if ($t['status'] === 'ditolak')<span class="badge bg-label-danger">ditolak admin</span>@if (! empty($t['catatan_admin']))<span class="text-muted"> {{ $t['catatan_admin'] }}</span>@endif @endif</li>
    @endforeach</ul>
@endif

@if (! empty($r['wo']))
    <div class="small fw-semibold">Work order selesai</div>
    <div class="table-responsive">
    <table class="table table-sm small mb-0">
        <thead><tr><th>WO</th><th>Jenis</th><th>Porsi</th><th>Poin</th><th>Jadwal</th></tr></thead>
        <tbody>
            @foreach ($r['wo'] as $w)
                <tr>
                    <td>{{ $w['nomor'] }}</td>
                    <td>{{ $w['jenis'] }}</td>
                    <td>{{ $w['porsi'] }}%
                        @unless ($w['porsi_otomatis'])<span class="badge bg-label-warning" title="{{ $w['porsi_alasan'] }}">diubah admin</span>
                            <div class="text-muted">{{ $w['porsi_alasan'] }}</div>@endunless</td>
                    <td>{{ $w['poin'] }}</td>
                    <td>{{ $w['tepat_jadwal'] === null ? '-' : ($w['tepat_jadwal'] ? 'tepat' : 'lewat') }}
                        @if (! empty($w['jadwal_ulang']))<span class="badge bg-label-info" title="dijadwal ulang karena pelanggan tidak di rumah">jadwal ulang {{ $w['jadwal_ulang'] }}×</span>@endif</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    </div>
@endif
@endif
