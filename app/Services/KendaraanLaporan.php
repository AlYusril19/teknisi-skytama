<?php

namespace App\Services;

use App\Models\Biaya;
use App\Models\Kendaraan;
use App\Models\LaporanKendaraan;
use App\Models\LaporanKerja;
use App\Models\Reimburse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Kendaraan per orang (pelapor + teknisi/helper yang di-tag) dan reimburse BBM kendaraan mandiri.
 *
 * Form teknisi:
 *   kendaraan_id                      kendaraan pelapor
 *   kendaraan_rekan[<user_id>]        '' = bersama, atau id kendaraan sendiri
 *   reimburse[<user_id>][nominal]     nominal nota BBM (hanya kendaraan pribadi/mandiri)
 *   reimburse[<user_id>][nota]        foto nota
 * Form approval admin:
 *   koreksi_kendaraan[<user_id>]      '' = bersama, atau id kendaraan
 */
class KendaraanLaporan
{
    public const MAKS_REIMBURSE = 5000000;

    /** Tabel sudah dimigrasi? (aman dipanggil sebelum `php artisan migrate`). */
    public static function tersedia(): bool
    {
        static $ada = null;
        if ($ada === null) {
            try {
                $ada = Schema::hasTable('laporan_kendaraan') && Schema::hasTable('reimburse')
                    && Schema::hasColumn('laporan_kerja', 'kendaraan_per_orang');
            } catch (\Throwable $e) {
                $ada = false;
            }
        }

        return $ada;
    }

    public static function aturanValidasi(Request $request): array
    {
        // wajib pilih kendaraan saat laporan mitra di-post (draft boleh kosong), selama master kendaraan sudah diisi admin
        $wajib = $request->jenis_kegiatan === 'mitra' && $request->status === 'pending'
            && self::tersedia() && Kendaraan::where('aktif', true)->exists();

        return [
            'kendaraan_id' => [$wajib ? 'required' : 'nullable', 'integer', 'exists:kendaraan,id'],
            'kendaraan_rekan' => 'nullable|array',
            'kendaraan_rekan.*' => 'nullable|integer|exists:kendaraan,id',
            'reimburse' => 'nullable|array',
            'reimburse.*.nominal' => 'nullable|numeric|min:0|max:' . self::MAKS_REIMBURSE,
            'reimburse.*.nota' => 'nullable|file|mimes:jpg,jpeg,png,webp|max:10240',
        ];
    }

    public static function pesanValidasi(): array
    {
        return [
            'kendaraan_id.required' => 'Pilih kendaraan yang Anda pakai untuk kegiatan mitra.',
            'reimburse.*.nota.mimes' => 'Foto nota harus berupa gambar (jpg, png, webp).',
            'reimburse.*.nota.max' => 'Foto nota maksimal 10MB.',
            'reimburse.*.nominal.max' => 'Nominal reimburse terlalu besar.',
        ];
    }

