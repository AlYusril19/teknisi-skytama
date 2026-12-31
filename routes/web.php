<?php

use App\Http\Controllers\AdminBerandaController;
use App\Http\Controllers\BiayaController;
use App\Http\Controllers\ChatLaporanController;
use App\Http\Controllers\GajiDetailDefaultController;
use App\Http\Controllers\GajiStaffController;
use App\Http\Controllers\ItemGajiController;
use App\Http\Controllers\KpiController;
use App\Http\Controllers\GangguanController;
use App\Http\Controllers\AduanMitraController;
use App\Http\Controllers\KpiSayaController;
use App\Http\Controllers\KpiSkemaController;
use App\Http\Controllers\LaporanKerjaAdminController;
use App\Http\Controllers\LaporanKerjaController;
use App\Http\Controllers\LaporanKerjaMitraController;
use App\Http\Controllers\LoginController;
use App\Http\Controllers\MitraBerandaController;
use App\Http\Controllers\PembayaranController;
use App\Http\Controllers\PembayaranMitraController;
use App\Http\Controllers\PenagihanController;
use App\Http\Controllers\PenagihanMitraController;
use App\Http\Controllers\TeknisiBerandaController;
use App\Http\Controllers\KendaraanController;
use App\Http\Controllers\HariLiburController;
use App\Http\Controllers\ShiftKerjaController;
use App\Http\Controllers\PeranController;
use App\Http\Controllers\TagihanLaporanController;
use App\Http\Controllers\ReimburseController;
use App\Http\Controllers\PengaturanTagihanController;
use App\Http\Controllers\PelangganBillingController;
use App\Http\Controllers\JenisPekerjaanController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\WorkOrderController;
use App\Http\Controllers\TugasTeknisiController;
use App\Http\Controllers\TiketController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "web" middleware group. Make something great!
|
*/

Route::get('/', [LoginController::class, 'loginForm'])->name('index');
Route::get('/login', [LoginController::class, 'loginForm'])->name('login');
Route::post('/login', [LoginController::class, 'login']);
Route::post('/logout', [LoginController::class, 'logout'])->name('logout');
// invoice mitra tidak terdaftar: dibuka mitra tanpa login lewat tautan bertanda tangan (dikirim admin via WhatsApp)
Route::get('/invoice/{penagihan}', [\App\Http\Controllers\MitraLuarController::class, 'invoice'])->whereNumber('penagihan')
    ->name('invoice-mitra-luar')->middleware(['signed:relative', 'throttle:60,1']);

// role didaftarkan di kernel dan middleware

// foto absensi: pemiliknya sendiri, atau admin yang berwenang atas divisinya (dicek di controller)
Route::get('/absensi-foto/{absensi}/{jenis}', [\App\Http\Controllers\AbsensiController::class, 'foto'])->whereIn('jenis', ['masuk', 'pulang'])->name('absensi.foto')->middleware('auth.api');
// bukti bayar: admin berizin pembayaran / penagihan atau mitra pemiliknya; bukti pencairan: izin reimburse (dicek di controller)
Route::middleware('auth.api')->prefix('bukti')->name('bukti.')->controller(\App\Http\Controllers\BuktiController::class)->group(function () {
    Route::get('/pembayaran/{id}', 'pembayaran')->whereNumber('id')->name('pembayaran');
    Route::get('/pencairan/{id}', 'pencairan')->whereNumber('id')->name('pencairan');
    Route::get('/pencairan-saldo/{id}', 'pencairanSaldo')->whereNumber('id')->name('pencairan-saldo');
});
Route::get('/absensi-wajah-foto/{wajah}', [\App\Http\Controllers\AbsensiController::class, 'fotoWajah'])->name('absensi.foto-wajah')->middleware('auth.api');

Route::middleware(['auth.api', 'portal:mitra'])->group(function () {
    Route::resource('/mitra', MitraBerandaController::class);
    Route::resource('/laporan-mitra', LaporanKerjaMitraController::class);
    Route::resource('/penagihan-mitra', PenagihanMitraController::class);
    Route::get('/coming-soon', [PenagihanMitraController::class, 'indexComingSoon'])->name('coming-soon.index');
    Route::get('/show-barang', [PenagihanMitraController::class, 'showBarang'])->name('show-barang');
    Route::resource('/pembayaran-mitra', PembayaranMitraController::class);
    // aduan kejanggalan (hitungan tagihan / pekerjaan teknisi)
    Route::get('/aduan-mitra', [AduanMitraController::class, 'mitraIndex'])->name('aduan-mitra.index');
    Route::post('/aduan-mitra', [AduanMitraController::class, 'mitraStore'])->name('aduan-mitra.store');
    // booking order jasa: mitra memesan, admin menjadikannya Work Order
    Route::get('/booking-mitra', [\App\Http\Controllers\BookingMitraController::class, 'mitraIndex'])->name('booking-mitra.index');
    Route::get('/booking-mitra/ketersediaan', [\App\Http\Controllers\BookingMitraController::class, 'mitraKetersediaan'])->name('booking-mitra.ketersediaan')->middleware('throttle:60,1');
    Route::post('/booking-mitra', [\App\Http\Controllers\BookingMitraController::class, 'mitraStore'])->name('booking-mitra.store')->middleware('throttle:10,1');
    Route::post('/booking-mitra/{booking}/batal', [\App\Http\Controllers\BookingMitraController::class, 'mitraBatal'])->whereNumber('booking')->name('booking-mitra.batal');
});

