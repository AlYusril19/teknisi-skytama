<?php

namespace App\Services;

use App\Models\BookingMitra;
use App\Models\JenisPekerjaan;
use App\Models\LaporanKerja;
use App\Models\MitraLuar;
use App\Models\Reimburse;
use App\Models\Tiket;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderCatatan;
use App\Models\WorkOrderPelanggan;
use App\Models\WorkOrderTeknisi;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * WO yang diajukan teknisi sendiri (mis. dihubungi langsung oleh pelanggan) dan langsung dikerjakan.
 *
 *   ajukan ──▶ WO "dikerjakan" + pengajuan "menunggu" ──▶ selesai ──▶ laporan ──admin Setujui laporan──▶ pengajuan "disetujui"
 *                                                                          └──admin Tolak WO──▶ WO dibatalkan, laporan "ditutup"
 *
 * - Saklar `laporan_wajib_wo` (bawaan mati): laporan baru hanya bisa dibuat dari WO.
 * - Pelanggan tidak pernah diketik: hanya dari Billing atau mitra yang sudah terdaftar, dicek ulang di server.
 * - KPI: WO, catatan disiplin, garansi, dan revisi dari ajuan baru dihitung setelah disetujui (HitungKpi).
 *   Kecepatan ambil tidak pernah dinilai untuk WO ajuan (tidak ada antrean yang diambil).
 */
class PengajuanWo
{
    public const SAKLAR = 'laporan_wajib_wo';

    public const MENUNGGU = 'menunggu';

    public const DISETUJUI = 'disetujui';

    public const DITOLAK = 'ditolak';

    public const LABEL = [
        self::MENUNGGU => ['Diajukan teknisi · menunggu persetujuan', 'bg-label-warning'],
        self::DISETUJUI => ['Diajukan teknisi · disetujui', 'bg-label-success'],
        self::DITOLAK => ['Diajukan teknisi · ditolak', 'bg-label-danger'],
    ];

    /** Status laporan yang WO-nya ditolak: terkunci, tidak bisa dikirim lagi. */
    public const LAPORAN_DITUTUP = 'ditutup';

    /** Jam mulai boleh dimundurkan paling lama sekian jam (pekerjaan yang sudah telanjur dikerjakan). */
    public const MAKS_MUNDUR_JAM = 24;

    /** Admin diberi tanda bila jam mulai lebih awal dari waktu pengajuan sekian menit. */
    public const TANDA_MUNDUR_MENIT = 30;

    private static ?bool $siap = null;

