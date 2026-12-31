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
 *   Rekan yang dicentang mengisi jam & waktu tundanya SENDIRI (simpanSendiri); selama belum, barisnya bersumber
 *   'menunggu' (jam sementara = jam laporan) dan laporan belum bisa dikirim (Post).
 *   Rekan yang di-tag juga boleh mengisi tanpa dicentang. Jam laporan (milik PIC) tidak ikut berubah.
 * - Tim susulan / pengganti "Gabung" ke laporan dan mengisi jamnya sendiri.
 * - Jam laporan = jam PIC; melebar hanya bila ada tim yang Gabung (mulai paling awal s/d selesai paling akhir).
 * - Barang: tiap baris JSON boleh membawa user_id (dikeluarkan oleh); tanpa user_id = pembuat laporan.
 */
class KehadiranLaporan
{
    /** Status laporan yang masih boleh digabungi tim lain. */
    public const STATUS_TERBUKA = ['draft', 'pending', 'reject'];

    /** Sumber jam yang tidak mengubah jam laporan (milik PIC). */
    public const TIDAK_MELEBARKAN = ['sendiri', 'menunggu'];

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

    /** Rekan mengisi jamnya sendiri (true sejak tabel laporan_jeda ada; sebelum migrate: PIC yang mengisi seperti dulu). */
    public static function konfirmasiAktif(): bool
    {
        return self::tersedia() && JedaLaporan::tersedia();
    }

    /** user_id rekan yang dicentang "Beda jam" tetapi belum mengisi jamnya. */
    public static function menunggu(LaporanKerja $laporan): array
    {
        return self::baris($laporan)->where('sumber', 'menunggu')->pluck('user_id')->map(fn ($id) => (string) $id)->values()->all();
    }

    /**
     * Rekan yang masih harus mengisi jam bila form ini disimpan (untuk menahan Post).
     * $laporan null = laporan baru.
     */
    public static function akanMenunggu(Request $request, ?LaporanKerja $laporan, string $pelaporId): array
    {
        if (! self::konfirmasiAktif()) {
            return [];
        }
        $baris = $laporan ? self::baris($laporan) : collect();
        $tag = array_map('strval', array_merge((array) $request->input('teknisi_ids', []), (array) $request->input('helper_ids', [])));
        $hasil = [];
        foreach (array_unique($tag) as $uid) {
            if ($uid === '' || $uid === $pelaporId) {
                continue;
            }
            $sumber = $baris->get($uid)->sumber ?? null;
            // form lama tanpa jam_orang: keadaan tersimpan dibiarkan
            $dicentang = $request->has('jam_orang') ? ! empty($request->input('jam_orang')[$uid]['beda']) : $sumber !== null;
            if ($dicentang && ($sumber === null || $sumber === 'menunggu')) {
                $hasil[] = $uid;
            }
        }

        return $hasil;
    }

    /**
     * Rekan mengisi jam dan waktu tundanya sendiri. Jam laporan milik PIC tidak berubah; hanya jam tim yang
     * masuk lewat Gabung yang tetap ikut menentukan jam laporan.
     *
     * @param array $jeda baris dari JedaLaporan::bacaForm
     */
    public static function simpanSendiri(LaporanKerja $laporan, string $userId, Carbon $mulai, Carbon $selesai, ?string $alasan, array $jeda): void
    {
        DB::transaction(function () use ($laporan, $userId, $mulai, $selesai, $alasan, $jeda) {
            $laporan = LaporanKerja::whereKey($laporan->id)->lockForUpdate()->firstOrFail();
            [$awal, $akhir] = self::jendela($laporan);
            $gabung = (self::baris($laporan)->get($userId)->sumber ?? null) === 'gabung';
            if ($gabung && ($mulai->lt($awal) || $selesai->gt($akhir))) {
                // jam laporan akan melebar: orang lain dikunci di jamnya sekarang
                foreach (self::peserta($laporan) as $p) {
                    if (! $p['khusus'] && $p['user_id'] !== $userId) {
                        LaporanKehadiran::create(['laporan_id' => $laporan->id, 'user_id' => $p['user_id'], 'mulai' => $p['mulai'],
                            'selesai' => $p['selesai'], 'sumber' => 'otomatis', 'diinput_oleh' => $userId]);
                    }
                }
            }
            LaporanKehadiran::updateOrCreate(
                ['laporan_id' => $laporan->id, 'user_id' => $userId],
                ['mulai' => $mulai, 'selesai' => $selesai, 'sumber' => $gabung ? 'gabung' : 'sendiri', 'diinput_oleh' => $userId, 'alasan_keluar' => self::teks($alasan)]
            );
            JedaLaporan::simpan($laporan, $userId, $jeda, $userId);
            if ($gabung) {
                self::terapkanRentang($laporan);
            }
        });
    }

