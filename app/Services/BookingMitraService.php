<?php

namespace App\Services;

use App\Models\BookingMitra;
use App\Models\JenisPekerjaan;
use App\Models\LaporanKerja;
use App\Models\User;
use App\Models\UserApi;
use App\Models\WorkOrder;
use App\Models\WorkOrderPelanggan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

/**
 * Alur booking order jasa mitra:
 * menunggu --(admin terima + jadwal)--> diterima (+ Work Order) --(laporan WO disetujui)--> selesai
 * menunggu --(admin tolak)--> ditolak ; menunggu --(mitra batal)--> dibatalkan
 */
class BookingMitraService
{
    /** Nama pelanggan (Gudang) milik mitra: [id => nama]. $aktifSaja: tanpa customer arsip (untuk pilihan booking baru). */
    public static function pelangganMitra($mitraId, bool $aktifSaja = false): array
    {
        try {
            $ids = getCustomerId($mitraId)->map(fn ($v) => (int) $v)->all();
            $semua = collect(\ApiResponse::get('/api/get-customer')->json() ?: []);

            return $semua->whereIn('id', $ids)->when($aktifSaja, fn ($c) => $c->filter(fn ($x) => pelangganDipilih($x)))->mapWithKeys(fn ($c) => [(int) $c['id'] => $c['nama'] ?? ('Pelanggan #' . $c['id'])])->all();
        } catch (\Throwable $e) {
            Log::info('Daftar pelanggan mitra gagal: ' . $e->getMessage());

            return [];
        }
    }

    /**
     * Terima booking: tetapkan jadwal, buat Work Order (sasaran = pelanggan mitra, isi manual), umumkan ke teknisi.
     */
    public static function terima(BookingMitra $b, \Carbon\Carbon $jadwal, string $prioritas, ?int $jenisPekerjaanId, ?string $tanggapan): WorkOrder
    {
        if ($b->status !== 'menunggu') {
            throw new InvalidArgumentException('Booking ini sudah diproses.');
        }
        $jenis = $jenisPekerjaanId
            ? JenisPekerjaan::aktif()->find($jenisPekerjaanId)
            : JenisPekerjaan::aktif()->where('kode', BookingMitra::JENIS_WO[$b->jenis_pekerjaan] ?? '')->first();
        $jenis ??= JenisPekerjaan::aktif()->where('kode', 'khusus')->first() ?? JenisPekerjaan::aktif()->orderBy('id')->first();
        if (! $jenis) {
            throw new InvalidArgumentException('Master jenis pekerjaan Work Order belum ada.');
        }
        $namaPelanggan = self::pelangganMitra($b->mitra_id)[(int) $b->customer_id] ?? ($b->mitra_nama ?: 'Mitra');

        $wo = DB::transaction(function () use ($b, $jadwal, $prioritas, $jenis, $tanggapan, $namaPelanggan) {
            $b = BookingMitra::whereKey($b->id)->lockForUpdate()->first();
            if ($b->status !== 'menunggu') {
                throw new InvalidArgumentException('Booking ini sudah diproses.');
            }
            $deskripsi = '[' . $b->nomor . '] Booking mitra ' . $namaPelanggan . ' · ' . $b->labelJenis() . "\n" . $b->deskripsi
                . ($b->kontak_nama || $b->kontak_hp ? "\nKontak di lokasi: " . trim($b->kontak_nama . ' ' . $b->kontak_hp) : '')
                . ($b->linkMapsAman() ? "\nLokasi: " . $b->linkMapsAman() : '');
            $wo = WorkOrder::create([
                'nomor' => AlurWorkOrder::nomorBaru(),
                'jenis_pekerjaan_id' => $jenis->id,
                'prioritas' => $prioritas,
                'cakupan' => 'pelanggan',
                'alamat' => $b->alamat,
                'deskripsi' => mb_substr($deskripsi, 0, 2000),
                'jadwal' => $jadwal,
                'status' => 'baru',
                'dibuat_oleh' => session('user_id'),
            ]);
            WorkOrderPelanggan::create([
                'work_order_id' => $wo->id,
                'billing_customer_id' => null,
                'manual' => true,
                'snapshot' => [
                    'nama' => $namaPelanggan, 'telepon' => $b->kontak_hp, 'alamat' => $b->alamat, 'kode' => null,
                    'mitra' => true, 'booking' => $b->nomor, 'diambil_at' => now()->toIso8601String(),
                ],
            ]);
            AlurWorkOrder::catat($wo, 'buat', null, 'baru', 'Dari booking mitra ' . $b->nomor);
            $b->update([
                'status' => 'diterima',
                'jadwal_setuju' => $jadwal,
                'tanggapan' => $tanggapan ?: null,
                'work_order_id' => $wo->id,
                'diproses_oleh' => session('user_id'),
                'diproses_at' => now(),
            ]);

            return $wo;
        });
        $b->refresh();

        try {
            PrioritasWorkOrder::hitung($wo);
        } catch (\Throwable $e) {
            Log::info('Prioritas WO booking gagal: ' . $e->getMessage());
        }
        Audit::catat('booking_mitra.terima', $b, null, $b->nomor . ' -> ' . $wo->nomor);
        AlurWorkOrder::umumkan($wo); // sudah aman (try/catch di dalam)

        $beda = $b->jadwal_minta && ! $b->jadwal_minta->equalTo($jadwal);
        self::kabariMitra($b, "✅ Booking {$b->nomor} ({$b->labelJenis()}) DITERIMA.\n"
            . 'Jadwal: ' . $jadwal->translatedFormat('d M Y H:i')
            . ($beda ? ' (permintaan Anda ' . $b->jadwal_minta->translatedFormat('d M Y H:i') . ' disesuaikan)' : '')
            . ($b->tanggapan ? "\nCatatan admin: " . $b->tanggapan : ''));

        return $wo;
    }

