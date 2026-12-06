<?php

namespace App\Services;

use App\Models\GangguanJaringan;
use App\Models\GangguanPengecualian;
use App\Models\Tiket;
use App\Models\WorkOrder;
use App\Services\Billing\BillingClient;
use App\Services\Billing\BillingTidakTersedia;
use App\Models\User;
use App\Services\Kpi\PengaturanKpi;
use App\Services\Kpi\SkemaKpi;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Pemantau gangguan jaringan: menyalin hasil monitoring Billing (API network/monitoring) ke daftar gangguan.
 *
 * Billing (jadwal network:health) yang memeriksa router MikroTik, menentukan client down setelah masa tenggang,
 * sejak kapan down, router yang tidak merespons, dan dugaan gangguan massal. Web teknisi TIDAK menilai sendiri:
 * down_at = down_since / started_at dari Billing, pulih = tidak lagi down di Billing. Bila data Billing basi (stale),
 * tidak ada yang dibuat / ditutup. Pelanggan di router yang down tidak ditutup sampai routernya pulih.
 * Web teknisi hanya MEMBACA Billing; daftar gangguan di sini dipakai untuk tindakan operator dan KPI.
 *
 * Tahap 5: pelanggan yang dikecualikan (layanan suspend / terisolir, profile / paket tertentu, pengecualian di muka
 * "sengaja dimatikan / tidak di rumah s/d tanggal") tidak dibuatkan gangguan baru; gangguan terbuka yang belum ditindak
 * ditandai "dikecualikan" (tanpa pelaku, tidak masuk KPI). Bila pengecualian berakhir dan pelanggan masih down,
 * gangguan lama diakhiri dan gangguan baru dibuat sehingga operator menindaknya lagi.
 */
class PantauJaringan
{
    private const KUNCI_TERAKHIR = 'fsm:pantau:terakhir';

    /** Keadaan monitoring Billing terakhir (data basi, dugaan gangguan massal per desa / router) untuk halaman Gangguan. */
    public const KUNCI_BILLING = 'fsm:pantau:billing';

    /** Catatan gangguan terbuka yang ditutup karena Billing tidak memantau layanannya lagi (suspend / isolir / arsip). */
    public const CATATAN_TIDAK_DIPANTAU = 'Tidak dipantau lagi oleh Billing (suspend / isolir / layanan nonaktif)';

    /** Waktu dari Billing (ISO UTC) ke zona waktu aplikasi, supaya tersimpan di DB sebagai jam WIB. */
    private static function waktuBilling(?string $t): ?Carbon
    {
        return $t ? Carbon::parse($t)->setTimezone(config('app.timezone')) : null;
    }

