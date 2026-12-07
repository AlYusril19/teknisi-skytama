<?php

namespace Tests\Feature;

use App\Models\JenisPekerjaan;
use App\Models\WorkOrder;
use App\Models\WorkOrderTeknisi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Tugas work order muncul di lonceng notifikasi teknisi (dulu hanya angka di menu Tugas). */
class NotifikasiTugasWoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->palsukanApi();
    }

    private function wo(string $status, array $isi = []): WorkOrder
    {
        return WorkOrder::create($isi + [
            'nomor' => 'WO-N' . random_int(100000, 999999),
            'jenis_pekerjaan_id' => JenisPekerjaan::where('kode', 'perbaikan')->value('id'),
            'prioritas' => 'normal', 'cakupan' => 'pelanggan', 'deskripsi' => 'uji notifikasi', 'status' => $status,
        ]);
    }

    private function tugaskan(WorkOrder $wo, int $uid): void
    {
        WorkOrderTeknisi::create(['work_order_id' => $wo->id, 'user_id' => $uid, 'utama' => true]);
    }

    public function test_tugas_baru_dan_pekerjaan_belum_diambil_muncul_di_lonceng(): void
    {
        $tugas = $this->wo('ditugaskan', ['urgen' => true]);
        $this->tugaskan($tugas, 501);
        $jalan = $this->wo('dikerjakan'); // sudah dikerjakan: tidak lagi jadi notifikasi
        $this->tugaskan($jalan, 501);
        $orangLain = $this->wo('ditugaskan');
        $this->tugaskan($orangLain, 502);
        $this->wo('baru');
        $this->wo('baru');

        $data = $this->masuk(501, 'staff')->getJson('/notifikasi')->assertOk()->json();

        $judul = collect($data['items'])->pluck('title')->all();
        $this->assertSame(['🚨 URGEN · Tugas baru: ' . $tugas->nomor, 'Pekerjaan belum diambil'], $judul);
        $this->assertSame(route('tugas.show', $tugas->id), $data['items'][0]['url']);
        $this->assertSame(3, $data['total'], '1 tugas baru + 2 pekerjaan belum diambil');
    }

    public function test_tugas_hilang_setelah_dikerjakan(): void
    {
        $wo = $this->wo('ditugaskan');
        $this->tugaskan($wo, 501);
        $this->assertSame(1, $this->masuk(501, 'staff')->getJson('/notifikasi')->json('total'));

        $wo->update(['status' => 'dikerjakan']);
        $this->assertSame(0, $this->masuk(501, 'staff')->getJson('/notifikasi')->json('total'));
    }

    public function test_helper_magang_ikut_dan_admin_tidak_berubah(): void
    {
        $wo = $this->wo('ditugaskan');
        $this->tugaskan($wo, 503);

        $this->assertSame(1, $this->masuk(503, 'magang')->getJson('/notifikasi')->json('total'));
        $admin = collect($this->masuk(1, 'superadmin', 'Super')->getJson('/notifikasi')->json('items'))->pluck('title')->all();
        $this->assertNotContains('Tugas baru: ' . $wo->nomor, $admin);
    }
}
