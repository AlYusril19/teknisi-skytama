<?php

namespace App\Services;

use App\Models\Tiket;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderJadwalUlang;
use App\Models\WorkOrderLog;
use App\Models\WorkOrderPelanggan;
use App\Models\WorkOrderTeknisi;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Semua perubahan status work order lewat sini, supaya aturan transisi & riwayat konsisten.
 *
 *   baru ──ambil (teknisi siapa saja)──▶ ditugaskan ──mulai──▶ dikerjakan ──selesai──▶ selesai
 *                                          ▲                     │
 *                                          └──── lanjut ── tertunda ◀── tunda
 *   teknisi lain boleh "gabung" selama WO berjalan.
 *   baru / ditugaskan / dikerjakan / tertunda ──batalkan (admin, wajib alasan)──▶ dibatalkan
 *   Tiket yang ditautkan ikut: WO selesai → tiket selesai; WO batal → tiket kembali terbuka.
 *   ditugaskan / dikerjakan / tertunda ──selesaikan admin (wajib catatan)──▶ selesai (sama seperti Selesai oleh teknisi)
 *   ditugaskan / dikerjakan / tertunda ──jadwal ulang (pelanggan tidak di rumah, foto + alasan)──▶ tertunda dengan jadwal baru
 *   (langsung berlaku, maks N kali per WO oleh teknisi; admin bisa menolak → jadwal kembali ke semula).
 */
class AlurWorkOrder
{
    /** Transisi oleh teknisi yang sudah ikut di WO: aksi => [dari[], ke]. */
    public const AKSI_TEKNISI = [
        'mulai' => [['ditugaskan', 'tertunda'], 'dikerjakan'],
        'tunda' => [['ditugaskan', 'dikerjakan'], 'tertunda'],
        'proses' => [['dikerjakan'], 'dikerjakan'], // hanya bila ProgresWorkOrder::aktif()
        'selesai' => [['dikerjakan'], 'selesai'],
    ];

    public const LABEL_AKSI = [
        'mulai' => 'Mulai kerjakan',
        'tunda' => 'Tunda',
        'proses' => 'Masih dalam proses',
        'selesai' => 'Selesai',
    ];

    /** Aksi yang bisa ditekan teknisi pada status WO sekarang. @return string[] */
    public static function aksiTersedia(WorkOrder $wo): array
    {
        $progres = ProgresWorkOrder::aktif();

        return array_keys(array_filter(self::AKSI_TEKNISI, fn ($a, $k) => in_array($wo->status, $a[0], true) && ($k !== 'proses' || $progres), ARRAY_FILTER_USE_BOTH));
    }

    /** Nomor unik PREFIX-YYMM-0001, berurutan per bulan. Panggil di dalam transaksi. */
    public static function nomorBaru(string $awalan = 'WO', string $model = WorkOrder::class): string
    {
        $awalan = $awalan . '-' . now()->format('ym') . '-';
        $terakhir = $model::where('nomor', 'like', $awalan . '%')->lockForUpdate()->orderByDesc('nomor')->value('nomor');
        $urut = $terakhir ? ((int) substr($terakhir, strlen($awalan))) + 1 : 1;

        return $awalan . str_pad((string) $urut, 4, '0', STR_PAD_LEFT);
    }

    /** KPI operator: waktu tiket pertama kali ditangani (dibuatkan / ditautkan WO, atau ditutup). Aman bila kolom belum ada. */
    public static function tandaiDitangani(array $tiketIds): void
    {
        try {
            Tiket::whereIn('id', $tiketIds)->whereNull('ditangani_at')->update(['ditangani_at' => now(), 'ditangani_oleh' => session('user_id')]);
        } catch (\Throwable $e) {
            Log::info('Tandai tiket ditangani gagal: ' . $e->getMessage());
        }
    }

    public static function catat(WorkOrder $wo, string $aksi, ?string $dari, ?string $ke, ?string $catatan = null, array $tambahan = []): void
    {
        WorkOrderLog::create($tambahan + [
            'work_order_id' => $wo->id,
            'aksi' => $aksi,
            'dari_status' => $dari,
            'ke_status' => $ke,
            'user_id' => session('user_id'),
            'user_nama' => session('user_name'),
            'catatan' => $catatan,
            'created_at' => now(),
        ]);
    }

    /** Data persiapan KPI saat teknisi ambil / gabung: di luar jam kerja? berapa menit sejak masuk antrean? */
    private static function dataKpi(WorkOrder $wo): array
    {
        try {
            return ['luar_jam_kerja' => PrioritasWorkOrder::luarJamKerja(), 'menit_respons' => PrioritasWorkOrder::menitRespons($wo)];
        } catch (\Throwable $e) {
            return [];
        }
    }

