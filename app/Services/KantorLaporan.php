<?php

namespace App\Services;

use App\Models\AbsenArea;
use App\Models\Absensi;
use App\Models\Biaya;
use App\Models\BiayaJarakKantor;
use App\Models\KantorTetap;
use App\Models\LaporanKantor;
use App\Models\LaporanKerja;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Dari kantor mana tiap orang di laporan berangkat, dan jarak kantor itu ke mitra (keputusan owner 29 Des 2026).
 *
 * - Kantor = area absensi (absen_area.kantor): pusat, cabang, bagian dari kantor lain, atau bukan kantor.
 *   Belum ada kantor pusat yang ditandai = semua jarak memakai biaya.jarak_tempuh, sama seperti sebelum fitur ini ada.
 * - Saklar kantor_cabang_aktif (Pengaturan Tagihan, keputusan owner 30 Des 2026). Mati (bawaan) = sistem lama: semua jarak dari biaya.jarak_tempuh,
 *   kantor tidak dicatat maupun ditampilkan di laporan. Aturan di bawah hanya berlaku bila saklarnya hidup.
 * - Kantor seseorang: kantor tetapnya (opsional, diatur di Absensi > Area kerja; di mana pun ia absen) -> absen masuk yang sah pada tanggal laporan -> absen sah terakhir (ditandai) -> kantor pusat (ditandai).
 *   Absen di luar area yang disetujui admin tidak dipakai: area terdekatnya belum tentu kantornya.
 * - Disimpan di laporan_kantor. Selama laporan belum disetujui dibaca ulang memakai tanggal laporan; pilihan admin tidak ditimpa.
 *   Setelah disetujui tidak pernah dibaca ulang.
 * - Jarak: kantor pusat = biaya.jarak_tempuh, cabang = biaya_jarak_kantor. Kosong = jarak kantor pusat dengan tanda.
 */
class KantorLaporan
{
    public const JENIS = ['pusat' => 'Kantor pusat', 'cabang' => 'Kantor cabang', 'bagian' => 'Bagian dari kantor lain', 'bukan' => 'Bukan kantor'];

    public const MAKS_KM = 1000;

    /** Tabel sudah dimigrasi? Disimpan di container supaya cukup sekali per request. */
    public static function tersedia(): bool
    {
        if (! app()->bound('kantor.tersedia')) {
            try {
                $ada = Schema::hasTable('laporan_kantor') && Schema::hasTable('biaya_jarak_kantor')
                    && Schema::hasTable('absensi') && Schema::hasColumn('absen_area', 'kantor') && Schema::hasColumn('biaya', 'lat');
            } catch (\Throwable $e) {
                $ada = false;
            }
            app()->instance('kantor.tersedia', $ada);
        }

        return (bool) app('kantor.tersedia');
    }

    /** Saklar kantor cabang hidup? Mati = tagihan & laporan persis sistem lama (biaya.jarak_tempuh). */
    public static function aktif(): bool
    {
        return self::tersedia() && PengaturanTagihan::get('kantor_cabang_aktif') === '1';
    }

    // ================================================================ daftar kantor

    /** Semua area absensi (termasuk nonaktif: absen lama tetap menunjuk ke sana), di-key id. */
    private static function area(): Collection
    {
        if (! app()->bound('kantor.area')) {
            app()->instance('kantor.area', self::tersedia() ? AbsenArea::orderBy('id')->get()->keyBy('id') : collect());
        }

        return app('kantor.area');
    }

    /** Dipanggil setelah area absensi berubah. */
    public static function lupakan(): void
    {
        app()->forgetInstance('kantor.area');
        app()->forgetInstance('kantor.tetap');
        PicMagang::lupakan();
    }

    /** Tabel kantor tetap sudah dimigrasi? */
    public static function tetapTersedia(): bool
    {
        if (! app()->bound('kantor.tetap.tersedia')) {
            app()->instance('kantor.tetap.tersedia', self::tersedia() && Schema::hasTable('kantor_tetap'));
        }

        return (bool) app('kantor.tetap.tersedia');
    }

    /** Kantor tetap staf: user_id => id area kantor. Tidak ada di daftar = mengikuti absen. */
    public static function tetap(): Collection
    {
        if (! app()->bound('kantor.tetap')) {
            app()->instance('kantor.tetap', self::tetapTersedia() ? KantorTetap::pluck('area_id', 'user_id') : collect());
        }

        return app('kantor.tetap');
    }

