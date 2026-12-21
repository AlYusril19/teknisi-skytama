<?php

namespace App\Services;

use App\Models\LaporanKehadiran;
use App\Models\LaporanKendaraan;
use App\Models\LaporanKerja;
use App\Models\Teknisi;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Satu laporan untuk satu pekerjaan, jam dicatat per orang.
 *
 * - Orang tanpa baris di laporan_kehadiran = ikut jam laporan (laporan lama tidak berubah).
 * - Pembuat laporan (PIC) cukup men-tag rekan; yang jamnya berbeda dicentang "Beda jam".
 * - Tim susulan / pengganti "Gabung" ke laporan dan mengisi jamnya sendiri.
 * - Jam laporan = mulai paling awal s/d selesai paling akhir dari semua orang.
 * - Barang: tiap baris JSON boleh membawa user_id (dikeluarkan oleh); tanpa user_id = pembuat laporan.
 */
class KehadiranLaporan
{
    /** Status laporan yang masih boleh digabungi tim lain. */
    public const STATUS_TERBUKA = ['draft', 'pending', 'reject'];

    /** Batas hari ke belakang laporan yang tampil di daftar "Gabung laporan". */
    public const HARI_GABUNG = 3;

    public static function tersedia(): bool
    {
        static $ada = null;
        if ($ada === null) {
            try {
                $ada = Schema::hasTable('laporan_kehadiran');
            } catch (\Throwable $e) {
                $ada = false;
            }
        }

        return $ada;
    }

    /** Jendela waktu laporan (mulai, selesai). */
    public static function jendela(LaporanKerja $laporan): array
    {
        return [$laporan->waktuMulai(), $laporan->waktuSelesai()];
    }

    /** Baris kehadiran per user_id (kosong bila tabel belum ada / laporan belum disimpan). */
    public static function baris(LaporanKerja $laporan): Collection
    {
        if (! $laporan->id || ! self::tersedia()) {
            return collect();
        }
        try {
            $data = $laporan->loadMissing('kehadiran')->kehadiran; // relasi di-cache; panggil unsetRelation('kehadiran') setelah mengubah data
        } catch (\Throwable $e) {
            return collect();
        }

        return $data->keyBy(fn ($b) => (string) $b->user_id);
    }

    /**
     * Semua orang di laporan beserta jam masing-masing.
     *
     * @return Collection<int, array{user_id: string, peran: string, mulai: Carbon, selesai: Carbon, alasan: ?string, khusus: bool, sumber: ?string}>
     */
    public static function peserta(LaporanKerja $laporan): Collection
    {
        $laporan->loadMissing('teknisi');
        [$mulai, $selesai] = self::jendela($laporan);
        $baris = self::baris($laporan);

        $orang = collect([['user_id' => (string) $laporan->user_id, 'peran' => 'pelapor']]);
        foreach ($laporan->teknisi as $t) {
            if ((string) $t->teknisi_id === (string) $laporan->user_id || $orang->contains('user_id', (string) $t->teknisi_id)) {
                continue;
            }
            $orang->push(['user_id' => (string) $t->teknisi_id, 'peran' => $t->helper ? 'helper' : 'teknisi']);
        }

        return $orang->map(function ($o) use ($baris, $mulai, $selesai) {
            $b = $baris->get($o['user_id']);
            $valid = $b && $b->selesai && $b->mulai && $b->selesai->gt($b->mulai);

            return $o + [
                'mulai' => $valid ? $b->mulai->copy() : $mulai->copy(),
                'selesai' => $valid ? $b->selesai->copy() : $selesai->copy(),
                'alasan' => $b->alasan_keluar ?? null,
                'khusus' => (bool) $valid,
                'sumber' => $b->sumber ?? null,
            ];
        })->values();
    }

