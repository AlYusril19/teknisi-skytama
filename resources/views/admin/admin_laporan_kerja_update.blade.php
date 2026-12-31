@extends('layouts.app_sneat_admin')

@section('content')
@php
  // operator / role tanpa izin ini hanya Accept/Reject; tagihan dirapikan admin lewat "Ubah tagihan"
  $opsiTagihan = punyaIzin('laporan.opsi_tagihan');
@endphp

<div class="row">
  <div class="col-md-12">
    @include('admin.navbar_laporan_admin')

    <ul class="nav nav-tabs mt-3" data-kelompok-antrean>
      @foreach (['mitra' => ['Laporan mitra', 'bx-buildings'], 'biasa' => ['Laporan biasa', 'bx-notepad']] as $kode => [$namaTab, $ikonTab])
        <li class="nav-item">
          <a class="nav-link d-flex align-items-center gap-1 {{ $kelompok === $kode ? 'active' : '' }}" href="{{ route('laporan-admin.create', ['kelompok' => $kode]) }}" @if ($kelompok === $kode) aria-current="page" @endif>
            <i class="bx {{ $ikonTab }}"></i> {{ $namaTab }}
            <span class="badge rounded-pill {{ $jumlahKelompok[$kode] > 0 ? 'bg-warning' : 'bg-label-secondary' }}">{{ $jumlahKelompok[$kode] }}</span>
          </a>
        </li>
      @endforeach
    </ul>

    @if ($laporans->isEmpty())
      @php $lain = $kelompok === 'mitra' ? 'biasa' : 'mitra'; @endphp
      <div class="card mt-3">
        <div class="card-body text-center text-muted">
          Tidak ada laporan {{ $kelompok }} yang menunggu persetujuan.
          @if ($jumlahKelompok[$lain] > 0)
            <div class="mt-2"><a href="{{ route('laporan-admin.create', ['kelompok' => $lain]) }}">Lihat {{ $jumlahKelompok[$lain] }} laporan {{ $lain }}</a></div>
          @endif
        </div>
      </div>
    @endif

    <div class="row g-6 mt-3">
      @foreach($laporans as $laporan)
        <div class="col-xl-4 col-lg-6 col-md-6 mb-3">
          <div class="card 
            {{ $laporan->customer_name ? 'alert-primary' : '' }}
            {{ $laporan->jam_selesai < $laporan->jam_mulai ? 'alert-danger' : '' }}
          ">
            <div class="card-body">
              <div class="d-flex align-items-start">
                {{-- keterangan staff kerja --}}
                <div class="flex-grow-1 me-3">
                  <div class="me-2">
                    <h5 class="mb-0 text-heading">{{ $laporan->jenis_kegiatan }}
                      @if ($laporan->jenis_kegiatan === 'mitra')
                        <span class="badge bg-label-{{ \App\Models\LaporanKerja::warnaJenisMitra($laporan->jenis_pekerjaan_mitra) }} align-middle">{{ \App\Models\LaporanKerja::labelJenisMitra($laporan->jenis_pekerjaan_mitra) }}</span>
                      @endif
                    </h5>
                    <small class="fw-medium">Staff: </small>
                    <small>{{ $laporan->user['name'] ?? '-' }}</small>

                    <div class="client-info text-body">
                      @foreach ($laporan->support as $item)
                        <small class="mb-0 text-primary">&commat;{{ $item['name'] }}</small>
                      @endforeach
                      @foreach ($laporan->supportHelper as $item)
                        <small class="mb-0 text-primary">&commat;{{ $item['name'] }} ~ helper</small>
                      @endforeach
                    </div>

                    <div class="client-info text-body">
                      <small class="fw-medium">Alamat: </small>
                      <small>{{ $laporan->alamat_kegiatan ?? '-' }}</small>
                    </div>
                  </div>
                </div>

                {{-- keterangan date time dan mitra --}}
                <div class="flex-shrink-0 text-end">
                  <p class="mb-0">Date: {{ $laporan->tanggal_kegiatan ?? '-' }}</p>
                  <p class="mb-0 {{ $laporan->jam_selesai < $laporan->jam_mulai ? 'alert-danger' : '' }}">
                    Time:
                    {{ \Carbon\Carbon::parse($laporan->jam_mulai)->format('H:i') ?? '-' }}
                    -
                    {{ \Carbon\Carbon::parse($laporan->jam_selesai)->format('H:i') }}
                    @if ($laporan->labelLewatHari())
                      <span class="badge bg-label-warning" title="Selesai {{ $laporan->waktuSelesai()->format('d-m-Y') }}">{{ trim($laporan->labelLewatHari()) }}</span>
                    @endif
                  </p>

                  @if ($laporan->customer_name)
                    <p class="mb-0">Mitra: {{ $laporan->customer_name }}</p>
                    @if ($laporan->isMitraLuar())
                      <span class="badge bg-label-warning" title="Mitra tanpa akun Billing: tagihan langsung terbit saat Accept">Tidak terdaftar</span>
                    @endif
                  @endif
                </div>
              </div>

              @include('admin.partials.garis_waktu_tim', ['garisWaktu' => $laporan->garisWaktu ?? []])
              @include('admin.partials.daftar_tunda', ['laporan' => $laporan])

              {{-- C5: data pekerjaan dari work order asal (hanya baca) --}}
              @if ($wo = $laporan->wo_asal ?? null)
                <div class="border rounded p-2 mt-3 small bg-lighter">
                  <div class="d-flex justify-content-between flex-wrap gap-1">
                    <span class="fw-semibold"><i class="bx bx-wrench me-1"></i>{{ $wo->nomor }} · {{ $wo->jenis->nama ?? '-' }}</span>
                    <span class="badge bg-label-secondary">{{ \App\Models\WorkOrder::PRIORITAS[$wo->prioritas] ?? $wo->prioritas }}</span>
                  </div>
                  @forelse ($wo->pelanggan as $pl)
                    @php $sp = $pl->snapshot ?? []; @endphp
                    <div class="mt-1">
                      <strong>{{ $sp['nama'] ?? '-' }}</strong>{{ ! empty($sp['kode']) ? ' · ' . $sp['kode'] : '' }}{{ ! empty($sp['layanan']['paket']) ? ' · ' . $sp['layanan']['paket'] : '' }}
                      @if (! empty($sp['alamat']) || ! empty($sp['desa']))<div class="text-muted">{{ trim(($sp['alamat'] ?? '') . ', ' . ($sp['desa'] ?? ''), ', ') }}</div>@endif
                    </div>
                  @empty
                    <div class="mt-1">{{ $wo->sasaran() }}</div>
                  @endforelse
                  @if ($wo->tiket->isNotEmpty())
                    <div class="mt-1 text-muted">Tiket: {{ $wo->tiket->pluck('nomor')->implode(', ') }}</div>
                  @endif
                  @if ($wo->catatan_teknisi)
                    <div class="mt-1"><span class="text-muted">Hasil (teknisi):</span> {{ $wo->catatan_teknisi }}</div>
                  @endif
                  @if (\App\Services\PengajuanWo::ajuan($wo))
                    @include('admin.fsm.partials.ajuan_wo', ['wo' => $wo])
                    @if (\App\Services\PengajuanWo::menunggu($wo))
                      <label class="form-label small mb-1 mt-2" for="jenis-wo-{{ $laporan->id }}">Jenis pekerjaan WO (koreksi bila keliru)</label>
                      <select class="form-select form-select-sm" name="jenis_wo" form="setuju-laporan-{{ $laporan->id }}" id="jenis-wo-{{ $laporan->id }}">
                        @foreach ($jenisPekerjaan ??= \App\Models\JenisPekerjaan::aktif()->orderBy('urutan')->get() as $j)
                          <option value="{{ $j->id }}" @selected($j->id === $wo->jenis_pekerjaan_id)>{{ $j->nama }}</option>
                        @endforeach
                        @unless ($jenisPekerjaan->contains('id', $wo->jenis_pekerjaan_id))<option value="{{ $wo->jenis_pekerjaan_id }}" selected>{{ $wo->jenis->nama ?? '-' }}</option>@endunless
                      </select>
                    @endif
                  @endif
                </div>
              @endif

              <h6 class="mb-0 mt-3">Keterangan Kegiatan :</h6>
              <p class="mb-2 pb-1">
                {!! nl2br(e($laporan->keterangan_kegiatan ?? '-')) !!}
                @if ($laporan->kendaraan)
                  @if ($laporan->kendaraan->jenis === 'Mobil')
                  <h4 class="d-inline-block me-1">🚗</h4><small>{{ $laporan->kendaraan->jenis }} {{ $laporan->kendaraan->nama }}</small>
                  @endif
                  @if ($laporan->kendaraan->jenis === 'Motor')
                  <h4 class="d-inline-block me-1">🛵</h4><small>{{ $laporan->kendaraan->jenis }} {{ $laporan->kendaraan->nama }}</small>
                  @else
                  <h4 class="d-inline-block me-1">🚲</h4><small>{{ $laporan->kendaraan->jenis }} {{ $laporan->kendaraan->nama }}</small>
                  @endif
                  <br>
                @endif
              </p>

              {{-- barang keluar --}}
              @if ($laporan->barangKeluarView)
                <div class="bg-info text-dark">
                  <h6 class="mb-0 text-dark">Daftar Barang Keluar</h6>
                  <ul class="mb-0">
                    @foreach ($laporan->barangKeluarView as $barang)
                      <li>{{ $barang['nama'] ?? '-' }} | x{{ $barang['jumlah'] ?? '-' }} {{ $barang['satuan'] ?? '' }}
                        @if (! empty($barang['oleh_nama']))
                          <small>· {{ $barang['oleh_nama'] }}</small>
                        @endif
                      </li>
                    @endforeach
                  </ul>
                </div>
              @endif

              {{-- barang kembali --}}
              @if ($laporan->barangKembaliView)
                <div class="bg-warning text-dark mt-2">
                  <h6 class="mb-0 text-dark">Daftar Barang Kembali</h6>
                  <ul class="mb-0">
                    @foreach ($laporan->barangKembaliView as $barang)
                      <li>{{ $barang['nama'] ?? '-' }} | x{{ $barang['jumlah'] ?? '-' }} {{ $barang['satuan'] ?? '' }}
                        @if (! empty($barang['oleh_nama']))
                          <small>· {{ $barang['oleh_nama'] }}</small>
                        @endif
                      </li>
                    @endforeach
                  </ul>
                </div>
              @endif
            </div>

            {{-- FORM --}}
            <form method="POST" id="setuju-laporan-{{ $laporan->id }}" action="{{ route('laporan-admin.update', $laporan->id) }}" enctype="multipart/form-data">
              @csrf
              @method('PUT')

              <div class="card-body border-top">
                @if ($laporan->jenis_kegiatan === 'mitra')
                  {{-- admin bisa mengoreksi jenis pekerjaan mitra yang dipilih teknisi --}}
                  <div class="mb-2">
                    <select name="jenis_pekerjaan_mitra" class="form-select form-select-sm" title="Jenis pekerjaan mitra">
                      <option value="">Jenis pekerjaan: {{ \App\Models\LaporanKerja::labelJenisMitra($laporan->jenis_pekerjaan_mitra) }}</option>
                      @foreach (\App\Models\LaporanKerja::JENIS_MITRA as $nilai => $label)
                        <option value="{{ $nilai }}" @selected($laporan->jenis_pekerjaan_mitra === $nilai)>{{ $label }}</option>
                      @endforeach
                    </select>
                  </div>
                @endif
                @if ($laporan->isMitraLuar())
                  {{-- mitra tidak terdaftar: koreksi nama/HP, markup khusus & jarak lokasi (tagihan terbit per laporan saat Accept) --}}
                  <div class="border rounded p-2 mb-2 small" data-mitra-luar="{{ $laporan->id }}">
                    <div class="fw-semibold mb-1"><i class="bx bx-user-pin me-1"></i>Mitra tidak terdaftar</div>
                    <div class="row g-2">
                      <div class="col-7">
                        <input type="text" class="form-control form-control-sm" name="mitra_luar_nama" maxlength="100" value="{{ $laporan->mitraLuar->nama ?? '' }}" placeholder="Nama mitra" aria-label="Nama mitra tidak terdaftar">
                      </div>
                      <div class="col-5">
                        <input type="text" class="form-control form-control-sm" name="mitra_luar_telepon" maxlength="30" value="{{ $laporan->mitraLuar->telepon ?? '' }}" placeholder="No. WhatsApp" aria-label="No. WhatsApp mitra">
                      </div>
                      @if ($opsiTagihan)
                        <div class="col-6">
                          <div class="input-group input-group-sm">
                            <span class="input-group-text">Markup</span>
                            <input type="number" class="form-control" name="markup_luar" step="0.01" min="0" max="1000" value="{{ rtrim(rtrim(number_format(\App\Services\MitraLuarTagihan::markupDefault(), 2, '.', ''), '0'), '.') }}" aria-label="Markup persen">
                            <span class="input-group-text">%</span>
                          </div>
                        </div>
                        <div class="col-6">
                          <div class="input-group input-group-sm">
                            <span class="input-group-text">Jarak</span>
                            <input type="number" class="form-control" name="jarak_luar" step="0.1" min="0" max="1000" placeholder="0" aria-label="Jarak tempuh lokasi dalam km">
                            <span class="input-group-text">km</span>
                          </div>
                        </div>
                      @endif
                    </div>
                    <div class="text-muted mt-1">Tagihan langsung terbit setelah Setujui, lihat menu Mitra Tidak Terdaftar.</div>
                  </div>
                @endif
                @if ($laporan->kantor_kartu)
                  @include('admin.partials.kantor_approval', ['laporan' => $laporan, 'kantor' => $laporan->kantor_kartu, 'bisaKoreksi' => $opsiTagihan])
                @endif
                @if ($laporan->transport_perlu_manual)
                  {{-- jarak di luar batas KM & Biaya Transport mitra kosong: admin mengisi uang transport sendiri --}}
                  <div class="alert alert-warning small p-2 mb-2" data-transport-manual>
                    <i class="bx bx-error me-1"></i>{{ $laporan->transport_perlu_manual }}
                    @if ($opsiTagihan)
                      <div class="input-group input-group-sm mt-1">
                        <span class="input-group-text">Uang transport Rp</span>
                        <input type="number" class="form-control" name="transport_manual" step="1" min="0" placeholder="belum diisi" aria-label="Uang transport per orang">
                        <span class="input-group-text">/orang</span>
                      </div>
                    @endif
                  </div>
                @endif
                @if ($laporan->ditagihkan() && $opsiTagihan)
                  {{-- jumlah kendaraan manual hanya untuk laporan lama; laporan baru memakai kendaraan per orang dari teknisi --}}
                  @unless ($laporan->kendaraan_per_orang)
                    <div class="mb-2 {{ $laporan->transport_hari_ini ? 'kendaraan-wrapper d-none' : '' }}">
                      <input type="number" class="form-control" name="kendaraan" placeholder="jumlah kendaraan" min="0">
                    </div>
                  @endunless
                  {{-- diskon jarang dipakai: disembunyikan, dibuka lewat tombol; persen yang terisi tetap tertulis di tombolnya --}}
                  <button type="button" class="btn btn-sm btn-outline-secondary mb-2" data-bs-toggle="collapse" data-bs-target="#diskon-{{ $laporan->id }}" aria-controls="diskon-{{ $laporan->id }}" aria-expanded="{{ $laporan->diskon > 0 ? 'true' : 'false' }}">
                    <i class="bx bx-purchase-tag me-1"></i>Diskon<span data-ringkas-diskon></span>
                  </button>
                  <div class="collapse {{ $laporan->diskon > 0 ? 'show' : '' }}" id="diskon-{{ $laporan->id }}" data-diskon-laporan>
                    <div class="input-group input-group-sm mb-2">
                      <span class="input-group-text">Diskon gaji</span>
                      <input type="number" class="form-control" name="diskon" data-label="gaji" step="0.01" min="0" max="100" placeholder="0" value="{{ $laporan->diskon ?? '' }}" aria-label="Diskon gaji karyawan dalam persen">
                      <span class="input-group-text">%</span>
                    </div>
                    @if (\App\Services\PengaturanTagihan::mesinBaruAktif())
                      {{-- diskon khusus ganti waktu perjalanan (mesin baru); BBM & uang transport tidak ikut --}}
                      <div class="input-group input-group-sm mb-2">
                        <span class="input-group-text">Diskon ganti waktu</span>
                        <input type="number" class="form-control" name="diskon_waktu" data-label="ganti waktu" step="0.01" min="0" max="100" placeholder="0" aria-label="Diskon ganti waktu perjalanan dalam persen">
                        <span class="input-group-text">%</span>
                      </div>
                    @endif
                  </div>
                @endif

                @if ($laporan->kendaraan_per_orang && isset($laporan->rumus_kendaraan))
                  @include('admin.partials.kendaraan_approval', ['laporan' => $laporan, 'bisaKoreksi' => $opsiTagihan, 'kendaraanPilihan' => $kendaraanPilihan ?? collect()])
                @endif
                {{--  --}}
                <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
                  {{-- Foto dokumentasi --}}
                  <div class="d-flex flex-wrap gap-2 mb-2" style="flex: 1 1;">
                    @php $maxFoto = 3; @endphp
                    @foreach ($laporan->galeri as $foto)
                      @php $fotoUrl = asset('storage/' . $foto->file_path); @endphp
                      @if ($loop->index < $maxFoto)
                        <div class="avatar avatar-sm" style="cursor: pointer;" title="Dokumentasi" onclick="openImageModal('{{ $fotoUrl }}')">
                          <img src="{{ $fotoUrl }}" alt="Dokumentasi" loading="lazy" decoding="async">
                        </div>
                      @else
                        {{-- foto tambahan baru diunduh setelah tombol "Lihat semua" diklik --}}
                        <div class="avatar avatar-sm d-none foto-extra" style="cursor: pointer;" title="Dokumentasi" onclick="openImageModal('{{ $fotoUrl }}')">
                          <img data-src="{{ $fotoUrl }}" alt="Dokumentasi" decoding="async">
                        </div>
                      @endif
                    @endforeach
                    @if ($laporan->galeri->count() > $maxFoto)
                      <button type="button" class="btn btn-sm btn-outline-secondary btn-foto-toggle align-self-center"
                        data-label-more="+{{ $laporan->galeri->count() - $maxFoto }} foto"
                        onclick="toggleFotoExtra(this)">
                        +{{ $laporan->galeri->count() - $maxFoto }} foto
                      </button>
                    @endif
                  </div>

                  {{-- Transport --}}
                  <div class="d-flex flex-column">
                    @if ($laporan->ditagihkan() && $laporan->hari_libur_nama)
                      {{-- tarif hari libur otomatis dari menu Hari Libur (tidak ada lagi centang LibNas) --}}
                      <span class="badge bg-label-danger mb-1" title="Tarif hari libur dipakai otomatis dari kalender Hari Libur"><i class="bx bx-calendar-star"></i> {{ $laporan->hari_libur_nama }}</span>
                    @endif
                    {{-- revisi C6: centang Mobil dihapus (diganti kendaraan per orang) --}}
                    @if ($opsiTagihan)
                    @if (! $laporan->ditagihkan())
                      {{-- non-mitra: penanda kegiatan di luar area (filter "Kegiatan Keluar" di Riwayat Laporan membaca baris Biaya Transport) --}}
                      <div class="d-flex gap-1 mb-1">
                        <input type="checkbox" name="transport"> <span>Transport</span>
                      </div>
                    @elseif ($laporan->transport_hari_ini)
                      <div class="d-flex gap-1 mb-1">
                        <input type="checkbox" name="transport_mitra" class="transport-checkbox"
                          data-sudah-transport="{{ $laporan->transport_hari_ini ? 1 : 0 }}">
                        <span>Transport</span>
                      </div>
                      <small class="text-danger ms-2">
                        (Sudah ada Transport ⚠️)
                      </small>
                      @if ($laporan->kantor_kartu['catatan_transport'] ?? null)
                        <div class="small text-warning">{{ $laporan->kantor_kartu['catatan_transport'] }}</div>
                      @endif
                    @endif
                    @endif {{-- akhir opsi tagihan --}}
                  </div>
                </div>
                {{-- shift tidak dipilih lagi: tiap teknisi/helper memakai jadwal shift-nya sendiri (menu Jadwal Kerja).
                     Ditulis hanya anggota tim yang bekerja di luar shift-nya, masuk saat hari liburnya, atau belum punya jadwal. --}}
                @if (! empty($laporan->keterangan_shift))
                  <div class="small border rounded p-2 mt-1" data-keterangan-shift>
                    <div class="fw-semibold mb-1"><i class="bx bx-time-five"></i> Jam kerja tim</div>
                    @foreach ($laporan->keterangan_shift as $k)
                      <div class="{{ $k['jenis'] === 'tanpa_jadwal' ? 'text-muted' : 'text-warning' }}">
                        {{ $k['jenis'] === 'libur' ? '📅' : ($k['jenis'] === 'luar' ? '⏰' : 'ℹ️') }} <strong>{{ $k['nama'] }}</strong> {{ $k['teks'] }}
                      </div>
                    @endforeach
                  </div>
                @endif
                {{--  --}}
                <div class="card-body border-top">
                  <div class="d-flex justify-content-between">
                    {{-- flex-wrap: tombol turun baris di card sempit, tidak melebar keluar card --}}
                    <div class="d-flex flex-wrap gap-1">
                      {{-- C5: label baru, nilai tombol tetap (selesai / reject) --}}
                      <button type="submit" name="status" value="selesai" class="btn badge bg-label-success" title="Accept">{{ \App\Services\PengajuanWo::menunggu($laporan->wo_asal ?? null) ? 'Setujui laporan & WO' : 'Setujui' }}</button>
                      <button type="button" class="btn badge bg-label-danger" data-bs-toggle="collapse" data-bs-target="#revisi-{{ $laporan->id }}" aria-expanded="false" title="Reject">Minta revisi</button>
                      @if (\App\Services\PengajuanWo::menunggu($laporan->wo_asal ?? null))
                      <button type="button" class="btn badge bg-label-dark" data-bs-toggle="collapse" data-bs-target="#tolak-wo-{{ $laporan->id }}" aria-expanded="false" aria-controls="tolak-wo-{{ $laporan->id }}">Tolak WO</button>
                      @endif
                      @if ($opsiTagihan && $laporan->ditagihkan())
                      <button type="button" class="btn badge bg-label-info" data-pratinjau-tagihan="{{ route('laporan-admin.pratinjau', $laporan->id) }}" title="Lihat rincian tagihan sebelum Accept">
                        <i class="bx bx-calculator me-1"></i>Tagihan
                      </button>
                      @endif

                      <button type="button" class="btn badge bg-label-primary"
                        data-chat-laporan="{{ $laporan->id }}">
                        <span class="d-flex align-items-center" data-laporan-id="{{ $laporan->id }}">
                          <i class="bx bx-comment-detail me-1"></i>
                          Comment
                          <span class="notif-chat badge rounded-pill bg-danger ms-1"
                            style="{{ $laporan->chatCount > 0 ? '' : 'display:none' }}">
                            {{ $laporan->chatCount ?: '' }}
                          </span>
                        </span>
                      </button>
                    </div>
                  </div>
                  {{-- C5: catatan wajib (K-5); disimpan sebagai komentar laporan + audit, dan dikirim di Telegram ke teknisi --}}
                  <div class="collapse mt-2" id="revisi-{{ $laporan->id }}">
                    <label class="form-label small mb-1" for="catatan-revisi-{{ $laporan->id }}">Apa yang harus diperbaiki teknisi?</label>
                    <textarea class="form-control form-control-sm" id="catatan-revisi-{{ $laporan->id }}" name="catatan_revisi" rows="2" maxlength="1000" placeholder="mis. foto ODP belum ada, jam selesai salah"></textarea>
                    <button type="submit" name="status" value="reject" class="btn btn-sm btn-danger mt-2" data-kirim-revisi="{{ $laporan->id }}">Kirim permintaan revisi</button>
                  </div>
                </div>
              </div>
            </form>
            {{-- WO ajuan teknisi yang tidak sah: WO dibatalkan & laporan ditutup permanen (PengajuanWo::tolak) --}}
            @if (\App\Services\PengajuanWo::menunggu($laporan->wo_asal ?? null))
              <form method="POST" action="{{ route('work-order.ajuan.tolak', $laporan->wo_asal->id) }}" class="collapse px-4 pb-3" id="tolak-wo-{{ $laporan->id }}">
                @csrf
                <label class="form-label small mb-1" for="alasan-tolak-{{ $laporan->id }}">Alasan menolak {{ $laporan->wo_asal->nomor }}</label>
                <textarea class="form-control form-control-sm" id="alasan-tolak-{{ $laporan->id }}" name="alasan_tolak" rows="2" minlength="5" maxlength="500" required placeholder="mis. pelanggan tidak meminta pekerjaan ini"></textarea>
                <div class="form-text">WO dibatalkan dan laporan ditutup permanen. Untuk kesalahan kecil, pakai Minta revisi.</div>
                <button type="submit" class="btn btn-sm btn-danger mt-2">Tolak WO &amp; tutup laporan</button>
              </form>
            @endif
          </div>
        </div>
      @endforeach
      <div class="mt-4 d-flex justify-content-center">
        {{ $laporans->links('pagination::bootstrap-5') }}
      </div>
    </div>
  </div>
