<?php

namespace App\Services;

use App\Models\ChatLaporan;
use App\Models\ChatLaporanRead;
use App\Models\LaporanKerja;
use App\Models\Pembayaran;
use App\Models\UserApi;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Logika bersama untuk komentar laporan (akses, status baca per user)
 * dan isi lonceng notifikasi di navbar.
 */
class NotifikasiService
{
    /** Waktu mulai pelacakan baca per user (migrasi chat_laporan_reads). */
    public const PER_USER_SEJAK = '2026-12-03 00:00:00';

    public static function isAdmin(?string $role = null): bool
    {
        // semua role panel admin (admin, superadmin, operator, role buatan superadmin) melihat semua laporan
        return \App\Services\HakAkses::portal($role ?? session('user_role')) === 'admin';
    }

    /**
     * Query laporan yang boleh dilihat & dikomentari user yang sedang login.
     * - admin/superadmin : semua laporan
     * - staff/magang     : laporan miliknya atau yang men-tag dirinya
     * - mitra            : laporan milik customer yang terhubung ke mitra tersebut
     */
    public static function laporanTerlihat(?int $userId = null, ?string $role = null): Builder
    {
        $userId = $userId ?? session('user_id');
        $role = $role ?? session('user_role');

        $query = LaporanKerja::query();

        if (self::isAdmin($role)) {
            return $query;
        }

        if (\App\Services\HakAkses::portal($role) === 'mitra') {
            // mitra hanya melihat laporan yang sudah disetujui; diskusi draft/pending/revisi tetap internal
            return $query->where('status', 'selesai')->whereIn('customer_id', getCustomerId($userId)->all());
        }

        return $query->where(function ($q) use ($userId) {
            $q->where('user_id', $userId)
                ->orWhereHas('teknisi', fn ($t) => $t->where('teknisi_id', $userId));
        });
    }

    public static function bolehAkses(LaporanKerja $laporan): bool
    {
        return self::laporanTerlihat()->whereKey($laporan->id)->exists();
    }

    /**
     * User yang terkait dengan laporan dan bisa di-@mention:
     * pembuat laporan, teknisi & helper yang di-tag, serta siapa pun yang sudah ikut berkomentar.
     *
     * @return array<int, array{id:int, name:string, label:string}>
     */
    public static function peserta(LaporanKerja $laporan): array
    {
        $label = [];
        $label[(int) $laporan->user_id] = 'Pembuat laporan';

        foreach ($laporan->teknisi()->get() as $tag) {
            $label[(int) $tag->teknisi_id] ??= $tag->helper ? 'Helper' : 'Teknisi';
        }

        $komentator = $laporan->komentar()->distinct()->pluck('user_id');
        foreach ($komentator as $id) {
            $label[(int) $id] ??= 'Ikut berdiskusi';
        }

        $hasil = [];
        foreach ($label as $id => $peran) {
            $user = UserApi::getUserById($id);
            if (empty($user['name'])) {
                continue;
            }
            $hasil[] = [
                'id' => $id,
                'name' => $user['name'],
                'label' => $peran,
                'photo' => ! empty($user['photo']) ? config('api.base_url') . '/storage/' . $user['photo'] : null,
            ];
        }

        return $hasil;
    }

    /**
     * Komentar dari orang lain yang belum dibaca user ini, dikelompokkan per laporan.
     * User yang belum pernah membuka chat suatu laporan memakai penanda lama (is_read)
     * agar komentar lama tidak tiba-tiba muncul sebagai notifikasi.
     *
     * @return \Illuminate\Support\Collection<int, object{laporan_id:int, jumlah:int, last_id:int}>
     */
    public static function unreadPerLaporan(?int $userId = null, ?string $role = null)
    {
        $userId = $userId ?? session('user_id');

        $laporanIds = self::laporanTerlihat($userId, $role)->select('id');

        return ChatLaporan::query()
            ->from('chat_laporan as c')
            ->leftJoin('chat_laporan_reads as r', function ($join) use ($userId) {
                $join->on('r.laporan_id', '=', 'c.laporan_id')
                    ->where('r.user_id', '=', $userId);
            })
            ->where('c.user_id', '!=', $userId)
            ->whereIn('c.laporan_id', $laporanIds)
            ->where(function ($q) {
                $q->where(function ($sudahPernahBaca) {
                    $sudahPernahBaca->whereNotNull('r.id')
                        ->whereColumn('c.id', '>', 'r.last_read_id');
                })->orWhere(function ($belumPernahBaca) {
                    // komentar lama: pakai penanda global is_read,
                    // komentar sejak pelacakan per user aktif: tetap dihitung belum dibaca
                    $belumPernahBaca->whereNull('r.id')
                        ->where(function ($q) {
                            $q->where('c.is_read', false)
                                ->orWhere('c.created_at', '>=', self::PER_USER_SEJAK);
                        });
                });
            })
            ->groupBy('c.laporan_id')
            ->select('c.laporan_id', DB::raw('COUNT(*) as jumlah'), DB::raw('MAX(c.id) as last_id'))
            ->selectRaw(
                'MAX(CASE WHEN c.mentions IS NOT NULL AND JSON_CONTAINS(c.mentions, ?) THEN 1 ELSE 0 END) as mentioned',
                [json_encode((int) $userId)]
            )
            ->orderByDesc('last_id')
            ->get();
    }

