<?php

namespace App\Services;

use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderKomentar;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Komentar work order: hak akses, peserta, tanda baca, dan notifikasi (pusat notifikasi di aplikasi saja,
 * tanpa Telegram, supaya tidak membanjiri). Format JSON memakai modal chat bersama (public/js/chat-laporan.js).
 */
class KomentarWorkOrder
{
    private static ?bool $ada = null;

    public static function adaTabel(): bool
    {
        return self::$ada ??= Schema::hasTable('work_order_komentar') && Schema::hasTable('work_order_komentar_reads');
    }

    public static function reset(): void
    {
        self::$ada = null;
    }

    /** Admin berizin work order, atau teknisi yang ditugaskan di WO ini. */
    public static function bolehAkses(WorkOrder $wo, $userId = null, ?string $role = null): bool
    {
        $userId = (int) ($userId ?? session('user_id'));
        $role = $role ?? session('user_role');
        if (HakAkses::portal($role) === 'admin') {
            return HakAkses::punya('work_order', $role);
        }

        return $wo->loadMissing('penugasan')->ditugaskanKe($userId);
    }

    /**
     * Tim WO + siapa pun yang sudah berkomentar (calon penerima notifikasi & komentar private).
     *
     * @return array<int, array{id:int, name:string, label:string}>
     */
    public static function peserta(WorkOrder $wo): array
    {
        $label = [];
        foreach ($wo->loadMissing('penugasan')->penugasan as $t) {
            $label[(int) $t->user_id] ??= $t->utama ? 'Teknisi utama' : 'Tim WO';
        }
        if (self::adaTabel()) {
            foreach (WorkOrderKomentar::where('work_order_id', $wo->id)->distinct()->pluck('user_id') as $id) {
                $label[(int) $id] ??= 'Ikut berdiskusi';
            }
        }
        $nama = User::whereIn('id', array_keys($label))->pluck('name', 'id');

        $hasil = [];
        foreach ($label as $id => $l) {
            $hasil[] = ['id' => $id, 'name' => $nama[$id] ?? ('User #' . $id), 'label' => $l];
        }

        return $hasil;
    }

    public static function tandaiDibaca(int $woId, int $lastId, $userId = null): void
    {
        $userId = (int) ($userId ?? session('user_id'));
        if (! $userId || $lastId <= 0 || ! self::adaTabel()) {
            return;
        }
        $baris = DB::table('work_order_komentar_reads')->where('work_order_id', $woId)->where('user_id', $userId)->first();
        if (! $baris) {
            DB::table('work_order_komentar_reads')->insert(['work_order_id' => $woId, 'user_id' => $userId, 'last_read_id' => $lastId, 'created_at' => now(), 'updated_at' => now()]);
        } elseif ($baris->last_read_id < $lastId) {
            DB::table('work_order_komentar_reads')->where('id', $baris->id)->update(['last_read_id' => $lastId, 'updated_at' => now()]);
        }
    }

    /** Jumlah komentar orang lain yang belum dibaca di satu WO. */
    public static function belumDibaca(int $woId, $userId = null): int
    {
        $userId = (int) ($userId ?? session('user_id'));
        if (! self::adaTabel()) {
            return 0;
        }
        $last = (int) DB::table('work_order_komentar_reads')->where('work_order_id', $woId)->where('user_id', $userId)->value('last_read_id');

        return WorkOrderKomentar::where('work_order_id', $woId)->where('user_id', '!=', $userId)->where('id', '>', $last)->count();
    }

    public static function tambah(WorkOrder $wo, string $isi, $userId = null): WorkOrderKomentar
    {
        $k = WorkOrderKomentar::create(['work_order_id' => $wo->id, 'user_id' => (int) ($userId ?? session('user_id')), 'isi' => trim($isi)]);
        self::tandaiDibaca($wo->id, $k->id, $k->user_id);
        self::kabari($wo, $k);

        return $k;
    }

    /** URL halaman WO sesuai portal penerima, langsung membuka diskusinya. */
    public static function url(WorkOrder $wo, ?string $role): string
    {
        return HakAkses::portal($role) === 'admin'
            ? route('work-order.show', ['workOrder' => $wo->id, 'komentar_wo' => $wo->id])
            : route('tugas.show', ['workOrder' => $wo->id, 'komentar_wo' => $wo->id]);
    }

    /** Pusat notifikasi untuk tim WO & peserta diskusi (kecuali penulis). Tidak ke Telegram. */
    private static function kabari(WorkOrder $wo, WorkOrderKomentar $k): void
    {
        try {
            $penerima = collect(self::peserta($wo))->pluck('id')->map(fn ($id) => (int) $id)->reject(fn ($id) => $id === (int) $k->user_id);
            if ($penerima->isEmpty()) {
                return;
            }
            $nama = session('user_name') ?: (User::find($k->user_id)->name ?? 'Seseorang');
            $isi = $nama . ': ' . Str::limit($k->isi, 300) . "\n" . $wo->nomor . ' · ' . ($wo->jenis->nama ?? 'Work order');
            $roles = DB::table('users')->whereIn('id', $penerima)->pluck('role', 'id');
            foreach ($penerima->groupBy(fn ($id) => HakAkses::portal(HakAkses::peranUntuk($id, $roles[$id] ?? null)) === 'admin' ? 'admin' : 'teknisi') as $portal => $ids) {
                PusatNotifikasi::catat($ids, 'komentar', 'Komentar baru di ' . $wo->nomor, $isi, self::url($wo, $portal === 'admin' ? 'admin' : 'staff'));
            }
        } catch (\Throwable $e) {
            Log::info('Notifikasi komentar WO tidak tercatat: ' . $e->getMessage());
        }
    }
}
