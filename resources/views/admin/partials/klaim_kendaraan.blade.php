{{-- Klaim reimburse kendaraan pribadi (App\Services\KlaimKendaraan), hanya admin berizin reimburse. $klaim kosong = tidak ada kendaraan pribadi --}}
@if ($klaim->isNotEmpty())
    @php
        $rp = fn ($n) => 'Rp ' . number_format((float) $n, 0, ',', '.');
        $km = fn ($n) => \App\Services\BatasTransport::km($n);
        $punyaOld = $errors->any() ? (string) old('user_id') : null;
    @endphp
    <div class="card mb-3" id="klaim-kendaraan">
        <div class="card-body">
            <h6 class="text-muted text-uppercase small mb-2">Klaim kendaraan pribadi</h6>
            @foreach ($klaim as $k)
                <div class="{{ $loop->first ? '' : 'border-top pt-3 mt-3' }}" data-klaim="{{ $k['user_id'] }}">
                    <div class="d-flex justify-content-between align-items-start gap-2">
                        <div><strong>{{ $k['nama'] }}</strong><div class="small text-muted">{{ $k['kendaraan']->nama }} ({{ $k['kendaraan']->jenis }})</div></div>
                        @if ($k['keadaan'] === 'sudah')
                            <span class="badge bg-label-success">Sudah diklaim</span>
                        @endif
                    </div>
                    @if ($k['keadaan'] === 'belum')
                        <div class="small mt-1">
                            BBM {{ $rp($k['bbm_per_km']) }}/km <span class="text-muted">({{ $k['sumber_bbm'] }})</span>
                            @if ($k['penyusutan_per_km'] > 0)
                                + penyusutan {{ $rp($k['penyusutan_per_km']) }}/km
                            @else
                                <div class="text-warning">Penyusutan per km kendaraan ini belum diisi, jadi hanya BBM yang dihitung.</div>
                            @endif
                            @if ($k['cadangan'])
                                <div class="text-warning">Jarak dari {{ $k['kantor'] }} belum diisi, dipakai jarak kantor pusat.</div>
                            @endif
                        </div>
                        <form method="POST" action="{{ route('laporan-admin.klaim-kendaraan', $laporan->id) }}" class="mt-2" data-tarif-klaim="{{ $k['tarif'] }}">
                            @csrf
                            <input type="hidden" name="user_id" value="{{ $k['user_id'] }}">
                            @php $lama = $punyaOld === $k['user_id']; @endphp
                            <label class="form-label small mb-1" for="klaim-km-{{ $k['user_id'] }}">Jarak sekali jalan{{ $k['kantor'] && $k['km'] ? ' dari ' . $k['kantor'] : '' }}</label>
                            <div class="input-group input-group-sm mb-2">
                                <input type="number" id="klaim-km-{{ $k['user_id'] }}" name="jarak_km" class="form-control" step="0.01" min="0.01" max="{{ \App\Services\KantorLaporan::MAKS_KM }}" required placeholder="Isi jaraknya" value="{{ $lama ? old('jarak_km') : $k['km'] }}">
                                <span class="input-group-text">km</span>
                                @if ($k['rute'])<a href="{{ $k['rute'] }}" target="_blank" rel="noopener" class="btn btn-outline-primary">Lihat rute</a>@endif
                            </div>
                            <label class="form-label small mb-1" for="klaim-rp-{{ $k['user_id'] }}">Nominal klaim</label>
                            <div class="input-group input-group-sm mb-1">
                                <span class="input-group-text">Rp</span>
                                <input type="number" id="klaim-rp-{{ $k['user_id'] }}" name="nominal" class="form-control" step="1" min="1" max="{{ \App\Services\KendaraanLaporan::MAKS_REIMBURSE }}" required value="{{ $lama ? old('nominal') : ($k['nominal'] !== null ? (int) $k['nominal'] : '') }}">
                                <button type="submit" class="btn btn-primary">Klaim</button>
                            </div>
                            <div class="small text-muted" data-hitungan-klaim></div>
                        </form>
                    @elseif ($k['keadaan'] === 'diajukan')
                        <div class="small mt-1">Sudah mengajukan nota BBM {{ $rp($k['reimburse']->nominal) }} untuk laporan ini.
                            <a href="{{ route('reimburse-admin.teknisi.show', (int) $k['user_id']) }}">Proses pengajuannya</a></div>
                    @else
                        <div class="small mt-1">{{ $rp($k['reimburse']->nominal_disetujui ?? $k['reimburse']->nominal) }} · {{ \App\Models\Reimburse::STATUS[$k['reimburse']->status] ?? $k['reimburse']->status }}
                            @if ($k['reimburse']->diproses_oleh)<span class="text-muted">oleh {{ $k['reimburse']->diproses_oleh }}</span>@endif
                            · <a href="{{ route('reimburse-admin.teknisi.show', (int) $k['user_id']) }}">Lihat reimburse</a></div>
                    @endif
                </div>
            @endforeach
        </div>
    </div>
    <script>
        document.querySelectorAll('[data-tarif-klaim]').forEach(function (form) {
            const km = form.elements.jarak_km, nominal = form.elements.nominal, info = form.querySelector('[data-hitungan-klaim]');
            const tarif = Number(form.dataset.tarifKlaim) || 0;
            const rp = (n) => 'Rp ' + Math.round(n).toLocaleString('id-ID');
            const hitung = () => Math.round((Number(km.value) || 0) * 2 * tarif);
            const tulis = () => { info.textContent = Number(km.value) > 0 ? String(km.value).replace('.', ',') + ' km x 2 x ' + rp(tarif) + ' = ' + rp(hitung()) : 'Pulang pergi dihitung otomatis dari jarak.'; };
            km.addEventListener('input', () => { nominal.value = hitung() || ''; tulis(); });
            form.addEventListener('submit', () => { setTimeout(() => { form.querySelector('button[type=submit]').disabled = true; }, 0); });
            tulis();
        });
    </script>
@endif
