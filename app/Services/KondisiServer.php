<?php

namespace App\Services;

use App\Services\Billing\BillingClient;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

/**
 * Pemeriksaan kondisi server untuk halaman Status Server: apa yang kurang agar web berjalan normal
 * (versi & ekstensi PHP, batas upload, folder, paket composer, migrasi, penyimpanan, cron, antrean, API).
 * Hanya membaca; tidak pernah mengubah apa pun. Setiap pemeriksaan berdiri sendiri (gagal satu, lainnya tetap jalan).
 */
class KondisiServer
{
    public const KUNCI_DETAK = 'sistem:detak-scheduler';

    public const OK = 'ok';
    public const INFO = 'info';
    public const PERINGATAN = 'peringatan';
    public const MASALAH = 'masalah';

    /** Ekstensi yang wajib untuk Laravel 10 + MySQL + upload foto. */
    public const EKSTENSI_WAJIB = [
        'ctype' => 'Laravel', 'curl' => 'API Gudang / Billing / Telegram', 'dom' => 'Laravel', 'fileinfo' => 'validasi jenis file upload',
        'filter' => 'Laravel', 'hash' => 'Laravel', 'json' => 'Laravel', 'mbstring' => 'teks multibahasa', 'openssl' => 'enkripsi & HTTPS',
        'pcre' => 'Laravel', 'pdo' => 'database', 'pdo_mysql' => 'database MySQL', 'session' => 'login', 'tokenizer' => 'Laravel', 'xml' => 'Laravel',
    ];

    /** Ekstensi yang disarankan (fitur tertentu berkurang tanpanya). */
    public const EKSTENSI_SARAN = [
        'gd' => 'mengecilkan foto nota / odometer kendaraan (tanpa gd foto disimpan apa adanya, lebih besar)',
        'exif' => 'memutar foto HP sesuai orientasinya',
        'opcache' => 'mempercepat PHP di production',
        'zip' => 'composer install lebih cepat & andal',
        'intl' => 'format tanggal / angka bahasa Indonesia yang lebih lengkap',
    ];

    /** @return array<string, array<int, array{nama:string, status:string, nilai:string, saran:?string}>> */
    public static function periksa(): array
    {
        $grup = [
            'PHP' => fn () => self::php(),
            'Aplikasi' => fn () => self::aplikasi(),
            'Database' => fn () => self::database(),
            'Penyimpanan' => fn () => self::penyimpanan(),
            'Layanan latar (cron & antrean)' => fn () => self::layanan(),
            'Koneksi API' => fn () => self::api(),
        ];
        if (config('nms.aktif')) { // grup hanya tampil bila modul NMS dinyalakan
            $grup['Monitoring jaringan (NMS)'] = fn () => self::nms();
        }
        $hasil = [];
        foreach ($grup as $judul => $fn) {
            try {
                $hasil[$judul] = $fn();
            } catch (\Throwable $e) {
                $hasil[$judul] = [self::baris('Pemeriksaan ' . $judul, self::PERINGATAN, 'gagal diperiksa', $e->getMessage())];
            }
        }

        return $hasil;
    }

    /** Jumlah per status, untuk ringkasan di atas halaman. */
    public static function ringkas(array $hasil): array
    {
        $n = [self::MASALAH => 0, self::PERINGATAN => 0, self::OK => 0, self::INFO => 0];
        foreach ($hasil as $baris) {
            foreach ($baris as $b) {
                $n[$b['status']] = ($n[$b['status']] ?? 0) + 1;
            }
        }

        return $n;
    }

    private static function baris(string $nama, string $status, string $nilai, ?string $saran = null): array
    {
        return compact('nama', 'status', 'nilai', 'saran');
    }

    // ---------------------------------------------------------------- PHP

