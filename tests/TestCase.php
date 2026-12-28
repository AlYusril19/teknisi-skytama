<?php

namespace Tests;

use App\Services\HakAkses;
use App\Services\KehadiranLaporan;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;

    /** Data user palsu dari API Gudang: id => [name, role]. */
    protected array $penggunaGudang = [];

    /** Request yang terkirim ke Gudang (untuk diperiksa tes). */
    protected array $kirimanGudang = [];

    /** Respons khusus per tes: [potongan URL => respons]. Boleh diubah kapan saja setelah palsukanApi(). */
    protected array $apiTambahan = [];

    private bool $apiDipalsukan = false;

    protected function setUp(): void
    {
        parent::setUp();
        Bus::fake(); // Telegram (SendTelegramNotification) tidak pernah benar-benar dikirim
        HakAkses::resetCache();
        KehadiranLaporan::resetCache(); // nama user tidak terbawa dari tes sebelumnya
    }

    /** Masuk sebagai user tertentu (sesi seperti hasil login Gudang). */
    protected function masuk(int $id, string $role, ?string $nama = null): static
    {
        $this->penggunaGudang[$id] = ['name' => $nama ?? "Uji {$role} {$id}", 'role' => $role];
        HakAkses::resetCache();

        return $this->withSession([
            'api_token' => 'tok-uji',
            'user_id' => $id,
            'user_name' => $nama ?? "Uji {$role} {$id}",
            'user_role' => $role,
            'user_role_gudang' => $role,
            'last_activity_at' => time(),
        ]);
    }

    /**
     * Palsukan API Gudang & Billing. $tambahan: [pola URL => respons] diperiksa lebih dulu.
     * Semua panggilan Gudang dicatat di $kirimanGudang.
     */
    protected function palsukanApi(array $tambahan = []): void
    {
        $this->apiTambahan = $tambahan + $this->apiTambahan;
        if ($this->apiDipalsukan) {
            return;
        }
        $this->apiDipalsukan = true;
        Http::fake(function ($request) {
            $url = $request->url();
            $path = (string) parse_url($url, PHP_URL_PATH);
            $this->kirimanGudang[] = [$request->method(), $path, $request->data()];
            foreach ($this->apiTambahan as $pola => $respons) {
                if (str_contains($url, $pola)) {
                    return is_callable($respons) ? $respons($request) : $respons;
                }
            }
            if (preg_match('#/api/get-user/(\d+)$#', $path, $m)) {
                $id = (int) $m[1];
                $u = $this->penggunaGudang[$id] ?? (array) (DB::table('users')->find($id) ?? []);

                return Http::response(['id' => $id, 'name' => $u['name'] ?? "U{$id}", 'role' => $u['role'] ?? 'staff',
                    'id_telegram' => 'tg' . $id, 'email' => "u{$id}@uji.test",
                    'status' => $u['status'] ?? DB::table('users')->where('id', $id)->value('status') ?? 'aktif']);
            }
            if (str_ends_with($path, '/api/penjualan') || str_ends_with($path, '/api/pembelian')) {
                return Http::response(['status' => 'success'], 201);
            }

            return Http::response([], 200);
        });
    }
}