    /**
     * Satu putaran: salin hasil monitoring Billing (API network/monitoring) ke daftar gangguan, supaya operator bisa
     * menindaknya (tiket / WO / sengaja / jadwal) dan KPI-nya dinilai. Billing yang memutuskan router / pelanggan down
     * dan sejak kapan (masa tenggang, router tidak merespons); web teknisi tidak menilai sendiri.
     * Dipanggil scheduler tiap 5 menit, atau tombol "Periksa sekarang".
     */
    public static function jalankan(): array
    {
        $ringkas = ['baru' => 0, 'pulih' => 0, 'router_down' => 0, 'router_pulih' => 0, 'dilewati' => 0, 'berakhir' => 0, 'tidak_dipantau' => 0,
            'basi' => false, 'error' => null];
        $billing = app(BillingClient::class);
        if (! $billing->siap()) {
            return ['error' => 'API Billing belum diatur.'] + $ringkas;
        }
        $kunci = Cache::lock('fsm:pantau:jalan', 120);
        if (! $kunci->get()) {
            return ['error' => 'Pemantauan sedang berjalan.'] + $ringkas;
        }
        try {
            $mon = $billing->ringkasanMonitoring();
            $aturan = self::aturanKecuali();
            $down = $tidakDipantau = [];
            if (! $mon['stale']) {
                $down = $billing->klienMonitoring('down');
                $tidakDipantau = collect($billing->klienMonitoring('not_monitored'))->keyBy('service_id')->all();
                if ($down && ($aturan['profile'] || $aturan['paket'])) {
                    // aturan pengecualian profile / paket (Pengaturan KPI): datanya ada di pemetaan PPPoE Billing
                    $info = collect($billing->layananOffline())->keyBy('service_id');
                    $down = array_map(fn ($o) => $o + array_intersect_key($info->get($o['service_id'], []), array_flip(['profile', 'profile_asal', 'paket'])), $down);
                }
            }
        } catch (BillingTidakTersedia $e) {
            $kunci->release();
            Log::warning('Pemantau jaringan: ' . $e->getMessage());

            return ['error' => $e->getMessage()] + $ringkas; // Billing mati / belum punya API monitoring: tidak ada yang diubah
        }

        try {
            $sekarang = now();
            Cache::put(self::KUNCI_BILLING, [
                'stale' => $mon['stale'],
                'last_checked_at' => self::waktuBilling($mon['last_checked_at'])?->toIso8601String(),
                'area' => array_map(fn ($a) => ['sejak' => self::waktuBilling($a['sejak'])?->toIso8601String()] + $a, $mon['area']),
            ], now()->addHour());

            if ($mon['stale']) {
                // Data monitoring Billing basi (network:health berhenti): status belum pasti, tidak ada yang dibuat / ditutup.
                $ringkas['basi'] = true;
                Cache::forever(self::KUNCI_TERAKHIR, $sekarang->toIso8601String());

                return $ringkas; // kunci dilepas di finally
            }

            $routerDown = collect($mon['router']);
            $notifRouter = [];
            $baruPerRouter = [];

            DB::transaction(function () use ($routerDown, $down, $tidakDipantau, $sekarang, $aturan, &$ringkas, &$notifRouter, &$baruPerRouter) {
                // 1. gangguan router: gangguan router terbuka di Billing
                $bukaRouter = GangguanJaringan::where('jenis', 'router')->where('status', 'down')->get()->keyBy('router_id');
                foreach ($routerDown as $id => $r) {
                    if ($g = $bukaRouter->pull($id)) {
                        $g->update(['terlihat_at' => $sekarang]);
                    } else {
                        $g = GangguanJaringan::create([
                            'jenis' => 'router', 'router_id' => $id, 'router_nama' => $r['nama'], 'nama' => $r['nama'],
                            'down_at' => self::waktuBilling($r['sejak']) ?? $sekarang,
                            'terlihat_at' => $sekarang, 'status' => 'down',
                        ]);
                        $ringkas['router_down']++;
                        $notifRouter[] = $g;
                    }
                }
                foreach ($bukaRouter as $g) { // gangguan router di Billing sudah selesai
                    $g->update(['status' => 'pulih', 'up_at' => $sekarang]);
                    $ringkas['router_pulih']++;
                }

                // 2. gangguan pelanggan: client "down" di Billing (pelanggan di router yang down berstatus "unknown", tidak ikut)
                $sekarangOff = collect($down)->keyBy('service_id');
                $buka = GangguanJaringan::where('jenis', 'pelanggan')->where('status', 'down')->get()->keyBy('billing_service_id');
                foreach ($sekarangOff as $sid => $o) {
                    $kec = self::alasanKecuali($o, $aturan);
                    if ($kec) {
                        $ringkas['dilewati']++;
                    }
                    if ($g = $buka->pull($sid)) {
                        $isi = ['terlihat_at' => $sekarang];
                        if ($kec && ! $g->tindakan) {
                            $isi += ['tindakan' => 'dikecualikan', 'tindakan_at' => $sekarang, 'tindakan_oleh' => null,
                                'tindakan_catatan' => mb_substr($kec['alasan'], 0, 500)] + ($kec['id'] ? ['pengecualian_id' => $kec['id']] : []);
                        } elseif (! $kec && self::pengecualianBerakhir($g)) {
                            // pengecualian sudah berakhir / dicabut tetapi pelanggan masih down: operator perlu menindak lagi
                            $g->update(['status' => 'berakhir', 'up_at' => $sekarang, 'terlihat_at' => $sekarang]);
                            $ringkas['berakhir']++;
                            $g = null;
                        }
                        if ($g) {
                            $g->update($isi);
                            continue;
                        }
                    } elseif ($kec) {
                        continue; // dikecualikan: tidak dicatat sebagai gangguan
                    }
                    $g = GangguanJaringan::create([
                        'jenis' => 'pelanggan', 'billing_service_id' => $sid, 'router_id' => $o['router_id'], 'router_nama' => $o['router_nama'],
                        'customer_code' => $o['kode'] ? strtoupper($o['kode']) : null, 'nama' => $o['nama'], 'pppoe' => $o['pppoe'],
                        'down_at' => self::waktuBilling($o['sejak']) ?? $sekarang, 'terlihat_at' => $sekarang, 'status' => 'down',
                    ]);
                    self::tautkanTiketTerbuka($g);
                    $ringkas['baru']++;
                    $baruPerRouter[$o['router_nama'] ?? '-'][] = $g;
                }
                foreach ($buka as $g) {
                    if ($g->router_id && $routerDown->has($g->router_id)) {
                        continue; // routernya down di Billing: status pelanggan belum pasti
                    }
                    if (isset($tidakDipantau[$g->billing_service_id])) {
                        // suspend / isolir / pelanggan diarsip / secret disabled di Billing: bukan pulih, tidak dipantau lagi
                        $g->update(['status' => 'berakhir', 'up_at' => $sekarang] + ($g->tindakan ? [] : [
                            'tindakan' => 'dikecualikan', 'tindakan_at' => $sekarang, 'tindakan_oleh' => null, 'tindakan_catatan' => self::CATATAN_TIDAK_DIPANTAU,
                        ]));
                        $ringkas['tidak_dipantau']++;
                        continue;
                    }
                    $g->update(['status' => 'pulih', 'up_at' => $sekarang]);
                    $ringkas['pulih']++;
                }
            });
            Cache::forever(self::KUNCI_TERAKHIR, $sekarang->toIso8601String());
            self::kabari($notifRouter, $baruPerRouter);
        } catch (\Throwable $e) {
            Log::error('Pemantau jaringan gagal: ' . $e->getMessage());
            $ringkas['error'] = 'Pemantauan gagal: ' . $e->getMessage();
        } finally {
            $kunci->release();
        }

        return $ringkas;
    }

