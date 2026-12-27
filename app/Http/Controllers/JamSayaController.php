<?php

namespace App\Http\Controllers;

use ApiResponse;
use App\Models\LaporanKerja;
use App\Services\JedaLaporan;
use App\Services\KehadiranLaporan;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Rekan yang di-tag hanya boleh mengubah miliknya sendiri di laporan PIC: jam, waktu tunda, dan barang.
 * Selama belum mengisi jam sendiri, ia mengikuti jam dan tunda PIC. Yang dicentang "Beda jam" oleh PIC wajib
 * mengisi dulu; laporan baru bisa di-Post setelah semuanya selesai.
 */
class JamSayaController extends Controller
{
    public function edit(LaporanKerja $laporan)
    {
        if ($tolak = $this->tolak($laporan)) {
            return $tolak;
        }
        $userId = (string) session('user_id');
        $baris = KehadiranLaporan::baris($laporan)->get($userId);
        $barangs = ApiResponse::get('/api/get-barang')->json() ?: [];
        $barangsKembali = ApiResponse::get('/api/get-barang-kembali')->json() ?: [];

        return view('teknisi.laporan_jam_saya', [
            'laporan' => $laporan,
            'namaPic' => KehadiranLaporan::nama($laporan->user_id),
            'jam' => KehadiranLaporan::jamUntuk($laporan, $userId),
            'pulangPic' => KehadiranLaporan::jamUntuk($laporan, $laporan->user_id)[1],
            'alasan' => $baris->alasan_keluar ?? null,
            'menunggu' => ($baris->sumber ?? null) === 'menunggu',
            'samaPic' => ! $baris || $baris->sumber === 'otomatis',
            'jeda' => JedaLaporan::untukForm(JedaLaporan::milik($laporan, $userId)),
            'barangAwal' => $this->barangTersimpan($laporan, $userId, $barangs, $barangsKembali),
            'barangs' => $barangs,
            'barangsKembali' => $barangsKembali,
            'barangsSecond' => KehadiranLaporan::barangSecond(),
        ]);
    }

    public function update(Request $request, LaporanKerja $laporan)
    {
        if ($tolak = $this->tolak($laporan)) {
            return $tolak;
        }
        $request->validate([
            'tanggal_datang' => 'exclude_if:sama_pic,1|required|date',
            'jam_datang' => ['exclude_if:sama_pic,1', 'required', 'regex:/^([01]?\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/'],
            'jam_pulang' => ['exclude_if:sama_pic,1', 'required', 'regex:/^([01]?\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/'],
            'alasan' => 'nullable|string|max:250',
            'jeda' => 'nullable|array',
            'barang_ids' => 'nullable|array',
            'jumlah' => 'nullable|array',
            'jumlah.*' => 'nullable|integer|min:1',
            'barang_kembali_ids' => 'nullable|array',
            'jumlah_kembali' => 'nullable|array',
            'jumlah_kembali.*' => 'nullable|integer|min:1',
        ], [
            'jam_datang.regex' => 'Format jam datang tidak valid.',
            'jam_pulang.regex' => 'Format jam pulang tidak valid.',
        ]);

        $userId = (string) session('user_id');
        $samaPic = $request->boolean('sama_pic');
        $mulai = $selesai = null;
        $jeda = [];
        if (! $samaPic) {
            $mulai = Carbon::parse(Carbon::parse($request->tanggal_datang)->toDateString() . ' ' . $request->jam_datang);
            $selesai = Carbon::parse($mulai->toDateString() . ' ' . $request->jam_pulang);
            if ($selesai->lte($mulai)) {
                $selesai->addDay(); // pulang lewat tengah malam
            }
            $awal = Carbon::parse($laporan->tanggal_kegiatan)->startOfDay();
            if ($mulai->lt($awal->copy()->subDay()) || $mulai->gt($awal->copy()->addDays(LaporanKerja::MAKS_HARI))) {
                return back()->withInput()->with('error', 'Tanggal datang terlalu jauh dari tanggal laporan (' . $awal->format('d/m/Y') . ').');
            }
            [$jeda, $salah] = JedaLaporan::bacaForm($request->input('jeda'), $mulai, $selesai);
            if ($salah) {
                return back()->withInput()->with('error', $salah);
            }
        }

        $sumberLama = KehadiranLaporan::baris($laporan)->get($userId)->sumber ?? null;
        try {
            DB::transaction(function () use ($request, $laporan, $userId, $samaPic, $mulai, $selesai, $jeda) {
                $segar = LaporanKerja::whereKey($laporan->id)->lockForUpdate()->firstOrFail();
                if (! in_array($segar->status, KehadiranLaporan::STATUS_TERBUKA, true)) {
                    throw new \RuntimeException('laporan sudah di-Accept');
                }
                // alasan pulang lebih awal hanya berlaku bila pulang sebelum PIC
                $alasan = ! $samaPic && $selesai->lt(KehadiranLaporan::jamUntuk($segar, $segar->user_id)[1]) ? $request->input('alasan') : null;
                $samaPic
                    ? KehadiranLaporan::ikutPic($segar, $userId)
                    : KehadiranLaporan::simpanSendiri($segar, $userId, $mulai, $selesai, $alasan, $jeda);
                if ($request->has('barang_saya')) {
                    $this->simpanBarang($request, $segar->fresh(), $userId);
                }
            });
        } catch (\Throwable $e) {
            Log::error('Simpan jam ' . $userId . ' di laporan ' . $laporan->id . ' gagal: ' . $e->getMessage());

            return back()->withInput()->with('error', 'Data Anda gagal disimpan. Coba lagi atau hubungi admin.');
        }

        $sisa = KehadiranLaporan::menunggu($laporan->fresh());
        // kabari PIC saat permintaannya dijawab, atau saat rekan pertama kali memakai jam sendiri
        if ($sumberLama === 'menunggu' || ($sumberLama === null && ! $samaPic)) {
            $this->kabariPic($laporan, $samaPic ? 'sama dengan jam Anda' : $mulai->format('d/m H:i') . '–' . $selesai->format('H:i'), $sisa);
        }

        return redirect()->route('laporan.index')->with('success', 'Jam dan barang Anda tersimpan di laporan ' . KehadiranLaporan::nama($laporan->user_id) . '.');
    }

