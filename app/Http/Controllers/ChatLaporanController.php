<?php

namespace App\Http\Controllers;

use App\Models\ChatLaporan;
use App\Models\LaporanKerja;
use App\Models\UserApi;
use App\Services\NotifikasiService;
use Illuminate\Http\Request;

class ChatLaporanController extends Controller
{
    /**
     * Ambil komentar sebuah laporan.
     * ?after={id} hanya mengembalikan komentar yang lebih baru (dipakai polling),
     * sehingga tiap polling tidak mengirim ulang seluruh riwayat.
     */
    public function fetch(Request $request, LaporanKerja $laporan)
    {
        abort_unless(NotifikasiService::bolehAkses($laporan), 403);

        $userId = session('user_id');
        $after = (int) $request->query('after', 0);

        $komentars = $laporan->komentar()
            ->with('replyTo')
            ->where('id', '>', $after)
            ->orderBy('id')
            ->get();

        $lastId = $komentars->max('id') ?? $after;
        if ($lastId > 0) {
            NotifikasiService::tandaiDibaca($laporan->id, $lastId, $userId);
        }

        $response = [
            'laporan' => [
                'id' => $laporan->id,
                'title' => NotifikasiService::judulLaporan($laporan),
                'status' => $laporan->status,
                'tanggal' => $laporan->tanggal_kegiatan,
                // tombol "Lihat laporan" di modal: halaman detail untuk panel admin; portal lain memakai modal detail di halamannya
                'url' => \App\Services\HakAkses::portal(session('user_role')) === 'admin' && punyaIzin('laporan.lihat')
                    ? route('laporan-admin.show', $laporan->id) : null,
            ],
            'last_id' => $lastId,
            'messages' => $komentars->map(fn ($k) => $this->formatKomentar($k, $userId))->values(),
        ];

        // daftar user untuk @mention, dikirim saat chat pertama kali dibuka
        if ($after === 0) {
            $response['participants'] = collect(NotifikasiService::peserta($laporan))
                ->reject(fn ($p) => $p['id'] == $userId)
                ->values();
        }

        return response()->json($response);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'laporan_id' => 'required|exists:laporan_kerja,id',
            'komentar' => 'required|string|max:2000',
            'reply_to_id' => 'nullable|integer',
            'mention_ids' => 'nullable|array|max:20',
            'mention_ids.*' => 'integer',
        ]);

        $laporan = LaporanKerja::findOrFail($data['laporan_id']);
        abort_unless(NotifikasiService::bolehAkses($laporan), 403);

        $userId = session('user_id');
        $isi = trim($data['komentar']);

        // balasan hanya boleh ke komentar di laporan yang sama
        $replyToId = null;
        if (! empty($data['reply_to_id'])) {
            $replyToId = ChatLaporan::where('laporan_id', $laporan->id)
                ->whereKey($data['reply_to_id'])
                ->value('id');
        }

        // mention hanya untuk user yang terkait laporan dan namanya benar-benar ada di teks
        $mentions = [];
        if (! empty($data['mention_ids'])) {
            foreach (NotifikasiService::peserta($laporan) as $peserta) {
                if ($peserta['id'] != $userId
                    && in_array($peserta['id'], $data['mention_ids'])
                    && str_contains($isi, '@' . $peserta['name'])) {
                    $mentions[] = (int) $peserta['id'];
                }
            }
        }

        $komentar = ChatLaporan::create([
            'laporan_id' => $laporan->id,
            'user_id' => $userId,
            'reply_to_id' => $replyToId,
            'isi' => $isi,
            'mentions' => $mentions ?: null,
            'is_read' => false,
        ]);
        $komentar->load('replyTo');

        \App\Services\PusatNotifikasi::catatKomentar($laporan, $komentar, $mentions);
        NotifikasiService::kirimTelegramMention($laporan, $komentar, $mentions);

        // pesan sendiri otomatis dianggap sudah dibaca
        NotifikasiService::tandaiDibaca($laporan->id, $komentar->id, $userId);

        return response()->json([
            'success' => true,
            'message' => $this->formatKomentar($komentar, $userId),
        ]);
    }

    /**
     * Jumlah komentar belum dibaca per laporan: { "5": 2, "9": 1 }.
     * Dipertahankan untuk kompatibilitas URL lama /chat-laporan/show.
     */
    public function show()
    {
        return response()->json(NotifikasiService::ringkasan()['per_laporan']);
    }

    /** Isi lonceng notifikasi di navbar. */
    public function notifikasi()
    {
        return response()->json(NotifikasiService::ringkasan());
    }

    /** Tandai semua komentar yang terlihat oleh user sebagai sudah dibaca. */
    public function bacaSemua()
    {
        foreach (NotifikasiService::unreadPerLaporan() as $row) {
            NotifikasiService::tandaiDibaca($row->laporan_id, $row->last_id);
        }

        return response()->json(['success' => true]);
    }

    private function formatKomentar(ChatLaporan $komentar, $userId): array
    {
        $user = UserApi::getUserById($komentar->user_id);

        return [
            'id' => $komentar->id,
            'user_id' => $komentar->user_id,
            'is_me' => $komentar->user_id == $userId,
            'name' => $user['name'] ?? 'Unknown',
            'role' => $user['role'] ?? null,
            'photo' => ! empty($user['photo']) ? config('api.base_url') . '/storage/' . $user['photo'] : null,
            'komentar' => $komentar->isi,
            'mentions' => collect($komentar->mentions ?? [])->map(fn ($id) => [
                'id' => (int) $id,
                'name' => UserApi::getUserById($id)['name'] ?? null,
            ])->filter(fn ($m) => $m['name'])->values(),
            'mentions_me' => in_array((int) $userId, array_map('intval', $komentar->mentions ?? []), true),
            'reply_to' => $komentar->replyTo ? [
                'id' => $komentar->replyTo->id,
                'name' => UserApi::getUserById($komentar->replyTo->user_id)['name'] ?? 'Unknown',
                'komentar' => \Illuminate\Support\Str::limit($komentar->replyTo->isi, 120),
            ] : null,
            'time' => $komentar->created_at?->format('H:i'),
            'date' => $komentar->created_at?->toDateString(),
            'created_at' => $komentar->created_at?->diffForHumans(),
        ];
    }
}