    /** Teknisi mengambil WO yang belum diambil siapa pun dan menjadi teknisi utama. */
    public static function ambil(WorkOrder $wo, int $userId): void
    {
        DB::transaction(function () use ($wo, $userId) {
            $segar = WorkOrder::whereKey($wo->id)->lockForUpdate()->first();
            if ($segar->status !== 'baru' || WorkOrderTeknisi::where('work_order_id', $wo->id)->exists()) {
                throw new InvalidArgumentException('Work order ini sudah diambil teknisi lain. Anda bisa ikut membantu dengan tombol Gabung.');
            }
            WorkOrderTeknisi::create(['work_order_id' => $wo->id, 'user_id' => $userId, 'utama' => true, 'ditugaskan_oleh' => $userId]
                + self::dataKpi($segar));
            $segar->update(['status' => 'ditugaskan', 'diambil_at' => now()]);
            self::catat($segar, 'ambil', 'baru', 'ditugaskan', 'Diambil ' . session('user_name'));
            $wo->setRawAttributes($segar->getAttributes(), true);
        });
        $wo->unsetRelation('penugasan');
    }

    /** Teknisi ikut membantu WO yang sedang berjalan (gangguan besar, butuh tambahan orang). */
    public static function gabung(WorkOrder $wo, int $userId): void
    {
        if (! in_array($wo->status, ['ditugaskan', 'dikerjakan', 'tertunda'], true)) {
            throw new InvalidArgumentException($wo->status === 'baru' ? 'Work order belum diambil, gunakan tombol Ambil.' : 'Work order sudah tidak berjalan.');
        }
        DB::transaction(function () use ($wo, $userId) {
            $baru = WorkOrderTeknisi::firstOrCreate(
                ['work_order_id' => $wo->id, 'user_id' => $userId],
                ['utama' => false, 'ditugaskan_oleh' => $userId] + self::dataKpi($wo)
            );
            if ($baru->wasRecentlyCreated) {
                self::catat($wo, 'gabung', $wo->status, $wo->status, session('user_name') . ' ikut membantu');
            }
        });
        $wo->unsetRelation('penugasan');
    }

    /** Status WO yang masih bisa menerima tambahan tim. */
    public const BERJALAN = ['ditugaskan', 'dikerjakan', 'tertunda'];

    /** Jeda minimal antar permintaan bantuan dari teknisi yang sama di WO yang sama (menit). */
    public const JEDA_MINTA_BANTUAN = 10;

    /**
     * Admin memerintahkan teknisi lain bergabung ke WO yang sedang berjalan (tim tambahan).
     * Tim yang sudah ada tidak diubah; teknisi baru menjadi pendamping dan dikabari via Telegram.
     *
     * @param  int[]  $userIds
     * @return int[] id teknisi yang benar-benar baru ditambahkan
     */
    public static function tambahTim(WorkOrder $wo, array $userIds, ?string $catatan = null): array
    {
        if (! in_array($wo->status, self::BERJALAN, true)) {
            throw new InvalidArgumentException($wo->status === 'baru'
                ? 'Work order belum diambil teknisi. Gunakan "Tugaskan langsung".'
                : 'Tim hanya bisa ditambah saat work order sedang berjalan.');
        }
        $userIds = array_values(array_unique(array_filter(array_map('intval', $userIds))));
        if (! $userIds) {
            throw new InvalidArgumentException('Pilih minimal satu teknisi.');
        }

        $baru = DB::transaction(function () use ($wo, $userIds, $catatan) {
            $segar = WorkOrder::whereKey($wo->id)->lockForUpdate()->first();
            $sudah = WorkOrderTeknisi::where('work_order_id', $wo->id)->pluck('user_id')->map(fn ($v) => (int) $v)->all();
            $baru = array_values(array_diff($userIds, $sudah));
            foreach ($baru as $uid) {
                WorkOrderTeknisi::create(['work_order_id' => $wo->id, 'user_id' => $uid, 'utama' => false,
                    'ditugaskan_oleh' => session('user_id')] + self::dataKpi($segar));
            }
            if ($baru) {
                $nama = User::whereIn('id', $baru)->pluck('name', 'id');
                self::catat($segar, 'tambah_tim', $segar->status, $segar->status,
                    'Tim tambahan: ' . collect($baru)->map(fn ($id) => $nama[$id] ?? "#$id")->implode(', ') . ($catatan ? '. ' . $catatan : ''));
            }

            return $baru;
        });
        $wo->unsetRelation('penugasan');
        if ($baru) {
            self::kabari($wo, $baru, 'Anda diminta bergabung membantu (tim tambahan)' . ($catatan ? ': ' . Str::limit($catatan, 150) : ''));
        }

        return $baru;
    }