    /** Kolom pengajuan sudah dimigrasi. */
    public static function siap(): bool
    {
        try {
            return self::$siap ??= Schema::hasColumn('work_order', 'pengajuan');
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** Aturan "laporan wajib dari WO" berlaku. */
    public static function aktif(): bool
    {
        return (string) PengaturanTagihan::get(self::SAKLAR) === '1' && self::siap();
    }

    public static function menunggu(?WorkOrder $wo): bool
    {
        return $wo !== null && ($wo->pengajuan ?? null) === self::MENUNGGU;
    }

    /** WO ini berasal dari ajuan teknisi. */
    public static function ajuan(?WorkOrder $wo): bool
    {
        return $wo !== null && ! empty($wo->pengajuan);
    }

    public static function jumlahMenunggu(): int
    {
        try {
            return self::siap() ? WorkOrder::where('pengajuan', self::MENUNGGU)->count() : 0;
        } catch (\Throwable $e) { // hitungan kartu tidak boleh menjatuhkan halaman
            Log::warning('Hitungan WO ajuan gagal: ' . $e->getMessage());

            return 0;
        }
    }

    /** WO ajuan belum diputuskan yang selesai di bulan KPI ini (Y-m). */
    public static function menungguPeriode(string $periode): int
    {
        if (! self::siap()) {
            return 0;
        }
        $awal = Carbon::createFromFormat('Y-m-d', $periode . '-01')->startOfDay();

        return WorkOrder::where('pengajuan', self::MENUNGGU)->where('status', 'selesai')->whereBetween('selesai_at', [$awal, $awal->copy()->endOfMonth()])->count();
    }

    /** WO ajuan yang belum / tidak disetujui: tidak dihitung KPI. @return array<int, int> id => urutan */
    public static function belumSah(): array
    {
        return self::siap() ? WorkOrder::whereIn('pengajuan', [self::MENUNGGU, self::DITOLAK])->pluck('id')->flip()->all() : [];
    }

    /** WO ajuan asal laporan ini; null = bukan dari ajuan. */
    public static function dariLaporan(LaporanKerja $laporan): ?WorkOrder
    {
        return self::siap() ? WorkOrder::with('jenis', 'pelanggan', 'penugasan')->where('laporan_kerja_id', $laporan->id)->whereNotNull('pengajuan')->first() : null;
    }

    /** Mulai yang bisa dibuktikan: jam mulai ajuan yang dimundurkan tidak dipakai menilai disiplin status. */
    public static function mulaiTercatat(WorkOrder $wo): ?Carbon
    {
        return self::ajuan($wo) && $wo->mulai_at && $wo->created_at ? $wo->mulai_at->copy()->max($wo->created_at) : $wo->mulai_at;
    }

    // ================================================================ mengajukan

    /** WO berjalan untuk pelanggan Billing yang sama (gangguan satu desa tidak ikut: hanya diperingatkan). */
    public static function woBerjalan(?array $pelanggan): ?WorkOrder
    {
        if (! $pelanggan || (empty($pelanggan['billing_customer_id']) && empty($pelanggan['snapshot']['kode']))) {
            return null;
        }

        return WoAktifPelanggan::cari($pelanggan['billing_customer_id'] ?? null, $pelanggan['snapshot']['kode'] ?? null)->first();
    }

    /** Data work_order_pelanggan untuk mitra terdaftar (customer Gudang) atau mitra tidak terdaftar yang sudah ada di daftar. */
    public static function pelangganMitra(?array $customer, ?MitraLuar $luar, string $alamat): array
    {
        return ['billing_customer_id' => null, 'manual' => true, 'snapshot' => [
            'nama' => $luar ? $luar->nama : ($customer['nama'] ?? 'Mitra'),
            'telepon' => $luar ? $luar->telepon : null,
            'alamat' => $alamat, 'kode' => null, 'mitra' => true,
            'customer_id' => $luar ? null : (int) $customer['id'],
            'mitra_luar_id' => $luar?->id,
            'diambil_at' => now()->toIso8601String(),
        ]];
    }

    /**
     * Buat WO ajuan yang langsung berstatus dikerjakan oleh pengaju.
     *
     * @param  array{jenis: JenisPekerjaan, pelanggan: ?array, alamat: ?string, deskripsi: string, mulai: Carbon, rekan: int[]}  $data
     */
    public static function ajukan(array $data, int $userId): WorkOrder
    {
        if (! self::aktif()) {
            throw new InvalidArgumentException('Pengajuan work order belum diaktifkan admin.');
        }
        /** @var JenisPekerjaan $jenis */
        $jenis = $data['jenis'];
        $pelanggan = $data['pelanggan'] ?? null;
        $mulai = $data['mulai']->copy();
        if ($mulai->gt(now())) {
            $mulai = now();
        }
        if ($mulai->lt(now()->subHours(self::MAKS_MUNDUR_JAM))) {
            throw new InvalidArgumentException('Jam mulai paling lama ' . self::MAKS_MUNDUR_JAM . ' jam yang lalu. Untuk pekerjaan yang lebih lama, minta admin membuatkan work order.');
        }
        if (! $pelanggan && $jenis->perlu_pelanggan) {
            throw new InvalidArgumentException('Jenis "' . $jenis->nama . '" wajib memilih pelanggan.');
        }
        $rekan = User::aktif()->whereIn('role', ['staff', 'magang'])->whereIn('id', $data['rekan'] ?? [])->pluck('id')
            ->map(fn ($v) => (int) $v)->reject(fn ($v) => $v === $userId)->unique()->values()->all();

        $baru = false;
        $wo = DB::transaction(function () use ($jenis, $pelanggan, $mulai, $rekan, $data, $userId, &$baru) {
            User::whereKey($userId)->lockForUpdate()->first(); // klik ganda dari akun yang sama antre di sini
            $nomor = AlurWorkOrder::nomorBaru(); // mengunci nomor terakhir: ajuan teknisi lain juga antre
            $kembar = WorkOrder::where('pengajuan', self::MENUNGGU)->where('dibuat_oleh', $userId)->where('jenis_pekerjaan_id', $jenis->id)
                ->where('deskripsi', $data['deskripsi'])->where('created_at', '>=', now()->subMinutes(2))->latest('id')->first();
            if ($kembar) {
                return $kembar;
            }
            if ($ada = self::woBerjalan($pelanggan)) {
                throw new InvalidArgumentException('Pelanggan ini sudah punya work order berjalan: ' . $ada->nomor . '. Ambil atau gabung ke work order itu.');
            }
            $wo = WorkOrder::create([
                'nomor' => $nomor,
                'jenis_pekerjaan_id' => $jenis->id,
                'prioritas' => 'normal',
                'cakupan' => $pelanggan ? 'pelanggan' : 'tanpa',
                'alamat' => $data['alamat'] ?: null,
                'deskripsi' => $data['deskripsi'],
                'status' => 'dikerjakan',
                'antre_at' => now(),
                'diambil_at' => now(),
                'mulai_at' => $mulai,
                'dibuat_oleh' => $userId,
                'pengajuan' => self::MENUNGGU,
            ]);
            // bonus luar jam hanya bila bekerja DAN mengajukan di luar jam kerja (jam mulai diisi teknisi sendiri)
            $luar = PrioritasWorkOrder::luarJamKerja($mulai);
            $luar = $luar === null ? null : ($luar && PrioritasWorkOrder::luarJamKerja());
            foreach (array_merge([$userId], $rekan) as $i => $uid) {
                $t = new WorkOrderTeknisi(['work_order_id' => $wo->id, 'user_id' => $uid, 'utama' => $i === 0, 'ditugaskan_oleh' => $userId, 'luar_jam_kerja' => $luar]);
                if ($i > 0) {
                    $t->created_at = $mulai; // rekan ikut sejak awal: jam laporannya sama dengan pengaju
                }
                $t->save();
            }
            AlurWorkOrder::catat($wo, 'ajukan', null, 'dikerjakan', 'Diajukan ' . session('user_name') . ' dan langsung dikerjakan; menunggu persetujuan admin.');
            // jam mulai kerja = jam yang diisi teknisi, dipakai draf laporan
            \App\Models\WorkOrderLog::create(['work_order_id' => $wo->id, 'aksi' => 'mulai', 'dari_status' => 'dikerjakan', 'ke_status' => 'dikerjakan',
                'user_id' => $userId, 'user_nama' => session('user_name'), 'created_at' => $mulai,
                'catatan' => $mulai->diffInMinutes(now()) >= 1 ? 'Jam mulai diisi teknisi saat mengajukan (' . now()->format('d-m-Y H:i') . ').' : null]);
            if ($pelanggan) {
                WorkOrderPelanggan::create($pelanggan + ['work_order_id' => $wo->id]); // memicu pengecekan masa garansi
            }
            $baru = true;

            return $wo;
        });
        if (! $baru) {
            return $wo;
        }

        $wo = $wo->fresh(['jenis', 'pelanggan', 'penugasan']);
        Audit::catat('work_order.ajukan', $wo, null, $wo->nomor . ' diajukan teknisi ' . session('user_name'));
        if ($rekan) {
            AlurWorkOrder::kabari($wo, $rekan, session('user_name') . ' mencatat Anda ikut mengerjakan work order ajuan ini');
        }
        try {
            PrioritasWorkOrder::kirimKeAdmin('📝 ' . session('user_name') . " mengajukan {$wo->nomor} dan langsung mengerjakannya\n"
                . ($wo->jenis->nama ?? '') . ' · ' . $wo->sasaran() . "\n" . \Illuminate\Support\Str::limit($wo->deskripsi, 200)
                . "\nDisetujui bersama laporannya nanti. Tolak dari sini bila tidak sah:\n" . route('work-order.show', $wo->id));
        } catch (\Throwable $e) {
            Log::info('Notifikasi WO ajuan gagal: ' . $e->getMessage());
        }

        return $wo;
    }

    // ================================================================ laporan

    /**
     * Laporan dari WO ajuan tidak boleh berbeda sasaran dengan WO-nya: WO mitra = laporan mitra yang sama,
     * WO bukan mitra = tidak bisa diubah menjadi laporan mitra. Dipanggil sebelum validasi form laporan.
     */
    public static function selaraskan(Request $request, ?WorkOrder $wo): void
    {
        if (! self::ajuan($wo)) {
            return;
        }
        $mitra = self::mitra($wo);
        if (! $mitra) {
            if ($request->input('jenis_kegiatan') === 'mitra') {
                throw ValidationException::withMessages(['jenis_kegiatan' => 'Work order ' . $wo->nomor . ' bukan pekerjaan mitra, jadi laporannya tidak bisa diubah menjadi kegiatan mitra. Minta admin menolak WO ini lalu ajukan yang benar.']);
            }

            return;
        }
        $luar = $mitra['mitra_luar_id'] ? MitraLuar::find($mitra['mitra_luar_id']) : null;
        $request->merge(['jenis_kegiatan' => 'mitra', 'customer_id' => $luar ? 'luar' : $mitra['customer_id']]
            + ($luar ? ['mitra_luar_nama' => $luar->nama, 'mitra_luar_telepon' => $luar->telepon] : []));
    }

    /** Mitra di WO ajuan: [customer_id, mitra_luar_id]; null = bukan pekerjaan mitra. */
    public static function mitra(WorkOrder $wo): ?array
    {
        if (! self::ajuan($wo)) {
            return null;
        }
        $s = $wo->pelanggan->first()?->snapshot ?? [];

        return ! empty($s['mitra']) ? ['customer_id' => $s['customer_id'] ?? null, 'mitra_luar_id' => $s['mitra_luar_id'] ?? null] : null;
    }

    // ================================================================ keputusan admin

    /** Hal yang perlu dilihat admin sebelum menyetujui. @return string[] */
    public static function tanda(WorkOrder $wo): array
    {
        $tanda = [];
        try {
            $wo->loadMissing('jenis', 'pelanggan', 'penugasan');
            if ($wo->pelanggan->isEmpty()) {
                $tanda[] = 'Diajukan tanpa pelanggan: garansi dan riwayat pelanggan tidak tercatat. Pastikan memang bukan pekerjaan pelanggan.';
            }
            if ($wo->created_at && $wo->mulai_at && $wo->mulai_at->diffInMinutes($wo->created_at, false) >= self::TANDA_MUNDUR_MENIT) {
                $tanda[] = 'Jam mulai ' . $wo->mulai_at->format('d-m H:i') . ' diisi sendiri; pengajuan baru masuk ' . $wo->created_at->format('d-m H:i') . '.';
            }
            $p = $wo->pelanggan->first();
            if ($p && ! empty($p->snapshot['mitra'])) {
                $lain = self::woMitraLain($wo, $p->snapshot);
                if ($lain->isNotEmpty()) {
                    $tanda[] = 'WO lain untuk mitra yang sama dalam 7 hari: ' . $lain->implode(', ') . '.';
                }
            } elseif ($p) {
                if ($wo->garansi_dari_id) {
                    $tanda[] = 'Keluhan berulang dalam masa garansi ' . (WorkOrder::whereKey($wo->garansi_dari_id)->value('nomor') ?? '') . '.';
                } elseif (($g = DisiplinWorkOrder::cariGaransi($p->billing_customer_id, $p->snapshot['kode'] ?? null, $wo->id, $wo->created_at)) && isset($wo->jenis->garansi) && ! $wo->jenis->garansi) {
                    $tanda[] = 'Pelanggan masih dalam masa garansi ' . $g->nomor . ', tetapi jenis "' . $wo->jenis->nama . '" tidak terkena garansi. Koreksi jenisnya bila keliru.';
                }
                $sama = WorkOrder::where('id', '!=', $wo->id)->where('status', '!=', 'dibatalkan')->where('created_at', '>=', $wo->created_at->copy()->subDays(7))
                    ->whereHas('pelanggan', fn ($q) => $q->where('billing_customer_id', $p->billing_customer_id))->orderBy('id')->pluck('nomor');
                if ($p->billing_customer_id && $sama->isNotEmpty()) {
                    $tanda[] = 'WO lain untuk pelanggan ini dalam 7 hari: ' . $sama->implode(', ') . '.';
                }
                $tiket = $p->billing_customer_id ? Tiket::where('status', 'terbuka')->where('billing_customer_id', $p->billing_customer_id)->pluck('nomor') : collect();
                if ($tiket->isNotEmpty()) {
                    $tanda[] = 'Pelanggan punya tiket terbuka: ' . $tiket->implode(', ') . '. Tutup atau tautkan bila kendalanya sama.';
                }
            }
        } catch (\Throwable $e) {
            Log::info('Tanda WO ajuan ' . $wo->nomor . ' tidak lengkap: ' . $e->getMessage());
        }

        return $tanda;
    }

    private static function woMitraLain(WorkOrder $wo, array $snapshot): Collection
    {
        $kunci = ! empty($snapshot['mitra_luar_id']) ? 'mitra_luar_id' : 'customer_id';
        $id = (int) ($snapshot[$kunci] ?? 0);
        if (! $id) {
            return collect();
        }
        $booking = $kunci === 'customer_id' && BookingMitra::tersedia() ? BookingMitra::where('customer_id', $id)->whereNotNull('work_order_id')->pluck('work_order_id') : collect();

        return WorkOrder::where('id', '!=', $wo->id)->where('status', '!=', 'dibatalkan')->where('created_at', '>=', $wo->created_at->copy()->subDays(7))
            ->where(fn ($q) => $q->whereIn('id', $booking)->orWhereHas('pelanggan', fn ($p) => $p->where('snapshot->' . $kunci, $id)))->orderBy('id')->pluck('nomor');
    }

    /** Setujui ajuan (bersama laporannya, atau dari halaman WO). $jenisId = koreksi jenis pekerjaan. */
    public static function setujui(WorkOrder $wo, ?int $jenisId = null): void
    {
        $lama = $wo->jenis;
        $jenis = $jenisId && $jenisId !== (int) $wo->jenis_pekerjaan_id ? JenisPekerjaan::aktif()->find($jenisId) : null;
        if ($jenis && $jenis->perlu_pelanggan && $wo->pelanggan()->doesntExist()) {
            throw new InvalidArgumentException('Jenis "' . $jenis->nama . '" wajib punya pelanggan, sedangkan WO ini diajukan tanpa pelanggan.');
        }
        DB::transaction(function () use ($wo, $jenis, $lama) {
            $segar = WorkOrder::whereKey($wo->id)->lockForUpdate()->first();
            if (! self::menunggu($segar)) {
                throw new InvalidArgumentException('WO ajuan ini sudah diputuskan.');
            }
            $segar->update(['pengajuan' => self::DISETUJUI, 'pengajuan_diputus_oleh' => session('user_id'), 'pengajuan_diputus_at' => now(), 'pengajuan_catatan' => null]
                + ($jenis ? ['jenis_pekerjaan_id' => $jenis->id] : []));
            AlurWorkOrder::catat($segar, 'setujui_ajuan', $segar->status, $segar->status, 'Ajuan disetujui admin.'
                . ($jenis ? ' Jenis dikoreksi: ' . ($lama->nama ?? '-') . ' → ' . $jenis->nama . '.' : ''));
            $wo->setRawAttributes($segar->getAttributes(), true);
        });
        $wo->unsetRelation('jenis');
        if ($jenis) {
            DisiplinWorkOrder::tandaiGaransi($wo, true); // jenis yang benar bisa terkena garansi
        }
        Audit::catat('work_order.ajuan_setuju', $wo, null, $wo->nomor . ' (diajukan teknisi) disetujui', ['pengajuan' => self::MENUNGGU] + ($jenis ? ['jenis' => $lama->nama ?? null] : []),
            ['pengajuan' => self::DISETUJUI] + ($jenis ? ['jenis' => $jenis->nama] : []));
    }

    /** Laporan disetujui admin = WO ajuannya ikut disetujui. Tidak pernah menggagalkan approval laporan. */
    public static function setujuiDariLaporan(LaporanKerja $laporan, ?int $jenisId = null): void
    {
        try {
            $wo = self::dariLaporan($laporan);
            if (self::menunggu($wo)) {
                self::setujui($wo, $jenisId);
            }
        } catch (\Throwable $e) {
            Log::error('Persetujuan WO ajuan dari laporan ' . $laporan->id . ' gagal: ' . $e->getMessage());
        }
    }

    /** Persetujuan laporan dibatalkan admin: WO ajuannya kembali menunggu (KPI ikut ditahan lagi). */
    public static function kembaliMenunggu(LaporanKerja $laporan): void
    {
        try {
            $wo = self::dariLaporan($laporan);
            if ($wo && $wo->pengajuan === self::DISETUJUI) {
                $wo->update(['pengajuan' => self::MENUNGGU, 'pengajuan_diputus_oleh' => null, 'pengajuan_diputus_at' => null]);
                AlurWorkOrder::catat($wo, 'ajuan_menunggu', $wo->status, $wo->status, 'Persetujuan laporan dibatalkan admin: ajuan kembali menunggu.');
            }
        } catch (\Throwable $e) {
            Log::error('WO ajuan laporan ' . $laporan->id . ' gagal dikembalikan ke menunggu: ' . $e->getMessage());
        }
    }

    /** Tolak ajuan: WO dibatalkan, laporannya ditutup permanen, tidak ada yang masuk KPI. Teknisi dikabari alasannya. */
    public static function tolak(WorkOrder $wo, string $alasan): void
    {
        $alasan = trim($alasan);
        if (mb_strlen($alasan) < 5) {
            throw new InvalidArgumentException('Tulis alasan penolakan agar teknisi tahu.');
        }
        $dari = $wo->status;
        $laporan = DB::transaction(function () use ($wo, $alasan, &$dari) {
            $segar = WorkOrder::whereKey($wo->id)->lockForUpdate()->first();
            if (! self::menunggu($segar)) {
                throw new InvalidArgumentException('WO ajuan ini sudah diputuskan.');
            }
            $laporan = $segar->laporan_kerja_id ? LaporanKerja::whereKey($segar->laporan_kerja_id)->lockForUpdate()->first() : null;
            if ($laporan && $laporan->status === 'selesai') {
                throw new InvalidArgumentException('Laporan WO ini sudah disetujui. Batalkan persetujuan laporannya dulu.');
            }
            $dari = $segar->status;
            $segar->update(['status' => 'dibatalkan', 'alasan_batal' => mb_substr('Ajuan ditolak: ' . $alasan, 0, 255), 'pengajuan' => self::DITOLAK,
                'pengajuan_diputus_oleh' => session('user_id'), 'pengajuan_diputus_at' => now(), 'pengajuan_catatan' => mb_substr($alasan, 0, 500)]);
            // tiket yang sempat ditautkan belum benar-benar tertangani
            $tiket = Tiket::where('work_order_id', $segar->id)->whereIn('status', array_merge(Tiket::AKTIF, ['selesai']))
                ->update(['status' => 'terbuka', 'work_order_id' => null, 'updated_at' => now()]);
            if ($laporan) {
                $laporan->update(['status' => self::LAPORAN_DITUTUP]);
                Reimburse::where('laporan_id', $laporan->id)->where('status', 'diajukan')->update(['status' => 'ditolak',
                    'catatan_admin' => mb_substr('Work order ' . $segar->nomor . ' ditolak', 0, 255), 'diproses_oleh' => (string) session('user_id'), 'diproses_pada' => now()]);
            }
            // catatan garansi / disiplin yang lahir dari WO ini gugur (juga milik teknisi WO sebelumnya)
            if (DisiplinWorkOrder::siap()) {
                WorkOrderCatatan::where(fn ($q) => $q->where('work_order_id', $segar->id)->orWhere('referensi_wo_id', $segar->id))->where('status', '!=', 'dikecualikan')
                    ->update(['status' => 'dikecualikan', 'diputus_oleh' => session('user_id'), 'diputus_at' => now(), 'catatan_admin' => 'WO ajuan ' . $segar->nomor . ' ditolak.', 'updated_at' => now()]);
            }
            AlurWorkOrder::catat($segar, 'tolak_ajuan', $dari, 'dibatalkan', 'Ajuan ditolak admin: ' . $alasan . ($tiket ? " ({$tiket} tiket dibuka kembali)" : ''));
            $wo->setRawAttributes($segar->getAttributes(), true);

            return $laporan;
        });
        Audit::catat('work_order.ajuan_tolak', $wo, null, $wo->nomor . ' (diajukan teknisi) ditolak: ' . $alasan, ['status' => $dari, 'pengajuan' => self::MENUNGGU],
            ['status' => 'dibatalkan', 'pengajuan' => self::DITOLAK, 'laporan_id' => $laporan?->id]);
        $tim = $wo->penugasan()->pluck('user_id')->all();
        if ($laporan) {
            $tim[] = (int) $laporan->user_id;
        }
        AlurWorkOrder::kabari($wo, array_unique($tim), '❌ Work order ajuan DITOLAK admin' . ($laporan ? ', laporan #' . $laporan->id . ' ditutup' : '') . ".\nAlasan: " . $alasan);
        PusatNotifikasi::catat($tim, 'wo', 'Work order ajuan ' . $wo->nomor . ' ditolak', 'Alasan: ' . $alasan, route('tugas.show', $wo->id));
    }

    /** Laporan dihapus teknisi: WO boleh dibuatkan laporan lagi (kalau tidak, WO-nya buntu karena laporan wajib dari WO). */
    public static function lepasLaporan(int $laporanId): void
    {
        try {
            if (! self::siap()) {
                return;
            }
            foreach (WorkOrder::where('laporan_kerja_id', $laporanId)->get() as $wo) {
                if (self::aktif() || self::ajuan($wo)) {
                    $wo->update(['laporan_kerja_id' => null]);
                    AlurWorkOrder::catat($wo, 'hapus_laporan', $wo->status, $wo->status, 'Laporan kerja #' . $laporanId . ' dihapus teknisi.');
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Lepas laporan ' . $laporanId . ' dari WO gagal: ' . $e->getMessage());
        }
    }

    /** Laporan pengganti yang sedang disimpan mengambil WO-nya; false = WO sudah punya laporan (klik ganda). */
    public static function klaimWo(WorkOrder $wo, int $laporanId): bool
    {
        return WorkOrder::whereKey($wo->id)->whereNull('laporan_kerja_id')->update(['laporan_kerja_id' => $laporanId, 'updated_at' => now()]) === 1;
    }

    /** Tujuan & teks tombol "buat laporan" di portal teknisi sesuai aturan yang berlaku. @return array{url: string, teks: string, ikon: string} */
    public static function tombol(): array
    {
        return self::aktif() ? ['url' => route('tugas.ajukan'), 'teks' => 'Ajukan WO', 'ikon' => 'bx-plus-circle']
            : ['url' => route('laporan.create'), 'teks' => 'Buat laporan', 'ikon' => 'bx-plus-circle'];
    }

    public static function lencana(?WorkOrder $wo): string
    {
        if (! self::ajuan($wo) || ! isset(self::LABEL[$wo->pengajuan])) {
            return '';
        }
        [$teks, $warna] = self::LABEL[$wo->pengajuan];

        return '<span class="badge text-wrap text-start lh-sm ' . $warna . '">' . e($teks) . '</span>';
    }
}
