<?php

namespace Tests\Feature;

use App\Jobs\SendTelegramNotification;
use App\Models\JenisPekerjaan;
use App\Models\Notifikasi;
use App\Models\WorkOrder;
use App\Models\WorkOrderTeknisi;
use App\Services\PengingatWorkOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * WO yang belum diambil teknisi selama N menit (bawaan 30) di jam 08:00–21:00 dikabarkan ke semua pemegang
 * izin Work Order; admin bisa menjeda per WO dengan durasi & alasan.
 */
class PengingatWorkOrderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->palsukanApi();
        $this->travelTo(now()->setDate(2026, 12, 8)->setTime(10, 0));
        foreach ([801 => ['superadmin', 'aktif'], 802 => ['kepala_teknisi', 'aktif'], 803 => ['admin', 'aktif'],
            804 => ['staff', 'aktif'], 805 => ['kepala_teknisi', 'nonaktif']] as $id => [$role, $status]) {
            DB::table('users')->insert(['id' => $id, 'name' => "User {$id}", 'email' => "u{$id}@uji.test", 'password' => 'x',
                'role' => $role, 'status' => $status, 'id_telegram' => 'tg' . $id]);
        }
    }

    private function wo(int $menitLalu, array $isi = []): WorkOrder
    {
        $wo = WorkOrder::create($isi + [
            'nomor' => 'WO-P' . random_int(100000, 999999),
            'jenis_pekerjaan_id' => JenisPekerjaan::where('kode', 'perbaikan')->value('id'),
            'prioritas' => 'normal', 'cakupan' => 'pelanggan', 'deskripsi' => 'uji pengingat', 'status' => 'baru',
        ]);
        $wo->forceFill(['created_at' => now()->subMinutes($menitLalu), 'antre_at' => now()->subMinutes($menitLalu)])->save();

        return $wo->fresh();
    }

    private function chatTerkirim(): array
    {
        $chat = [];
        Bus::assertDispatched(SendTelegramNotification::class, function ($job) use (&$chat) {
            $chat[] = (fn () => $this->data)->call($job)['chat_id'];

            return true;
        });
        sort($chat);

        return $chat;
    }

    public function test_wo_terlambat_dikabarkan_ke_semua_pemegang_izin_work_order(): void
    {
        $telat = $this->wo(40, ['urgen' => true]);
        $this->wo(10); // belum 30 menit
        $diambil = $this->wo(60);
        WorkOrderTeknisi::create(['work_order_id' => $diambil->id, 'user_id' => 804, 'utama' => true]);
        $this->wo(90, ['status' => 'ditugaskan']);

        $this->assertSame(1, PengingatWorkOrder::jalankan('tok'));

        $this->assertSame(['tg801', 'tg802'], $this->chatTerkirim(), 'superadmin & kepala teknisi; admin tanpa izin WO, staf, dan akun nonaktif tidak');
        $n = Notifikasi::where('jenis', 'wo')->orderBy('user_id')->get();
        $this->assertSame([801, 802], $n->pluck('user_id')->map(fn ($x) => (int) $x)->all());
        $this->assertStringContainsString($telat->nomor, $n[0]->isi);
        $this->assertSame(route('work-order.show', $telat->id), $n[0]->url);
        $this->assertNotNull($telat->fresh()->pengingat_at);

        // tidak diulang sebelum 30 menit, diulang setelahnya
        $this->assertSame(0, PengingatWorkOrder::jalankan('tok'));
        $this->travel(31)->minutes();
        $this->assertSame(2, PengingatWorkOrder::jalankan('tok'), 'diulang + WO 10 menit tadi kini juga terlambat');
    }

    public function test_hanya_di_jam_pengingat_dan_jadwal_dihitung_dari_jadwalnya(): void
    {
        $this->wo(120);
        $this->travelTo(now()->setTime(21, 30));
        $this->assertSame(0, PengingatWorkOrder::jalankan('tok'), 'di luar 08:00–21:00');
        $this->travelTo(now()->addDay()->setTime(7, 59));
        $this->assertSame(0, PengingatWorkOrder::jalankan('tok'));
        $this->travelTo(now()->setTime(8, 0));
        $this->assertSame(1, PengingatWorkOrder::jalankan('tok'), 'WO semalam dikabarkan begitu jam pengingat mulai');

        // WO dijadwalkan nanti: belum terlambat sampai 30 menit setelah jadwalnya
        $jadwal = $this->wo(300, ['jadwal' => now()->addHour()]);
        $this->travel(80)->minutes();
        $this->assertFalse(PengingatWorkOrder::terlambat()->contains('id', $jadwal->id));
        $this->travel(15)->minutes();
        $this->assertTrue(PengingatWorkOrder::terlambat()->contains('id', $jadwal->id));
    }

    public function test_admin_menjeda_dengan_durasi_dan_alasan(): void
    {
        $wo = $this->wo(45);
        $admin = fn () => $this->masuk(801, 'superadmin', 'User 801');

        $admin()->post(route('work-order.jeda-pengingat', $wo->id), ['lama' => 2, 'satuan' => 'jam'])->assertSessionHasErrors('alasan');
        $admin()->post(route('work-order.jeda-pengingat', $wo->id), ['lama' => 73, 'satuan' => 'jam', 'alasan' => 'x'])->assertSessionHasErrors('lama');
        $admin()->post(route('work-order.jeda-pengingat', $wo->id), ['lama' => 2, 'satuan' => 'jam', 'alasan' => 'Menunggu konfirmasi pelanggan'])
            ->assertSessionHas('success');

        $wo->refresh();
        $this->assertSame(now()->addHours(2)->toDateTimeString(), $wo->pengingat_jeda_sampai->toDateTimeString());
        $this->assertSame('Menunggu konfirmasi pelanggan', $wo->pengingat_jeda_alasan);
        $this->assertSame(801, (int) $wo->pengingat_jeda_oleh);
        $this->assertSame(1, DB::table('work_order_log')->where('work_order_id', $wo->id)->where('aksi', 'jeda_pengingat')->count());
        $admin()->get(route('work-order.show', $wo->id))->assertOk()->assertSee('dijeda')->assertSee('Menunggu konfirmasi pelanggan');

        $this->assertSame(0, PengingatWorkOrder::jalankan('tok'), 'selama jeda');
        $this->travel(121)->minutes();
        $this->assertSame(1, PengingatWorkOrder::jalankan('tok'), 'jeda habis, langsung diingatkan lagi');

        $admin()->post(route('work-order.jeda-pengingat', $wo->id), ['lama' => 15, 'satuan' => 'menit', 'alasan' => 'Teknisi sedang di jalan']);
        $admin()->post(route('work-order.lanjutkan-pengingat', $wo->id))->assertSessionHas('success');
        $this->assertNull($wo->fresh()->pengingat_jeda_sampai);
    }

    public function test_lonceng_pemegang_izin_dan_pemicu_setelah_request(): void
    {
        $wo = $this->wo(35);

        $judul = fn ($id, $role) => collect($this->masuk($id, $role)->getJson('/notifikasi')->json('items'))->pluck('title')->all();
        $this->assertContains('WO belum diambil teknisi', $judul(801, 'superadmin'));
        $this->assertNotContains('WO belum diambil teknisi', $judul(804, 'staff'));

        // request web biasa (mis. lonceng teknisi) memicu pengingat setelah respons, dengan token user tsb
        Cache::forget('fsm:pengingat-wo:cek');
        $this->masuk(804, 'staff')->getJson('/notifikasi')->assertOk();
        $this->assertNotNull($wo->fresh()->pengingat_at);
        Bus::assertDispatched(SendTelegramNotification::class, fn ($job) => (fn () => $this->token)->call($job) === 'tok-uji');
    }
}
