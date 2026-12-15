<?php

namespace App\Http\Controllers;

use ApiResponse;
use App\Models\Kendaraan;
use App\Models\LaporanKerja;
use App\Services\KehadiranLaporan;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Tim susulan / tim pengganti bergabung ke laporan yang sudah dibuat PIC pertama:
 * mengisi jam datang/pulang sendiri, rekan setimnya, dan barang yang mereka keluarkan.
 * Satu pekerjaan = satu laporan, sehingga barang tidak tercatat dua kali.
 */
class GabungLaporanController extends Controller
{
    public function index(Request $request)
    {
        $userId = (string) session('user_id');
        if (! KehadiranLaporan::tersedia()) {
            return redirect()->route('laporan.index')->with('error', 'Fitur gabung laporan belum aktif (migrasi belum dijalankan).');
        }
        $laporans = KehadiranLaporan::laporanTerbuka($userId);
        $customers = collect(ApiResponse::get('/api/get-customer')->json() ?: []);
        foreach ($laporans as $l) {
            $l->namaPic = KehadiranLaporan::nama($l->user_id);
            $l->mitra = $customers->firstWhere('id', $l->customer_id)['nama'] ?? null;
            $l->sudahIkut = $l->teknisi->contains(fn ($t) => (string) $t->teknisi_id === $userId);
        }

        return view('teknisi.laporan_gabung_index', ['laporans' => $laporans]);
    }

    public function create(Request $request, LaporanKerja $laporan)
    {
        if ($tolak = $this->tolak($laporan)) {
            return $tolak;
        }
        $userId = (string) session('user_id');
        [$mulai, $selesai] = KehadiranLaporan::jamUntuk($laporan, $userId);
        $sudahIkut = $laporan->teknisi()->where('teknisi_id', $userId)->exists();

        return view('teknisi.laporan_gabung_form', [
            'laporan' => $laporan,
            'garisWaktu' => KehadiranLaporan::garisWaktu($laporan),
            'namaPic' => KehadiranLaporan::nama($laporan->user_id),
            'sudahIkut' => $sudahIkut,
            'jamAwal' => $sudahIkut ? [$mulai, $selesai] : null,
            'barangs' => ApiResponse::get('/api/get-barang')->json() ?: [],
            'barangsKembali' => ApiResponse::get('/api/get-barang-kembali')->json() ?: [],
            'barangsSecond' => KehadiranLaporan::barangSecond(), // saklar mati = [] tanpa request
            'teknisi' => ApiResponse::get('/api/get-teknisi/' . $userId)->json() ?: [],
            'helper' => ApiResponse::get('/api/get-helper/' . $userId)->json() ?: [],
            'kendaraans' => $laporan->kendaraan_per_orang ? Kendaraan::where('aktif', true)->orderBy('nama')->get() : collect(),
        ]);
    }

    public function store(Request $request, LaporanKerja $laporan)
    {
        if ($tolak = $this->tolak($laporan)) {
            return $tolak;
        }
        $request->validate([
            'tanggal_datang' => 'required|date',
            'jam_datang' => ['required', 'regex:/^\d{1,2}:\d{2}(:\d{2})?$/'],
            'jam_pulang' => ['required', 'regex:/^\d{1,2}:\d{2}(:\d{2})?$/'],
            'teknisi_ids' => 'nullable|array',
            'helper_ids' => 'nullable|array',
            'barang_ids' => 'nullable|array',
            'jumlah' => 'nullable|array',
            'jumlah.*' => 'nullable|integer|min:1',
            'barang_kembali_ids' => 'nullable|array',
            'jumlah_kembali' => 'nullable|array',
            'jumlah_kembali.*' => 'nullable|integer|min:1',
            'alasan_serah_terima' => 'nullable|string|max:250',
            'kendaraan_id' => 'nullable|exists:kendaraan,id',
        ], [
            'jam_datang.regex' => 'Format jam datang tidak valid.',
            'jam_pulang.regex' => 'Format jam pulang tidak valid.',
        ]);

        $userId = (string) session('user_id');
        $mulai = Carbon::parse($request->tanggal_datang . ' ' . $request->jam_datang);
        $selesai = Carbon::parse($mulai->toDateString() . ' ' . $request->jam_pulang);
        if ($selesai->lte($mulai)) {
            $selesai->addDay(); // pulang lewat tengah malam
        }
        $awalLaporan = Carbon::parse($laporan->tanggal_kegiatan)->startOfDay();
        if ($mulai->lt($awalLaporan->copy()->subDay()) || $mulai->gt($awalLaporan->copy()->addDays(LaporanKerja::MAKS_HARI))) {
            return back()->withInput()->with('error', 'Tanggal datang terlalu jauh dari tanggal laporan (' . $awalLaporan->toDateString() . ').');
        }

        $rekan = [];
        foreach ((array) $request->input('teknisi_ids', []) as $id) {
            $rekan[(string) $id] = ['id' => (string) $id, 'helper' => false];
        }
        foreach ((array) $request->input('helper_ids', []) as $id) {
            $rekan[(string) $id] ??= ['id' => (string) $id, 'helper' => true];
        }
        unset($rekan[$userId]);

        $barangKeluar = $this->barang($request->barang_ids, $request->jumlah, $userId, null, KehadiranLaporan::KONDISI_KELUAR);
        // laporan mitra tidak punya barang kembali (tombolnya tidak tampil): kiriman yang tetap ada diabaikan
        $barangKembali = $laporan->jenis_kegiatan === 'mitra' ? [] : $this->barang($request->barang_kembali_ids, $request->jumlah_kembali, $userId, (array) $request->input('barang_kembali_kondisi', []), KehadiranLaporan::KONDISI_KEMBALI);

        try {
            DB::transaction(function () use ($laporan, $userId, $rekan, $mulai, $selesai, $request, $barangKeluar, $barangKembali) {
                KehadiranLaporan::gabung(
                    $laporan, $userId, session('user_role') === 'helper', array_values($rekan),
                    $mulai, $selesai, $request->boolean('menggantikan') ? ($request->alasan_serah_terima ?: 'Digantikan tim ' . session('user_name')) : null,
                    $request->kendaraan_id
                );
                if ($barangKeluar || $barangKembali) {
                    $segar = LaporanKerja::whereKey($laporan->id)->lockForUpdate()->first();
                    $segar->update([
                        'barang' => json_encode($this->gabungBarang($segar->barang, $barangKeluar) ?: null),
                        'barang_kembali' => json_encode($this->gabungBarang($segar->barang_kembali, $barangKembali) ?: null),
                    ]);
                }
            });
        } catch (\Throwable $e) {
            Log::error('Gabung laporan ' . $laporan->id . ' gagal: ' . $e->getMessage());

            return back()->withInput()->with('error', 'Gagal bergabung ke laporan. Coba lagi atau hubungi admin.');
        }

        // kabari PIC (tidak boleh menggagalkan)
        try {
            $pic = \App\Models\UserApi::getUserById($laporan->user_id);
            if (! empty($pic['id_telegram'])) {
                sendMessage('<b>' . e(session('user_name')) . '</b> bergabung ke laporan Anda #' . $laporan->id . ' (' . $mulai->format('d/m H:i') . '–' . $selesai->format('H:i') . ').', $pic['id_telegram']);
            }
        } catch (\Throwable $e) {
            Log::info('Notifikasi gabung laporan ' . $laporan->id . ' gagal: ' . $e->getMessage());
        }

        return redirect()->route('laporan.index')->with('success', 'Berhasil bergabung ke laporan ' . KehadiranLaporan::nama($laporan->user_id) . '. Jam dan barang Anda tercatat atas nama Anda.');
    }