    /** Kantor pusat + cabang (id area => AbsenArea), pusat di depan. */
    public static function daftar(): Collection
    {
        return self::area()->filter(fn ($a) => in_array($a->jenisKantor(), ['pusat', 'cabang'], true))
            ->sortBy(fn ($a) => [$a->jenisKantor() === 'pusat' ? 0 : 1, mb_strtolower($a->nama)]);
    }

    public static function pusat(): ?AbsenArea
    {
        return self::area()->first(fn ($a) => $a->jenisKantor() === 'pusat');
    }

    /** Kantor cabang yang jaraknya bisa diisi; kosong selama kantor pusat belum ditandai. */
    public static function cabang(bool $aktifSaja = false): Collection
    {
        return self::pusat() ? self::daftar()->filter(fn ($a) => $a->jenisKantor() === 'cabang' && (! $aktifSaja || $a->aktif)) : collect();
    }

    /** Ada lebih dari satu kantor, jadi kantor per orang perlu ditampilkan. */
    public static function perluTampil(): bool
    {
        return self::daftar()->count() > 1;
    }

    /** Beberapa kantor tetapi belum ada yang ditandai pusat: jarak cabang belum bisa dipakai. */
    public static function pusatBelumDitandai(): bool
    {
        return self::pusat() === null && self::daftar()->count() > 1;
    }

    /** Kantor dari satu area absen (area "bagian" ikut induknya); null = bukan kantor / area sudah dihapus. */
    public static function kantorArea($areaId): ?AbsenArea
    {
        $a = self::area()->get((int) $areaId);
        if ($a && $a->jenisKantor() === 'bagian') {
            $a = self::area()->get((int) $a->kantor_id);
        }

        return $a && in_array($a->jenisKantor(), ['pusat', 'cabang'], true) ? $a : null;
    }

    // ================================================================ kantor per orang

    /** @return array<int, string> user_id pelapor lalu rekan */
    private static function orang(LaporanKerja $laporan): array
    {
        $rekan = $laporan->relationLoaded('teknisi') ? $laporan->teknisi : $laporan->teknisi()->get();

        return $rekan->pluck('teknisi_id')->prepend($laporan->user_id)->map(fn ($id) => (string) $id)->filter()->unique()->values()->all();
    }

    private static function isiKantor(?AbsenArea $a, string $sumber, ?Carbon $tanggal = null): array
    {
        return ['area_id' => $a?->id, 'nama' => $a->nama ?? 'Kantor pusat', 'pusat' => ! $a || $a->jenisKantor() === 'pusat',
            'sumber' => $sumber, 'tanggal_absen' => $tanggal?->toDateString()];
    }

    /** Absen masuk yang sah di area milik sebuah kantor (di luar area yang disetujui admin tidak dihitung). */
    public static function absenDiKantor(): \Illuminate\Database\Eloquent\Builder
    {
        return Absensi::whereNotNull('masuk_at')->whereIn('masuk_area_id', self::area()->keys()->filter(fn ($id) => self::kantorArea($id) !== null)->all())
            ->where(fn ($q) => $q->where('masuk_sah', 'sah')->orWhere(fn ($q) => $q->where('masuk_sah', 'disetujui')
                ->where(fn ($q) => $q->whereNull('masuk_alasan')->orWhere('masuk_alasan', 'not like', '%di luar area%'))));
    }

    /**
     * Nama kantor per user untuk ditampilkan di samping nama: kantor tetap, atau kantor absen terakhir (60 hari).
     * Kosong bila kantornya cuma satu. Tidak pernah menggagalkan halaman pemanggilnya.
     *
     * @return array<int, string>
     */
    public static function namaUntuk(array $ids): array
    {
        try {
            if (! self::tersedia() || ! self::perluTampil()) {
                return [];
            }
            $area = self::absenDiKantor()->whereIn('user_id', $ids)->whereDate('tanggal', '>=', now()->subDays(60)->toDateString())
                ->orderBy('tanggal')->pluck('masuk_area_id', 'user_id')->all();
            $hasil = [];
            foreach ($ids as $id) {
                $kantor = self::kantorArea(self::tetap()->get((int) $id)) ?? self::kantorArea($area[$id] ?? null);
                if ($kantor) {
                    $hasil[(int) $id] = $kantor->nama;
                }
            }

            return $hasil;
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::info('Nama kantor teknisi tidak terbaca: ' . $e->getMessage());

            return [];
        }
    }

