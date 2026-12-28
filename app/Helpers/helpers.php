<?php 
use App\Jobs\SendTelegramNotification;
use App\Models\Penagihan;
use App\Models\UserApi;
use Carbon\Carbon;
// Daftarkan helper di composer.json
// dan jalankan menggunakan composer dump-autoload
/**
 * Customer (dari Gudang /api/get-customer) boleh ditampilkan di pilihan/select?
 * Customer berstatus 'arsip' di gudang disembunyikan, kecuali yang sedang terpilih ($tetap) supaya data lama
 * tetap tampil benar. Gudang lama tanpa field `status` = semua tampil (perilaku lama).
 */
function pelangganDipilih($customer, $tetap = null): bool
{
    if (! is_array($customer)) {
        return false;
    }
    if (($customer['status'] ?? null) !== 'arsip') {
        return true;
    }

    return $tetap !== null && $tetap !== '' && (string) $tetap === (string) ($customer['id'] ?? '');
}

// Helper function untuk mendapatkan data pengguna dari session
function getUserRole()
{
    return session('user_role');
}

class ApiResponse
{
    public static function get($endpoint, $token = null)
    {
        $urlApi = config('api.base_url');
        $token = $token ?? session('api_token');

        $response = Http::withToken($token)->get($urlApi . $endpoint);
        // salinan nama pelanggan untuk API finance (tanpa sesi Gudang); tidak pernah menggagalkan pemanggil
        if ($endpoint === '/api/get-customer') {
            \App\Services\ApiFinance::simpanPelanggan($response);
        }

        return $response;
    }
    public static function post($endpoint, $data = [], $token = null)
    {
        $urlApi = config('api.base_url');
        $token = $token ?? session('api_token');

        return Http::withToken($token)->post($urlApi . $endpoint, $data);
    }
    public static function delete($endpoint, $data = [], $token = null)
    {
        $urlApi = config('api.base_url');
        $token = $token ?? session('api_token');

        return Http::withToken($token)->delete($urlApi . $endpoint, $data);
    }
}

class BarangHelper  
{  
    public static function getBarangKeluarView($penjualan)  
    {  
        $barangKeluarView = [];  
        if (isset($penjualan['penjualan_barang'])) {  
            foreach ($penjualan['penjualan_barang'] as $barang) {  
                $barangDetail = $barang['barang'];  
                if ($barangDetail) {  
                    $barangKeluarView[] = [  
                        'id' => $barangDetail['id'],  
                        'jumlah' => $barang['jumlah'],  
                        'nama' => $barangDetail['nama_barang'],  
                        'satuan' => $barangDetail['kategori']['satuan'] ?? '',  
                        'harga_jual' => $barang['harga_jual'] * $barang['jumlah'],  
                    ];  
                }  
            }  
        }  
        return $barangKeluarView;  
    }  

    public static function getBarangKembaliView($pembelian)  
    {  
        $barangKembaliView = [];  
        if (isset($pembelian['pembelian_barang'])) {  
            foreach ($pembelian['pembelian_barang'] as $barang) {  
                $barangDetail = $barang['barang'];  
                if ($barangDetail) {  
                    $barangKembaliView[] = [  
                        'id' => $barangDetail['id'],  
                        'jumlah' => $barang['jumlah'],  
                        'nama' => $barangDetail['nama_barang'],  
                        'satuan' => $barangDetail['kategori']['satuan'] ?? '',  
                    ];  
                }  
            }  
        }  
        return $barangKembaliView;  
    }