    /** Waktu pemantauan terakhir berhasil. */
    public static function terakhir(): ?Carbon
    {
        $t = Cache::get(self::KUNCI_TERAKHIR);

        return $t ? Carbon::parse($t) : null;
    }

    /** Dipanggil saat halaman Gangguan dibuka: jalankan bila scheduler belum jalan > 5 menit. */
    public static function jalankanBilaPerlu(): void
    {
        $t = self::terakhir();
        if (! $t || $t->lt(now()->subMinutes(5))) {
            try {
                self::jalankan();
            } catch (\Throwable $e) {
                Log::warning('Pemantau jaringan (halaman): ' . $e->getMessage());
            }
        }
    }

    /** Aturan pengecualian saat ini. Gagal membaca = tanpa pengecualian tambahan (perilaku lama). */
    public static function aturanKecuali(): array
    {
        $aturan = ['isolir' => true, 'profile' => [], 'paket' => [], 'pengecualian' => []];
        try {
            $aturan['isolir'] = (string) PengaturanKpi::get('kpi_pantau_kecuali_suspend') !== '0';
            $aturan['profile'] = PengaturanKpi::daftar('kpi_pantau_kecuali_profile');
            $aturan['paket'] = PengaturanKpi::daftar('kpi_pantau_kecuali_paket');
            $aturan['pengecualian'] = GangguanPengecualian::aktif()->orderByDesc('id')->get()
                ->groupBy(fn ($p) => strtoupper(trim($p->customer_code)))->map->first()->all();
        } catch (\Throwable $e) {
            Log::info('Aturan pengecualian gangguan belum siap: ' . $e->getMessage());
        }

        return $aturan;
    }

    /**
     * Alasan satu layanan offline tidak dicatat sebagai gangguan, atau null.
     *
     * @return array{alasan: string, id: ?int}|null
     */
    public static function alasanKecuali(array $o, array $aturan): ?array
    {
        $status = $o['status_layanan'] ?? null;
        if ($status !== null && $status !== 'active') {
            return ['alasan' => 'Layanan berstatus ' . $status . ' di Billing', 'id' => null]; // dulu tidak pernah diambil
        }
        if ($aturan['isolir'] && ($o['state'] ?? null) === 'isolated') {
            return ['alasan' => 'Terisolir / suspend di Billing', 'id' => null];
        }
        if ($aturan['profile']) {
            foreach ([$o['profile'] ?? null, $o['profile_asal'] ?? null] as $pr) {
                if ($pr !== null && in_array(mb_strtolower(trim($pr)), $aturan['profile'], true)) {
                    return ['alasan' => 'Profile PPP ' . $pr . ' dikecualikan', 'id' => null];
                }
            }
        }
        if ($aturan['paket'] && ($o['paket'] ?? null) !== null && in_array(mb_strtolower(trim($o['paket'])), $aturan['paket'], true)) {
            return ['alasan' => 'Paket ' . $o['paket'] . ' dikecualikan', 'id' => null];
        }
        $kode = strtoupper(trim((string) ($o['kode'] ?? '')));
        if ($kode !== '' && isset($aturan['pengecualian'][$kode])) {
            $p = $aturan['pengecualian'][$kode];

            return ['alasan' => $p->label(), 'id' => $p->id];
        }

        return null;
    }

    /** Gangguan yang dulu ditutup oleh pengecualian (otomatis, atau "sengaja s/d tanggal"), dan pengecualiannya kini tidak berlaku. */
    private static function pengecualianBerakhir(GangguanJaringan $g): bool
    {
        return $g->tindakan === 'dikecualikan' || ($g->tindakan === 'sengaja' && $g->pengecualian_id);
    }

