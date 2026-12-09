<?php

namespace App\Services;

use App\Models\LaporanKerja;
use App\Models\Pesan;
use App\Models\PesanPercakapan;
use App\Models\User;
use App\Models\UserApi;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Pesan pribadi antar user portal admin & teknisi (mitra tidak ikut).
 *  - foto dikompres ulang di server (maks 1280 px, WebP q60 / JPEG q65, metadata EXIF termasuk GPS dibuang);
 *  - voice note direkam browser dengan bitrate rendah (16 kbps Opus), dibatasi ukuran & durasi;
 *  - pesan bisa terkait laporan kerja → komentar private dari halaman komentar laporan.
 */
class PesanPribadi
{
    public const SISI_MAKS = 1280;          // sisi terpanjang foto (px)
    public const FOTO_MAKS_KB = 8192;       // unggahan mentah sebelum dikompres server
    public const SUARA_MAKS_KB = 1536;      // ±10 menit di 16 kbps; dibatasi juga oleh durasi
    public const SUARA_MAKS_DETIK = 180;
    public const MIME_SUARA = ['audio/webm', 'video/webm', 'audio/ogg', 'audio/mp4', 'video/mp4', 'audio/mpeg', 'audio/aac', 'audio/x-m4a', 'audio/wav', 'audio/x-wav'];

    public const ONLINE_DETIK = 120;        // dianggap online bila aktif dalam 2 menit terakhir
    private const JEDA_CATAT_AKTIF = 60;    // tulis ke DB paling sering 1x per menit per user

    private static ?bool $adaTabel = null;
    private static ?bool $adaKolomAktif = null;

    public static function adaTabel(): bool
    {
        return self::$adaTabel ??= Schema::hasTable('pesan_percakapan') && Schema::hasTable('pesan');
    }

    private static ?bool $adaKolomWo = null;

    public static function adaKolomWo(): bool
    {
        return self::$adaKolomWo ??= Schema::hasColumn('pesan', 'work_order_id');
    }

    public static function reset(): void
    {
        self::$adaKolomWo = null;
        self::$adaTabel = null;
        self::$adaKolomAktif = null;
    }

    private static function adaKolomAktif(): bool
    {
        return self::$adaKolomAktif ??= Schema::hasColumn('users', 'terakhir_aktif_at');
    }

    /**
     * Catat user sedang membuka aplikasi. Dipanggil dari polling pesan (hanya saat tab terlihat),
     * dibatasi 1 tulis per menit lewat cache supaya tidak membebani database.
     */
    public static function tandaiAktif(int $userId): void
    {
        if ($userId <= 0 || ! self::adaKolomAktif()) {
            return;
        }
        try {
            if (\Illuminate\Support\Facades\Cache::add('pesan_aktif_' . $userId, 1, self::JEDA_CATAT_AKTIF)) {
                DB::table('users')->where('id', $userId)->update(['terakhir_aktif_at' => now()]);
            }
        } catch (\Throwable $e) {
            // jangan ganggu permintaan utama
        }
    }

    /** Status online dari waktu terakhir aktif: ['online' => bool, 'label' => 'Online' / 'Terakhir online ...']. */
    public static function status($terakhir): array
    {
        if (! $terakhir) {
            return ['online' => false, 'label' => 'Belum pernah online'];
        }
        $t = \Carbon\Carbon::parse($terakhir);
        $detik = $t->diffInSeconds(now(), false);
        if ($detik <= self::ONLINE_DETIK) {
            return ['online' => true, 'label' => 'Online'];
        }
        $menit = intdiv(max(0, $detik), 60);
        $label = match (true) {
            $menit < 60 => $menit . ' menit lalu',
            $t->isToday() => 'hari ini ' . $t->format('H:i'),
            $t->isYesterday() => 'kemarin ' . $t->format('H:i'),
            $t->year === now()->year => $t->translatedFormat('d M') . ' ' . $t->format('H:i'),
            default => $t->translatedFormat('d M Y'),
        };

        return ['online' => false, 'label' => 'Terakhir online ' . $label];
    }