    /** Ganti hanya barang milik rekan ini; barang PIC dan rekan lain tidak tersentuh. */
    private function simpanBarang(Request $request, LaporanKerja $laporan, string $userId): void
    {
        $pic = (string) $laporan->user_id;
        $keluar = KehadiranLaporan::barangOrang($request->barang_ids, $request->jumlah, $userId, (array) $request->input('barang_kondisi', []), KehadiranLaporan::KONDISI_KELUAR);
        $data = ['barang' => json_encode(array_merge(KehadiranLaporan::barangSelain($laporan->barang, $userId, $pic), $keluar) ?: null)];
        if ($laporan->jenis_kegiatan !== 'mitra') { // kegiatan mitra tidak memakai barang kembali
            $kembali = KehadiranLaporan::barangOrang($request->barang_kembali_ids, $request->jumlah_kembali, $userId, (array) $request->input('barang_kembali_kondisi', []), KehadiranLaporan::KONDISI_KEMBALI);
            $data['barang_kembali'] = json_encode(array_merge(KehadiranLaporan::barangSelain($laporan->barang_kembali, $userId, $pic), $kembali) ?: null);
        }
        $laporan->update($data);
    }

    /** Barang milik rekan ini yang sudah tersimpan, untuk isian awal partial barang_saya. */
    private function barangTersimpan(LaporanKerja $laporan, string $userId, array $barangs, array $barangsKembali): array
    {
        $milik = fn ($json, array $master) => collect(KehadiranLaporan::barangDenganPemilik($json, $laporan->user_id))
            ->where('user_id', $userId)->map(fn ($b) => [
                'id' => $b['id'],
                'nama' => (collect($master)->firstWhere('id', $b['id'])['nama_barang'] ?? 'Barang #' . $b['id']) . ($b['kondisi'] && $b['kondisi'] !== 'normal' ? ' (' . $b['kondisi'] . ')' : ''),
                'jumlah' => (int) $b['jumlah'],
                'kondisi' => $b['kondisi'] ?? 'normal',
            ])->values()->all();

        return ['keluar' => $milik($laporan->barang, $barangs), 'kembali' => $milik($laporan->barang_kembali, $barangsKembali)];
    }

    private function kabariPic(LaporanKerja $laporan, string $jam, array $sisa): void
    {
        try {
            $pic = \App\Models\UserApi::getUserById($laporan->user_id);
            if (! empty($pic['id_telegram'])) {
                sendMessage('<b>' . e(session('user_name')) . '</b> sudah mengisi jam di laporan Anda #' . $laporan->id . ' (' . $jam . '). '
                    . ($sisa
                        ? 'Masih menunggu: ' . e(implode(', ', array_map([KehadiranLaporan::class, 'nama'], $sisa))) . '.'
                        : 'Semua rekan sudah mengisi, laporan bisa di-Post: ' . route('laporan.edit', $laporan->id)), $pic['id_telegram']);
            }
        } catch (\Throwable $e) {
            Log::info('Notifikasi jam rekan laporan ' . $laporan->id . ' gagal: ' . $e->getMessage());
        }
    }

    /** null = boleh; selain itu respons penolakan. */
    private function tolak(LaporanKerja $laporan)
    {
        $kembali = redirect()->route('laporan.index');
        if (! KehadiranLaporan::konfirmasiAktif()) {
            return $kembali->with('error', 'Fitur isi jam sendiri belum aktif (migrasi belum dijalankan).');
        }
        $userId = (string) session('user_id');
        if ((string) $laporan->user_id === $userId) {
            return redirect()->route('laporan.edit', $laporan->id)->with('error', 'Ini laporan Anda sendiri: atur jam Anda di form laporan.');
        }
        if (! $laporan->teknisi()->where('teknisi_id', $userId)->exists()) {
            return $kembali->with('error', 'Anda tidak di-tag di laporan ini.');
        }
        if (! in_array($laporan->status, KehadiranLaporan::STATUS_TERBUKA, true)) {
            return $kembali->with('error', 'Laporan sudah di-Accept, jam dan barang tidak bisa diubah. Hubungi admin.');
        }

        return null;
    }
}
