<?php

namespace Tests\Feature;

use App\Jobs\SendTelegramNotification;
use App\Models\ChatLaporan;
use App\Models\LaporanKerja;
use App\Models\Notifikasi;
use App\Models\Teknisi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Pusat notifikasi: riwayat notifikasi per user (Telegram + komentar laporan), dan notifikasi komentar
 * yang menuju laporan yang dikomentari.
 */
class PusatNotifikasiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->palsukanApi();
        foreach ([22 => ['Rifaldi', 'staff', 'aktif'], 23 => ['Helper C', 'magang', 'aktif'], 24 => ['Lama', 'staff', 'nonaktif']] as $id => [$nama, $role, $status]) {
            DB::table('users')->insert(['id' => $id, 'name' => $nama, 'email' => "u{$id}@uji.test", 'password' => 'x',
                'role' => $role, 'status' => $status, 'id_telegram' => 'tg' . $id]);
            $this->penggunaGudang[$id] = ['name' => $nama, 'role' => $role];
        }
    }

    private function laporan(array $isi = []): LaporanKerja
    {
        $l = LaporanKerja::create($isi + [
            'user_id' => 22, 'tanggal_kegiatan' => '2026-12-07', 'jam_mulai' => '08:00:00', 'jam_selesai' => '10:00:00',
            'jenis_kegiatan' => 'project', 'keterangan_kegiatan' => 'Splicing', 'alamat_kegiatan' => 'Leminggir', 'status' => 'selesai',
        ]);
        Teknisi::create(['laporan_id' => $l->id, 'teknisi_id' => 23, 'helper' => true]);

        return $l;
    }

    public function test_komentar_tercatat_untuk_tim_dan_menuju_laporan(): void
    {
        $l = $this->laporan();

        $this->masuk(1, 'superadmin', 'Super')->postJson('/chat-laporan', [
            'laporan_id' => $l->id, 'komentar' => '@Rifaldi foto splicing kurang jelas', 'mention_ids' => [22],
        ])->assertSuccessful();

        $riwayat = Notifikasi::orderBy('user_id')->get();
        $this->assertSame([22, 23], $riwayat->pluck('user_id')->all(), 'pembuat & helper, bukan penulis');
        $this->assertSame(['mention', 'komentar'], $riwayat->pluck('jenis')->all());
        $this->assertSame(route('notifikasi.laporan', $l->id), $riwayat[0]->url);
        $this->assertStringContainsString('Super: @Rifaldi foto splicing kurang jelas', $riwayat[0]->isi);
        $this->assertSame($l->id, (int) $riwayat[1]->laporan_id);

        // Telegram mention menautkan laporannya dan tidak mencatat riwayat kedua
        Bus::assertDispatched(SendTelegramNotification::class, function ($job) use ($l) {
            $data = (fn () => $this->data)->call($job);

            return str_contains($data['message'], route('notifikasi.laporan', $l->id));
        });
        $this->assertSame(1, Notifikasi::where('user_id', 22)->count());

        // balasan teknisi: superadmin (peserta diskusi) ikut tercatat
        $this->masuk(22, 'staff', 'Rifaldi')->postJson('/chat-laporan', ['laporan_id' => $l->id, 'komentar' => 'Siap, saya revisi'])->assertSuccessful();
        $this->assertSame(1, Notifikasi::where('user_id', 1)->where('jenis', 'komentar')->count());
    }

    public function test_tautan_laporan_sesuai_portal(): void
    {
        $l = $this->laporan();
        $lain = $this->laporan(['user_id' => 25]);
        Teknisi::where('laporan_id', $lain->id)->delete();

        $this->masuk(1, 'superadmin', 'Super')->get(route('notifikasi.laporan', $l->id))
            ->assertRedirect(route('laporan-admin.show', ['laporan_admin' => $l->id, 'diskusi' => $l->id]));
        $this->masuk(22, 'staff', 'Rifaldi')->get(route('notifikasi.laporan', $l->id))
            ->assertRedirect(route('laporan.index', ['diskusi' => $l->id]));
        // teknisi yang tidak terlibat tidak dibawa ke laporan orang lain
        $this->masuk(22, 'staff', 'Rifaldi')->get(route('notifikasi.laporan', $lain->id))
            ->assertRedirect(route('notifikasi.pusat'))->assertSessionHas('error');
    }

    public function test_telegram_tercatat_ke_pemilik_chat(): void
    {
        sendMessage("✅ <b>Laporan disetujui</b>\nLaporan project #12 sudah disetujui.\nBuka: " . url('/laporan/12'), 'tg22');
        sendMessage("✅ <b>Laporan disetujui</b>\nLaporan project #12 sudah disetujui.\nBuka: " . url('/laporan/12'), 'tg22'); // kirim ulang: tidak dobel
        sendMessage('Info akun lama', 'tg24'); // akun nonaktif
        sendMessage('Grup teknisi', '-100999'); // chat tak dikenal

        $n = Notifikasi::sole();
        $this->assertSame(22, (int) $n->user_id);
        $this->assertSame('telegram', $n->jenis);
        $this->assertSame('✅ Laporan disetujui', $n->judul);
        $this->assertSame("Laporan project #12 sudah disetujui.\nBuka: " . url('/laporan/12'), $n->isi);
        $this->assertSame(url('/laporan/12'), $n->url);
        $this->assertSame(12, (int) $n->laporan_id);
    }

    public function test_pagination_memakai_tampilan_bootstrap(): void
    {
        for ($i = 1; $i <= 25; $i++) {
            Notifikasi::create(['user_id' => 22, 'jenis' => 'telegram', 'judul' => 'Notif ' . $i]);
        }

        $this->masuk(22, 'staff', 'Rifaldi')->get(route('notifikasi.pusat'))->assertOk()
            ->assertSee('class="pagination', false)->assertSee('page-item', false)
            ->assertDontSee('relative inline-flex', false); // kelas template Tailwind
    }

    public function test_halaman_pusat_hanya_milik_sendiri_dan_bisa_dibaca(): void
    {
        $milik = Notifikasi::create(['user_id' => 22, 'jenis' => 'telegram', 'judul' => 'Tugas baru WO-1', 'isi' => 'Perbaikan', 'url' => url('/tugas/1')]);
        Notifikasi::create(['user_id' => 22, 'jenis' => 'telegram', 'judul' => 'Sudah lama', 'dibaca_at' => now()]);
        $orangLain = Notifikasi::create(['user_id' => 23, 'jenis' => 'telegram', 'judul' => 'Rahasia helper']);

        $this->masuk(22, 'staff', 'Rifaldi')->get(route('notifikasi.pusat'))->assertOk()
            ->assertSee('Pusat Notifikasi')->assertSee('Tugas baru WO-1')->assertSee('Sudah lama')->assertDontSee('Rahasia helper');
        $this->masuk(22, 'staff', 'Rifaldi')->get(route('notifikasi.pusat', ['belum' => 1]))->assertOk()
            ->assertSee('Tugas baru WO-1')->assertDontSee('Sudah lama');

        $this->masuk(22, 'staff', 'Rifaldi')->get(route('notifikasi.buka', $orangLain->id))->assertNotFound();
        $this->masuk(22, 'staff', 'Rifaldi')->get(route('notifikasi.buka', $milik->id))->assertRedirect(url('/tugas/1'));
        $this->assertNotNull($milik->fresh()->dibaca_at);

        Notifikasi::create(['user_id' => 22, 'jenis' => 'telegram', 'judul' => 'Baru lagi']);
        $this->masuk(22, 'staff', 'Rifaldi')->post(route('notifikasi.pusat.baca-semua'))->assertRedirect(route('notifikasi.pusat'));
        $this->assertSame(0, Notifikasi::where('user_id', 22)->whereNull('dibaca_at')->count());
        $this->assertNull($orangLain->fresh()->dibaca_at);

        // layout mengikuti portal
        $this->masuk(1, 'superadmin', 'Super')->get(route('notifikasi.pusat'))->assertOk()->assertSee('Belum ada notifikasi.');
    }

    public function test_lonceng_menautkan_laporan_dan_membuka_diskusi_menandai_riwayat(): void
    {
        $l = $this->laporan();
        $this->masuk(1, 'superadmin', 'Super')->postJson('/chat-laporan', ['laporan_id' => $l->id, 'komentar' => 'Mohon revisi'])->assertSuccessful();

        $data = $this->masuk(22, 'staff', 'Rifaldi')->getJson('/notifikasi')->assertOk()->json();
        $chat = collect($data['items'])->firstWhere('type', 'chat');
        $this->assertSame(route('notifikasi.laporan', $l->id), $chat['url']);
        $this->assertSame(1, $data['riwayat_belum']);

        $this->masuk(22, 'staff', 'Rifaldi')->getJson(route('chat-laporan.fetch', $l->id))->assertOk()->assertJsonPath('laporan.url', null);
        $this->assertSame(0, $this->masuk(22, 'staff', 'Rifaldi')->getJson('/notifikasi')->json('riwayat_belum'));
        $this->assertSame(route('laporan-admin.show', $l->id),
            $this->masuk(1, 'superadmin', 'Super')->getJson(route('chat-laporan.fetch', $l->id))->json('laporan.url'));

        $this->masuk(22, 'staff', 'Rifaldi')->get(route('laporan.index'))->assertOk()
            ->assertSee('id="laporanKomentar"', false)->assertSee('id="chatLaporanLihat"', false)->assertSee(route('notifikasi.pusat'), false);
    }
}