Route::middleware(['auth.api', 'portal:teknisi'])->group(function () {
    Route::resource('/teknisi', TeknisiBerandaController::class);
    Route::resource('/laporan', LaporanKerjaController::class);
    Route::get('/laporan-all', [LaporanKerjaController::class, 'indexAll'])->name('laporan-all.index');
    // tim susulan / pengganti bergabung ke laporan PIC pertama (jam & barang sendiri)
    Route::get('/laporan-gabung', [\App\Http\Controllers\GabungLaporanController::class, 'index'])->name('laporan-gabung.index');
    Route::get('/laporan-gabung/{laporan}', [\App\Http\Controllers\GabungLaporanController::class, 'create'])->name('laporan-gabung.create');
    Route::post('/laporan-gabung/{laporan}', [\App\Http\Controllers\GabungLaporanController::class, 'store'])->name('laporan-gabung.store');
    // rekan yang dicentang "Beda jam" mengisi jam & waktu tundanya sendiri
    Route::get('/laporan-jam-saya/{laporan}', [\App\Http\Controllers\JamSayaController::class, 'edit'])->name('laporan-jam-saya.edit');
    Route::post('/laporan-jam-saya/{laporan}', [\App\Http\Controllers\JamSayaController::class, 'update'])->name('laporan-jam-saya.update');
    Route::delete('/delete-image/{id}', [LaporanKerjaController::class, 'deleteImage'])->name('delete-image');

    // Work order yang ditugaskan ke teknisi yang login (dicek di controller)
    Route::get('/tugas', [TugasTeknisiController::class, 'index'])->name('tugas.index');
    // WO yang diajukan teknisi sendiri & langsung dikerjakan (saklar laporan_wajib_wo)
    Route::get('/tugas-ajukan', [\App\Http\Controllers\PengajuanWoController::class, 'create'])->name('tugas.ajukan');
    Route::post('/tugas-ajukan', [\App\Http\Controllers\PengajuanWoController::class, 'store'])->name('tugas.ajukan.store')->middleware('throttle:10,1');
    Route::get('/tugas-ajukan/pelanggan', [\App\Http\Controllers\PengajuanWoController::class, 'cari'])->name('tugas.ajukan.cari')->middleware('throttle:60,1');
    Route::get('/tugas-ajukan/cek', [\App\Http\Controllers\PengajuanWoController::class, 'cek'])->name('tugas.ajukan.cek')->middleware('throttle:60,1');
    Route::get('/tugas/{workOrder}', [TugasTeknisiController::class, 'show'])->name('tugas.show');
    Route::post('/tugas/{workOrder}/aksi', [TugasTeknisiController::class, 'aksi'])->name('tugas.aksi');
    Route::post('/tugas/{workOrder}/ambil', [TugasTeknisiController::class, 'ambil'])->name('tugas.ambil');
    Route::post('/tugas/{workOrder}/gabung', [TugasTeknisiController::class, 'gabung'])->name('tugas.gabung');
    Route::post('/tugas/{workOrder}/minta-bantuan', [TugasTeknisiController::class, 'mintaBantuan'])->name('tugas.minta-bantuan')->middleware('throttle:10,1');
    Route::post('/tugas-catatan/{catatan}/ajukan', [TugasTeknisiController::class, 'ajukanCatatan'])->name('tugas.catatan.ajukan');
    Route::post('/tugas/{workOrder}/jadwal-ulang', [TugasTeknisiController::class, 'jadwalUlang'])->name('tugas.jadwal-ulang');
    // barang dicatat selama WO dikerjakan (saklar catat_barang_wo)
    Route::get('/tugas/{workOrder}/barang', [\App\Http\Controllers\BarangWorkOrderController::class, 'edit'])->name('tugas.barang');
    Route::post('/tugas/{workOrder}/barang', [\App\Http\Controllers\BarangWorkOrderController::class, 'update'])->name('tugas.barang.update');
    Route::get('/kpi-saya', [KpiSayaController::class, 'index'])->name('kpi-saya.index');
    Route::get('/jadwal-saya', [\App\Http\Controllers\JadwalSayaController::class, 'index'])->name('jadwal-saya.index');
    Route::post('/jadwal-saya/pengajuan', [\App\Http\Controllers\JadwalSayaController::class, 'ajukan'])->name('jadwal-saya.ajukan');
    Route::post('/jadwal-saya/pengajuan/{pengajuan}/batal', [\App\Http\Controllers\JadwalSayaController::class, 'batal'])->name('jadwal-saya.batal');
    Route::post('/jadwal-saya/pengajuan/{pengajuan}/bukti', [\App\Http\Controllers\JadwalSayaController::class, 'unggahBukti'])->name('jadwal-saya.bukti');
    // PIC magang: jadwal anak magang di kantornya (App\Services\JadwalKantor; bukan PIC = 404)
    Route::prefix('jadwal-magang-kantor')->name('pic-jadwal.')->group(function () {
        Route::get('/', [\App\Http\Controllers\JadwalKantorController::class, 'index'])->name('index');
        Route::post('/', [\App\Http\Controllers\JadwalKantorController::class, 'simpan'])->name('simpan');
        Route::post('/izin/{izin}/putuskan', [\App\Http\Controllers\JadwalKantorController::class, 'putuskan'])->name('putuskan');
        Route::post('/izin/{izin}/batal', [\App\Http\Controllers\JadwalKantorController::class, 'batal'])->name('batal');
    });
    // PIC magang: absensi anak magang di kantornya (App\Services\PicMagang; bukan PIC = 404)
    Route::prefix('absensi-magang-cabang')->name('pic-absensi.')->group(function () {
        Route::get('/', [\App\Http\Controllers\AbsensiController::class, 'index'])->name('index');
        Route::post('/{absensi}/{jenis}/putuskan', [\App\Http\Controllers\AbsensiController::class, 'putuskan'])->whereIn('jenis', ['masuk', 'pulang'])->name('putuskan');
        Route::post('/{absensi}/urgensi', [\App\Http\Controllers\AbsensiController::class, 'urgensi'])->name('urgensi');
        Route::post('/wajah/{wajah}/putuskan', [\App\Http\Controllers\AbsensiController::class, 'putuskanWajah'])->name('wajah.putuskan')->whereNumber('wajah');
        Route::delete('/wajah/{wajah}', [\App\Http\Controllers\AbsensiController::class, 'hapusWajah'])->name('wajah.hapus');
        Route::post('/izin/{izin}/putuskan', [\App\Http\Controllers\AbsensiController::class, 'putuskanIzin'])->name('izin.putuskan');
        Route::post('/izin-telepon', [\App\Http\Controllers\AbsensiController::class, 'izinTelepon'])->name('izin.telepon');
        Route::post('/catatan/{catatan}/putuskan', [\App\Http\Controllers\AbsensiController::class, 'putuskanCatatan'])->name('catatan.putuskan');
    });
    // absensi (selfie + lokasi), hanya bila saklar absensi aktif
    Route::get('/absen-saya', [\App\Http\Controllers\AbsenSayaController::class, 'index'])->name('absen-saya.index');
    Route::post('/absen-saya/{jenis}', [\App\Http\Controllers\AbsenSayaController::class, 'kirim'])->whereIn('jenis', ['masuk', 'pulang'])->name('absen-saya.kirim')->middleware('throttle:absen-kirim');
    Route::get('/absen-saya-wajah', [\App\Http\Controllers\AbsenSayaController::class, 'wajah'])->name('absen-saya.wajah');
    Route::post('/absen-saya-wajah', [\App\Http\Controllers\AbsenSayaController::class, 'daftarWajah'])->name('absen-saya.wajah.daftar')->middleware('throttle:absen-wajah');
    Route::post('/absen-saya-izin', [\App\Http\Controllers\AbsenSayaController::class, 'ajukanIzin'])->name('absen-saya.izin.store')->middleware('throttle:absen-izin');
    Route::post('/absen-saya-izin/{izin}/batal', [\App\Http\Controllers\AbsenSayaController::class, 'batalIzin'])->name('absen-saya.izin.batal');
    Route::post('/absen-saya-catatan/{catatan}', [\App\Http\Controllers\AbsenSayaController::class, 'ajukanCatatan'])->name('absen-saya.catatan.ajukan');
    Route::post('/absen-saya-push', [\App\Http\Controllers\AbsenSayaController::class, 'langganPush'])->name('absen-saya.push.langgan')->middleware('throttle:absen-push');
    Route::post('/absen-saya-push/henti', [\App\Http\Controllers\AbsenSayaController::class, 'hentiPush'])->name('absen-saya.push.henti')->middleware('throttle:absen-push');
    Route::post('/absen-saya-lewati', [\App\Http\Controllers\AbsenSayaController::class, 'lewati'])->name('absen-saya.lewati');
    Route::post('/absen-saya-push/uji', [\App\Http\Controllers\AbsenSayaController::class, 'ujiPush'])->name('absen-saya.push.uji')->middleware('throttle:absen-push-uji');
    // reimburse BBM yang diajukan sendiri (kendaraan kantor / mandiri), tanpa harus lewat laporan kerja
    Route::get('/reimburse-saya', [\App\Http\Controllers\ReimburseSayaController::class, 'index'])->name('reimburse-saya.index');
    Route::post('/reimburse-saya', [\App\Http\Controllers\ReimburseSayaController::class, 'store'])->name('reimburse-saya.store');
    Route::put('/reimburse-saya/{reimburse}', [\App\Http\Controllers\ReimburseSayaController::class, 'update'])->name('reimburse-saya.update');
    Route::delete('/reimburse-saya/{reimburse}', [\App\Http\Controllers\ReimburseSayaController::class, 'destroy'])->name('reimburse-saya.destroy');
});