    /** Kantor satu orang: kantor tetapnya, atau dibaca dari absensinya. */
    public static function cari(LaporanKerja $laporan, string $userId): array
    {
        if ($tetap = self::kantorArea(self::tetap()->get((int) $userId))) {
            return self::isiKantor($tetap, 'tetap');
        }
        if (self::daftar()->isNotEmpty()) {
            try { // tim susulan bisa datang di tanggal lain
                $mulai = KehadiranLaporan::jamUntuk($laporan, $userId)[0];
            } catch (\Throwable $e) {
                $mulai = $laporan->waktuMulai();
            }
            $hari = $mulai->toDateString();
            $absen = fn () => self::absenDiKantor()->where('user_id', (int) $userId);
            // shift malam: absennya tercatat di tanggal mulai shift, laporannya bisa lewat tengah malam
            $a = $absen()->whereDate('tanggal', $mulai->copy()->subDay()->toDateString())->where('jadwal_selesai', '>', $mulai)->first()
                ?? $absen()->whereDate('tanggal', $hari)->first();
            if ($a) {
                return self::isiKantor(self::kantorArea($a->masuk_area_id), 'absen', $a->tanggal);
            }
            if ($a = $absen()->whereDate('tanggal', '<', $hari)->orderByDesc('tanggal')->first()) {
                return self::isiKantor(self::kantorArea($a->masuk_area_id), 'terakhir', $a->tanggal);
            }
        }

        return self::isiKantor(self::pusat(), 'pusat');
    }

    /**
     * Kantor tiap orang: tersimpan (laporan selesai / pilihan admin) atau dibaca dari absensi.
     *
     * @param array<string, int> $koreksi pilihan admin di kartu Setujui (user_id => id area kantor)
     * @return Collection<string, array{area_id: ?int, nama: string, pusat: bool, sumber: string, tanggal_absen: ?string, jarak_km: ?float, jarak_cadangan: bool}>
     */
    public static function untuk(LaporanKerja $laporan, array $koreksi = []): Collection
    {
        if (! self::tersedia()) {
            return collect();
        }
        $simpanan = LaporanKantor::where('laporan_id', $laporan->id)->get()->keyBy(fn ($b) => (string) $b->user_id);
        $kosong = ['jarak_km' => null, 'jarak_cadangan' => false];
        $isi = fn (LaporanKantor $b) => ['area_id' => $b->area_id, 'nama' => $b->nama, 'pusat' => $b->pusat, 'sumber' => $b->sumber,
            'tanggal_absen' => $b->tanggal_absen?->toDateString(), 'jarak_km' => $b->jarak_km, 'jarak_cadangan' => $b->jarak_cadangan];
        if ($laporan->status === 'selesai') {
            return collect(self::orang($laporan))->filter(fn ($id) => $simpanan->has($id))->mapWithKeys(fn ($id) => [$id => $isi($simpanan[$id])]);
        }

        if (! self::aktif()) {
            return collect();
        }

        return collect(self::orang($laporan))->mapWithKeys(function ($id) use ($laporan, $simpanan, $koreksi, $isi, $kosong) {
            $b = $simpanan->get($id);
            // pilihan admin dipertahankan; kantornya sudah dihapus / bukan kantor lagi = dibaca ulang
            $kini = $b && $b->sumber === 'admin' && ($k = self::kantorArea($b->area_id))
                ? array_merge($isi($b), self::isiKantor($k, 'admin')) : self::cari($laporan, $id);
            $pilih = isset($koreksi[$id]) ? self::kantorArea($koreksi[$id]) : null;
            if ($pilih && $pilih->id !== $kini['area_id']) {
                $kini = self::isiKantor($pilih, 'admin');
            }

            return [$id => array_merge($kini, $kosong)];
        });
    }

    /** Simpan kantor tiap orang (dipanggil setiap laporan dibuat / diubah / digabungi). Tidak pernah menggagalkan pemanggilnya. */
    public static function catat(LaporanKerja $laporan): void
    {
        try {
            if (self::aktif() && $laporan->status !== 'selesai') {
                self::simpan($laporan->unsetRelation('teknisi'), self::untuk($laporan));
            }
        } catch (\Throwable $e) {
            Log::warning('Kantor laporan ' . $laporan->id . ' gagal dicatat: ' . $e->getMessage());
        }
    }