    private static function php(): array
    {
        $b = [];
        $b[] = version_compare(PHP_VERSION, '8.1.0', '>=')
            ? self::baris('Versi PHP', self::OK, PHP_VERSION . ' (butuh ≥ 8.1)')
            : self::baris('Versi PHP', self::MASALAH, PHP_VERSION, 'Laravel 10 butuh PHP 8.1 atau lebih baru. Naikkan versi PHP di panel hosting / server.');

        $kurang = array_keys(array_filter(self::EKSTENSI_WAJIB, fn ($guna, $ext) => ! extension_loaded($ext), ARRAY_FILTER_USE_BOTH));
        $b[] = $kurang
            ? self::baris('Ekstensi PHP wajib', self::MASALAH, 'kurang: ' . implode(', ', $kurang),
                'Aktifkan di php.ini (extension=' . $kurang[0] . ') atau pasang paketnya, mis. `apt install ' . self::paketApt($kurang) . '`, lalu restart PHP-FPM / web server. '
                . 'Dipakai untuk: ' . implode('; ', array_map(fn ($e) => $e . ' → ' . self::EKSTENSI_WAJIB[$e], $kurang)) . '.')
            : self::baris('Ekstensi PHP wajib', self::OK, count(self::EKSTENSI_WAJIB) . ' ekstensi terpasang');

        foreach (self::EKSTENSI_SARAN as $ext => $guna) {
            $aktif = $ext === 'opcache' ? (function_exists('opcache_get_status') && (bool) ini_get('opcache.enable')) : extension_loaded($ext);
            if (! $aktif) {
                $b[] = self::baris('Ekstensi ' . $ext, self::PERINGATAN, 'tidak aktif', 'Disarankan untuk ' . $guna . '. Pasang: `apt install ' . self::paketApt([$ext]) . '` lalu restart PHP.');
            }
        }

        $upload = self::byte(ini_get('upload_max_filesize'));
        $post = self::byte(ini_get('post_max_size'));
        $b[] = $upload >= 5 * 1024 * 1024
            ? self::baris('upload_max_filesize', self::OK, ini_get('upload_max_filesize') . ' (foto maks 5 MB)')
            : self::baris('upload_max_filesize', self::MASALAH, ini_get('upload_max_filesize'), 'Foto laporan, nota, dan bukti bisa sampai 5 MB. Set upload_max_filesize = 10M di php.ini.');
        $b[] = $post >= 40 * 1024 * 1024
            ? self::baris('post_max_size', self::OK, ini_get('post_max_size'))
            : self::baris('post_max_size', $post >= 10 * 1024 * 1024 ? self::PERINGATAN : self::MASALAH, ini_get('post_max_size'),
                'Satu laporan bisa membawa beberapa foto sekaligus. Set post_max_size = 64M (harus lebih besar dari upload_max_filesize) agar kiriman tidak terpotong.');
        $b[] = (int) ini_get('max_file_uploads') >= 10
            ? self::baris('max_file_uploads', self::OK, (string) ini_get('max_file_uploads'))
            : self::baris('max_file_uploads', self::PERINGATAN, (string) ini_get('max_file_uploads'), 'Set max_file_uploads = 20 agar galeri laporan tidak terpotong.');

        $memori = ini_get('memory_limit');
        $b[] = $memori === '-1' || self::byte($memori) >= 256 * 1024 * 1024
            ? self::baris('memory_limit', self::OK, $memori)
            : self::baris('memory_limit', self::byte($memori) >= 128 * 1024 * 1024 ? self::PERINGATAN : self::MASALAH, $memori,
                'Mengecilkan foto HP beresolusi besar butuh memori. Disarankan memory_limit = 256M.');

        $zona = (string) ini_get('date.timezone');
        $b[] = $zona === config('app.timezone')
            ? self::baris('Zona waktu', self::OK, config('app.timezone'))
            : self::baris('Zona waktu', self::INFO, 'aplikasi ' . config('app.timezone') . ', php.ini ' . ($zona ?: '(kosong)'),
                'Aplikasi memakai zona waktu dari config/app.php, jadi tetap benar. Samakan date.timezone di php.ini bila skrip lain di server ini memakai PHP.');

        return $b;
    }

    // ---------------------------------------------------------- Aplikasi