    /**
     * Tambah pengecualian di muka untuk satu pelanggan. Gangguan terbuka yang belum ditindak langsung ditandai dikecualikan.
     */
    public static function tambahPengecualian(array $data): GangguanPengecualian
    {
        $kode = strtoupper(trim((string) ($data['customer_code'] ?? '')));
        if ($kode === '' || ! preg_match('/^[A-Z0-9_-]{1,30}$/', $kode)) {
            throw new InvalidArgumentException('Kode pelanggan tidak valid.');
        }
        $alasan = trim((string) ($data['alasan'] ?? ''));
        if ($alasan === '') {
            throw new InvalidArgumentException('Alasan pengecualian wajib diisi.');
        }
        $mulai = ! empty($data['mulai_at']) ? Carbon::parse($data['mulai_at']) : now();
        $sampai = ! empty($data['sampai_at']) ? Carbon::parse($data['sampai_at']) : null;
        if ($sampai && $sampai->lte($mulai)) {
            throw new InvalidArgumentException('Tanggal "sampai" harus setelah tanggal mulai.');
        }
        $nama = $data['nama'] ?? GangguanJaringan::where('customer_code', $kode)->orderByDesc('id')->value('nama');
        $p = GangguanPengecualian::create([
            'customer_code' => $kode, 'nama' => $nama ? mb_substr($nama, 0, 255) : null,
            'jenis' => array_key_exists($data['jenis'] ?? '', GangguanPengecualian::JENIS) ? $data['jenis'] : 'sengaja',
            'alasan' => mb_substr($alasan, 0, 500), 'mulai_at' => $mulai, 'sampai_at' => $sampai,
            'dibuat_oleh' => session('user_id'), 'dibuat_nama' => session('user_name'),
        ]);
        if ($mulai->lte(now())) {
            GangguanJaringan::where('jenis', 'pelanggan')->where('customer_code', $kode)->where('status', 'down')->whereNull('tindakan')
                ->update(['tindakan' => 'dikecualikan', 'tindakan_at' => now(), 'tindakan_oleh' => null,
                    'tindakan_catatan' => mb_substr($p->label(), 0, 500), 'pengecualian_id' => $p->id]);
        }
        Audit::catat('gangguan.pengecualian', $p, null, 'Pengecualian gangguan ' . $kode . ($nama ? ' (' . $nama . ')' : '') . ': ' . $p->label(), null, $p->only(['customer_code', 'jenis', 'alasan', 'mulai_at', 'sampai_at']));

        return $p;
    }

    public static function cabutPengecualian(GangguanPengecualian $p): void
    {
        if ($p->dicabut_at) {
            throw new InvalidArgumentException('Pengecualian sudah dicabut.');
        }
        $p->update(['dicabut_at' => now(), 'dicabut_oleh' => session('user_id')]);
        Audit::catat('gangguan.pengecualian_cabut', $p, null, 'Pengecualian gangguan ' . $p->customer_code . ' dicabut: ' . $p->label());
    }

    /**
     * Tiket / WO baru untuk pelanggan ini dianggap tindakan operator atas gangguan yang sedang terbuka.
     * Aman dipanggil dari mana saja: gagal tidak menggagalkan pembuatan tiket / WO.
     */
    public static function tautkanKode(array $kode, string $tindakan, ?int $tiketId, ?int $woId): int
    {
        try {
            $kode = array_values(array_filter(array_map(fn ($k) => strtoupper(trim((string) $k)), $kode)));
            if (! $kode) {
                return 0;
            }
            $q = GangguanJaringan::where('jenis', 'pelanggan')->whereIn('customer_code', $kode)
                ->where(fn ($q) => $q->where('status', 'down')->orWhere('up_at', '>=', now()->subHour()));
            $jumlah = 0;
            foreach ($q->get() as $g) {
                $isi = array_filter(['tiket_id' => $g->tiket_id ?? $tiketId, 'work_order_id' => $g->work_order_id ?? $woId]);
                if (! $g->tindakan) {
                    $isi += ['tindakan' => $tindakan, 'tindakan_at' => now(), 'tindakan_oleh' => session('user_id')];
                }
                $g->update($isi);
                $jumlah++;
            }

            return $jumlah;
        } catch (\Throwable $e) {
            Log::warning('Tautkan gangguan gagal: ' . $e->getMessage());

            return 0;
        }
    }

    /** Tiket yang dibuat sebelum gangguan terdeteksi (pelanggan menelepon duluan) = sudah ditindak. */
    private static function tautkanTiketTerbuka(GangguanJaringan $g): void
    {
        if (! $g->customer_code) {
            return;
        }
        $t = Tiket::whereIn('status', Tiket::AKTIF)->where('pelanggan->kode', $g->customer_code)->orderByDesc('id')->first();
        if ($t) {
            $g->update(['tindakan' => $t->work_order_id ? 'work_order' : 'tiket', 'tindakan_at' => $g->down_at, 'tindakan_oleh' => $t->dibuat_oleh,
                'tiket_id' => $t->id, 'work_order_id' => $t->work_order_id, 'tindakan_catatan' => 'Tiket sudah ada sebelum terdeteksi']);
        }
    }

