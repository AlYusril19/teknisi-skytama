<?php

namespace Tests\Feature;

use App\Jobs\SendTelegramNotification;
use App\Models\JenisPekerjaan;
use App\Models\Notifikasi;
use App\Models\Pesan;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderKomentar;
use App\Models\WorkOrderTeknisi;
use App\Services\KomentarWorkOrder;
use App\Services\PesanPribadi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Tests\TestCase;

/** Komentar terbuka di work order + komentar private (pesan pribadi terkait WO) dari admin. */
class KomentarWorkOrderTest extends TestCase
{
    use RefreshDatabase;

    private const ADMIN = 101;
    private const TEKNISI = 501;
    private const LAIN = 502;

    private WorkOrder $wo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->palsukanApi();
        KomentarWorkOrder::reset();
        PesanPribadi::reset();
        foreach ([self::ADMIN => 'kepala_teknisi', self::TEKNISI => 'staff', self::LAIN => 'staff'] as $id => $role) {
            User::forceCreate(['id' => $id, 'name' => "User {$id}", 'email' => "u{$id}@uji.test", 'password' => 'x', 'role' => $role, 'status' => 'aktif']);
        }
        $this->wo = WorkOrder::create(['nomor' => 'WO-K001', 'jenis_pekerjaan_id' => JenisPekerjaan::where('kode', 'perbaikan')->value('id'),
            'prioritas' => 'normal', 'cakupan' => 'pelanggan', 'deskripsi' => 'internet mati', 'status' => 'ditugaskan']);
        WorkOrderTeknisi::create(['work_order_id' => $this->wo->id, 'user_id' => self::TEKNISI, 'utama' => true]);
    }

    public function test_tim_dan_admin_berdiskusi_teknisi_lain_ditolak(): void
    {
        $this->masuk(self::TEKNISI, 'staff', 'User 501')->postJson(route('chat-wo.store'), ['work_order_id' => $this->wo->id, 'komentar' => 'Material kurang 1 roll'])
            ->assertOk()->assertJsonPath('message.komentar', 'Material kurang 1 roll');
        $this->masuk(self::ADMIN, 'kepala_teknisi', 'User 101')->postJson(route('chat-wo.store'), ['work_order_id' => $this->wo->id, 'komentar' => 'Ambil di gudang'])->assertOk();

        $this->masuk(self::TEKNISI, 'staff')->getJson(route('chat-wo.fetch', $this->wo->id))->assertOk()
            ->assertJsonCount(2, 'messages')->assertJsonPath('messages.1.name', 'User 101')->assertJsonPath('laporan.title', fn ($t) => str_contains($t, 'WO-K001'));

        // teknisi yang tidak ditugaskan tidak bisa membaca / menulis
        $this->masuk(self::LAIN, 'staff')->getJson(route('chat-wo.fetch', $this->wo->id))->assertForbidden();
        $this->masuk(self::LAIN, 'staff')->postJson(route('chat-wo.store'), ['work_order_id' => $this->wo->id, 'komentar' => 'x'])->assertForbidden();
        $this->assertSame(2, WorkOrderKomentar::count());

        // notifikasi di aplikasi untuk teknisi (komentar admin), tanpa Telegram
        $n = Notifikasi::where('user_id', self::TEKNISI)->where('judul', 'like', '%WO-K001%')->first();
        $this->assertNotNull($n);
        $this->assertStringContainsString('komentar_wo=' . $this->wo->id, $n->url);
        Bus::assertNotDispatchedAfterResponse(SendTelegramNotification::class);

        // tombol komentar + badge belum dibaca di halaman tugas teknisi
        $this->masuk(self::ADMIN, 'kepala_teknisi', 'User 101')->postJson(route('chat-wo.store'), ['work_order_id' => $this->wo->id, 'komentar' => 'Sudah?'])->assertOk();
        $this->masuk(self::TEKNISI, 'staff')->get(route('tugas.show', $this->wo->id))->assertOk()
            ->assertSee('data-chat-wo="' . $this->wo->id . '"', false)->assertSee('notif-chat', false);
        $this->masuk(self::ADMIN, 'kepala_teknisi')->get(route('work-order.show', $this->wo->id))->assertOk()->assertSee('data-chat-wo="' . $this->wo->id . '"', false);
    }

    public function test_komentar_private_admin_ke_tim_wo(): void
    {
        $this->masuk(self::ADMIN, 'kepala_teknisi', 'User 101')->getJson(route('chat-wo.fetch', $this->wo->id))
            ->assertJsonPath('participants.0.id', self::TEKNISI);

        $this->masuk(self::ADMIN, 'kepala_teknisi', 'User 101')->postJson(route('pesan.kirim'), ['penerima_id' => self::TEKNISI, 'work_order_id' => $this->wo->id, 'isi' => 'Pelanggan minta datang sore'])
            ->assertOk()->assertJsonPath('pesan.laporan.judul', 'WO-K001');
        $this->assertSame($this->wo->id, (int) Pesan::first()->work_order_id);
        $this->assertSame(0, WorkOrderKomentar::count(), 'tidak masuk diskusi terbuka');
        Bus::assertDispatchedAfterResponseTimes(SendTelegramNotification::class, 1); // terkait pekerjaan → ikut Telegram

        // teknisi melihat chip WO yang menuju halaman tugasnya
        $this->masuk(self::TEKNISI, 'staff')->getJson(route('pesan.fetch', self::ADMIN))
            ->assertJsonPath('pesan.0.laporan.url', route('tugas.show', ['workOrder' => $this->wo->id, 'komentar_wo' => $this->wo->id]));

        // penerima yang bukan tim WO ditolak
        $this->masuk(self::ADMIN, 'kepala_teknisi', 'User 101')->postJson(route('pesan.kirim'), ['penerima_id' => self::LAIN, 'work_order_id' => $this->wo->id, 'isi' => 'x'])
            ->assertStatus(422);
    }
}
