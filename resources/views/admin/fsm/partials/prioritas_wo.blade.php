{{-- Kartu prioritas work order. $wo, $admin (bool: tampilkan tombol keputusan saran) --}}
@php
    $r = $wo->rating_ringkas ?? [];
    $berjalan = in_array($wo->status, \App\Models\WorkOrder::AKTIF, true);
    $adaIsi = $wo->urgen || $wo->massal || $wo->saran_prioritas || $wo->diutamakan || ! empty($r['dinilai']);
@endphp
@if ($adaIsi)
<div class="card mb-4 {{ $wo->urgen ? 'border border-danger' : ($wo->massal ? 'border border-warning' : '') }}">
    <h5 class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <span>Prioritas</span>
        <span>{!! $wo->badgePrioritas() !!}</span>
    </h5>
    <div class="card-body">
        @if ($wo->urgen)
            <div class="alert alert-danger py-2">
                🚨 <strong>Urgen:</strong> ±{{ $wo->terdampak }} pelanggan terdampak (ambang {{ (int) config('fsm.ambang_urgen', 20) }}). Teknisi & admin sudah dikabari lewat Telegram. Pertimbangkan menambah tim (teknisi lain bisa Gabung).
            </div>
        @endif

        @if ($wo->massal)
            <p class="mb-2">
                <strong>Gangguan massal</strong> (±{{ $wo->terdampak ?? '?' }} pelanggan). Aturan prioritas rating per pelanggan tidak dipakai;
                urutan antar gangguan memakai <strong>nilai blok</strong> = jumlah rating semua pelanggan terdampak{{ $wo->nilai_blok !== null ? ': ' . $wo->nilai_blok : '' }}.
            </p>
            @if (! empty($r['dinilai']))
                <div class="small text-muted mb-2">{{ $r['dinilai'] }} pelanggan dinilai Billing · {{ $r['tinggi'] }} rating tinggi (≥ {{ (int) config('fsm.rating_tinggi', 8) }}) · rata-rata {{ $r['rata'] }}</div>
            @endif
        @endif

        @if (! empty($r['teratas']))
            <div class="fw-semibold small mb-1">{{ $wo->massal ? 'Pulihkan lebih dulu (rating tertinggi di blok ini)' : 'Rating pelanggan' }}</div>
            <ol class="small mb-3 ps-3">
                @foreach (collect($r['teratas'])->take($wo->massal ? 10 : 5) as $t)
                    <li>{{ $t['nama'] }} <span class="text-muted">{{ $t['kode'] }}</span>
                        <span class="badge {{ $t['score'] >= (int) config('fsm.rating_tinggi', 8) ? 'bg-warning text-dark' : 'bg-label-secondary' }}">★ {{ $t['score'] }}</span></li>
                @endforeach
            </ol>
        @elseif ($wo->cakupan !== 'tanpa' && empty($r['dinilai']))
            <div class="small text-muted mb-2">Rating pelanggan belum terbaca dari Billing (belum dinilai atau Billing tidak terhubung saat WO dibuat).</div>
        @endif

        @if ($wo->saran_prioritas === 'menunggu' && $berjalan)
            <div class="alert alert-warning mb-0">
                <div class="mb-2"><i class="bx bx-star"></i> <strong>Saran:</strong> {{ $wo->saran_alasan }}. Pelanggan rating tinggi disarankan menjadi <strong>prioritas utama</strong>.</div>
                <div class="small mb-2">Terima = tampil paling atas di daftar teknisi (setelah gangguan massal). Tolak = mengikuti urutan masuk tiket / work order.</div>
                @if ($admin)
                    <form method="POST" action="{{ route('work-order.saran', $wo->id) }}" class="d-flex gap-2">
                        @csrf
                        <button name="keputusan" value="terima" class="btn btn-sm btn-warning"><i class="bx bx-check me-1"></i> Terima, utamakan</button>
                        <button name="keputusan" value="tolak" class="btn btn-sm btn-outline-secondary">Tolak, sesuai urutan</button>
                    </form>
                @endif
            </div>
        @elseif (in_array($wo->saran_prioritas, ['diterima', 'ditolak'], true))
            <div class="small {{ $wo->saran_prioritas === 'diterima' ? 'text-warning' : 'text-muted' }}">
                Saran rating tinggi {{ $wo->saran_prioritas === 'diterima' ? 'diterima: diutamakan' : 'ditolak: sesuai urutan masuk' }}
                {{ $wo->saran_at ? '(' . $wo->saran_at->format('d-m-Y H:i') . ')' : '' }} · {{ $wo->saran_alasan }}
            </div>
        @endif
    </div>
</div>
@endif