    // $barangs opsional: kirim hasil /api/get-barang-global yang sudah diambil
    // agar tidak request ulang ke API untuk setiap laporan dalam satu halaman
    public static function processBarang($barangList, $barangs = null)
    {
        $result = [];
        if (!$barangList) {
            return $result;
        }
        // Ambil data barang dari web lama via API
        $barangs = $barangs ?? ApiResponse::get('/api/get-barang-global')->json();
        if ($barangList) {
            foreach ($barangList as $barang) {  
                // Cari data barang berdasarkan ID di array $barangs  
                $barangDetail = collect($barangs)->firstWhere('id', $barang['id']);  
    
                // Jika barang ditemukan, tambahkan ke array hasil dengan nama  
                if ($barangDetail) {  
                    $result[] = [  
                        'id' => $barang['id'],  
                        'jumlah' => $barang['jumlah'],  
                        'nama' => $barangDetail['nama_barang'], // Asumsikan nama barang ada di field 'nama_barang'  
                        'satuan' => $barangDetail['kategori']['satuan'] ?? '', // Asumsikan kategori barang ada di field 'kategori'
                        'oleh' => isset($barang['user_id']) ? (string) $barang['user_id'] : null, // dikeluarkan oleh (null = pembuat laporan)
                        'kondisi' => $barang['kondisi'] ?? null, // Gudang v1.8; null = normal
                    ];
                    if (! empty($barang['kondisi']) && $barang['kondisi'] !== 'normal') {
                        $result[count($result) - 1]['nama'] .= ' (' . $barang['kondisi'] . ')'; // tampil di semua daftar barang laporan
                    }
                }  
            }
        }
  
        return $result;  
    }
}

function formatTime($time)
    {
        return Carbon::parse($time)->format('H:i');
    }

function formatRupiah($amount)
    {
        return 'Rp ' . number_format($amount, 0, ',', '.');
    }

function formatDuration($seconds) 
    {
        // Menghitung jam, menit, dan detik
        $hours = floor($seconds / 3600);
        $minutes = floor(($seconds % 3600) / 60);
        $remainingSeconds = $seconds % 60;

        // Mengformat hasil menjadi string dengan dua digit
        return sprintf('%02d:%02d', $hours, $minutes);
    }

function getCustomerId($userId) {
    // Ambil data customer dari API  
    $customers = ApiResponse::get('/api/get-customer')->json();  
  
    // Filter customer berdasarkan mitra_id yang sesuai dengan user_id yang sedang login  
    $filteredCustomers = collect($customers)->where('mitra_id', $userId);  
  
    // Ambil customer_id dari data customer yang sudah difilter  
    return $filteredCustomers->pluck('id'); // Ambil semua customer_id 
}

function getMitraId($custId) {
    // Ambil data customer dari API  
    $customers = ApiResponse::get('/api/get-customer')->json();  
  
    // Filter customer berdasarkan mitra_id yang sesuai dengan user_id yang sedang login  
    $filteredCustomers = collect($customers)->where('id', $custId);  
  
    // Ambil customer_id dari data customer yang sudah difilter  
    return $filteredCustomers->pluck('mitra_id'); // Ambil semua customer_id 
}

function getTeknisi($laporan) {
    return $laporan->teknisi
        ->where('helper', false) // ambil hanya yang bukan helper
        ->map(function ($teknisi) {
            $teknisiData = UserApi::getUserById($teknisi->teknisi_id);
            return [
                'id' => $teknisiData['id'],
                'name' => $teknisiData['name'],
            ];
        });
}

function getHelper($laporan) {
    return $laporan->teknisi
        ->where('helper', true) // ambil hanya yang bukan helper
        ->map(function ($teknisi) {
            $teknisiData = UserApi::getUserById($teknisi->teknisi_id);
            return [
                'id' => $teknisiData['id'],
                'name' => $teknisiData['name'],
            ];
        });
}


function getInv($id){
    // invoice = SMU-cust-user-date-id
    // sama dengan rumus lama (customer + user + ym + id); mitra tidak terdaftar berawalan ML
    return Penagihan::withTrashed()->findOrFail($id)->nomorInvoice();
}

/** Admin dari daftar gudang: status kosong = perilaku lama (dikirim), selain "aktif" dilewati. */
function adminAktif($chat): bool
{
    $status = is_array($chat) ? ($chat['status'] ?? null) : null;

    return $status === null || trim((string) $status) === '' || mb_strtolower(trim((string) $status)) === 'aktif';
}