</div>

{{-- Modal --}}
<!-- Modal untuk menampilkan gambar -->
<div class="modal fade" id="imageModal" tabindex="-1" aria-labelledby="imageModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="imageModalLabel">Dokumentasi</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <img id="modalImage" src="" alt="Dokumentasi" class="img-fluid">
            </div>
        </div>
    </div>
</div>


@endsection
{{-- Redirect to Chat Whastapp --}}
@if (session('whatsappLink'))
    <script>
        window.open('{{ session('whatsappLink') }}', '_blank');
    </script>
@endif
@section('js')
{{-- script galeri laporan --}}
<script>
    function openImageModal(imageSrc) {
        // Set the src of the image inside the modal to the clicked image
        document.getElementById('modalImage').src = imageSrc;

        // Show the modal
        var imageModal = new bootstrap.Modal(document.getElementById('imageModal'));
        imageModal.show();
    }

    // Tampilkan / sembunyikan foto ke-4 dan seterusnya dalam satu laporan
    function toggleFotoExtra(button) {
        const container = button.parentElement;
        const extras = container.querySelectorAll('.foto-extra');
        const showing = button.dataset.showing === '1';

        extras.forEach(function (el) {
            const img = el.querySelector('img[data-src]');
            if (img) { // unduh gambar hanya saat pertama kali ditampilkan
                img.src = img.dataset.src;
                img.removeAttribute('data-src');
            }
            el.classList.toggle('d-none', showing);
        });

        button.dataset.showing = showing ? '0' : '1';
        button.textContent = showing ? button.dataset.labelMore : 'Sembunyikan';
    }