    public static function statusUser(int $userId): array
    {
        return self::status(self::adaKolomAktif() ? DB::table('users')->where('id', $userId)->value('terakhir_aktif_at') : null);
    }

    /** Role yang boleh memakai pesan pribadi: semua portal admin & teknisi. */
    public static function bolehPakai(?string $role = null): bool
    {
        return self::adaTabel() && in_array(HakAkses::portal($role ?? session('user_role')), ['admin', 'teknisi'], true);
    }

    /** Role efektif user lain (override peran_user > role gudang di mirror). */
    public static function roleUser(int $userId): ?string
    {
        $roleGudang = DB::table('users')->where('id', $userId)->value('role');

        return HakAkses::peranUntuk($userId, $roleGudang);
    }

    /** Penerima sah: ada di mirror, aktif, bukan diri sendiri, dan berada di portal admin/teknisi. */
    public static function bolehDihubungi(int $userId, int $pengirimId): bool
    {
        if ($userId <= 0 || $userId === $pengirimId) {
            return false;
        }
        $ada = User::query()->aktif()->whereKey($userId)->exists();

        return $ada && in_array(HakAkses::portal(self::roleUser($userId)), ['admin', 'teknisi'], true);
    }

    /** Daftar kontak yang bisa dihubungi (pencarian nama). */
    public static function kontak(int $userId, ?string $cari = null, int $batas = 30): array
    {
        $kode = collect(HakAkses::daftarPeran())->filter(fn ($p) => in_array($p['portal'], ['admin', 'teknisi'], true))->keys()->all();
        $override = DB::table('peran_user')->pluck('peran_kode', 'user_id');

        return User::query()->aktif()->where('id', '!=', $userId)
            ->when($cari, fn ($q) => $q->where('name', 'like', '%' . addcslashes($cari, '%_\\') . '%'))
            ->orderBy('name')->limit(300)->get(array_merge(['id', 'name', 'role', 'photo'], self::adaKolomAktif() ? ['terakhir_aktif_at'] : []))
            ->filter(fn ($u) => in_array($override[$u->id] ?? $u->role, $kode, true))
            ->take($batas)
            ->map(fn ($u) => [
                'id' => (int) $u->id,
                'name' => $u->name,
                'role' => HakAkses::peran($override[$u->id] ?? $u->role)['nama'] ?? $u->role,
                'photo' => self::foto($u->photo),
                'status' => self::status($u->terakhir_aktif_at ?? null),
            ])->values()->all();
    }

    public static function foto(?string $path): ?string
    {
        return $path ? config('api.base_url') . '/storage/' . $path : null;
    }

    public static function percakapan(int $a, int $b, bool $buat = true): ?PesanPercakapan
    {
        [$satu, $dua] = $a < $b ? [$a, $b] : [$b, $a];
        $q = PesanPercakapan::where('user_satu', $satu)->where('user_dua', $dua);

        return $buat ? $q->firstOrCreate(['user_satu' => $satu, 'user_dua' => $dua]) : $q->first();
    }

    /** Total pesan belum dibaca milik user (badge tombol pesan). */
    public static function totalBelumDibaca(int $userId): int
    {
        if (! self::adaTabel()) {
            return 0;
        }

        return (int) DB::table('pesan as m')
            ->join('pesan_percakapan as p', 'p.id', '=', 'm.percakapan_id')
            ->where('m.pengirim_id', '!=', $userId)
            ->where(fn ($w) => $w->where(fn ($a) => $a->where('p.user_satu', $userId)->whereColumn('m.id', '>', 'p.baca_satu'))
                ->orWhere(fn ($b) => $b->where('p.user_dua', $userId)->whereColumn('m.id', '>', 'p.baca_dua')))
            ->count();
    }