    public static function tolak(BookingMitra $b, string $alasan): void
    {
        if ($b->status !== 'menunggu') {
            throw new InvalidArgumentException('Booking ini sudah diproses.');
        }
        $b->update(['status' => 'ditolak', 'tanggapan' => $alasan, 'diproses_oleh' => session('user_id'), 'diproses_at' => now()]);
        Audit::catat('booking_mitra.tolak', $b, null, $b->nomor . ' ditolak');
        self::kabariMitra($b, "❌ Booking {$b->nomor} ({$b->labelJenis()}) DITOLAK.\nAlasan: {$alasan}");
    }

    /** Mitra membatalkan booking miliknya selama masih menunggu. */
    public static function batal(BookingMitra $b): void
    {
        if ($b->status !== 'menunggu') {
            throw new InvalidArgumentException('Booking yang sudah diproses tidak bisa dibatalkan. Hubungi admin lewat komentar/telepon.');
        }
        $b->update(['status' => 'dibatalkan']);
        Audit::catat('booking_mitra.batal', $b, null, $b->nomor . ' dibatalkan mitra');
        try {
            PrioritasWorkOrder::kirimKeAdmin("🚫 Booking {$b->nomor} dibatalkan oleh mitra {$b->mitra_nama}.");
        } catch (\Throwable $e) {
            Log::info('Notifikasi batal booking gagal: ' . $e->getMessage());
        }
    }

    /**
     * Dipanggil saat laporan kerja disetujui: booking yang WO-nya bertaut ke laporan ini menjadi selesai.
     * Tidak pernah menggagalkan approval.
     */
    public static function selesaiDariLaporan(LaporanKerja $laporan): void
    {
        try {
            if (! BookingMitra::tersedia()) {
                return;
            }
            $woIds = WorkOrder::where('laporan_kerja_id', $laporan->id)->pluck('id');
            if ($woIds->isEmpty()) {
                return;
            }
            foreach (BookingMitra::whereIn('work_order_id', $woIds)->where('status', 'diterima')->get() as $b) {
                $b->update(['status' => 'selesai', 'selesai_at' => now()]);
                Audit::catat('booking_mitra.selesai', $b, null, $b->nomor . ' selesai (laporan #' . $laporan->id . ')');
                self::kabariMitra($b, "🎉 Booking {$b->nomor} ({$b->labelJenis()}) SELESAI dikerjakan.\nRincian pekerjaan, foto, dan barang bisa dilihat di menu Kegiatan portal mitra.");
            }
        } catch (\Throwable $e) {
            Log::warning('Tandai booking selesai gagal: ' . $e->getMessage(), ['laporan' => $laporan->id]);
        }
    }

    /** Jarak (menit) dari jadwal WO lain yang dianggap "sekitar jam itu". */
    public const JARAK_BENTROK = 120;