function sendMessageAdmin($message){
    $chatId = ApiResponse::get('/api/get-user-admin')->json();
    foreach ($chatId as $chat) {
        if (! adminAktif($chat)) {
            continue; // akun nonaktif tidak menerima notifikasi
        }
        SendTelegramNotification::dispatch('message', [
            'message' => $message,
            'chat_id' => $chat['id_telegram'],
        ]);
    }
}

/**
 * $untukUser (opsional): id user yang dituju. Dipakai pusat notifikasi saat satu ID Telegram
 * dipakai beberapa akun, agar pesan tidak tercatat di akun lain (mis. akun mitra).
 */
function sendMessage($message, $chatId, $untukUser = null){
    $data = [
        'message' => $message,
        'chat_id' => $chatId,
    ];
    if ($untukUser !== null && $untukUser !== []) {
        $data['untuk_user'] = $untukUser;
    }
    $response = SendTelegramNotification::dispatch('message', $data);
}

function sendPhoto($photoUrl, $chatId, $caption = null){
    SendTelegramNotification::dispatch('photo', [
        'file_path' => $photoUrl,
        'chat_id' => $chatId,
        'caption' => $caption,
    ]);
}

function sendPhotoAdmin($photoUrl, $caption = null){
    $chatId = ApiResponse::get('/api/get-user-admin')->json();
    foreach ($chatId as $chat) {
        if (! adminAktif($chat)) {
            continue; // akun nonaktif tidak menerima notifikasi
        }
        SendTelegramNotification::dispatch('photo', [
            'file_path' => $photoUrl,
            'chat_id' => $chat['id_telegram'],
            'caption' => $caption,
        ]);
    }
}

/**
 * Cek ID Telegram dengan mengirim pesan uji lewat API gudang.
 * Mengembalikan ['ok' => bool, 'pesan' => string] dengan alasan yang jelas,
 * bukan sekadar "tidak terdaftar" untuk semua jenis kegagalan.
 */
function cekTelegramId($chatId)
{
    try {
        $response = testTelegramId($chatId, "✅ ID Telegram berhasil terhubung dengan aplikasi Laporan Teknisi Skytama.\nNotifikasi laporan akan dikirim ke akun ini.");
    } catch (\Throwable $e) {
        return ['ok' => false, 'pesan' => 'Server notifikasi tidak dapat dihubungi. Coba lagi beberapa saat.'];
    }

    if ($response->successful()) {
        return ['ok' => true, 'pesan' => 'ID Telegram terverifikasi.'];
    }

    // 400 = Telegram menolak; alasan aslinya ada di field "error" dari API gudang
    $alasan = (string) ($response->json('error') ?? '');
    $kecil = strtolower($alasan);

    if ($response->status() === 401) {
        $pesan = 'Sesi login ke server notifikasi tidak valid. Silakan logout lalu login kembali.';
    } elseif ($response->status() !== 400) {
        $pesan = 'Server notifikasi sedang bermasalah (HTTP ' . $response->status() . '). Coba lagi beberapa saat.';
    } elseif (str_contains($kecil, 'chat not found')) {
        $pesan = 'ID Telegram tidak ditemukan oleh bot. Pastikan ID benar dan Anda sudah membuka bot Skytama lalu menekan Start.';
    } elseif (str_contains($kecil, 'blocked by the user')) {
        $pesan = 'Bot Skytama diblokir di akun Telegram ini. Buka blokir bot lalu simpan lagi.';
    } elseif (str_contains($kecil, "can't initiate") || str_contains($kecil, 'forbidden')) {
        $pesan = 'Bot Skytama belum bisa mengirim pesan ke akun ini. Buka bot Skytama di Telegram, tekan Start, lalu simpan lagi.';
    } elseif ($kecil === 'not found' || str_contains($kecil, 'unauthorized')) {
        $pesan = 'Token bot Telegram di server belum diatur dengan benar. Hubungi admin.';
    } else {
        $pesan = 'Telegram menolak ID ini' . ($alasan !== '' ? ': ' . $alasan : '.');
    }

    \Illuminate\Support\Facades\Log::info('Cek ID Telegram gagal', [
        'user_id' => session('user_id'),
        'status' => $response->status(),
        'alasan' => $alasan,
    ]);

    return ['ok' => false, 'pesan' => $pesan];
}

