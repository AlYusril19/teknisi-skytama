<?php

namespace App\Services;

use App\Models\BookingMitra;
use App\Models\Galeri;
use App\Models\JenisPekerjaan;
use App\Models\LaporanKehadiran;
use App\Models\LaporanKerja;
use App\Models\Teknisi;
use App\Models\WorkOrder;
use App\Services\Kpi\HitungKpi;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * C4: draf laporan kerja otomatis saat work order selesai (docs/RANCANGAN-P1.md §4.1).
 *
 * - Status SELALU 'draft': teknisi memeriksa, melengkapi barang/foto/kendaraan, lalu mengirim sendiri.
 * - Tidak menyentuh tagihan, KPI, atau Gudang (barang hanya dari catatan WO, BarangWorkOrder; tagihan & stok tetap saat admin Accept).
 * - Tidak dobel: WO dikunci, dan WO yang sudah punya laporan_kerja_id dilewati.
 * - Jam = segmen kerja terakhir (keputusan owner K-2). Segmen sebelumnya ditulis di keterangan.
 *   Segmen yang hanya terpisah break digabung, dan break-nya menjadi waktu tunda laporan (ProgresWorkOrder).
 */
class LaporanDariWorkOrder
{
    public const SAKLAR = 'laporan_draf_otomatis_wo';

    public static function aktif(): bool
    {
        return (string) PengaturanTagihan::get(self::SAKLAR) === '1';
    }

    /** Buat draf untuk WO yang baru selesai. null = sudah ada laporan / WO belum selesai. */
    public static function buatDraf(WorkOrder $wo, $olehId = null): ?LaporanKerja
    {
        $laporan = DB::transaction(function () use ($wo, $olehId) {
            $segar = WorkOrder::with(['jenis', 'pelanggan', 'penugasan', 'log'])->whereKey($wo->id)->lockForUpdate()->first();
            if (! $segar || $segar->status !== 'selesai' || $segar->laporan_kerja_id) {
                return null;
            }
            $isi = self::isian($segar, $olehId);
            $barang = BarangWorkOrder::untukLaporan($segar, $isi['pic']); // dicatat selama WO dikerjakan; saklar mati = kosong

            $data = [
                'user_id' => $isi['pic'],
                'jenis_kegiatan' => $isi['jenis_kegiatan'],
                'keterangan_kegiatan' => $isi['keterangan_kegiatan'],
                'alamat_kegiatan' => $isi['alamat_kegiatan'],
                'tanggal_kegiatan' => $isi['tanggal_kegiatan'],
                'jam_mulai' => $isi['jam_mulai'],
                'jam_selesai' => $isi['jam_selesai'],
                'tanggal_selesai' => $isi['tanggal_selesai'],
                'customer_id' => $isi['mitra']['customer_id'] ?? null, // WO = pelanggan Billing; mitra hanya dari WO ajuan teknisi
                'jenis_pekerjaan_mitra' => $isi['jenis_pekerjaan_mitra'],
                'barang' => json_encode($barang['barang'] ?: null), // null = sama dengan simpan form tanpa barang
                'barang_kembali' => json_encode($barang['barang_kembali'] ?: null),
                'status' => 'draft',
                'kendaraan_id' => null,
            ];
            if (! LaporanKerja::adaKolomJenisMitra()) {
                unset($data['jenis_pekerjaan_mitra']);
            }
            if (! empty($isi['mitra']['mitra_luar_id']) && LaporanKerja::adaKolomMitraLuar()) {
                $data['mitra_luar_id'] = $isi['mitra']['mitra_luar_id'];
            }
            $laporan = LaporanKerja::create($data);

            foreach ($isi['rekan'] as $r) {
                Teknisi::create(['laporan_id' => $laporan->id, 'teknisi_id' => $r['user_id'], 'helper' => $r['helper']]);
            }
            if (KehadiranLaporan::tersedia()) {
                foreach ($isi['jam_orang'] as $j) {
                    LaporanKehadiran::create([
                        'laporan_id' => $laporan->id, 'user_id' => (string) $j['user_id'], 'mulai' => $j['mulai'], 'selesai' => $j['selesai'],
                        'alasan_keluar' => null, 'sumber' => 'wo', 'diinput_oleh' => $olehId ? (string) $olehId : null,
                    ]);
                }
            }

            if ($isi['jeda']) {
                JedaLaporan::simpan($laporan, null, $isi['jeda'], $olehId ? (string) $olehId : null);
            }

            $segar->update(['laporan_kerja_id' => $laporan->id]);
            AlurWorkOrder::catat($segar, 'laporan', $segar->status, $segar->status, 'Draf laporan kerja #' . $laporan->id . ' dibuat otomatis'
                . ($isi['periksa_jam'] ? ' (WO sempat ditunda: periksa jam).' : '.'));

            return $laporan;
        });
        if ($laporan) {
            self::salinFoto($wo->fresh());
            KantorLaporan::catat($laporan);
        }

        return $laporan;
    }

