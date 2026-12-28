<?php

namespace App\Http\Controllers;

use ApiResponse;
use App\Services\BerandaTeknisi as Beranda;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

class TeknisiBerandaController extends Controller
{
    private $routePrefix = 'teknisi';
    private $layout = 'layouts.app_sneat';

    /** Beranda teknisi: isinya dari App\Services\BerandaTeknisi (tiap bagian aman bila tabelnya belum ada). */
    public function index(Request $request)
    {
        $uid = (int) session('user_id');
        $periode = Beranda::periode($request->query('bulan'), $request->query('tahun'));

        return view('teknisi.dashboard', [
            'userName' => session('user_name'),
            'userRole' => session('user_role'),
            'periode' => $periode,
            'kinerja' => Beranda::aman('kinerja', fn () => Beranda::kinerja($uid, $periode)),
            'hariIni' => Beranda::aman('hari ini', fn () => Beranda::hariIni($uid)),
            'perlu' => Beranda::perluTindakan($uid),
            'tugas' => Beranda::aman('tugas', fn () => Beranda::tugas($uid)),
            'jadwal' => Beranda::aman('jadwal', fn () => Beranda::jadwal($uid), []),
            'kpi' => Beranda::aman('kpi', fn () => Beranda::kpi($uid)),
            'reimburse' => Beranda::aman('reimburse', fn () => Beranda::reimburse($uid), collect()),
            'terakhir' => Beranda::aman('laporan terakhir', fn () => Beranda::laporanTerakhir($uid), collect()),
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
}