    /** Simpan kendaraan per orang + reimburse dari form teknisi (create/update). */
    public static function simpanDariForm(LaporanKerja $laporan, Request $request, string $pelaporId): array
    {
        $pesan = [];
        if (! self::tersedia()) {
            return $pesan;
        }

        if ($request->jenis_kegiatan !== 'mitra') {
            LaporanKendaraan::where('laporan_id', $laporan->id)->delete();
            Reimburse::where('laporan_id', $laporan->id)->whereNotIn('status', Reimburse::TERKUNCI)->get()->each(fn ($r) => self::hapusReimburse($r));
            $laporan->update(['kendaraan_per_orang' => false]);

            return $pesan;
        }

        $peserta = [$pelaporId => ['peran' => 'pelapor', 'kendaraan_id' => $request->kendaraan_id ?: null]];
        $rekan = (array) $request->input('kendaraan_rekan', []);
        foreach ((array) $request->input('teknisi_ids', []) as $id) {
            $peserta[(string) $id] ??= ['peran' => 'teknisi', 'kendaraan_id' => ($rekan[$id] ?? '') ?: null];
        }
        foreach ((array) $request->input('helper_ids', []) as $id) {
            $peserta[(string) $id] ??= ['peran' => 'helper', 'kendaraan_id' => ($rekan[$id] ?? '') ?: null];
        }

        // satu kendaraan di satu laporan hanya berangkat sekali: pemakai berikutnya otomatis "Bersama"
        $peserta = self::rapikanBersama($peserta, $pesan);

        LaporanKendaraan::where('laporan_id', $laporan->id)->whereNotIn('user_id', array_map('strval', array_keys($peserta)))->delete();
        foreach ($peserta as $userId => $p) {
            LaporanKendaraan::updateOrCreate(
                ['laporan_id' => $laporan->id, 'user_id' => (string) $userId],
                ['peran' => $p['peran'], 'kendaraan_id' => $p['kendaraan_id'], 'koreksi' => null]
            );
        }
        $laporan->update(['kendaraan_per_orang' => true]);

        // ---------- reimburse BBM kendaraan mandiri ----------
        $kendaraan = Kendaraan::whereIn('id', array_filter(array_column($peserta, 'kendaraan_id')))->get()->keyBy('id');
        $input = (array) $request->input('reimburse', []);
        foreach ($peserta as $userId => $p) {
            $k = $p['kendaraan_id'] ? $kendaraan->get($p['kendaraan_id']) : null;
            $lama = Reimburse::where('laporan_id', $laporan->id)->where('user_id', (string) $userId)->where('jenis', 'bbm')->first();
            if ($lama && in_array($lama->status, Reimburse::TERKUNCI, true)) {
                continue; // sudah diproses admin, tidak diubah dari form teknisi
            }
            $nominal = (float) ($input[$userId]['nominal'] ?? 0);
            $file = $request->file("reimburse.$userId.nota");

            if (! $k || $k->kepemilikan !== 'pribadi' || $nominal <= 0) {
                if ($lama) {
                    self::hapusReimburse($lama);
                }
                continue;
            }
            if (! $file && ! ($lama && $lama->foto_nota)) {
                $pesan[] = 'Reimburse belum disimpan: foto nota BBM wajib diunggah.';
                continue;
            }

            $data = [
                'kendaraan_id' => $k->id,
                'nominal' => $nominal,
                'status' => 'diajukan',
                'nominal_disetujui' => null,
                'catatan_admin' => null,
                'diproses_oleh' => null,
                'diproses_pada' => null,
            ];
            if ($file) {
                $data['foto_nota'] = self::kompresGambar($file, 'nota_reimburse');
                if ($lama && $lama->foto_nota) {
                    Storage::disk('public')->delete($lama->foto_nota);
                }
            }
            Reimburse::updateOrCreate(
                ['laporan_id' => $laporan->id, 'user_id' => (string) $userId, 'jenis' => 'bbm'],
                $data
            );
        }

        return $pesan;
    }

    /**
     * Kendaraan yang sama dipilih lebih dari satu orang di laporan yang sama (mis. satu motor berboncengan):
     * orang pertama (urutan pelapor → teknisi → helper) yang membawa, sisanya dijadikan "Bersama" (kendaraan_id null).
     *
     * @param array<string, array{peran: string, kendaraan_id: mixed}> $peserta
     */
    public static function rapikanBersama(array $peserta, array &$pesan = []): array
    {
        $urut = ['pelapor' => 0, 'teknisi' => 1, 'helper' => 2];
        $kunci = array_keys($peserta);
        $posisi = array_flip($kunci);
        usort($kunci, fn ($a, $b) => [$urut[$peserta[$a]['peran']] ?? 3, $posisi[$a]] <=> [$urut[$peserta[$b]['peran']] ?? 3, $posisi[$b]]);
        $pembawa = [];
        foreach ($kunci as $uid) {
            $kid = $peserta[$uid]['kendaraan_id'] ?? null;
            if (! $kid) {
                continue;
            }
            if (isset($pembawa[(int) $kid])) {
                $peserta[$uid]['kendaraan_id'] = null;
                $pesan[] = self::namaUser($uid) . ' memilih kendaraan yang sama dengan ' . self::namaUser($pembawa[(int) $kid]) . ', dicatat Bersama.';
                continue;
            }
            $pembawa[(int) $kid] = $uid;
        }

        return $peserta;
    }

    private static function hapusReimburse(Reimburse $r): void
    {
        if ($r->foto_nota) {
            Storage::disk('public')->delete($r->foto_nota);
        }
        $r->delete();
    }