// Monitoring jaringan (NMS, docs/RANCANGAN-NMS.md). Saklar NMS_AKTIF; mati = halaman "belum aktif".
// Portal admin dan teknisi: role teknisi boleh diberi izin NMS (HakAkses::IZIN_PORTAL_TEKNISI) di menu Role & Akses.
Route::middleware(['auth.api', 'portal:admin,teknisi'])->group(function () {
    Route::prefix('nms')->name('nms.')->controller(\App\Http\Controllers\Nms\NmsController::class)->group(function () {
        Route::middleware('izin:nms.lihat,nms.kelola')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/peta', 'peta')->name('peta');
            Route::get('/peta/data', 'petaData')->name('peta.data');
            Route::get('/peta/live', 'petaLive')->name('peta.live');
            Route::get('/perangkat/{perangkat}', 'perangkat')->name('perangkat')->whereNumber('perangkat');
            Route::get('/grafik', 'grafik')->name('grafik');
            Route::get('/riwayat', 'riwayat')->name('riwayat');
        });
        // Tahap 2/3: pelanggan PPPoE (saklar NMS_PPPOE_AKTIF / NMS_PING_PELANGGAN)
        Route::middleware('izin:nms.pelanggan.lihat,nms.pelanggan.kelola')->controller(\App\Http\Controllers\Nms\PppoeController::class)->group(function () {
            Route::get('/pppoe', 'index')->name('pppoe');
            Route::get('/pppoe/{pppoe}', 'detail')->name('pppoe.detail')->whereNumber('pppoe');
            Route::get('/pppoe/{pppoe}/grafik', 'grafik')->name('pppoe.grafik')->whereNumber('pppoe');
            Route::get('/pppoe/{pppoe}/ringkas', 'ringkas')->name('pppoe.ringkas')->whereNumber('pppoe');
            Route::get('/pppoe/{pppoe}/live', 'live')->name('pppoe.live')->whereNumber('pppoe');
        });
        // mitra dedicated IP statis (saklar NMS_MITRA_AKTIF)
        Route::middleware('izin:nms.lihat,nms.kelola')->controller(\App\Http\Controllers\Nms\MitraController::class)->group(function () {
            Route::get('/mitra', 'index')->name('mitra');
            Route::get('/mitra/{mitra}', 'detail')->name('mitra.detail')->whereNumber('mitra');
            Route::get('/mitra/{mitra}/grafik', 'grafik')->name('mitra.grafik')->whereNumber('mitra');
            Route::get('/mitra/{mitra}/live', 'live')->name('mitra.live')->whereNumber('mitra');
        });
        // peta pelanggan PPPoE per OLT/PON/ODC/ODP (saklar NMS_PETA_PELANGGAN, docs/RANCANGAN-NMS-PETA-PELANGGAN.md)
        Route::middleware('izin:nms.pelanggan.lihat,nms.pelanggan.kelola')->controller(\App\Http\Controllers\Nms\PetaPelangganController::class)->group(function () {
            Route::get('/peta-pelanggan', 'peta')->name('peta-pelanggan');
            Route::get('/peta-pelanggan/data', 'data')->name('peta-pelanggan.data');
            Route::post('/peta-pelanggan/live', 'live')->name('peta-pelanggan.live');
        });
        Route::middleware(['izin:nms.pelanggan.kelola', \App\Http\Middleware\KunciTitikNms::class])->controller(\App\Http\Controllers\Nms\TitikController::class)->group(function () {
            Route::get('/titik', 'index')->name('titik');
            Route::post('/titik', 'simpan')->name('titik.simpan');
            Route::put('/titik/{titik}', 'ubah')->name('titik.ubah')->whereNumber('titik');
            Route::put('/titik/{titik}/induk', 'induk')->name('titik.induk')->whereNumber('titik');
            Route::put('/titik/{titik}/warna', 'warna')->name('titik.warna')->whereNumber('titik');
            Route::delete('/titik/{titik}', 'hapus')->name('titik.hapus')->whereNumber('titik');
            Route::get('/titik/pelanggan', 'cariPelanggan')->name('titik.pelanggan');
            Route::post('/titik/pelanggan', 'pasang')->name('titik.pasang');
            Route::post('/titik/pelanggan/lepas', 'lepas')->name('titik.lepas');
            Route::post('/titik/posisi', 'posisi')->name('titik.posisi');
            Route::post('/titik/warna-patokan', 'simpanPatokan')->name('titik.patokan');
            Route::delete('/titik/warna-patokan', 'hapusPatokan')->name('titik.patokan.hapus');
        });
        Route::put('/mitra/{mitra}/vlan', [\App\Http\Controllers\Nms\MitraController::class, 'ubahVlan'])
            ->middleware('izin:nms.kelola')->name('mitra.vlan')->whereNumber('mitra');
        Route::middleware('izin:nms.kelola')->controller(\App\Http\Controllers\Nms\KelolaNmsController::class)->group(function () {
            Route::get('/kelola', 'index')->name('kelola');
            Route::post('/kelola/perangkat', 'simpanPerangkat')->name('perangkat.simpan');
            Route::put('/kelola/perangkat/{perangkat}', 'ubahPerangkat')->name('perangkat.ubah')->whereNumber('perangkat');
            Route::delete('/kelola/perangkat/{perangkat}', 'hapusPerangkat')->name('perangkat.hapus')->whereNumber('perangkat');
            Route::post('/kelola/tautan', 'simpanTautan')->name('tautan.simpan');
            Route::put('/kelola/tautan/{tautan}', 'ubahTautan')->name('tautan.ubah')->whereNumber('tautan');
            Route::delete('/kelola/tautan/{tautan}', 'hapusTautan')->name('tautan.hapus')->whereNumber('tautan');
            Route::post('/peta/posisi', 'simpanPosisi')->name('peta.posisi');
            Route::post('/periksa', 'periksa')->name('periksa');
            Route::post('/notifikasi', 'simpanNotifikasi')->name('notifikasi');
            Route::post('/notifikasi/uji', 'ujiNotifikasi')->name('notifikasi.uji');
            Route::post('/kredensial', 'simpanKredensial')->name('kredensial');
            Route::post('/kredensial/uji', 'ujiKredensial')->name('kredensial.uji');
        });
    });
});