    private static function aplikasi(): array
    {
        $b = [];
        $b[] = filled(config('app.key'))
            ? self::baris('APP_KEY', self::OK, 'terisi')
            : self::baris('APP_KEY', self::MASALAH, 'kosong', 'Jalankan `php artisan key:generate` sekali saja (mengganti kunci memutus sesi login yang ada).');

        $prod = app()->environment('production');
        if (config('app.debug') && $prod) {
            $b[] = self::baris('APP_DEBUG', self::MASALAH, 'true di production', 'Set APP_DEBUG=false di .env: pesan error lengkap (termasuk isi konfigurasi) bisa terlihat pengunjung.');
        } else {
            $b[] = self::baris('Mode', $prod ? self::OK : self::INFO, 'APP_ENV=' . app()->environment() . ', APP_DEBUG=' . (config('app.debug') ? 'true' : 'false'),
                $prod ? null : 'Di server production set APP_ENV=production dan APP_DEBUG=false.');
        }

        $hostApp = parse_url((string) config('app.url'), PHP_URL_HOST);
        $hostIni = request()?->getHost();
        if ($hostApp && $hostIni && $hostApp !== $hostIni) {
            $b[] = self::baris('APP_URL', self::PERINGATAN, config('app.url') . ' (dibuka dari ' . $hostIni . ')',
                'Tautan yang dibuat di luar halaman web (mis. Telegram dari proses latar) memakai APP_URL. Samakan dengan alamat web yang dipakai.');
        } else {
            $b[] = self::baris('APP_URL', self::OK, (string) config('app.url'));
        }

        $folder = ['storage/app', 'storage/app/public', 'storage/framework/cache', 'storage/framework/sessions', 'storage/framework/views', 'storage/logs', 'bootstrap/cache'];
        $tidak = array_values(array_filter($folder, fn ($f) => ! is_dir(base_path($f)) || ! is_writable(base_path($f))));
        $b[] = $tidak
            ? self::baris('Folder bisa ditulis', self::MASALAH, 'tidak bisa ditulis: ' . implode(', ', $tidak),
                'Beri izin tulis ke user web server, mis. `chown -R www-data:www-data storage bootstrap/cache && chmod -R ug+rw storage bootstrap/cache`.')
            : self::baris('Folder bisa ditulis', self::OK, 'storage & bootstrap/cache');

        $link = public_path('storage');
        $b[] = file_exists($link) && realpath($link) === realpath(storage_path('app/public'))
            ? self::baris('Tautan public/storage', self::OK, 'terpasang')
            : self::baris('Tautan public/storage', self::MASALAH, file_exists($link) ? 'mengarah ke folder lain' : 'belum ada',
                'Foto dokumentasi, nota, dan bukti tidak tampil. Jalankan `php artisan storage:link`.');

        $b[] = self::paketComposer();
        $b[] = self::migrasi();

        $cache = [];
        if (app()->configurationIsCached()) {
            $cache[] = 'config';
        }
        if (app()->routesAreCached()) {
            $cache[] = 'route';
        }
        $b[] = $cache || ! $prod
            ? self::baris('Cache konfigurasi', self::INFO, $cache ? implode(' & ', $cache) . ' di-cache' : 'tidak di-cache',
                $cache ? 'Setelah mengubah .env atau deploy, jalankan `php artisan optimize:clear && php artisan optimize` agar perubahan terbaca.' : null)
            : self::baris('Cache konfigurasi', self::INFO, 'tidak di-cache', 'Opsional di production: `php artisan optimize` mempercepat setiap request (ulangi setiap deploy / ubah .env).');

        return $b;
    }

    /** Paket di composer.lock yang belum terpasang di vendor (composer install belum dijalankan / gagal). */
    private static function paketComposer(): array
    {
        $kunci = base_path('composer.lock');
        $terpasang = base_path('vendor/composer/installed.json');
        if (! is_file($kunci)) {
            return self::baris('Paket composer', self::INFO, 'composer.lock tidak ada', 'Jalankan `composer install --no-dev --optimize-autoloader`.');
        }
        if (! is_file($terpasang)) {
            return self::baris('Paket composer', self::MASALAH, 'vendor belum lengkap', 'Jalankan `composer install --no-dev --optimize-autoloader`.');
        }
        $lock = json_decode((string) file_get_contents($kunci), true) ?: [];
        $isi = json_decode((string) file_get_contents($terpasang), true) ?: [];
        $ada = collect($isi['packages'] ?? $isi)->pluck('version', 'name');
        // paket dev hanya dicek bila vendor dipasang dengan paket dev; `composer install --no-dev` mencatat "dev": false
        // (dulu memakai APP_ENV, sehingga server yang APP_ENV-nya bukan production salah dilaporkan kurang paket)
        $denganDev = ($isi['dev'] ?? ! app()->environment('production')) === true;
        $dev = $denganDev ? ($lock['packages-dev'] ?? []) : [];
        $kurang = [];
        $beda = [];
        foreach (array_merge($lock['packages'] ?? [], $dev) as $p) {
            if (! $ada->has($p['name'])) {
                $kurang[] = $p['name'];
            } elseif (ltrim((string) $ada[$p['name']], 'v') !== ltrim((string) $p['version'], 'v')) {
                $beda[] = $p['name'] . ' ' . $ada[$p['name']] . ' → ' . $p['version'];
            }
        }
        if ($kurang) {
            return self::baris('Paket composer', self::MASALAH, count($kurang) . ' belum terpasang: ' . implode(', ', array_slice($kurang, 0, 8)) . (count($kurang) > 8 ? ', …' : ''),
                'Jalankan `composer install --no-dev --optimize-autoloader` di folder web.');
        }
        if ($beda) {
            return self::baris('Paket composer', self::PERINGATAN, count($beda) . ' versi berbeda dari composer.lock: ' . implode(', ', array_slice($beda, 0, 5)),
                'Jalankan `composer install --no-dev --optimize-autoloader` agar sama dengan composer.lock.');
        }

        return self::baris('Paket composer', self::OK, count($lock['packages'] ?? []) . ' paket sesuai composer.lock');
    }