    /** Daftar percakapan user, terbaru di atas. */
    public static function daftar(int $userId, int $batas = 50): array
    {
        $list = PesanPercakapan::milik($userId)->whereNotNull('pesan_terakhir_id')
            ->with('pesanTerakhir')->orderByDesc('pesan_terakhir_at')->limit($batas)->get();

        $belum = DB::table('pesan as m')->join('pesan_percakapan as p', 'p.id', '=', 'm.percakapan_id')
            ->whereIn('p.id', $list->pluck('id'))->where('m.pengirim_id', '!=', $userId)
            ->where(fn ($w) => $w->where(fn ($a) => $a->where('p.user_satu', $userId)->whereColumn('m.id', '>', 'p.baca_satu'))
                ->orWhere(fn ($b) => $b->where('p.user_dua', $userId)->whereColumn('m.id', '>', 'p.baca_dua')))
            ->groupBy('p.id')->selectRaw('p.id, count(*) as n')->pluck('n', 'id');

        return $list->map(function (PesanPercakapan $p) use ($userId, $belum) {
            $lawan = self::profil($p->lawan($userId));
            $akhir = $p->pesanTerakhir;

            return [
                'id' => $p->id,
                'user' => $lawan,
                'terakhir' => $akhir ? (($akhir->pengirim_id == $userId ? 'Anda: ' : '') . $akhir->ringkas(60)) : '',
                'waktu' => $p->pesan_terakhir_at ? self::waktuSingkat($p->pesan_terakhir_at) : '',
                'belum' => (int) ($belum[$p->id] ?? 0),
            ];
        })->values()->all();
    }

    public static function profil(int $userId): array
    {
        $u = User::find($userId);
        $api = $u ? null : UserApi::getUserById($userId);

        return [
            'id' => $userId,
            'name' => $u->name ?? ($api['name'] ?? 'User #' . $userId),
            'role' => HakAkses::peran(self::roleUser($userId))['nama'] ?? ($u->role ?? null),
            'photo' => self::foto($u->photo ?? ($api['photo'] ?? null)),
            'aktif' => $u ? $u->isAktif() : true,
            'status' => self::status($u && self::adaKolomAktif() ? $u->terakhir_aktif_at : null),
        ];
    }

    private static function waktuSingkat(\Carbon\Carbon $t): string
    {
        if ($t->isToday()) {
            return $t->format('H:i');
        }
        if ($t->isYesterday()) {
            return 'Kemarin';
        }

        return $t->year === now()->year ? $t->translatedFormat('d M') : $t->format('d/m/y');
    }

    /** Tandai pesan sampai $lastId sudah dibaca user ini. */
    public static function tandaiDibaca(PesanPercakapan $p, int $userId, int $lastId): void
    {
        $kolom = $p->kolomBaca($userId);
        if ($lastId > (int) $p->$kolom) {
            PesanPercakapan::whereKey($p->id)->where($kolom, '<', $lastId)->update([$kolom => $lastId]);
            $p->$kolom = $lastId;
        }
    }