    /** Jam seseorang di laporan: [mulai, selesai]. Bukan peserta / tanpa baris = jam laporan. */
    public static function jamUntuk(LaporanKerja $laporan, $userId): array
    {
        $b = self::baris($laporan)->get((string) $userId);
        if ($b && $b->mulai && $b->selesai && $b->selesai->gt($b->mulai)) {
            return [$b->mulai->copy(), $b->selesai->copy()];
        }

        return self::jendela($laporan);
    }

    /** Apakah ada orang dengan jam berbeda dari jam laporan. */
    public static function adaJamKhusus(LaporanKerja $laporan): bool
    {
        return self::baris($laporan)->isNotEmpty();
    }

    /**
     * Ubah jam "HH:MM" menjadi tanggal+jam di sekitar jendela laporan.
     * Dengan $setelah: jam pertama sesudah $setelah (maks. 24 jam), untuk jam pulang.
     */
    public static function petakan(?string $jam, Carbon $mulai, Carbon $selesai, ?Carbon $setelah = null): ?Carbon
    {
        $jam = trim((string) $jam);
        if (! preg_match('/^(\d{1,2}):(\d{2})(?::(\d{2}))?$/', $jam, $m) || (int) $m[1] > 23 || (int) $m[2] > 59) {
            return null;
        }
        $pada = fn (Carbon $tgl) => $tgl->copy()->startOfDay()->setTime((int) $m[1], (int) $m[2], (int) ($m[3] ?? 0));

        if ($setelah) {
            $c = $pada($setelah);
            if ($c->lte($setelah)) {
                $c->addDay();
            }

            return $c;
        }

        $terbaik = null;
        $jarak = null;
        for ($d = $mulai->copy()->startOfDay()->subDay(); $d->lte($selesai->copy()->startOfDay()->addDay()); $d->addDay()) {
            $c = $pada($d);
            if ($c->gte($mulai) && $c->lte($selesai)) {
                return $c; // kandidat paling awal di dalam jendela
            }
            $j = $c->lt($mulai) ? $mulai->getTimestamp() - $c->getTimestamp() : $c->getTimestamp() - $selesai->getTimestamp();
            if ($jarak === null || $j < $jarak) {
                $jarak = $j;
                $terbaik = $c;
            }
        }

        return $terbaik;
    }

    /**
     * Simpan "Beda jam" dari form laporan (pembuat/rekan). Input: jam_orang[uid][beda|datang|pulang|alasan].
     * Form adalah sumber kebenaran: orang yang tidak dicentang kembali ikut jam laporan.
     *
     * @return string[] peringatan untuk ditampilkan ke teknisi
     */
    public static function simpanDariForm(LaporanKerja $laporan, Request $request, string $olehId): array
    {
        if (! self::tersedia()) {
            return [];
        }
        $peringatan = [];
        $input = (array) $request->input('jam_orang', []);
        $laporan->unsetRelation('teknisi');
        $laporan->unsetRelation('kehadiran');
        $peserta = self::peserta($laporan);
        [$mulaiLap, $selesaiLap] = self::jendela($laporan);

        $baru = [];
        foreach ($peserta as $p) {
            $isi = $input[$p['user_id']] ?? null;
            if (! is_array($isi) || empty($isi['beda'])) {
                continue;
            }
            $datang = self::petakan($isi['datang'] ?? null, $mulaiLap, $selesaiLap);
            $pulang = $datang ? self::petakan($isi['pulang'] ?? null, $mulaiLap, $selesaiLap, $datang) : null;
            if (! $datang || ! $pulang) {
                $peringatan[] = 'Jam datang/pulang ' . self::nama($p['user_id']) . ' tidak lengkap, dianggap ikut jam laporan.';
                continue;
            }
            $baru[$p['user_id']] = [
                'mulai' => $datang,
                'selesai' => $pulang,
                'alasan_keluar' => self::teks($isi['alasan'] ?? null),
                'sumber' => 'form',
            ];
        }

        DB::transaction(function () use ($laporan, $peserta, $baru, $mulaiLap, $selesaiLap, $olehId) {
            LaporanKehadiran::where('laporan_id', $laporan->id)->delete();
            if (! $baru) {
                return;
            }
            $awal = collect($baru)->min('mulai');
            $akhir = collect($baru)->max('selesai');
            $melebar = $awal->lt($mulaiLap) || $akhir->gt($selesaiLap);
            foreach ($peserta as $p) {
                $data = $baru[$p['user_id']] ?? null;
                if (! $data && $melebar) {
                    // jam laporan akan melebar: orang lain dikunci di jam yang diisi PIC
                    $data = ['mulai' => $mulaiLap, 'selesai' => $selesaiLap, 'alasan_keluar' => null, 'sumber' => 'otomatis'];
                }
                if ($data) {
                    LaporanKehadiran::create($data + ['laporan_id' => $laporan->id, 'user_id' => $p['user_id'], 'diinput_oleh' => $olehId]);
                }
            }
            self::terapkanRentang($laporan);
        });

        return $peringatan;
    }

