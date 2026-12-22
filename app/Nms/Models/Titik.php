<?php

namespace App\Nms\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/**
 * Titik jaringan akses pelanggan: OLT, PON, ODC, ODP (docs/RANCANGAN-NMS-PETA-PELANGGAN.md).
 * induk_id = titik hulu (kabel dari induk). ODP boleh berinduk ODP (estafet).
 * lewat_id = box yang hanya dilewati kabelnya: tidak ikut menentukan gangguan, hanya rute di peta.
 */
class Titik extends Model
{
    protected $table = 'nms_titik';

    protected $guarded = ['id'];

    public const JENIS = ['olt' => 'OLT', 'pon' => 'PON', 'odc' => 'ODC', 'odp' => 'ODP'];

    /** Jenis induk yang diizinkan per jenis titik. */
    public const INDUK_BOLEH = ['olt' => [], 'pon' => ['olt'], 'odc' => ['olt', 'pon', 'odc'], 'odp' => ['olt', 'pon', 'odc', 'odp']];

    /** Titik yang kabelnya boleh lewat box lain, dan jenis box yang bisa dilewati. */
    public const LEWAT = ['odc', 'odp'];

    /** Kunci tabel pengaturan: warna kabel patokan bersama [{warna, nama}], dan batas jumlahnya. */
    public const PATOKAN_WARNA = 'nms_warna_kabel';

    public const PATOKAN_MAKS = 40;

    public const STATUS_LABEL = [
        'up' => 'Normal', 'sebagian' => 'Sebagian offline', 'down' => 'Down (cek di sini)', 'terdampak' => 'Terdampak',
        'kosong' => 'Tanpa pelanggan dipantau', 'unknown' => 'Belum ada data',
    ];

    protected $casts = [
        'aktif' => 'boolean',
        'ping_ok' => 'boolean',
        'status_sejak' => 'datetime',
        'ping_at' => 'datetime',
        'lat' => 'float',
        'lng' => 'float',
        'x' => 'float',
        'y' => 'float',
    ];

    public static function tersedia(): bool
    {
        try {
            return Schema::hasTable('nms_titik') && Schema::hasTable('nms_titik_pelanggan');
        } catch (\Throwable) {
            return false;
        }
    }

    /** Saklar fitur + tabel ada + PPPoE NMS aktif (status sesi berasal dari Tahap 2). */
    public static function aktif(): bool
    {
        return (bool) config('nms.titik.aktif') && (bool) config('nms.pppoe.aktif') && self::tersedia();
    }

    public function induk()
    {
        return $this->belongsTo(self::class, 'induk_id');
    }

    public function anak()
    {
        return $this->hasMany(self::class, 'induk_id');
    }

    public function pelanggan()
    {
        return $this->hasMany(TitikPelanggan::class, 'titik_id');
    }

    public function labelJenis(): string
    {
        return self::JENIS[$this->jenis] ?? strtoupper($this->jenis);
    }

    public function labelStatus(): string
    {
        return self::STATUS_LABEL[$this->status] ?? $this->status;
    }

    public function namaLengkap(): string
    {
        return $this->labelJenis() . ' ' . $this->nama;
    }

    /** Batas panjang keterangan (kolom TEXT). */
    public const KETERANGAN_MAKS = 5000;

    /**
     * Keterangan berformat Markdown sederhana → HTML aman: **tebal**, *miring*, ++garis bawah++, daftar "1." / "-",
     * Enter = baris baru. HTML mentah di-escape, link tidak aman ditolak, tag di luar daftar putih dibuang.
     */
    public static function formatKeterangan(?string $teks): string
    {
        $teks = trim((string) $teks);
        if ($teks === '') {
            return '';
        }
        $html = (string) \Illuminate\Support\Str::markdown($teks, [
            'html_input' => 'escape',
            'allow_unsafe_links' => false,
            'renderer' => ['soft_break' => "<br>\n"],
        ]);
        $html = preg_replace('/\+\+(?=\S)(.+?)(?<=\S)\+\+/s', '<u>$1</u>', $html);
        $html = strip_tags($html, '<p><br><strong><em><u><ol><ul><li><a><code><blockquote><del>');

        return preg_replace('/<a /', '<a target="_blank" rel="noopener nofollow" ', $html);
    }

    public function keteranganHtml(): string
    {
        return self::formatKeterangan($this->keterangan);
    }

    /** Sidik isi yang diedit user (bukan status / posisi): berbeda = sudah diubah sejak form dibuka. */
    public function rev(): string
    {
        $isi = array_map(fn ($v) => $v === null ? null : (string) $v,
            $this->only(['jenis', 'nama', 'induk_id', 'lewat_id', 'ip', 'kapasitas', 'lat', 'lng', 'alamat', 'keterangan']));

        return substr(md5(json_encode($isi)), 0, 12);
    }

    public function linkMaps(): ?string
    {
        return $this->lat !== null && $this->lng !== null
            ? 'https://www.google.com/maps?q=' . $this->lat . ',' . $this->lng
            : null;
    }

    /** @return list<array{warna: string, nama: string}> */
    public static function patokanWarna(): array
    {
        return json_decode((string) \App\Models\Pengaturan::where('kunci', self::PATOKAN_WARNA)->value('nilai'), true) ?: [];
    }

    /**
     * Semua box yang dilewati kabel ke titik ini, urut dari induk (ODC → ODP-1 → ODP-2 → titik ini).
     * lewat_id = box terakhir; box sebelumnya mengikuti asal kabel box itu sampai bertemu induk titik ini.
     *
     * @param  \Illuminate\Support\Collection<int, Titik>  $titik  semua titik, kunci = id
     * @return list<Titik>
     */
    public function rantaiLewat($titik): array
    {
        $hasil = [];
        $ada = [$this->id => true, (int) $this->induk_id => true];
        for ($l = $titik->get($this->lewat_id); $l && in_array($l->jenis, self::LEWAT, true) && ! isset($ada[$l->id]); $l = $titik->get($l->lewat_id ?: $l->induk_id)) {
            $ada[$l->id] = true;
            array_unshift($hasil, $l);
        }

        return $hasil;
    }

    /** id titik ini + semua turunannya (untuk mencegah induk melingkar). @return int[] */
    public function idTurunan(): array
    {
        $semua = self::pluck('induk_id', 'id')->all();
        $hasil = [$this->id];
        $antre = [$this->id];
        while ($antre) {
            $id = array_shift($antre);
            foreach ($semua as $anak => $induk) {
                if ((int) $induk === (int) $id && ! in_array($anak, $hasil, true)) {
                    $hasil[] = $anak;
                    $antre[] = $anak;
                }
            }
        }

        return $hasil;
    }
}
