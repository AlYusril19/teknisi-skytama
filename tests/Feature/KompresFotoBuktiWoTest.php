<?php

namespace Tests\Feature;

use App\Models\JenisPekerjaan;
use App\Models\WorkOrder;
use App\Models\WorkOrderJadwalUlang;
use App\Models\WorkOrderTeknisi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Foto bukti di halaman tugas (jadwal ulang, garansi, pengecualian) dikompres server seperti foto aksi WO. */
class KompresFotoBuktiWoTest extends TestCase
{
    use RefreshDatabase;

    private const TEKNISI = 701;

    protected function setUp(): void
    {
        parent::setUp();
        $this->palsukanApi();
        Storage::fake('public');
    }

    private function wo(): WorkOrder
    {
        $wo = WorkOrder::create([
            'nomor' => 'WO-U' . random_int(100000, 999999),
            'jenis_pekerjaan_id' => JenisPekerjaan::where('kode', 'perbaikan')->value('id'),
            'prioritas' => 'normal', 'cakupan' => 'tanpa', 'deskripsi' => 'uji foto', 'status' => 'ditugaskan',
            'jadwal' => now()->addHour(),
        ]);
        WorkOrderTeknisi::create(['work_order_id' => $wo->id, 'user_id' => self::TEKNISI, 'utama' => true, 'ditugaskan_oleh' => self::TEKNISI]);

        return $wo;
    }

    private function kirim(WorkOrder $wo, UploadedFile $foto)
    {
        return $this->masuk(self::TEKNISI, 'staff', 'Teknisi Uji')->post(route('tugas.jadwal-ulang', $wo->id), [
            'alasan' => 'rumah kosong', 'jadwal_baru' => now()->addDay()->format('Y-m-d H:i'), 'foto' => $foto,
        ]);
    }

    public function test_foto_jadwal_ulang_dikompres_maks_1280(): void
    {
        $wo = $this->wo();
        $this->kirim($wo, UploadedFile::fake()->image('rumah.jpg', 3000, 2000))->assertSessionHasNoErrors();

        $path = WorkOrderJadwalUlang::where('work_order_id', $wo->id)->value('foto');
        $this->assertNotNull($path);
        $this->assertStringStartsWith('jadwal_ulang/', $path);
        Storage::disk('public')->assertExists($path);
        [$w, $h] = getimagesizefromstring(Storage::disk('public')->get($path));
        $this->assertSame(1280, max($w, $h), 'sisi terpanjang diperkecil ke 1280 px');
    }

    public function test_foto_webp_dari_browser_diterima(): void
    {
        if (! function_exists('imagewebp')) {
            $this->markTestSkipped('GD tanpa WebP');
        }
        $tmp = tempnam(sys_get_temp_dir(), 'wp');
        $img = imagecreatetruecolor(800, 600);
        imagewebp($img, $tmp, 60);
        $wo = $this->wo();
        $this->kirim($wo, new UploadedFile($tmp, 'rumah.webp', 'image/webp', null, true))->assertSessionHasNoErrors();
        $this->assertNotNull(WorkOrderJadwalUlang::where('work_order_id', $wo->id)->value('foto'));
    }
}