    /**
     * Tindakan operator dari halaman Gangguan untuk beberapa baris sekaligus.
     * aksi: bukan_gangguan (catatan wajib) | tautkan_wo (work_order_id) | buat_tiket.
     */
    public static function tindak(Collection $baris, string $aksi, array $data = []): int
    {
        // Gangguan yang ditandai "bukan gangguan" tetapi masih down boleh ditindaklanjuti jadi tiket / WO
        // (mis. pelanggan tadinya tidak bisa dihubungi). Tindakan lain tetap hanya untuk yang belum ditindak.
        $tindakLanjut = in_array($aksi, ['buat_tiket', 'tautkan_wo'], true);
        $dipilih = $baris;
        $baris = $baris->filter(fn ($g) => ! $g->tindakan || ($tindakLanjut && $g->bisaDitindakLanjut()));
        if ($baris->isEmpty()) {
            throw new InvalidArgumentException($dipilih->contains(fn ($g) => $g->bisaDitindakLanjut())
                ? 'Gangguan yang sudah ditandai "bukan gangguan" hanya bisa dibuatkan tiket atau ditautkan ke work order.'
                : 'Gangguan yang dipilih sudah ditindak.');
        }
        $oleh = session('user_id');
        $catatan = trim((string) ($data['catatan'] ?? ''));
        $lanjutan = $baris->filter(fn ($g) => $g->tindakan === 'bukan_gangguan');

        if ($aksi === 'bukan_gangguan') {
            if ($catatan === '') {
                throw new InvalidArgumentException('Tulis alasannya (mis. pelanggan mematikan modem, listrik padam).');
            }
            foreach ($baris as $g) {
                $g->update(['tindakan' => 'bukan_gangguan', 'tindakan_at' => now(), 'tindakan_oleh' => $oleh, 'tindakan_catatan' => mb_substr($catatan, 0, 500)]);
            }
            Audit::catat('gangguan.bukan', 'GangguanJaringan', null, $baris->count() . ' gangguan ditandai bukan gangguan: ' . $catatan);

            return $baris->count();
        }

        if ($aksi === 'sengaja') {
            if ($catatan === '') {
                throw new InvalidArgumentException('Tulis alasan pelanggan sengaja dimatikan (mis. pindah rumah sementara, renovasi).');
            }
            $sampai = ! empty($data['sampai_at']) ? Carbon::parse($data['sampai_at']) : null;
            if ($sampai && $sampai->lte(now())) {
                throw new InvalidArgumentException('Tanggal "sampai" harus di masa depan.');
            }
            if ($sampai && $sampai->gt(now()->addDays(90))) {
                throw new InvalidArgumentException('Pengecualian paling lama 90 hari.');
            }
            $n = 0;
            foreach ($baris->where('jenis', 'pelanggan') as $g) {
                $isi = ['tindakan' => 'sengaja', 'tindakan_at' => now(), 'tindakan_oleh' => $oleh, 'tindakan_catatan' => mb_substr($catatan, 0, 500)];
                if ($sampai && $g->customer_code) {
                    $p = GangguanPengecualian::create([
                        'customer_code' => strtoupper($g->customer_code), 'nama' => $g->nama, 'jenis' => 'sengaja',
                        'alasan' => mb_substr($catatan, 0, 500), 'mulai_at' => now(), 'sampai_at' => $sampai,
                        'dibuat_oleh' => $oleh, 'dibuat_nama' => session('user_name'),
                    ]);
                    $isi['pengecualian_id'] = $p->id;
                }
                $g->update($isi);
                $n++;
            }
            if ($n === 0) {
                throw new InvalidArgumentException('"Sengaja dimatikan" hanya untuk gangguan pelanggan.');
            }
            Audit::catat('gangguan.sengaja', 'GangguanJaringan', null, $n . ' gangguan ditandai sengaja dimatikan'
                . ($sampai ? ' s/d ' . $sampai->format('d-m-Y H:i') : '') . ': ' . $catatan);

            return $n;
        }

        if ($aksi === 'jadwalkan') {
            if ($catatan === '') {
                throw new InvalidArgumentException('Tulis alasan dijadwalkan (mis. pelanggan tidak di rumah sampai sore).');
            }
            $jadwal = ! empty($data['jadwal_at']) ? Carbon::parse($data['jadwal_at']) : null;
            if (! $jadwal || $jadwal->lte(now())) {
                throw new InvalidArgumentException('Isi tanggal & jam tindak lanjut di masa depan.');
            }
            if ($jadwal->gt(now()->addDays(30))) {
                throw new InvalidArgumentException('Jadwal tindak lanjut paling lama 30 hari. Untuk lebih lama gunakan "sengaja dimatikan s/d".');
            }
            $n = 0;
            foreach ($baris->where('jenis', 'pelanggan') as $g) {
                $g->update(['jadwal_at' => $jadwal, 'jadwal_alasan' => mb_substr($catatan, 0, 500), 'diingatkan_at' => null,
                    'respon_at' => $g->respon_at ?? now(), 'respon_oleh' => $g->respon_oleh ?? $oleh]);
                $n++;
            }
            if ($n === 0) {
                throw new InvalidArgumentException('Penjadwalan hanya untuk gangguan pelanggan.');
            }
            Audit::catat('gangguan.jadwal', 'GangguanJaringan', null, $n . ' gangguan dijadwalkan tindak lanjut ' . $jadwal->format('d-m-Y H:i') . ': ' . $catatan);

            return $n;
        }

        if ($aksi === 'tautkan_wo') {
            $wo = WorkOrder::whereIn('status', WorkOrder::AKTIF)->find((int) ($data['work_order_id'] ?? 0));
            if (! $wo) {
                throw new InvalidArgumentException('Pilih work order yang masih berjalan.');
            }
            self::siapkanTindakLanjut($lanjutan, $oleh);
            foreach ($baris as $g) {
                $g->update(['tindakan' => 'work_order', 'tindakan_at' => now(), 'tindakan_oleh' => $oleh, 'work_order_id' => $wo->id,
                    'tindakan_catatan' => trim(($g->tindakan_catatan ? $g->tindakan_catatan . "\n" : '') . $catatan) ?: null]);
            }
            AlurWorkOrder::catat($wo, 'tautkan_gangguan', $wo->status, $wo->status, $baris->count() . ' gangguan jaringan ditautkan');
            Audit::catat('gangguan.tautkan_wo', $wo, null, $wo->nomor . ': ' . $baris->count() . ' gangguan jaringan');

            return $baris->count();
        }

        if ($aksi === 'buat_tiket') {
            if ($baris->where('jenis', 'pelanggan')->isNotEmpty()) {
                self::siapkanTindakLanjut($lanjutan->where('jenis', 'pelanggan'), $oleh);
            }
            $billing = app(BillingClient::class);
            $dibuat = 0;
            foreach ($baris->where('jenis', 'pelanggan') as $g) {
                $p = null;
                try {
                    $p = $g->customer_code ? $billing->pelanggan($g->customer_code) : null;
                } catch (BillingTidakTersedia $e) {
                    $p = null;
                }
                $snapshot = $p ? BillingClient::snapshot($p) : ['nama' => $g->nama, 'kode' => $g->customer_code, 'diambil_at' => now()->toIso8601String()];
                $tiket = DB::transaction(fn () => Tiket::create([
                    'nomor' => AlurWorkOrder::nomorBaru('TKT', Tiket::class),
                    'billing_customer_id' => $p['id'] ?? null,
                    'pelanggan' => $snapshot,
                    'pelanggan_manual' => ! $p,
                    'desa' => $snapshot['desa'] ?? null,
                    'kanal' => 'pemantau',
                    'kategori' => 'mati',
                    'keluhan' => 'Terdeteksi offline (PPPoE ' . ($g->pppoe ?? '-') . ', router ' . ($g->router_nama ?? '-') . ') sejak '
                        . $g->down_at->format('d-m-Y H:i') . '.' . ($catatan ? "\n" . $catatan : ''),
                    'status' => 'terbuka',
                    'dibuat_oleh' => $oleh,
                    'dibuat_nama' => session('user_name'),
                ]));
                $g->update(['tindakan' => 'tiket', 'tindakan_at' => now(), 'tindakan_oleh' => $oleh, 'tiket_id' => $tiket->id]);
                Audit::catat('tiket.buat', $tiket, null, $tiket->nomor . ' dari pemantau jaringan · ' . $g->sasaran());
                PrioritasWorkOrder::cekTiketMassal($tiket->desa);
                $dibuat++;
            }
            if ($dibuat === 0) {
                throw new InvalidArgumentException('Tiket hanya bisa dibuat untuk gangguan pelanggan. Untuk router, tautkan ke work order.');
            }

            return $dibuat;
        }

        throw new InvalidArgumentException('Tindakan tidak dikenal.');
    }