    /**
     * Kirim pesan. $data: isi, reply_to_id, laporan_id; $foto / $suara: berkas unggahan (salah satu).
     * Melempar \InvalidArgumentException dengan pesan yang bisa ditampilkan ke user.
     */
    public static function kirim(int $pengirimId, int $penerimaId, array $data, ?UploadedFile $foto = null, ?UploadedFile $suara = null, ?int $durasi = null): Pesan
    {
        if (! self::bolehDihubungi($penerimaId, $pengirimId)) {
            throw new \InvalidArgumentException('Penerima tidak ditemukan atau tidak bisa menerima pesan.');
        }

        $isi = isset($data['isi']) ? trim((string) $data['isi']) : '';
        if ($isi === '' && ! $foto && ! $suara) {
            throw new \InvalidArgumentException('Pesan kosong.');
        }

        $laporanId = ! empty($data['laporan_id']) ? (int) $data['laporan_id'] : null;
        if ($laporanId) {
            $laporan = LaporanKerja::find($laporanId);
            $penerimaLihat = $laporan && NotifikasiService::laporanTerlihat($penerimaId, self::roleUser($penerimaId))->whereKey($laporanId)->exists();
            if (! $laporan || ! NotifikasiService::bolehAkses($laporan) || ! $penerimaLihat) {
                throw new \InvalidArgumentException('Penerima tidak terkait dengan laporan ini.');
            }
        }

        // komentar private terkait work order: pengirim & penerima harus bisa membuka WO tersebut
        $woId = ! $laporanId && ! empty($data['work_order_id']) && self::adaKolomWo() ? (int) $data['work_order_id'] : null;
        if ($woId) {
            $wo = \App\Models\WorkOrder::find($woId);
            if (! $wo || ! KomentarWorkOrder::bolehAkses($wo) || ! KomentarWorkOrder::bolehAkses($wo, $penerimaId, self::roleUser($penerimaId))) {
                throw new \InvalidArgumentException('Penerima tidak terkait dengan work order ini.');
            }
        }

        $lampiran = null;
        if ($foto) {
            $lampiran = self::simpanFoto($foto);
        } elseif ($suara) {
            $lampiran = self::simpanSuara($suara);
        }

        try {
            $pesan = DB::transaction(function () use ($pengirimId, $penerimaId, $isi, $data, $laporanId, $woId, $foto, $suara, $durasi, $lampiran) {
                $p = self::percakapan($pengirimId, $penerimaId);

                $replyId = ! empty($data['reply_to_id'])
                    ? Pesan::where('percakapan_id', $p->id)->whereKey((int) $data['reply_to_id'])->value('id') : null;

                $pesan = Pesan::create([
                    'percakapan_id' => $p->id,
                    'pengirim_id' => $pengirimId,
                    'reply_to_id' => $replyId,
                    'jenis' => $foto ? 'foto' : ($suara ? 'suara' : 'teks'),
                    'isi' => $isi !== '' ? Str::limit($isi, 4000, '') : null,
                    'lampiran' => $lampiran['path'] ?? null,
                    'lampiran_mime' => $lampiran['mime'] ?? null,
                    'lampiran_ukuran' => $lampiran['size'] ?? null,
                    'durasi' => $suara ? max(1, min(self::SUARA_MAKS_DETIK, (int) $durasi)) : null,
                    'laporan_id' => $laporanId,
                    ...($woId ? ['work_order_id' => $woId] : []),
                    'penting' => ! empty($data['penting']),
                ]);

                $p->update(['pesan_terakhir_id' => $pesan->id, 'pesan_terakhir_at' => $pesan->created_at]);
                self::tandaiDibaca($p, $pengirimId, $pesan->id); // pesan sendiri otomatis terbaca

                return $pesan;
            });
        } catch (\Throwable $e) {
            if ($lampiran) {
                Storage::disk('local')->delete($lampiran['path']);
            }
            throw $e;
        }

        // Chat biasa cukup lewat badge di aplikasi. Telegram hanya untuk pesan terkait laporan kerja
        // (komentar private) atau yang sengaja ditandai "penting" oleh pengirim.
        if ($pesan->laporan_id || $pesan->work_order_id || $pesan->penting) {
            self::kabariTelegram($pesan, $penerimaId);
        }

        return $pesan;
    }

    private static function kabariTelegram(Pesan $pesan, int $penerimaId): void
    {
        try {
            $chatId = UserApi::getUserById($penerimaId)['id_telegram'] ?? null;
            if (! $chatId) {
                return;
            }
            $esc = fn ($s) => htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $nama = session('user_name') ?: (self::profil($pesan->pengirim_id)['name'] ?? 'Seseorang');
            $teks = '<b>' . ($pesan->penting ? '❗ Pesan penting' : '💬 Pesan private') . ' dari ' . $esc($nama) . "</b>\n"
                . ($pesan->laporan_id ? 'Terkait: ' . $esc(NotifikasiService::judulLaporan($pesan->laporan)) . "\n" : '')
                . ($pesan->work_order_id ? 'Terkait: ' . $esc(($pesan->workOrder->nomor ?? 'WO') . ' · ' . ($pesan->workOrder->jenis->nama ?? '')) . "\n" : '')
                . "\n<i>" . $esc($pesan->ringkas(300)) . "</i>\n"
                . "\nBalas: " . $esc(route('pesan.index', ['dengan' => $pesan->pengirim_id]));
            \App\Jobs\SendTelegramNotification::dispatchAfterResponse('message', ['message' => $teks, 'chat_id' => $chatId], session('api_token'), false);
        } catch (\Throwable $e) {
            Log::info('Notifikasi pesan pribadi tidak terkirim: ' . $e->getMessage());
        }
    }

