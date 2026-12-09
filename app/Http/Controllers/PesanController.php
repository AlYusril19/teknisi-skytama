<?php

namespace App\Http\Controllers;

use App\Models\Pesan;
use App\Services\HakAkses;
use App\Services\PesanPribadi;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** Pesan pribadi antar user (popup di semua halaman + halaman /pesan). */
class PesanController extends Controller
{
    private function uid(): int
    {
        return (int) session('user_id');
    }

    private function cekAkses(): void
    {
        abort_unless(PesanPribadi::bolehPakai(), 403, 'Fitur pesan tidak tersedia untuk akun ini.');
        PesanPribadi::tandaiAktif($this->uid());
    }

    public function index(Request $request)
    {
        $this->cekAkses();

        return view('pesan.index', [
            'layout' => HakAkses::portal(session('user_role')) === 'admin' ? 'layouts.app_sneat_admin' : 'layouts.app_sneat',
            'dengan' => (int) $request->query('dengan', 0) ?: null,
        ]);
    }

    /** Daftar percakapan + total belum dibaca (dipolling popup). */
    public function daftar()
    {
        $this->cekAkses();

        return response()->json([
            'belum' => PesanPribadi::totalBelumDibaca($this->uid()),
            'percakapan' => PesanPribadi::daftar($this->uid()),
        ]);
    }

    /** Hanya angka badge (ringan, dipolling saat popup tertutup). */
    public function jumlah()
    {
        if (PesanPribadi::bolehPakai()) {
            PesanPribadi::tandaiAktif($this->uid());
        }

        return response()->json(['belum' => PesanPribadi::bolehPakai() ? PesanPribadi::totalBelumDibaca($this->uid()) : 0]);
    }

    public function kontak(Request $request)
    {
        $this->cekAkses();

        return response()->json(PesanPribadi::kontak($this->uid(), trim((string) $request->query('q')) ?: null));
    }

    /** Isi percakapan dengan satu user. ?after={id} untuk polling inkremental. */
    public function fetch(Request $request, int $user)
    {
        $this->cekAkses();
        $uid = $this->uid();
        abort_if($user === $uid, 404);

        $p = PesanPribadi::percakapan($uid, $user, false);
        $after = (int) $request->query('after', 0);
        $before = (int) $request->query('before', 0);

        $pesan = collect();
        $adaLagi = false;
        if ($p) {
            $q = Pesan::where('percakapan_id', $p->id)->with(['replyTo', 'laporan', 'workOrder']);
            if ($after > 0) {
                $pesan = $q->where('id', '>', $after)->orderBy('id')->limit(200)->get();
            } else {
                // muatan awal / riwayat lebih lama: 40 pesan per halaman
                $pesan = $q->when($before > 0, fn ($w) => $w->where('id', '<', $before))->orderByDesc('id')->limit(41)->get();
                $adaLagi = $pesan->count() > 40;
                $pesan = $pesan->take(40)->sortBy('id')->values();
            }
            if ($pesan->isNotEmpty() && $before === 0) {
                PesanPribadi::tandaiDibaca($p, $uid, (int) $pesan->max('id'));
            }
        }

        return response()->json([
            'user' => $after > 0 ? null : PesanPribadi::profil($user),
            'bisa_kirim' => PesanPribadi::bolehDihubungi($user, $uid),
            'status' => PesanPribadi::statusUser($user), // ikut tiap polling agar "Online" / terakhir online selalu segar
            'ada_lagi' => $adaLagi,
            // id pesan terakhir yang sudah dibaca lawan bicara (centang biru)
            'dibaca_lawan' => $p ? (int) $p->{$p->kolomBaca($user)} : 0,
            'pesan' => $pesan->map(fn ($m) => PesanPribadi::format($m, $uid))->values(),
        ]);
    }

    public function kirim(Request $request)
    {
        $this->cekAkses();
        $data = $request->validate([
            'penerima_id' => 'required|integer',
            'isi' => 'nullable|string|max:4000',
            'reply_to_id' => 'nullable|integer',
            'laporan_id' => 'nullable|integer',
            'work_order_id' => 'nullable|integer',
            'foto' => 'nullable|file|max:' . PesanPribadi::FOTO_MAKS_KB,
            'suara' => 'nullable|file|max:' . PesanPribadi::SUARA_MAKS_KB,
            'durasi' => 'nullable|integer|min:0|max:3600',
            'penting' => 'nullable|boolean',
        ]);

        try {
            $pesan = PesanPribadi::kirim(
                $this->uid(), (int) $data['penerima_id'], $data,
                $request->file('foto'), $request->file('suara'), $data['durasi'] ?? null,
            );
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
        $pesan->load(['replyTo', 'laporan', 'workOrder']);

        return response()->json(['success' => true, 'pesan' => PesanPribadi::format($pesan, $this->uid())]);
    }

    /** Lampiran (foto / suara) hanya untuk dua orang di percakapan. */
    public function lampiran(Pesan $pesan)
    {
        $this->cekAkses();
        abort_unless($pesan->percakapan && $pesan->percakapan->punya($this->uid()), 403);
        abort_unless($pesan->lampiran && Storage::disk('local')->exists($pesan->lampiran), 404);

        try {
            $isi = \App\Services\SandiPesan::dekripsi(Storage::disk('local')->get($pesan->lampiran));
        } catch (\RuntimeException $e) {
            abort(410, 'Lampiran tidak bisa dibuka.');
        }

        $header = [
            'Content-Type' => $pesan->lampiran_mime ?: 'application/octet-stream',
            'Cache-Control' => 'private, max-age=604800',
            'Accept-Ranges' => 'bytes',
            'X-Content-Type-Options' => 'nosniff',
        ];
        $total = strlen($isi);

        // Range (bytes=a-b) dibutuhkan Safari/iPhone untuk memutar audio
        if (preg_match('/^bytes=(\d*)-(\d*)$/', (string) request()->header('Range'), $m) && $total > 0) {
            if ($m[1] === '') {
                $mulai = max(0, $total - (int) $m[2]);
                $akhir = $total - 1;
            } else {
                $mulai = (int) $m[1];
                $akhir = $m[2] === '' ? $total - 1 : min((int) $m[2], $total - 1);
            }
            if ($mulai > $akhir || $mulai >= $total) {
                return response('', 416, ['Content-Range' => 'bytes */' . $total]);
            }

            return response(substr($isi, $mulai, $akhir - $mulai + 1), 206, $header + [
                'Content-Range' => "bytes {$mulai}-{$akhir}/{$total}",
                'Content-Length' => $akhir - $mulai + 1,
            ]);
        }

        return response($isi, 200, $header + ['Content-Length' => $total]);
    }
}
