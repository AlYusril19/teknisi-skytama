<?php

namespace App\Services;

use App\Models\PushLangganan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Notifikasi push web (absensi tahap A4, docs/RANCANGAN-ABSENSI.md §3.5).
 *
 * - Memakai paket minishlink/web-push dan kunci VAPID di .env (VAPID_PUBLIC_KEY / VAPID_PRIVATE_KEY).
 * - Bila paket, tabel, atau kunci belum ada, push dilewati tanpa error; pesan tetap masuk lonceng web.
 * - Langganan yang ditolak layanan push (kedaluwarsa / dicabut) dihapus otomatis.
 */
class PushWeb
{
    /** Langganan dihapus setelah gagal sekian kali berturut-turut. */
    private const BATAS_GAGAL = 5;

    private static ?bool $siapTabel = null;

    /** @var array<int, array>|null diisi saat uji: pesan dicatat, tidak dikirim */
    private static ?array $palsu = null;

    public static function reset(): void
    {
        self::$siapTabel = null;
    }

    /** Uji: kumpulkan pesan push di memori, tanpa jaringan. */
    public static function palsukan(): void
    {
        self::$palsu = [];
    }

    /** @return array<int, array{user_id: int, judul: string, isi: ?string, url: ?string}> */
    public static function terkirim(): array
    {
        return self::$palsu ?? [];
    }

    public static function tabelSiap(): bool
    {
        try {
            return self::$siapTabel ??= Schema::hasTable('push_langganan');
        } catch (\Throwable $e) {
            return false;
        }
    }

    public static function kunciPublik(): ?string
    {
        $k = trim((string) config('webpush.public_key'));

        return $k !== '' ? $k : null;
    }

    /** Push bisa dipakai: tabel ada, paket terpasang, kunci VAPID terisi. */
    public static function siap(): bool
    {
        return self::tabelSiap() && self::kunciPublik() !== null && trim((string) config('webpush.private_key')) !== ''
            && (self::$palsu !== null || class_exists(\Minishlink\WebPush\WebPush::class));
    }

    public static function simpan(int $uid, array $d, ?string $perangkat): PushLangganan
    {
        $hash = hash('sha256', $d['endpoint']);

        return PushLangganan::updateOrCreate(['endpoint_hash' => $hash], [
            'user_id' => $uid, 'endpoint' => $d['endpoint'], 'p256dh' => $d['p256dh'], 'auth' => $d['auth'],
            'perangkat' => $perangkat ? Str::limit($perangkat, 250, '') : null, 'terakhir_dipakai' => now(), 'gagal' => 0,
        ]);
    }

    public static function hapus(int $uid, string $endpoint): void
    {
        PushLangganan::where('user_id', $uid)->where('endpoint_hash', hash('sha256', $endpoint))->delete();
    }

    public static function jumlah(int $uid): int
    {
        return self::tabelSiap() ? PushLangganan::where('user_id', $uid)->count() : 0;
    }

    /**
     * Lonceng web + push sekaligus. Tanda tangan sama dengan PusatNotifikasi::catat.
     */
    public static function catat(iterable $userIds, string $jenis, string $judul, ?string $isi = null, ?string $url = null): int
    {
        $ids = collect($userIds)->map(fn ($id) => (int) $id)->filter()->unique()->values();
        $n = PusatNotifikasi::catat($ids, $jenis, $judul, $isi, $url);
        self::kirim($ids, $judul, $isi, $url);

        return $n;
    }

    /** Kirim push ke semua perangkat pengguna. Mengembalikan jumlah perangkat yang menerima. */
    public static function kirim(iterable $userIds, string $judul, ?string $isi = null, ?string $url = null): int
    {
        try {
            if (! self::siap()) {
                return 0;
            }
            $ids = collect($userIds)->map(fn ($id) => (int) $id)->filter()->unique()->values();
            if ($ids->isEmpty()) {
                return 0;
            }
            $langganan = PushLangganan::whereIn('user_id', $ids)->get();
            if ($langganan->isEmpty()) {
                return 0;
            }
            $muatan = json_encode([
                'judul' => Str::limit($judul, 120), 'isi' => $isi !== null ? Str::limit($isi, 240) : null,
                'url' => $url, 'tag' => 'absensi-' . md5($judul),
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            if (self::$palsu !== null) {
                foreach ($langganan as $l) {
                    self::$palsu[] = ['user_id' => (int) $l->user_id, 'judul' => $judul, 'isi' => $isi, 'url' => $url];
                }

                return $langganan->count();
            }

            $push = new \Minishlink\WebPush\WebPush(['VAPID' => [
                'subject' => (string) config('webpush.subject'),
                'publicKey' => self::kunciPublik(),
                'privateKey' => trim((string) config('webpush.private_key')),
            ]], ['TTL' => 3600, 'urgency' => 'high'], 6);
            $peta = [];
            foreach ($langganan as $l) {
                $peta[$l->endpoint] = $l;
                $push->queueNotification(\Minishlink\WebPush\Subscription::create([
                    'endpoint' => $l->endpoint, 'publicKey' => $l->p256dh, 'authToken' => $l->auth, 'contentEncoding' => 'aes128gcm',
                ]), $muatan);
            }
            $ok = 0;
            foreach ($push->flush() as $laporan) {
                $l = $peta[$laporan->getEndpoint()] ?? null;
                if (! $l) {
                    continue;
                }
                if ($laporan->isSuccess()) {
                    $ok++;
                    $l->forceFill(['terakhir_dipakai' => now(), 'gagal' => 0])->save();
                } elseif ($laporan->isSubscriptionExpired() || $l->gagal + 1 >= self::BATAS_GAGAL) {
                    $l->delete();
                } else {
                    $l->increment('gagal');
                    Log::info('Push gagal: ' . Str::limit($laporan->getReason(), 200));
                }
            }

            return $ok;
        } catch (\Throwable $e) {
            Log::info('Push web tidak terkirim: ' . $e->getMessage());

            return 0;
        }
    }
}