// Panel admin: semua role berportal "admin" (superadmin, admin, operator, role buatan superadmin).
// Tiap menu dijaga izin yang diatur di menu Role & Akses (lihat App\Services\HakAkses).
Route::middleware(['auth.api', 'portal:admin'])->group(function () {
    // C6: Beranda Kerja, semua role admin (kartu disaring per izin di AntreanKerja)
    Route::get('/beranda-kerja', [\App\Http\Controllers\BerandaKerjaController::class, 'index'])->name('beranda-kerja');
    // pencarian data di navbar (JSON); tiap kelompok hasil dicek izinnya lagi di PencarianAdmin
    Route::get('/cari', [\App\Http\Controllers\CariController::class, 'index'])->name('cari.index')->middleware('izin:' . implode(',', \App\Services\PencarianAdmin::IZIN));
    Route::get('/admin', [AdminBerandaController::class, 'index'])->name('admin.index')->middleware('izin:dashboard');
    Route::get('/dashboard-data', [AdminBerandaController::class, 'data'])->name('dashboard.data')->middleware('izin:dashboard'); // chart dashboard (JSON)
    Route::resource('/admin', AdminBerandaController::class)->except(['index']); // pengaturan akun: semua role admin

    // urutan penting: rute "create" harus terdaftar sebelum "show" ({laporan_admin})
    Route::resource('/laporan-admin', LaporanKerjaAdminController::class)->except(['index', 'show'])->middleware('izin:laporan.approve');
    Route::resource('/laporan-admin', LaporanKerjaAdminController::class)->only(['index', 'show'])->middleware('izin:laporan.lihat');
    Route::get('/laporan-admin/{laporan}/pratinjau', [LaporanKerjaAdminController::class, 'pratinjau'])->name('laporan-admin.pratinjau')->middleware('izin:laporan.opsi_tagihan,tagihan.ubah');
    Route::post('/laporan-admin/{laporan}/klaim-kendaraan', [LaporanKerjaAdminController::class, 'klaimKendaraan'])->name('laporan-admin.klaim-kendaraan')->middleware('izin:reimburse');
    Route::get('/laporan-admin/{laporan}/tagihan', [TagihanLaporanController::class, 'edit'])->name('tagihan-laporan.edit')->middleware('izin:tagihan.ubah');
    Route::put('/laporan-admin/{laporan}/tagihan', [TagihanLaporanController::class, 'update'])->name('tagihan-laporan.update')->middleware('izin:tagihan.ubah');

    Route::resource('/biaya-admin', BiayaController::class)->middleware('izin:biaya');
    Route::resource('/penagihan-admin', PenagihanController::class)->middleware('izin:penagihan');
    Route::resource('/pembayaran-admin', PembayaranController::class)->middleware('izin:pembayaran');
    // edit pembayaran & putusan superadmin (App\Services\PersetujuanPembayaran; saklar pembayaran_perlu_persetujuan)
    Route::middleware('izin:pembayaran,penagihan')->name('pengajuan-pembayaran.')->controller(\App\Http\Controllers\PengajuanPembayaranController::class)->group(function () {
        Route::post('/pembayaran-admin/{pembayaran}/edit', 'edit')->whereNumber('pembayaran')->name('edit');
        Route::post('/pengajuan-pembayaran/{pengajuan}/setujui', 'setujui')->whereNumber('pengajuan')->name('setujui');
        Route::post('/pengajuan-pembayaran/{pengajuan}/tolak', 'tolak')->whereNumber('pengajuan')->name('tolak');
        Route::post('/pengajuan-pembayaran/{pengajuan}/tarik', 'tarik')->whereNumber('pengajuan')->name('tarik');
    });
    // saldo mitra: kelebihan bayar, pencairan, transfer kembali (App\Services\SaldoMitraLayanan; saklar saldo_mitra)
    Route::middleware('izin:pembayaran,penagihan')->prefix('saldo-mitra')->name('saldo-mitra.')->controller(\App\Http\Controllers\SaldoMitraController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{saldo}', 'show')->whereNumber('saldo')->name('show');
        Route::post('/{saldo}/ajukan', 'ajukan')->whereNumber('saldo')->name('ajukan');
        Route::post('/pembayaran/{pembayaran}/pindahkan', 'pindahkan')->whereNumber('pembayaran')->name('pindahkan');
        Route::post('/tagihan/{penagihan}/bayar', 'bayarTagihan')->whereNumber('penagihan')->name('bayar-tagihan');
        Route::post('/pencairan/{pencairan}/setujui', 'setujui')->whereNumber('pencairan')->name('setujui');
        Route::post('/pencairan/{pencairan}/tolak', 'tolak')->whereNumber('pencairan')->name('tolak');
        Route::post('/pencairan/{pencairan}/cairkan', 'cairkan')->whereNumber('pencairan')->name('cairkan');
        Route::post('/pencairan/{pencairan}/batal', 'batal')->whereNumber('pencairan')->name('batal');
    });
    // mitra tidak terdaftar: tagihan per laporan (terbit saat Accept) + pembayaran dicatat admin
    Route::middleware('izin:penagihan')->prefix('mitra-tidak-terdaftar')->name('mitra-luar.')->controller(\App\Http\Controllers\MitraLuarController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/tagihan/{penagihan}', 'show')->whereNumber('penagihan')->name('show');
        Route::post('/tagihan/{penagihan}/bayar', 'bayar')->whereNumber('penagihan')->name('bayar');
        Route::delete('/tagihan/{penagihan}', 'hapus')->whereNumber('penagihan')->name('hapus');
        Route::post('/pembayaran/{pembayaran}/batal', 'batalBayar')->whereNumber('pembayaran')->name('batal-bayar');
        Route::post('/laporan/{laporan}/terbitkan', 'terbitkan')->whereNumber('laporan')->name('terbitkan');
        Route::put('/mitra/{mitraLuar}', 'ubahMitra')->whereNumber('mitraLuar')->name('ubah-mitra');
    });
    Route::resource('/rekening-bank', \App\Http\Controllers\RekeningBankController::class)->only(['index', 'store', 'update', 'destroy'])->middleware('izin:rekening_bank');
    Route::get('/reimburse-admin', [ReimburseController::class, 'index'])->name('reimburse-admin.index')->middleware('izin:reimburse');
    Route::put('/reimburse-admin/{reimburse}', [ReimburseController::class, 'update'])->name('reimburse-admin.update')->middleware('izin:reimburse');
    // klaim reimburse per teknisi: total per orang, setujui / tolak sekaligus, lalu cairkan semua
    Route::middleware('izin:reimburse')->prefix('reimburse-admin/teknisi')->name('reimburse-admin.teknisi')->controller(\App\Http\Controllers\ReimburseTeknisiController::class)->group(function () {
        Route::get('/', 'index');
        Route::get('/{user}', 'show')->whereNumber('user')->name('.show');
        Route::post('/{user}/putuskan', 'putuskan')->whereNumber('user')->name('.putuskan');
    });
    // pencairan reimburse akhir bulan (integrasi finance tahap 4)
    Route::middleware('izin:reimburse')->prefix('pencairan-reimburse')->name('pencairan-reimburse.')->controller(\App\Http\Controllers\PencairanReimburseController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/cairkan', 'cairkan')->name('cairkan');
        Route::post('/{pencairan}/batal', 'batal')->whereNumber('pencairan')->name('batal');
    });
    Route::get('/tagihan-show/{id}', [PembayaranController::class, 'indexShow'])->name('penagihan-show.index')->middleware('izin:pembayaran,penagihan');

    // nilai KPI operator milik sendiri (tanpa izin khusus)
    Route::get('/kpi-saya-admin', [KpiSayaController::class, 'index'])->name('kpi-saya-admin.index');
    // jadwal kerja milik sendiri + pengajuan cuti / izin / sakit (tanpa izin khusus)
    Route::get('/jadwal-saya-admin', [\App\Http\Controllers\JadwalSayaController::class, 'index'])->name('jadwal-saya-admin.index');
    Route::post('/jadwal-saya-admin/pengajuan', [\App\Http\Controllers\JadwalSayaController::class, 'ajukan'])->name('jadwal-saya-admin.ajukan');
    Route::post('/jadwal-saya-admin/pengajuan/{pengajuan}/batal', [\App\Http\Controllers\JadwalSayaController::class, 'batal'])->name('jadwal-saya-admin.batal');
    Route::post('/jadwal-saya-admin/pengajuan/{pengajuan}/bukti', [\App\Http\Controllers\JadwalSayaController::class, 'unggahBukti'])->name('jadwal-saya-admin.bukti');
    Route::get('/absen-saya-admin', [\App\Http\Controllers\AbsenSayaController::class, 'index'])->name('absen-saya-admin.index');
    Route::post('/absen-saya-admin/{jenis}', [\App\Http\Controllers\AbsenSayaController::class, 'kirim'])->whereIn('jenis', ['masuk', 'pulang'])->name('absen-saya-admin.kirim')->middleware('throttle:absen-kirim');
    Route::get('/absen-saya-admin-wajah', [\App\Http\Controllers\AbsenSayaController::class, 'wajah'])->name('absen-saya-admin.wajah');
    Route::post('/absen-saya-admin-wajah', [\App\Http\Controllers\AbsenSayaController::class, 'daftarWajah'])->name('absen-saya-admin.wajah.daftar')->middleware('throttle:absen-wajah');
    Route::post('/absen-saya-admin-izin', [\App\Http\Controllers\AbsenSayaController::class, 'ajukanIzin'])->name('absen-saya-admin.izin.store')->middleware('throttle:absen-izin');
    Route::post('/absen-saya-admin-izin/{izin}/batal', [\App\Http\Controllers\AbsenSayaController::class, 'batalIzin'])->name('absen-saya-admin.izin.batal');
    Route::post('/absen-saya-admin-catatan/{catatan}', [\App\Http\Controllers\AbsenSayaController::class, 'ajukanCatatan'])->name('absen-saya-admin.catatan.ajukan');
    Route::post('/absen-saya-admin-push', [\App\Http\Controllers\AbsenSayaController::class, 'langganPush'])->name('absen-saya-admin.push.langgan')->middleware('throttle:absen-push');
    Route::post('/absen-saya-admin-push/henti', [\App\Http\Controllers\AbsenSayaController::class, 'hentiPush'])->name('absen-saya-admin.push.henti')->middleware('throttle:absen-push');
    Route::post('/absen-saya-admin-lewati', [\App\Http\Controllers\AbsenSayaController::class, 'lewati'])->name('absen-saya-admin.lewati');
    Route::post('/absen-saya-admin-push/uji', [\App\Http\Controllers\AbsenSayaController::class, 'ujiPush'])->name('absen-saya-admin.push.uji')->middleware('throttle:absen-push-uji');

    // Absensi staf Skytama: rekap & persetujuan (absen.setujui), area kerja & pengaturan (absen.kelola). docs/RANCANGAN-ABSENSI.md
    Route::get('/absensi', [\App\Http\Controllers\AbsensiController::class, 'index'])->name('absensi.index')->middleware('izin:absen.setujui,absen.kelola');
    Route::post('/absensi/{absensi}/{jenis}/putuskan', [\App\Http\Controllers\AbsensiController::class, 'putuskan'])->whereIn('jenis', ['masuk', 'pulang'])->name('absensi.putuskan')->middleware('izin:absen.setujui');
    Route::post('/absensi-wajah/{wajah}/putuskan', [\App\Http\Controllers\AbsensiController::class, 'putuskanWajah'])->name('absensi.wajah.putuskan')->middleware('izin:absen.setujui');
    Route::delete('/absensi-wajah/{wajah}', [\App\Http\Controllers\AbsensiController::class, 'hapusWajah'])->name('absensi.wajah.hapus')->middleware('izin:absen.setujui');
    Route::post('/absensi-izin/{izin}/putuskan', [\App\Http\Controllers\AbsensiController::class, 'putuskanIzin'])->name('absensi.izin.putuskan')->middleware('izin:absen.setujui');
    Route::post('/absensi-izin-telepon', [\App\Http\Controllers\AbsensiController::class, 'izinTelepon'])->name('absensi.izin.telepon')->middleware('izin:absen.setujui');
    Route::post('/absensi-catatan/{catatan}/putuskan', [\App\Http\Controllers\AbsensiController::class, 'putuskanCatatan'])->name('absensi.catatan.putuskan')->middleware('izin:absen.setujui');
    Route::post('/absensi/{absensi}/urgensi', [\App\Http\Controllers\AbsensiController::class, 'urgensi'])->name('absensi.urgensi')->middleware('izin:absen.urgensi');
    Route::middleware('izin:absen.kelola')->group(function () {
        Route::post('/absensi-area', [\App\Http\Controllers\AbsensiController::class, 'simpanArea'])->name('absensi.area.store');
        Route::put('/absensi-area/{area}', [\App\Http\Controllers\AbsensiController::class, 'ubahArea'])->name('absensi.area.update');
        Route::delete('/absensi-area/{area}', [\App\Http\Controllers\AbsensiController::class, 'hapusArea'])->name('absensi.area.destroy');
        Route::post('/absensi-kantor-tetap', [\App\Http\Controllers\AbsensiController::class, 'simpanKantorTetap'])->name('absensi.kantor-tetap');
        Route::post('/absensi-pengaturan', [\App\Http\Controllers\AbsensiController::class, 'simpanPengaturan'])->name('absensi.pengaturan');
        Route::post('/absensi-sapaan', [\App\Http\Controllers\AbsensiController::class, 'simpanSapaan'])->name('absensi.sapaan.store');
        Route::put('/absensi-sapaan/{sapaan}', [\App\Http\Controllers\AbsensiController::class, 'ubahSapaan'])->name('absensi.sapaan.update');
        Route::delete('/absensi-sapaan/{sapaan}', [\App\Http\Controllers\AbsensiController::class, 'hapusSapaan'])->name('absensi.sapaan.destroy');
    });
    // admin Skytama memantau absensi divisi magang (hanya baca)
    Route::get('/absensi-magang', [\App\Http\Controllers\AbsensiController::class, 'index'])->name('pantau-absensi-magang.index')->middleware('izin:absen.pantau_magang');

    // performa pengerjaan teknisi: analisis, tidak masuk KPI / gaji dan tidak terlihat teknisi (docs/RANCANGAN-PERFORMA.md)
    Route::middleware('izin:performa.lihat')->prefix('performa-teknisi')->name('performa.')->controller(\App\Http\Controllers\PerformaTeknisiController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{user}', 'show')->whereNumber('user')->name('show');
        Route::post('/pengaturan', 'simpanPengaturan')->name('pengaturan');
    });

    // rekap bulanan KPI + performa tim, siap cetak / PDF: tiap bagian hanya untuk pemegang izinnya
    Route::get('/rekap-tim', [\App\Http\Controllers\RekapTimController::class, 'index'])->name('rekap-tim')->middleware('izin:gaji,performa.lihat');

    // catatan disiplin & garansi KPI teknisi: pemegang izin gaji (KPI) atau work order
    Route::get('/kpi-catatan', [\App\Http\Controllers\KpiCatatanController::class, 'index'])->name('kpi.catatan')->middleware('izin:gaji,work_order');
    Route::post('/kpi-catatan/{catatan}/putuskan', [\App\Http\Controllers\KpiCatatanController::class, 'putuskan'])->name('kpi.catatan.putuskan')->middleware('izin:gaji,work_order');

    // Divisi Magang: jadwal, cuti, KPI & catatan disiplin anak magang dikelola admin magang (terpisah dari manajemen Skytama)
    Route::get('/divisi-magang', [\App\Http\Controllers\DivisiMagangController::class, 'index'])->name('divisi-magang.index')->middleware('izin:magang.divisi');
    Route::post('/divisi-magang/ajukan', [\App\Http\Controllers\DivisiMagangController::class, 'ajukan'])->name('divisi-magang.ajukan')->middleware('izin:magang.divisi');
    // admin Skytama: setujui admin magang + evaluasi kasus garansi divisi magang
    Route::get('/divisi-magang-evaluasi', [\App\Http\Controllers\DivisiMagangController::class, 'evaluasi'])->name('divisi-magang.evaluasi')->middleware('izin:magang.setujui');
    Route::post('/divisi-magang-pengelola/{pengelola}/putuskan', [\App\Http\Controllers\DivisiMagangController::class, 'putuskan'])->name('divisi-magang.putuskan')->middleware('izin:magang.setujui');
    // kelola user magang: pindah role anggota magang (Magang <-> Admin magang) tanpa superadmin
    Route::get('/divisi-magang-user', [\App\Http\Controllers\DivisiMagangController::class, 'pengguna'])->name('magang-user.index')->middleware('izin:magang.user');
    Route::put('/divisi-magang-user/{user}', [\App\Http\Controllers\DivisiMagangController::class, 'aturPeran'])->name('magang-user.peran')->middleware('izin:magang.user');
    Route::middleware(['izin:magang.divisi', 'pengelola.magang'])->prefix('magang')->group(function () {
        Route::get('/jadwal', [\App\Http\Controllers\JadwalKerjaController::class, 'index'])->name('magang-jadwal.index');
        Route::get('/jadwal-kantor', [\App\Http\Controllers\JadwalKantorController::class, 'index'])->name('magang-jadwal.kantor');
        Route::post('/jadwal-kantor', [\App\Http\Controllers\JadwalKantorController::class, 'simpan'])->name('magang-jadwal.kantor.simpan');
        Route::post('/jadwal-kantor/izin/{izin}/putuskan', [\App\Http\Controllers\JadwalKantorController::class, 'putuskan'])->name('magang-jadwal.kantor.putuskan');
        Route::post('/jadwal/{user}/pola', [\App\Http\Controllers\JadwalKerjaController::class, 'pola'])->name('magang-jadwal.pola');
        Route::post('/jadwal-tanggal', [\App\Http\Controllers\JadwalKerjaController::class, 'simpanTanggal'])->name('magang-jadwal.tanggal.store');
        Route::delete('/jadwal-tanggal/{jadwalTanggal}', [\App\Http\Controllers\JadwalKerjaController::class, 'hapusTanggal'])->name('magang-jadwal.tanggal.destroy');
        Route::post('/jadwal/hari', [\App\Http\Controllers\JadwalKerjaController::class, 'hari'])->name('magang-jadwal.hari');
        Route::post('/jadwal/pilih', [\App\Http\Controllers\JadwalKerjaController::class, 'pilih'])->name('magang-jadwal.pilih');
        Route::post('/jadwal/batch', [\App\Http\Controllers\JadwalKerjaController::class, 'batch'])->name('magang-jadwal.batch');
        Route::get('/jadwal/ekspor', [\App\Http\Controllers\JadwalKerjaController::class, 'ekspor'])->name('magang-jadwal.ekspor');
        Route::post('/jadwal/impor', [\App\Http\Controllers\JadwalKerjaController::class, 'impor'])->name('magang-jadwal.impor');
        Route::post('/jadwal/pengajuan/{pengajuan}/setujui', [\App\Http\Controllers\JadwalKerjaController::class, 'setujuiPengajuan'])->name('magang-jadwal.pengajuan.setujui');
        Route::post('/jadwal/pengajuan/{pengajuan}/tolak', [\App\Http\Controllers\JadwalKerjaController::class, 'tolakPengajuan'])->name('magang-jadwal.pengajuan.tolak');
        Route::post('/jadwal/{user}/hak-cuti', [\App\Http\Controllers\JadwalKerjaController::class, 'hakCuti'])->name('magang-jadwal.hak-cuti');
        Route::get('/kpi', [KpiController::class, 'index'])->name('magang-kpi.index');
        Route::post('/kpi/hitung', [KpiController::class, 'hitung'])->name('magang-kpi.hitung');
        Route::get('/kpi/{kpi}', [KpiController::class, 'show'])->name('magang-kpi.show');
        Route::post('/kpi/{kpi}/kunci', [KpiController::class, 'kunci'])->name('magang-kpi.kunci');
        Route::post('/kpi-nilai/{nilai}/koreksi', [KpiController::class, 'koreksi'])->name('magang-kpi.koreksi');
        Route::get('/catatan', [\App\Http\Controllers\KpiCatatanController::class, 'index'])->name('magang-kpi.catatan');
        Route::post('/catatan/{catatan}/putuskan', [\App\Http\Controllers\KpiCatatanController::class, 'putuskan'])->name('magang-kpi.catatan.putuskan');
        Route::get('/absensi', [\App\Http\Controllers\AbsensiController::class, 'index'])->name('magang-absensi.index');
        Route::post('/absensi/{absensi}/{jenis}/putuskan', [\App\Http\Controllers\AbsensiController::class, 'putuskan'])->whereIn('jenis', ['masuk', 'pulang'])->name('magang-absensi.putuskan');
        Route::post('/absensi-wajah/{wajah}/putuskan', [\App\Http\Controllers\AbsensiController::class, 'putuskanWajah'])->name('magang-absensi.wajah.putuskan');
        Route::delete('/absensi-wajah/{wajah}', [\App\Http\Controllers\AbsensiController::class, 'hapusWajah'])->name('magang-absensi.wajah.hapus');
        Route::post('/absensi-izin/{izin}/putuskan', [\App\Http\Controllers\AbsensiController::class, 'putuskanIzin'])->name('magang-absensi.izin.putuskan');
        Route::post('/absensi-izin-telepon', [\App\Http\Controllers\AbsensiController::class, 'izinTelepon'])->name('magang-absensi.izin.telepon');
        Route::post('/absensi-catatan/{catatan}/putuskan', [\App\Http\Controllers\AbsensiController::class, 'putuskanCatatan'])->name('magang-absensi.catatan.putuskan');
        Route::post('/absensi/{absensi}/urgensi', [\App\Http\Controllers\AbsensiController::class, 'urgensi'])->name('magang-absensi.urgensi');
        Route::post('/absensi-pic', [\App\Http\Controllers\AbsensiController::class, 'simpanPic'])->name('magang-absensi.pic');
    });

    Route::middleware('izin:gaji')->group(function () {
        Route::resource('/item-gaji', ItemGajiController::class);
        Route::resource('/gaji-staff', GajiStaffController::class);
        Route::resource('/gaji-default', GajiDetailDefaultController::class);
        Route::post('/gaji-default/{pemilik}/kosongkan', [GajiDetailDefaultController::class, 'kosongkan'])->name('gaji-default.kosongkan');
        // persetujuan perubahan gaji (App\Services\PersetujuanGaji; saklar gaji_perlu_persetujuan)
        Route::controller(\App\Http\Controllers\PengajuanGajiController::class)->prefix('pengajuan-gaji/{pengajuan}')->whereNumber('pengajuan')->name('pengajuan-gaji.')->group(function () {
            Route::post('/setujui', 'setujui')->name('setujui');
            Route::post('/tolak', 'tolak')->name('tolak');
            Route::post('/tarik', 'tarik')->name('tarik');
        });

        // KPI teknisi (insentif gaji): hitung draf per bulan, koreksi, kunci
        Route::get('/kpi', [KpiController::class, 'index'])->name('kpi.index');
        Route::post('/kpi/hitung', [KpiController::class, 'hitung'])->name('kpi.hitung');
        Route::get('/kpi-pengaturan', [KpiController::class, 'pengaturan'])->name('kpi.pengaturan');
        Route::post('/kpi-pengaturan', [KpiController::class, 'simpanPengaturan'])->name('kpi.pengaturan.simpan');
        Route::get('/kpi/{kpi}', [KpiController::class, 'show'])->name('kpi.show');
        Route::post('/kpi/{kpi}/kunci', [KpiController::class, 'kunci'])->name('kpi.kunci');
        Route::post('/kpi-nilai/{nilai}/koreksi', [KpiController::class, 'koreksi'])->name('kpi.koreksi');
        Route::post('/kpi-porsi/{penugasan}', [KpiController::class, 'porsi'])->name('kpi.porsi');
        // skema KPI: tanggung jawab per role / pengguna
        Route::resource('/kpi-skema', KpiSkemaController::class)->except('show');
        Route::post('/kpi-skema-pengguna/{user}', [KpiSkemaController::class, 'pengguna'])->name('kpi-skema.pengguna');
    });

    Route::resource('/kendaraan', KendaraanController::class)->middleware('izin:kendaraan');
    Route::resource('/hari-libur', HariLiburController::class)->only(['index', 'store', 'update', 'destroy'])->parameters(['hari-libur' => 'hariLibur'])->middleware('izin:hari_libur');
    Route::get('/hari-libur-cek', [HariLiburController::class, 'cek'])->name('hari-libur.cek')->middleware('izin:hari_libur,laporan.approve');
    // periode kerja dashboard: diajukan pemegang izin shift, diputus superadmin / owner (dicek di controller)
    Route::middleware('izin:shift')->prefix('periode-kerja')->name('periode-kerja.')->controller(\App\Http\Controllers\PeriodeKerjaController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/contoh', 'contoh')->name('contoh');
        Route::post('/', 'store')->name('store');
        Route::post('/{aturan}/{aksi}', 'putuskan')->whereNumber('aturan')->whereIn('aksi', ['setujui', 'tolak', 'tarik'])->name('putuskan');
    });
    Route::resource('/shift-kerja', ShiftKerjaController::class)->only(['index', 'store', 'update', 'destroy'])->parameters(['shift-kerja' => 'shiftKerja'])->middleware('izin:shift');
    // jadwal kerja per pengguna (shift tetap + per tanggal): KPI operator & notifikasi gangguan
    Route::middleware('izin:shift')->group(function () {
        Route::get('/jadwal-kerja', [\App\Http\Controllers\JadwalKerjaController::class, 'index'])->name('jadwal-kerja.index');
        Route::post('/jadwal-kerja/{user}/pola', [\App\Http\Controllers\JadwalKerjaController::class, 'pola'])->name('jadwal-kerja.pola');
        Route::post('/jadwal-kerja-tanggal', [\App\Http\Controllers\JadwalKerjaController::class, 'simpanTanggal'])->name('jadwal-kerja.tanggal.store');
        Route::delete('/jadwal-kerja-tanggal/{jadwalTanggal}', [\App\Http\Controllers\JadwalKerjaController::class, 'hapusTanggal'])->name('jadwal-kerja.tanggal.destroy');
        Route::post('/jadwal-kerja/hari', [\App\Http\Controllers\JadwalKerjaController::class, 'hari'])->name('jadwal-kerja.hari');
        Route::post('/jadwal-kerja/pilih', [\App\Http\Controllers\JadwalKerjaController::class, 'pilih'])->name('jadwal-kerja.pilih');
        Route::post('/jadwal-kerja/batch', [\App\Http\Controllers\JadwalKerjaController::class, 'batch'])->name('jadwal-kerja.batch');
        Route::get('/jadwal-kerja/ekspor', [\App\Http\Controllers\JadwalKerjaController::class, 'ekspor'])->name('jadwal-kerja.ekspor');
        Route::post('/jadwal-kerja/impor', [\App\Http\Controllers\JadwalKerjaController::class, 'impor'])->name('jadwal-kerja.impor');
        Route::post('/jadwal-kerja/pengajuan/{pengajuan}/setujui', [\App\Http\Controllers\JadwalKerjaController::class, 'setujuiPengajuan'])->name('jadwal-kerja.pengajuan.setujui');
        Route::post('/jadwal-kerja/pengajuan/{pengajuan}/tolak', [\App\Http\Controllers\JadwalKerjaController::class, 'tolakPengajuan'])->name('jadwal-kerja.pengajuan.tolak');
        Route::post('/jadwal-kerja/{user}/hak-cuti', [\App\Http\Controllers\JadwalKerjaController::class, 'hakCuti'])->name('jadwal-kerja.hak-cuti');
        Route::post('/jadwal-kerja/pengajuan/batas-bukti', [\App\Http\Controllers\JadwalKerjaController::class, 'batasBukti'])->name('jadwal-kerja.pengajuan.batas-bukti');
    });

    Route::get('/pengaturan-tagihan', [PengaturanTagihanController::class, 'index'])->name('pengaturan-tagihan.index')->middleware('izin:pengaturan_tagihan');
    Route::put('/pengaturan-tagihan', [PengaturanTagihanController::class, 'update'])->name('pengaturan-tagihan.update')->middleware('izin:pengaturan_tagihan');
    // saklar di luar tagihan (tampilan admin, work order, persetujuan); izin sama dengan sebelum dipisah
    Route::get('/pengaturan-umum', [\App\Http\Controllers\PengaturanUmumController::class, 'index'])->name('pengaturan-umum.index')->middleware('izin:pengaturan_tagihan');
    Route::put('/pengaturan-umum', [\App\Http\Controllers\PengaturanUmumController::class, 'update'])->name('pengaturan-umum.update')->middleware('izin:pengaturan_tagihan');

    // FSM Fase 0: pelanggan Billing (baca saja), master jenis pekerjaan, audit log
    Route::middleware('izin:pelanggan.lihat')->group(function () {
        Route::get('/pelanggan-billing', [PelangganBillingController::class, 'index'])->name('pelanggan-billing.index');
        Route::get('/pelanggan-billing/{pelanggan}', [PelangganBillingController::class, 'show'])->name('pelanggan-billing.show');
    });
    Route::get('/pelanggan-billing-cari', [PelangganBillingController::class, 'cari'])->name('pelanggan-billing.cari')->middleware(['izin:pelanggan.lihat,work_order,tiket', 'throttle:60,1']);
    Route::get('/pelanggan-billing-wo-aktif', [PelangganBillingController::class, 'woAktif'])->name('pelanggan-billing.wo-aktif')->middleware(['izin:pelanggan.lihat,work_order,tiket', 'throttle:60,1']);
    // WO ajuan teknisi: diputus dari approval laporan maupun halaman WO
    Route::middleware('izin:laporan.approve,work_order')->group(function () {
        Route::post('/work-order/{workOrder}/ajuan/setujui', [\App\Http\Controllers\PengajuanWoController::class, 'setujui'])->name('work-order.ajuan.setujui');
        Route::post('/work-order/{workOrder}/ajuan/tolak', [\App\Http\Controllers\PengajuanWoController::class, 'tolak'])->name('work-order.ajuan.tolak');
    });
    Route::middleware('izin:work_order')->group(function () {
        Route::resource('/work-order', WorkOrderController::class)->only(['index', 'create', 'store', 'show', 'update'])->parameters(['work-order' => 'workOrder']);
        Route::post('/work-order/{workOrder}/tugaskan', [WorkOrderController::class, 'tugaskan'])->name('work-order.tugaskan');
        Route::post('/work-order/{workOrder}/tambah-tim', [WorkOrderController::class, 'tambahTim'])->name('work-order.tambah-tim');
        Route::post('/work-order/{workOrder}/ganti-teknisi', [WorkOrderController::class, 'gantiTeknisi'])->name('work-order.ganti-teknisi');
        Route::post('/work-order/{workOrder}/batalkan', [WorkOrderController::class, 'batalkan'])->name('work-order.batalkan');
        Route::post('/work-order/{workOrder}/selesaikan', [WorkOrderController::class, 'selesaikan'])->name('work-order.selesaikan');
        Route::post('/work-order/{workOrder}/jeda-pengingat', [WorkOrderController::class, 'jedaPengingat'])->name('work-order.jeda-pengingat');
        Route::post('/work-order/{workOrder}/lanjutkan-pengingat', [WorkOrderController::class, 'lanjutkanPengingat'])->name('work-order.lanjutkan-pengingat');
        Route::post('/work-order/{workOrder}/saran', [WorkOrderController::class, 'saran'])->name('work-order.saran');
        Route::post('/work-order/{workOrder}/tautkan-tiket', [WorkOrderController::class, 'tautkanTiket'])->name('work-order.tautkan-tiket');
        Route::post('/work-order-jadwal-ulang/{jadwalUlang}/tolak', [WorkOrderController::class, 'tolakJadwalUlang'])->name('work-order.jadwal-ulang.tolak');
        Route::get('/work-order-desa', [WorkOrderController::class, 'desa'])->name('work-order.desa');
        // booking order jasa dari mitra
        Route::get('/booking-admin', [\App\Http\Controllers\BookingMitraController::class, 'index'])->name('booking-admin.index');
        Route::get('/booking-admin/buat', [\App\Http\Controllers\BookingMitraController::class, 'create'])->name('booking-admin.create');
        Route::post('/booking-admin', [\App\Http\Controllers\BookingMitraController::class, 'store'])->name('booking-admin.store');
        Route::get('/booking-admin/{booking}', [\App\Http\Controllers\BookingMitraController::class, 'show'])->whereNumber('booking')->name('booking-admin.show');
        Route::post('/booking-admin/{booking}/terima', [\App\Http\Controllers\BookingMitraController::class, 'terima'])->whereNumber('booking')->name('booking-admin.terima');
        Route::post('/booking-admin/{booking}/tolak', [\App\Http\Controllers\BookingMitraController::class, 'tolak'])->whereNumber('booking')->name('booking-admin.tolak');
    });
    Route::middleware('izin:penagihan')->group(function () {
        // aduan kejanggalan dari mitra: periksa & putuskan siapa yang salah (masuk KPI)
        Route::get('/aduan', [AduanMitraController::class, 'index'])->name('aduan.index');
        Route::get('/aduan/{aduan}', [AduanMitraController::class, 'show'])->name('aduan.show');
        Route::post('/aduan/{aduan}/proses', [AduanMitraController::class, 'proses'])->name('aduan.proses');
        Route::post('/aduan/{aduan}/putuskan', [AduanMitraController::class, 'putuskan'])->name('aduan.putuskan');
    });

    Route::middleware('izin:tiket')->group(function () {
        // gangguan jaringan (pemantau MikroTik lewat Billing): tindakan operator
        Route::get('/gangguan', [GangguanController::class, 'index'])->name('gangguan.index');
        Route::post('/gangguan/periksa', [GangguanController::class, 'periksa'])->name('gangguan.periksa');
        Route::post('/gangguan/tindak', [GangguanController::class, 'tindak'])->name('gangguan.tindak');
        Route::post('/gangguan-pengecualian', [GangguanController::class, 'tambahPengecualian'])->name('gangguan.pengecualian.store');
        Route::post('/gangguan-pengecualian/{pengecualian}/cabut', [GangguanController::class, 'cabutPengecualian'])->name('gangguan.pengecualian.cabut');
        Route::resource('/tiket', TiketController::class)->only(['index', 'create', 'store', 'show']);
        Route::post('/tiket/{tiket}/tutup', [TiketController::class, 'tutup'])->name('tiket.tutup');
        Route::post('/tiket/{tiket}/buka', [TiketController::class, 'buka'])->name('tiket.buka');
        Route::post('/tiket/{tiket}/jadwal-tutup', [TiketController::class, 'jadwalTutup'])->name('tiket.jadwal-tutup');
        Route::post('/tiket/{tiket}/tautkan', [TiketController::class, 'tautkan'])->name('tiket.tautkan');
        Route::post('/tiket-tutup-lewat-wo', [TiketController::class, 'tutupLewatWo'])->name('tiket.tutup-lewat-wo');
    });
    Route::resource('/jenis-pekerjaan', JenisPekerjaanController::class)->only(['index', 'store', 'update'])->parameters(['jenis-pekerjaan' => 'jenisPekerjaan'])->middleware('izin:jenis_pekerjaan');
    Route::get('/audit-log', [AuditLogController::class, 'index'])->name('audit-log.index')->middleware('izin:audit.lihat');
    Route::get('/status-server', [\App\Http\Controllers\StatusServerController::class, 'index'])->name('status-server.index')->middleware('izin:sistem.status');
    Route::get('/status-server/pasang-scheduler.sh', [\App\Http\Controllers\StatusServerController::class, 'skripCron'])->name('status-server.skrip-cron')->middleware('izin:sistem.status');

});