    private static function migrasi(): array
    {
        $file = collect(glob(database_path('migrations/*.php')))->map(fn ($f) => basename($f, '.php'));
        $sudah = DB::table('migrations')->pluck('migration');
        $belum = $file->diff($sudah)->values();

        return $belum->isEmpty()
            ? self::baris('Migrasi database', self::OK, 'semua sudah dijalankan (' . $file->count() . ')')
            : self::baris('Migrasi database', self::MASALAH, $belum->count() . ' belum dijalankan: ' . $belum->take(5)->implode(', ') . ($belum->count() > 5 ? ', …' : ''),
                'Fitur baru belum bisa dipakai. Cadangkan database lalu jalankan `php artisan migrate --force`.');
    }

    // ---------------------------------------------------------- Database

    private static function database(): array
    {
        $b = [];
        try {
            $versi = DB::selectOne('select version() as v')->v ?? '?';
            $b[] = self::baris('Koneksi database', self::OK, config('database.default') . ' · ' . $versi);
        } catch (\Throwable $e) {
            return [self::baris('Koneksi database', self::MASALAH, 'gagal terhubung', 'Periksa DB_HOST / DB_DATABASE / DB_USERNAME / DB_PASSWORD di .env dan pastikan MySQL berjalan.')];
        }
        try {
            $mb = (float) DB::table('information_schema.tables')->where('table_schema', DB::getDatabaseName())
                ->selectRaw('COALESCE(SUM(data_length + index_length), 0) / 1048576 as mb')->value('mb');
            $b[] = self::baris('Ukuran database', self::INFO, number_format($mb, 1, ',', '.') . ' MB');
        } catch (\Throwable $e) {
            // hak akses information_schema dibatasi: lewati
        }

        return $b;
    }

    // ------------------------------------------------------- Penyimpanan

    private static function penyimpanan(): array
    {
        $b = [];
        // sering dimatikan lewat disable_functions di produksi
        $bebas = function_exists('disk_free_space') ? @disk_free_space(storage_path()) : false;
        $total = function_exists('disk_total_space') ? @disk_total_space(storage_path()) : false;
        if ($bebas !== false && $total) {
            $persen = $bebas / $total * 100;
            $nilai = self::ukuran($bebas) . ' tersisa dari ' . self::ukuran($total) . ' (' . number_format($persen, 0) . '%)';
            if ($bebas < 1024 ** 3 || $persen < 5) {
                $b[] = self::baris('Sisa disk', self::MASALAH, $nilai, 'Disk hampir penuh: upload foto dan log bisa gagal. Hapus cadangan / log lama atau tambah kapasitas.');
            } elseif ($bebas < 5 * 1024 ** 3 || $persen < 15) {
                $b[] = self::baris('Sisa disk', self::PERINGATAN, $nilai, 'Mulai rencanakan pembersihan atau penambahan kapasitas; foto laporan bertambah setiap hari.');
            } else {
                $b[] = self::baris('Sisa disk', self::OK, $nilai);
            }
        } else {
            $b[] = self::baris('Sisa disk', self::INFO, 'tidak bisa dibaca', 'Hosting membatasi fungsi disk_free_space; cek kuota di panel hosting.');
        }

        // ukuran folder dihitung paling sering tiap 30 menit (bisa ribuan foto)
        $ukuran = Cache::remember('sistem:ukuran-folder', 1800, fn () => [
            'foto' => self::ukuranFolder(storage_path('app/public')),
            'log' => self::ukuranFolder(storage_path('logs')),
        ]);
        $b[] = self::baris('Foto & berkas upload', self::INFO, self::ukuran($ukuran['foto']) . ' di storage/app/public');
        $b[] = $ukuran['log'] > 200 * 1024 ** 2
            ? self::baris('File log', self::PERINGATAN, self::ukuran($ukuran['log']),
                'Log membesar. Set LOG_CHANNEL=daily dan LOG_DAILY_DAYS=14 di .env agar log lama terhapus otomatis, lalu hapus storage/logs/laravel.log lama.')
            : self::baris('File log', self::OK, self::ukuran($ukuran['log']));

        return $b;
    }

    // ----------------------------------------------- Cron, antrean, cache

    /** @return array{0:bool,1:string} [jalan (detak ≤ 5 menit), keterangan] — arahan & popup Panduan server */
    public static function statusScheduler(): array
    {
        if (in_array(config('cache.default'), ['array', 'null'], true)) {
            return [false, 'tidak bisa dideteksi dengan CACHE_DRIVER=' . config('cache.default')];
        }
        $detak = Cache::get(self::KUNCI_DETAK);
        if (! $detak) {
            return [false, 'belum pernah berjalan'];
        }
        $menit = (int) floor((time() - (int) $detak) / 60);

        return [$menit <= 5, 'terakhir ' . ($menit ? $menit . ' menit lalu' : 'kurang dari 1 menit lalu')];
    }

