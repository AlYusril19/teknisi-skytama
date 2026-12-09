<?php

namespace Tests\Feature;

use App\Jobs\SendTelegramNotification;
use App\Models\Reimburse;
use App\Services\KomentarReimburse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Tests\TestCase;

/** Judul notifikasi reimburse tampil tebal, tanpa tag <b> yang bocor sebagai teks (Telegram & pusat notifikasi). */
class NotifikasiReimburseTest extends TestCase
{
    use RefreshDatabase;

    public function test_judul_tebal_tanpa_tag_bocor(): void
    {
        $this->palsukanApi(['/api/get-user-admin' => \Illuminate\Support\Facades\Http::response([['id' => 1, 'name' => 'Admin', 'role' => 'admin', 'id_telegram' => 'tg1', 'status' => 'aktif']])]);
        session(['user_id' => 501, 'user_name' => 'Andi <Teknisi>']);
        $r = new Reimburse(['user_id' => '501', 'nominal' => 30000]);
        $r->id = 3;

        // pemanggil lama yang masih mengirim tag juga tetap bersih
        foreach (['⛽ Pengajuan reimburse BBM baru', '⛽ <b>Pengajuan reimburse BBM baru</b>'] as $judul) {
            KomentarReimburse::kabari($r, $judul, 'Bensin <beat>');
        }

        $pesan = [];
        Bus::assertDispatched(SendTelegramNotification::class, function ($job) use (&$pesan) {
            $pesan[] = (fn () => $this->data['message'] ?? '')->call($job);

            return true;
        });
        $this->assertCount(2, $pesan);
        foreach ($pesan as $p) {
            $this->assertStringStartsWith("<b>⛽ Pengajuan reimburse BBM baru</b>\n", $p);
            $this->assertStringNotContainsString('&lt;b&gt;', $p);
            $this->assertStringContainsString('Oleh: <b>Andi &lt;Teknisi&gt;</b>', $p); // nama & isi tetap di-escape
            $this->assertStringContainsString('<i>Bensin &lt;beat&gt;</i>', $p);
            // pusat notifikasi membuang tag lalu mengembalikan entitas: judul harus bersih
            $polos = html_entity_decode(strip_tags($p), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $this->assertSame('⛽ Pengajuan reimburse BBM baru', strtok($polos, "\n"));
        }
    }
}