    /**
     * Teknisi yang sedang mengerjakan WO meminta tim tambahan. Hanya permintaan: teknisi yang dikabari
     * bergabung sendiri lewat tombol Gabung, atau admin memerintahkan lewat tambahTim().
     *
     * @param  int[]  $userIds  teknisi yang diminta; kosong = semua teknisi & helper aktif di luar tim
     * @return int jumlah teknisi yang dikabari
     */
    public static function mintaBantuan(WorkOrder $wo, int $peminta, array $userIds, string $kendala): int
    {
        if (! $wo->ditugaskanKe($peminta)) {
            throw new InvalidArgumentException('Hanya tim di work order ini yang bisa meminta bantuan.');
        }
        if (! in_array($wo->status, self::BERJALAN, true)) {
            throw new InvalidArgumentException('Work order sudah tidak berjalan.');
        }
        $baruSaja = WorkOrderLog::where('work_order_id', $wo->id)->where('aksi', 'minta_bantuan')->where('user_id', $peminta)
            ->where('created_at', '>=', now()->subMinutes(self::JEDA_MINTA_BANTUAN))->exists();
        if ($baruSaja) {
            throw new InvalidArgumentException('Permintaan bantuan baru saja dikirim. Tunggu ' . self::JEDA_MINTA_BANTUAN . ' menit sebelum meminta lagi, atau hubungi admin.');
        }

        $tim = $wo->penugasan()->pluck('user_id')->map(fn ($v) => (int) $v)->all();
        $calon = User::aktif()->whereIn('role', ['staff', 'magang'])->pluck('id')->map(fn ($v) => (int) $v);
        $dipilih = array_values(array_unique(array_filter(array_map('intval', $userIds))));
        $tujuan = ($dipilih ? $calon->intersect($dipilih) : $calon)->diff($tim)->values()->all();

        $nama = User::whereIn('id', $dipilih)->pluck('name', 'id');
        self::catat($wo, 'minta_bantuan', $wo->status, $wo->status, $kendala
            . ($dipilih ? "\nDiminta: " . collect($dipilih)->map(fn ($id) => $nama[$id] ?? "#$id")->implode(', ') : "\nDiminta: semua teknisi"));

        $peminta = session('user_name') ?: 'Teknisi';
        if ($tujuan) {
            self::kabari($wo, $tujuan, "🆘 {$peminta} butuh bantuan tim: " . Str::limit($kendala, 150) . '. Buka lalu tekan "Gabung membantu"');
        }
        try {
            PrioritasWorkOrder::kirimKeAdmin("🆘 {$peminta} minta tim tambahan di {$wo->nomor} (" . (WorkOrder::STATUS[$wo->status] ?? $wo->status) . ")\n"
                . 'Kendala: ' . Str::limit($kendala, 300) . "\n" . route('work-order.show', $wo->id));
        } catch (\Throwable $e) {
            Log::info('Notifikasi minta bantuan ke admin gagal: ' . $e->getMessage());
        }

        return count($tujuan);
    }

    /** Permintaan bantuan terakhir (24 jam) bila WO masih berjalan; null bila tidak ada. */
    public static function permintaanBantuan(WorkOrder $wo): ?WorkOrderLog
    {
        if (! in_array($wo->status, self::BERJALAN, true)) {
            return null;
        }
        $log = $wo->relationLoaded('log') ? $wo->log : WorkOrderLog::where('work_order_id', $wo->id)->get();

        return $log->where('aksi', 'minta_bantuan')->filter(fn ($l) => $l->created_at && $l->created_at->gte(now()->subDay()))
            ->sortByDesc('id')->first();
    }

    /**
     * Admin menetapkan teknisi (cadangan bila belum ada yang mengambil). Menggantikan penugasan sebelumnya.
     *
     * @param  int[]  $pendamping
     */
    public static function tugaskan(WorkOrder $wo, int $utama, array $pendamping = [], ?string $catatan = null): void
    {
        if (! in_array($wo->status, ['baru', 'ditugaskan', 'tertunda'], true)) {
            throw new InvalidArgumentException('Teknisi hanya bisa diganti sebelum pekerjaan dimulai atau saat tertunda.');
        }
        $pendamping = array_values(array_diff(array_unique(array_map('intval', $pendamping)), [$utama]));

        DB::transaction(function () use ($wo, $utama, $pendamping, $catatan) {
            $sebelum = $wo->penugasan()->pluck('user_id')->all();
            WorkOrderTeknisi::where('work_order_id', $wo->id)->delete();
            foreach (array_merge([$utama], $pendamping) as $i => $uid) {
                WorkOrderTeknisi::create([
                    'work_order_id' => $wo->id, 'user_id' => $uid, 'utama' => $i === 0,
                    'ditugaskan_oleh' => session('user_id'),
                ]);
            }
            $dari = $wo->status;
            $wo->status = 'ditugaskan';
            $wo->save();
            $nama = User::whereIn('id', array_merge([$utama], $pendamping))->pluck('name', 'id');
            $teks = 'Teknisi: ' . ($nama[$utama] ?? "#$utama") . ($pendamping ? ' + ' . collect($pendamping)->map(fn ($id) => $nama[$id] ?? "#$id")->implode(', ') : '');
            self::catat($wo, $sebelum ? 'tugaskan_ulang' : 'tugaskan', $dari, 'ditugaskan', trim($teks . ($catatan ? '. ' . $catatan : '')));
        });

        $wo->unsetRelation('penugasan');
        self::kabari($wo, $wo->penugasan()->pluck('user_id')->all(), 'Anda ditugaskan');
    }

