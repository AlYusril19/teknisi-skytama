{{-- Disiplin kerja semua orang: $disiplin = DisiplinTeknisi::hasil(), $orangDisiplin = yang ditampilkan --}}
@php
    use App\Services\Performa\DisiplinTeknisi as D;
    $jumlah = fn ($bagian, $k) => $bagian ? ($bagian[$k] ?: '-') : '-';
@endphp
<div class="card mb-4" id="disiplinPerforma">
    <h5 class="card-header">Disiplin kerja</h5>
    <div class="table-responsive">
        <table class="table" id="tabelDisiplin">
            <thead><tr><th>Nama</th><th>Nilai</th><th class="text-end">Hari wajib</th><th class="text-end">Telat</th><th class="text-end">Tidak hadir</th><th class="text-end">Lupa / cepat pulang</th><th class="text-end">WO bercatatan</th></tr></thead>
            <tbody>
                @forelse ($orangDisiplin as $u => $o)
                    @php $h = $o['hadir']; $telat = $h ? $h['telat'] + $h['telat_ringan'] : 0; $pulang = $h ? $h['lupa_pulang'] + $h['pulang_cepat'] : 0; @endphp
                    <tr>
                        <td>
                            @if (isset($hasil['orang'][$u]))<a class="fw-semibold" href="{{ route('performa.show', ['user' => $u] + $filter) }}#disiplinOrang">{{ $o['nama'] }}</a>@else<span class="fw-semibold">{{ $o['nama'] }}</span>@endif
                            @unless ($o['aktif'])<div class="small text-muted">arsip</div>@endunless
                        </td>
                        <td>@include('admin.performa.nilai_disiplin', ['nilai' => $o['nilai']])</td>
                        <td class="text-end">{{ $h['wajib'] ?? '-' }}</td>
                        <td class="text-end">{{ $telat ?: '-' }}@if ($h && $h['menit_telat'])<div class="small text-muted text-nowrap">{{ \App\Services\Performa\PerformaTeknisi::lama($h['menit_telat']) }}</div>@endif</td>
                        <td class="text-end">{{ $jumlah($h, 'alpa') }}</td>
                        <td class="text-end">{{ $pulang ?: '-' }}</td>
                        <td class="text-end text-nowrap">{{ $o['wo'] ? $o['wo']['bercatatan'] . ' dari ' . $o['wo']['jumlah'] : '-' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center text-muted">Belum ada data absensi atau catatan work order pada periode ini.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="card-body pt-3 small text-muted">
        <p class="mb-1">Hanya mengikuti filter periode{{ $disiplin['dari'] ? ', dihitung sejak ' . \Carbon\Carbon::parse($disiplin['dari'])->format('d-m-Y') : '' }}. Absensi dan catatan work order baru ada sejak fiturnya dipakai. Yang dikecualikan admin tidak dihitung.</p>
        <p class="mb-0">Nilai = rata-rata kehadiran (minimal {{ D::HARI_MIN }} hari wajib) dan work order tanpa catatan disiplin (minimal {{ $disiplin['wo_min'] }} WO). Bila baru satu yang cukup datanya, hanya itu yang dipakai. Tidak hadir mengurangi satu hari penuh; telat dan pulang cepat setengah hari; izin telat dengan potongan ringan dan lupa absen pulang seperempat hari.</p>
    </div>
</div>
