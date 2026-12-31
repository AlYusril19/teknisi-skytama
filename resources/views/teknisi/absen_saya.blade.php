@extends($admin ? 'layouts.app_sneat_admin' : 'layouts.app_sneat')

@section('title', 'Absen Saya')

@section('content')
@php
    $sahBadge = ['sah' => 'success', 'menunggu' => 'warning', 'disetujui' => 'info', 'ditolak' => 'danger'];
    $statusBadge = ['awal' => 'primary', 'tepat' => 'success', 'telat' => 'warning', 'tidak_hadir' => 'danger'];
@endphp
<h4 class="fw-bold mb-1">Absen Saya</h4>
@if ($magang)
    <p class="small mb-2"><span class="badge bg-label-info">Divisi Magang</span> Absen di luar area disetujui oleh {{ \App\Services\PicMagang::untuk((int) session('user_id')) ? 'PIC magang kantor Anda' : 'admin magang' }}.</p>
@endif
@if (! empty($sapaan))
    @php $ikonSapaan = ['pagi' => 'bx-sun', 'tepat' => 'bx-like', 'awal' => 'bx-trophy', 'sakit' => 'bx-plus-medical', 'izin' => 'bx-calendar-check', 'kembali' => 'bx-happy-heart-eyes', 'izin_telat' => 'bx-time-five']; @endphp
    <div class="alert alert-primary d-flex align-items-center gap-2 mb-3" id="absenSapaan" data-jenis="{{ $sapaan['jenis'] }}">
        <i class="bx {{ $ikonSapaan[$sapaan['jenis']] ?? 'bx-smile' }} fs-4"></i><span>{{ $sapaan['teks'] }}</span>
    </div>
@endif

@if (! empty($arahAbsen))
    <div class="alert alert-warning d-flex flex-wrap align-items-center gap-2 mb-3" id="absenArahkan">
        <i class="bx bx-alarm fs-4"></i>
        <span class="me-auto">Anda belum absen masuk untuk shift hari ini. Silakan absen dulu sebelum mulai bekerja.</span>
        <form method="POST" action="{{ route($r . '.lewati') }}" class="m-0">
            @csrf
            <button class="btn btn-sm btn-outline-secondary">Lewati dulu</button>
        </form>
    </div>
@elseif (! empty($tujuanAbsen) && $wajib && in_array($keadaan['aksi'] ?? null, ['pulang', 'selesai'], true))
    <div class="alert alert-success d-flex flex-wrap align-items-center gap-2 mb-3" id="absenLanjut">
        <i class="bx bx-check-circle fs-4"></i><span class="me-auto">Absen masuk sudah tercatat.</span>
        <a href="{{ $tujuanAbsen }}" class="btn btn-sm btn-success">Lanjut ke halaman tadi</a>
    </div>
@endif

@if ($wajib && $wajahAktif && $wajah)
    @php $rw = route($r . '.wajah'); @endphp
    @if ($wajah['menunggu'])
        <div class="alert alert-info small"><i class="bx bx-time-five"></i> Pendaftaran wajah Anda menunggu persetujuan {{ $magang ? 'admin magang' : 'admin' }}. Sementara itu absen tetap bisa, tetapi menunggu persetujuan.</div>
    @elseif (! $wajah['terdaftar'])
        <div class="alert alert-warning small d-flex flex-wrap align-items-center gap-2"><span><i class="bx bx-face"></i> Wajah Anda belum terdaftar. Tanpa wajah terdaftar, setiap absen menunggu persetujuan admin.
            @if ($wajah['ditolak'])<br>Pendaftaran terakhir ditolak{{ $wajah['ditolak']->catatan_putus ? ': ' . $wajah['ditolak']->catatan_putus : '' }}.@endif</span>
            <a href="{{ $rw }}" class="btn btn-sm btn-warning ms-auto">Daftarkan wajah</a></div>
    @elseif ($wajah['kedaluwarsa'])
        <div class="alert alert-danger small d-flex flex-wrap align-items-center gap-2"><span><i class="bx bx-error"></i> Pendaftaran wajah Anda sudah kedaluwarsa. Absen akan menunggu persetujuan sampai Anda daftar ulang.</span>
            <a href="{{ $rw }}" class="btn btn-sm btn-danger ms-auto">Daftar ulang</a></div>
    @elseif ($wajah['segera'])
        <div class="alert alert-warning small d-flex flex-wrap align-items-center gap-2"><span><i class="bx bx-bell"></i> Pendaftaran wajah berlaku sampai {{ $wajah['terdaftar']->berlaku_sampai->format('d-m-Y') }} ({{ $wajah['sisa_hari'] }} hari lagi). Silakan daftar ulang.</span>
            <a href="{{ $rw }}" class="btn btn-sm btn-outline-warning ms-auto">Daftar ulang</a></div>
    @else
        <p class="small text-muted mb-2"><i class="bx bx-face"></i> Wajah terdaftar sampai {{ $wajah['terdaftar']->berlaku_sampai?->format('d-m-Y') }}</p>
    @endif
