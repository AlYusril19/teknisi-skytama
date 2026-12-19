@extends('layouts.app_sneat_admin')

@section('content')
@php
    $grup = [
        'Insentif' => ['kpi_rupiah_per_poin', 'kpi_mulai_periode'],
        'Bonus luar jam kerja' => ['kpi_bonus_luar_jam', 'kpi_bonus_maks'],
        'Target kecepatan ambil (menit di dalam jam kerja)' => ['kpi_target_urgen', 'kpi_target_massal', 'kpi_target_diutamakan', 'kpi_target_lain'],
        'Pengurangan (poin)' => ['kpi_kurang_telat', 'kpi_kurang_telat_urgen', 'kpi_kurang_buka_ulang', 'kpi_kurang_revisi', 'kpi_hari_buka_ulang'],
        'Kerja tim (Gabung) & aduan mitra' => ['kpi_persen_helper', 'kpi_kurang_aduan'],
        'Jam kantor bawaan (operator tanpa jadwal kerja)' => ['kpi_kantor_mulai', 'kpi_kantor_selesai', 'kpi_kantor_hari'],
        'Notifikasi gangguan (Telegram)' => ['kpi_notif_gangguan', 'kpi_notif_ingat_persen'],
        'Pengingat jadwal kerja (Telegram)' => ['kpi_jadwal_ingat_jam'],
        'Target operator (menit jam kantor)' => ['kpi_op_target_gangguan', 'kpi_op_target_tiket'],
        'Pengurangan & bonus operator' => ['kpi_op_kurang_telat', 'kpi_op_kurang_terlewat', 'kpi_op_kurang_tutup_ulang', 'kpi_op_bonus_luar_kantor'],
        'Pemantau jaringan' => ['kpi_pantau_router_menit', 'kpi_pantau_massal', 'kpi_pantau_kecuali_suspend', 'kpi_pantau_kecuali_profile', 'kpi_pantau_kecuali_paket'],
        'Jadwal ulang work order' => ['kpi_maks_jadwal_ulang'],
        'Pengingat WO belum diambil' => ['kpi_wo_ingat_menit', 'kpi_wo_ingat_ulang', 'kpi_wo_ingat_mulai', 'kpi_wo_ingat_selesai'],
        'Garansi perbaikan (keluhan berulang)' => ['kpi_garansi_hari', 'kpi_kurang_garansi'],
        'Disiplin status WO & laporan' => ['kpi_batas_mulai_menit', 'kpi_batas_kerja_persen', 'kpi_batas_laporan_jam', 'kpi_batas_toleransi_persen', 'kpi_sekaligus_menit', 'kpi_gps_radius_m'],
        'Pengurangan disiplin (poin)' => ['kpi_kurang_telat_mulai', 'kpi_kurang_lama_kerja', 'kpi_kurang_sekaligus', 'kpi_kurang_lokasi', 'kpi_kurang_laporan'],
        'Tutup otomatis WO & tiket terbengkalai' => ['kpi_tutup_otomatis_aktif', 'kpi_tutup_kerja_jam', 'kpi_tutup_tunda_jam', 'kpi_tutup_baru_jam', 'kpi_tutup_tiket_jam', 'kpi_tutup_ingat_jam',
            'kpi_kurang_tutup_kerja', 'kpi_kurang_tutup_tunda', 'kpi_op_kurang_wo_terlantar', 'kpi_op_kurang_tiket_terlantar'],
        'Kehadiran / absensi (dinilai bila skema memuat Kehadiran / Ketepatan waktu)' => ['kpi_absen_toleransi_menit', 'kpi_absen_kurang_telat', 'kpi_absen_kurang_telat_menit',
            'kpi_absen_kurang_telat_ringan', 'kpi_absen_kurang_alpa', 'kpi_absen_kurang_lupa_pulang', 'kpi_absen_kurang_pulang_cepat',
            'kpi_absen_bonus_awal', 'kpi_absen_awal_min', 'kpi_absen_awal_maks', 'kpi_absen_bonus_awal_maks', 'kpi_absen_bonus_urgensi'],
    ];
    $hariNama = [1 => 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];
@endphp
<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
    <div>
        <h4 class="fw-bold mb-1">Pengaturan KPI (nilai bawaan)</h4>
        <p class="text-muted mb-0">Nilai bawaan untuk semua skema. Bobot tanggung jawab dan aturan khusus per role / pengguna diatur di <a href="{{ route('kpi-skema.index') }}">Skema KPI</a>. Perubahan berlaku untuk periode draf saat dihitung ulang.</p>
    </div>
    <a href="{{ route('kpi.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bx bx-arrow-back me-1"></i> Kembali</a>
</div>

