{{-- Pilihan saat menekan Tunda (ProgresWorkOrder). Break dikirim lewat #formAksi. Variabel: $wo, $sisaJu, $maksJu. --}}
@php $bukaJadwal = $errors->hasAny(['jadwal_baru', 'foto', 'alasan']) || old('jadwal_baru'); @endphp
<div class="modal fade" id="modalTunda" tabindex="-1" aria-labelledby="judulTunda" aria-hidden="true" data-buka="{{ $bukaJadwal ? 1 : 0 }}">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="judulTunda">Tunda pekerjaan</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <div class="btn-group w-100 mb-3" role="group" aria-label="Jenis tunda">
                    <input type="radio" class="btn-check" name="pilih_tunda" id="tundaBreak" value="break" @checked(! $bukaJadwal)>
                    <label class="btn btn-outline-primary" for="tundaBreak">Break</label>
                    <input type="radio" class="btn-check" name="pilih_tunda" id="tundaJadwal" value="jadwal" @checked($bukaJadwal)>
                    <label class="btn btn-outline-primary" for="tundaJadwal">Jadwal ulang</label>
                </div>
                <div data-tunda="break" class="{{ $bukaJadwal ? 'd-none' : '' }}">
                    <p class="small text-muted">Berhenti sebentar lalu lanjut lagi. Waktu break otomatis masuk ke laporan, tidak perlu diisi ulang.</p>
                    <label class="form-label" for="pilihJeda">Alasan</label>
                    <select class="form-select mb-3" id="pilihJeda">
                        @foreach (\App\Services\JedaLaporan::ALASAN as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach
                    </select>
                    <label class="form-label" for="catatanJeda">Catatan <span class="text-muted small">(opsional)</span></label>
                    <input type="text" class="form-control mb-3" id="catatanJeda" maxlength="250">
                    <button type="button" class="btn btn-primary w-100" id="mulaiBreak">Mulai break</button>
                    <div class="small text-muted mt-2">Tekan <strong>Lanjutkan kerja</strong> saat mulai bekerja lagi.</div>
                </div>
                <div data-tunda="jadwal" class="{{ $bukaJadwal ? '' : 'd-none' }}">
                    <p class="small text-muted">Pelanggan tidak di rumah? Jadwalkan ulang dengan foto bukti. Tidak mengurangi KPI. Admin dikabari dan bisa menolak. Sisa {{ $sisaJu }} dari {{ $maksJu }} kali untuk WO ini.</p>
                    @include('teknisi.partials.form_jadwal_ulang')
                </div>
            </div>
        </div>
    </div>
</div>
