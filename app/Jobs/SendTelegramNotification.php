<?php

namespace App\Jobs;

use ApiResponse;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class SendTelegramNotification implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected $type;
    protected $data;
    protected $token;

    /**
     * Create a new job instance.
     * $token opsional: token API pengirim. Jika kosong memakai token di session (perilaku lama).
     * Setiap pesan juga dicatat ke pusat notifikasi pemilik chat ($catatRiwayat = false bila sudah dicatat sendiri).
     */
    public function __construct($type, $data, $token = null, bool $catatRiwayat = true)
    {
        $this->type = $type;
        $this->data = $data;
        $this->token = $token;
        if ($catatRiwayat && is_array($data)) {
            \App\Services\PusatNotifikasi::catatTelegram((string) $type, $data);
        }
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        $chatId = $this->data['chat_id'] ?? null;
        if (self::penerimaNonaktif($chatId)) {
            Log::info('Notifikasi Telegram tidak dikirim: penerima ' . $chatId . ' berstatus nonaktif.');

            return;
        }
        $kirim = is_array($this->data) ? array_diff_key($this->data, ['untuk_user' => true]) : $this->data; // kunci internal riwayat
        if ($this->type == 'message') {
            ApiResponse::post('/api/send-message', $kirim, $this->token);
        } elseif ($this->type == 'photo') {
            ApiResponse::post('/api/send-photo', $kirim, $this->token);
        }
    }

    /**
     * Chat Telegram milik akun nonaktif tidak menerima notifikasi apa pun (semua jalur Telegram lewat job ini).
     * Dicek dari mirror user lokal saat job dijalankan. Chat yang juga dipakai akun aktif, atau tidak dikenal
     * (mis. grup), tetap dikirim seperti dulu.
     */
    public static function penerimaNonaktif($chatId): bool
    {
        $chatId = trim((string) $chatId);
        if ($chatId === '') {
            return false;
        }
        try {
            $status = DB::table('users')->where('id_telegram', $chatId)->pluck('status')
                ->map(fn ($s) => mb_strtolower(trim((string) $s)));
        } catch (\Throwable $e) {
            return false;
        }

        return $status->isNotEmpty() && ! $status->contains(fn ($s) => $s === '' || $s === 'aktif');
    }
}