<form method="POST" action="{{ route('kpi.pengaturan.simpan') }}">
    @csrf
    <div class="row g-4">
        @foreach ($grup as $judul => $kunci)
            <div class="col-lg-6">
                <div class="card h-100">
                    <h5 class="card-header">{{ $judul }}</h5>
                    <div class="card-body">
                        @foreach ($kunci as $k)
                            <div class="mb-3">
                                <label class="form-label" for="{{ $k }}">{{ $label[$k] }}</label>
                                @if (in_array($k, ['kpi_kantor_mulai', 'kpi_kantor_selesai', 'kpi_wo_ingat_mulai', 'kpi_wo_ingat_selesai'], true))
                                    <input type="time" class="form-control @error($k) is-invalid @enderror" id="{{ $k }}" name="{{ $k }}" value="{{ old($k, $p[$k]) }}" required>
                                @elseif ($k === 'kpi_jadwal_ingat_jam')
                                    <input type="time" class="form-control @error($k) is-invalid @enderror" id="{{ $k }}" name="{{ $k }}" value="{{ old($k, $p[$k]) }}">
                                    @error($k)<div class="invalid-feedback">{{ $message }}</div>@enderror
                                    <div class="form-text">Tiap hari pada jam ini staf yang terdaftar di <a href="{{ route('jadwal-kerja.index') }}">Jadwal Kerja</a> dan besok masuk dikirimi shift & jamnya. Kosongkan = tanpa pengingat.</div>
                                @elseif ($k === 'kpi_kantor_hari')
                                    @php $hariPilih = explode(',', (string) old($k, $p[$k])); @endphp
                                    <div class="d-flex flex-wrap gap-3">
                                        @foreach ($hariNama as $no => $hn)
                                            <div class="form-check"><input class="form-check-input" type="checkbox" name="kpi_kantor_hari[]" value="{{ $no }}" id="hari{{ $no }}" {{ in_array((string) $no, $hariPilih, true) ? 'checked' : '' }}><label class="form-check-label" for="hari{{ $no }}">{{ $hn }}</label></div>
                                        @endforeach
                                    </div>
                                    <div class="form-text">Tanggal di menu Hari Libur otomatis tidak dihitung jam kantor.</div>
                                @elseif ($k === 'kpi_notif_gangguan')
                                    <select class="form-select" id="{{ $k }}" name="{{ $k }}">
                                        <option value="1" @selected((string) old($k, $p[$k]) === '1')>Ya</option>
                                        <option value="0" @selected((string) old($k, $p[$k]) === '0')>Tidak (hanya admin: router / gangguan massal)</option>
                                    </select>
                                    <div class="form-text">Dikirim ke operator piket (skema KPI bertugas kantor) yang sedang shift menurut <a href="{{ route('jadwal-kerja.index') }}">Jadwal Kerja</a>. Bila tidak ada yang shift / hari off: ke semua operator piket + admin; yang menangani mendapat bonus luar jam kerja.</div>
                                @elseif ($k === 'kpi_tutup_otomatis_aktif')
                                    <select class="form-select" id="{{ $k }}" name="{{ $k }}">
                                        <option value="0" @selected((string) old($k, $p[$k]) === '0')>Mati (perilaku lama)</option>
                                        <option value="1" @selected((string) old($k, $p[$k]) === '1')>Aktif</option>
                                    </select>
                                    <div class="form-text">WO sedang dikerjakan / tertunda yang lewat batas ditandai selesai "ditutup otomatis" (tiket tertaut ikut selesai) dan teknisi utamanya dikurangi KPI. WO belum diambil dibatalkan, dan tiket terbuka tanpa WO ditutup; admin pembuatnya dikurangi KPI (bila skemanya bertugas kantor). Peringatan dikirim lebih dulu (lonceng, push, Telegram). Waktu dihitung sejak saklar dinyalakan, jadi WO lama tidak langsung ditutup.</div>
                                @elseif ($k === 'kpi_tutup_ingat_jam')
                                    <input type="text" class="form-control @error($k) is-invalid @enderror" id="{{ $k }}" name="{{ $k }}" value="{{ old($k, $p[$k]) }}" maxlength="50" placeholder="6,3,1">
                                    @error($k)<div class="invalid-feedback">{{ $message }}</div>@enderror
                                @elseif ($k === 'kpi_pantau_kecuali_suspend')
                                    <select class="form-select" id="{{ $k }}" name="{{ $k }}">
                                        <option value="1" @selected((string) old($k, $p[$k]) === '1')>Ya, jangan dicatat gangguan</option>
                                        <option value="0" @selected((string) old($k, $p[$k]) === '0')>Tidak, tetap dicatat</option>
                                    </select>
                                    <div class="form-text">Layanan berstatus selain aktif, atau terisolir (secret disabled / profile isolir router) menurut Billing.</div>
                                @elseif (in_array($k, ['kpi_pantau_kecuali_profile', 'kpi_pantau_kecuali_paket'], true))
                                    <input type="text" class="form-control @error($k) is-invalid @enderror" id="{{ $k }}" name="{{ $k }}" value="{{ old($k, $p[$k]) }}" maxlength="1000" placeholder="{{ $k === 'kpi_pantau_kecuali_profile' ? 'mis. isolir, free, karyawan' : 'mis. Paket Sosial, Gratis' }}">
                                    @error($k)<div class="invalid-feedback">{{ $message }}</div>@enderror
                                    <div class="form-text">Pisahkan dengan koma, huruf besar/kecil diabaikan. Pelanggan yang cocok tidak dicatat sebagai gangguan dan tidak masuk KPI operator.</div>
                                @elseif ($k === 'kpi_mulai_periode')
                                    <input type="month" class="form-control" id="{{ $k }}" name="{{ $k }}" value="{{ old($k, $p[$k]) }}">
                                    <div class="form-text">Kosongkan = semua periode boleh dihitung. Data waktu ambil WO baru tercatat sejak fitur prioritas dipasang.</div>
                                @else
                                    <input type="number" step="any" min="0" class="form-control @error($k) is-invalid @enderror" id="{{ $k }}" name="{{ $k }}" value="{{ old($k, $p[$k]) }}" required>
                                    @error($k)<div class="invalid-feedback">{{ $message }}</div>@enderror
                                @endif
                                @if ($k === 'kpi_rupiah_per_poin')<div class="form-text">0 = KPI tidak memengaruhi gaji (hanya rapor). Contoh: 2.000 × nilai 85 = Rp 170.000.</div>@endif
                                @if ($k === 'kpi_persen_helper')<div class="form-text">Sesama teknisi dibagi rata. Helper / magang mendapat persen ini tanpa mengurangi bagian teknisi. Admin bisa mengganti per WO di halaman work order (wajib alasan).</div>@endif
                                @if ($k === 'kpi_bonus_luar_jam')<div class="form-text">Per kali ambil / gabung di luar jam kerja; WO urgen dihitung ganda.</div>@endif
                                @if ($k === 'kpi_kantor_hari')<div class="form-text">Operator yang sudah diatur di <a href="{{ route('jadwal-kerja.index') }}">Jadwal Kerja</a> dinilai menurut shift-nya sendiri.</div>@endif
                                @if ($k === 'kpi_garansi_hari')<div class="form-text">WO baru (jenis bertanda garansi di <a href="{{ route('jenis-pekerjaan.index') }}">Jenis Pekerjaan</a>) untuk pelanggan yang WO-nya selesai ≤ sekian hari lalu ditandai garansi & ditampilkan saat membuat tiket / WO. Teknisi WO baru wajib mengisi penyebab; selain kelalaian butuh alasan + foto dan persetujuan admin. 0 = mati.</div>@endif
                                @if ($k === 'kpi_batas_kerja_persen')<div class="form-text">Mis. durasi standar 60 menit × 200% = 120 menit jam kerja sejak Mulai. Jenis dengan durasi 0 tidak dibatasi.</div>@endif
                                @if ($k === 'kpi_batas_toleransi_persen')<div class="form-text">Saat batas tercapai teknisi diingatkan (Telegram); bila setelah tambahan sekian % masih belum diperbarui, tercatat mengurangi KPI dan admin dikabari. Semua catatan bisa diajukan pengecualian di <a href="{{ route('kpi.catatan') }}">Catatan disiplin</a>.</div>@endif
                                @if ($k === 'kpi_gps_radius_m')<div class="form-text">Titik: koordinat pelanggan di Billing, atau titik lokasi yang diisi admin di WO. WO tanpa titik: lokasi hanya dicatat. 0 = lokasi hanya dicatat (tidak dinilai).</div>@endif
                                @if ($k === 'kpi_notif_ingat_persen')<div class="form-text">Mis. target 30 menit, 70% → pengingat di menit ke-21 jam kerja. Sekali per gangguan. 0 = tanpa pengingat.</div>@endif
                                @if ($k === 'kpi_wo_ingat_menit')<div class="form-text">WO berstatus baru yang belum diambil teknisi selama sekian menit (dihitung dari masuk antrean, atau dari jadwalnya bila dijadwalkan) dikabarkan lewat Telegram & lonceng ke semua pemegang izin Work Order. Admin bisa menjeda per WO dengan alasan. 0 = tanpa pengingat.</div>@endif
                                @if ($k === 'kpi_wo_ingat_ulang')<div class="form-text">0 = sekali saja per WO (diulang lagi setelah jeda berakhir).</div>@endif
                                @if ($k === 'kpi_hari_buka_ulang')<div class="form-text">Tiket yang dibuka kembali paling lama sekian hari setelah WO selesai dihitung pengurangan, dibagi sesuai porsi tim.</div>@endif
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        @endforeach
    </div>
    <button class="btn btn-primary mt-4"><i class="bx bx-save me-1"></i> Simpan pengaturan</button>
</form>
@endsection
