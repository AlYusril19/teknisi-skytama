<?php

namespace App\Services;

use App\Models\AduanMitra;
use App\Models\GangguanJaringan;
use App\Models\LaporanKerja;
use App\Models\Pembayaran;
use App\Models\Reimburse;
use App\Models\Tiket;
use App\Models\WorkOrder;
use App\Models\WorkOrderJadwalUlang;
use Illuminate\Support\Facades\Log;

/**
 * C6: kartu "Beranda Kerja" — pekerjaan yang menunggu tindakan, sesuai izin user (docs/RANCANGAN-P1.md §4.4).
 * Tiap kartu hanya dihitung bila user punya izinnya. Hitungan gagal (tabel belum ada dsb.) = kartu disembunyikan.
 * Hanya membaca.
 */
class AntreanKerja
{
    public const SAKLAR_AWAL = 'beranda_kerja_awal';

    /** Beranda Kerja menjadi halaman awal admin setelah login (keputusan owner K-4). */
    public static function jadiHalamanAwal(): bool
    {
        try {
            return (string) PengaturanTagihan::get(self::SAKLAR_AWAL) === '1';
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * @param  string[]|null  $hanya  kunci kartu yang dihitung; null = semua (dipakai App\Services\MenuModul)
     * @return array<int, array{kunci: string, grup: string, judul: string, jumlah: int, ikon: string, warna: string, url: ?string, ket: ?string, daftar: array}>
     */
    public static function kartu(?array $hanya = null): array
    {
        $hasil = [];
        foreach (self::definisi() as $k) {
            if (($hanya !== null && ! in_array($k['kunci'], $hanya, true)) || ! HakAkses::punya($k['izin'])) {
                continue;
            }
            try {
                $isi = ($k['hitung'])();
            } catch (\Throwable $e) {
                Log::info('Beranda Kerja: kartu ' . $k['kunci'] . ' disembunyikan: ' . $e->getMessage());
                continue;
            }
            unset($k['hitung']);
            $hasil[] = $k + $isi + ['ket' => null, 'daftar' => []];
        }

        return $hasil;
    }

    /** Nama dari tabel users lokal saja (tanpa memanggil API Gudang, beranda harus cepat). */
    private static function nama($id): string
    {
        static $cache = [];

        return $cache[(string) $id] ??= (\App\Models\User::whereKey($id)->value('name') ?? 'User #' . $id);
    }

    private static function definisi(): array
    {
        return array_merge([
            ['kunci' => 'tiket_terbuka', 'grup' => 'Pelanggan', 'izin' => 'tiket', 'judul' => 'Tiket belum ditangani', 'ikon' => 'bx-support', 'warna' => 'danger',
                'url' => route('tiket.index', ['status' => 'terbuka']),
                'hitung' => fn () => ['jumlah' => Tiket::where('status', 'terbuka')->count()]],

            ['kunci' => 'gangguan', 'grup' => 'Pelanggan', 'izin' => 'tiket', 'judul' => 'Gangguan belum ditindak', 'ikon' => 'bx-wifi-off', 'warna' => 'danger',
                'url' => route('gangguan.index'),
                // sama dengan badge sidebar
                'hitung' => fn () => ['jumlah' => GangguanJaringan::where('status', 'down')->whereNull('tindakan')
                    ->where(fn ($w) => $w->whereNull('jadwal_at')->orWhere('jadwal_at', '<=', now()))->count()]],

            ['kunci' => 'wo_baru', 'grup' => 'Work order', 'izin' => 'work_order', 'judul' => 'WO belum diambil', 'ikon' => 'bx-task', 'warna' => 'danger',
                'url' => route('work-order.index', ['status' => 'baru']),
                'hitung' => function () {
                    $urgen = WorkOrder::where('status', 'baru')->where('urgen', true)->count();

                    return ['jumlah' => WorkOrder::where('status', 'baru')->count(), 'ket' => $urgen ? $urgen . ' urgen' : null];
                }],

            ['kunci' => 'wo_berjalan', 'grup' => 'Work order', 'izin' => 'work_order', 'judul' => 'WO ditugaskan / dikerjakan', 'ikon' => 'bx-run', 'warna' => 'primary',
                'url' => route('work-order.index', ['status' => 'berjalan']),
                'hitung' => fn () => ['jumlah' => WorkOrder::whereIn('status', ['ditugaskan', 'dikerjakan'])->count()]],

            ['kunci' => 'wo_tertunda', 'grup' => 'Work order', 'izin' => 'work_order', 'judul' => 'WO tertunda', 'ikon' => 'bx-time-five', 'warna' => 'warning',
                'url' => route('work-order.index', ['status' => 'tertunda']),
                'hitung' => function () {
                    // jadwal ulang oleh teknisi yang belum diputuskan admin dan jadwal barunya belum lewat
                    $jadwalUlang = WorkOrderJadwalUlang::where('status', 'berlaku')->whereNull('diputuskan_oleh')->where('jadwal_baru', '>=', now())->count();

                    return ['jumlah' => WorkOrder::where('status', 'tertunda')->count(), 'ket' => $jadwalUlang ? $jadwalUlang . ' jadwal ulang perlu dicek' : null];
                }],

            ['kunci' => 'draf_wo', 'grup' => 'Work order', 'izin' => 'work_order', 'judul' => 'Draf laporan dari WO belum dikirim > 1 hari', 'ikon' => 'bx-file', 'warna' => 'warning',
                'url' => null,
                'hitung' => function () {
                    $wo = WorkOrder::with('laporan:id,user_id,status,created_at')->where('status', 'selesai')->whereNotNull('laporan_kerja_id')
                        ->whereHas('laporan', fn ($l) => $l->where('status', 'draft')->where('created_at', '<', now()->subDay()))
                        ->orderBy('selesai_at')->get();

                    return ['jumlah' => $wo->count(), 'daftar' => $wo->take(5)->map(fn ($w) => [
                        'teks' => $w->nomor . ' · laporan #' . $w->laporan->id . ' · ' . self::nama($w->laporan->user_id) . ' · ' . $w->laporan->created_at->diffForHumans(),
                        'url' => route('work-order.show', $w->id),
                    ])->all()];
                }],

            ['kunci' => 'laporan_pending', 'grup' => 'Laporan kerja', 'izin' => 'laporan.approve', 'judul' => 'Laporan menunggu persetujuan', 'ikon' => 'bx-check-square', 'warna' => 'warning',
                'url' => route('laporan-admin.create'),
                'hitung' => fn () => ['jumlah' => LaporanKerja::where('status', 'pending')->count()]],

            ['kunci' => 'laporan_revisi', 'grup' => 'Laporan kerja', 'izin' => 'laporan.lihat', 'judul' => 'Laporan dikembalikan untuk revisi', 'ikon' => 'bx-revision', 'warna' => 'secondary',
                'url' => null,
                'hitung' => function () {
                    $l = LaporanKerja::where('status', 'reject')->orderBy('updated_at')->get(['id', 'user_id', 'tanggal_kegiatan', 'jenis_kegiatan', 'updated_at']);

                    return ['jumlah' => $l->count(), 'ket' => 'menunggu teknisi memperbaiki', 'daftar' => $l->take(5)->map(fn ($x) => [
                        'teks' => '#' . $x->id . ' · ' . self::nama($x->user_id) . ' · ' . $x->jenis_kegiatan . ' ' . \Carbon\Carbon::parse($x->tanggal_kegiatan)->format('d/m') . ' · dikembalikan ' . $x->updated_at?->diffForHumans(),
                        'url' => null,
                    ])->all()];
                }],

            ['kunci' => 'aduan', 'grup' => 'Keuangan', 'izin' => 'penagihan', 'judul' => 'Aduan mitra terbuka', 'ikon' => 'bx-message-error', 'warna' => 'danger',
                'url' => route('aduan.index'),
                'hitung' => fn () => ['jumlah' => AduanMitra::whereIn('status', ['baru', 'diproses'])->count()]],

            ['kunci' => 'reimburse', 'grup' => 'Keuangan', 'izin' => 'reimburse', 'judul' => 'Reimburse menunggu', 'ikon' => 'bx-gas-pump', 'warna' => 'warning',
                'url' => route('reimburse-admin.index', ['status' => 'diajukan']),
                'hitung' => fn () => ['jumlah' => Reimburse::where('status', 'diajukan')->count()]],

            ['kunci' => 'pembayaran', 'grup' => 'Keuangan', 'izin' => 'pembayaran', 'judul' => 'Pembayaran menunggu konfirmasi', 'ikon' => 'bx-wallet', 'warna' => 'warning',
                'url' => route('pembayaran-admin.index'),
                'hitung' => fn () => ['jumlah' => Pembayaran::where('status', 'pending')->count()]],
        ], PengajuanWo::aktif() || PengajuanWo::jumlahMenunggu() ? [
            ['kunci' => 'wo_ajuan', 'grup' => 'Work order', 'izin' => 'work_order', 'judul' => 'WO ajuan teknisi menunggu persetujuan', 'ikon' => 'bx-user-check', 'warna' => 'warning',
                'url' => route('work-order.index', ['status' => 'ajuan']),
                'hitung' => fn () => ['jumlah' => PengajuanWo::jumlahMenunggu()]],
        ] : [], PersetujuanPembayaran::superadmin() && PersetujuanPembayaran::aktif() ? [
            ['kunci' => 'persetujuan_pembayaran', 'grup' => 'Keuangan', 'izin' => 'pembayaran', 'judul' => 'Ubah / batal pembayaran perlu persetujuan', 'ikon' => 'bx-edit', 'warna' => 'warning',
                'url' => route('pembayaran-admin.index'),
                'hitung' => fn () => ['jumlah' => PersetujuanPembayaran::jumlahMenunggu()]],
        ] : [], SaldoMitraLayanan::aktif() ? array_merge(PersetujuanPembayaran::superadmin() ? [
            ['kunci' => 'persetujuan_saldo', 'grup' => 'Keuangan', 'izin' => 'pembayaran', 'judul' => 'Pencairan saldo mitra perlu persetujuan', 'ikon' => 'bx-coin-stack', 'warna' => 'warning',
                'url' => route('saldo-mitra.index'),
                'hitung' => fn () => ['jumlah' => SaldoMitraLayanan::jumlahStatus('menunggu')]],
        ] : [], [
            ['kunci' => 'saldo_belum_dibayar', 'grup' => 'Keuangan', 'izin' => 'pembayaran', 'judul' => 'Pencairan saldo mitra disetujui, belum dibayar', 'ikon' => 'bx-coin-stack', 'warna' => 'info',
                'url' => route('saldo-mitra.index'),
                'hitung' => fn () => ['jumlah' => SaldoMitraLayanan::jumlahStatus('disetujui')]],
        ]) : [], PersetujuanGaji::pemutus() && PersetujuanGaji::aktif() ? [
            ['kunci' => 'persetujuan_gaji', 'grup' => 'Keuangan', 'izin' => 'gaji', 'judul' => 'Perubahan gaji perlu persetujuan', 'ikon' => 'bx-money', 'warna' => 'warning',
                'url' => route('gaji-default.index'),
                'hitung' => fn () => ['jumlah' => PersetujuanGaji::jumlahMenunggu()]],
        ] : [], PeriodeKerja::pemutus() && PeriodeKerja::jumlahMenunggu() ? [
            ['kunci' => 'persetujuan_periode', 'grup' => 'SDM', 'izin' => 'shift', 'judul' => 'Perubahan periode kerja perlu persetujuan', 'ikon' => 'bx-calendar-edit', 'warna' => 'warning',
                'url' => route('periode-kerja.index'),
                'hitung' => fn () => ['jumlah' => PeriodeKerja::jumlahMenunggu()]],
        ] : []);
    }
}