    /**
     * Tim susulan/pengganti bergabung ke laporan yang sudah ada.
     *
     * @param array<int, array{id: string, helper: bool}> $rekan anggota tim yang ikut bersama penggabung
     */
    public static function gabung(LaporanKerja $laporan, string $olehId, bool $olehHelper, array $rekan, Carbon $mulai, Carbon $selesai, ?string $alasanSerahTerima, ?string $kendaraanId = null): void
    {
        DB::transaction(function () use ($laporan, $olehId, $olehHelper, $rekan, $mulai, $selesai, $alasanSerahTerima, $kendaraanId) {
            $laporan = LaporanKerja::whereKey($laporan->id)->lockForUpdate()->firstOrFail();
            $peserta = self::peserta($laporan);

            // 1) orang yang sudah ada dikunci di jamnya sekarang, agar tidak ikut melebar
            foreach ($peserta as $p) {
                if (! $p['khusus']) {
                    LaporanKehadiran::updateOrCreate(
                        ['laporan_id' => $laporan->id, 'user_id' => $p['user_id']],
                        ['mulai' => $p['mulai'], 'selesai' => $p['selesai'], 'sumber' => 'otomatis', 'diinput_oleh' => $olehId]
                    );
                }
            }

            // 2) serah terima: catat alasan pada yang pulang sekitar jam datang tim baru
            //    (paling lambat 1 jam sebelum tim baru datang) dan sebelum tim baru selesai
            $alasan = self::teks($alasanSerahTerima);
            if ($alasan) {
                LaporanKehadiran::where('laporan_id', $laporan->id)
                    ->where('selesai', '>=', $mulai->copy()->subHour())
                    ->where('selesai', '<', $selesai)
                    ->where(fn ($q) => $q->whereNull('alasan_keluar')->orWhere('alasan_keluar', ''))
                    ->update(['alasan_keluar' => $alasan]);
            }

            // 3) tim yang bergabung: tag + jam sendiri
            $anggota = array_merge([['id' => $olehId, 'helper' => $olehHelper]], $rekan);
            $sudah = $peserta->pluck('user_id')->all();
            foreach ($anggota as $a) {
                $uid = (string) $a['id'];
                if ($uid === '' || $uid === (string) $laporan->user_id) {
                    continue; // pembuat laporan sudah tercatat di jam laporan / barisnya sendiri
                }
                if (! in_array($uid, $sudah, true)) {
                    Teknisi::create(['laporan_id' => $laporan->id, 'teknisi_id' => $uid, 'helper' => (bool) $a['helper']]);
                    $sudah[] = $uid;
                }
                LaporanKehadiran::updateOrCreate(
                    ['laporan_id' => $laporan->id, 'user_id' => $uid],
                    ['mulai' => $mulai, 'selesai' => $selesai, 'sumber' => 'gabung', 'diinput_oleh' => $olehId, 'alasan_keluar' => null]
                );
                // kendaraan per orang (laporan mitra baru): penggabung membawa kendaraan sendiri, rekannya bersama
                if ($laporan->kendaraan_per_orang && KendaraanLaporan::tersedia()) {
                    $kid = $uid === $olehId && $kendaraanId ? (int) $kendaraanId : null;
                    // kendaraan yang sudah dibawa orang lain di laporan ini = Bersama (tidak dihitung 2x)
                    if ($kid && LaporanKendaraan::where('laporan_id', $laporan->id)->where('user_id', '!=', $uid)->where('kendaraan_id', $kid)->exists()) {
                        $kid = null;
                    }
                    LaporanKendaraan::updateOrCreate(
                        ['laporan_id' => $laporan->id, 'user_id' => $uid],
                        ['peran' => $a['helper'] ? 'helper' : 'teknisi', 'kendaraan_id' => $kid]
                    );
                }
            }

            $laporan->unsetRelation('teknisi');
            self::terapkanRentang($laporan);
        });
    }

