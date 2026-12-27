<?php

namespace App\Http\Controllers;

use ApiResponse;
use App\Models\LaporanKerja;
use Carbon\CarbonInterval;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

class TeknisiBerandaController extends Controller
{
    private $routePrefix = 'teknisi';
    private $layout = 'layouts.app_sneat';
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $userName = session('user_name'); // Ambil nama user dari session
        $userRole = session('user_role'); // Ambil role user dari session
        $userId = session('user_id');
        $now = Carbon::now();
        
        // Jika ada filter bulan dan tahun dari request, gunakan itu
        $bulanDipilih = $request->input('bulan', $now->month); // Default bulan sekarang
        $tahunDipilih = $request->input('tahun', $now->year); // Default tahun sekarang

        // Tentukan tanggal awal dan akhir periode
        $tanggalAwal = Carbon::createFromDate($tahunDipilih, $bulanDipilih, 29)->subMonth()->startOfDay();
        $tanggalAkhir = Carbon::createFromDate($tahunDipilih, $bulanDipilih, 28)->endOfDay();

        // Tentukan tanggal awal dan akhir periode bulan sebelumnya
        $tanggalAwalBulanLalu = $tanggalAwal->copy()->subMonth();
        $tanggalAkhirBulanLalu = $tanggalAkhir->copy()->subMonth();

        // Get laporan pending
        $laporanReject = LaporanKerja::where('status', 'reject')
            ->where('user_id', $userId)
            ->count();

        // Laporan untuk periode sekarang
        $laporanSekarang = LaporanKerja::with(\App\Services\JedaLaporan::tersedia() ? ['teknisi', 'kehadiran', 'jeda'] : (\App\Services\KehadiranLaporan::tersedia() ? ['teknisi', 'kehadiran'] : ['teknisi']))
            ->where(function ($query) use ($tanggalAwal, $tanggalAkhir, $userId) {
                $query->whereBetween('tanggal_kegiatan', [$tanggalAwal, $tanggalAkhir])
                    ->where('status', 'selesai')
                    ->where(function ($q) use ($userId) {
                        $q->where('user_id', $userId)
                            ->orWhereHas('teknisi', function ($subQuery) use ($userId) {
                                $subQuery->where('teknisi_id', $userId);
                            });
                    });
            })
            ->get();
        // jam milik user ini (tim susulan / pulang lebih awal), di memori saja
        $laporanSekarang->each(fn ($l) => $l->terapkanJamUntuk($userId));


        // Laporan untuk periode bulan sebelumnya
        $laporanKemarin = LaporanKerja::with(\App\Services\JedaLaporan::tersedia() ? ['teknisi', 'kehadiran', 'jeda'] : (\App\Services\KehadiranLaporan::tersedia() ? ['teknisi', 'kehadiran'] : ['teknisi']))
            ->where(function ($query) use ($tanggalAwalBulanLalu, $tanggalAkhirBulanLalu, $userId) {
                $query->whereBetween('tanggal_kegiatan', [$tanggalAwalBulanLalu, $tanggalAkhirBulanLalu])
                    ->where('status', 'selesai')
                    ->where(function ($q) use ($userId) {
                        $q->where('user_id', $userId)
                            ->orWhereHas('teknisi', function ($subQuery) use ($userId) {
                                $subQuery->where('teknisi_id', $userId);
                            });
                    });
            })
            ->get();
        $laporanKemarin->each(fn ($l) => $l->terapkanJamUntuk($userId));

        // laporan lembur
        $jamLemburSekarang = $laporanSekarang->filter(function ($laporan) {
            $jamSelesai = Carbon::parse($laporan->jam_selesai);
            $jamMulai = Carbon::parse($laporan->jam_mulai);

            // shifting
            if ($laporan->shift === '1') {
                // Kondisi: jam selesai lebih dari 16:00 atau di antara 00:00 dan 06:00
                return $jamSelesai->format('H:i:s') > '16:00:00' || $jamSelesai->format('H:i:s') < $jamMulai->format('H:i:s');
            } else {
                // Kondisi: jam selesai lebih dari 16:00 atau di antara 00:00 dan 06:00
                return $jamSelesai->format('H:i:s') > '21:00:00' || $jamSelesai->format('H:i:s') < $jamMulai->format('H:i:s');
            }
        });

        $jamLemburKemarin = $laporanKemarin->filter(function ($laporan) {
            $jamSelesai = Carbon::parse($laporan->jam_selesai);
            $jamMulai = Carbon::parse($laporan->jam_mulai);

            // shifting
            if ($laporan->shift === '1') {
                // Kondisi: jam selesai lebih dari 16:00 atau di antara 00:00 dan 06:00
                return $jamSelesai->format('H:i:s') > '16:00:00' || $jamSelesai->format('H:i:s') < $jamMulai->format('H:i:s');
            } else {
                // Kondisi: jam selesai lebih dari 16:00 atau di antara 00:00 dan 06:00
                return $jamSelesai->format('H:i:s') > '21:00:00' || $jamSelesai->format('H:i:s') < $jamMulai->format('H:i:s');
            }
        });