    /**
     * Kecilkan gambar (sisi terpanjang 1280px, JPEG kualitas 70) agar hemat storage.
     * Jika GD tidak tersedia / gagal, file asli disimpan apa adanya.
     */
    public static function kompresGambar(UploadedFile $file, string $folder, string $disk = 'public'): string
    {
        try {
            if (! function_exists('imagecreatefromstring')) {
                throw new \RuntimeException('GD tidak tersedia');
            }
            $isi = file_get_contents($file->getRealPath());
            $img = @imagecreatefromstring($isi);
            if (! $img) {
                throw new \RuntimeException('bukan gambar');
            }
            // putar sesuai EXIF (foto HP)
            if (function_exists('exif_read_data') && in_array(strtolower($file->getClientOriginalExtension()), ['jpg', 'jpeg'])) {
                $exif = @exif_read_data($file->getRealPath());
                $putar = [3 => 180, 6 => -90, 8 => 90][$exif['Orientation'] ?? 1] ?? 0;
                if ($putar) {
                    $img = imagerotate($img, $putar, 0);
                }
            }
            $w = imagesx($img);
            $h = imagesy($img);
            $maks = 1280;
            $skala = min(1, $maks / max($w, $h));
            $nw = max(1, (int) round($w * $skala));
            $nh = max(1, (int) round($h * $skala));
            $baru = imagecreatetruecolor($nw, $nh);
            imagefill($baru, 0, 0, imagecolorallocate($baru, 255, 255, 255)); // latar putih untuk PNG transparan
            imagecopyresampled($baru, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
            ob_start();
            imagejpeg($baru, null, 70);
            $jpeg = ob_get_clean();
            imagedestroy($img);
            imagedestroy($baru);

            $path = $folder . '/' . now()->format('Ym') . '/' . \Illuminate\Support\Str::random(32) . '.jpg';
            Storage::disk($disk)->put($path, $jpeg);

            return $path;
        } catch (\Throwable $e) {
            Log::warning('Kompres gambar gagal, file asli disimpan: ' . $e->getMessage());

            return $file->store($folder, $disk);
        }
    }

    /**
     * Daftar orang & kendaraannya. $koreksi = [user_id => kendaraan_id|''] (pratinjau / approval admin).
     *
     * @return Collection<int, array{user_id:string, nama:string, peran:string, kendaraan:?Kendaraan}>
     */
    public static function daftar(LaporanKerja $laporan, array $koreksi = []): Collection
    {
        if (! self::tersedia() || ! $laporan->kendaraan_per_orang) {
            return collect();
        }
        $baris = LaporanKendaraan::with('kendaraan')->where('laporan_id', $laporan->id)->get()
            ->sortBy(fn ($b) => ['pelapor' => 0, 'teknisi' => 1, 'helper' => 2][$b->peran] ?? 3)->values();
        $idKoreksi = array_filter(array_map('intval', $koreksi));
        $kendaraanKoreksi = $idKoreksi ? Kendaraan::whereIn('id', $idKoreksi)->get()->keyBy('id') : collect();

        return $baris->map(function ($b) use ($koreksi, $kendaraanKoreksi) {
            $kendaraan = $b->kendaraan;
            $dikoreksi = false;
            if (array_key_exists($b->user_id, $koreksi)) {
                $baru = $koreksi[$b->user_id] ? $kendaraanKoreksi->get((int) $koreksi[$b->user_id]) : null;
                $dikoreksi = ($baru?->id) !== $b->kendaraan_id;
                $kendaraan = $baru;
            }

            return [
                'user_id' => (string) $b->user_id,
                'nama' => self::namaUser($b->user_id),
                'peran' => $b->peran,
                'kendaraan' => $kendaraan,
                'dikoreksi' => $dikoreksi,
                'koreksi' => $b->koreksi,
            ];
        });
    }

    private static function namaUser($id): string
    {
        static $cache = [];
        if (! isset($cache[$id])) {
            try {
                $cache[$id] = \App\Models\User::find($id)?->name ?? (\App\Models\UserApi::getUserById($id)['name'] ?? ('User #' . $id));
            } catch (\Throwable $e) {
                $cache[$id] = 'User #' . $id;
            }
        }

        return $cache[$id];
    }

    /**
     * Biaya perjalanan = biaya kendaraan + ganti waktu perjalanan teknisi.
     *
     *  - Kendaraan (per kendaraan yang berangkat): BBM pulang pergi (+ penyusutan kendaraan mandiri di mesin baru).
     *      rumus lama : jarak x 1,05; BBM = harga/konsumsi per km, tanpa data konsumsi mobil Rp667/km, motor Rp232/km.
     *      mesin baru : toleransi & tarif default dari Pengaturan Tagihan. Toleransi hanya untuk biaya kendaraan (berkeliling di sekitar lokasi).
     *  - Waktu (per orang yang ikut, termasuk yang "Bersama"): tarif gaji per jam / 60 x menit perjalanan pulang pergi.
     *      Menit perjalanan = menit/km kendaraan yang dinaiki x km pp (mesin baru: jarak asli tanpa toleransi, karena jam kerja mulai saat sampai). Yang "Bersama" memakai kendaraan pelapor.
     *      Tarif per jam: rumus lama = gaji (tambah - potong) / 26 / 8; mesin baru = komponen "dasar tarif jam" / pembagi.
     *
     * Laporan lama (tanpa kendaraan per orang): semua ikut kendaraan laporan (atau tarif default, centang mobil),
     * kendaraan dikali "jumlah kendaraan" dari form lama.
     *
     * @param array $lama ['mobil' => bool, 'jumlah' => int] input lama halaman approval
     */
    public static function rumus(LaporanKerja $laporan, ?Biaya $biaya, bool $mesinBaru, array $koreksi = [], array $lama = []): array
    {
        $perOrang = (bool) $laporan->kendaraan_per_orang && self::tersedia();
        $orang = $perOrang ? self::daftar($laporan, $koreksi) : self::daftarLama($laporan);
        $hasil = [
            'per_orang' => true, // tampilan rinci per kendaraan & per orang (pratinjau)
            'kendaraan_per_orang' => $perOrang,
            'mesin' => $mesinBaru ? 'baru' : 'lama',
            'total' => 0,
            'total_kendaraan' => 0,
            'total_waktu' => 0,
            'jarak_km' => 0,
            'jumlah_kendaraan' => 0,
            'kendaraan_list' => [],
            'waktu_list' => [],
            'bersama' => $perOrang ? $orang->whereNull('kendaraan')->pluck('nama')->values()->all() : [],
            'peringatan' => [],
            'keterangan' => 'Tidak ada jarak tempuh',
        ];
        if (! $biaya || $biaya->jarak_tempuh === null || (float) $biaya->jarak_tempuh <= 0) {
            return $hasil;
        }

        $toleransi = $mesinBaru ? PengaturanTagihan::angka('toleransi_jarak_persen') : 5;
        $jarak = (float) $biaya->jarak_tempuh * (1 + $toleransi / 100);
        $pp = $jarak * 2;
        $ppWaktu = $mesinBaru ? (float) $biaya->jarak_tempuh * 2 : $pp;
        $hasil['jarak_km'] = round($jarak, 2);
        $hasil['keterangan'] = 'Jarak ' . round($jarak, 2) . ' km (termasuk toleransi ' . $toleransi . '%) x 2 pulang pergi = ' . round($pp, 2) . ' km'
            . ($mesinBaru && $toleransi > 0 ? '. Ganti waktu tanpa toleransi: ' . round($ppWaktu / 2, 2) . ' km x 2 = ' . round($ppWaktu, 2) . ' km' : '');

        $mobilLama = ! $perOrang && ! empty($lama['mobil']);
        $info = function (?Kendaraan $k) use ($mesinBaru, $mobilLama) {
            $mobil = $k ? stripos((string) $k->jenis, 'mobil') !== false : $mobilLama;
            if ($k && $k->konsumsi_bbm > 0) {
                $bbmPerKm = (float) $k->harga_bbm / (float) $k->konsumsi_bbm;
                $sumberBbm = 'Rp' . number_format((float) $k->harga_bbm, 0, ',', '.') . ' / ' . (float) $k->konsumsi_bbm . ' km per liter';
            } else {
                $bbmPerKm = $mesinBaru ? PengaturanTagihan::angka($mobil ? 'bbm_per_km_mobil' : 'bbm_per_km_motor') : ($mobil ? 667 : 232);
                $sumberBbm = 'tarif default ' . ($mobil ? 'mobil' : 'motor');
            }
            $menitPerKm = $mesinBaru
                ? (($k && $k->menit_per_km > 0) ? (float) $k->menit_per_km : PengaturanTagihan::angka($mobil ? 'menit_per_km_mobil' : 'menit_per_km_motor'))
                : ($mobil ? 1.76 : 1.56);

            return [
                'label' => $k ? $k->nama . ' (' . ($k->jenis ?? '-') . ')' : ($mobil ? 'Mobil' : 'Motor') . ' (tarif default)',
                'mobil' => $mobil,
                'pribadi' => $k && $k->kepemilikan === 'pribadi',
                'bbm_per_km' => $bbmPerKm,
                'sumber_bbm' => $sumberBbm,
                'menit_per_km' => $menitPerKm,
            ];
        };

        // ---------- kendaraan yang berangkat ----------
        $kendaraanPelapor = $orang->firstWhere('peran', 'pelapor')['kendaraan'] ?? null;
        if ($perOrang) {
            // kendaraan yang sama hanya dihitung sekali (data lama / koreksi admin bisa memilih kendaraan yang sama)
            $pembawa = [];
            $berangkat = $orang->filter(function ($o) use (&$pembawa, &$hasil) {
                if ($o['kendaraan'] === null) {
                    return false;
                }
                if (isset($pembawa[$o['kendaraan']->id])) {
                    $hasil['bersama'][] = $o['nama'];
                    $hasil['peringatan'][] = $o['nama'] . ' memakai kendaraan yang sama dengan ' . $pembawa[$o['kendaraan']->id] . '; dihitung Bersama (kendaraan 1x).';

                    return false;
                }
                $pembawa[$o['kendaraan']->id] = $o['nama'];

                return true;
            })->values();
            $pembawaId = $berangkat->pluck('user_id')->map(fn ($u) => (string) $u)->all();
            if ($berangkat->isEmpty()) {
                $hasil['peringatan'][] = 'Tidak ada yang memakai kendaraan sendiri; dihitung 1 motor dengan tarif default.';
                $berangkat = collect([['nama' => $orang->first()['nama'] ?? '-', 'peran' => 'pelapor', 'kendaraan' => null, 'dikoreksi' => false]]);
            }
        } else {
            $jumlah = max(1, (int) ($lama['jumlah'] ?? 1));
            $berangkat = collect(array_fill(0, $jumlah, ['nama' => $orang->first()['nama'] ?? '-', 'peran' => 'pelapor', 'kendaraan' => $kendaraanPelapor, 'dikoreksi' => false]));
        }
        foreach ($berangkat as $o) {
            $k = $o['kendaraan'];
            $i = $info($k);
            $bbm = $i['bbm_per_km'] * $pp;
            $penyusutan = ($mesinBaru && $i['pribadi'] && $k->penyusutan_per_km > 0) ? (float) $k->penyusutan_per_km * $pp : 0;
            $hasil['kendaraan_list'][] = [
                'user_id' => $o['user_id'] ?? null,
                'nama' => $o['nama'],
                'peran' => $o['peran'],
                'kendaraan' => $i['label'],
                'kepemilikan' => $k ? ($i['pribadi'] ? 'mandiri' : 'kantor') : '-',
                'dikoreksi' => $o['dikoreksi'] ?? false,
                'bbm_per_km' => round($i['bbm_per_km'], 2),
                'sumber_bbm' => $i['sumber_bbm'],
                'bbm' => round($bbm),
                'penyusutan' => round($penyusutan),
                'subtotal' => round($bbm + $penyusutan),
            ];
            $hasil['total_kendaraan'] += $bbm + $penyusutan;
        }

        // ---------- ganti waktu perjalanan per orang ----------
        foreach ($orang as $o) {
            $naik = $o['kendaraan'] ?? $kendaraanPelapor;
            $i = $info($naik);
            $menit = $i['menit_per_km'] * $ppWaktu;
            $tarifJam = self::tarifPerJam($o['user_id'], $mesinBaru);
            if ($tarifJam === null) {
                $hasil['peringatan'][] = 'Gaji ' . $o['nama'] . ' belum diatur; ganti waktu perjalanannya Rp0.';
                $tarifJam = 0;
            }
            $waktu = $tarifJam / 60 * $menit;
            $hasil['waktu_list'][] = [
                'user_id' => $o['user_id'],
                'nama' => $o['nama'],
                'peran' => $o['peran'],
                'naik' => $o['kendaraan'] && (! $perOrang || in_array((string) $o['user_id'], $pembawaId ?? [], true)) ? $i['label'] : 'bersama · ' . $i['label'],
                'menit_per_km' => $i['menit_per_km'],
                'menit' => round($menit),
                'tarif_jam' => round($tarifJam),
                'waktu' => round($waktu),
            ];
            $hasil['total_waktu'] += $waktu;
        }

        $hasil['total_kendaraan'] = round($hasil['total_kendaraan']);
        $hasil['total_waktu'] = round($hasil['total_waktu']);
        $hasil['total'] = $hasil['total_kendaraan'] + $hasil['total_waktu'];
        $hasil['jumlah_kendaraan'] = count($hasil['kendaraan_list']);

        return $hasil;
    }

    /** Orang pada laporan lama: pelapor (kendaraan laporan) + teknisi/helper yang di-tag (bersama). */
    private static function daftarLama(LaporanKerja $laporan): Collection
    {
        $laporan->loadMissing('teknisi', 'kendaraan');
        $hasil = collect([[
            'user_id' => (string) $laporan->user_id, 'nama' => self::namaUser($laporan->user_id), 'peran' => 'pelapor',
            'kendaraan' => $laporan->kendaraan, 'dikoreksi' => false, 'koreksi' => null,
        ]]);
        foreach ($laporan->teknisi as $t) {
            $hasil->push([
                'user_id' => (string) $t->teknisi_id, 'nama' => self::namaUser($t->teknisi_id), 'peran' => $t->helper ? 'helper' : 'teknisi',
                'kendaraan' => null, 'dikoreksi' => false, 'koreksi' => null,
            ]);
        }

        return $hasil;
    }

    /** Tarif gaji per jam seseorang (null = komponen gaji belum diatur). */
    public static function tarifPerJam($userId, bool $mesinBaru): ?float
    {
        static $cache = [];
        $kunci = $userId . '|' . (int) $mesinBaru;
        if (array_key_exists($kunci, $cache)) {
            return $cache[$kunci];
        }
        try {
            $role = \App\Models\User::find($userId)?->role ?? (\App\Models\UserApi::getUserById($userId)['role'] ?? null);
        } catch (\Throwable $e) {
            $role = null;
        }
        if ($mesinBaru) {
            return $cache[$kunci] = (new KalkulatorTagihan())->tarifKerjaPerJam((int) $userId, $role);
        }
        $gaji = \App\Models\GajiDetailDefault::where('teknisi_id', $userId)->where('aktif', 1)->get();
        if ($gaji->isEmpty() && $role) {
            $gaji = \App\Models\GajiDetailDefault::where('role', $role)->where('aktif', 1)->get();
        }
        if ($gaji->isEmpty()) {
            return $cache[$kunci] = null;
        }
        // sama dengan rumusGaji() di LaporanKerjaAdminController
        $total = $gaji->where('jenis', 'tambah')->sum('jumlah') - $gaji->where('jenis', 'potong')->sum('jumlah');

        return $cache[$kunci] = $total / 26 / 8;
    }

    /** Simpan koreksi kendaraan dari admin saat Accept (dicatat siapa & sebelumnya apa). */
    public static function terapkanKoreksi(LaporanKerja $laporan, array $koreksi, ?string $oleh): void
    {
        if (! self::tersedia() || ! $laporan->kendaraan_per_orang || ! $koreksi) {
            return;
        }
        foreach (LaporanKendaraan::where('laporan_id', $laporan->id)->get() as $b) {
            if (! array_key_exists($b->user_id, $koreksi)) {
                continue;
            }
            $baru = $koreksi[$b->user_id] ? (int) $koreksi[$b->user_id] : null;
            if ($baru === $b->kendaraan_id) {
                continue;
            }
            $b->update([
                'koreksi' => ['sebelum' => $b->kendaraan_id, 'oleh' => $oleh, 'pada' => now()->toDateTimeString()],
                'kendaraan_id' => $baru,
            ]);
            if ($b->peran === 'pelapor') {
                $laporan->update(['kendaraan_id' => $baru]);
            }
        }
    }

    /** Ambil & bersihkan input koreksi dari request: [user_id => id|''] */
    public static function koreksiDariRequest(Request $request): array
    {
        $hasil = [];
        foreach ((array) $request->input('koreksi_kendaraan', []) as $uid => $id) {
            $hasil[(string) $uid] = is_numeric($id) && (int) $id > 0 ? (int) $id : '';
        }

        return $hasil;
    }
}