    /**
     * Salin foto riwayat WO ke foto laporan (berkasnya disalin: menghapus foto laporan tidak menghapus foto WO).
     * Aman dipanggil ulang; gagal menyalin tidak menggagalkan laporan.
     */
    public static function salinFoto(WorkOrder $wo): void
    {
        if (! $wo->laporan_kerja_id || ! ProgresWorkOrder::aktif()) {
            return;
        }
        try {
            $disk = Storage::disk('public');
            $ada = Galeri::where('laporan_id', $wo->laporan_kerja_id)->pluck('file_path')->all();
            foreach ($wo->log()->orderBy('id')->get()->pluck('foto')->flatten()->filter() as $asal) {
                $tujuan = 'dokumentasi_foto/wo-' . $wo->laporan_kerja_id . '-' . basename($asal);
                if (! in_array($tujuan, $ada, true) && $disk->exists($asal) && $disk->copy($asal, $tujuan)) {
                    Galeri::create(['laporan_id' => $wo->laporan_kerja_id, 'file_path' => $tujuan]);
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Salin foto ' . $wo->nomor . ' ke laporan gagal: ' . $e->getMessage());
        }
    }

    /**
     * Keterangan laporan dari WO. Saklar wo_proses_break hidup: ringkas, satu baris per kejadian ("09:00 Dalam proses: ...").
     * Nomor WO, pelanggan, dan break tidak ditulis karena sudah tampil di bagian lain laporan.
     */
    public static function keterangan(WorkOrder $wo): string
    {
        $wo->loadMissing(['jenis', 'pelanggan', 'log']);
        $jam = self::jamKerja($wo);
        if (ProgresWorkOrder::aktif()) {
            return self::kronologi($wo, $jam);
        }
        $keterangan = '[' . $wo->nomor . '] ' . ($wo->jenis->nama ?? '') . ' - ' . $wo->sasaran()
            . ($wo->pelanggan->isNotEmpty() ? ' (' . $wo->pelanggan->map(fn ($p) => $p->snapshot['kode'] ?? $p->snapshot['nama'] ?? '')->filter()->implode(', ') . ')' : '')
            . "\n" . $wo->deskripsi
            . ($wo->catatan_teknisi ? "\nHasil: " . $wo->catatan_teknisi : '');
        foreach ($jam['sebelumnya'] as $s) {
            $keterangan .= "\nDikerjakan juga: " . $s['mulai']->translatedFormat('j M H:i') . '–' . ($s['selesai'] ? $s['selesai']->format('H:i') : '?')
                . ($s['alasan'] ? ' (ditunda: ' . $s['alasan'] . ')' : '');
        }

        return $keterangan;
    }

    /** @param array $jam hasil jamKerja() */
    private static function kronologi(WorkOrder $wo, array $jam): string
    {
        // tanggal hanya ditulis bila berbeda dengan tanggal laporan
        $tanggal = ($jam['mulai'] ?? $wo->mulai_at ?? $wo->selesai_at ?? now())->toDateString();
        $baris = [];
        $tulis = function (?Carbon $t, string $label, string $teks) use (&$baris, $tanggal) {
            $waktu = $t ? ($t->toDateString() === $tanggal ? $t->format('H:i') : $t->translatedFormat('j M H:i')) . ' ' : '';
            $baris[] = $waktu . $label . ($teks !== '' ? ': ' . $teks : '');
        };
        $break = array_map(fn ($j) => $j['mulai']->format('Y-m-d H:i'), $jam['jeda']); // sudah ada di waktu tunda laporan
        $booking = BookingMitra::untukWorkOrder($wo->id); // deskripsi WO booking memuat nomor, kontak, dan tautan lokasi
        $tugas = Str::squish((string) ($booking->deskripsi ?? $wo->deskripsi));
        $sudahMulai = $habisBreak = false;
        foreach ($wo->log->sortBy('id') as $l) {
            $catatan = Str::squish((string) $l->catatan);
            if ($l->aksi === 'mulai' && ! $sudahMulai) {
                $sudahMulai = true;
                $tulis($l->created_at, 'Mulai', $catatan === '' || $catatan === $tugas ? $tugas : rtrim($tugas, '. ') . '. ' . $catatan);
            } elseif (! $sudahMulai) {
                continue;
            } elseif ($l->aksi === 'mulai') {
                if (! $habisBreak || $catatan !== '') {
                    $tulis($l->created_at, 'Lanjut', $catatan);
                }
            } elseif ($l->aksi === 'proses') {
                $tulis($l->created_at, 'Dalam proses', $catatan);
            } elseif ($l->aksi === 'tunda') {
                $habisBreak = $l->jeda_alasan && in_array($l->created_at->format('Y-m-d H:i'), $break, true);
                if (! $habisBreak) {
                    $tulis($l->created_at, 'Ditunda', $l->jeda_alasan ? Str::after($catatan, 'Break: ') : $catatan);
                }
            } elseif ($l->aksi === GantiTeknisi::AKSI && $l->ke_status !== 'selesai') {
                $tulis($l->created_at, 'Ganti teknisi', ''); // alasannya hanya di riwayat WO
            } elseif ($l->aksi === 'jadwal_ulang') {
                $habisBreak = false;
                $tulis($l->created_at, 'Ditunda', 'pelanggan tidak di rumah');
            }
        }
        if (! $sudahMulai) {
            $tulis($wo->mulai_at, 'Mulai', $tugas);
        }
        if ($wo->catatan_teknisi) {
            $tulis($wo->selesai_at, 'Selesai', Str::squish($wo->catatan_teknisi));
        }

        return implode("\n", $baris);
    }

    /** Isian laporan dari WO (tanpa menyimpan). */
    public static function isian(WorkOrder $wo, $olehId = null): array
    {
        $wo->loadMissing(['jenis', 'pelanggan', 'penugasan', 'log']);
        ['mulai' => $mulaiKerja, 'jeda' => $jeda, 'sebelumnya' => $sebelumnya] = self::jamKerja($wo);
        $mulai = $mulaiKerja ?? ($wo->mulai_at ?? $wo->selesai_at ?? now());
        $selesai = $wo->selesai_at ?? now();
        if ($selesai->copy()->startOfMinute()->lte($mulai->copy()->startOfMinute())) {
            // jam sama: aturan lama akan membacanya sebagai lewat tengah malam (24 jam). Beri 1 menit.
            $selesai = $mulai->copy()->startOfMinute()->addMinute();
        }

        // PIC: teknisi utama → yang pertama mengambil → yang menekan selesai
        $utama = $wo->penugasan->firstWhere('utama', true) ?? $wo->penugasan->sortBy('id')->first();
        $pic = $utama?->user_id ?? $olehId;
        $rekanIds = $wo->penugasan->pluck('user_id')->reject(fn ($id) => (string) $id === (string) $pic)->unique()->values()->all();
        $peran = HitungKpi::peran($rekanIds);
        $rekan = array_map(fn ($id) => ['user_id' => $id, 'helper' => ($peran[$id] ?? 'teknisi') === 'helper'], $rekanIds);

        // yang bergabung setelah jam mulai: jam sendiri dari waktu gabung sampai selesai
        $jamOrang = [];
        if ($rekanIds && ($ganti = GantiTeknisi::mulaiPengganti($wo, $utama, $mulai, $selesai))) { // PIC menggantikan di tengah pekerjaan
            $jamOrang[] = ['user_id' => $pic, 'mulai' => $ganti, 'selesai' => $selesai->copy()->startOfMinute()];
        }
        foreach ($wo->penugasan as $p) {
            if (! in_array($p->user_id, $rekanIds) || ! $p->created_at) {
                continue;
            }
            $gabung = $p->created_at->copy()->startOfMinute();
            if ($gabung->gt($mulai) && $gabung->lt($selesai)) {
                $jamOrang[] = ['user_id' => $p->user_id, 'mulai' => $gabung, 'selesai' => $selesai->copy()->startOfMinute()];
            }
        }

        $alamat = $wo->alamatTampil();
        $mitra = PengajuanWo::mitra($wo);
        $kegiatan = JenisPekerjaan::KEGIATAN_LAPORAN[$wo->jenis->kode ?? ''] ?? 'project';

        return [
            'pic' => $pic,
            'jenis_kegiatan' => $mitra ? 'mitra' : $kegiatan,
            'mitra' => $mitra,
            'jenis_pekerjaan_mitra' => $mitra && isset(LaporanKerja::JENIS_MITRA[$kegiatan]) ? $kegiatan : null,
            'tanggal_kegiatan' => $mulai->toDateString(),
            'jam_mulai' => $mulai->format('H:i'),
            'jam_selesai' => $selesai->format('H:i'),
            'tanggal_selesai' => LaporanKerja::tentukanTanggalSelesai($mulai->toDateString(), $mulai->format('H:i'), $selesai->format('H:i'), $selesai->toDateString()),
            'keterangan_kegiatan' => self::keterangan($wo),
            'alamat_kegiatan' => $alamat === '-' ? '' : $alamat,
            'rekan' => $rekan,
            'jam_orang' => $jamOrang,
            'jeda' => $jeda,
            'periksa_jam' => count($sebelumnya) > 0,
        ];
    }

    /** WO sempat ditunda lalu dilanjutkan (lebih dari satu segmen kerja): jam draf perlu diperiksa. Break tidak dihitung. */
    public static function perluPeriksaJam(WorkOrder $wo): bool
    {
        return $wo->log()->where('aksi', 'mulai')->count() - count(self::jamKerja($wo)['jeda']) > 1;
    }

    /** Break paling lama yang masih dianggap satu pekerjaan; lebih lama (mis. lanjut besok) = sesi terpisah seperti tunda biasa. */
    public const MAKS_BREAK_JAM = 8;

    /**
     * Jam kerja untuk laporan: segmen terakhir, ditarik mundur melewati segmen yang hanya terpisah break.
     *
     * @return array{mulai: ?Carbon, jeda: array<int, array{mulai: Carbon, selesai: Carbon, alasan: string, catatan: ?string}>, sebelumnya: array}
     */
    public static function jamKerja(WorkOrder $wo): array
    {
        $wo->loadMissing('log');
        $segmen = self::segmen($wo);
        $i = count($segmen) - 1;
        if ($i < 0) {
            return ['mulai' => null, 'jeda' => [], 'sebelumnya' => []];
        }
        $jeda = [];
        $detik = 0;
        $menit = fn (Carbon $t) => $t->copy()->startOfMinute();
        if (JedaLaporan::tersedia()) {
            while ($i > 0 && ($s = $segmen[$i - 1])['jeda'] && count($jeda) < JedaLaporan::MAKS) {
                [$dari, $sampai] = [$menit($s['selesai']), $menit($segmen[$i]['mulai'])];
                if ($dari->diffInMinutes($sampai) > self::MAKS_BREAK_JAM * 60) {
                    break;
                }
                array_unshift($jeda, ['mulai' => $dari, 'selesai' => $sampai, 'alasan' => $s['jeda'], 'catatan' => $s['jeda_catatan']]);
                $detik += $sampai->getTimestamp() - $dari->getTimestamp();
                $i--;
            }
        }
        // break menghabiskan seluruh jam (mulai lalu langsung break): laporan akan ditolak, pakai segmen terakhir saja
        if ($jeda && $detik >= $menit($wo->selesai_at ?? now())->getTimestamp() - $menit($segmen[$i]['mulai'])->getTimestamp()) {
            $jeda = [];
            $i = count($segmen) - 1;
        }

        $mulai = $segmen[$i]['mulai'];
        // satu-satunya orang di WO masuk menggantikan (GantiTeknisi): jamnya sejak pergantian, bukan sejak teknisi lama menekan Mulai
        if ($wo->loadMissing('penugasan')->penugasan->count() === 1 && ($ganti = GantiTeknisi::mulaiPengganti($wo, $wo->penugasan->first(), $mulai, $wo->selesai_at ?? now()))) {
            foreach ($jeda as $j) { // diganti saat break: mulai setelah break itu
                $ganti = $ganti->betweenIncluded($j['mulai'], $j['selesai']) ? $j['selesai']->copy() : $ganti;
            }
            $mulai = $ganti;
            $jeda = array_values(array_filter($jeda, fn ($j) => $j['mulai']->gte($ganti)));
        }

        return ['mulai' => $mulai, 'jeda' => $jeda, 'sebelumnya' => array_slice($segmen, 0, $i)];
    }

    /**
     * Segmen kerja dari log WO: tiap 'mulai' membuka segmen, 'tunda'/'selesai'/'jadwal_ulang' menutupnya.
     *
     * @return array<int, array{mulai: Carbon, selesai: ?Carbon, alasan: ?string, jeda: ?string, jeda_catatan: ?string}>
     */
    private static function segmen(WorkOrder $wo): array
    {
        $hasil = [];
        $buka = null;
        foreach ($wo->log->sortBy('id') as $l) {
            if ($l->aksi === 'mulai') {
                $buka = $l->created_at;
            } elseif ($buka && in_array($l->aksi, ['tunda', 'selesai', 'jadwal_ulang'], true)) {
                $jeda = $l->aksi === 'tunda' ? $l->jeda_alasan : null;
                $hasil[] = ['mulai' => $buka, 'selesai' => $l->created_at, 'alasan' => $l->aksi === 'selesai' ? null : $l->catatan, 'jeda' => $jeda,
                    // catatan log: "Break: Cuaca / hujan. catatan teknisi"
                    'jeda_catatan' => $jeda ? (trim(Str::after((string) $l->catatan, 'Break: ' . (JedaLaporan::ALASAN[$jeda] ?? '')), '. ') ?: null) : null];
                $buka = null;
            }
        }

        return $hasil;
    }
}