</script>

{{-- komentar laporan: modal live chat & badge di-handle global oleh layouts/partials/chat_laporan --}}

{{-- diskon tersembunyi: tulis persen yang terisi di tombolnya, dan buka lagi bila isiannya ditolak browser --}}
<script>
document.addEventListener('DOMContentLoaded', function () {
  document.querySelectorAll('[data-diskon-laporan]').forEach(function (kotak) {
    const ringkas = document.querySelector('[data-bs-target="#' + kotak.id + '"] [data-ringkas-diskon]');
    const tulis = function () {
      const isi = [...kotak.querySelectorAll('input')].filter((i) => Number(i.value) > 0).map((i) => i.dataset.label + ' ' + i.value + '%');
      ringkas.textContent = isi.length ? ': ' + isi.join(', ') : '';
    };
    kotak.addEventListener('input', tulis);
    kotak.addEventListener('invalid', () => bootstrap.Collapse.getOrCreateInstance(kotak, { toggle: false }).show(), true);
    tulis();
  });
});
</script>

{{-- pratinjau tagihan sebelum Accept --}}
@include('admin.partials.kantor_approval_js')
<script src="{{ asset('js/pratinjau-tagihan.js') }}?v={{ filemtime(public_path('js/pratinjau-tagihan.js')) }}"></script>

 {{-- Script Transport Exist Mitra --}}
{{-- <script>
  document.querySelectorAll('input[name="transport_mitra"]').forEach(el => {
    el.addEventListener('change', function() {
      if (this.checked && this.dataset.sudahTransport === "1") {
        if (!confirm("Transport sudah pernah dihitung hari ini. Yakin ingin tambah lagi?")) {
          this.checked = false;
        }
      }
    });
  });
</script> --}}