    /** Aksi lapangan oleh teknisi yang sudah ikut di WO. $jeda = alasan break (JedaLaporan::ALASAN) saat menunda. */
    public static function aksiTeknisi(WorkOrder $wo, string $aksi, ?string $catatan = null, ?string $jeda = null): void
    {
        if (! isset(self::AKSI_TEKNISI[$aksi]) || ($aksi === 'proses' && ! ProgresWorkOrder::aktif())) {
            throw new InvalidArgumentException('Aksi tidak dikenal.');
        }
        [$dariBoleh, $ke] = self::AKSI_TEKNISI[$aksi];
        if (! in_array($wo->status, $dariBoleh, true)) {
            throw new InvalidArgumentException('Status "' . (WorkOrder::STATUS[$wo->status] ?? $wo->status) . '" tidak bisa di-' . strtolower(self::LABEL_AKSI[$aksi]) . '.');
        }
        if ($aksi === 'proses' && ProgresWorkOrder::baruDiperbarui($wo)) {
            throw new InvalidArgumentException('Baru saja ditandai masih dalam proses.');
        }
        if ($aksi === 'proses' && blank($catatan)) {
            throw new InvalidArgumentException('Tulis catatan: pekerjaan sudah sampai mana.');
        }
        $tambahan = [];
        if ($aksi === 'tunda' && isset(JedaLaporan::ALASAN[$jeda]) && ProgresWorkOrder::aktif()) {
            $tambahan = ['jeda_alasan' => $jeda];
            $catatan = 'Break: ' . JedaLaporan::ALASAN[$jeda] . (filled($catatan) ? '. ' . trim($catatan) : '');
        }
        if (in_array($aksi, ['tunda', 'selesai'], true) && blank($catatan)) {
            throw new InvalidArgumentException($aksi === 'tunda' ? 'Tulis alasan penundaan (mis. menunggu material).' : 'Tulis catatan hasil pekerjaan.');
        }

        DB::transaction(function () use ($wo, $aksi, $ke, $catatan, $tambahan) {
            $dari = $wo->status;
            $wo->status = $ke;
            if ($aksi === 'mulai' && ! $wo->mulai_at) {
                $wo->mulai_at = now();
            }
            if ($aksi === 'selesai') {
                self::isiSelesai($wo, $catatan);
            }
            $wo->save();
            self::catat($wo, $aksi, $dari, $ke, $catatan, $tambahan);
        });

        if ($aksi === 'selesai') {
            self::setelahSelesai($wo);
        }
    }

    /** Kolom & tiket yang ikut berubah saat WO selesai (teknisi maupun admin). Dipanggil di dalam transaksi, sebelum save. */
    private static function isiSelesai(WorkOrder $wo, string $catatan): void
    {
        $wo->selesai_at = now();
        $wo->catatan_teknisi = $catatan;
        Tiket::where('work_order_id', $wo->id)->whereIn('status', Tiket::AKTIF)->update(['status' => 'selesai', 'updated_at' => now()]);
    }

    /**
     * C4: draf laporan otomatis. Dijalankan SETELAH status tersimpan; gagal di sini tidak membatalkan WO selesai
     * (tombol "Buat laporan kerja" manual tetap tersedia).
     */
    private static function setelahSelesai(WorkOrder $wo): void
    {
        if (LaporanDariWorkOrder::aktif()) {
            try {
                LaporanDariWorkOrder::buatDraf($wo, session('user_id'));
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Draf laporan otomatis ' . $wo->nomor . ' gagal: ' . $e->getMessage());
            }
        }
    }

    /**
     * Alasan WO TIDAK bisa diselesaikan admin dari panel; null = boleh.
     * Hanya WO yang sudah diambil teknisi (KPI & garansi tetap punya teknisi), dan bukan WO garansi
     * yang penyebab kendala berulangnya wajib diisi teknisi saat Selesai.
     */
    public static function alasanTidakBisaSelesaiAdmin(WorkOrder $wo): ?string
    {
        if (! in_array($wo->status, self::BERJALAN, true)) {
            return $wo->status === 'baru'
                ? 'Work order belum diambil teknisi. Tugaskan teknisi dulu, atau batalkan bila tidak jadi dikerjakan.'
                : 'Work order sudah selesai / dibatalkan.';
        }
        if ($wo->garansi_dari_id && DisiplinWorkOrder::siap()
            && \App\Models\WorkOrderCatatan::where('jenis', 'garansi')->where('referensi_wo_id', $wo->id)->exists()) {
            return 'WO ini keluhan berulang (masa garansi): teknisi wajib menyelesaikan dari halaman tugas agar penyebab kendala tercatat.';
        }

        return null;
    }

