<?php

namespace App\Services;

use App\Models\Reimburse;
use App\Models\ReimburseKomentar;
use App\Models\UserApi;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/** Hak akses, tanda dibaca, dan notifikasi Telegram untuk komentar reimburse. */
class KomentarReimburse
{
    /** Pemilik pengajuan, atau pengguna panel admin yang punya izin "reimburse". */
    public static function bolehAkses(Reimburse $r): bool
    {
        return (string) $r->user_id === (string) session('user_id') || self::admin();
    }

    public static function admin(): bool
    {
        return HakAkses::portal(session('user_role')) === 'admin' && punyaIzin('reimburse');
    }

    public static function tandaiDibaca(int $reimburseId, int $lastId, $userId = null): void
    {
        $userId = (int) ($userId ?? session('user_id'));
        if (! $userId || $lastId <= 0) {
            return;
        }
        $baris = DB::table('reimburse_komentar_reads')->where('reimburse_id', $reimburseId)->where('user_id', $userId)->first();
        if (! $baris) {
            DB::table('reimburse_komentar_reads')->insert(['reimburse_id' => $reimburseId, 'user_id' => $userId, 'last_read_id' => $lastId, 'created_at' => now(), 'updated_at' => now()]);
        } elseif ($baris->last_read_id < $lastId) {
            DB::table('reimburse_komentar_reads')->where('id', $baris->id)->update(['last_read_id' => $lastId, 'updated_at' => now()]);
        }
    }

    /** Jumlah komentar orang lain yang belum dibaca user ini: [reimburse_id => jumlah]. */
    public static function belumDibaca(array $reimburseIds, $userId = null): array
    {
        $userId = (int) ($userId ?? session('user_id'));
        if (! $reimburseIds) {
            return [];
        }

        return ReimburseKomentar::query()
            ->leftJoin('reimburse_komentar_reads as r', function ($j) use ($userId) {
                $j->on('r.reimburse_id', '=', 'reimburse_komentar.reimburse_id')->where('r.user_id', $userId);
            })
            ->whereIn('reimburse_komentar.reimburse_id', $reimburseIds)
            ->where('reimburse_komentar.user_id', '!=', $userId)
            ->whereRaw('reimburse_komentar.id > coalesce(r.last_read_id, 0)')
            ->groupBy('reimburse_komentar.reimburse_id')
            ->selectRaw('reimburse_komentar.reimburse_id, count(*) as jumlah')
            ->pluck('jumlah', 'reimburse_id')
            ->map(fn ($n) => (int) $n)
            ->all();
    }

    /** Tambah komentar (dipakai chat & otomatis saat admin menolak). */
    public static function tambah(Reimburse $r, string $isi, $userId = null): ReimburseKomentar
    {
        $k = ReimburseKomentar::create(['reimburse_id' => $r->id, 'user_id' => (int) ($userId ?? session('user_id')), 'isi' => trim($isi)]);
        self::tandaiDibaca($r->id, $k->id, $k->user_id);

        return $k;
    }

    /** Simpan jejak pengajuan yang dihapus pemiliknya (dibaca tautan notifikasi lama). Tidak pernah menggagalkan hapus. */
    public static function catatTerhapus(Reimburse $r): void
    {
        try {
            if (! \Illuminate\Support\Facades\Schema::hasTable('reimburse_terhapus')) {
                return;
            }
            \Illuminate\Support\Facades\DB::table('reimburse_terhapus')->updateOrInsert(['reimburse_id' => $r->id], [
                'user_id' => $r->user_id,
                'judul' => Str::limit($r->judul(), 250, ''),
                'nominal' => $r->nominal,
                'dihapus_oleh' => session('user_id'),
                'dihapus_nama' => Str::limit((string) (session('user_name') ?: ''), 250, '') ?: null,
                'dihapus_pada' => now(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('Jejak hapus reimburse #' . $r->id . ' tidak tercatat: ' . $e->getMessage());
        }
    }

    /**
     * Kabari pihak lain lewat Telegram. Komentar/keputusan admin -> teknisi pemilik;
     * pengajuan baru / komentar teknisi -> admin. Tidak pernah menggagalkan proses utama.
     */
    public static function kabari(Reimburse $r, string $judul, ?string $isi = null): void
    {
        try {
            $esc = fn ($s) => htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $rp = 'Rp' . number_format((float) $r->nominal, 0, ',', '.');
            $pengirim = session('user_name') ?: 'Seseorang';
            $kePemilik = (string) $r->user_id !== (string) session('user_id');
            // judul = teks biasa, ditebalkan di sini (tag di judul dibuang supaya tidak tampil sebagai teks <b>)
            $pesan = '<b>' . $esc(strip_tags($judul)) . "</b>\n"
                . 'Pengajuan: ' . $esc($r->judul()) . ' · ' . $rp . "\n"
                . 'Oleh: <b>' . $esc($pengirim) . "</b>\n"
                . ($isi ? "\n<i>" . $esc(Str::limit($isi, 500)) . "</i>\n" : '')
                . "\nBuka: " . $esc(route('notifikasi.reimburse', $r->id));

            if ($kePemilik) {
                $chatId = UserApi::getUserById($r->user_id)['id_telegram'] ?? null;
                if ($chatId) {
                    \App\Jobs\SendTelegramNotification::dispatchAfterResponse('message', ['message' => $pesan, 'chat_id' => $chatId], session('api_token'));
                }
            } else {
                sendMessageAdmin($pesan);
            }
        } catch (\Throwable $e) {
            Log::warning('Gagal kirim notifikasi reimburse #' . $r->id . ': ' . $e->getMessage());
        }
    }
}