    private static function layanan(): array
    {
        $b = [];
        try {
            Cache::put('sistem:uji-cache', 1, 60);
            $b[] = Cache::get('sistem:uji-cache') === 1
                ? self::baris('Cache', self::OK, config('cache.default'))
                : self::baris('Cache', self::MASALAH, config('cache.default') . ' tidak menyimpan', 'Periksa CACHE_DRIVER di .env dan izin tulis storage/framework/cache.');
        } catch (\Throwable $e) {
            $b[] = self::baris('Cache', self::MASALAH, config('cache.default') . ' error', 'Periksa CACHE_DRIVER di .env (redis / memcached harus berjalan).');
        }

        $detak = Cache::get(self::KUNCI_DETAK);
        $perintah = PanduanCron::untukServer()['baris'] . ' (lihat tombol Panduan server)';
        if (in_array(config('cache.default'), ['array', 'null'], true)) {
            $b[] = self::baris('Cron (schedule:run)', self::INFO, 'tidak bisa dideteksi dengan CACHE_DRIVER=' . config('cache.default'), 'Pastikan crontab berisi: ' . $perintah);
        } elseif (! $detak) {
            $b[] = self::baris('Cron (schedule:run)', self::PERINGATAN, 'belum pernah berjalan',
                'Pemantau gangguan, pengingat jadwal, dan pembersihan riwayat notifikasi tidak jalan. Tambahkan ke crontab: ' . $perintah);
        } else {
            $menit = (int) floor((time() - (int) $detak) / 60);
            $b[] = $menit <= 5
                ? self::baris('Cron (schedule:run)', self::OK, 'terakhir ' . ($menit ? $menit . ' menit lalu' : 'kurang dari 1 menit lalu'))
                : self::baris('Cron (schedule:run)', self::MASALAH, 'berhenti, terakhir ' . self::lalu($menit), 'Periksa crontab server: ' . $perintah);
        }

        $antre = (string) config('queue.default');
        if ($antre === 'sync') {
            $b[] = self::baris('Antrean (queue)', self::OK, 'sync: notifikasi dikirim langsung, tanpa worker');
        } elseif ($antre === 'database') {
            $tunggu = Schema::hasTable('jobs') ? DB::table('jobs')->count() : null;
            $lama = $tunggu ? DB::table('jobs')->min('created_at') : null;
            if ($tunggu === null) {
                $b[] = self::baris('Antrean (queue)', self::MASALAH, 'tabel jobs belum ada', 'Jalankan `php artisan queue:table && php artisan migrate --force`, atau set QUEUE_CONNECTION=sync.');
            } elseif ($lama && time() - (int) $lama > 600) {
                $b[] = self::baris('Antrean (queue)', self::MASALAH, $tunggu . ' tugas menunggu, tertua ' . self::lalu((int) floor((time() - (int) $lama) / 60)),
                    'Worker antrean tidak berjalan: notifikasi Telegram tertahan. Jalankan `php artisan queue:work` lewat supervisor, atau set QUEUE_CONNECTION=sync.');
            } else {
                $b[] = self::baris('Antrean (queue)', self::OK, 'database, ' . $tunggu . ' tugas menunggu');
            }
        } else {
            $b[] = self::baris('Antrean (queue)', self::INFO, $antre, 'Pastikan worker `php artisan queue:work` berjalan (supervisor).');
        }

        if (Schema::hasTable('failed_jobs')) {
            $gagal = DB::table('failed_jobs')->count();
            $b[] = $gagal
                ? self::baris('Tugas latar gagal', self::PERINGATAN, $gagal . ' tugas (terakhir ' . DB::table('failed_jobs')->max('failed_at') . ')',
                    'Lihat `php artisan queue:failed`. Setelah penyebabnya diperbaiki: `php artisan queue:retry all`, atau bersihkan dengan `php artisan queue:flush`.')
                : self::baris('Tugas latar gagal', self::OK, 'tidak ada');
        }

        return $b;
    }

    // --------------------------------------------------------------- NMS