        // Hitung jumlah laporan bulan berjalan dan kemarin
        $jumlahLaporanSekarang = $laporanSekarang->count();
        $jumlahLaporanKemarin = $laporanKemarin->count();

        // Hitung persen perbandingan laporan kemarin dan sekarang
        $bandingLaporan = $jumlahLaporanKemarin ? round(($jumlahLaporanSekarang - $jumlahLaporanKemarin) / $jumlahLaporanKemarin * 100, 2) : 0;

        $totalJamKerjaSekarang = 0;
        $totalJamKerjaKemarin = 0;

        foreach ($laporanSekarang as $laporan) {
            // lama kerja dari tanggal + jam, dikurangi waktu tunda / break
            $jamMulai = Carbon::parse($laporan->jam_mulai);
            $totalJamKerjaSekarang += $this->tanpaTunda($laporan, $jamMulai, $jamMulai, $jamMulai->copy()->addSeconds($laporan->durasiDetik()));
        }
        foreach ($laporanKemarin as $laporan) {
            // lama kerja dari tanggal + jam, dikurangi waktu tunda / break
            $jamMulai = Carbon::parse($laporan->jam_mulai);
            $totalJamKerjaKemarin += $this->tanpaTunda($laporan, $jamMulai, $jamMulai, $jamMulai->copy()->addSeconds($laporan->durasiDetik()));
        }

        $bandingJamKerja = $totalJamKerjaKemarin ? round(($totalJamKerjaSekarang - $totalJamKerjaKemarin) / $totalJamKerjaKemarin * 100, 2) : 0;
        // $totalJamKerjaSekarang = round($totalJamKerjaSekarang/3600,2);
        $totalJamKerjaSekarang = formatDuration($totalJamKerjaSekarang);

        $totalJamLemburSekarang = 0;
        $totalJamLemburKemarin = 0;
        foreach ($jamLemburSekarang as $laporan) {
            $jamMulai = Carbon::parse($laporan->jam_mulai);
            $jamSelesai = Carbon::parse($laporan->jam_selesai);
            if ($laporan->shift === '1') {
                $jamLembur = Carbon::parse('16:00');
            } else {
                $jamLembur = Carbon::parse('21:00');
            }

            // Tambahkan 1 hari jika jam selesai lebih kecil dari jam mulai
            if ($jamSelesai < $jamMulai) {
                $jamSelesai->addDay();
            }

            // Hitung durasi dan tambahkan ke total
            if ($jamMulai > $jamLembur) {
                $totalJamLemburSekarang += $this->tanpaTunda($laporan, $jamMulai, $jamMulai, $jamSelesai);
            }else {
                $totalJamLemburSekarang += $this->tanpaTunda($laporan, $jamMulai, $jamLembur, $jamSelesai);
            }
        }
        foreach ($jamLemburKemarin as $laporan) {
            $jamMulai = Carbon::parse($laporan->jam_mulai);
            $jamSelesai = Carbon::parse($laporan->jam_selesai);
            if ($laporan->shift === '1') {
                $jamLembur = Carbon::parse('16:00');
            } else {
                $jamLembur = Carbon::parse('21:00');
            }

            // Tambahkan 1 hari jika jam selesai lebih kecil dari jam mulai
            if ($jamSelesai < $jamMulai) {
                $jamSelesai->addDay();
            }

            // Hitung durasi dan tambahkan ke total
            $totalJamLemburKemarin += $this->tanpaTunda($laporan, $jamMulai, $jamMulai > $jamLembur ? $jamMulai : $jamLembur, $jamSelesai);
        }
        $bandingJamLembur = $totalJamLemburKemarin ? round(($totalJamLemburSekarang - $totalJamLemburKemarin) / $totalJamLemburKemarin * 100, 2) : 0;
        // $totalJamLemburSekarang = round($totalJamLemburSekarang/3600,2);
        $totalJamLemburSekarang = formatDuration($totalJamLemburSekarang);