    /**
     * Admin menandai WO selesai karena kendala sudah terselesaikan (mis. teknisi lupa menekan Selesai, atau
     * beres lewat telepon). Efeknya sama dengan Selesai oleh teknisi: tiket tertaut selesai, draf laporan dibuat.
     */
    public static function selesaikanAdmin(WorkOrder $wo, string $catatan): void
    {
        $catatan = trim($catatan);
        if ($catatan === '') {
            throw new InvalidArgumentException('Tulis catatan penyelesaian.');
        }
        DB::transaction(function () use ($wo, $catatan) {
            $segar = WorkOrder::whereKey($wo->id)->lockForUpdate()->first();
            if ($alasan = self::alasanTidakBisaSelesaiAdmin($segar)) {
                throw new InvalidArgumentException($alasan);
            }
            $dari = $segar->status;
            self::isiSelesai($segar, $catatan);
            $segar->status = 'selesai';
            $segar->save();
            // aksi 'selesai' agar segmen jam draf laporan & riwayat tetap terbaca seperti Selesai oleh teknisi
            self::catat($segar, 'selesai', $dari, 'selesai', 'Diselesaikan admin (' . (session('user_name') ?: '#' . session('user_id')) . '): ' . $catatan);
            $wo->setRawAttributes($segar->getAttributes(), true);
        });
        Audit::catat('work_order.selesai_admin', $wo, null, $wo->nomor . ' diselesaikan admin: ' . $catatan, null, ['status' => 'selesai']);
        self::setelahSelesai($wo);
        self::kabari($wo, $wo->penugasan()->pluck('user_id')->all(), 'Work order ditandai selesai oleh admin: ' . Str::limit($catatan, 150) . '. Lengkapi laporan kerja');
    }

    /**
     * Tiket aktif yang kendalanya ikut beres oleh WO yang SUDAH selesai, tetapi pelanggannya terlewat dari daftar WO.
     * Tiket ditandai selesai & tertaut ke WO itu; pelanggan tiket ditambahkan ke WO agar garansi ikut tercatat.
     *
     * @return \Illuminate\Support\Collection tiket yang ditutup
     */
    public static function tutupTiketLewatWo(WorkOrder $wo, array $tiketIds, ?string $catatan = null): \Illuminate\Support\Collection
    {
        if ($wo->status !== 'selesai') {
            throw new InvalidArgumentException('Work order ' . $wo->nomor . ' belum selesai.');
        }
        $catatanTutup = 'Selesai lewat ' . $wo->nomor . (trim((string) $catatan) !== '' ? ': ' . trim($catatan) : ($wo->catatan_teknisi ? ': ' . $wo->catatan_teknisi : ''));
        $hasil = DB::transaction(function () use ($wo, $tiketIds, $catatanTutup) {
            $tiket = Tiket::whereIn('id', $tiketIds)->where('status', 'terbuka')->lockForUpdate()->get();
            if ($tiket->isEmpty()) {
                throw new InvalidArgumentException('Tiket yang dipilih sudah diproses / ditutup.');
            }
            Tiket::whereIn('id', $tiket->pluck('id'))->update([
                'status' => 'selesai', 'work_order_id' => $wo->id, 'catatan_tutup' => mb_substr($catatanTutup, 0, 1000),
                'ditutup_oleh' => session('user_id'), 'ditutup_at' => now(), 'updated_at' => now(),
            ]);
            self::tandaiDitangani($tiket->pluck('id')->all());
            if ($wo->cakupan === 'pelanggan') {
                $ada = $wo->pelanggan()->get();
                foreach ($tiket as $t) {
                    $kode = $t->pelanggan['kode'] ?? null;
                    $sudah = $ada->contains(fn ($p) => ($t->billing_customer_id && (int) $p->billing_customer_id === (int) $t->billing_customer_id)
                        || ($kode && ($p->snapshot['kode'] ?? null) === $kode));
                    if ($t->pelanggan && ! $sudah) {
                        $ada->push(WorkOrderPelanggan::create(['work_order_id' => $wo->id, 'billing_customer_id' => $t->billing_customer_id,
                            'snapshot' => $t->pelanggan, 'manual' => $t->pelanggan_manual]));
                    }
                }
            }
            self::catat($wo, 'tutup_tiket', 'selesai', 'selesai', 'Tiket terlewat ditutup lewat WO ini: ' . $tiket->pluck('nomor')->implode(', '));

            return $tiket;
        });
        foreach ($hasil as $t) {
            Audit::catat('tiket.tutup_lewat_wo', $t, null, $t->nomor . ' selesai lewat ' . $wo->nomor, ['status' => 'terbuka'], ['status' => 'selesai', 'work_order_id' => $wo->id]);
        }
        try { // gangguan jaringan yang sudah bertiket ikut tertaut ke WO ini
            \App\Models\GangguanJaringan::whereIn('tiket_id', $hasil->pluck('id'))->whereNull('work_order_id')->update(['work_order_id' => $wo->id]);
        } catch (\Throwable $e) {
        }

        return $hasil;
    }