    /** Kebutuhan modul NMS (docs/RANCANGAN-NMS.md): ekstensi, binary ping, putaran scheduler, saklar & kredensial tiap tahap. */
    private static function nms(): array
    {
        $b = [];
        if (! \App\Nms\Models\Perangkat::tersedia()) {
            return [self::baris('Tabel NMS', self::MASALAH, 'belum ada', 'Jalankan `php artisan migrate --force`.')];
        }
        $perangkat = \App\Nms\Models\Perangkat::where('aktif', true)->get(['id', 'jenis', 'snmp_aktif', 'snmp_ok', 'uji_lewat']);
        $pakaiSnmp = $perangkat->where('snmp_aktif', true)->isNotEmpty();
        $terakhir = \App\Nms\Pengumpul::terakhir();
        $cli = $terakhir['lingkungan'] ?? null;

        // ekstensi snmp: web (halaman ini) & CLI (scheduler, dari putaran terakhir)
        $snmpWeb = extension_loaded('snmp');
        $snmpCli = $cli['snmp'] ?? null;
        if ($snmpWeb && $snmpCli !== false) {
            $b[] = self::baris('Ekstensi PHP snmp', self::OK, 'terpasang' . ($snmpCli === null ? ' (PHP web; CLI belum terbaca)' : ' (web & CLI)'));
        } else {
            $kurang = implode(' & ', array_filter([$snmpWeb ? null : 'PHP web', $snmpCli === false ? 'PHP CLI (scheduler)' : null]));
            $b[] = self::baris('Ekstensi PHP snmp', $pakaiSnmp ? self::MASALAH : self::PERINGATAN, 'belum aktif di ' . $kurang,
                'Trafik, CPU & memori router dibaca lewat SNMP. Pasang `apt install ' . self::paketApt(['snmp']) . '` lalu restart PHP-FPM; pastikan `php -m | grep -i snmp` di CLI juga muncul.');
        }

        $ping = \App\Nms\Probe\PingSistem::biner();
        $b[] = $ping !== 'ping' && is_file($ping)
            ? self::baris('Binary ping', self::OK, $ping . (($cli['ping'] ?? true) ? '' : ' (CLI: tidak ditemukan)'))
            : self::baris('Binary ping', self::MASALAH, 'tidak ditemukan', 'Status perangkat ditentukan dari ping. Pasang `apt install iputils-ping`, atau isi NMS_PING_BINARY dengan path lengkap.');

        // putaran nms:kumpulkan
        $interval = max(1, (int) config('nms.interval_menit', 5));
        if (! $terakhir || empty($terakhir['waktu'])) {
            $b[] = self::baris('Putaran pengumpulan', self::PERINGATAN, 'belum pernah berjalan',
                'Data diambil oleh scheduler (`nms:kumpulkan` tiap ' . $interval . ' menit). Pastikan Cron (schedule:run) di atas OK, atau uji: `php artisan nms:kumpulkan`.');
        } else {
            $menit = (int) floor((now()->getTimestamp() - strtotime($terakhir['waktu'])) / 60);
            $lama = (float) ($terakhir['lama_detik'] ?? 0);
            $batas = max(1, (int) config('nms.batas_detik', 150));
            $nilai = 'terakhir ' . ($menit ? self::lalu($menit) : 'kurang dari 1 menit lalu') . ', ' . ($terakhir['perangkat'] ?? 0) . ' perangkat dalam ' . $lama . ' detik';
            if ($menit > $interval * 3) {
                $b[] = self::baris('Putaran pengumpulan', self::MASALAH, $nilai, 'Grafik & status NMS berhenti diperbarui. Periksa Cron (schedule:run) dan log `storage/logs/laravel.log`.');
            } elseif ($lama > $batas * 0.8) {
                $b[] = self::baris('Putaran pengumpulan', self::PERINGATAN, $nilai,
                    'Hampir menyentuh batas ' . $batas . ' detik; SNMP / uji internet router terakhir bisa dilewati. Kurangi perangkat, naikkan NMS_BATAS_DETIK, atau pindahkan NMS ke server terpisah.');
            } else {
                $b[] = self::baris('Putaran pengumpulan', self::OK, $nilai);
            }
            if (! empty($terakhir['catatan'])) {
                $b[] = self::baris('Catatan putaran terakhir', self::PERINGATAN, count($terakhir['catatan']) . ' catatan', implode(' · ', array_slice($terakhir['catatan'], 0, 5)));
            }
        }
        $gagalSnmp = $perangkat->where('snmp_aktif', true)->where('snmp_ok', false)->count();
        if ($pakaiSnmp) {
            $b[] = $gagalSnmp
                ? self::baris('SNMP router', self::PERINGATAN, $gagalSnmp . ' router gagal dibaca', 'Alasan per router tampil di NMS → Kelola perangkat (community, akses IP server, UDP 161).')
                : self::baris('SNMP router', self::OK, $perangkat->where('snmp_aktif', true)->count() . ' router terbaca');
        }

        $rollup = DB::table('nms_rollup')->where('tingkat', 'jam')->max('waktu');
        if ($terakhir && ! empty($terakhir['waktu'])) {
            $jam = $rollup ? (int) floor((now()->getTimestamp() - strtotime($rollup)) / 3600) : null;
            // rangkuman pertama baru ada setelah jam pertama selesai + menit ke-7 (jadwal nms:rangkum): sebelum itu cukup info
            $pertama = $rollup ? null : DB::table('nms_sampel')->min('waktu');
            $perkiraan = $pertama ? \Illuminate\Support\Carbon::parse($pertama)->startOfHour()->addHour()->addMinutes(7) : null;
            if ($jam !== null && $jam <= 3) {
                $b[] = self::baris('Rangkuman grafik (nms:rangkum)', self::OK, 'rollup jam terakhir ' . $rollup);
            } elseif ($perkiraan && now()->lte($perkiraan->copy()->addMinutes(15))) {
                $b[] = self::baris('Rangkuman grafik (nms:rangkum)', self::INFO, 'menunggu jam pertama selesai (perkiraan ' . $perkiraan->format('H:i') . ')',
                    'Data NMS baru mulai terkumpul sejak ' . \Illuminate\Support\Carbon::parse($pertama)->format('H:i') . '. `nms:rangkum` merangkum jam yang sudah selesai, tiap menit ke-7. Tidak perlu tindakan.');
            } else {
                $b[] = self::baris('Rangkuman grafik (nms:rangkum)', self::PERINGATAN, $rollup ? 'terakhir ' . $rollup : 'belum ada',
                    'Grafik 1 minggu/1 bulan & penghapusan sampel lama memakai `nms:rangkum` (tiap jam). Pastikan scheduler jalan; uji: `php artisan nms:rangkum`.');
            }
        }

        // saklar per tahap & kredensialnya
        if (config('nms.mikrotik.aktif')) {
            $b[] = filled(\App\Nms\KredensialNms::ambil('mikrotik_user'))
                ? self::baris('Uji internet ISP (API MikroTik)', self::OK, 'aktif, ' . $perangkat->where('jenis', 'isp')->whereNotNull('uji_lewat')->count() . ' ISP diuji')
                : self::baris('Uji internet ISP (API MikroTik)', self::MASALAH, 'aktif tanpa user', 'Isi user & password API MikroTik di NMS → Kelola → Kredensial (atau NMS_MIKROTIK_USER/PASSWORD; user khusus baca, policy read,api,test).');
        }
        if (config('nms.pppoe.aktif')) {
            $siap = app(\App\Nms\BillingNms::class)->siap();
            $b[] = self::baris('Pelanggan PPPoE', $siap ? self::OK : self::PERINGATAN, $siap ? 'aktif, data pelanggan dari Billing' : 'aktif, tanpa data Billing',
                $siap ? null : 'Nama & IP pelanggan butuh key Klien API Billing (izin network.monitoring.view) di NMS → Kelola → Kredensial atau NMS_BILLING_API_KEY, dan BILLING_API_URL.');
            if (config('nms.ping_pelanggan.aktif') && ! $siap) {
                $b[] = self::baris('Ping kualitas pelanggan', self::PERINGATAN, 'aktif tapi tidak berjalan', 'IP pelanggan berasal dari Billing: isi key Billing di NMS → Kelola → Kredensial.');
            }
        }
        $notif = \App\Nms\NotifikasiNms::pengaturan();
        if ($notif['aktif']) {
            $b[] = \App\Nms\NotifikasiNms::tokenAda()
                ? self::baris('Notifikasi Telegram NMS', self::OK, 'aktif, ' . count(\App\Nms\NotifikasiNms::daftarChat($notif['chat'])) . ' chat tujuan')
                : self::baris('Notifikasi Telegram NMS', self::MASALAH, 'aktif tanpa token bot', 'Isi token bot di NMS → Kelola → Kredensial (atau NMS_TELEGRAM_BOT_TOKEN); pesan gangguan jaringan belum terkirim.');
        }

        // ukuran data (perkiraan dari information_schema, tanpa COUNT(*) di tabel besar)
        try {
            $ukuran = DB::table('information_schema.tables')->where('table_schema', DB::getDatabaseName())->where('table_name', 'like', 'nms\_%')
                ->selectRaw('SUM(data_length + index_length) as b, SUM(table_rows) as r')->first();
            if ($ukuran && $ukuran->b !== null) {
                $b[] = self::baris('Ukuran data NMS', (int) $ukuran->b > 5 * 1024 ** 3 ? self::PERINGATAN : self::INFO,
                    self::ukuran((float) $ukuran->b) . ' · ±' . number_format((int) $ukuran->r, 0, ',', '.') . ' baris',
                    'Sampel mentah disimpan ' . config('nms.simpan_mentah_jam') . ' jam, rollup jam ' . config('nms.simpan_jam_hari') . ' hari, harian ' . config('nms.simpan_harian_hari') . ' hari.');
            }
        } catch (\Throwable) {
        }

        return $b;
    }