// Role & hak akses: khusus superadmin (tidak bisa diberikan lewat checklist)
Route::middleware(['auth.api', 'role:superadmin'])->group(function () {
    Route::get('/peran', [PeranController::class, 'index'])->name('peran.index');
    Route::get('/peran/create', [PeranController::class, 'create'])->name('peran.create');
    Route::post('/peran', [PeranController::class, 'store'])->name('peran.store');
    Route::get('/peran/{peran}/edit', [PeranController::class, 'edit'])->name('peran.edit');
    Route::put('/peran/{peran}', [PeranController::class, 'update'])->name('peran.update');
    Route::delete('/peran/{peran}', [PeranController::class, 'destroy'])->name('peran.destroy');
    Route::put('/peran-user/{userId}', [PeranController::class, 'aturUser'])->name('peran.atur-user');
    // token API finance v1 (integrasi finance tahap 5)
    Route::get('/integrasi-finance', [\App\Http\Controllers\IntegrasiFinanceController::class, 'index'])->name('integrasi-finance.index');
    Route::post('/integrasi-finance', [\App\Http\Controllers\IntegrasiFinanceController::class, 'store'])->name('integrasi-finance.store');
    Route::post('/integrasi-finance/{klien}/cabut', [\App\Http\Controllers\IntegrasiFinanceController::class, 'cabut'])->whereNumber('klien')->name('integrasi-finance.cabut');
});