    /** null = boleh; selain itu respons penolakan. */
    private function tolak(LaporanKerja $laporan)
    {
        if (! KehadiranLaporan::tersedia()) {
            return redirect()->route('laporan.index')->with('error', 'Fitur gabung laporan belum aktif.');
        }
        if ((string) $laporan->user_id === (string) session('user_id')) {
            return redirect()->route('laporan.edit', $laporan->id)->with('error', 'Ini laporan Anda sendiri: atur jam rekan lewat "Beda jam" di form laporan.');
        }
        if (! in_array($laporan->status, KehadiranLaporan::STATUS_TERBUKA, true)) {
            return redirect()->route('laporan-gabung.index')->with('error', 'Laporan sudah di-Accept, tidak bisa digabungi. Hubungi admin.');
        }

        return null;
    }

    /**
     * Baris barang penggabung. Saklar api.kondisi_barang (Gudang v1.8): id "second:ID" (barang keluar dari daftar
     * barang second) atau $kondisi[] sejajar (barang kembali) → `kondisi`; normal tidak ditulis (format lama).
     * Saklar mati = kondisi diabaikan, hasil persis seperti dulu.
     */
    private function barang($ids, $jumlah, string $userId, ?array $kondisi = null, array $kondisiBoleh = []): array
    {
        $hasil = [];
        $aktif = (bool) config('api.kondisi_barang');
        $jumlah = array_values((array) $jumlah);
        $kondisi = array_values((array) $kondisi);
        foreach (array_values((array) $ids) as $i => $id) {
            if ($id === null || $id === '') {
                continue;
            }
            $k = strtolower(trim((string) ($kondisi[$i] ?? '')));
            if (str_starts_with((string) $id, 'second:')) {
                $id = substr((string) $id, 7);
                $k = 'second';
            }
            $baris = ['id' => $id, 'jumlah' => (int) ($jumlah[$i] ?? 1) ?: 1, 'user_id' => $userId];
            if ($aktif && $k !== '' && $k !== 'normal' && array_key_exists($k, $kondisiBoleh)) {
                $baris['kondisi'] = $k;
            }
            $hasil[] = $baris;
        }

        return $hasil;
    }

    /** Barang lama + barang baru penggabung; baris id+pemilik+kondisi yang sama dijumlahkan. */
    private function gabungBarang($json, array $baru): array
    {
        $lama = json_decode((string) $json, true) ?: [];
        foreach ($baru as $b) {
            $ketemu = false;
            foreach ($lama as &$l) {
                if ((string) $l['id'] === (string) $b['id'] && (string) ($l['user_id'] ?? '') === (string) $b['user_id']
                    && ($l['kondisi'] ?? 'normal') === ($b['kondisi'] ?? 'normal')) {
                    $l['jumlah'] = (int) $l['jumlah'] + (int) $b['jumlah'];
                    $ketemu = true;
                    break;
                }
            }
            unset($l);
            if (! $ketemu) {
                $lama[] = $b;
            }
        }

        return $lama;
    }
}
