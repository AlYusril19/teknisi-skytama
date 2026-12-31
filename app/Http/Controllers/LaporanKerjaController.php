<?php

namespace App\Http\Controllers;

use ApiResponse;
use App\Models\ChatLaporan;
use App\Models\Galeri;
use App\Models\LaporanKerja;
use App\Models\Teknisi;
use App\Models\UserApi;
use App\Models\Kendaraan;
use App\Services\JedaLaporan;
use App\Services\KendaraanLaporan;
use App\Services\NotifikasiService;
use App\Services\PengajuanWo;
use BarangHelper;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

class LaporanKerjaController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $userId = session('user_id');
        $search = $request->input('search');
        $customers = ApiResponse::get('/api/get-customer')->json();
        $perPage = 15;

        // Query utama untuk laporan kerja
        $laporanQuery = LaporanKerja::with('teknisi','kendaraan')
            ->where(function ($query) use ($userId) {
                $query->whereHas('teknisi', function ($query) use ($userId) {
                    $query->where('teknisi_id', $userId);
                })->orWhere('user_id', $userId);
            })
            ->when($search, function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('jenis_kegiatan', 'like', "%$search%")
                    ->orWhere('keterangan_kegiatan', 'like', "%$search%")
                    ->atauWorkOrder($search);
                });
            })
            ->orderByRaw("FIELD(status, 'reject', 'draft', 'pending', 'selesai', 'ditutup')")
            ->orderBy('tanggal_kegiatan', 'desc'); // Urutkan berdasarkan tanggal kegiatan

        // Cek apakah filter lembur dipilih
        if ($request->filter === 'lembur') {
            $laporanQuery->where(function ($query) {
                $query->where('jam_selesai', '>', '17:00:00')
                    ->orWhere('jam_selesai', '<', '05:00:00');
            });
        }

        // ringkasan per status (sebelum saring status) untuk kartu di atas daftar
        $jumlahStatus = (clone $laporanQuery)->reorder()->toBase()->selectRaw('status, COUNT(*) as jumlah')->groupBy('status')->pluck('jumlah', 'status');
        // saring status (tambahan; tanpa parameter = semua seperti dulu)
        if (in_array($request->status, ['reject', 'draft', 'pending', 'selesai', 'ditutup'], true)) {
            $laporanQuery->where('status', $request->status);
        }

        // Ambil data laporan
        $laporan = $laporanQuery->paginate($perPage);

        // rekan yang belum mengisi jam ("Beda jam"): badge di daftar + permintaan untuk user ini di atas daftar
        $konfirmasiJam = \App\Services\KehadiranLaporan::konfirmasiAktif();
        $mintaJam = $konfirmasiJam ? LaporanKerja::whereIn('status', ['draft', 'reject'])
            ->whereHas('teknisi', fn ($q) => $q->where('teknisi_id', $userId))
            ->whereHas('kehadiran', fn ($q) => $q->where('user_id', (string) $userId)->where('sumber', 'menunggu'))
            ->orderBy('tanggal_kegiatan')->get() : collect();
        if ($konfirmasiJam) {
            $laporan->load('kehadiran', 'jeda');
        }

        // jumlah komentar belum dibaca per laporan (per user), satu query untuk semua laporan
        $unreadChat = NotifikasiService::unreadPerLaporan()->pluck('jumlah', 'laporan_id');

        // Map data teknisi ke laporan
        foreach ($laporan as $lap) {
            $lap->support = getTeknisi($lap);
            $lap->supportHelper = getHelper($lap);
            $lap->mitra = collect($customers)->firstWhere('id', $lap->customer_id);
            $lap->chatCount = (int) ($unreadChat[$lap->id] ?? 0);
        }
        // C4: laporan yang berasal dari work order diberi badge "Dari WO-xxxx" (+ "Periksa jam")
        $woAsal = $this->woAsal($laporan->pluck('id')->all());

        return view('teknisi.laporan_kerja_index', [
            'laporan' => $laporan,
            'woAsal' => $woAsal,
            'mintaJam' => $mintaJam,
            'jumlahStatus' => $jumlahStatus,
        ]);
    }

    public function indexALl(Request $request) 
    {
        // Ambil user_id dari session
        $userId = session('user_id');
        $customers = ApiResponse::get('/api/get-customer')->json();

        // Inisialisasi query
        $laporanQuery = LaporanKerja::query()
            ->where('status', 'selesai');
        // Cek apakah filter lembur dipilih
        if ($request->filter === 'lembur') {
            $laporanQuery->where(function($query) {
                $query->where('jam_selesai', '>', '17:00:00')
                    ->orWhere('jam_selesai', '<', '03:00:00');
            });
        }

        // Cek apakah ada pencarian berdasarkan nama barang atau laporan
        if ($request->search) {
            $laporanQuery->where(function ($query) use ($request) {
                $query->Where('keterangan_kegiatan', 'like', '%' . $request->search . '%')->atauWorkOrder($request->search);
            });
        }

        // Cek apakah ada pencarian berdasarkan nama barang atau laporan
        if ($request->transaksi) {
            $laporanQuery->where(function ($query) use ($request) {
                $query->Where('penagihan_id', $request->transaksi);
            });
        }

        // Ambil data laporan yang sudah difilter.
        // Dipaginasi + eager load tag teknisi: dulu ->get() SEMUA laporan selesai dan 1 query + panggilan API per baris.
        $laporan = $laporanQuery->with('teknisi', 'workOrder.pelanggan')->orderBy('tanggal_kegiatan', 'desc')->paginate(25);

        // Mengambil data user teknisi dan tag teknisi
        foreach ($laporan as $lap) {
            $lap->user = UserApi::getUserById($lap->user_id);
            $lap->support = getTeknisi($lap);
            $lap->mitra = collect($customers)->firstWhere('id', $lap->customer_id);
        }

        // Tampilkan ke view
        return view('teknisi.laporan_kerja_index_all', [
            'laporan' => $laporan
        ]);
    }

    /**
     * Argumen kondisi untuk barangDariForm (Gudang v1.8). Saklar api.kondisi_barang mati → kondisi diabaikan,
     * hasil JSON persis seperti dulu.
     */
    private static function kondisiForm(Request $request, string $field, string $jenis): array
    {
        if (! config('api.kondisi_barang')) {
            return [null, []];
        }

        return [(array) $request->input($field, []), $jenis === 'keluar' ? \App\Services\KehadiranLaporan::KONDISI_KELUAR : \App\Services\KehadiranLaporan::KONDISI_KEMBALI];
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        $userId = session('user_id');
        $woLaporan = $this->workOrderUntukLaporan(request('wo'));
        if ($tolak = $this->wajibWo($woLaporan, request('wo'))) {
            return $tolak;
        }
        // Ambil data barang dari web lama via API
        $barangs = ApiResponse::get('/api/get-barang')->json();
        $barangsKembali = ApiResponse::get('/api/get-barang-kembali')->json();
        $barangsSecond = \App\Services\KehadiranLaporan::barangSecond(); // saklar mati = [] tanpa request
        $customers = ApiResponse::get('/api/get-customer')->json();
        $teknisi = ApiResponse::get('/api/get-teknisi/'.$userId)->json();
        $helper = ApiResponse::get('/api/get-helper/'.$userId)->json();
        $kendaraans = Kendaraan::where('aktif', true)->orderBy('nama')->get();

        // barang yang sudah dicatat selama WO dikerjakan (saklar mati / tanpa WO = kosong)
        ['keluar' => $barangKeluarView, 'kembali' => $barangKembaliView] = $woLaporan
            ? \App\Services\BarangWorkOrder::untukForm($woLaporan) : ['keluar' => [], 'kembali' => []];

        // satu form untuk buat & edit: tanpa $laporan = mode buat baru
        return view('teknisi.laporan_kerja_form', compact([
            'barangs',
            'customers',
            'barangsKembali',
            'barangsSecond',
            'teknisi',
            'helper',
            'kendaraans',
            'barangKeluarView',
            'barangKembaliView',
            'woLaporan'
        ]));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $woLaporan = $this->workOrderUntukLaporan($request->input('work_order_id'));
        if ($tolak = $this->wajibWo($woLaporan, $request->input('work_order_id'))) {
            return $tolak->withInput(['deskripsi' => $request->input('keterangan_kegiatan'), 'alamat' => $request->input('alamat_kegiatan')]);
        }
        $response = ApiResponse::get('/api/get-barang');
        $barangs = $response->json();
        $this->alamatDariWo($request, $woLaporan);
        PengajuanWo::selaraskan($request, $woLaporan);
        // Validasi input web baru
        $this->validateRequest($request);

        $menungguJam = $this->tahanPost($request, null, (string) session('user_id'));

        $userId = session('user_id');
        $userName = session('user_name');
        $idTelegram = session('id_telegram');

        // Format pesan WhatsApp
        $pesanWhatsApp = "Laporan *" . $userName . "* :\n" .
                        "Tanggal: " . $request->tanggal_kegiatan . "\n" .
                        "Jam Kerja : " . $request->jam_mulai . " - " . $request->jam_selesai . $this->keteranganLewatHari($request) . "\n".
                        "Jenis Kegiatan: " . $request->jenis_kegiatan . "\n" .
                        "Keterangan Kegiatan: " . $request->keterangan_kegiatan . "\n" .
                        "Barang: ";

        $message = '';

        // Format data barang keluar untuk dikirim ke web lama
        if ($request->barang_ids != null) {
            // barang_oleh[] (opsional) = siapa yang mengeluarkan barang; kosong = pembuat laporan
            $barangKeluar = \App\Services\KehadiranLaporan::barangDariForm($request->barang_ids, $request->jumlah, $request->barang_oleh, $userId, ...self::kondisiForm($request, 'barang_kondisi', 'keluar'));
            foreach ($barangKeluar as $barang) {
                // Cari data barang berdasarkan ID di array $barangs
                $barangDetail = collect($barangs)->firstWhere('id', $barang['id']);
                // Jika barang ditemukan, tambahkan ke array hasil dengan nama
                if ($barangDetail) {
                    $pesanWhatsApp .= "\n- " . $barangDetail['nama_barang'] . " (x" . $barang['jumlah'] . ")" . (! empty($barang['kondisi']) ? ' [' . $barang['kondisi'] . ']' : '');
                }
            }
            $message .= 'dan barang keluar ';
        } else {
            $barangKeluar = null;
            $pesanWhatsApp .= ' - ';
        }

        // Format data barang kembali untuk dikirim ke web lama
        // Kegiatan mitra tidak punya barang kembali (bagian form disembunyikan): baris yang tertinggal dari pilihan
        // kegiatan sebelumnya diabaikan supaya tidak tersimpan & terkirim ke Gudang saat Accept.
        if ($request->barang_kembali_ids != null && $request->jenis_kegiatan !== 'mitra') {
            $barangKembali = \App\Services\KehadiranLaporan::barangDariForm($request->barang_kembali_ids, $request->jumlah_kembali, $request->barang_kembali_oleh, $userId, ...self::kondisiForm($request, 'barang_kembali_kondisi', 'kembali'));
            foreach ($barangKembali as $barang) {
                // Cari data barang berdasarkan ID di array $barangs
                $barangDetail = collect($barangs)->firstWhere('id', $barang['id']);
                // Jika barang ditemukan, tambahkan ke array hasil dengan nama
                if ($barangDetail) {
                    $pesanWhatsApp .= "\n+ " . $barangDetail['nama_barang'] . " (x" . $barang['jumlah'] . ") [Kembali" . (! empty($barang['kondisi']) ? ' ' . $barang['kondisi'] : '') . "]";
                }
            }
            $message .= 'dan barang kembali ';
        } else {
            $barangKembali = null;
            $pesanWhatsApp .= ' - ';
        }

        [$customerId, $mitraLuarId] = $this->pelangganMitra($request);
        $laporan = [ 'user_id' => $userId,
                    'jenis_kegiatan' => $request->jenis_kegiatan,
                    'keterangan_kegiatan' => $request->keterangan_kegiatan,
                    'alamat_kegiatan' => $request->alamat_kegiatan,
                    'tanggal_kegiatan' => $request->tanggal_kegiatan,
                    'jam_mulai' => $request->jam_mulai,
                    'jam_selesai' => $request->jam_selesai, 
                    'tanggal_selesai' => $this->tanggalSelesai($request),
                    'customer_id' => $customerId,
                    'jenis_pekerjaan_mitra' => $this->jenisPekerjaanMitra($request),
                    'barang' => json_encode($barangKeluar), // Simpan data barang sebagai JSON
                    'barang_kembali' => json_encode($barangKembali), // Simpan data barang sebagai JSON
                    'status' => $request->status,
                    'kendaraan_id' => $request->kendaraan_id,
                ];

        // Simpan laporan kerja di database web baru
        if (LaporanKerja::adaKolomMitraLuar()) {
            $laporan['mitra_luar_id'] = $mitraLuarId;
        }
        if (! LaporanKerja::adaKolomJenisMitra()) {
            unset($laporan['jenis_pekerjaan_mitra']); // sebelum migrate: abaikan, alur lama tetap jalan
        }
        $laporan = LaporanKerja::create($laporan);
        $diklaim = false;
        if ($woLaporan && PengajuanWo::aktif()) { // satu WO satu laporan, juga saat tombol simpan tertekan dua kali
            if (! PengajuanWo::klaimWo($woLaporan, $laporan->id)) {
                $laporan->delete();

                return redirect()->route('laporan.index')->with('error', 'Work order ' . $woLaporan->nomor . ' sudah punya laporan.');
            }
            $diklaim = true;
            \App\Services\AlurWorkOrder::catat($woLaporan, 'laporan', $woLaporan->status, $woLaporan->status, 'Laporan kerja #' . $laporan->id . ' dibuat.');
        }
        if ($request->hasFile('fotos')) {
            foreach ($request->file('fotos') as $foto) {
                $path = $foto->store('dokumentasi_foto', 'public');
                Galeri::create([
                    'laporan_id' => $laporan->id,
                    'file_path' => $path,
                ]);
            }
            $message .= 'beserta foto ';
        }

        // Tag teknisi di database teknisi
        $teknisi_ids = $request->input('teknisi_ids');
        if ($request->teknisi_ids != null) {
            foreach ($teknisi_ids as $teknisi_id) {
                Teknisi::create([
                    'teknisi_id' => $teknisi_id,
                    'laporan_id' => $laporan->id,
                ]);
            }
            $message .= 'dan tag teknisi ';
        }

        // Tag helper di database teknisi
        $helper_ids = $request->input('helper_ids');
        if ($request->helper_ids != null) {
            foreach ($helper_ids as $helper_id) {
                Teknisi::create([
                    'teknisi_id' => $helper_id,
                    'laporan_id' => $laporan->id,
                    'helper' => true,
                ]);
            }
            $message .= 'dan tag helper ';
        }

        // kendaraan per orang (tidak boleh menggagalkan simpan laporan)
        $peringatanKendaraan = [];
        try {
            $peringatanKendaraan = KendaraanLaporan::simpanDariForm($laporan, $request, (string) session('user_id'));
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Simpan kendaraan laporan ' . $laporan->id . ' gagal: ' . $e->getMessage());
            $peringatanKendaraan[] = 'Data kendaraan gagal disimpan, silakan edit laporan atau hubungi admin.';
        }
        $peringatanKendaraan = $peringatanKendaraan ? ' ' . implode(' ', array_unique($peringatanKendaraan)) : '';
        $peringatanKendaraan .= $this->simpanJamOrang($laporan, $request) . $menungguJam;

        // laporan dibuat dari work order selesai: simpan tautannya di work order (tabel laporan tidak diubah)
        if ($request->filled('work_order_id') && ! $diklaim) {
            try {
                $wo = $this->workOrderUntukLaporan($request->input('work_order_id'));
                if ($wo) {
                    $wo->update(['laporan_kerja_id' => $laporan->id]);
                    \App\Services\AlurWorkOrder::catat($wo, 'laporan', $wo->status, $wo->status, 'Laporan kerja #' . $laporan->id . ' dibuat.');
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Tautan WO ke laporan ' . $laporan->id . ' gagal: ' . $e->getMessage());
            }
        }

        if ($woTaut = $laporan->workOrder()->first()) {
            \App\Services\LaporanDariWorkOrder::salinFoto($woTaut);
        }

        \App\Services\KantorLaporan::catat($laporan); // kantor keberangkatan tiap orang dari absensinya
        \App\Services\IsianLaporan::tandaiBeres($request);

        // $messageTelegram = $userName . " Telah mengirim laporan, harap segera dicek";
        // sendMessageAdmin($messageTelegram);

        return redirect()->route('laporan.index')
                        ->with('success', 'Laporan ' .$message. 'berhasil disimpan.' . $peringatanKendaraan);
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        // Ambil laporan berdasarkan ID
        $laporan = LaporanKerja::with('teknisi')->findOrFail($id);
        // laporan sendiri / yang melibatkan teknisi ini; laporan SELESAI tim tetap terbuka (menu History)
        if (! $this->terlibat($laporan) && $laporan->status !== 'selesai') {
            return response()->json(['message' => 'Anda hanya dapat melihat laporan sendiri atau laporan yang melibatkan Anda.'], 403);
        }
        $laporan->user = UserApi::getUserById($laporan->user_id);
        $customers = ApiResponse::get('/api/get-customer')->json();
        $mitra = collect($customers)->firstWhere('id', $laporan->customer_id);
        $laporan->mitra = $mitra['nama'] ?? null;
        if (! $laporan->mitra && $laporan->isMitraLuar()) { // mitra tidak terdaftar: nama dari tabel mitra_luar
            $laporan->mitra = $laporan->mitraLuar->nama ?? null;
        }

        $barangKeluarView = BarangHelper::processBarang(
            json_decode($laporan->barang, true)
        );

        $barangKembaliView = BarangHelper::processBarang(
            json_decode($laporan->barang_kembali, true)
        );

        // penanda siapa yang mencatat barangnya
        $barangKeluarView = \App\Services\KehadiranLaporan::namaiBarang($barangKeluarView, $laporan->barang, $laporan->user_id);
        $barangKembaliView = \App\Services\KehadiranLaporan::namaiBarang($barangKembaliView, $laporan->barang_kembali, $laporan->user_id);

        // teknisi support (tag)
        $teknisi = getTeknisi($laporan);

        // Ambil galeri foto
        $galeri = $laporan->galeri; // Ambil galeri terkait

        $ringkasJeda = ['daftar' => JedaLaporan::daftar($laporan), 'bersih' => JedaLaporan::teksBersih($laporan)];

        // Return sebagai JSON
        return response()->json([
            'jeda' => $ringkasJeda,
            'rekapJam' => \App\Services\KehadiranLaporan::rekapJam($laporan, true),
            'laporan' => $laporan,
            'barangKeluarView' => $barangKeluarView,
            'barangKembaliView' => $barangKembaliView,
            'galeri' => $galeri,
            'teknisi' => $teknisi //teknisi support
        ]);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $id)
    {
        $userId = session('user_id');
        $laporan = LaporanKerja::with('teknisi','kendaraan','galeri')->findOrFail($id);
        if (! $this->terlibat($laporan)) {
            return redirect()->route('laporan.index')->with('error', 'Anda hanya dapat mengubah laporan sendiri atau laporan yang melibatkan Anda.');
        }
        // laporan utama milik PIC; rekan yang di-tag hanya mengubah jam, tunda, dan barangnya sendiri
        if ((string) $laporan->user_id !== (string) $userId) {
            return redirect()->route('laporan-jam-saya.edit', $laporan->id);
        }

        // validasi status laporan (dicek sebelum memanggil API agar penolakan cepat)
        if ($laporan->status === 'selesai' || $laporan->status === 'pending') {
            return redirect()->back()->with('error', 'Laporan sudah di post tidak dapat diedit.');
        }
        if ($laporan->status === PengajuanWo::LAPORAN_DITUTUP) {
            return redirect()->route('laporan.index')->with('error', 'Laporan ini ditutup karena work order-nya ditolak admin.');
        }
        // kendaraan per orang yang sudah tersimpan (kosong untuk laporan lama / sebelum migrate)
        $kendaraanOrang = [];
        if (KendaraanLaporan::tersedia()) {
            $kendaraanOrang = \App\Models\LaporanKendaraan::where('laporan_id', $laporan->id)->pluck('kendaraan_id', 'user_id')->all();
        }
        $kendaraans = Kendaraan::where('aktif', true)
            ->orWhereIn('id', array_filter(array_merge([$laporan->kendaraan_id], array_values($kendaraanOrang))))
            ->orderBy('nama')->get();

        // Decode JSON barang ke dalam array
        $barangKeluar = json_decode($laporan->barang, true);
        $barangKembali = json_decode($laporan->barang_kembali, true);
        // Ambil data barang dari web lama via API
        $barangs = ApiResponse::get('/api/get-barang')->json();
        $barangsKembali = ApiResponse::get('/api/get-barang-kembali')->json();
        $barangsSecond = \App\Services\KehadiranLaporan::barangSecond(); // saklar mati = [] tanpa request
        $customers = ApiResponse::get('/api/get-customer')->json();
        $teknisi = ApiResponse::get('/api/get-teknisi/'.$userId)->json();
        $helper = ApiResponse::get('/api/get-helper/'.$userId)->json();

        // Inisialisasi array untuk menyimpan data barang yang sudah ditambahkan nama
        $barangKeluarView = [];
        $barangKembaliView = [];
        
        // ambil data barang keluar dan kembali (di database teknisi)
        $barangKeluarView = BarangHelper::processBarang($barangKeluar);
        $barangKembaliView = BarangHelper::processBarang($barangKembali);

        // Data teknisi yang sudah ditambahkan ke laporan
        $existingTeknisi = getTeknisi($laporan);
        $existingHelper = getHelper($laporan);
        $woAsal = $this->woAsal([$laporan->id])[$laporan->id] ?? null; // C4: kartu pelanggan (hanya baca)

        return view('teknisi.laporan_kerja_form', compact([
            'woAsal',
            'barangs', 
            'barangsKembali', 
            'barangsSecond',
            'laporan', 
            'barangKeluarView', 
            'barangKembaliView', 
            'customers',
            'teknisi',
            'existingTeknisi',
            'helper',
            'existingHelper',
            'kendaraans',
            'kendaraanOrang',
        ]));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $laporan = LaporanKerja::with('teknisi')->findOrFail($id);
        if ((string) $laporan->user_id !== (string) session('user_id')) {
            return redirect()->route('laporan.index')->with('error', $this->terlibat($laporan)
                ? 'Laporan ini milik ' . \App\Services\KehadiranLaporan::nama($laporan->user_id) . '. Anda hanya bisa mengubah jam, waktu tunda, dan barang Anda sendiri lewat tombol "Jam & barang saya".'
                : 'Anda hanya dapat mengubah laporan sendiri.');
        }

        if ($laporan->status === PengajuanWo::LAPORAN_DITUTUP) {
            return redirect()->route('laporan.index')->with('error', 'Laporan ini ditutup karena work order-nya ditolak admin. Perubahan tidak disimpan.');
        }
        if (PengajuanWo::aktif() && in_array($laporan->status, ['pending', 'selesai'], true)) {
            return redirect()->route('laporan.index')->with('error', 'Laporan sudah di post tidak dapat diedit.');
        }
        $woAsal = $this->woAsal([$laporan->id])[$laporan->id] ?? null;
        $this->alamatDariWo($request, $woAsal);
        PengajuanWo::selaraskan($request, $woAsal);
        $this->validateRequest($request);

        $userId = session('user_id');

        $menungguJam = $this->tahanPost($request, $laporan, (string) $laporan->user_id);

        $message = '';
        // Format data barang keluar untuk dikirim ke web lama
        if ($request->barang_ids != null) {
            // pemilik barang dari tim yang bergabung ikut terbawa lewat barang_oleh[]
            $barangKeluar = \App\Services\KehadiranLaporan::barangDariForm($request->barang_ids, $request->jumlah, $request->barang_oleh, $laporan->user_id, ...self::kondisiForm($request, 'barang_kondisi', 'keluar'));
            $message .= 'dan barang keluar ';
        } else {
            $barangKeluar = null;
        }

        // Format data barang kembali untuk dikirim ke web lama
        // Kegiatan mitra tidak punya barang kembali (bagian form disembunyikan): baris yang tertinggal dari pilihan
        // kegiatan sebelumnya diabaikan supaya tidak tersimpan & terkirim ke Gudang saat Accept.
        if ($request->barang_kembali_ids != null && $request->jenis_kegiatan !== 'mitra') {
            $barangKembali = \App\Services\KehadiranLaporan::barangDariForm($request->barang_kembali_ids, $request->jumlah_kembali, $request->barang_kembali_oleh, $laporan->user_id, ...self::kondisiForm($request, 'barang_kembali_kondisi', 'kembali'));
            $message .= 'dan barang kembali ';
        } else {
            $barangKembali = null;
        }
        // rekan mengubah barangnya sementara form ini terbuka: pakai barang rekan yang terbaru, bukan salinan di form
        if ($request->filled('barang_rekan_versi') && $request->barang_rekan_versi !== \App\Services\KehadiranLaporan::versiBarangRekan($laporan)) {
            $pic = (string) $laporan->user_id;
            $segarkan = fn ($form, $json) => array_merge(array_values(array_filter($form ?? [], fn ($b) => empty($b['user_id']))),
                \App\Services\KehadiranLaporan::barangSelain($json, $pic, $pic)) ?: null;
            $barangKeluar = $segarkan($barangKeluar, $laporan->barang);
            $barangKembali = $request->jenis_kegiatan === 'mitra' ? null : $segarkan($barangKembali, $laporan->barang_kembali);
        }

        if ($request->hasFile('fotos')) {
            foreach ($request->file('fotos') as $foto) {
                $path = $foto->store('dokumentasi_foto', 'public');
                Galeri::create([
                    'laporan_id' => $laporan->id,
                    'file_path' => $path,
                ]);
            }
            $message .= 'beserta foto ';
        }
        [$customerId, $mitraLuarId] = $this->pelangganMitra($request);
        $data = ['jenis_kegiatan' => $request->jenis_kegiatan,
                    'keterangan_kegiatan' => $request->keterangan_kegiatan,
                    'alamat_kegiatan' => $request->alamat_kegiatan,
                    'tanggal_kegiatan' => $request->tanggal_kegiatan,
                    'jam_mulai' => $request->jam_mulai,
                    'jam_selesai' => $request->jam_selesai,
                    'tanggal_selesai' => $this->tanggalSelesai($request),
                    'barang' => json_encode($barangKeluar), // Simpan data barang sebagai JSON
                    'barang_kembali' => json_encode($barangKembali), // Simpan data barang sebagai JSON
                    'customer_id' => $customerId,
                    'jenis_pekerjaan_mitra' => $this->jenisPekerjaanMitra($request),
                    'status' => $request->status,
                    'kendaraan_id' => $request->kendaraan_id,
                ];
        if (LaporanKerja::adaKolomMitraLuar()) {
            $data['mitra_luar_id'] = $mitraLuarId;
        }

        $laporan->teknisi()->delete();

        // Tag teknisi di database teknisi
        $teknisi_ids = $request->input('teknisi_ids');
        if ($request->teknisi_ids != null) {
            foreach ($teknisi_ids as $teknisi_id) {
                Teknisi::create([
                    'teknisi_id' => $teknisi_id,
                    'laporan_id' => $laporan->id,
                ]);
            }
            $message .= 'dan tag teknisi ';
        }

        // Tag helper di database teknisi
        $helper_ids = $request->input('helper_ids');
        if ($request->helper_ids != null) {
            foreach ($helper_ids as $helper_id) {
                Teknisi::create([
                    'teknisi_id' => $helper_id,
                    'laporan_id' => $laporan->id,
                    'helper' => true,
                ]);
            }
            $message .= 'dan tag helper ';
        }

        // kendaraan per orang (tidak boleh menggagalkan simpan laporan)
        $peringatanKendaraan = [];
        try {
            $peringatanKendaraan = KendaraanLaporan::simpanDariForm($laporan, $request, (string) session('user_id'));
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Simpan kendaraan laporan ' . $laporan->id . ' gagal: ' . $e->getMessage());
            $peringatanKendaraan[] = 'Data kendaraan gagal disimpan, silakan edit laporan atau hubungi admin.';
        }
        $peringatanKendaraan = $peringatanKendaraan ? ' ' . implode(' ', array_unique($peringatanKendaraan)) : '';

        if (! LaporanKerja::adaKolomJenisMitra()) {
            unset($data['jenis_pekerjaan_mitra']); // sebelum migrate: abaikan, alur lama tetap jalan
        }
        $laporan->update($data);
        $peringatanKendaraan .= $this->simpanJamOrang($laporan, $request) . $menungguJam;
        \App\Services\KantorLaporan::catat($laporan); // kantor keberangkatan tiap orang dari absensinya
        \App\Services\IsianLaporan::tandaiBeres($request);
        if ($request->status === 'draft') {
            return redirect()->route('laporan.index')->with('success', 'Laporan ' .$message. 'disimpan di draft.' . $peringatanKendaraan);
        }
        return redirect()->route('laporan.index')->with('success', 'Laporan ' .$message. 'berhasil di post.' . $peringatanKendaraan);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        $userId = session('user_id');
        $laporan = LaporanKerja::with('teknisi')->findOrFail($id);

        // validasi kepemilikan
        if ($laporan->user_id != $userId) {
            return redirect()->back()->with('error', 'Anda tidak diizinkan.');
        }

        if ($laporan->status === 'selesai' || $laporan->status === 'pending') {
            return redirect()->back()->with('error', 'Laporan sudah di post tidak dapat dihapus.');
        }
        if ($laporan->status === PengajuanWo::LAPORAN_DITUTUP) {
            return redirect()->back()->with('error', 'Laporan yang ditutup admin tetap disimpan sebagai riwayat.');
        }

        // reimburse ikut terhapus bersama laporannya: jangan sampai pengajuan / klaim yang masih berlaku hilang
        if (KendaraanLaporan::tersedia() && \App\Models\Reimburse::where('laporan_id', $laporan->id)->where('status', '!=', 'ditolak')->exists()) {
            return redirect()->back()->with('error', 'Laporan ini punya reimburse, jadi tidak bisa dihapus. Hubungi admin bila laporannya memang keliru.');
        }

        // Hapus gambar-gambar terkait
        foreach ($laporan->galeri as $galeri) {
            Storage::disk('public')->delete($galeri->file_path);
        }

        // Hapus data galeri dan teknisi
        $laporan->teknisi()->delete();
        $laporan->galeri()->delete(); // Hapus semua data galeri terkait
        $laporan->delete();
        PengajuanWo::lepasLaporan((int) $id);

        return redirect()->route('laporan.index')->with('success', 'Laporan berhasil dihapus');
    }

    public function deleteImage($id)
    {
        $galeri = Galeri::find($id);

        if ($galeri) {
            // hanya pembuat laporan, dan hanya selama laporan masih bisa diedit
            $laporan = LaporanKerja::with('teknisi')->find($galeri->laporan_id);
            if (! $laporan || (string) $laporan->user_id !== (string) session('user_id')) {
                return response()->json(['success' => false, 'message' => 'Anda tidak berhak menghapus foto laporan ini.'], 403);
            }
            if (! in_array($laporan->status, ['draft', 'reject'], true)) {
                return response()->json(['success' => false, 'message' => 'Laporan sudah dikirim, foto tidak dapat dihapus.'], 422);
            }

            // Hapus file gambar dari storage
            Storage::disk('public')->delete($galeri->file_path);

            // Hapus data dari database
            $galeri->delete();

            return response()->json(['success' => true]);
        }

        return response()->json(['success' => false, 'message' => 'Gambar tidak ditemukan'], 404);
    }

    /**
     * Jam per orang dari form ("Beda jam"). Tidak boleh menggagalkan simpan laporan.
     * Mengembalikan teks peringatan (diawali spasi) atau ''.
     */
    private function simpanJamOrang(LaporanKerja $laporan, Request $request): string
    {
        $gagalJeda = $this->simpanJeda($laporan, $request);
        if (! $request->has('jam_orang')) {
            return $gagalJeda; // form lama (cache browser) tanpa bagian jam per orang: data kehadiran dibiarkan
        }
        $sudahDiminta = [];
        try {
            $sudahDiminta = \App\Services\KehadiranLaporan::menunggu($laporan->fresh());
            $peringatan = \App\Services\KehadiranLaporan::simpanDariForm($laporan->fresh(), $request, (string) session('user_id'));
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Simpan jam per orang laporan ' . $laporan->id . ' gagal: ' . $e->getMessage());
            $peringatan = ['Jam per orang gagal disimpan, semua dianggap ikut jam laporan. Silakan edit laporan atau hubungi admin.'];
        }

        $this->mintaJamRekan($laporan, $sudahDiminta);

        return $gagalJeda . ($peringatan ? ' ' . implode(' ', array_unique($peringatan)) : '');
    }

    /** Laporan dari work order: alamat mengikuti WO, kecuali teknisi menekan "Ubah" (alamat_ikut_wo tidak terkirim). */
    private function alamatDariWo(Request $request, ?\App\Models\WorkOrder $wo): void
    {
        if ($wo && $request->boolean('alamat_ikut_wo') && ($alamat = $wo->alamatLaporan())) {
            $request->merge(['alamat_kegiatan' => $alamat]);
        }
    }

    /** Jam kerja [mulai, selesai] menurut isian form. */
    private function jendelaForm(Request $request): array
    {
        $l = new LaporanKerja(['tanggal_kegiatan' => $request->tanggal_kegiatan, 'jam_mulai' => $request->jam_mulai,
            'jam_selesai' => $request->jam_selesai, 'tanggal_selesai' => $this->tanggalSelesai($request)]);

        return [$l->waktuMulai(), $l->waktuSelesai()];
    }

    /** Waktu tunda / break PIC dari form (sudah diperiksa di validateRequest). Tidak boleh menggagalkan simpan laporan. */
    private function simpanJeda(LaporanKerja $laporan, Request $request): string
    {
        if (! $request->has('jeda')) {
            return ''; // form lama (cache browser): data tunda dibiarkan
        }
        try {
            [$baris] = JedaLaporan::bacaForm($request->input('jeda'), ...$this->jendelaForm($request));
            JedaLaporan::simpan($laporan, null, $baris, (string) session('user_id'));
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Simpan waktu tunda laporan ' . $laporan->id . ' gagal: ' . $e->getMessage());

            return ' Waktu tunda gagal disimpan, silakan edit laporan atau hubungi admin.';
        }

        return '';
    }

    /**
     * Rekan yang dicentang "Beda jam" wajib mengisi jamnya dulu: Post ditahan sebagai draft sampai semuanya selesai.
     * Mengembalikan keterangan untuk pesan sukses (diawali spasi) atau ''.
     */
    private function tahanPost(Request $request, ?LaporanKerja $laporan, string $pelaporId): string
    {
        $menunggu = \App\Services\KehadiranLaporan::akanMenunggu($request, $laporan, $pelaporId);
        if (! $menunggu) {
            return '';
        }
        $nama = implode(', ', array_map([\App\Services\KehadiranLaporan::class, 'nama'], $menunggu));
        if ($request->status === 'pending') {
            $request->merge(['status' => 'draft']);

            return ' Laporan BELUM dikirim ke admin: menunggu ' . $nama . ' mengisi jam dan waktu tundanya. Post lagi setelah semuanya mengisi.';
        }

        return ' Menunggu ' . $nama . ' mengisi jam dan waktu tundanya.';
    }

    /** Kabari rekan yang baru dicentang "Beda jam" agar mengisi jamnya (tidak boleh menggagalkan). */
    private function mintaJamRekan(LaporanKerja $laporan, array $sudahDiminta): void
    {
        try {
            foreach (array_diff(\App\Services\KehadiranLaporan::menunggu($laporan->fresh()), $sudahDiminta) as $uid) {
                $u = UserApi::getUserById($uid);
                if (! empty($u['id_telegram'])) {
                    sendMessage('<b>' . e(session('user_name')) . '</b> meminta Anda mengisi jam kerja dan waktu tunda di laporan #' . $laporan->id
                        . ' (' . \Carbon\Carbon::parse($laporan->tanggal_kegiatan)->format('d/m/Y') . '). Laporan baru bisa dikirim setelah Anda mengisi: '
                        . route('laporan-jam-saya.edit', $laporan->id), $u['id_telegram']);
                }
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::info('Permintaan jam rekan laporan ' . $laporan->id . ' gagal dikirim: ' . $e->getMessage());
        }
    }

    /**
     * [customer_id, mitra_luar_id] dari form. Pilihan customer "luar" = mitra tidak terdaftar:
     * nama/HP yang diketik teknisi dicocokkan ke daftar mitra tidak terdaftar (dibuat bila belum ada).
     */
    private function pelangganMitra(Request $request): array
    {
        if ($request->jenis_kegiatan !== 'mitra') {
            return [null, null];
        }
        if ((string) $request->customer_id !== 'luar') {
            return [$request->customer_id, null];
        }
        $nama = trim((string) $request->input('mitra_luar_nama'));
        if ($nama === '' || ! LaporanKerja::adaKolomMitraLuar()) {
            return [null, null];
        }
        $mitra = \App\Models\MitraLuar::cariAtauBuat($nama, $request->input('mitra_luar_telepon'), $request->alamat_kegiatan, session('user_id'));

        return [null, $mitra->id];
    }

    /** Tanggal selesai yang disimpan; kosong = aturan lama (jam selesai <= jam mulai berarti besok). */
    /** Jenis pekerjaan mitra hanya disimpan untuk laporan mitra; selain itu null. */
    private function jenisPekerjaanMitra(Request $request): ?string
    {
        if ($request->jenis_kegiatan !== 'mitra') {
            return null;
        }
        $jenis = (string) $request->input('jenis_pekerjaan_mitra');

        return array_key_exists($jenis, LaporanKerja::JENIS_MITRA) ? $jenis : null;
    }

    private function tanggalSelesai(Request $request): string
    {
        return LaporanKerja::tentukanTanggalSelesai(
            $request->tanggal_kegiatan,
            $request->jam_mulai,
            $request->jam_selesai,
            $request->tanggal_selesai
        );
    }

    private function keteranganLewatHari(Request $request): string
    {
        if (! $request->tanggal_kegiatan || ! $request->jam_mulai || ! $request->jam_selesai) {
            return '';
        }
        $selesai = $this->tanggalSelesai($request);

        return $selesai !== \Carbon\Carbon::parse($request->tanggal_kegiatan)->toDateString() ? ' (selesai ' . $selesai . ')' : '';
    }

    /** Teknisi yang login adalah pembuat laporan atau rekan yang di-tag / bergabung (tabel teknisi). */
    private function terlibat(LaporanKerja $laporan): bool
    {
        $userId = (string) session('user_id');

        return $userId !== '' && ((string) $laporan->user_id === $userId
            || $laporan->teknisi->contains(fn ($t) => (string) $t->teknisi_id === $userId));
    }

    /** Saklar "laporan wajib dari WO": tanpa WO yang sah, laporan baru diarahkan ke pengajuan WO. null = boleh lanjut. */
    private function wajibWo(?\App\Models\WorkOrder $wo, $diminta): ?\Illuminate\Http\RedirectResponse
    {
        if ($wo || ! PengajuanWo::aktif()) {
            return null;
        }
        if ($diminta) {
            return redirect()->route('laporan.index')->with('error', 'Work order itu belum selesai, sudah punya laporan, atau bukan tugas Anda. Laporan tidak dibuat.');
        }

        return redirect()->route('tugas.ajukan')->with('error', 'Laporan sekarang dibuat dari work order. Ajukan WO di sini, langsung kerjakan, lalu isi laporannya. Tidak perlu menunggu persetujuan.');
    }

    /**
     * Work order milik teknisi yang login, sudah selesai, dan belum punya laporan.
     * null jika tidak memenuhi / tabel work order belum ada.
     */
    private function workOrderUntukLaporan($id): ?\App\Models\WorkOrder
    {
        if (! $id || ! ctype_digit((string) $id)) {
            return null;
        }
        try {
            $wo = \App\Models\WorkOrder::with('jenis', 'penugasan', 'pelanggan')->find((int) $id);
        } catch (\Throwable $e) {
            return null;
        }

        return $wo && $wo->status === 'selesai' && ! $wo->laporan_kerja_id && $wo->ditugaskanKe(session('user_id')) ? $wo : null;
    }

    /**
     * C4: work order asal tiap laporan (lewat work_order.laporan_kerja_id), dengan tanda perlu periksa jam.
     * Tabel WO belum ada / error = kosong, halaman tetap jalan.
     *
     * @return array<int, \App\Models\WorkOrder> laporan_id => WO
     */
    private function woAsal(array $laporanIds): array
    {
        if (! $laporanIds) {
            return [];
        }
        try {
            $wo = \App\Models\WorkOrder::with('pelanggan')->withCount(['log as jumlah_mulai' => fn ($q) => $q->where('aksi', 'mulai')])
                ->whereIn('laporan_kerja_id', $laporanIds)->get();
            // break yang sudah masuk ke waktu tunda laporan tidak perlu diperiksa lagi
            foreach ($wo->where('jumlah_mulai', '>', 1) as $w) {
                if (! \App\Services\LaporanDariWorkOrder::perluPeriksaJam($w)) {
                    $w->setAttribute('jumlah_mulai', 1)->syncOriginalAttribute('jumlah_mulai');
                }
            }
        } catch (\Throwable $e) {
            return [];
        }

        return $wo->keyBy('laporan_kerja_id')->all();
    }

    private function validateRequest($request){
        $request->validate([
            'tanggal_kegiatan' => 'required|date',
            'jam_mulai' => 'required',
            'jam_selesai' => 'required',
            'tanggal_selesai' => [
                'nullable', 'date', 'after_or_equal:tanggal_kegiatan',
                function ($attribute, $value, $fail) use ($request) {
                    if ($request->tanggal_kegiatan && \Carbon\Carbon::parse($request->tanggal_kegiatan)->diffInDays(\Carbon\Carbon::parse($value)) > LaporanKerja::MAKS_HARI) {
                        $fail('Tanggal selesai maksimal ' . LaporanKerja::MAKS_HARI . ' hari setelah tanggal kegiatan.');
                    }
                },
            ],
            'jenis_kegiatan' => 'required|string',
            'keterangan_kegiatan' => 'required|string',
            'alamat_kegiatan' => 'required|string',
            'status' => 'required|in:draft,pending',
            'customer_id' => 'nullable',
            // mitra tidak terdaftar (customer "luar"): nama wajib saat laporan dikirim
            'mitra_luar_nama' => [
                'nullable', 'string', 'max:100',
                \Illuminate\Validation\Rule::requiredIf(fn () => $request->jenis_kegiatan === 'mitra' && (string) $request->customer_id === 'luar' && $request->status === 'pending'),
            ],
            'mitra_luar_telepon' => 'nullable|string|max:30',
            // jenis pekerjaan laporan mitra: wajib saat dikirim (pending), draft boleh kosong
            'jenis_pekerjaan_mitra' => [
                'nullable',
                \Illuminate\Validation\Rule::in(array_keys(LaporanKerja::JENIS_MITRA)),
                \Illuminate\Validation\Rule::requiredIf(fn () => $request->jenis_kegiatan === 'mitra' && $request->status === 'pending'),
            ],
            'fotos' => 'nullable', // Bisa kosong
            'fotos.*' => 'image|mimes:jpeg,png,jpg,gif,svg|max:5120', // Validasi untuk setiap file dalam array 'fotos'
        ] + KendaraanLaporan::aturanValidasi($request), [
            'tanggal_selesai.after_or_equal' => 'Tanggal selesai tidak boleh sebelum tanggal kegiatan.',
            'jenis_pekerjaan_mitra.required' => 'Pilih jenis pekerjaan (perbaikan / pemasangan / migrasi / pemutusan) untuk laporan mitra.',
            'jenis_pekerjaan_mitra.in' => 'Jenis pekerjaan mitra tidak dikenal.',
            'mitra_luar_nama.required' => 'Tulis nama mitra tidak terdaftar.',
        ] + KendaraanLaporan::pesanValidasi());

        // waktu tunda / break: harus lengkap dan di dalam jam kerja
        if ($request->has('jeda') && JedaLaporan::tersedia()) {
            [, $salah] = JedaLaporan::bacaForm($request->input('jeda'), ...$this->jendelaForm($request));
            if ($salah) {
                throw \Illuminate\Validation\ValidationException::withMessages(['jeda' => $salah]);
            }
        }
    }
}