    /**
     * Gangguan "bukan gangguan" yang ditindaklanjuti: waktu tanggap pertama (KPI operator) tetap saat ditandai
     * bukan gangguan (disimpan ke respon_at bila belum ada), dan alasan sebelumnya disimpan di catatan.
     */
    private static function siapkanTindakLanjut(Collection $baris, $oleh): void
    {
        foreach ($baris as $g) {
            $riwayat = 'Sebelumnya bukan gangguan (' . $g->tindakan_at?->format('d-m H:i') . ')' . ($g->tindakan_catatan ? ': ' . $g->tindakan_catatan : '');
            $g->update([
                'respon_at' => $g->respon_at ?? $g->tindakan_at,
                'respon_oleh' => $g->respon_oleh ?? $g->tindakan_oleh,
                'tindakan_catatan' => mb_substr($riwayat, 0, 500),
            ]);
            Audit::catat('gangguan.tindak_lanjut', 'GangguanJaringan', null, $g->sasaran() . ': ' . $riwayat . ' → ditindaklanjuti');
        }
    }

    /**
     * Notifikasi Telegram (Tahap 5b), digabung satu pesan per putaran agar tidak banjir:
     *  - gangguan baru, router tidak terpantau, dan gangguan yang jadwal tindak lanjutnya tiba → operator piket yang sedang
     *    bekerja (JadwalKerja). Bila tidak ada yang sedang bekerja / hari off: ke semua operator piket + admin, dengan catatan bonus KPI.
     *  - pengingat sekali per gangguan saat belum ditindak dan waktu kerja operator sudah mencapai kpi_notif_ingat_persen % target.
     *  - admin tetap menerima pesan router / gangguan massal seperti sebelumnya.
     * kpi_notif_gangguan = 0 mematikan notifikasi operator (perilaku lama: hanya admin).
     */
    private static function kabari(array $router, array $baruPerRouter): void
    {
        $p = PengaturanKpi::semua();
        $aktif = (string) ($p['kpi_notif_gangguan'] ?? '1') !== '0';
        $luar = false;
        try {
            if ($aktif) {
                JadwalKerja::reset();
                $piket = self::operatorPiket();
                $bertugas = JadwalKerja::bertugas($piket);
                $luar = ! $bertugas;
                $penerima = $bertugas ?: $piket;

                $baru = collect($baruPerRouter)->flatten(1)->filter(fn ($g) => ! $g->tindakan)->values();
                $routerBaru = collect($router);
                $jadwalTiba = GangguanJaringan::where('status', 'down')->whereNull('tindakan')->whereNotNull('jadwal_at')->where('jadwal_at', '<=', now())
                    ->where(fn ($w) => $w->whereNull('dikabari_at')->orWhereColumn('dikabari_at', '<', 'jadwal_at'))->orderBy('jadwal_at')->get();
                if ($baru->isNotEmpty() || $routerBaru->isNotEmpty() || $jadwalTiba->isNotEmpty()) {
                    $pesan = self::pesanBaru($routerBaru, $baru, $jadwalTiba, $luar, max(2, (int) $p['kpi_pantau_massal']));
                    self::kirimKe($penerima, $pesan);
                    if ($luar) {
                        PrioritasWorkOrder::kirimKeAdmin($pesan);
                    }
                    GangguanJaringan::whereIn('id', $baru->pluck('id')->merge($routerBaru->pluck('id'))->merge($jadwalTiba->pluck('id')))->update(['dikabari_at' => now()]);
                }

                $ingat = self::perluDiingatkan($piket, $p);
                if ($ingat) {
                    $target = (int) $p['kpi_op_target_gangguan'];
                    $pesan = '⏰ Pengingat: ' . count($ingat) . " gangguan belum ditindak (batas {$target} menit jam kerja)\n"
                        . collect($ingat)->take(10)->map(fn ($x) => '• ' . $x[0]->sasaran() . ' · sudah ' . $x[1] . ' mnt')->implode("\n")
                        . (count($ingat) > 10 ? "\n…dan " . (count($ingat) - 10) . ' lainnya' : '')
                        . "\nBuatkan tiket / WO, tandai sengaja / bukan gangguan, atau jadwalkan.\n" . route('gangguan.index');
                    self::kirimKe($penerima, $pesan);
                    if ($luar) {
                        PrioritasWorkOrder::kirimKeAdmin($pesan);
                    }
                    GangguanJaringan::whereIn('id', collect($ingat)->map(fn ($x) => $x[0]->id))->update(['diingatkan_at' => now()]);
                }
            }
        } catch (\Throwable $e) {
            Log::info('Notifikasi operator gangguan gagal: ' . $e->getMessage());
        }

        if ($aktif && $luar) {
            return; // admin sudah menerima ringkasan lengkap di atas
        }
        try {
            foreach ($router as $g) {
                PrioritasWorkOrder::kirimKeAdmin("🚨 Router {$g->router_nama} tidak terpantau sejak " . $g->down_at->format('d-m H:i')
                    . "\nPelanggan di router ini kemungkinan ikut terdampak.\n" . route('gangguan.index'));
            }
            $ambang = max(2, (int) $p['kpi_pantau_massal']);
            foreach ($baruPerRouter as $nama => $daftar) {
                if (count($daftar) >= $ambang) {
                    PrioritasWorkOrder::kirimKeAdmin('⚠️ ' . count($daftar) . " pelanggan baru offline di router {$nama}\n"
                        . collect($daftar)->take(5)->map(fn ($g) => '• ' . $g->sasaran())->implode("\n")
                        . "\nSegera buat tiket / work order atau tandai bukan gangguan.\n" . route('gangguan.index'));
                }
            }
        } catch (\Throwable $e) {
            Log::info('Notifikasi gangguan gagal: ' . $e->getMessage());
        }
    }