{{-- Script Transport Mobil Mitra --}}
<script>
document.addEventListener('DOMContentLoaded', function () {

  document.querySelectorAll('.transport-checkbox').forEach(function (checkbox) {
    const card = checkbox.closest('.card');
    const kendaraanWrapper = card.querySelector('.kendaraan-wrapper');
    
    // Selector untuk input di dalamnya agar bisa di-reset
    const kendaraanInput = kendaraanWrapper?.querySelector('input[name="kendaraan"]');

    // Fungsi sakti untuk muncul/sembunyi
    const toggleTransportExtras = (isChecked) => {
      if (isChecked) {
        // Munculkan semua
        kendaraanWrapper?.classList.remove('d-none');
      } else {
        // Sembunyikan semua
        kendaraanWrapper?.classList.add('d-none');
        
        // Reset data agar tidak terkirim ke server saat hidden
        if (kendaraanInput) kendaraanInput.value = ''; 
      }
    };

    // 1. Cek kondisi awal (saat page load)
    toggleTransportExtras(checkbox.checked);

    // 2. Event Listener saat klik checkbox transport
    checkbox.addEventListener('change', function () {
      // Logika konfirmasi jika sudah pernah transport hari ini
      if (this.checked && this.dataset.sudahTransport === "1") {
        if (!confirm("Transport sudah pernah dihitung hari ini. Yakin ingin tambah lagi?")) {
          this.checked = false;
          toggleTransportExtras(false);
          return;
        }
      }
      
      toggleTransportExtras(this.checked);
    });
  });
});
</script>

<script>
// C5: "Kirim permintaan revisi" butuh catatan (server juga memeriksa). Tidak memakai atribut required
// agar tombol Setujui di form yang sama tidak ikut terhalang.
document.addEventListener('click', function (e) {
  const b = e.target.closest('[data-kirim-revisi]');
  if (!b) return;
  const t = document.getElementById('catatan-revisi-' + b.dataset.kirimRevisi);
  if (t && t.value.trim() === '') {
    e.preventDefault();
    t.classList.add('is-invalid');
    t.focus();
  }
});
document.addEventListener('input', function (e) {
  if (e.target.matches('[id^="catatan-revisi-"]')) e.target.classList.remove('is-invalid');
});
</script>

@endsection
