<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderKomentar;
use App\Services\HakAkses;
use App\Services\KomentarWorkOrder;
use Illuminate\Http\Request;

/**
 * Komentar terbuka per work order (tim teknisi WO + admin berizin work order).
 * Format respons sama dengan ChatLaporanController sehingga modal chat (public/js/chat-laporan.js) dipakai ulang;
 * admin bisa memilih "Private" di modal → dikirim sebagai pesan pribadi terkait WO.
 */
class ChatWorkOrderController extends Controller
{
    public function fetch(Request $request, WorkOrder $workOrder)
    {
        abort_unless(KomentarWorkOrder::adaTabel(), 404);
        abort_unless(KomentarWorkOrder::bolehAkses($workOrder), 403);
        $userId = (int) session('user_id');
        $after = (int) $request->query('after', 0);

        $komentar = WorkOrderKomentar::where('work_order_id', $workOrder->id)->where('id', '>', $after)->orderBy('id')->get();
        $lastId = (int) ($komentar->max('id') ?? $after);
        KomentarWorkOrder::tandaiDibaca($workOrder->id, $lastId);

        $nama = User::whereIn('id', $komentar->pluck('user_id')->unique())->get(['id', 'name', 'role', 'photo'])->keyBy('id');

        return response()->json([
            'laporan' => [ // nama kunci disamakan dengan chat laporan
                'id' => $workOrder->id,
                'title' => $workOrder->nomor . ' · ' . ($workOrder->jenis->nama ?? 'Work order'),
                'status' => \App\Models\WorkOrder::STATUS[$workOrder->status] ?? $workOrder->status,
            ],
            'last_id' => $lastId,
            'messages' => $komentar->map(fn ($k) => $this->format($k, $userId, $nama[$k->user_id] ?? null))->values(),
            // penerima komentar private: hanya admin yang memakainya
            'participants' => $after === 0 ? collect(KomentarWorkOrder::peserta($workOrder))->reject(fn ($p) => $p['id'] === $userId)->values() : [],
        ]);
    }

    public function store(Request $request)
    {
        abort_unless(KomentarWorkOrder::adaTabel(), 404);
        $data = $request->validate([
            'work_order_id' => 'required|integer',
            'komentar' => 'required|string|max:2000',
        ]);
        $wo = WorkOrder::findOrFail($data['work_order_id']);
        abort_unless(KomentarWorkOrder::bolehAkses($wo), 403);

        $k = KomentarWorkOrder::tambah($wo, $data['komentar']);
        $u = User::find($k->user_id);

        return response()->json(['success' => true, 'message' => $this->format($k, (int) session('user_id'), $u)]);
    }

    private function format(WorkOrderKomentar $k, int $userId, ?User $u): array
    {
        return [
            'id' => $k->id,
            'user_id' => $k->user_id,
            'is_me' => (int) $k->user_id === $userId,
            'name' => $u->name ?? ((int) $k->user_id === $userId ? session('user_name') : 'User #' . $k->user_id),
            'role' => $u ? (HakAkses::peran(HakAkses::peranUntuk($u->id, $u->role))['nama'] ?? $u->role) : null,
            'photo' => $u && $u->photo ? config('api.base_url') . '/storage/' . $u->photo : null,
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