    /** Pengguna yang skema KPI-nya memuat tugas kantor (operator piket). */
    public static function operatorPiket(): array
    {
        try {
            return collect(SkemaKpi::peta())->filter(fn ($x) => in_array('kantor', SkemaKpi::keluarga($x['skema']), true))->keys()->map(fn ($x) => (int) $x)->all();
        } catch (\Throwable $e) {
            return [];
        }
    }

    private static function pesanBaru(Collection $router, Collection $baru, Collection $jadwalTiba, bool $luar, int $ambang): string
    {
        $baris = ['🔴 Gangguan jaringan: ' . ($router->count() ? $router->count() . ' router, ' : '') . $baru->count() . ' pelanggan baru down'
            . ($jadwalTiba->count() ? ', ' . $jadwalTiba->count() . ' jadwal tindak lanjut tiba' : '')];
        if ($luar) {
            $baris[] = '🌙 Tidak ada operator yang sedang shift / hari off. Yang menangani sekarang mendapat bonus KPI di luar jam kerja.';
        }
        foreach ($router as $g) {
            $baris[] = '🚨 Router ' . $g->router_nama . ' tidak terpantau sejak ' . $g->down_at->format('d-m H:i');
        }
        $sisa = 12;
        foreach ($baru->groupBy(fn ($g) => $g->router_nama ?? '-') as $nama => $daftar) {
            $baris[] = ($daftar->count() >= $ambang ? '⚠️ MASSAL ' : '📍 ') . 'Router ' . $nama . ': ' . $daftar->count() . ' pelanggan';
            foreach ($daftar->take(max(0, min($sisa, 5))) as $g) {
                $baris[] = '• ' . $g->sasaran() . ' sejak ' . $g->down_at->format('H:i');
                $sisa--;
            }
            if ($daftar->count() > 5 || $sisa <= 0) {
                $baris[] = '  …';
            }
        }
        foreach ($jadwalTiba->take(5) as $g) {
            $baris[] = '📅 Jadwal tiba: ' . $g->sasaran() . ($g->jadwal_alasan ? ' (' . Str::limit($g->jadwal_alasan, 60) . ')' : '');
        }
        $baris[] = 'Tindak: ' . route('gangguan.index');

        return implode("\n", $baris);
    }

