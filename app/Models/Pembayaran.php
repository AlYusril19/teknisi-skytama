<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Pembayaran extends Model
{
    use HasFactory;
    // pengaman: baris pembayaran tidak pernah benar-benar hilang (pembatalan memakai kolom dibatalkan_*)
    use SoftDeletes;
    protected $table = 'pembayaran';
    protected $fillable = [
        'bank_id',
        'metode',
        'nama_pengirim',
        'penagihan_id',
        'customer_id',
        'tanggal_bayar',
        'tanggal_konfirmasi',
        'jumlah_dibayar',
        'status',
        'bukti_bayar',
        'catatan',
        // integrasi finance (semua boleh kosong; data lama null)
        'nomor_referensi',
        'bank_pengirim',
        'rekening_pengirim',
        'waktu_transfer',
        'dikonfirmasi_oleh',
        'dikonfirmasi_at',
        'dibatalkan_oleh',
        'dibatalkan_at',
        'alasan_batal',
    ];

    protected $casts = [
        'waktu_transfer' => 'datetime',
        'dikonfirmasi_at' => 'datetime',
        'dibatalkan_at' => 'datetime',
    ];

    /** Status yang belum sah sebagai uang masuk. Selain ini (transfer, manual, data lama angsur/lunas) = sudah dikonfirmasi. */
    public const STATUS_BELUM_SAH = ['pending', 'cancel'];

    /** Aturan validasi isian pengirim (opsional) untuk form bayar mitra, catat manual admin, dan konfirmasi admin. */
    public static function aturanPengirim(): array
    {
        return [
            'nomor_referensi' => 'nullable|string|max:64',
            'bank_pengirim' => 'nullable|string|max:60',
            'rekening_pengirim' => ['nullable', 'string', 'max:40', 'regex:/^[0-9*\-\s.]+$/'],
            'waktu_transfer' => 'nullable|date|before_or_equal:' . now()->addDay()->toDateString(),
        ];
    }

    public static function pesanPengirim(): array
    {
        return [
            'rekening_pengirim.regex' => 'Rekening pengirim hanya angka, boleh disamarkan dengan *, mis. ****1234.',
            'waktu_transfer.before_or_equal' => 'Waktu transfer tidak boleh di masa depan.',
        ];
    }

    /** Ambil isian pengirim yang terisi saja (string kosong -> null), dirapikan. */
    public static function isianPengirim(array $data): array
    {
        $hasil = [];
        foreach (['nomor_referensi', 'bank_pengirim', 'rekening_pengirim', 'waktu_transfer'] as $k) {
            $v = isset($data[$k]) ? trim((string) $data[$k]) : '';
            $hasil[$k] = $v === '' ? null : $v;
        }
        if ($hasil['rekening_pengirim'] !== null) {
            $hasil['rekening_pengirim'] = preg_replace('/[\s.\-]+/', '', $hasil['rekening_pengirim']);
        }

        return $hasil;
    }

    public function sudahSah(): bool
    {
        return ! in_array($this->status, self::STATUS_BELUM_SAH, true);
    }

    /** Ringkasan data pengirim untuk ditampilkan: "Ref 123 · BRI ****1234 · 14:05". */
    public function ringkasanPengirim(): ?string
    {
        $bagian = array_filter([
            $this->nomor_referensi ? 'Ref ' . $this->nomor_referensi : null,
            trim(($this->bank_pengirim ?? '') . ' ' . ($this->rekening_pengirim ?? '')) ?: null,
            $this->waktu_transfer ? 'transfer ' . $this->waktu_transfer->translatedFormat('d M Y H:i') : null,
        ]);

        return $bagian ? implode(' · ', $bagian) : null;
    }

    protected static function booted(): void
    {
        // invoice ikut "berubah" bagi API finance (terbayar / sisa berubah), tanpa mengubah isinya
        static::saved(function (Pembayaran $b) {
            try {
                if ($b->penagihan_id) {
                    \Illuminate\Support\Facades\DB::table('penagihan')->where('id', $b->penagihan_id)->update(['updated_at' => now()]);
                }
            } catch (\Throwable $e) {
                // hanya penanda waktu, tidak boleh menggagalkan pembayaran
            }
        });
    }

    /** Metode bayar. Data lama: null (tidak dicatat). */
    public const METODE = ['transfer' => 'Transfer bank', 'tunai' => 'Tunai'];

    /** Rekening perusahaan tujuan transfer (kolom bank_id). */
    public function rekening()
    {
        return $this->belongsTo(RekeningBank::class, 'bank_id');
    }

    /** Ringkasan cara bayar untuk ditampilkan: "Transfer · BCA 123..." / "Tunai" / null bila tidak dicatat. */
    public function caraBayar(): ?string
    {
        if ($this->metode === 'tunai') {
            return 'Tunai';
        }
        if ($this->metode === 'transfer' || $this->bank_id) {
            return 'Transfer' . ($this->rekening ? " · {$this->rekening->nama_bank} {$this->rekening->nomor_rekening}" : '');
        }

        return null;
    }

    /** [label, warna] status pembayaran untuk badge. */
    public function statusTampil(): array
    {
        return match ($this->status) {
            'pending' => ['Menunggu konfirmasi', 'warning'],
            'cancel' => ['Dibatalkan', 'danger'],
            'manual' => ['Dicatat admin', 'info'],
            default => ['Dikonfirmasi', 'success'],
        };
    }

    public function penagihan() {
        return $this->belongsTo(Penagihan::class, 'penagihan_id', 'id')
            ->with('laporan_kerja.tagihan');
    }
}