    /**
     * Teknisi tiba di lokasi tetapi pelanggan tidak di rumah: jadwalkan ulang. Langsung berlaku.
     * Tepat jadwal KPI dihitung dari jadwal baru. Foto bukti disimpan dulu oleh pemanggil (path relatif disk public).
     */
    public static function jadwalUlang(WorkOrder $wo, string $alasan, string $foto, \Carbon\Carbon $jadwalBaru): WorkOrderJadwalUlang
    {
        if (! in_array($wo->status, ['ditugaskan', 'dikerjakan', 'tertunda'], true)) {
            throw new InvalidArgumentException('Jadwal ulang hanya untuk WO yang sedang berjalan.');
        }
        $alasan = trim($alasan);
        if ($alasan === '') {
            throw new InvalidArgumentException('Tulis alasan (mis. rumah kosong, pelanggan sedang di luar kota).');
        }
        if ($jadwalBaru->lte(now())) {
            throw new InvalidArgumentException('Jadwal baru harus di masa depan.');
        }
        if ($jadwalBaru->gt(now()->addDays(30))) {
            throw new InvalidArgumentException('Jadwal baru paling lama 30 hari lagi.');
        }
        $maks = (int) \App\Services\Kpi\PengaturanKpi::get('kpi_maks_jadwal_ulang');

        $j = DB::transaction(function () use ($wo, $alasan, $foto, $jadwalBaru, $maks) {
            $segar = WorkOrder::whereKey($wo->id)->lockForUpdate()->first();
            $sudah = WorkOrderJadwalUlang::where('work_order_id', $wo->id)->count();
            if ($sudah >= $maks) {
                throw new InvalidArgumentException('Batas jadwal ulang oleh teknisi (' . $maks . ' kali) sudah tercapai. Hubungi admin untuk mengubah jadwal.');
            }
            $dari = $segar->status;
            $lama = $segar->jadwal;
            $j = WorkOrderJadwalUlang::create([
                'work_order_id' => $segar->id, 'user_id' => session('user_id'), 'user_nama' => session('user_name'),
                'alasan' => mb_substr($alasan, 0, 500), 'foto' => $foto, 'jadwal_lama' => $lama, 'jadwal_baru' => $jadwalBaru, 'status' => 'berlaku',
            ]);
            $segar->update([
                'status' => 'tertunda',
                'jadwal' => $jadwalBaru,
                'jadwal_awal' => $segar->jadwal_awal ?? $lama,
                'jadwal_ulang' => (int) $segar->jadwal_ulang + 1,
            ]);
            self::catat($segar, 'jadwal_ulang', $dari, 'tertunda', 'Pelanggan tidak di rumah, dijadwalkan ulang '
                . ($lama ? $lama->format('d-m-Y H:i') : 'tanpa jadwal') . ' → ' . $jadwalBaru->format('d-m-Y H:i') . '. ' . $alasan);
            $wo->setRawAttributes($segar->getAttributes(), true);

            return $j;
        });
        Audit::catat('work_order.jadwal_ulang', $wo, null, $wo->nomor . ' dijadwalkan ulang ke ' . $jadwalBaru->format('d-m-Y H:i') . ' (pelanggan tidak di rumah): ' . $alasan,
            ['jadwal' => $j->jadwal_lama?->toDateTimeString()], ['jadwal' => $jadwalBaru->toDateTimeString(), 'foto' => $foto]);
        try {
            PrioritasWorkOrder::kirimKeAdmin("📅 Jadwal ulang {$wo->nomor} oleh " . session('user_name') . "\nPelanggan tidak di rumah: {$alasan}\n"
                . 'Jadwal: ' . ($j->jadwal_lama ? $j->jadwal_lama->format('d-m H:i') : '-') . ' → ' . $jadwalBaru->format('d-m H:i')
                . "\nPeriksa foto bukti dan tolak bila tidak sesuai:\n" . route('work-order.show', $wo->id));
        } catch (\Throwable $e) {
            Log::info('Notifikasi jadwal ulang gagal: ' . $e->getMessage());
        }

        return $j;
    }