    /** Gangguan belum ditindak yang waktu kerja operatornya sudah ≥ persen target: [[gangguan, menit]]. */
    private static function perluDiingatkan(array $piket, array $p): array
    {
        $persen = (int) ($p['kpi_notif_ingat_persen'] ?? 0);
        if ($persen <= 0) {
            return [];
        }
        $batas = (int) ceil((int) $p['kpi_op_target_gangguan'] * $persen / 100);
        $hasil = [];
        $q = GangguanJaringan::where('status', 'down')->whereNull('tindakan')->where('down_at', '>=', now()->subDays(14))
            ->where(fn ($w) => $w->whereNull('jadwal_at')->orWhere('jadwal_at', '<=', now()))
            ->where(fn ($w) => $w->whereNull('diingatkan_at')->orWhereColumn('diingatkan_at', '<', 'jadwal_at'))
            ->orderBy('down_at')->limit(200)->get();
        foreach ($q as $g) {
            $mulai = $g->jadwal_at ?? $g->down_at;
            $menit = JadwalKerja::menitGabungan($piket, $mulai, now());
            if ($menit >= $batas) {
                $hasil[] = [$g, $menit];
            }
        }

        return $hasil;
    }

    private static function kirimKe(array $userIds, string $pesan): void
    {
        if (! $userIds) {
            return;
        }
        $pesan = mb_substr($pesan, 0, 3900);
        foreach (User::whereIn('id', $userIds)->whereNotNull('id_telegram')->where('id_telegram', '!=', '')->pluck('id_telegram')->unique() as $chat) {
            sendMessage($pesan, $chat);
        }
    }
}