// Komentar laporan & notifikasi: semua role yang login, akses per laporan dicek di controller
Route::middleware(['auth.api'])->group(function () {
    // bukti cuti / izin / sakit: hanya pemilik atau pemegang izin shift (berkas disimpan privat)
    Route::get('/pengajuan-izin/{pengajuan}/bukti', [\App\Http\Controllers\JadwalSayaController::class, 'bukti'])->name('pengajuan-izin.bukti');
    Route::get('/notifikasi', [ChatLaporanController::class, 'notifikasi'])->name('notifikasi.index');
    Route::post('/notifikasi/baca-semua', [ChatLaporanController::class, 'bacaSemua'])->name('notifikasi.baca-semua');
    // panduan pemakaian: isi disaring sesuai role & izin (config/panduan.php)
    Route::get('/panduan', [\App\Http\Controllers\PanduanController::class, 'index'])->name('panduan.index');
    // pusat notifikasi: riwayat milik user yang login
    // tema tampilan milik pengguna sendiri, semua portal (saklar tema_pengguna)
    Route::put('/tema', [\App\Http\Controllers\TemaController::class, 'update'])->name('tema.update');
    Route::get('/notifikasi/pusat', [\App\Http\Controllers\PusatNotifikasiController::class, 'index'])->name('notifikasi.pusat');
    Route::post('/notifikasi/pusat/baca-semua', [\App\Http\Controllers\PusatNotifikasiController::class, 'bacaSemua'])->name('notifikasi.pusat.baca-semua');
    Route::get('/notifikasi/riwayat/{notifikasi}', [\App\Http\Controllers\PusatNotifikasiController::class, 'buka'])->whereNumber('notifikasi')->name('notifikasi.buka');
    Route::get('/notifikasi/laporan/{laporan}', [\App\Http\Controllers\PusatNotifikasiController::class, 'laporan'])->whereNumber('laporan')->name('notifikasi.laporan');
    // tautan notifikasi reimburse: ke halaman sesuai portal; bila pengajuan sudah dihapus, terangkan siapa yang menghapus
    Route::get('/notifikasi/reimburse/{id}', [\App\Http\Controllers\PusatNotifikasiController::class, 'reimburse'])->whereNumber('id')->name('notifikasi.reimburse');
    // popup profil rekan (klik foto/nama di komentar); data kerja saja, lihat ProfilRekanController
    Route::get('/profil-rekan/{user}', [\App\Http\Controllers\ProfilRekanController::class, 'show'])->whereNumber('user')->middleware('throttle:60,1')->name('profil-rekan.show');
    Route::get('/chat-laporan/show', [ChatLaporanController::class, 'show'])->name('chat-laporan.show');
    Route::get('/chat-laporan/{laporan}/fetch', [ChatLaporanController::class, 'fetch'])->name('chat-laporan.fetch');
    Route::post('/chat-laporan', [ChatLaporanController::class, 'store'])->name('chat-laporan.store');
    // komentar reimburse: pemilik pengajuan atau admin berizin "reimburse" (dicek di controller)
    Route::get('/chat-reimburse/{reimburse}/fetch', [\App\Http\Controllers\ChatReimburseController::class, 'fetch'])->name('chat-reimburse.fetch');
    Route::post('/chat-reimburse', [\App\Http\Controllers\ChatReimburseController::class, 'store'])->name('chat-reimburse.store');

    // ganti foto profil (semua portal): dikompres di server lalu diteruskan ke Gudang (batas Gudang 2 MB)
    Route::post('/profil/foto', [\App\Http\Controllers\FotoProfilController::class, 'update'])->name('profil.foto')->middleware('throttle:10,1');
    // rekening penerima pencairan reimburse (portal teknisi & admin; dicek di controller)
    Route::put('/profil/rekening', [\App\Http\Controllers\RekeningUserController::class, 'simpan'])->name('profil.rekening')->middleware('throttle:10,1');

    // komentar work order: tim teknisi WO atau admin berizin work order (dicek di controller)
    Route::get('/chat-wo/{workOrder}/fetch', [\App\Http\Controllers\ChatWorkOrderController::class, 'fetch'])->whereNumber('workOrder')->name('chat-wo.fetch');
    Route::post('/chat-wo', [\App\Http\Controllers\ChatWorkOrderController::class, 'store'])->name('chat-wo.store');

    // pesan pribadi antar user portal admin & teknisi (akses dicek di controller)
    Route::get('/pesan', [\App\Http\Controllers\PesanController::class, 'index'])->name('pesan.index');
    Route::get('/pesan/daftar', [\App\Http\Controllers\PesanController::class, 'daftar'])->name('pesan.daftar');
    Route::get('/pesan/jumlah', [\App\Http\Controllers\PesanController::class, 'jumlah'])->name('pesan.jumlah');
    Route::get('/pesan/kontak', [\App\Http\Controllers\PesanController::class, 'kontak'])->name('pesan.kontak');
    Route::get('/pesan/dengan/{user}', [\App\Http\Controllers\PesanController::class, 'fetch'])->whereNumber('user')->name('pesan.fetch');
    Route::post('/pesan', [\App\Http\Controllers\PesanController::class, 'kirim'])->name('pesan.kirim');
    Route::get('/pesan/lampiran/{pesan}', [\App\Http\Controllers\PesanController::class, 'lampiran'])->whereNumber('pesan')->name('pesan.lampiran');

    // tanda masih ada aktivitas (mouse/keyboard) dari browser, lihat public/js/sesi-idle.js
    Route::post('/sesi/ping', fn () => response()->json([
        'ok' => true,
        'idle_timeout' => (int) config('session.idle_timeout', 10),
    ]))->name('sesi.ping');
});