    // --------------------------------------------------------------- API

    private static function api(): array
    {
        $b = [];
        $gudang = (string) config('api.base_url');
        if ($gudang === '') {
            $b[] = self::baris('API Gudang', self::MASALAH, 'APP_URL_API kosong', 'Isi APP_URL_API di .env dengan alamat web Gudang (login, user, barang, Telegram lewat Gudang).');
        } else {
            try {
                $mulai = microtime(true);
                $res = Http::withToken((string) session('api_token'))->acceptJson()->timeout(5)->get($gudang . '/api/user');
                $ms = (int) round((microtime(true) - $mulai) * 1000);
                $b[] = in_array($res->status(), [401, 403], true)
                    ? self::baris('API Gudang', self::INFO, $gudang . ' · terjangkau (' . $ms . ' ms), token sesi ditolak',
                        'Server Gudang menjawab, tetapi token login Anda sudah tidak berlaku. Keluar lalu login ulang bila menu yang memakai data Gudang bermasalah.')
                    : ($res->successful()
                    ? self::baris('API Gudang', $ms > 2000 ? self::PERINGATAN : self::OK, $gudang . ' · ' . $ms . ' ms', $ms > 2000 ? 'Respons Gudang lambat; halaman yang memanggil Gudang ikut lambat.' : null)
                    : self::baris('API Gudang', self::MASALAH, $gudang . ' · HTTP ' . $res->status(), 'Gudang menjawab error. Periksa web Gudang dan APP_URL_API.'));
            } catch (\Throwable $e) {
                $b[] = self::baris('API Gudang', self::MASALAH, $gudang . ' · tidak terjangkau', 'Server ini tidak bisa menghubungi Gudang: login, notifikasi Telegram, dan data barang terganggu. Periksa DNS / firewall / alamat APP_URL_API.');
            }
        }

        $billing = app(BillingClient::class);
        if (! $billing->siap()) {
            $b[] = self::baris('API Billing', self::PERINGATAN, 'belum diatur', 'Isi BILLING_API_URL dan BILLING_API_KEY di .env untuk data pelanggan, work order, dan monitoring jaringan.');
        } else {
            try {
                $m = $billing->ringkasanMonitoring();
                $b[] = self::baris('API Billing', self::OK, config('services.billing.url'));
                $b[] = $m['stale']
                    ? self::baris('Monitoring jaringan Billing', self::PERINGATAN, 'data basi, terakhir ' . ($m['last_checked_at'] ?? '?'),
                        'Pemantau di server Billing berhenti (jadwal network:health di Billing). Gangguan jaringan tidak diperbarui di sini sampai Billing jalan lagi.')
                    : self::baris('Monitoring jaringan Billing', self::OK, 'terakhir ' . ($m['last_checked_at'] ?? '-'));
            } catch (\Throwable $e) {
                $b[] = self::baris('API Billing', self::MASALAH, 'tidak terjangkau', 'Periksa BILLING_API_URL / BILLING_API_KEY dan server Billing. Pesan: ' . \Illuminate\Support\Str::limit($e->getMessage(), 120));
            }
        }

        return $b;
    }