    /** Jam laporan = mulai paling awal s/d selesai paling akhir dari semua orang. */
    public static function terapkanRentang(LaporanKerja $laporan): void
    {
        $laporan->unsetRelation('teknisi');
        $laporan->unsetRelation('kehadiran');
        $peserta = self::peserta($laporan);
        if (! $peserta->contains('khusus', true)) {
            return;
        }
        $awal = $peserta->min('mulai');
        $akhir = $peserta->max('selesai');
        $laporan->update([
            'tanggal_kegiatan' => $awal->toDateString(),
            'jam_mulai' => $awal->format('H:i:s'),
            'jam_selesai' => $akhir->format('H:i:s'),
            'tanggal_selesai' => $akhir->toDateString(),
        ]);
    }

    /** Laporan yang bisa digabungi oleh user (bukan miliknya, masih terbuka, beberapa hari terakhir). */
    public static function laporanTerbuka(string $userId): Collection
    {
        return LaporanKerja::with('teknisi')
            ->whereIn('status', self::STATUS_TERBUKA)
            ->where('user_id', '!=', $userId)
            ->whereDate('tanggal_kegiatan', '>=', now()->subDays(self::HARI_GABUNG)->toDateString())
            ->orderByDesc('tanggal_kegiatan')->orderByDesc('jam_mulai')
            ->limit(50)->get();
    }

    // ===================== barang per orang =====================

    /** Barang JSON dengan pemilik terisi (default pembuat laporan). */
    public static function barangDenganPemilik($json, $pembuatId): array
    {
        $daftar = is_array($json) ? $json : (json_decode((string) $json, true) ?: []);

        return array_values(array_map(fn ($b) => [
            'id' => $b['id'],
            'jumlah' => $b['jumlah'],
            'user_id' => (string) ($b['user_id'] ?? $pembuatId),
            'kondisi' => $b['kondisi'] ?? null, // null = normal (data lama)
        ], array_filter($daftar, fn ($b) => is_array($b) && isset($b['id']))));
    }

    /**
     * Payload untuk API Gudang: id & jumlah (persis seperti format lama). `kondisi` (Gudang v1.8) hanya
     * ikut bila baris memang punya kondisi selain normal, jadi laporan lama terkirim sama persis.
     */
    public static function barangUntukGudang($json): array
    {
        $daftar = is_array($json) ? $json : (json_decode((string) $json, true) ?: []);

        return array_values(array_map(function ($b) {
            $baris = ['id' => $b['id'], 'jumlah' => $b['jumlah']];
            if (! empty($b['kondisi']) && $b['kondisi'] !== 'normal') {
                $baris['kondisi'] = $b['kondisi'];
            }

            return $baris;
        }, array_filter($daftar, fn ($b) => is_array($b) && isset($b['id']))));
    }