    /** Admin menolak jadwal ulang (penyalahgunaan): jadwal WO kembali ke jadwal lama bila jadwal ulang ini yang berlaku sekarang. */
    public static function tolakJadwalUlang(WorkOrderJadwalUlang $j, string $catatan): void
    {
        $catatan = trim($catatan);
        if ($catatan === '') {
            throw new InvalidArgumentException('Tulis alasan penolakan.');
        }
        if ($j->status !== 'berlaku') {
            throw new InvalidArgumentException('Jadwal ulang ini sudah ditolak.');
        }
        $wo = WorkOrder::findOrFail($j->work_order_id);
        if ($wo->selesai_at && \App\Models\KpiPeriode::where('periode', $wo->selesai_at->format('Y-m'))->where('status', 'terkunci')->exists()) {
            throw new InvalidArgumentException('KPI periode ' . $wo->selesai_at->format('Y-m') . ' sudah dikunci.');
        }
        $kembali = false;
        DB::transaction(function () use ($j, $wo, $catatan, &$kembali) {
            $j->update(['status' => 'ditolak', 'diputuskan_oleh' => session('user_id'), 'diputuskan_at' => now(), 'catatan_admin' => mb_substr($catatan, 0, 500)]);
            $terakhir = WorkOrderJadwalUlang::where('work_order_id', $wo->id)->where('status', 'berlaku')->orderByDesc('id')->first();
            // yang ditolak adalah jadwal yang berlaku sekarang: kembalikan ke jadwal sebelum diajukan
            if ($wo->jadwal && $j->jadwal_baru && $wo->jadwal->equalTo($j->jadwal_baru) && (! $terakhir || $terakhir->id < $j->id)) {
                $wo->update(['jadwal' => $j->jadwal_lama]);
                $kembali = true;
            }
            self::catat($wo, 'tolak_jadwal_ulang', $wo->status, $wo->status, 'Jadwal ulang ' . ($j->jadwal_baru?->format('d-m-Y H:i') ?? '-') . ' ditolak admin: ' . $catatan
                . ($kembali ? '. Jadwal kembali ke ' . ($j->jadwal_lama?->format('d-m-Y H:i') ?? 'tanpa jadwal') : ''));
        });
        Audit::catat('work_order.tolak_jadwal_ulang', $wo, null, $wo->nomor . ': jadwal ulang oleh ' . $j->user_nama . ' ditolak · ' . $catatan,
            ['status' => 'berlaku'], ['status' => 'ditolak', 'jadwal_kembali' => $kembali]);
        if ($j->user_id) {
            \App\Services\Kpi\HitungKpi::kabari($j->user_id, "Jadwal ulang {$wo->nomor} ditolak admin.\nAlasan: {$catatan}"
                . ($kembali ? "\nJadwal kembali ke " . ($j->jadwal_lama?->format('d-m-Y H:i') ?? 'tanpa jadwal') . '; tepat jadwal KPI dihitung dari jadwal ini.' : ''));
        }
    }

    public static function batalkan(WorkOrder $wo, string $alasan): void
    {
        if (PengajuanWo::menunggu($wo)) { // WO yang diajukan teknisi: membatalkan = menolak ajuannya
            PengajuanWo::tolak($wo, $alasan);

            return;
        }
        if (! in_array($wo->status, WorkOrder::AKTIF, true)) {
            throw new InvalidArgumentException('Work order yang sudah selesai atau dibatalkan tidak bisa dibatalkan.');
        }
        $dari = $wo->status;
        DB::transaction(function () use ($wo, $alasan, $dari) {
            $wo->update(['status' => 'dibatalkan', 'alasan_batal' => $alasan]);
            // tiket belum terselesaikan: kembali terbuka agar bisa dibuatkan WO lain
            $jumlah = Tiket::where('work_order_id', $wo->id)->whereIn('status', Tiket::AKTIF)
                ->update(['status' => 'terbuka', 'work_order_id' => null, 'updated_at' => now()]);
            self::catat($wo, 'batalkan', $dari, 'dibatalkan', $alasan . ($jumlah ? " ({$jumlah} tiket dibuka kembali)" : ''));
        });
        Audit::catat('work_order.batal', $wo, null, $wo->nomor . ' dibatalkan: ' . $alasan, ['status' => $dari], ['status' => 'dibatalkan']);
    }