    /** Saat Setujui: simpan kantor termasuk pilihan admin, dan jarak yang dipakai tagihan. */
    public static function terapkan(LaporanKerja $laporan, ?Biaya $biaya, array $koreksi, array $isian, ?string $oleh): void
    {
        try {
            if (! self::tersedia() || $laporan->status === 'selesai') {
                return;
            }
            if (! self::aktif()) {
                LaporanKantor::where('laporan_id', $laporan->id)->delete(); // sisa catatan saat saklar pernah hidup

                return;
            }
            $jarak = $biaya ? self::jarak($laporan, $biaya, $koreksi, $isian) : [];
            $daftar = self::untuk($laporan, $koreksi)->map(fn ($k, $id) => array_merge($k, [
                'jarak_km' => $biaya ? ($jarak[$id]['km'] ?? (((float) $biaya->jarak_tempuh) ?: null)) : null,
                'jarak_cadangan' => $jarak[$id]['cadangan'] ?? false,
            ]));
            self::simpan($laporan, $daftar, $oleh);
        } catch (\Throwable $e) {
            Log::warning('Kantor laporan ' . $laporan->id . ' gagal disimpan saat Setujui: ' . $e->getMessage());
        }
    }

    private static function simpan(LaporanKerja $laporan, Collection $daftar, ?string $oleh = null): void
    {
        LaporanKantor::where('laporan_id', $laporan->id)->whereNotIn('user_id', $daftar->keys()->map(fn ($id) => (string) $id)->all())->delete();
        $lama = LaporanKantor::where('laporan_id', $laporan->id)->get()->keyBy(fn ($b) => (string) $b->user_id);
        foreach ($daftar as $id => $k) {
            $sebelum = $lama->get((string) $id);
            if ($k['sumber'] !== 'admin') {
                $k['koreksi'] = null;
            } elseif (! $sebelum || $sebelum->sumber !== 'admin' || $sebelum->area_id !== $k['area_id']) {
                $k['koreksi'] = ['sebelum' => $sebelum?->nama, 'oleh' => $oleh, 'pada' => now()->toDateTimeString()];
            }
            LaporanKantor::updateOrCreate(['laporan_id' => $laporan->id, 'user_id' => (string) $id], $k);
        }
    }

    /** Keterangan sumber untuk admin; kosong = absen pada tanggal laporan. */
    public static function tanda(array $k): string
    {
        return match ($k['sumber']) {
            'terakhir' => 'dari absen terakhir ' . ($k['tanggal_absen'] ? Carbon::parse($k['tanggal_absen'])->format('d/m/Y') : ''),
            'pusat' => 'belum ada absen, dianggap kantor pusat',
            'tetap' => 'kantor tetap',
            'admin' => 'dipilih admin',
            default => '',
        };
    }

    // ================================================================ jarak

    /**
     * Jarak sekali jalan tiap orang dari kantornya. [] = belum ada kantor pusat / belum dimigrasi: pemanggil memakai biaya.jarak_tempuh.
     *
     * @param array<int, float> $isian jarak yang diisi admin di kartu Setujui (id area kantor => km)
     * @return array<string, array{km: float, area_id: ?int, nama: string, pusat: bool, cadangan: bool}>
     */
    public static function jarak(LaporanKerja $laporan, ?Biaya $biaya, array $koreksi = [], array $isian = []): array
    {
        try {
            if (! $biaya || ! self::aktif() || ! self::pusat()) {
                return [];
            }
            $pusat = (float) $biaya->jarak_tempuh;
            $cabang = $biaya->id ? BiayaJarakKantor::where('biaya_id', $biaya->id)->pluck('jarak_km', 'area_id')->all() : [];

            return self::untuk($laporan, $koreksi)->map(function ($k) use ($biaya, $pusat, $cabang, $isian) {
                $km = $k['pusat'] ? null : ($isian[$k['area_id']] ?? $cabang[$k['area_id']] ?? null);

                return ['km' => (float) ($km ?? $pusat), 'area_id' => $k['area_id'], 'nama' => $k['nama'], 'pusat' => $k['pusat'],
                    // mitra tidak terdaftar: satu isian Jarak berlaku untuk seluruh tim, bukan cadangan
                    'cadangan' => ! $k['pusat'] && $km === null && (bool) $biaya->id];
            })->all();
        } catch (\Throwable $e) {
            Log::warning('Jarak per kantor laporan ' . $laporan->id . ' gagal dibaca: ' . $e->getMessage());

            return [];
        }
    }

