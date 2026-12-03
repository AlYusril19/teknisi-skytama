<?php

namespace App\Http\Controllers;

use ApiResponse;
use App\Models\Biaya;
use App\Models\ChatLaporan;
use App\Models\GajiDetailDefault;
use App\Models\LaporanKerja;
use App\Models\Tagihan;
use App\Models\UserApi;
use App\Services\NotifikasiService;
use BarangHelper;
use Illuminate\Http\Request;
use Carbon\Carbon;

class LaporanKerjaAdminController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $perPage = 15;
        $customers = ApiResponse::get('/api/get-customer')->json();
        // Inisialisasi query
        $laporanQuery = LaporanKerja::query()->with('kendaraan')->where('status', 'selesai');

        // Cek apakah filter lembur dipilih
        if ($request->filter === 'lembur') {
            $laporanQuery->where(function($query) {
                $query->where('jam_selesai', '>', '17:00:00')
                    ->orWhere('jam_selesai', '<', '05:00:00');
            });
        }

        // Cek apakah filter transport dipilih
        if ($request->filter === 'transport') {
            $laporanQuery->whereHas('tagihan', function($query) {
                    $query->where('nama_biaya', 'like', '%Biaya Transport%');
            });
        }

        // Cek apakah ada pencarian berdasarkan nama barang atau laporan
        if ($request->search) {
            $laporanQuery->where(function ($query) use ($request) {
                $query->where('jenis_kegiatan', 'like', '%' . $request->search . '%')
                    ->orWhere('keterangan_kegiatan', 'like', '%' . $request->search . '%');
            });
        }

        // Cek apakah mitra dipilih
        if ($request->mitra) {
            $laporanQuery->where(function($query) use ($request) {
                $query->where('customer_id', $request->mitra);
            });
        }

        // Cek apakah teknisi dipilih
        if ($request->teknisi) {
            $laporanQuery->where(function($query) use ($request) {
                $query->where('user_id', $request->teknisi)
                    ->orWhereHas('teknisi', function ($q) use ($request) {
                        $q->where('teknisi_id', $request->teknisi);
                    });
            });
        }


        // Ambil data laporan yang sudah difilter
        $laporan = $laporanQuery
            ->orderBy('tanggal_kegiatan', 'desc')
            ->orderBy('jam_mulai', 'desc')
            ->paginate($perPage)
            ->withQueryString();

        // Mengambil data user
        foreach ($laporan as $lap) {
            $lap->user = UserApi::getUserById($lap->user_id);
            $lap->mitra = collect($customers)->firstWhere('id', $lap->customer_id);
            $lap->support = getTeknisi($lap);
            $lap->supportHelper = getHelper($lap);
        }

        // Tampilkan ke view
        return view('admin.admin_laporan_kerja_index', [
            'laporan' => $laporan,
            'customers' => $customers
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        // pagination size
        $perPage = 6;

        // ambil laporan (SUDAH pagination)
        $laporans = LaporanKerja::with(['teknisi', 'galeri', 'kendaraan'])
            ->where('status', 'pending')
            ->orderBy('tanggal_kegiatan', 'asc')
            ->paginate($perPage);

        // jumlah komentar belum dibaca per laporan (per user)
        $unreadChat = NotifikasiService::unreadPerLaporan()->pluck('jumlah', 'laporan_id');

        foreach ($laporans as $laporan) {
            $laporan->chatCount = (int) ($unreadChat[$laporan->id] ?? 0);
            $laporan->transport_hari_ini = LaporanKerja::where('customer_id', $laporan->customer_id)
                ->whereDate('tanggal_kegiatan', $laporan->tanggal_kegiatan)
                ->where('user_id', $laporan->user_id)
                ->where('status', 'selesai')
                ->where('id', '!=', $laporan->id) // penting
                ->whereHas('tagihan', function ($q) {
                    $q->where('nama_biaya', 'like', '%Transport%');
                })
                ->exists();
        }

        // ambil customer 1x saja
        $customers = collect(
            ApiResponse::get('/api/get-customer')->json()
        );

        // ambil master barang 1x saja (hanya jika ada laporan yang membawa barang)
        $adaBarang = $laporans->contains(function ($laporan) {
            return json_decode($laporan->barang, true) || json_decode($laporan->barang_kembali, true);
        });
        $barangGlobal = $adaBarang
            ? ApiResponse::get('/api/get-barang-global')->json()
            : [];

        // mapping data tambahan (AMAN untuk paginator)
        foreach ($laporans as $laporan) {

            // user dari API
            $laporan->user = UserApi::getUserById($laporan->user_id);

            // teknisi & helper
            $laporan->support = getTeknisi($laporan);
            $laporan->supportHelper = getHelper($laporan);

            // customer
            $customer = $customers->firstWhere('id', $laporan->customer_id);
            $laporan->customer_name = $customer['nama'] ?? null;

            // barang keluar & kembali
            $laporan->barangKeluarView = BarangHelper::processBarang(
                json_decode($laporan->barang, true),
                $barangGlobal
            );

            $laporan->barangKembaliView = BarangHelper::processBarang(
                json_decode($laporan->barang_kembali, true),
                $barangGlobal
            );
        }

        return view('admin.admin_laporan_kerja_update', [
            'laporans' => $laporans
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        // Ambil laporan berdasarkan ID
        $laporan = LaporanKerja::findOrFail($id);
        $laporan->user = UserApi::getUserById($laporan->user_id);

        $penjualan = ApiResponse::get('/api/get-penjualan/' . $id)->json();
        $pembelian = ApiResponse::get('/api/get-pembelian/' . $id)->json();

        $barangKeluarView = BarangHelper::getBarangKeluarView($penjualan);
        $barangKembaliView = BarangHelper::getBarangKembaliView($pembelian);

        // Ambil galeri foto
        $galeri = $laporan->galeri; // Ambil galeri terkait
        $tagihan = $laporan->tagihan; // Ambil tagihan

        // Return sebagai JSON
        return response()->json([
            'laporan' => $laporan,
            'barangKeluarView' => $barangKeluarView,
            'barangKembaliView' => $barangKembaliView,
            'galeri' => $galeri,
            'tagihan' => $tagihan
        ]);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $id)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $this->validateRequest($request);
        $response = ApiResponse::get('/api/get-barang');
        $barangs = $response->json();
        $laporan = LaporanKerja::with('penagihan', 'teknisi', 'komentar', 'kendaraan')->findOrFail($id);
        $data = $request->all();
        $barangKeluar = json_decode($laporan->barang, true);
        $barangKembali = json_decode($laporan->barang_kembali, true);
        $userName = UserApi::getUserById($laporan->user_id);
        $chatIdTeknisi = $userName['id_telegram'];

        $jamMulaiKerja = strtotime($laporan->jam_mulai);
        $jamSelesaiKerja = strtotime($laporan->jam_selesai);
        $jamMulai = strtotime("06:00:00");
        // $jamSelesai = strtotime("17:00:00");
        if ($request->shift) {
            $jamSelesai = strtotime($request->shift) + 32400; // 9 jam kerja
        } else {
            $jamSelesai = strtotime("17:00:00");
        }
        if ($jamSelesaiKerja <= $jamMulaiKerja) {
            $jamSelesaiKerja += 86400; //Tambah 1 hari
        }

        $biayaJarakTempuh = 0;
        $biayaTransport = 0;

        if ($laporan->customer_id) {
            $biaya = Biaya::where('customer_id', $laporan->customer_id)->first();
            if ($biaya === null) {
                return redirect()->back()->with('error', 'Harap masukkan Biaya Customer yang bersangkutan');
            }
            // rumus biaya jarak tempuh
            if ($biaya->jarak_tempuh != null) {
                if ($laporan->kendaraan === null) {
                    return redirect()->back()->with('error', 'Laporan belum memilih kendaraan, biaya jarak tempuh tidak dapat dihitung');
                }
                $konsumsiBBM = $laporan->kendaraan->konsumsi_bbm;
                $hargaBBM = $laporan->kendaraan->harga_bbm;
                $jarakTempuh = $biaya->jarak_tempuh * 1.05; // toleransi 5%
                // jika pakai mobil
                // if ($request->mobil) {
                //     $durasiTempuh = $jarakTempuh * 1.76; // hitung waktu tempuh
                //     $bbm = 667 * ($jarakTempuh * 2);
                //     $commentMobil = ' dan mobil';
                // }else {
                //     $durasiTempuh = $jarakTempuh * 1.56; // hitung waktu tempuh
                //     $bbm = 232 * ($jarakTempuh * 2); // hitung konsumsi BBM
                // }
                $durasiTempuh = $jarakTempuh * 1.56; // hitung waktu tempuh
                $bbm = ($hargaBBM / $konsumsiBBM) * ($jarakTempuh * 2); // hitung konsumsi BBM
                $biayaDurasi = 274 * ($durasiTempuh * 2); // biaya jarak tempuh teknisi
                $biayaJarakTempuh = $bbm + $biayaDurasi;
            }

            // rumus jika kendaraan lebih dari 1
            if ($request->kendaraan > 1) {
                $biayaJarakTempuh *= $request->kendaraan;
            }

            // $biayaTransport = $biaya->transport;
        }

        $biayaStaff = GajiDetailDefault::where('teknisi_id', $laporan->user_id)->where('aktif', 1)->get();
        $biayaRole = GajiDetailDefault::where('role', $userName['role'])->where('aktif', 1)->get();
        $itemBiaya = $biayaStaff->isNotEmpty() ? $biayaStaff : $biayaRole;
        // Jika ada biaya di staff atau role
        if ($itemBiaya->isNotEmpty()) {
            $biayaDetails = $this->rumusGaji($itemBiaya);
            $biayaKerja = $biayaDetails['biayaKerja'];
            $biayaLembur = $biayaDetails['biayaLembur'];
        }else {
            return redirect()->back()->with('error', 'terjadi kesalahan update, harap hubungi SPV perihal input gaji');
        }

        $comment = '';
        // jika tag teknisi lain
        if ($laporan->teknisi()->count() > 0) {
            $jumlahTeknisi = $laporan->teknisi()->count() + 1;
            $comment .= ' '.$jumlahTeknisi.'x';
            // $biayaTransport *= $jumlahTeknisi;
            foreach ($laporan->teknisi as $teknisi) {
                $userTag = UserApi::getUserById($teknisi->teknisi_id);
                $biayaStaff = GajiDetailDefault::where('teknisi_id', $userTag['id'])->where('aktif', 1)->get();
                $biayaRole = GajiDetailDefault::where('role', $userTag['role'])->where('aktif', 1)->get();
                $itemBiaya = $biayaStaff->isNotEmpty() ? $biayaStaff : $biayaRole;

                if ($itemBiaya->isNotEmpty()) {
                    $biayaDetails = $this->rumusGaji($itemBiaya);
                    $biayaKerja += $biayaDetails['biayaKerja'];
                    $biayaLembur += $biayaDetails['biayaLembur'];
                    $biayaTransport = $biayaDetails['biayaTransport'];
                    $biayaTransport *= $jumlahTeknisi;
                }else {
                    return redirect()->back()->with('error', 'terjadi kesalahan update, harap hubungi SPV perihal input gaji');
                }
            }
        }

        // jika ada diskon
        if ($request->diskon > 0) {
            $laporan->update(['diskon' => $request->diskon]);
            $diskon = (100-$request->diskon) / 100;
            $biayaKerja *= $diskon;
            $biayaLembur *= $diskon;
            $biayaTransport *= $diskon;
            $comment .= ' ('.$request->diskon. '% Off)';
        }
        $commentTagihan = $comment ?? '';
        $commentTransport = $commentMobil ?? '';

        $biayaTransport += $biayaJarakTempuh; // biaya transport + biaya kendaraan

        // Format pesan WhatsApp
        $pesanWhatsApp = "Laporan *" . $userName['name'] . "* :\n" .
                        "Tanggal: " . $laporan->tanggal_kegiatan . "\n" .
                        "Jam Kerja : " . $laporan->jam_mulai . " - " . $laporan->jam_selesai . "\n".
                        "Jenis Kegiatan: " . $laporan->jenis_kegiatan . "\n" .
                        "Keterangan Kegiatan: " . $laporan->keterangan_kegiatan . "\n" .
                        "Barang Keluar: ";
        // Jika status diubah menjadi selesai, kirim data barang ke web lama
        if ($request->status === 'selesai') {
            // rumus hitung jam kerja
            if ($request->libur_nasional) { // Jika Libur nasional jam kerja x2
                if ($jamSelesaiKerja <= $jamSelesai && $jamSelesaiKerja >= $jamMulai) { // Tidak ada lembur
                    $totalBiayaKerja = ceil(($jamSelesaiKerja - $jamMulaiKerja)/3600) * $biayaKerja * 2;
                    $this->createTagihan($laporan->id, 'Biaya Kerja' . $commentTagihan, $totalBiayaKerja);
                } else { // Ada Lembur
                    $totalBiayaKerja = ceil(($jamSelesai - $jamMulaiKerja)/3600) * $biayaKerja * 2;
                    $totalBiayaLembur = ceil(($jamSelesaiKerja - $jamSelesai)/3600) * $biayaLembur;
                    $this->createTagihan($laporan->id, 'Biaya Kerja' . $commentTagihan, $totalBiayaKerja);
                    $this->createTagihan($laporan->id, 'Biaya Lembur' . $commentTagihan, $totalBiayaLembur);
                    
                }
            } elseif ($jamMulaiKerja >= $jamMulai && $jamMulaiKerja <= $jamSelesai) { // Jika hari kerja biasa
                if ($jamSelesaiKerja <= $jamSelesai && $jamSelesaiKerja >= $jamMulai) { // Tidak ada lembur
                    $totalBiayaKerja = ceil(($jamSelesaiKerja - $jamMulaiKerja)/3600) * $biayaKerja;
                    $this->createTagihan($laporan->id, 'Biaya Kerja' . $commentTagihan, $totalBiayaKerja);
                } else { // Ada Lembur
                    $totalBiayaKerja = ceil(($jamSelesai - $jamMulaiKerja)/3600) * $biayaKerja;
                    $totalBiayaLembur = ceil(($jamSelesaiKerja - $jamSelesai)/3600) * $biayaLembur;
                    $this->createTagihan($laporan->id, 'Biaya Kerja' . $commentTagihan, $totalBiayaKerja);
                    $this->createTagihan($laporan->id, 'Biaya Lembur' . $commentTagihan, $totalBiayaLembur);
                    
                }
            } else {
                // Semua jam lembur
                $totalBiayaLembur = ceil(($jamSelesaiKerja - $jamMulaiKerja)/3600) * $biayaLembur;
                $this->createTagihan($laporan->id, 'Biaya Lembur' . $commentTagihan, $totalBiayaLembur);
            }

            // biaya transport mitra
            if ($laporan->customer_id) {

                // cek apakah sudah ada transport hari ini untuk customer yang sama
                $sudahAdaTransport = LaporanKerja::where('customer_id', $laporan->customer_id)
                    ->whereDate('tanggal_kegiatan', $laporan->tanggal_kegiatan)
                    ->where('user_id', $laporan->user_id)
                    ->where('status', 'selesai')
                    ->whereHas('tagihan', function ($q) {
                        $q->where('nama_biaya', 'like', '%Transport%');
                    })
                    ->exists();

                // LOGIKA HYBRID
                if (!$sudahAdaTransport) {
                    // laporan pertama hari itu → otomatis kena
                    $this->createTagihan($laporan->id, 'Biaya Transport', $biayaTransport);
                } 
                elseif ($request->boolean('transport_mitra')) {
                    // sudah pernah ada → admin harus centang manual
                    $this->createTagihan($laporan->id, 'Biaya Transport', $biayaTransport);
                }
            }


            if ($request->transport) {
                $this->createTagihan($laporan->id, 'Biaya Transport' . $commentTagihan, $biayaTransport);
            }

            $message = '';
            if ($barangKeluar) {
                $responseKeluar = ApiResponse::post('/api/penjualan', [
                    'user_id' => $laporan->user_id,
                    'barang' => $barangKeluar,
                    'kegiatan' => $laporan->jenis_kegiatan,
                    'tanggal_penjualan' => $laporan->tanggal_kegiatan,
                    'customer_id' => $laporan->customer_id,
                    'laporan_id' => $laporan->id,
                ]);
                if ($responseKeluar->failed()) {
                    $laporan->tagihan()->delete();
                    return redirect()->back()->with('error', 'Gagal mencatat barang keluar (cek stok barang).');
                }
                // pesan WA 
                foreach ($barangKeluar as $barang) {
                    // Cari data barang berdasarkan ID di array $barangs
                    $barangDetail = collect($barangs)->firstWhere('id', $barang['id']);
                    // Jika barang ditemukan, tambahkan ke array hasil dengan nama
                    if ($barangDetail) {
                        $pesanWhatsApp .= "\n- " . $barangDetail['nama_barang'] . " (" . $barang['jumlah'] . "x)";
                    }
                }
                $message .= 'barang keluar ';
            }
            if ($barangKembali) {
                $responseKembali = ApiResponse::post('/api/pembelian', [
                    'user_id' => $laporan->user_id,
                    'barang' => $barangKembali,
                    'kegiatan' => $laporan->jenis_kegiatan,
                    'tanggal_pembelian' => $laporan->tanggal_kegiatan,
                    'laporan_id' => $laporan->id
                ]);
                // pesan WA 
                $pesanWhatsApp .= "\nBarang Kembali: ";
                foreach ($barangKembali as $barang) {
                    // Cari data barang berdasarkan ID di array $barangs
                    $barangDetail = collect($barangs)->firstWhere('id', $barang['id']);
                    // Jika barang ditemukan, tambahkan ke array hasil dengan nama
                    if ($barangDetail) {
                        $pesanWhatsApp .= "\n- " . $barangDetail['nama_barang'] . " (" . $barang['jumlah'] . "x)";
                    }
                }
                $message .= 'dan barang kembali ';
            }

            if ($laporan->customer_id) {
                $penjualan = ApiResponse::get('/api/get-penjualan/' . $id)->json();
                $biayaBarang = 0;
                if (isset($penjualan['penjualan_barang'])) {
                    foreach ($penjualan['penjualan_barang'] as $barang) {
                        $barangDetail = $barang['barang']; // Detail barang dari API get-penjualan
                        if ($barangDetail) {
                            $biayaBarang += $barang['harga_jual'] * $barang['jumlah'];
                        }
                    }
                    $this->createTagihan($laporan->id, 'Biaya Barang', $biayaBarang);
                }
            }
            
            $linkWhatsApp = "https://wa.me/6285755556574?text=" . urlencode($pesanWhatsApp);
            if ($barangKeluar || $barangKembali) {
                $laporan->update($data);
                if ($barangKembali) {
                    if ($responseKembali->failed()) {
                        $laporan->komentar()->delete();
                        return redirect()->back()->with('error', 'Laporan berhasil di post. (ada error di barang kembali)')
                            ->with('whatsappLink', $linkWhatsApp);
                    }
                }
                $laporan->komentar()->delete();
                return redirect()->back()->with('success', 'Laporan ' .$message. 'berhasil di post.')
                    ->with('whatsappLink', $linkWhatsApp);
            }            
            $laporan->komentar()->delete();
            $laporan->update($data);
            return redirect()->back()->with('success', 'Laporan berhasil di post.')
                ->with('whatsappLink', $linkWhatsApp);
        }
        
        // reject laporan kerja
        $message = '';
        if ($request->status === 'cancel') {
            // validasi penagihan
            if ($laporan->penagihan != null) {
                if ($laporan->penagihan->status === 'baru') {
                    return redirect()->back()->with('error', 'Laporan sudah masuk data penagihan. (harap hapus penagihan terlebih dahulu)');
                }
                return redirect()->back()->with('error', 'Laporan sudah ada penagihan dan telah dibayar (harap hubungi SPV).');
            }

            if ($barangKeluar) {
                $responseKeluar = ApiResponse::post('/api/penjualan-destroy', [
                    'laporan_id' => $laporan->id,
                ]);
                if ($responseKeluar->failed()) {
                    if (session('user_role') != 'superadmin') {
                        return redirect()->back()->with('error', 'Gagal reject data, terjadi error dibagian web gudang.');
                    }
                    $message .= 'harap cek data barang, ada error dibagian web gudang';
                }
            }
            if ($barangKembali) {
                $responseKembali = ApiResponse::post('/api/pembelian-destroy', [
                    'laporan_id' => $laporan->id,
                ]);
                if ($responseKembali->failed()) {
                    if (session('user_role') != 'superadmin') {
                        return redirect()->back()->with('error', 'Gagal reject data, terjadi error dibagian web gudang.');
                    }
                    $message .= 'harap cek data barang, ada error dibagian web gudang';
                }
            }
            $laporan->tagihan()->delete();
            $laporan->update(['status' => 'pending']);
        }else {
            $laporan->update($data);
            $messageTeknisi = "Laporan Anda telah di reject oleh Admin <b>" . session('user_name') . "</b>, harap dicek kembali";
            sendMessage($messageTeknisi, $chatIdTeknisi);
        }
        
        return redirect()->back()->with('error', 'Laporan dibatalkan.'. $message);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        //
    }

    private function createTagihan($laporanId, $namaBiaya, $totalBiaya)
    {
        Tagihan::create([
            'laporan_id' => $laporanId,
            'nama_biaya' => $namaBiaya,
            'total_biaya' => $totalBiaya
        ]);
    }

    private function validateRequest($request) {
        $request->validate([  
            'diskon' => 'nullable|numeric|min:0|max:100',  
            'kendaraan' => 'nullable|numeric|min:0|max:10', 
        ], [  
            'diskon.min' => 'Diskon tidak boleh kurang dari 0.',  
            'diskon.max' => 'Diskon tidak boleh lebih dari 100.',  
            'kendaraan.min' => 'Kendaraan tidak boleh kurang dari 0.',  
            'kendaraan.max' => 'Kendaraan tidak boleh lebih dari 10.',  
        ]); 
    }

    // Rumus Gaji Role atau Staff /Jam
    private function rumusGaji($gaji) {
        $gajiPlus = $gaji->where('jenis', 'tambah')->sum('jumlah');
        $gajiMinus = $gaji->where('jenis', 'potong')->sum('jumlah');
        $biayaTransport = $gaji->where('jenis', 'transport')->sum('jumlah');
        $totalGaji = $gajiPlus - $gajiMinus;
        $biayaKerja = ($totalGaji / 26 / 8);
        $biayaLembur = $biayaKerja * 2;

        return [
            'biayaKerja' => $biayaKerja,
            'biayaLembur' => $biayaLembur,
            'biayaTransport' => $biayaTransport,
        ];
    }
}