@endif

@if (! $wajib)
    <div class="alert alert-info">Anda belum terdaftar di Jadwal Kerja, jadi belum perlu absen. Hubungi {{ $magang ? 'admin magang' : 'admin' }} bila seharusnya terdaftar.</div>
@else
<div class="row g-4">
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-body">
                @php $k = $keadaan; @endphp
                @if ($k['aksi'] === 'masuk' || $k['aksi'] === 'pulang')
                    <div class="d-flex justify-content-between align-items-start mb-2">
                        <div>
                            <div class="text-muted small">Shift {{ $k['tanggal']->translatedFormat('l, d M Y') }}</div>
                            <div class="fs-5 fw-semibold">{{ $k['jadwal']['label'] }}</div>
                        </div>
                        <span class="badge bg-label-{{ $k['aksi'] === 'masuk' ? 'primary' : 'success' }} fs-6">Absen {{ $k['aksi'] }}</span>
                    </div>
                    @if ($sedangUlang)
                        <div class="alert alert-info small py-2 d-flex flex-wrap align-items-center gap-2">
                            <span class="me-auto"><i class="bx bx-refresh"></i> Absen {{ $k['aksi'] }} ulang. Percobaan ini menggantikan absen {{ $k['aksi'] }} sebelumnya yang menunggu persetujuan; jam absen memakai jam saat dikirim.</span>
                            <a href="{{ route($r . '.index') }}" class="btn btn-sm btn-outline-secondary">Batal</a>
                        </div>
                    @elseif (($k['ulang'] ?? null) === 'masuk' && $k['absen'])
                        @include('teknisi.partials.absen_ulang', ['jenisUlang' => 'masuk', 'a' => $k['absen']])
                    @elseif ($k['absen'] && $k['aksi'] === 'masuk' && $k['absen']->masuk_sah === 'ditolak')
                        <div class="alert alert-warning small py-2"><i class="bx bx-error"></i> Absen masuk sebelumnya ditolak{{ $k['absen']->masuk_catatan_putus ? ': ' . $k['absen']->masuk_catatan_putus : '' }}. Silakan absen masuk ulang.</div>
                    @elseif ($k['absen'] && $k['aksi'] === 'pulang' && $k['absen']->pulang_sah === 'ditolak')
                        <div class="alert alert-warning small py-2"><i class="bx bx-error"></i> Absen pulang sebelumnya ditolak{{ $k['absen']->pulang_catatan_putus ? ': ' . $k['absen']->pulang_catatan_putus : '' }}. Silakan absen pulang ulang.</div>
                    @endif
                    @if ($k['aksi'] === 'masuk')
                        <p class="small text-muted mb-3">Toleransi telat {{ $toleransi }} menit. Lewat setengah shift tanpa izin dihitung tidak hadir.</p>
                    @else
                        <p class="small text-muted mb-3">Masuk {{ $k['absen']->masuk_at->format('H:i') }}
                            @if ($k['absen']->status)<span class="badge bg-label-{{ $statusBadge[$k['absen']->status] ?? 'secondary' }}">{{ \App\Models\Absensi::STATUS[$k['absen']->status] }}</span>@endif.
                            Jangan lupa absen pulang.</p>
                    @endif

                    <form method="POST" action="{{ route($r . '.kirim', $k['aksi']) }}" enctype="multipart/form-data" id="formAbsen">
                        @csrf
                        <input type="hidden" name="lat" id="absenLat">
                        <input type="hidden" name="lng" id="absenLng">
                        <input type="hidden" name="akurasi" id="absenAkurasi">
                        <input type="hidden" name="cara" id="absenCara" value="kamera">
                        <input type="hidden" name="wajah" id="absenWajah">
                        <input type="hidden" name="kedip" id="absenKedip" value="0">

                        @if ($wajahAktif)
                        <div class="aw-wadah mb-2" id="kotakKamera">
                            <video id="absenVideo" autoplay playsinline muted></video>
                            <img id="absenPratinjau" class="d-none" alt="Selfie">
                            <div id="absenKameraPesan" class="position-absolute top-50 start-50 translate-middle text-white small p-3 text-center w-100">Menyalakan kamera…</div>
                        </div>
                        @else
                        <div class="ratio ratio-4x3 bg-dark rounded mb-2 overflow-hidden position-relative" id="kotakKamera">
                            <video id="absenVideo" autoplay playsinline muted style="object-fit:cover;transform:scaleX(-1)"></video>
                            <img id="absenPratinjau" class="d-none" style="object-fit:cover" alt="Selfie">
                            <div id="absenKameraPesan" class="d-flex align-items-center justify-content-center text-white small p-3 text-center">Menyalakan kamera…</div>
                        </div>
                        @endif
                        <input type="file" name="foto" id="absenFoto" accept="image/*" capture="user" class="form-control mb-2 d-none" required>

                        <div class="small mb-2" id="absenLokasi"><i class="bx bx-loader-alt bx-spin"></i> Mencari lokasi…</div>

                        <input type="text" name="catatan" class="form-control form-control-sm mb-3" maxlength="255" placeholder="Catatan (opsional), mis. alasan absen di luar area">

                        <div class="d-flex gap-2 flex-wrap">
                            <button type="button" class="btn btn-outline-primary" id="btnAmbil" disabled><i class="bx bx-camera me-1"></i> Ambil selfie</button>
                            <button type="button" class="btn btn-outline-secondary d-none" id="btnUlang"><i class="bx bx-refresh me-1"></i> Ulangi</button>
                            <button type="submit" class="btn btn-primary ms-auto" id="btnKirim" disabled><i class="bx bx-check me-1"></i> Kirim absen {{ $k['aksi'] }}</button>
                        </div>
                        <div class="form-text">Waktu absen memakai jam server saat tombol Kirim ditekan. Di luar area kerja tetap bisa absen, tetapi menunggu persetujuan admin.</div>
                    </form>
                @elseif ($k['aksi'] === 'selesai')
                    <div class="text-center py-4">
                        <i class="bx bx-check-circle text-success" style="font-size:3rem"></i>
                        <div class="fw-semibold mt-2">Absen shift {{ $k['tanggal']->format('d-m-Y') }} sudah lengkap</div>
                        <div class="text-muted small">Masuk {{ optional($k['absen']->masuk_at)->format('H:i') }} · Pulang {{ optional($k['absen']->pulang_at)->format('H:i') ?? '-' }}</div>
                    </div>
                    @if (($k['ulang'] ?? null) === 'pulang')
                        @include('teknisi.partials.absen_ulang', ['jenisUlang' => 'pulang', 'a' => $k['absen']])
                    @endif
                @else
                    <div class="text-center py-4">
                        <i class="bx bx-time-five text-muted" style="font-size:3rem"></i>
                        @if ($k['berikut'])
                            <div class="fw-semibold mt-2">Shift berikutnya: {{ $k['berikut']['mulai']->translatedFormat('l H:i') }} ({{ $k['berikut']['label'] }})</div>
                            <div class="text-muted small">Absen masuk dibuka {{ $k['berikut']['buka']->format('H:i') }}.</div>
                        @else
                            <div class="fw-semibold mt-2">Tidak ada shift yang bisa diabsen sekarang.</div>
                        @endif
                    </div>
                @endif
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        @if ($izinSiap)
        @php $catatanTerbuka = $catatanSaya->whereIn('status', ['aktif', 'diajukan']); @endphp
        @if ($catatanTerbuka->isNotEmpty())
        <div class="card mb-4 border border-warning">
            <div class="card-header"><h6 class="mb-0"><i class="bx bx-error-circle text-warning"></i> Catatan disiplin absen</h6>
                <div class="small text-muted">Bila ada kendala, ajukan alasan. Admin bisa mengecualikan catatan ini.</div></div>
            <ul class="list-group list-group-flush">
                @foreach ($catatanTerbuka as $c)
                <li class="list-group-item">
                    <div class="d-flex justify-content-between align-items-start gap-2">
                        <div><strong>{{ $c->uraian() }}</strong><div class="small text-muted">{{ $c->tanggal->translatedFormat('l, d M Y') }}</div></div>
                        <span class="badge bg-label-{{ \App\Models\AbsenCatatan::STATUS[$c->status][1] }}">{{ \App\Models\AbsenCatatan::STATUS[$c->status][0] }}</span>
                    </div>
                    @if ($c->status === 'aktif')
                        @if ($c->catatan_putus)<div class="small text-danger mt-1">Admin: {{ $c->catatan_putus }}</div>@endif
                        <form method="POST" action="{{ route($r . '.catatan.ajukan', $c->id) }}" class="d-flex gap-2 mt-2">
                            @csrf
                            <input type="text" name="alasan" class="form-control form-control-sm" maxlength="1000" placeholder="Alasan / kendala" required>
                            <button class="btn btn-sm btn-outline-primary text-nowrap">Ajukan</button>
                        </form>
                    @else
                        <div class="small mt-1">Alasan: {{ $c->alasan }}</div>
                    @endif
                </li>
                @endforeach
            </ul>
        </div>
        @endif

        <div class="card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h6 class="mb-0">Izin telat / setengah hari</h6>
                <span class="small text-muted">Sisa izin telat bulan ini: {{ $sisaIzinTelat }}</span>
            </div>
            <div class="card-body">
                @if (empty($pilihanIzin))
                    <p class="small text-muted mb-0">Tidak ada shift yang bisa diajukan izinnya (izin diajukan sebelum shift mulai). Bila shift sudah berjalan, hubungi {{ $magang ? 'admin magang' : 'admin' }} lewat telepon.</p>
                @else
                <button class="btn btn-sm btn-outline-primary" type="button" data-bs-toggle="collapse" data-bs-target="#formIzin"><i class="bx bx-plus"></i> Ajukan izin</button>
                <form method="POST" action="{{ route($r . '.izin.store') }}" class="collapse mt-3 {{ $errors->has('alasan') || $errors->has('jam_tiba') ? 'show' : '' }}" id="formIzin">
                    @csrf
                    <input type="hidden" name="lat" id="izinLat"><input type="hidden" name="lng" id="izinLng">
                    <div class="row g-2">
                        <div class="col-sm-6">
                            <label class="form-label small">Shift</label>
                            <select name="tanggal" class="form-select form-select-sm" required>
                                @foreach ($pilihanIzin as $p)
                                    <option value="{{ $p['tanggal']->toDateString() }}" @selected(old('tanggal') === $p['tanggal']->toDateString())>{{ $p['tanggal']->translatedFormat('D d M') }} · {{ $p['label'] }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-sm-6">
                            <label class="form-label small">Jenis</label>
                            <select name="jenis" class="form-select form-select-sm" id="izinJenis">
                                <option value="telat" @selected(old('jenis') !== 'setengah_hari') @disabled($sisaIzinTelat < 1)>Izin telat{{ $sisaIzinTelat < 1 ? ' (batas habis)' : '' }}</option>
                                <option value="setengah_hari" @selected(old('jenis') === 'setengah_hari' || $sisaIzinTelat < 1)>Setengah hari (masuk pertengahan shift)</option>
                            </select>
                        </div>
                        <div class="col-sm-6" id="izinJamWadah">
                            <label class="form-label small">Perkiraan jam tiba</label>
                            <input type="time" name="jam_tiba" class="form-control form-control-sm" value="{{ old('jam_tiba') }}">
                        </div>
                        <div class="col-12">
                            <label class="form-label small">Alasan</label>
                            <textarea name="alasan" class="form-control form-control-sm" rows="2" maxlength="500" required>{{ old('alasan') }}</textarea>
                        </div>
                    </div>
                    <button class="btn btn-sm btn-primary mt-2">Kirim izin</button>
                    <div class="form-text">Izin yang belum diputuskan tetap mencegah dianggap tidak hadir. Admin memutuskan tanpa potongan atau potongan ringan.</div>
                </form>
                @endif
                @if ($izinSaya->isNotEmpty())
                <ul class="list-unstyled small mt-3 mb-0">
                    @foreach ($izinSaya as $iz)
                    <li class="d-flex flex-wrap justify-content-between align-items-center gap-1 border-top py-1">
                        <span>{{ $iz->tanggal->format('d-m') }} · {{ \App\Models\AbsenIzin::JENIS[$iz->jenis] }}{{ $iz->jam_tiba ? ' (tiba ' . substr($iz->jam_tiba, 0, 5) . ')' : '' }}{{ $iz->dicatat_oleh ? ' · lewat telepon' : '' }}</span>
                        <span>
                            <span class="badge bg-label-{{ \App\Models\AbsenIzin::STATUS[$iz->status][1] }}">{{ \App\Models\AbsenIzin::STATUS[$iz->status][0] }}{{ $iz->potongan ? ' · ' . strtolower(\App\Models\AbsenIzin::POTONGAN[$iz->potongan]) : '' }}</span>
                            @if ($iz->status === 'menunggu')
                            <form method="POST" action="{{ route($r . '.izin.batal', $iz->id) }}" class="d-inline" onsubmit="return confirm('Batalkan izin ini?')">@csrf<button class="btn btn-link btn-sm p-0 ms-1">Batal</button></form>
                            @endif
                        </span>
                        @if ($iz->catatan_putus)<span class="w-100 text-muted">Admin: {{ $iz->catatan_putus }}</span>@endif
                    </li>
                    @endforeach
                </ul>
                @endif
            </div>
        </div>
        @endif

        @if ($pushSiap)
        <div class="card mb-4" id="kartuPush">
            <div class="card-body py-3">
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <i class="bx bx-bell fs-4 text-primary"></i>
                    <div class="flex-grow-1">
                        <div class="fw-semibold">Notifikasi pengingat absen</div>
                        <div class="small text-muted" id="pushStatus">Memeriksa perangkat ini…</div>
                    </div>
                    <button type="button" class="btn btn-sm btn-primary d-none" id="pushNyala">Aktifkan</button>
                    <button type="button" class="btn btn-sm btn-outline-primary d-none" id="pushUji">Kirim uji</button>
                    <button type="button" class="btn btn-sm btn-outline-secondary d-none" id="pushMati">Matikan</button>
                </div>
            </div>
        </div>
        @endif

        <div class="card mb-4">
            <div class="card-header"><h6 class="mb-0">Bulan {{ $bulan->translatedFormat('F Y') }}</h6></div>
            <div class="card-body">
                @if ($ringkas)
                <div class="row text-center g-2">
                    <div class="col-4"><div class="fs-4 fw-bold">{{ $ringkas['hadir'] }}</div><div class="small text-muted">Hadir</div></div>
                    <div class="col-4"><div class="fs-4 fw-bold text-warning">{{ $ringkas['telat'] }}</div><div class="small text-muted">Telat</div></div>
                    <div class="col-4"><div class="fs-4 fw-bold text-danger">{{ $ringkas['tidak_hadir'] }}</div><div class="small text-muted">Tidak hadir</div></div>
                    <div class="col-4"><div class="fs-5 fw-semibold text-primary">{{ $ringkas['awal'] }}</div><div class="small text-muted">Lebih awal</div></div>
                    <div class="col-4"><div class="fs-5 fw-semibold">{{ $ringkas['lupa_pulang'] }}</div><div class="small text-muted">Lupa pulang</div></div>
                    <div class="col-4"><div class="fs-5 fw-semibold">{{ $ringkas['menunggu'] }}</div><div class="small text-muted">Menunggu</div></div>
                </div>
                @endif
                @if ($area->isNotEmpty())
                    <div class="small text-muted mt-3">Area kerja: {{ $area->map(fn ($a) => $a->nama . ' (' . $a->radius_m . ' m)')->implode(', ') }}</div>
                @endif
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h6 class="mb-0">Riwayat 31 hari</h6></div>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead><tr><th>Tanggal</th><th>Shift</th><th>Masuk</th><th>Pulang</th></tr></thead>
                    <tbody>
                    @forelse ($riwayat as $a)
                        <tr>
                            <td class="text-nowrap">{{ $a->tanggal->format('d-m') }}</td>
                            <td class="small">{{ $a->jadwal_label }}</td>
                            <td class="small">
                                @if ($a->masuk_at)
                                    {{ $a->masuk_at->format('H:i') }}
                                    @if ($a->status)<span class="badge bg-label-{{ $statusBadge[$a->status] ?? 'secondary' }}">{{ $a->status === 'telat' ? 'Telat ' . $a->menit_telat . 'm' : \App\Models\Absensi::STATUS[$a->status] }}</span>@endif
                                    @if ($a->masuk_sah !== 'sah')<span class="badge bg-label-{{ $sahBadge[$a->masuk_sah] ?? 'secondary' }}">{{ \App\Models\Absensi::SAH[$a->masuk_sah] ?? $a->masuk_sah }}</span>@endif
                                    @if ($a->urgensi)<span class="badge bg-label-primary" title="{{ $a->urgensi_catatan }}">Urgensi</span>@endif
                                @else - @endif
                            </td>
                            <td class="small">
                                @if ($a->pulang_at)
                                    {{ $a->pulang_at->format('H:i') }}
                                    @if ($a->menit_pulang_cepat > 0)<span class="badge bg-label-warning">Cepat {{ $a->menit_pulang_cepat }}m</span>@endif
                                    @if ($a->pulang_sah !== 'sah')<span class="badge bg-label-{{ $sahBadge[$a->pulang_sah] ?? 'secondary' }}">{{ \App\Models\Absensi::SAH[$a->pulang_sah] ?? $a->pulang_sah }}</span>@endif
                                @else - @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-center text-muted">Belum ada absensi.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endif
@endsection

@section('js')
@if ($pushSiap)
<script>
(function () {
    const st = document.getElementById('pushStatus'), bNyala = document.getElementById('pushNyala'),
        bUji = document.getElementById('pushUji'), bMati = document.getElementById('pushMati');
    const token = '{{ csrf_token() }}', kunci = '{{ $pushKunci }}';
    const url = { langgan: '{{ route($r . '.push.langgan') }}', henti: '{{ route($r . '.push.henti') }}', uji: '{{ route($r . '.push.uji') }}' };
    const tampil = (teks, nyala, aktif) => {
        st.textContent = teks;
        bNyala.classList.toggle('d-none', !nyala);
        bUji.classList.toggle('d-none', !aktif);
        bMati.classList.toggle('d-none', !aktif);
    };
    const kirim = (u, data) => fetch(u, { method: 'POST', credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token }, body: JSON.stringify(data || {}) });
    const keBiner = (s) => { const p = '='.repeat((4 - s.length % 4) % 4); const b = atob((s + p).replace(/-/g, '+').replace(/_/g, '/'));
        return Uint8Array.from(b, c => c.charCodeAt(0)); };
    const ios = /iPhone|iPad|iPod/.test(navigator.userAgent);
    const mandiri = window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;

    if (!window.isSecureContext) { tampil('Butuh alamat https agar notifikasi bisa dipakai.', false, false); return; }
    if (!('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) {
        tampil(ios && !mandiri ? 'Di iPhone: ketuk Bagikan → Tambah ke Layar Utama, lalu buka web dari ikon itu dan aktifkan di sini (iOS 16.4 ke atas).'
            : 'Browser ini belum mendukung notifikasi push.', false, false);
        return;
    }
    let reg = null;
    const periksa = async () => {
        reg = await navigator.serviceWorker.register('{{ asset('sw.js') }}');
        const sub = await reg.pushManager.getSubscription();
        if (Notification.permission === 'denied') { tampil('Notifikasi diblokir. Izinkan notifikasi untuk situs ini di pengaturan browser.', false, false); return; }
        if (sub) { await kirim(url.langgan, sub.toJSON()); tampil('Aktif di perangkat ini. Pengingat absen dan teguran akan muncul sebagai notifikasi.', false, true); }
        else { tampil('Belum aktif di perangkat ini. Aktifkan agar dapat pengingat sebelum shift.', true, false); }
    };
    bNyala.addEventListener('click', async () => {
        bNyala.disabled = true;
        try {
            const izin = await Notification.requestPermission();
            if (izin !== 'granted') { await periksa(); return; }
            const sub = await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: keBiner(kunci) });
            const r = await kirim(url.langgan, sub.toJSON());
            if (!r.ok) { throw new Error('server'); }
            await periksa();
        } catch (e) { tampil('Gagal mengaktifkan notifikasi. Coba lagi.', true, false); }
        bNyala.disabled = false;
    });
    bMati.addEventListener('click', async () => {
        const sub = await reg.pushManager.getSubscription();
        if (sub) { await kirim(url.henti, { endpoint: sub.endpoint }); await sub.unsubscribe(); }
        await periksa();
    });
    bUji.addEventListener('click', async () => {
        bUji.disabled = true;
        const r = await kirim(url.uji).then(x => x.json()).catch(() => ({}));
        st.textContent = r.ok ? 'Notifikasi uji dikirim. Bila tidak muncul, periksa izin notifikasi & mode senyap HP.' : 'Notifikasi uji gagal terkirim. Coba Matikan lalu Aktifkan lagi.';
        setTimeout(() => { bUji.disabled = false; }, 20000);
    });
    periksa().catch(() => tampil('Notifikasi tidak bisa disiapkan di browser ini.', false, false));
})();
</script>
@endif
@if ($wajib && $izinSiap && ! empty($pilihanIzin))
<script>
(function () {
    const jenis = document.getElementById('izinJenis'), jam = document.getElementById('izinJamWadah');
    const atur = () => { jam.classList.toggle('d-none', jenis.value !== 'telat'); };
    jenis.addEventListener('change', atur); atur();
    document.getElementById('formIzin').addEventListener('show.bs.collapse', () => {
        if (navigator.geolocation) { navigator.geolocation.getCurrentPosition(p => {
            document.getElementById('izinLat').value = p.coords.latitude.toFixed(7);
            document.getElementById('izinLng').value = p.coords.longitude.toFixed(7);
        }, () => {}, { enableHighAccuracy: true, timeout: 15000 }); }
    });
})();
</script>
@endif
@if ($wajib && in_array($keadaan['aksi'], ['masuk', 'pulang'], true))
@if ($wajahAktif)
    @include('teknisi.partials.absen_wajah_js')