    /**
     * Kondisi yang boleh dipilih di form (Gudang v1.8): barang keluar & barang kembali.
     * Urutan = urutan pilihan; pilihan pertama = bawaan. Keputusan owner 13 Des 2026: barang kembali biasa masuk
     * Gudang sebagai **second** (bawaan), barang rusak dicatat terpisah, "baru" hanya untuk barang yang belum terpakai.
     * Barang keluar second dipilih dari daftar `GET /api/get-barang-second` (bukan select kondisi).
     */
    public const KONDISI_KELUAR = ['normal' => 'Normal (baru)', 'second' => 'Second'];
    public const KONDISI_KEMBALI = ['second' => 'Second (bekas pakai)', 'rusak' => 'Rusak', 'normal' => 'Baru (belum terpakai)'];

    /**
     * Barang dengan stok second dari Gudang (`GET /api/get-barang-second`, Gudang v1.8), untuk pilihan barang keluar.
     * Hanya dipanggil bila saklar api.kondisi_barang aktif. Disimpan 60 detik (satu kunci untuk semua user) karena
     * Gudang membatasi 60 request/menit per IP server. Gagal/429/Gudang lama = [] (form tetap jalan, tanpa barang second).
     */
    public static function barangSecond(): array
    {
        if (! config('api.kondisi_barang')) {
            return [];
        }
        try {
            $data = \Illuminate\Support\Facades\Cache::get('gudang:barang-second');
            if (is_array($data)) {
                return $data;
            }
            $res = \ApiResponse::get('/api/get-barang-second');
            $data = $res->successful() ? $res->json() : null;
            if (! is_array($data)) {
                \Illuminate\Support\Facades\Log::info('get-barang-second gagal: HTTP ' . $res->status());

                return [];
            }
            $data = array_values(array_filter($data, fn ($b) => is_array($b) && isset($b['id'], $b['nama_barang'])));
            \Illuminate\Support\Facades\Cache::put('gudang:barang-second', $data, 60);

            return $data;
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::info('get-barang-second gagal: ' . $e->getMessage());

            return [];
        }
    }

    /**
     * Bentuk barang dari input form: barang_ids[], jumlah[], opsional barang_oleh[] (sejajar).
     * barang_oleh kosong/tidak sejajar = pembuat laporan (tidak ditulis, sama seperti format lama).
     */
    public static function barangDariForm(?array $ids, ?array $jumlah, ?array $oleh, $pembuatId, ?array $kondisi = null, array $kondisiBoleh = []): ?array
    {
        if (! $ids) {
            return null;
        }
        $oleh = is_array($oleh) && count($oleh) === count($ids) ? array_values($oleh) : [];
        // kondisi[] (opsional, saklar api.kondisi_barang): normal/tidak dikenal tidak ditulis = format lama
        $kondisi = is_array($kondisi) && count($kondisi) === count($ids) ? array_values($kondisi) : [];
        $jumlah = array_values((array) $jumlah);
        $hasil = [];
        foreach (array_values($ids) as $i => $id) {
            $baris = ['id' => $id, 'jumlah' => $jumlah[$i] ?? 1];
            $pemilik = trim((string) ($oleh[$i] ?? ''));
            if ($pemilik !== '' && $pemilik !== (string) $pembuatId) {
                $baris['user_id'] = $pemilik;
            }
            $k = strtolower(trim((string) ($kondisi[$i] ?? '')));
            if ($k !== '' && $k !== 'normal' && array_key_exists($k, $kondisiBoleh)) {
                $baris['kondisi'] = $k;
            }
            $hasil[] = $baris;
        }

        return $hasil;
    }

