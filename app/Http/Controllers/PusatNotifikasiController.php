<?php

namespace App\Http\Controllers;

use App\Models\LaporanKerja;
use App\Models\Notifikasi;
use App\Services\HakAkses;
use App\Services\NotifikasiService;
use Illuminate\Http\Request;

/** Pusat notifikasi: riwayat semua notifikasi milik user yang login (semua portal). */
class PusatNotifikasiController extends Controller
{
    private function layout(): string
    {
        return match (HakAkses::portal(session('user_role'))) {
            'admin' => 'layouts.app_sneat_admin',
            'mitra' => 'layouts.app_sneat_mitra',
            default => 'layouts.app_sneat',
        };
    }

    public function index(Request $request)
    {
        $userId = session('user_id');
        $belum = $request->boolean('belum');

        $notifikasi = Notifikasi::milik($userId)
            ->when($belum, fn ($q) => $q->belumDibaca())
            ->latest()->latest('id')->paginate(20)->withQueryString();

        return view('notifikasi.pusat', [
            'layout' => $this->layout(),
            'notifikasi' => $notifikasi,
            'belum' => $belum,
            'jumlahBelum' => Notifikasi::milik($userId)->belumDibaca()->count(),
        ]);
    }

    /** Buka satu notifikasi: tandai dibaca lalu menuju tautannya. */
    public function buka(Notifikasi $notifikasi)
    {
        abort_unless((string) $notifikasi->user_id === (string) session('user_id'), 404);
        if (! $notifikasi->dibaca_at) {
            $notifikasi->update(['dibaca_at' => now()]);
        }

        return $notifikasi->url ? redirect()->to($notifikasi->url) : redirect()->route('notifikasi.pusat');
    }

    public function bacaSemua(Request $request)
    {
        Notifikasi::milik(session('user_id'))->belumDibaca()->update(['dibaca_at' => now()]);

        return $request->expectsJson()
            ? response()->json(['success' => true])
            : redirect()->route('notifikasi.pusat')->with('success', 'Semua notifikasi ditandai sudah dibaca.');
    }

    /**
     * Tautan komentar laporan (lonceng, riwayat, Telegram) → halaman laporan sesuai portal penerima,
     * dengan diskusi langsung terbuka (?diskusi=ID, dibuka oleh chat-laporan.js).
     */
    public function laporan(LaporanKerja $laporan)
    {
        if (! NotifikasiService::bolehAkses($laporan)) {
            return redirect()->route('notifikasi.pusat')->with('error', 'Anda tidak memiliki akses ke laporan #' . $laporan->id . '.');
        }

        $diskusi = ['diskusi' => $laporan->id];

        return redirect()->to(match (true) {
            HakAkses::portal(session('user_role')) === 'admin' && punyaIzin('laporan.lihat') => route('laporan-admin.show', ['laporan_admin' => $laporan->id] + $diskusi),
            HakAkses::portal(session('user_role')) === 'teknisi' => route('laporan.index', $diskusi),
            HakAkses::portal(session('user_role')) === 'mitra' && $laporan->status === 'selesai' => route('laporan-mitra.index', $diskusi),
            default => route('notifikasi.pusat', $diskusi),
        });
    }
}