@endif
<script>
(function () {
    const video = document.getElementById('absenVideo');
    const pratinjau = document.getElementById('absenPratinjau');
    const pesan = document.getElementById('absenKameraPesan');
    const inputFoto = document.getElementById('absenFoto');
    const btnAmbil = document.getElementById('btnAmbil');
    const btnUlang = document.getElementById('btnUlang');
    const btnKirim = document.getElementById('btnKirim');
    const lokasi = document.getElementById('absenLokasi');
    let stream = null;
    let adaFoto = false;
    const siapKirim = () => { btnKirim.disabled = ! adaFoto; };

    // ---- tahap A2: panggung oval + cek gerak (kedip atau toleh) + ambil otomatis (bila pencocokan wajah aktif)
    const WAJAH = @json($wajahAktif);
    const A = window.AbsenWajah;
    if (WAJAH && A) { A.muat().catch(() => {}); } // unduh & panaskan model bersamaan dengan menyalakan kamera
    let wajahSiap = false, pantauan = null, pg = null, cadangan = null;
    function mulaiWajah() {
        if (! WAJAH) { btnAmbil.disabled = false; return; }
        document.getElementById('absenKedip').value = '0';
        document.getElementById('absenWajah').value = '';
        pg = pg || A.panggung(document.getElementById('kotakKamera'));
        pg.tampil(true); pg.progres(0); pg.sub(''); pg.teks('Menyiapkan pengenal wajah…');
        btnAmbil.disabled = true;
        // tombol manual sebagai cadangan bila pengenal wajah lama / gagal (absen menunggu persetujuan)
        clearTimeout(cadangan);
        cadangan = setTimeout(() => { btnAmbil.disabled = false; pg.sub('Kesulitan? Tekan <b>Ambil selfie</b> (absen menunggu persetujuan admin)'); }, 20000);
        A.muat().then(() => {
            wajahSiap = true;
            const kedip = A.detektorKedip();
            let tahap = 'gerak', stabil = 0, sibuk = false;
            pg.teks('Kedipkan mata atau toleh sedikit');
            pantauan = A.pantau(video, document.getElementById('kotakKamera'), pg, async (m, r) => {
                if (sibuk) { return false; }
                if (tahap === 'gerak') {
                    pg.teks('Kedipkan mata atau toleh sedikit');
                    if (kedip(m.ear) || Math.abs(m.yaw) > 0.18) {
                        tahap = 'lurus'; A.getar(); pg.progres(0.5);
                        document.getElementById('absenKedip').value = '1';
                    }
                    return false;
                }
                pg.teks('Bagus! Sekarang lihat lurus ke kamera', 'ok');
                if (Math.abs(m.yaw) >= 0.12 || ! r.descriptor) { return false; }
                sibuk = true;
                document.getElementById('absenWajah').value = JSON.stringify(A.bulatkan(r.descriptor));
                pg.progres(1); A.getar(60);
                await ambilFoto();
                return true;
            }, () => tahap === 'lurus');
        }).catch(e => {
            pg.teks('Pengenal wajah tidak bisa dijalankan di HP ini. Tekan Ambil selfie (absen menunggu persetujuan).', 'warn');
            btnAmbil.disabled = false;
        });
    }

    async function ambilFoto() {
        clearTimeout(cadangan);
        if (pantauan) { pantauan.berhenti(); }
        const b = WAJAH ? await A.foto(video, 720) : await new Promise(r => {
            const c = document.createElement('canvas');
            const w = video.videoWidth || 640, h = video.videoHeight || 480, s = Math.min(1, 720 / Math.max(w, h));
            c.width = Math.round(w * s); c.height = Math.round(h * s);
            const g = c.getContext('2d');
            g.translate(c.width, 0); g.scale(-1, 1); // simpan seperti yang terlihat di layar (cermin)
            g.drawImage(video, 0, 0, c.width, c.height);
            c.toBlob(r, 'image/jpeg', 0.85);
        });
        const dt = new DataTransfer();
        dt.items.add(new File([b], 'selfie.jpg', { type: 'image/jpeg' }));
        inputFoto.files = dt.files;
        pratinjau.src = URL.createObjectURL(b);
        pratinjau.classList.remove('d-none'); video.classList.add('d-none');
        btnAmbil.classList.add('d-none'); btnUlang.classList.remove('d-none');
        if (pg) {
            const terbaca = !! document.getElementById('absenWajah').value;
            pg.tampil(true); pg.oval(terbaca ? 'ok' : 'warn');
            pg.teks(terbaca ? '<i class="bx bx-check-circle"></i> Wajah terbaca' : 'Wajah belum terbaca (menunggu persetujuan)', terbaca ? 'ok' : 'warn');
            pg.sub('Tekan <b>Kirim absen</b> di bawah');
        }
        adaFoto = true; siapKirim();
        btnKirim.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }
    // ---- kamera langsung; tanpa kamera: unggah foto (absen menunggu persetujuan admin)
    function pakaiUnggah(alasan) {
        pesan.textContent = alasan + ' Pilih foto selfie di bawah (absen akan menunggu persetujuan admin).';
        document.getElementById('absenCara').value = 'unggah';
        inputFoto.classList.remove('d-none');
        btnAmbil.classList.add('d-none');
        inputFoto.addEventListener('change', () => { adaFoto = inputFoto.files.length > 0; siapKirim(); });
    }
    if (! navigator.mediaDevices || ! navigator.mediaDevices.getUserMedia || ! window.isSecureContext) {
        pakaiUnggah('Kamera tidak bisa dibuka di browser ini (butuh HTTPS).');
    } else {
        navigator.mediaDevices.getUserMedia({ video: { facingMode: 'user', width: { ideal: 720 } }, audio: false })
            .then(s => { stream = s; video.srcObject = s; pesan.classList.add('d-none'); mulaiWajah(); })
            .catch(e => pakaiUnggah('Izin kamera ditolak atau kamera tidak tersedia.'));
    }

    btnAmbil.addEventListener('click', async () => {
        btnAmbil.disabled = true;
        if (WAJAH && wajahSiap) {
            if (pantauan) { pantauan.berhenti(); }
            pg.teks('Membaca wajah…');
            let c = null;
            try { c = await A.ciri(video); } catch (e) { c = null; }
            document.getElementById('absenWajah').value = c ? JSON.stringify(c) : '';
        }
        await ambilFoto();
    });
    btnUlang.addEventListener('click', () => {
        inputFoto.value = ''; adaFoto = false; siapKirim();
        pratinjau.classList.add('d-none'); video.classList.remove('d-none');
        btnUlang.classList.add('d-none'); btnAmbil.classList.remove('d-none');
        mulaiWajah();
    });
    // ---- lokasi: pantau terus, pakai yang paling akurat
    let terbaik = null;
    if (! navigator.geolocation) {
        lokasi.innerHTML = '<span class="text-warning"><i class="bx bx-error"></i> Browser tidak mendukung lokasi. Absen akan menunggu persetujuan admin.</span>';
    } else {
        const id = navigator.geolocation.watchPosition(p => {
            if (! terbaik || p.coords.accuracy <= terbaik.coords.accuracy) {
                terbaik = p;
                document.getElementById('absenLat').value = p.coords.latitude.toFixed(7);
                document.getElementById('absenLng').value = p.coords.longitude.toFixed(7);
                document.getElementById('absenAkurasi').value = Math.round(p.coords.accuracy);
                lokasi.innerHTML = '<span class="text-success"><i class="bx bx-map-pin"></i> Lokasi didapat (akurasi ±' + Math.round(p.coords.accuracy) + ' m)</span>';
            }
        }, e => {
            if (! terbaik) {
                lokasi.innerHTML = '<span class="text-warning"><i class="bx bx-error"></i> Lokasi tidak didapat (' + (e.code === 1 ? 'izin lokasi ditolak' : 'GPS belum mengunci') + '). Absen tetap bisa, tetapi menunggu persetujuan admin.</span>';
            }
        }, { enableHighAccuracy: true, maximumAge: 0, timeout: 20000 });
        document.getElementById('formAbsen').addEventListener('submit', () => navigator.geolocation.clearWatch(id));
    }

    document.getElementById('formAbsen').addEventListener('submit', () => {
        btnKirim.disabled = true;
        btnKirim.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Mengirim…';
        if (pantauan) { pantauan.berhenti(); }
        clearTimeout(cadangan);
        if (stream) { stream.getTracks().forEach(t => t.stop()); }
    });
})();
</script>
@endif
@endsection