    // ------------------------------------------------------------ bantu

    /** "40M" → byte. */
    public static function byte($nilai): int
    {
        $nilai = trim((string) $nilai);
        if ($nilai === '' || $nilai === '-1') {
            return PHP_INT_MAX;
        }
        $angka = (int) $nilai;

        return match (strtolower(substr($nilai, -1))) {
            'g' => $angka * 1024 ** 3,
            'm' => $angka * 1024 ** 2,
            'k' => $angka * 1024,
            default => $angka,
        };
    }

    public static function ukuran(float|int $byte): string
    {
        foreach (['TB' => 1024 ** 4, 'GB' => 1024 ** 3, 'MB' => 1024 ** 2, 'KB' => 1024] as $satuan => $besar) {
            if ($byte >= $besar) {
                return number_format($byte / $besar, 1, ',', '.') . ' ' . $satuan;
            }
        }

        return (int) $byte . ' B';
    }

    private static function lalu(int $menit): string
    {
        return $menit >= 1440 ? floor($menit / 1440) . ' hari lalu' : ($menit >= 60 ? floor($menit / 60) . ' jam lalu' : $menit . ' menit lalu');
    }

    private static function ukuranFolder(string $dir): int
    {
        if (! is_dir($dir)) {
            return 0;
        }
        $total = 0;
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)) as $f) {
            $total += $f->isFile() ? $f->getSize() : 0;
        }

        return $total;
    }

    private static function paketApt(array $ext): string
    {
        $v = PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION;
        $nama = ['pdo_mysql' => 'mysql', 'pdo' => 'common', 'json' => 'common', 'tokenizer' => 'common', 'ctype' => 'common', 'fileinfo' => 'common',
            'dom' => 'xml', 'exif' => 'common', 'opcache' => 'opcache'];

        return collect($ext)->map(fn ($e) => 'php' . $v . '-' . ($nama[$e] ?? $e))->unique()->implode(' ');
    }
}