function testTelegramId($chatId, $message = 'Testing message Skytama')
{
    $data = [
        'message' => $message,
        'chat_id' => $chatId,
    ];
    $response = ApiResponse::post('/api/send-message', $data);

    return $response;
}


/** Cek izin menu panel admin untuk user yang login (superadmin selalu true). Lihat App\Services\HakAkses. */
function punyaIzin(...$izin)
{
    return \App\Services\HakAkses::punyaSalahSatu($izin);
}

/**
 * Judul tab browser bawaan per halaman (dipakai layout bila view tidak mengisi @section('title')).
 * Sebelumnya semua halaman berjudul "Dashboard".
 */
function judulHalaman(): string
{
    $nama = optional(request()->route())->getName() ?? '';
    $aksi = \Illuminate\Support\Str::afterLast($nama, '.');
    $judul = [
        'teknisi.index' => 'Dashboard', 'mitra.index' => 'Dashboard', 'index' => 'Dashboard', 'beranda-kerja' => 'Beranda Kerja',
        'teknisi.create' => 'Akun Saya', 'admin.create' => 'Akun Saya', 'mitra.create' => 'Akun Saya',
        'laporan' => 'Laporan Kegiatan', 'laporan-all' => 'Riwayat Laporan', 'laporan-gabung' => 'Gabung Laporan Tim', 'laporan-jam-saya' => 'Isi Jam Saya',
        'tugas' => 'Tugas', 'tugas.ajukan' => 'Ajukan WO', 'kpi-saya' => 'KPI Saya', 'kpi-saya-admin' => 'KPI Saya', 'jadwal-saya' => 'Jadwal Saya',
        'jadwal-saya-admin' => 'Jadwal Saya', 'laporan-admin' => 'Laporan Kerja', 'tagihan-laporan' => 'Tagihan Laporan',
        'laporan-mitra' => 'Laporan Kerja', 'penagihan-mitra' => 'Tagihan', 'pembayaran-mitra' => 'Pembayaran',
        'penagihan-admin' => 'Penagihan', 'pembayaran-admin' => 'Pembayaran', 'biaya-admin' => 'Biaya',
        'gaji-staff' => 'Gaji Staf', 'gaji-default' => 'Gaji Default', 'item-gaji' => 'Item Gaji', 'kendaraan' => 'Kendaraan',
        'reimburse-admin' => 'Reimburse', 'reimburse-saya' => 'Reimburse BBM', 'work-order' => 'Work Order', 'tiket' => 'Tiket', 'gangguan' => 'Gangguan Jaringan',
        'aduan' => 'Aduan Mitra', 'aduan-mitra' => 'Aduan', 'audit-log' => 'Audit Log', 'hari-libur' => 'Hari Libur',
        'jadwal-kerja' => 'Jadwal Kerja', 'shift-kerja' => 'Shift Kerja', 'jenis-pekerjaan' => 'Jenis Pekerjaan',
        'kpi' => 'KPI', 'kpi-skema' => 'Skema KPI', 'peran' => 'Peran & Izin', 'pelanggan-billing' => 'Pelanggan',
        'pengaturan-tagihan' => 'Pengaturan Tagihan', 'pengaturan-umum' => 'Pengaturan Umum', 'pengajuan-izin' => 'Pengajuan Izin', 'notifikasi' => 'Notifikasi', 'status-server' => 'Status Server', 'rekening-bank' => 'Rekening Bank', 'mitra-luar' => 'Mitra Tidak Terdaftar',
        'penagihan-show' => 'Tagihan', 'show-barang' => 'Barang', 'coming-soon' => 'Segera Hadir',
    ];
    if (isset($judul[$nama])) {
        return $judul[$nama];
    }
    $dasar = $judul[\Illuminate\Support\Str::before($nama, '.')] ?? 'Dashboard';

    return $dasar . (['create' => ' - Tambah', 'edit' => ' - Ubah', 'show' => ' - Detail'][$aksi] ?? '');
}
