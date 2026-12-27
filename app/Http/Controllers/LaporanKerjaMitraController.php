<?php

namespace App\Http\Controllers;

use ApiResponse;
use App\Models\LaporanKerja;
use App\Models\UserApi;
use BarangHelper;
use Illuminate\Http\Request;

class LaporanKerjaMitraController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        // Ambil user_id dari session
        $userId = session('user_id');
        $customerIds = getCustomerId($userId);

        // Inisialisasi query
        $laporanQuery = LaporanKerja::query()
            ->where('status', 'selesai')
            ->whereIn('customer_id', $customerIds);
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
                $query->Where('keterangan_kegiatan', 'like', '%' . $request->search . '%');
            });
        }

        // Cek apakah ada pencarian berdasarkan nama barang atau laporan
        if ($request->transaksi) {
            $laporanQuery->where(function ($query) use ($request) {
                $query->Where('penagihan_id', $request->transaksi);
            });
        }

        // filter jenis pekerjaan ('kosong' = laporan lama yang belum berjenis)
        $jenis = LaporanKerja::adaKolomJenisMitra() ? (string) $request->query('jenis', '') : '';
        if ($jenis === 'kosong') {
            $laporanQuery->whereNull('jenis_pekerjaan_mitra');
        } elseif (array_key_exists($jenis, LaporanKerja::JENIS_MITRA)) {
            $laporanQuery->where('jenis_pekerjaan_mitra', $jenis);
        } else {
            $jenis = '';
        }

        // filter bulan (format YYYY-MM)
        $bulan = (string) $request->query('bulan', '');
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $bulan)) {
            $laporanQuery->whereYear('tanggal_kegiatan', substr($bulan, 0, 4))->whereMonth('tanggal_kegiatan', substr($bulan, 5, 2));
        } else {
            $bulan = '';
        }

        // Ambil data laporan yang sudah difilter
        // dipaginasi + eager load tag teknisi (dulu semua laporan + 1 query per baris)
        $laporan = $laporanQuery->with('teknisi', 'penagihan:id,status,tanggal_tagihan')->orderBy('tanggal_kegiatan', 'desc')->paginate(25);

        // Mengambil data user teknisi dan tag teknisi
        foreach ($laporan as $lap) {
            $lap->user = UserApi::getUserById($lap->user_id);
            $lap->support = getTeknisi($lap);
            $lap->supportHelper = getHelper($lap);
        }

        $tahun = (int) $request->query('tahun', $bulan ? substr($bulan, 0, 4) : now()->year);

        // Tampilkan ke view
        return view('mitra.mitra_laporan_kerja_index', [
            'laporan' => $laporan,
            'rekap' => $this->rekapJenis($customerIds, $tahun),
            'jenisDipilih' => $jenis,
            'bulanDipilih' => $bulan,
        ]);
    }

    /**
     * Monitoring mandiri: jumlah pekerjaan selesai & jam kerja per bulan x jenis pekerjaan
     * untuk satu tahun, hanya pelanggan milik mitra ini. Gagal = rekap kosong (halaman tetap tampil).
     */
    private function rekapJenis($customerIds, int $tahun): array
    {
        $tahun = $tahun >= 2000 && $tahun <= 2100 ? $tahun : (int) now()->year;
        $kolom = array_merge(array_keys(LaporanKerja::JENIS_MITRA), ['kosong']);
        $kosong = ['jumlah' => array_fill_keys($kolom, 0), 'total' => 0, 'detik' => 0];
        $baris = array_fill(1, 12, $kosong);
        $total = $kosong;

        try {
            $data = LaporanKerja::with(\App\Services\JedaLaporan::tersedia() ? ['jeda', 'kehadiran'] : [])
                ->select('id', 'user_id', 'tanggal_kegiatan', 'tanggal_selesai', 'jam_mulai', 'jam_selesai', 'jenis_pekerjaan_mitra')
                ->where('status', 'selesai')
                ->whereIn('customer_id', $customerIds)
                ->whereYear('tanggal_kegiatan', $tahun)
                ->get();
            foreach ($data as $lap) {
                $b = (int) \Carbon\Carbon::parse($lap->tanggal_kegiatan)->month;
                $k = array_key_exists((string) $lap->jenis_pekerjaan_mitra, LaporanKerja::JENIS_MITRA) ? $lap->jenis_pekerjaan_mitra : 'kosong';
                $detik = max(0, (int) $lap->durasiBersihDetik());
                $baris[$b]['jumlah'][$k]++;
                $baris[$b]['total']++;
                $baris[$b]['detik'] += $detik;
                $total['jumlah'][$k]++;
                $total['total']++;
                $total['detik'] += $detik;
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::info('Rekap jenis mitra gagal: ' . $e->getMessage());
        }

        return ['tahun' => $tahun, 'baris' => $baris, 'total' => $total];
    }
    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        //
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        // hanya laporan selesai milik pelanggan mitra ini (dulu tanpa cek: mitra lain bisa menebak id)
        $laporan = LaporanKerja::whereKey($id)
            ->where('status', 'selesai')
            ->whereIn('customer_id', getCustomerId(session('user_id')))
            ->firstOrFail();
        $user = UserApi::getUserById($laporan->user_id);

        $penjualan = ApiResponse::get('/api/get-penjualan/' . $laporan->id)->json();
        $barangKeluarView = BarangHelper::getBarangKeluarView($penjualan);

        // hanya field yang perlu dilihat mitra (tanpa data internal teknisi / rincian hitungan)
        $dataLaporan = $laporan->only([
            'id', 'tanggal_kegiatan', 'tanggal_selesai', 'jam_mulai', 'jam_selesai',
            'jenis_kegiatan', 'jenis_pekerjaan_mitra', 'keterangan_kegiatan', 'alamat_kegiatan', 'diskon',
        ]);
        $dataLaporan['jenis_pekerjaan_label'] = LaporanKerja::labelJenisMitra($laporan->jenis_pekerjaan_mitra);
        $dataLaporan['user'] = ['name' => $user['name'] ?? '-'];

        return response()->json([
            'laporan' => $dataLaporan,
            // waktu tunda yang tidak ditagih (tanpa nama orang & catatan internal)
            'jeda' => ['daftar' => \App\Services\JedaLaporan::daftar($laporan, false), 'bersih' => \App\Services\JedaLaporan::teksBersih($laporan)],
            'barangKeluarView' => $barangKeluarView,
            'galeri' => $laporan->galeri->map(fn ($g) => ['file_path' => $g->file_path])->values(),
            'tagihan' => $laporan->tagihan->map(fn ($t) => ['nama_biaya' => $t->nama_biaya, 'total_biaya' => $t->total_biaya])->values(),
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
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        //
    }
}