    /**
     * Cek stok Gudang sebelum Accept. Stok di Gudang global per barang, jadi jumlah semua baris
     * (semua orang) dijumlahkan per barang. Mengembalikan pesan kesalahan atau null (cukup / tidak bisa dicek).
     */
    public static function cekStok($barangJson, $pembuatId, ?array $masterBarang): ?string
    {
        if (! $masterBarang) {
            return null;
        }
        $butuh = [];
        $oleh = [];
        foreach (self::barangDenganPemilik($barangJson, $pembuatId) as $b) {
            if (($b['kondisi'] ?? null) === 'second') {
                continue; // stok second dicek Gudang sendiri saat dicatat (master ini hanya punya stok normal)
            }
            $butuh[$b['id']] = ($butuh[$b['id']] ?? 0) + (int) $b['jumlah'];
            $oleh[$b['id']][$b['user_id']] = true;
        }
        $kurang = [];
        $master = collect($masterBarang)->keyBy('id');
        foreach ($butuh as $id => $jumlah) {
            $m = $master->get($id);
            if (! $m || ! isset($m['stok'])) {
                continue;
            }
            if ((int) $m['stok'] < $jumlah) {
                $nama = implode(', ', array_map([self::class, 'nama'], array_keys($oleh[$id])));
                $kurang[] = ($m['nama_barang'] ?? ('Barang #' . $id)) . ' (diminta ' . $jumlah . ', stok Gudang ' . (int) $m['stok'] . '; dikeluarkan oleh ' . $nama . ')';
            }
        }

        return $kurang ? 'Stok Gudang tidak cukup: ' . implode('; ', $kurang) . '. Cek laporan lain yang mencatat barang yang sama, atau minta Gudang memperbarui stok.' : null;
    }

    /** Pesan kesalahan dari respons API Gudang (message / errors), untuk ditampilkan ke admin. */
    public static function pesanGudang($response): string
    {
        try {
            $data = $response->json();
            if (is_array($data)) {
                if (! empty($data['errors']) && is_array($data['errors'])) {
                    return collect($data['errors'])->flatten()->implode(' ');
                }
                if (! empty($data['message'])) {
                    return (string) $data['message'];
                }
            }
        } catch (\Throwable $e) {
            Log::info('Respons Gudang tidak terbaca: ' . $e->getMessage());
        }

        return 'HTTP ' . $response->status();
    }

    // ===================== tampilan =====================

    /** Garis waktu tim untuk halaman approval. */
    public static function garisWaktu(LaporanKerja $laporan): array
    {
        try {
            $peserta = self::peserta($laporan);
        } catch (\Throwable $e) {
            return [];
        }
        if (! $peserta->contains('khusus', true)) {
            return [];
        }
        $awal = $peserta->min('mulai');
        $total = max(1, $peserta->max('selesai')->getTimestamp() - $awal->getTimestamp());

        return $peserta->sortBy(fn ($p) => $p['mulai']->getTimestamp())->values()->map(fn ($p) => [
            'nama' => self::nama($p['user_id']),
            'peran' => $p['peran'],
            'mulai' => $p['mulai'],
            'selesai' => $p['selesai'],
            'jam' => round(($p['selesai']->getTimestamp() - $p['mulai']->getTimestamp()) / 3600, 1),
            'alasan' => $p['alasan'],
            'sumber' => $p['sumber'],
            'kiri' => round(($p['mulai']->getTimestamp() - $awal->getTimestamp()) / $total * 100, 1),
            'lebar' => max(2, round(($p['selesai']->getTimestamp() - $p['mulai']->getTimestamp()) / $total * 100, 1)),
        ])->all();
    }

    public static function nama($id): string
    {
        static $cache = [];
        $id = (string) $id;
        if (! isset($cache[$id])) {
            try {
                $cache[$id] = \App\Models\User::find($id)?->name ?? (\App\Models\UserApi::getUserById($id)['name'] ?? ('User #' . $id));
            } catch (\Throwable $e) {
                $cache[$id] = 'User #' . $id;
            }
        }

        return $cache[$id];
    }

    private static function teks($s): ?string
    {
        $s = trim((string) $s);

        return $s === '' ? null : mb_substr($s, 0, 250);
    }
}
