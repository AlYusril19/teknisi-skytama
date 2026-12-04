<?php

namespace App\Http\Controllers;

use App\Models\Reimburse;
use App\Models\ReimburseKomentar;
use App\Models\UserApi;
use App\Services\KomentarReimburse;
use Illuminate\Http\Request;

/**
 * Komentar (chat) admin <-> teknisi per pengajuan reimburse.
 * Format respons sama dengan ChatLaporanController sehingga modal chat (public/js/chat-laporan.js) dipakai ulang.
 */
class ChatReimburseController extends Controller
{
    public function fetch(Request $request, Reimburse $reimburse)
    {
        abort_unless(KomentarReimburse::bolehAkses($reimburse), 403);
        $userId = session('user_id');
        $after = (int) $request->query('after', 0);

        $komentar = ReimburseKomentar::where('reimburse_id', $reimburse->id)->where('id', '>', $after)->orderBy('id')->get();
        $lastId = $komentar->max('id') ?? $after;
        KomentarReimburse::tandaiDibaca($reimburse->id, (int) $lastId);

        return response()->json([
            'laporan' => [ // nama kunci disamakan dengan chat laporan
                'id' => $reimburse->id,
                'title' => $reimburse->loadMissing('kendaraan')->judul(),
                'status' => \App\Models\Reimburse::STATUS[$reimburse->status] ?? $reimburse->status,
            ],
            'last_id' => $lastId,
            'messages' => $komentar->map(fn ($k) => $this->format($k, $userId))->values(),
            'participants' => [],
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'reimburse_id' => 'required|integer|exists:reimburse,id',
            'komentar' => 'required|string|max:2000',
        ]);
        $reimburse = Reimburse::with('kendaraan')->findOrFail($data['reimburse_id']);
        abort_unless(KomentarReimburse::bolehAkses($reimburse), 403);

        $k = KomentarReimburse::tambah($reimburse, $data['komentar']);
        KomentarReimburse::kabari($reimburse, '💬 <b>Komentar baru pada reimburse</b>', $k->isi);

        return response()->json(['success' => true, 'message' => $this->format($k, session('user_id'))]);
    }

    private function format(ReimburseKomentar $k, $userId): array
    {
        $user = UserApi::getUserById($k->user_id);

        return [
            'id' => $k->id,
            'user_id' => $k->user_id,
            'is_me' => $k->user_id == $userId,
            'name' => $user['name'] ?? 'Unknown',
            'role' => $user['role'] ?? null,
            'photo' => ! empty($user['photo']) ? config('api.base_url') . '/storage/' . $user['photo'] : null,
            'komentar' => $k->isi,
            'mentions' => [],
            'mentions_me' => false,
            'reply_to' => null,
            'time' => $k->created_at?->format('H:i'),
            'date' => $k->created_at?->toDateString(),
            'created_at' => $k->created_at?->diffForHumans(),
        ];
    }
}