    /**
     * Gambaran kesibukan teknisi untuk mitra. Ini hanya keterangan: mitra tetap bisa order, admin yang memutuskan.
     * Tidak membuka data pelanggan lain: hanya jam dan status.
     * $waktu null = keadaan sekarang; diisi = untuk jam permintaan booking.
     *
     * @return array{status:string, warna:string, judul:string, pesan:string, jam:array<int,string>}
     */
    public static function ketersediaan(?\Carbon\Carbon $waktu = null): array
    {
        $kosong = ['status' => 'kosong', 'warna' => 'success', 'judul' => 'Teknisi sedang kosong',
            'pesan' => 'Kemungkinan bisa order jasa. Jadwal pastinya tetap dikonfirmasi admin.', 'jam' => []];
        try {
            $sekarang = now();
            $acuan = $waktu ?? $sekarang;
            $hariIni = $acuan->isSameDay($sekarang);
            $dekatSekarang = ! $waktu || abs($acuan->diffInMinutes($sekarang, false)) <= self::JARAK_BENTROK;

            // sedang dikerjakan: hanya relevan untuk keadaan sekarang / jam yang dekat dengan sekarang
            if ($hariIni && $dekatSekarang && WorkOrder::where('status', 'dikerjakan')->exists()) {
                return ['status' => 'sibuk', 'warna' => 'danger', 'judul' => 'Teknisi sedang ada kerjaan',
                    'pesan' => 'Teknisi sedang mengerjakan pekerjaan lain' . ($waktu ? ' di sekitar jam itu' : '') . '. Anda tetap bisa order; admin akan menyesuaikan jadwalnya.', 'jam' => []];
            }

            $jadwal = WorkOrder::whereIn('status', ['baru', 'ditugaskan', 'tertunda'])
                ->whereNotNull('jadwal')
                ->whereDate('jadwal', $acuan->toDateString())
                ->when(! $waktu, fn ($q) => $q->where('jadwal', '>=', $sekarang->copy()->subMinutes(self::JARAK_BENTROK)))
                ->orderBy('jadwal')
                ->pluck('jadwal')
                ->map(fn ($j) => \Carbon\Carbon::parse($j));
            if ($jadwal->isEmpty()) {
                return $waktu ? array_merge($kosong, ['judul' => 'Belum ada jadwal WO di hari itu']) : $kosong;
            }
            $jam = $jadwal->map(fn ($j) => $j->format('H:i'))->unique()->values()->all();
            $bentrok = ! $waktu || $jadwal->contains(fn ($j) => abs($j->diffInMinutes($acuan, false)) <= self::JARAK_BENTROK);
            $daftar = implode(', ', $jam);

            if ($bentrok) {
                return ['status' => 'jadwal', 'warna' => 'warning', 'judul' => 'Teknisi sedang ada jadwal WO',
                    'pesan' => ($waktu ? 'Ada jadwal WO di sekitar jam itu' : 'Ada jadwal WO hari ini') . " (pukul {$daftar}). Anda tetap bisa order; admin akan menyesuaikan jamnya.", 'jam' => $jam];
            }

            return ['status' => 'jadwal', 'warna' => 'info', 'judul' => 'Ada jadwal WO di hari itu',
                'pesan' => "Teknisi ada jadwal pukul {$daftar}. Jam pilihan Anda kemungkinan masih bisa; jadwal pastinya dikonfirmasi admin.", 'jam' => $jam];
        } catch (\Throwable $e) {
            Log::info('Ketersediaan teknisi gagal dihitung: ' . $e->getMessage());

            return ['status' => 'tidak_diketahui', 'warna' => 'secondary', 'judul' => 'Ketersediaan teknisi belum bisa dicek',
                'pesan' => 'Silakan tetap order; admin akan mengonfirmasi jadwalnya.', 'jam' => []];
        }
    }

    public static function kabariAdminBaru(BookingMitra $b, string $namaPelanggan): void
    {
        try {
            PrioritasWorkOrder::kirimKeAdmin("🛎️ Booking order jasa baru dari mitra {$b->mitra_nama}\n{$b->nomor} · {$b->labelJenis()} · {$namaPelanggan}\n"
                . 'Permintaan jadwal: ' . $b->jadwal_minta->translatedFormat('d M Y H:i') . "\n"
                . \Illuminate\Support\Str::limit($b->deskripsi, 200) . "\n" . route('booking-admin.show', $b->id));
        } catch (\Throwable $e) {
            Log::info('Notifikasi booking baru gagal: ' . $e->getMessage());
        }
    }

    /** Telegram ke mitra pemesan (bila punya ID Telegram). Gagal kirim tidak menggagalkan proses. */
    public static function kabariMitra(BookingMitra $b, string $pesan): void
    {
        try {
            $chat = null;
            try {
                $chat = User::whereKey($b->mitra_id)->value('id_telegram');
            } catch (\Throwable $e) {
                // tabel cermin users belum punya kolom: pakai API
            }
            $chat = $chat ?: (UserApi::getUserById($b->mitra_id)['id_telegram'] ?? null);
            if ($chat) {
                sendMessage($pesan, $chat, (int) $b->mitra_id);
            }
        } catch (\Throwable $e) {
            Log::info('Notifikasi mitra booking gagal: ' . $e->getMessage());
        }
    }
}