    /** Foto pesan: dikompres (KompresFoto) lalu disimpan terenkripsi. */
    public static function simpanFoto(UploadedFile $file): array
    {
        $f = KompresFoto::kompres($file, self::SISI_MAKS);
        $path = 'pesan/' . now()->format('Y/m') . '/' . Str::uuid() . '.' . $f['ext'];
        Storage::disk('local')->put($path, SandiPesan::enkripsi($f['biner'])); // disimpan terenkripsi

        return ['path' => $path, 'mime' => $f['mime'], 'size' => strlen($f['biner'])];
    }

    /** Voice note sudah dikompres di browser (Opus 16 kbps); server hanya memeriksa jenis & ukuran. */
    public static function simpanSuara(UploadedFile $file): array
    {
        $mime = strtolower((string) $file->getMimeType());
        if (! in_array($mime, self::MIME_SUARA, true)) {
            throw new \InvalidArgumentException('Format pesan suara tidak didukung.');
        }
        if ($file->getSize() > self::SUARA_MAKS_KB * 1024) {
            throw new \InvalidArgumentException('Pesan suara terlalu besar.');
        }
        $ext = match (true) {
            str_contains($mime, 'webm') => 'webm',
            str_contains($mime, 'ogg') => 'ogg',
            str_contains($mime, 'mpeg') => 'mp3',
            str_contains($mime, 'wav') => 'wav',
            default => 'm4a',
        };
        $path = 'pesan/' . now()->format('Y/m') . '/' . Str::uuid() . '.' . $ext;
        Storage::disk('local')->put($path, SandiPesan::enkripsi((string) file_get_contents($file->getRealPath()))); // disimpan terenkripsi

        return ['path' => $path, 'mime' => str_replace('video/', 'audio/', $mime), 'size' => (int) $file->getSize()];
    }

    /** Bentuk JSON satu pesan untuk browser. */
    public static function format(Pesan $m, int $userId): array
    {
        $reply = $m->replyTo;

        return [
            'id' => $m->id,
            'is_me' => (int) $m->pengirim_id === $userId,
            'pengirim_id' => (int) $m->pengirim_id,
            'jenis' => $m->jenis,
            'isi' => $m->isi,
            'lampiran' => $m->lampiran ? route('pesan.lampiran', $m->id) : null,
            'ukuran' => $m->lampiran_ukuran,
            'durasi' => $m->durasi,
            'penting' => (bool) $m->penting,
            'laporan' => $m->laporan_id ? [
                'id' => $m->laporan_id,
                'judul' => $m->laporan ? NotifikasiService::judulLaporan($m->laporan) : 'Laporan #' . $m->laporan_id,
                'url' => PusatNotifikasi::urlLaporan($m->laporan_id),
            ] : ($m->work_order_id ? [ // chip yang sama untuk komentar private work order
                'id' => $m->work_order_id,
                'judul' => $m->workOrder->nomor ?? ('WO #' . $m->work_order_id),
                'url' => $m->workOrder ? KomentarWorkOrder::url($m->workOrder, session('user_role')) : '#',
            ] : null),
            'reply_to' => $reply ? [
                'id' => $reply->id,
                'is_me' => (int) $reply->pengirim_id === $userId,
                'ringkas' => $reply->ringkas(120),
            ] : null,
            'time' => $m->created_at?->format('H:i'),
            'date' => $m->created_at?->toDateString(),
        ];
    }
}
