<?php

namespace Tests\Feature;

use App\Jobs\SendTelegramNotification;
use App\Models\LaporanKerja;
use App\Models\Pesan;
use App\Models\Teknisi;
use App\Services\PesanPribadi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Pesan pribadi: teks + balas, foto dikompres server, voice note, hak akses lampiran,
 * komentar private terkait laporan dari admin, dan batasan penerima (mitra / nonaktif).
 */
class PesanPribadiTest extends TestCase
{
    use RefreshDatabase;

    private const ADMIN = 101;
    private const STAF = 501;
    private const STAF2 = 502;
    private const MITRA = 801;
    private const NONAKTIF = 503;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->palsukanApi();
        PesanPribadi::reset();
        foreach ([self::ADMIN => ['admin', 'aktif'], self::STAF => ['staff', 'aktif'], self::STAF2 => ['staff', 'aktif'],
            self::MITRA => ['mitra', 'aktif'], self::NONAKTIF => ['staff', 'nonaktif']] as $id => [$role, $status]) {
            DB::table('users')->insert(['id' => $id, 'name' => "User {$id}", 'email' => "u{$id}@uji.test", 'password' => 'x',
                'role' => $role, 'status' => $status, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    private function kirim(int $dari, string $role, array $data)
    {
        return $this->masuk($dari, $role, "User {$dari}")->postJson(route('pesan.kirim'), $data);
    }

    public function test_kirim_teks_balas_dan_tanda_dibaca(): void
    {
        $this->kirim(self::STAF, 'staff', ['penerima_id' => self::ADMIN, 'isi' => 'Pak, kabel habis'])->assertOk()
            ->assertJsonPath('pesan.isi', 'Pak, kabel habis')->assertJsonPath('pesan.is_me', true);
        $pertama = Pesan::first();

        $this->masuk(self::ADMIN, 'admin')->getJson(route('pesan.jumlah'))->assertJsonPath('belum', 1);
        $this->masuk(self::ADMIN, 'admin')->getJson(route('pesan.daftar'))
            ->assertJsonPath('percakapan.0.user.id', self::STAF)->assertJsonPath('percakapan.0.belum', 1);

        // membuka percakapan = dibaca
        $this->masuk(self::ADMIN, 'admin')->getJson(route('pesan.fetch', self::STAF))->assertOk()
            ->assertJsonPath('pesan.0.isi', 'Pak, kabel habis')->assertJsonPath('pesan.0.is_me', false);
        $this->masuk(self::ADMIN, 'admin')->getJson(route('pesan.jumlah'))->assertJsonPath('belum', 0);

        // balasan mengutip pesan pertama; pengirim melihat pesannya sudah dibaca lawan
        $this->kirim(self::ADMIN, 'admin', ['penerima_id' => self::STAF, 'isi' => 'Ambil di gudang', 'reply_to_id' => $pertama->id])
            ->assertOk()->assertJsonPath('pesan.reply_to.id', $pertama->id);
        $this->masuk(self::STAF, 'staff')->getJson(route('pesan.fetch', self::STAF))->assertNotFound();
        $this->masuk(self::STAF, 'staff')->getJson(route('pesan.fetch', self::ADMIN))
            ->assertJsonPath('dibaca_lawan', (int) Pesan::max('id'))->assertJsonCount(2, 'pesan');

        // percakapan cuma satu untuk pasangan yang sama
        $this->assertSame(1, DB::table('pesan_percakapan')->count());
    }

    public function test_chat_biasa_tidak_ke_telegram_kecuali_penting(): void
    {
        $this->kirim(self::STAF, 'staff', ['penerima_id' => self::ADMIN, 'isi' => 'satu'])->assertOk();
        $this->kirim(self::STAF, 'staff', ['penerima_id' => self::ADMIN, 'isi' => 'dua'])->assertOk();
        Bus::assertNotDispatchedAfterResponse(SendTelegramNotification::class);

        $this->kirim(self::STAF, 'staff', ['penerima_id' => self::ADMIN, 'isi' => 'Kabel putus total', 'penting' => true])
            ->assertOk()->assertJsonPath('pesan.penting', true);
        Bus::assertDispatchedAfterResponseTimes(SendTelegramNotification::class, 1);
        Bus::assertDispatchedAfterResponse(SendTelegramNotification::class,
            fn ($job) => str_contains((new \ReflectionProperty($job, 'data'))->getValue($job)['message'], 'Pesan penting'));
    }

    public function test_foto_dikompres_server_dan_lampiran_hanya_untuk_peserta(): void
    {
        $foto = UploadedFile::fake()->image('besar.png', 3000, 2000);
        $res = $this->kirim(self::STAF, 'staff', ['penerima_id' => self::ADMIN, 'foto' => $foto, 'isi' => 'tiang miring'])->assertOk()
            ->assertJsonPath('pesan.jenis', 'foto');

        $pesan = Pesan::first();
        Storage::disk('local')->assertExists($pesan->lampiran);
        $mentah = Storage::disk('local')->get($pesan->lampiran);
        $this->assertTrue(\App\Services\SandiPesan::terenkripsi($mentah)); // di disk terenkripsi
        $this->assertFalse(@getimagesizefromstring($mentah));
        [$w, $h] = getimagesizefromstring(\App\Services\SandiPesan::dekripsi($mentah));
        $this->assertSame(PesanPribadi::SISI_MAKS, max($w, $h));
        $this->assertContains($pesan->lampiran_mime, ['image/webp', 'image/jpeg']);
        $this->assertLessThan(200 * 1024, $pesan->lampiran_ukuran);

        $unduh = $this->masuk(self::ADMIN, 'admin')->get($res->json('pesan.lampiran'))->assertOk();
        $this->assertNotFalse(getimagesizefromstring($unduh->getContent())); // dibuka sudah terdekripsi
        $this->masuk(self::ADMIN, 'admin')->withHeader('Range', 'bytes=0-9')->get($res->json('pesan.lampiran'))
            ->assertStatus(206)->assertHeader('Content-Range', 'bytes 0-9/' . $pesan->lampiran_ukuran);
        $this->masuk(self::STAF2, 'staff')->get($res->json('pesan.lampiran'))->assertForbidden();
    }

    public function test_voice_note_disimpan_dan_format_lain_ditolak(): void
    {
        $suara = UploadedFile::fake()->create('suara.webm', 40, 'audio/webm');
        $this->kirim(self::STAF, 'staff', ['penerima_id' => self::ADMIN, 'suara' => $suara, 'durasi' => 12])->assertOk()
            ->assertJsonPath('pesan.jenis', 'suara')->assertJsonPath('pesan.durasi', 12);
        Storage::disk('local')->assertExists(Pesan::first()->lampiran);

        $exe = UploadedFile::fake()->create('virus.exe', 10, 'application/x-msdownload');
        $this->kirim(self::STAF, 'staff', ['penerima_id' => self::ADMIN, 'suara' => $exe])->assertStatus(422);
        $this->assertSame(1, Pesan::count());
    }

    public function test_penerima_mitra_nonaktif_dan_akses_mitra_ditolak(): void
    {
        $this->kirim(self::STAF, 'staff', ['penerima_id' => self::MITRA, 'isi' => 'halo'])->assertStatus(422);
        $this->kirim(self::STAF, 'staff', ['penerima_id' => self::NONAKTIF, 'isi' => 'halo'])->assertStatus(422);
        $this->kirim(self::STAF, 'staff', ['penerima_id' => self::STAF, 'isi' => 'diri sendiri'])->assertStatus(422);
        $this->kirim(self::STAF, 'staff', ['penerima_id' => self::ADMIN])->assertStatus(422); // kosong
        $this->assertSame(0, Pesan::count());

        $this->masuk(self::MITRA, 'mitra')->get(route('pesan.index'))->assertForbidden();
        $this->masuk(self::MITRA, 'mitra')->getJson(route('pesan.jumlah'))->assertJsonPath('belum', 0);

        $kontak = collect($this->masuk(self::STAF, 'staff')->getJson(route('pesan.kontak'))->json())->pluck('id');
        $this->assertTrue($kontak->contains(self::ADMIN));
        $this->assertFalse($kontak->contains(self::MITRA));
        $this->assertFalse($kontak->contains(self::NONAKTIF));
        $this->assertFalse($kontak->contains(self::STAF));
    }

    public function test_komentar_private_admin_terkait_laporan(): void
    {
        $laporan = LaporanKerja::create([
            'user_id' => self::STAF, 'tanggal_kegiatan' => '2026-12-01', 'jam_mulai' => '08:00:00', 'jam_selesai' => '10:00:00',
            'jenis_kegiatan' => 'perbaikan', 'keterangan_kegiatan' => 'isi', 'alamat_kegiatan' => 'Jl. Uji', 'status' => 'pending',
        ]);
        Teknisi::create(['laporan_id' => $laporan->id, 'teknisi_id' => self::STAF, 'helper' => false]);

        $this->kirim(self::ADMIN, 'admin', ['penerima_id' => self::STAF, 'laporan_id' => $laporan->id, 'isi' => 'Foto ODP kurang jelas'])
            ->assertOk()->assertJsonPath('pesan.laporan.id', $laporan->id);
        // komentar private terkait laporan tetap dikabari lewat Telegram
        Bus::assertDispatchedAfterResponseTimes(SendTelegramNotification::class, 1);
        // tidak masuk diskusi terbuka laporan
        $this->assertSame(0, DB::table('chat_laporan')->count());

        // staf lain tidak terkait laporan → ditolak
        $this->kirim(self::ADMIN, 'admin', ['penerima_id' => self::STAF2, 'laporan_id' => $laporan->id, 'isi' => 'x'])->assertStatus(422);
    }

    public function test_halaman_dan_popup_tampil_di_portal_admin_dan_teknisi(): void
    {
        $this->masuk(self::STAF, 'staff')->get(route('pesan.index', ['dengan' => self::ADMIN]))->assertOk()
            ->assertSee('data-mode="page"', false)->assertSee('data-dengan="' . self::ADMIN . '"', false)
            ->assertDontSee('id="pesanPopup"', false);
        $this->masuk(self::ADMIN, 'admin')->get(route('pesan.index'))->assertOk()->assertSee('js/pesan.js', false);
    }

    public function test_status_online_dan_terakhir_online(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-09 10:00:00'));
        // belum pernah membuka aplikasi
        $this->masuk(self::STAF, 'staff')->getJson(route('pesan.fetch', self::ADMIN))
            ->assertJsonPath('status.online', false)->assertJsonPath('status.label', 'Belum pernah online');

        // admin membuka aplikasi (polling badge) → online
        $this->masuk(self::ADMIN, 'admin')->getJson(route('pesan.jumlah'))->assertOk();
        $this->assertNotNull(DB::table('users')->where('id', self::ADMIN)->value('terakhir_aktif_at'));
        $this->masuk(self::STAF, 'staff')->getJson(route('pesan.fetch', self::ADMIN))->assertJsonPath('status.online', true)
            ->assertJsonPath('status.label', 'Online');
        $kontak = collect($this->masuk(self::STAF, 'staff')->getJson(route('pesan.kontak'))->json())->firstWhere('id', self::ADMIN);
        $this->assertTrue($kontak['status']['online']);

        // 15 menit kemudian tanpa aktivitas → terakhir online
        $this->travel(15)->minutes();
        $this->masuk(self::STAF, 'staff')->getJson(route('pesan.fetch', self::ADMIN))->assertJsonPath('status.online', false)
            ->assertJsonPath('status.label', 'Terakhir online 15 menit lalu');

        // besoknya
        $this->travelTo(\Carbon\Carbon::parse('2026-12-10 08:00:00'));
        $this->masuk(self::STAF, 'staff')->getJson(route('pesan.fetch', self::ADMIN))
            ->assertJsonPath('status.label', 'Terakhir online kemarin 10:00');
    }

    public function test_isi_pesan_dan_lampiran_tersimpan_terenkripsi(): void
    {
        $this->kirim(self::STAF, 'staff', ['penerima_id' => self::ADMIN, 'isi' => 'Password router ODC: rahasia123'])->assertOk();
        $mentah = DB::table('pesan')->value('isi');
        $this->assertStringNotContainsString('rahasia123', $mentah);
        $this->assertSame('Password router ODC: rahasia123', Pesan::first()->isi);
        $this->masuk(self::ADMIN, 'admin')->getJson(route('pesan.fetch', self::STAF))->assertJsonPath('pesan.0.isi', 'Password router ODC: rahasia123');

        $suara = UploadedFile::fake()->createWithContent('s.webm', "Eß£isi-audio-asli");
        $res = $this->kirim(self::STAF, 'staff', ['penerima_id' => self::ADMIN, 'suara' => $suara, 'durasi' => 3])->assertOk();
        $disk = Storage::disk('local')->get(Pesan::latest('id')->first()->lampiran);
        $this->assertStringNotContainsString('isi-audio-asli', $disk);
        $this->assertSame("Eß£isi-audio-asli", $this->masuk(self::ADMIN, 'admin')->get($res->json('pesan.lampiran'))->getContent());

        // pesan lama yang tersimpan polos (sebelum enkripsi) tetap terbaca, percakapan tidak gagal dimuat
        DB::table('pesan')->where('id', Pesan::first()->id)->update(['isi' => 'pesan lama tanpa enkripsi']);
        $this->masuk(self::ADMIN, 'admin')->getJson(route('pesan.fetch', self::STAF))->assertOk()
            ->assertJsonPath('pesan.0.isi', 'pesan lama tanpa enkripsi');

        // berkas yang diubah orang lain ditolak (GCM)
        $p = Pesan::latest('id')->first()->lampiran;
        Storage::disk('local')->put($p, substr($disk, 0, -1) . chr(ord(substr($disk, -1)) ^ 1));
        $this->masuk(self::ADMIN, 'admin')->get($res->json('pesan.lampiran'))->assertStatus(410);
    }
}
