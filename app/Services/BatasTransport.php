<?php

namespace App\Services;

use App\Models\Biaya;
use App\Models\LaporanKerja;
use App\Models\Tagihan;
use Illuminate\Support\Facades\Schema;

/**
 * Batas KM transport mitra: jarak di bawah minimum atau di atas maksimum = uang transport per orang memakai
 * Biaya Transport mitra (menu Biaya / transport cadangan mitra tidak terdaftar), bukan gaji transport.
 * BBM & ganti waktu perjalanan selalu ditagih. Dipakai KalkulatorTagihan (mesin baru); rumus lama memang selalu
 * memakai Biaya Transport mitra, jadi tidak terpengaruh.
 *
 *  - Batas: biaya.transport_min_km / transport_max_km per mitra, kosong = kunci yang sama di Pengaturan Tagihan. 0 = tanpa batas (default).
 *  - Yang dibandingkan: jarak sekali jalan dari kantor orang itu (KantorLaporan), diisi admin, tanpa toleransi. Tepat di batas = masih di dalam rentang.
 *  - Jarak kosong / 0 = belum diisi: tetap gaji transport, admin diberi peringatan.
 *  - Biaya Transport mitra kosong: admin diminta mengisi manual saat Setujui (transport_manual) atau lewat Ubah tagihan. 0 = memang gratis.
 */
class BatasTransport
{
    public const KOLOM = ['transport_min_km', 'transport_max_km'];

    public const NAMA = ['transport_min_km' => 'minimum jarak transport', 'transport_max_km' => 'maksimum jarak transport'];

    /** Aturan validasi form Biaya & Pengaturan Tagihan; maksimum harus lebih besar dari minimum bila keduanya diisi (0 = tanpa batas). */
    public static function aturan(\Illuminate\Http\Request $request): array
    {
        $min = (float) $request->input('transport_min_km');

        return [
            'transport_min_km' => 'nullable|numeric|min:0|max:1000',
            'transport_max_km' => ['nullable', 'numeric', 'min:0', 'max:1000', function ($atribut, $nilai, $gagal) use ($min) {
                if ((float) $nilai > 0 && $min > 0 && (float) $nilai < $min) {
                    $gagal('Maksimum jarak transport tidak boleh lebih kecil dari minimumnya.');
                }
            }],
        ];
    }