    /** Peringatan "jarak belum diisi" untuk kantor yang memakai jarak kantor pusat. */
    public static function peringatanJarak(array $jarak): array
    {
        return collect($jarak)->where('cadangan', true)->unique('area_id')
            ->map(fn ($j) => 'Jarak dari ' . $j['nama'] . ' ke mitra ini belum diisi; dipakai jarak dari kantor pusat (' . BatasTransport::km($j['km']) . ' km).')->values()->all();
    }

    /** Simpan jarak yang diisi langsung di kartu Setujui. Jarak yang sudah ada di menu Biaya tidak ditimpa. */
    public static function simpanIsian(?Biaya $biaya, array $isian): void
    {
        if (! $isian || ! $biaya?->id || ! self::aktif()) {
            return;
        }
        $boleh = self::cabang();
        foreach ($isian as $area => $km) {
            if ($boleh->has($area) && BiayaJarakKantor::firstOrCreate(['biaya_id' => $biaya->id, 'area_id' => $area], ['jarak_km' => $km, 'diubah_oleh' => session('user_id')])->wasRecentlyCreated) {
                Audit::catat('biaya.jarak_kantor', $biaya, null, 'Jarak dari ' . $boleh[$area]->nama . ' diisi saat menyetujui laporan: ' . BatasTransport::km($km) . ' km', null, ['area_id' => $area, 'jarak_km' => $km]);
            }
        }
    }

    /**
     * Transport hanya ditagih sekali per mitra per hari. Beri tahu admin bila laporan yang sudah ditagih berangkat dari kantor lain.
     *
     * @param array<string, int> $koreksi
     */
    public static function catatanTransport(LaporanKerja $laporan, array $koreksi = []): ?string
    {
        try {
            if (! self::aktif() || ! self::pusat() || ! $laporan->ditagihkan()) {
                return null;
            }
            $lain = LaporanKerja::samaPelanggan($laporan)->whereDate('tanggal_kegiatan', $laporan->tanggal_kegiatan)->where('user_id', $laporan->user_id)
                ->where('status', 'selesai')->where('id', '!=', $laporan->id)->whereHas('tagihan', fn ($q) => $q->where('nama_biaya', 'like', '%Transport%'))->pluck('id');
            $dulu = LaporanKantor::whereIn('laporan_id', $lain)->pluck('nama', 'area_id');
            $baru = self::untuk($laporan, $koreksi)->filter(fn ($k) => ! $dulu->has($k['area_id']))->pluck('nama')->unique();
            if ($dulu->isEmpty() || $baru->isEmpty()) {
                return null;
            }

            return 'Transport hari ini ditagih dari ' . $dulu->unique()->implode(', ') . ', sedangkan laporan ini juga berangkat dari ' . $baru->implode(', ')
                . '. Centang Transport bila perjalanan dari kantor itu perlu ditagih.';
        } catch (\Throwable $e) {
            return null;
        }
    }

    // ================================================================ isian form

    /** koreksi_kantor[user_id] = id area kantor. */
    public static function koreksiDariRequest(Request $request): array
    {
        return collect((array) $request->input('koreksi_kantor', []))->filter(fn ($v) => is_numeric($v) && (int) $v > 0)->mapWithKeys(fn ($v, $id) => [(string) $id => (int) $v])->all();
    }

    /** jarak_kantor[id area] = km (kosong / 0 = belum diisi). */
    public static function jarakDariRequest(Request $request): array
    {
        return collect((array) $request->input('jarak_kantor', []))->filter(fn ($v) => is_numeric($v) && (float) $v > 0)->mapWithKeys(fn ($v, $id) => [(int) $id => (float) $v])->all();
    }

    /** Tautan Google Maps rute dari kantor ke satu titik (null bila titik tujuan belum ada). Hanya tautan, tidak memanggil API peta. */
    public static function tautanRute(?AbsenArea $kantor, $lat, $lng): ?string
    {
        if ($lat === null || $lng === null) {
            return null;
        }

        return 'https://www.google.com/maps/dir/?' . http_build_query(['api' => 1] + ($kantor ? ['origin' => $kantor->lat . ',' . $kantor->lng] : [])
            + ['destination' => ((float) $lat) . ',' . ((float) $lng), 'travelmode' => 'driving']);
    }
}