    /** Rekan memilih "sama dengan PIC": jam dan tundanya sendiri dibuang, kembali mengikuti jam & tunda PIC. */
    public static function ikutPic(LaporanKerja $laporan, string $userId): void
    {
        DB::transaction(function () use ($laporan, $userId) {
            $laporan = LaporanKerja::whereKey($laporan->id)->lockForUpdate()->firstOrFail();
            $pic = self::baris($laporan)->get((string) $laporan->user_id);
            JedaLaporan::simpan($laporan, $userId, [], $userId);
            if ($pic) { // jam laporan lebih lebar dari jam PIC (ada tim gabung): salin jam PIC
                LaporanKehadiran::updateOrCreate(
                    ['laporan_id' => $laporan->id, 'user_id' => $userId],
                    ['mulai' => $pic->mulai, 'selesai' => $pic->selesai, 'sumber' => 'otomatis', 'diinput_oleh' => $userId, 'alasan_keluar' => null]
                );
            } else {
                LaporanKehadiran::where('laporan_id', $laporan->id)->where('user_id', $userId)->delete();
            }
            self::terapkanRentang($laporan);
        });
    }

    /**
     * Simpan "Beda jam" dari form laporan (pembuat/rekan). Input: jam_orang[uid][beda|datang|pulang|alasan].
     * Form adalah sumber kebenaran untuk SIAPA yang beda jam: yang tidak dicentang kembali ikut jam laporan.
     * datang/pulang hanya dipakai untuk pembuat laporan; jam rekan diisi rekan itu sendiri (yang sudah mengisi tetap dipakai).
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
        $konfirmasi = self::konfirmasiAktif();
        $lama = self::baris($laporan);

        $baru = [];
        foreach ($peserta as $p) {
            $isi = $input[$p['user_id']] ?? null;
            // rekan mengisi jamnya sementara form PIC terbuka (form belum tahu): isiannya jangan hilang
            $baruDiisi = $konfirmasi && in_array($lama->get($p['user_id'])->sumber ?? null, JedaLaporan::SUMBER_SENDIRI, true) && empty($isi['tahu']);
            if (! $baruDiisi && (! is_array($isi) || empty($isi['beda']))) {
                continue;
            }
            if ($konfirmasi && $p['user_id'] !== (string) $laporan->user_id) {
                $b = $lama->get($p['user_id']);
                $baru[$p['user_id']] = $b && $b->sumber !== 'menunggu'
                    ? $b->only(['mulai', 'selesai', 'alasan_keluar', 'sumber', 'diinput_oleh'])
                    : ['mulai' => $mulaiLap, 'selesai' => $selesaiLap, 'alasan_keluar' => null, 'sumber' => 'menunggu'];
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
            if (JedaLaporan::tersedia()) { // tunda milik orang yang tidak lagi beda jam / tidak di-tag
                \App\Models\LaporanJeda::where('laporan_id', $laporan->id)->whereNotNull('user_id')->whereNotIn('user_id', array_map('strval', array_keys($baru)))->delete();
                $laporan->unsetRelation('jeda');
            }
            if (! $baru) {
                return;
            }
            // jam yang diisi rekan sendiri tidak mengubah jam laporan
            $penentu = collect($baru)->whereNotIn('sumber', self::TIDAK_MELEBARKAN);
            $melebar = $penentu->isNotEmpty() && ($penentu->min('mulai')->lt($mulaiLap) || $penentu->max('selesai')->gt($selesaiLap));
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
    public static function gabung(LaporanKerja $laporan, string $olehId, bool $olehHelper, array $rekan, Carbon $mulai, Carbon $selesai, ?string $alasanSerahTerima, ?string $kendaraanId = null, array $jeda = []): void
    {
        DB::transaction(function () use ($laporan, $olehId, $olehHelper, $rekan, $mulai, $selesai, $alasanSerahTerima, $kendaraanId, $jeda) {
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
                JedaLaporan::simpan($laporan, $uid, $jeda, $olehId); // tunda tim yang bergabung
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
        KantorLaporan::catat($laporan->fresh());
    }

    /** Jam laporan = mulai paling awal s/d selesai paling akhir dari PIC dan tim gabung (bukan jam yang diisi rekan sendiri). */
    public static function terapkanRentang(LaporanKerja $laporan): void
    {
        $laporan->unsetRelation('teknisi');
        $laporan->unsetRelation('kehadiran');
        $peserta = self::peserta($laporan)->whereNotIn('sumber', self::TIDAK_MELEBARKAN);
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

    /**
     * Baris barang milik satu orang (penggabung / rekan yang mengisi sendiri). Saklar api.kondisi_barang (Gudang v1.8): id "second:ID" (barang keluar dari daftar
     * barang second) atau $kondisi[] sejajar (barang kembali) → `kondisi`; normal tidak ditulis (format lama).
     * Saklar mati = kondisi diabaikan, hasil persis seperti dulu.
     */
    public static function barangOrang($ids, $jumlah, string $userId, ?array $kondisi = null, array $kondisiBoleh = []): array
    {
        $hasil = [];
        $aktif = (bool) config('api.kondisi_barang');
        $jumlah = array_values((array) $jumlah);
        $kondisi = array_values((array) $kondisi);
        foreach (array_values((array) $ids) as $i => $id) {
            if ($id === null || $id === '') {
                continue;
            }
            $k = strtolower(trim((string) ($kondisi[$i] ?? '')));
            if (str_starts_with((string) $id, 'second:')) {
                $id = substr((string) $id, 7);
                $k = 'second';
            }
            $baris = ['id' => $id, 'jumlah' => (int) ($jumlah[$i] ?? 1) ?: 1, 'user_id' => $userId];
            if ($aktif && $k !== '' && $k !== 'normal' && array_key_exists($k, $kondisiBoleh)) {
                $baris['kondisi'] = $k;
            }
            $hasil[] = $baris;
        }

        return $hasil;
    }

    /** Baris barang milik orang selain $userId (baris tanpa user_id = milik pembuat laporan). */
    public static function barangSelain($json, string $userId, $pembuatId): array
    {
        $daftar = is_array($json) ? $json : (json_decode((string) $json, true) ?: []);

        return array_values(array_filter($daftar, fn ($b) => is_array($b) && isset($b['id']) && (string) ($b['user_id'] ?? $pembuatId) !== $userId));
    }

    /** Sidik barang milik rekan: form PIC memakainya untuk tahu apakah rekan mengubah barangnya sementara form terbuka. */
    public static function versiBarangRekan(LaporanKerja $laporan): string
    {
        $pic = (string) $laporan->user_id;

        return md5(json_encode([self::barangSelain($laporan->barang, $pic, $pic), self::barangSelain($laporan->barang_kembali, $pic, $pic)]));
    }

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

    /**
     * Jam per orang beserta jam bersihnya (sudah dikurangi tunda). Bawaan: kosong bila hanya ada satu orang tanpa
     * tunda (tidak ada yang perlu dirinci); $selalu = tetap diisi, untuk rekap. $lembur = ikut menghitung jam lembur (membaca jadwal tiap orang).
     */
    public static function garisWaktu(LaporanKerja $laporan, bool $selalu = false, bool $lembur = true): array
    {
        try {
            $peserta = self::peserta($laporan);
        } catch (\Throwable $e) {
            return [];
        }
        if (! $selalu && $peserta->count() < 2 && ! $peserta->contains('khusus', true) && JedaLaporan::milik($laporan, $laporan->user_id)->isEmpty()) {
            return [];
        }
        $awal = $peserta->min('mulai');
        $total = max(1, $peserta->max('selesai')->getTimestamp() - $awal->getTimestamp());

        return $peserta->sortBy(fn ($p) => $p['mulai']->getTimestamp())->values()->map(fn ($p) => [
            'id' => $p['user_id'],
            'nama' => self::nama($p['user_id']),
            'peran' => $p['peran'],
            'mulai' => $p['mulai'],
            'selesai' => $p['selesai'],
            'bersih_detik' => $bersih = $p['selesai']->getTimestamp() - $p['mulai']->getTimestamp() - ($tunda = JedaLaporan::detik($laporan, $p['user_id'], $p['mulai'], $p['selesai'])),
            'bersih' => JedaLaporan::teksDurasi($bersih),
            'tunda' => $tunda ? JedaLaporan::teksDurasi($tunda) : null,
            'lembur_detik' => $l = $lembur ? ShiftOrang::lembur($laporan, $p['user_id']) : null, // null = tidak dihitung
            'lembur' => $l === null ? null : ($l > 0 ? 'lembur ' . JedaLaporan::teksDurasi($l) : 'tanpa lembur'),
            'alasan' => $p['alasan'],
            'sumber' => $p['sumber'],
            'kiri' => round(($p['mulai']->getTimestamp() - $awal->getTimestamp()) / $total * 100, 1),
            'lebar' => max(2, round(($p['selesai']->getTimestamp() - $p['mulai']->getTimestamp()) / $total * 100, 1)),
        ])->all();
    }

    /**
     * Rekap jam bersih semua orang untuk daftar & modal detail (JSON). Hanya untuk portal internal, jangan ke mitra.
     * $lembur = sertakan jam lembur (untuk detail; daftar tidak memakainya).
     *
     * @return array{orang: array<int, array{nama: string, peran: string, jam: string, tunda: ?string, bersih: string, lembur: ?string, alasan: ?string, menunggu: bool}>, total: ?string, total_lembur: ?string}
     */
    public static function rekapJam(LaporanKerja $laporan, bool $lembur = false): array
    {
        try {
            $garis = self::garisWaktu($laporan, true, $lembur);
            $tanggal = Carbon::parse($laporan->tanggal_kegiatan)->toDateString();

            return [
                'orang' => array_map(fn ($g) => [
                    'nama' => $g['nama'],
                    'peran' => $g['peran'] === 'pelapor' ? 'PIC' : $g['peran'],
                    'jam' => $g['mulai']->format($g['mulai']->toDateString() === $tanggal ? 'H:i' : 'd/m H:i') . '–'
                        . $g['selesai']->format($g['selesai']->toDateString() === $g['mulai']->toDateString() ? 'H:i' : 'd/m H:i'),
                    'tunda' => $g['tunda'],
                    'bersih' => $g['bersih'],
                    'lembur' => $g['lembur'],
                    'alasan' => $g['alasan'],
                    'menunggu' => $g['sumber'] === 'menunggu',
                ], $garis),
                'total' => count($garis) > 1 ? JedaLaporan::teksDurasi(array_sum(array_column($garis, 'bersih_detik'))) : null,
                'total_lembur' => self::totalLembur($garis),
            ];
        } catch (\Throwable $e) {
            Log::info('Rekap jam laporan ' . $laporan->id . ' gagal: ' . $e->getMessage());

            return ['orang' => [], 'total' => null, 'total_lembur' => null];
        }
    }

    /** Total lembur tim dari garisWaktu; null bila tidak ada lembur. */
    public static function totalLembur(array $garis): ?string
    {
        $detik = array_sum(array_column($garis, 'lembur_detik'));

        return $detik > 0 ? JedaLaporan::teksDurasi($detik) : null;
    }

    /**
     * Tambahkan 'oleh_nama' (siapa yang mencatat barang itu) ke daftar barang tampilan. $json = kolom barang /
     * barang_kembali laporan; dipakai untuk daftar dari Gudang yang tidak menyimpan nama orangnya.
     */
    public static function namaiBarang(array $daftar, $json, $pembuatId): array
    {
        $catatan = self::barangDenganPemilik($json, $pembuatId);
        $sisa = $catatan;
        foreach ($daftar as &$b) {
            if (array_key_exists('oleh', $b)) { // daftar dari laporan sendiri: pemiliknya sudah ada
                $b['oleh_nama'] = self::nama($b['oleh'] ?? $pembuatId);
                continue;
            }
            $b['oleh_nama'] = null;
            foreach ($sisa as $i => $c) {
                if ((string) $c['id'] === (string) $b['id'] && (int) $c['jumlah'] === (int) $b['jumlah']) {
                    $b['oleh_nama'] = self::nama($c['user_id']);
                    unset($sisa[$i]);
                    continue 2;
                }
            }
            // jumlah di Gudang berbeda (digabung / dikoreksi): sebut semua yang mencatat barang ini
            $orang = collect($catatan)->filter(fn ($c) => (string) $c['id'] === (string) $b['id'])->pluck('user_id')->unique();
            $b['oleh_nama'] = $orang->isEmpty() ? null : $orang->map(fn ($id) => self::nama($id))->implode(', ');
        }

        return $daftar;
    }

    /** Nama per id, disimpan selama satu request. */
    private static array $namaOrang = [];

    /** Kosongkan nama tersimpan (dipakai tes: proses yang sama menjalankan banyak tes). */
    public static function resetCache(): void
    {
        self::$namaOrang = [];
    }

    public static function nama($id): string
    {
        $id = (string) $id;
        if (! isset(self::$namaOrang[$id])) {
            try {
                self::$namaOrang[$id] = \App\Models\User::find($id)?->name ?? (\App\Models\UserApi::getUserById($id)['name'] ?? ('User #' . $id));
            } catch (\Throwable $e) {
                self::$namaOrang[$id] = 'User #' . $id;
            }
        }

        return self::$namaOrang[$id];
    }

    private static function teks($s): ?string
    {
        $s = trim((string) $s);

        return $s === '' ? null : mb_substr($s, 0, 250);
    }
}
