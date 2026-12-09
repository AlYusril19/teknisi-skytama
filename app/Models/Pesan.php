<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Satu pesan pribadi: teks, foto, atau voice note (lampiran disimpan privat di disk local). */
class Pesan extends Model
{
    protected $table = 'pesan';

    protected $guarded = ['id'];

    // isi pesan disimpan terenkripsi (AES-256 dengan APP_KEY); di database hanya terlihat sandi acak
    protected $casts = ['isi' => \App\Casts\TeksTerenkripsi::class, 'lampiran_ukuran' => 'integer', 'durasi' => 'integer', 'penting' => 'boolean'];

    public function percakapan()
    {
        return $this->belongsTo(PesanPercakapan::class, 'percakapan_id');
    }

    public function replyTo()
    {
        return $this->belongsTo(Pesan::class, 'reply_to_id');
    }

    public function workOrder()
    {
        return $this->belongsTo(WorkOrder::class, 'work_order_id');
    }

    public function laporan()
    {
        return $this->belongsTo(LaporanKerja::class, 'laporan_id');
    }

    /** Ringkasan satu baris (daftar percakapan, kutipan balasan, notifikasi). */
    public function ringkas(int $batas = 80): string
    {
        return match ($this->jenis) {
            'foto' => '📷 Foto' . ($this->isi ? ': ' . \Illuminate\Support\Str::limit($this->isi, $batas) : ''),
            'suara' => '🎤 Pesan suara' . ($this->durasi ? ' (' . gmdate($this->durasi >= 3600 ? 'H:i:s' : 'i:s', $this->durasi) . ')' : ''),
            default => \Illuminate\Support\Str::limit((string) $this->isi, $batas),
        };
    }
}