        return view('teknisi.dashboard',[
            'userName' => $userName, 
            'userRole' => $userRole,
            'laporanReject' => $laporanReject,
            'laporanSekarang' => $jumlahLaporanSekarang,
            'bandingLaporan' => $bandingLaporan,
            'totalJamKerjaSekarang' => $totalJamKerjaSekarang,
            'bandingJamKerja' => $bandingJamKerja,
            'totalJamLemburSekarang' => $totalJamLemburSekarang,
            'bandingJamLembur' => $bandingJamLembur
        ]);

    }

    /**
     * Show the form for creating a new resource.
     * Create edit profile
     */
    public function create(Request $request)
    {
        $menu = $request->query('menu');
        $userId = session('user_id');
        $user = \App\Models\UserApi::profil($userId);
        if ($user === null) { // token gudang tidak berlaku lagi: semua transaksi ke gudang akan gagal, minta login ulang
            \App\Http\Controllers\LoginController::clearSession();

            return redirect('/login')->with('error', 'Sesi login ke Gudang sudah berakhir. Silakan login ulang.');
        }
        switch ($menu) {
            case 'account':
                $view = "edit_profile";
                break;
            
            case 'notification':
                $view = "edit_profile_notification";
                break;
            
            case 'security':
                $view = "edit_profile_security";
                break;

            case 'rekening': // rekening pencairan reimburse (integrasi finance)
                $view = "edit_profile_rekening";
                break;
            
            default:
                $view = "edit_profile";
                break;
        }
        return view($view, [
            'user' => $user,
            'routePrefix'   => $this->routePrefix,
            'layout'        => $this->layout,
            'menu'          => $menu,
        ]);
    }

    /**
     * Store a newly created resource in storage.
     * Store edit profile
     */
    public function store(Request $request)
    {
        $userId = session('user_id');
        $user = \App\Models\UserApi::profil($userId);
        if ($user === null) { // token gudang tidak berlaku lagi: semua transaksi ke gudang akan gagal, minta login ulang
            \App\Http\Controllers\LoginController::clearSession();

            return redirect('/login')->with('error', 'Sesi login ke Gudang sudah berakhir. Silakan login ulang.');
        }
        if (! empty($user['mirror'])) { // data cadangan: kolom yang tidak ada di form bisa terkirim kosong ke gudang
            return redirect()->back()->withInput()->with('error', 'Data profil dari server Gudang sedang tidak bisa diambil. Coba simpan lagi beberapa saat lagi.');
        }
        // ID Telegram: buang spasi yang ikut tersalin (mis. "12345 6789")
        if ($request->filled('id_telegram')) {
            $request->merge(['id_telegram' => preg_replace('/\s+/', '', (string) $request->id_telegram)]);
        }

        // Validasi input form
        $request->validate([
            'name' => 'nullable|string|max:64',
            'nohp' => 'nullable|string|max:13',
            'email' => 'nullable|string|max:64',
            'id_telegram' => ['nullable', 'string', 'max:15', 'regex:/^-?[0-9]{5,14}$/'],
            'password' => 'nullable|string|min:8|confirmed',
        ], [
            'id_telegram.regex' => 'ID Telegram hanya berisi angka (contoh: 1234567890).',
        ]);

        // Ambil token dari session
        $token = session('api_token');

        // Siapkan data untuk dikirim ke API
        $data = [
            'name' => $request->name ?? $user['name'],
            'nohp' => $request->nohp ?? $user['nohp'],
            'email' => $request->email ?? $user['email'],
            'id_telegram' => $request->id_telegram ?? $user['id_telegram'],
            'alamat' => $request->alamat ?? $user['alamat'],
            'tanggal_lahir' => $request->tanggal_lahir ?? $user['tanggal_lahir'],
        ];

        // Uji ID Telegram hanya jika ID-nya baru/berubah.
        // Sebelumnya ID lama ikut diuji ulang setiap simpan profil, dan semua jenis kegagalan
        // (bot belum di-Start, API gudang error, dll.) dilaporkan sebagai "tidak terdaftar".
        $idTelegramLama = trim((string) ($user['id_telegram'] ?? ''));
        if ($request->filled('id_telegram') && $request->id_telegram !== $idTelegramLama) {
            $cekTelegram = cekTelegramId($request->id_telegram);
            if (!$cekTelegram['ok']) {
                return redirect()->back()->withInput()->with('error', $cekTelegram['pesan']);
            }
        }

        // Jika password diisi, tambahkan ke data yang dikirim
        if ($request->filled('password')) {
            $data['password'] = $request->password;
            $data['password_confirmation'] = $request->password_confirmation;
        }

        // Kirim request ke API untuk update profile
        $urlApi = config('api.base_url');
        $response = Http::withToken($token)->put($urlApi . '/api/user/update', $data);

        // Jika request berhasil
        if ($response->successful()) {
            // Update nama di session
            session([
                'user_name'   => $data['name'],
                'user_email' => $data['email'],
                'nohp' => $data['nohp'], 
                'id_telegram' => $data['id_telegram'],
            ]);

            return redirect()->back()->with('success', 'Profile updated successfully!');
        }

        // Jika gagal, kembalikan dengan error
        return back()->withErrors(['message' => 'Failed to update profile.']);
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $id)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        //
    }

    /** Detik dari $dari sampai $sampai dikurangi waktu tunda / break; tanpa tunda = selisih biasa seperti dulu. */
    private function tanpaTunda($laporan, Carbon $jamMulai, Carbon $dari, Carbon $sampai): int
    {
        $awal = $jamMulai->getTimestamp();

        return max(0, $sampai->diffInSeconds($dari) - $laporan->detikJeda($dari->getTimestamp() - $awal, $sampai->getTimestamp() - $awal));
    }
}