    /**
     * Tautkan tiket terbuka ke WO yang masih berjalan (keluhan gangguan massal yang masuk belakangan).
     * Untuk WO sasaran pelanggan, pelanggan tiket ikut ditambahkan. Mengembalikan tiket yang ditautkan.
     */
    public static function tautkanTiket(WorkOrder $wo, array $tiketIds): \Illuminate\Support\Collection
    {
        if (! in_array($wo->status, WorkOrder::AKTIF, true)) {
            throw new InvalidArgumentException('Work order ' . $wo->nomor . ' sudah tidak berjalan.');
        }
        $hasil = DB::transaction(function () use ($wo, $tiketIds) {
            $tiket = Tiket::whereIn('id', $tiketIds)->where('status', 'terbuka')->lockForUpdate()->get();
            if ($tiket->isEmpty()) {
                throw new InvalidArgumentException('Tiket sudah diproses / ditutup.');
            }
            Tiket::whereIn('id', $tiket->pluck('id'))->update(['status' => 'diproses', 'work_order_id' => $wo->id, 'updated_at' => now()]);
            self::tandaiDitangani($tiket->pluck('id')->all());
            if ($wo->cakupan === 'pelanggan') {
                $ada = $wo->pelanggan()->whereNotNull('billing_customer_id')->pluck('billing_customer_id')->all();
                foreach ($tiket as $t) {
                    if ($t->pelanggan && (! $t->billing_customer_id || ! in_array($t->billing_customer_id, $ada))) {
                        WorkOrderPelanggan::create(['work_order_id' => $wo->id, 'billing_customer_id' => $t->billing_customer_id, 'snapshot' => $t->pelanggan, 'manual' => $t->pelanggan_manual]);
                        $ada[] = $t->billing_customer_id;
                    }
                }
            }
            self::catat($wo, 'tautkan_tiket', $wo->status, $wo->status, 'Tiket: ' . $tiket->pluck('nomor')->implode(', '));

            return $tiket;
        });
        // pelanggan bertambah: terdampak, rating, dan urutan dihitung ulang
        $wo->unsetRelation('pelanggan');
        PrioritasWorkOrder::hitung($wo);
        try { // gangguan jaringan yang sudah bertiket ikut tertaut ke WO ini
            \App\Models\GangguanJaringan::whereIn('tiket_id', $tiketIds)->whereNull('work_order_id')->update(['work_order_id' => $wo->id]);
        } catch (\Throwable $e) {
        }

        return $hasil;
    }

    /** Pesan Telegram untuk WO baru: ke semua teknisi & helper aktif yang punya ID Telegram. */
    public static function umumkan(WorkOrder $wo): void
    {
        try {
            $ids = User::aktif()->whereIn('role', ['staff', 'magang'])->pluck('id')->all();
            $judul = match (true) {
                (bool) $wo->urgen => '🚨 URGEN: gangguan massal ±' . $wo->terdampak . ' pelanggan, butuh tim segera',
                (bool) $wo->massal => '⚠️ Gangguan massal, siapa yang bisa ambil?',
                (bool) $wo->diutamakan => 'Pekerjaan diutamakan (pelanggan rating tinggi), siapa yang bisa ambil?',
                default => 'Pekerjaan baru, siapa yang bisa ambil?',
            };
            self::kabari($wo, $ids, $judul);
            PrioritasWorkOrder::kabariAdminUrgen($wo);
        } catch (\Throwable $e) {
            Log::warning('Pengumuman WO gagal: ' . $e->getMessage(), ['wo' => $wo->id]);
        }
    }

    /** Telegram ke user tertentu. Gagal kirim tidak menggagalkan proses. */
    public static function kabari(WorkOrder $wo, array $userIds, string $judul): void
    {
        try {
            $chat = User::whereIn('id', $userIds)->whereNotNull('id_telegram')->where('id_telegram', '!=', '')->pluck('id_telegram')->unique();
            if ($chat->isEmpty()) {
                return;
            }
            $wo->loadMissing('jenis', 'pelanggan');
            $pesan = "📋 {$judul}\n{$wo->nomor} · " . ($wo->jenis->nama ?? '') . ' · prioritas ' . (WorkOrder::PRIORITAS[$wo->prioritas] ?? $wo->prioritas) . "\n"
                . 'Sasaran: ' . $wo->sasaran() . "\n"
                . ($wo->massal && ! empty($wo->rating_ringkas['teratas'])
                    ? 'Pulihkan dulu: ' . collect($wo->rating_ringkas['teratas'])->take(3)->map(fn ($r) => $r['nama'] . ' (' . $r['score'] . ')')->implode(', ') . "\n" : '')
                . 'Alamat: ' . $wo->alamatTampil() . "\n"
                . ($wo->jadwal ? 'Jadwal: ' . $wo->jadwal->format('d-m-Y H:i') . "\n" : '')
                . 'Keterangan: ' . Str::limit($wo->deskripsi, 200) . "\n"
                . route('tugas.show', $wo->id);
            foreach ($chat as $id) {
                sendMessage($pesan, $id);
            }
        } catch (\Throwable $e) {
            Log::warning('Notifikasi WO gagal: ' . $e->getMessage(), ['wo' => $wo->id]);
        }
    }
}