    /** Tandai semua komentar sampai $lastId sudah dibaca oleh user ini. */
    public static function tandaiDibaca(int $laporanId, int $lastId, ?int $userId = null): void
    {
        $userId = $userId ?? session('user_id');

        $read = ChatLaporanRead::firstOrNew(['laporan_id' => $laporanId, 'user_id' => $userId]);
        if ($lastId > (int) $read->last_read_id) {
            $read->last_read_id = $lastId;
            $read->save();
        } elseif (! $read->exists) {
            $read->save();
        }

        PusatNotifikasi::tandaiKomentarDibaca($laporanId, $userId);

        // tetap isi kolom lama agar fitur yang masih membaca is_read tidak berubah perilakunya
        ChatLaporan::where('laporan_id', $laporanId)
            ->where('user_id', '!=', $userId)
            ->where('id', '<=', $lastId)
            ->where('is_read', false)
            ->update(['is_read' => true]);
    }

    /**
     * Kirim notifikasi Telegram ke user yang di-@mention.
     * Dikirim setelah response selesai (dispatchAfterResponse) dan dibungkus try/catch,
     * sehingga kegagalan Telegram/API tidak pernah menggagalkan penyimpanan komentar.
     */
    public static function kirimTelegramMention(LaporanKerja $laporan, ChatLaporan $komentar, array $userIds): void
    {
        if (empty($userIds)) {
            return;
        }

        try {
            $pengirim = UserApi::getUserById($komentar->user_id)['name'] ?? 'Seseorang';
            $esc = fn ($s) => htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $tanggal = $laporan->tanggal_kegiatan
                ? \Carbon\Carbon::parse($laporan->tanggal_kegiatan)->translatedFormat('d M Y')
                : '-';
            $token = session('api_token');

            foreach (array_unique($userIds) as $userId) {
                $user = UserApi::getUserById($userId);
                $chatId = $user['id_telegram'] ?? null;
                if (! $chatId) {
                    continue;
                }

                // langsung ke laporan yang dikomentari (halaman tujuan dipilih sesuai portal penerima saat dibuka)
                $halaman = PusatNotifikasi::urlLaporan($laporan->id);

                $pesan = "💬 <b>Anda disebut dalam komentar laporan</b>\n"
                    . 'Dari: <b>' . $esc($pengirim) . "</b>\n"
                    . 'Laporan: ' . $esc(self::judulLaporan($laporan)) . ' (' . $esc($tanggal) . ")\n\n"
                    . '<i>' . $esc(Str::limit($komentar->isi, 500)) . "</i>\n\n"
                    . 'Buka: ' . $esc($halaman);

                // riwayat sudah dicatat PusatNotifikasi::catatKomentar (jenis "mention"), jangan dobel
                \App\Jobs\SendTelegramNotification::dispatchAfterResponse('message', [
                    'message' => $pesan,
                    'chat_id' => $chatId,
                ], $token, false);
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Gagal kirim Telegram mention: ' . $e->getMessage());
        }
    }

    public static function judulLaporan(LaporanKerja $laporan): string
    {
        $judul = trim(($laporan->jenis_kegiatan ?? 'Laporan') . ' #' . $laporan->id);

        return Str::limit($judul, 60);
    }

    /**
     * Notifikasi tugas work order untuk teknisi / helper (dulu hanya angka di menu Tugas):
     *  - tiap WO yang ditugaskan ke dia dan belum dikerjakan (status "ditugaskan") → satu item, buka detail tugas;
     *  - pekerjaan yang belum diambil siapa pun → satu item ringkas, buka daftar Tugas.
     * Hilang sendiri setelah tugas mulai dikerjakan / diambil (sama seperti item admin "laporan pending").
     */
    public static function itemTugasWo(int $userId): array
    {
        $items = [];
        try {
            $baru = \App\Models\WorkOrder::untukTeknisi($userId)->where('status', 'ditugaskan')
                ->with(['penugasan' => fn ($q) => $q->where('user_id', $userId)])
                ->orderByDesc('urgen')->orderBy('jadwal')->orderByDesc('id')->get();
            foreach ($baru->take(10) as $wo) {
                $sejak = $wo->penugasan->first()?->created_at ?? $wo->updated_at;
                $items[] = [
                    'type' => 'link',
                    'icon' => $wo->urgen ? 'bx-error' : 'bx-task',
                    'color' => $wo->urgen ? 'danger' : 'info',
                    'title' => ($wo->urgen ? '🚨 URGEN · ' : '') . 'Tugas baru: ' . $wo->nomor,
                    'text' => Str::limit($wo->sasaran(), 60) . ($wo->jadwal ? ' · jadwal ' . $wo->jadwal->format('d-m H:i') : ''),
                    'count' => 1,
                    'time' => $sejak?->diffForHumans(),
                    'timestamp' => $sejak?->timestamp,
                    'url' => route('tugas.show', $wo->id),
                ];
            }
            if ($baru->count() > 10) {
                $items[] = ['type' => 'link', 'icon' => 'bx-task', 'color' => 'info', 'title' => 'Tugas baru lainnya',
                    'text' => ($baru->count() - 10) . ' tugas lain menunggu dikerjakan', 'count' => $baru->count() - 10, 'url' => route('tugas.index')];
            }

            $tersedia = \App\Models\WorkOrder::where('status', 'baru')->whereDoesntHave('penugasan')->count();
            if ($tersedia > 0) {
                $items[] = [
                    'type' => 'link',
                    'icon' => 'bx-briefcase-alt',
                    'color' => 'warning',
                    'title' => 'Pekerjaan belum diambil',
                    'text' => $tersedia . ' work order menunggu teknisi',
                    'count' => $tersedia,
                    'url' => route('tugas.index'),
                ];
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::info('Notifikasi tugas WO gagal: ' . $e->getMessage()); // tabel WO belum ada: tanpa item
        }

        return $items;
    }

    /** Data lengkap untuk dropdown lonceng. */
    public static function ringkasan(): array
    {
        $userId = session('user_id');
        $role = session('user_role');
        $items = [];

        $unread = self::unreadPerLaporan($userId, $role);
        $perLaporan = $unread->pluck('jumlah', 'laporan_id')->map(fn ($n) => (int) $n);

        if ($unread->isNotEmpty()) {
            $top = $unread->take(10);
            $lastMessages = ChatLaporan::whereIn('id', $top->pluck('last_id'))->get()->keyBy('id');
            $laporans = LaporanKerja::whereIn('id', $top->pluck('laporan_id'))->get()->keyBy('id');

            foreach ($top as $row) {
                $pesan = $lastMessages->get($row->last_id);
                $laporan = $laporans->get($row->laporan_id);
                if (! $pesan || ! $laporan) {
                    continue;
                }
                $pengirim = UserApi::getUserById($pesan->user_id);

                $disebut = (bool) $row->mentioned;

                $items[] = [
                    'type' => 'chat',
                    'icon' => $disebut ? 'bx-at' : 'bx-message-rounded-dots',
                    'color' => $disebut ? 'info' : 'primary',
                    'mentioned' => $disebut,
                    'laporan_id' => $laporan->id,
                    // menuju halaman laporan yang dikomentari, diskusi langsung terbuka
                    'url' => PusatNotifikasi::urlLaporan($laporan->id),
                    'title' => ($disebut ? 'Anda disebut · ' : '') . self::judulLaporan($laporan),
                    'text' => ($pengirim['name'] ?? 'Unknown') . ': ' . Str::limit($pesan->isi, 70),
                    'count' => (int) $row->jumlah,
                    'time' => $pesan->created_at?->diffForHumans(),
                    'timestamp' => $pesan->created_at?->timestamp,
                ];
            }
        }

        if (self::isAdmin($role)) {
            $pending = LaporanKerja::where('status', 'pending')->count();
            if ($pending > 0) {
                $items[] = [
                    'type' => 'link',
                    'icon' => 'bx-time-five',
                    'color' => 'warning',
                    'title' => 'Laporan menunggu persetujuan',
                    'text' => $pending . ' laporan berstatus pending',
                    'count' => $pending,
                    'url' => route('laporan-admin.create'),
                ];
            }

            // WO belum diambil melewati batas pengingat (tanpa yang dijeda) untuk pemegang izin Work Order
            if (punyaIzin('work_order')) {
                $terlambat = PengingatWorkOrder::terlambat()->count();
                if ($terlambat > 0) {
                    $items[] = [
                        'type' => 'link',
                        'icon' => 'bx-time',
                        'color' => 'warning',
                        'title' => 'WO belum diambil teknisi',
                        'text' => $terlambat . ' work order menunggu lebih dari ' . PengingatWorkOrder::durasi(PengingatWorkOrder::batasMenit()),
                        'count' => $terlambat,
                        'url' => route('work-order.index', ['status' => 'baru']),
                    ];
                }
            }

            $pembayaran = Pembayaran::where('status', 'pending')->count();
            if ($pembayaran > 0) {
                $items[] = [
                    'type' => 'link',
                    'icon' => 'bx-credit-card',
                    'color' => 'success',
                    'title' => 'Pembayaran perlu dikonfirmasi',
                    'text' => $pembayaran . ' pembayaran berstatus pending',
                    'count' => $pembayaran,
                    'url' => route('pembayaran-admin.index'),
                ];
            }
            // perubahan / pembatalan pembayaran yang diajukan admin (hanya superadmin yang memutuskan)
            $pengajuan = $role === HakAkses::SUPERADMIN ? PersetujuanPembayaran::menunggu() : collect();
            if ($pengajuan->isNotEmpty()) {
                $items[] = [
                    'type' => 'link',
                    'icon' => 'bx-edit',
                    'color' => 'warning',
                    'title' => 'Persetujuan pembayaran',
                    'text' => $pengajuan->count() . ' perubahan / pembatalan menunggu persetujuan',
                    'count' => $pengajuan->count(),
                    'url' => $pengajuan->count() === 1 ? PersetujuanPembayaran::tautan($pengajuan->first()) : route('pembayaran-admin.index'),
                ];
            }
            // perubahan gaji yang diajukan admin (superadmin / owner yang memutuskan)
            $gaji = PersetujuanGaji::pemutus($role) && punyaIzin('gaji') ? PersetujuanGaji::jumlahMenunggu() : 0;
            if ($gaji > 0) {
                $items[] = [
                    'type' => 'link',
                    'icon' => 'bx-money',
                    'color' => 'warning',
                    'title' => 'Persetujuan gaji',
                    'text' => $gaji . ' perubahan gaji menunggu persetujuan',
                    'count' => $gaji,
                    'url' => route('gaji-default.index'),
                ];
            }
            $periode = PeriodeKerja::pemutus() ? PeriodeKerja::jumlahMenunggu() : 0;
            if ($periode > 0) {
                $items[] = [
                    'type' => 'link',
                    'icon' => 'bx-calendar-edit',
                    'color' => 'warning',
                    'title' => 'Persetujuan periode kerja',
                    'text' => 'Perubahan periode kerja menunggu persetujuan',
                    'count' => $periode,
                    'url' => route('periode-kerja.index'),
                ];
            }
        } elseif (in_array($role, ['staff', 'magang'], true)) {
            $reject = LaporanKerja::where('user_id', $userId)->where('status', 'reject')->count();
            if ($reject > 0) {
                $items[] = [
                    'type' => 'link',
                    'icon' => 'bx-error-circle',
                    'color' => 'danger',
                    'title' => 'Laporan ditolak',
                    'text' => $reject . ' laporan perlu diperbaiki',
                    'count' => $reject,
                    'url' => route('laporan.index'),
                ];
            }
            $items = array_merge($items, self::itemTugasWo((int) $userId));
        }

        return [
            'total' => (int) $perLaporan->sum() + collect($items)->where('type', 'link')->sum('count'),
            'chat_total' => (int) $perLaporan->sum(),
            'per_laporan' => $perLaporan,
            'items' => $items,
            // pusat notifikasi (riwayat): tidak ditambahkan ke total agar tidak dobel dengan item di atas
            'riwayat_belum' => PusatNotifikasi::jumlahBelumDibaca($userId),
        ];
    }
}