    public static function adaKolom(): bool
    {
        try {
            return Schema::hasColumns('biaya', self::KOLOM);
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** Batas yang berlaku untuk mitra ini (0 = tanpa batas). */
    public static function batas(string $kunci, ?Biaya $biaya): float
    {
        $khusus = $biaya?->{$kunci};

        return max(0.0, $khusus !== null && $khusus !== '' ? (float) $khusus : PengaturanTagihan::angka($kunci));
    }

    /**
     * Bandingkan jarak mitra dengan batasnya. Null = di dalam rentang / tanpa batas.
     *
     * @param float|null $manual uang transport per orang isian admin, hanya dipakai bila Biaya Transport mitra kosong
     * @param array $jarakOrang hasil KantorLaporan::jarak(); batas dicek per orang dari kantornya sendiri. Kosong = biaya.jarak_tempuh untuk semua
     * @return array{di_luar: bool, pesan: string, alasan: ?string, jarak_km: float, transport: float, perlu_manual: bool, orang?: array<string, bool>}|null
     */
    public static function cek(?Biaya $biaya, ?float $manual = null, array $jarakOrang = []): ?array
    {
        $jarak = collect($jarakOrang)->groupBy(fn ($j) => (string) round($j['km'], 2));
        if ($jarak->count() <= 1) {
            return self::cekJarak($biaya, (float) ($jarak->first()[0]['km'] ?? $biaya->jarak_tempuh ?? 0), $manual);
        }
        // tim campuran: beberapa orang bisa di luar batas, yang lain tidak
        $hasil = $jarak->map(fn ($j) => self::cekJarak($biaya, (float) $j[0]['km'], $manual));
        $kena = $hasil->filter();
        if ($kena->isEmpty()) {
            return null;
        }
        $gabung = fn (string $k) => $kena->filter(fn ($h) => ! empty($h[$k]))->map(fn ($h, $km) => $jarak[$km]->pluck('nama')->unique()->implode(', ') . ': ' . $h[$k])->implode(' ') ?: null;
        $utama = $kena->firstWhere('perlu_manual', true) ?? $kena->firstWhere('di_luar', true) ?? $kena->first();

        return ['alasan' => $gabung('alasan'), 'pesan' => $gabung('pesan'),
            'orang' => collect($jarakOrang)->map(fn ($j) => ! empty($hasil[(string) round($j['km'], 2)]['di_luar']))->all()] + $utama;
    }

    private static function cekJarak(?Biaya $biaya, float $jarak, ?float $manual): ?array
    {
        [$min, $maks] = [self::batas('transport_min_km', $biaya), self::batas('transport_max_km', $biaya)];
        if ($min <= 0 && $maks <= 0) {
            return null;
        }
        $jarak = round($jarak, 2);
        if ($jarak <= 0) {
            return ['di_luar' => false, 'alasan' => null, 'jarak_km' => 0.0, 'transport' => 0.0, 'perlu_manual' => false,
                'pesan' => 'Jarak tempuh mitra ini belum diisi, jadi batas transport (' . self::rentang($min, $maks) . ') belum bisa dicek. Gaji transport tetap dipakai.'];
        }
        if ($min > 0 && $jarak < round($min, 2)) {
            $posisi = 'di bawah minimum ' . self::km($min) . ' km';
        } elseif ($maks > 0 && $jarak > round($maks, 2)) {
            $posisi = 'di atas maksimum ' . self::km($maks) . ' km';
        } else {
            return null;
        }

        $kosong = self::biayaKosong($biaya);
        $transport = $kosong ? (float) $manual : (float) $biaya->transport;
        $perluManual = $kosong && $manual === null;
        $awal = 'Jarak ' . self::km($jarak) . ' km, ' . $posisi . ': ';
        $rp = 'Rp ' . number_format($transport, 0, ',', '.') . ' per orang';
        $alasan = $awal . match (true) {
            $perluManual => 'Biaya Transport mitra belum diisi, jadi uang transport Rp 0. Isi manual lewat Ubah tagihan.',
            $kosong => 'uang transport diisi manual ' . $rp,
            default => 'uang transport memakai Biaya mitra ' . $rp,
        };
        $pesan = $perluManual
            ? $awal . 'Biaya Transport mitra belum diisi, jadi uang transport Rp 0. Isi manual di kolom "Uang transport" atau lengkapi menu Biaya.'
            : $alasan . ', bukan gaji transport. BBM dan ganti waktu tetap ditagih.';

        return ['di_luar' => true, 'alasan' => $alasan, 'pesan' => $pesan, 'jarak_km' => $jarak, 'minimum_km' => $min, 'maksimum_km' => $maks,
            'transport' => $transport, 'perlu_manual' => $perluManual];
    }

    /** Pemberitahuan di kartu approval bila admin perlu mengisi uang transport manual (null = tidak perlu). */
    public static function pemberitahuan(LaporanKerja $laporan): ?string
    {
        if (! $laporan->ditagihkan() || ! PengaturanTagihan::mesinBaruAktif()) {
            return null;
        }
        if ($laporan->isMitraLuar()) { // jaraknya baru diisi admin di kartu yang sama
            $biaya = MitraLuarTagihan::biaya();
            [$min, $maks] = [self::batas('transport_min_km', $biaya), self::batas('transport_max_km', $biaya)];

            return ($min > 0 || $maks > 0) && self::biayaKosong($biaya)
                ? 'Transport cadangan belum diatur. Bila jaraknya di luar batas (' . self::rentang($min, $maks) . '), isi uang transport di sini.' : null;
        }
        $biaya = Biaya::where('customer_id', $laporan->customer_id)->first();
        $cek = self::cek($biaya, null, KantorLaporan::jarak($laporan, $biaya));

        return ! empty($cek['perlu_manual'])
            ? 'Jarak ' . self::km($cek['jarak_km']) . ' km di luar batas transport (' . self::rentang($cek['minimum_km'], $cek['maksimum_km'])
                . ') dan Biaya Transport mitra belum diisi. Isi uang transport di sini.' : null;
    }

    /** Alasan untuk admin pada baris tagihan tersimpan (null = di dalam rentang, atau barisnya sudah diubah manual). */
    public static function alasan(Tagihan $t): ?string
    {
        $r = is_array($t->rincian) ? $t->rincian : [];

        // bebas_transport = tagihan yang di-Accept saat v1.28.4 (transport Rp0)
        return empty($r['manual']) ? ($r['batas_transport']['alasan'] ?? $r['bebas_transport']['alasan'] ?? null) : null;
    }

    /** Mitra terdaftar: kolom kosong (0 = sengaja gratis). Tidak terdaftar: transport cadangan 0 = belum diatur. */
    private static function biayaKosong(?Biaya $biaya): bool
    {
        $nilai = $biaya?->transport;

        return $nilai === null || $nilai === '' || ((int) $biaya->customer_id === 0 && (float) $nilai <= 0);
    }

    public static function rentang(float $min, float $maks): string
    {
        return match (true) {
            $min > 0 && $maks > 0 => self::km($min) . '–' . self::km($maks) . ' km',
            $min > 0 => 'minimum ' . self::km($min) . ' km',
            $maks > 0 => 'maksimum ' . self::km($maks) . ' km',
            default => 'tanpa batas',
        };
    }

    /** 5.00 → "5", 2.5 → "2,5". */
    public static function km($angka): string
    {
        return rtrim(rtrim(number_format((float) $angka, 2, ',', ''), '0'), ',');
    }
}
