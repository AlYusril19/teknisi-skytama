<?php

namespace App\Http\Controllers;

use ApiResponse;
use App\Models\Biaya;
use App\Models\ChatLaporan;
use App\Models\GajiDetailDefault;
use App\Models\HariLibur;
use App\Services\KendaraanLaporan;
use App\Models\LaporanKerja;
use App\Models\ShiftKerja;
use App\Models\Tagihan;
use App\Models\UserApi;
use App\Services\BatasTransport;
use App\Services\KalkulatorTagihan;
use App\Services\MitraLuarTagihan;
use App\Services\JedaLaporan;
use App\Services\KehadiranLaporan;
use App\Services\NotifikasiService;
use App\Services\PengajuanWo;
use App\Services\PengaturanTagihan;
use App\Services\ShiftOrang;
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
        $terkunci = $this->kunciFilter($request);
        $customers = ApiResponse::get('/api/get-customer')->json();
        // Inisialisasi query
        $laporanQuery = LaporanKerja::query()->with(array_merge(['kendaraan', 'teknisi', 'workOrder.pelanggan'], KehadiranLaporan::tersedia() ? ['kehadiran'] : [], JedaLaporan::tersedia() ? ['jeda'] : [], LaporanKerja::adaKolomMitraLuar() ? ['mitraLuar'] : []))->where('status', 'selesai');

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
                    ->orWhere('keterangan_kegiatan', 'like', '%' . $request->search . '%')
                    ->atauWorkOrder($request->search);
            });
        }

        // jenis pekerjaan: laporan biasa (jenis_kegiatan) dan laporan mitra (jenis_pekerjaan_mitra) sekaligus
        [$pekerjaan, $kelompok] = $this->filterPekerjaan($request);
        if ($pekerjaan !== '') {
            $laporanQuery->jenisPekerjaan($pekerjaan);
        }
        if ($kelompok !== '') {
            $laporanQuery->kelompokMitra($kelompok === 'mitra');
        }

        // Cek apakah mitra dipilih
        if ($request->mitra === 'luar' && LaporanKerja::adaKolomMitraLuar()) {
            $laporanQuery->whereNull('customer_id')->whereNotNull('mitra_luar_id'); // mitra tidak terdaftar
        } elseif ($request->mitra) {
            $laporanQuery->where(function($query) use ($request) {
                $query->where('customer_id', $request->mitra);
            });
        }

        // rentang tanggal & jenis kegiatan (dari klik chart dashboard); tanpa parameter = perilaku lama
        foreach (['dari' => '>=', 'sampai' => '<='] as $kunci => $op) {
            if ($request->filled($kunci) && strtotime((string) $request->input($kunci)) !== false) {
                $laporanQuery->whereDate('tanggal_kegiatan', $op, date('Y-m-d', strtotime((string) $request->input($kunci))));
            }
        }
        if ($request->filled('jenis')) {
            $laporanQuery->where('jenis_kegiatan', (string) $request->input('jenis'));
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
            $lap->rekapJam = KehadiranLaporan::rekapJam($lap); // jam bersih per orang
        }

        // Tampilkan ke view
        return view('admin.admin_laporan_kerja_index', [
            'laporan' => $laporan,
            'customers' => $customers,
            'pekerjaan' => $pekerjaan,
            'kelompok' => $kelompok,
            'terkunci' => $terkunci,
        ]);
    }

    private const FILTER_TERKUNCI = ['filter', 'pekerjaan', 'kelompok', 'mitra'];

    /**
     * Kunci filter daftar laporan (cookie per perangkat, berisi id user supaya tidak terbawa ke akun lain).
     * kunci=1 / 0 dari tombol gembok. Selama terkunci: halaman yang dibuka tanpa pilihan filter memakai filter terkunci,
     * dan mengubah pilihan ikut memperbarui kuncinya. Tautan dashboard (tanggal, jenis, teknisi) tidak terpengaruh,
     * supaya jumlahnya tetap sama dengan angka yang diklik.
     */
    private function kunciFilter(Request $request): bool
    {
        $isi = json_decode((string) $request->cookie('kunci_filter_laporan'), true);
        $tersimpan = is_array($isi) && (int) ($isi['user'] ?? 0) === (int) session('user_id')
            ? array_filter(array_intersect_key((array) ($isi['filter'] ?? []), array_flip(self::FILTER_TERKUNCI)), 'is_string') : [];
        $kunci = $request->input('kunci');
        $request->query->remove('kunci'); // jangan terbawa ke tautan halaman berikutnya

        if (! $request->hasAny(array_merge(self::FILTER_TERKUNCI, ['jenis_mitra', 'dari', 'sampai', 'jenis', 'teknisi'])) && $kunci === null) {
            $request->merge($tersimpan);

            return $tersimpan !== [];
        }
        if ($kunci === null && ($tersimpan === [] || ! $request->hasAny(self::FILTER_TERKUNCI))) {
            return false;
        }

        $pilihan = $kunci === '0' ? [] : array_filter($request->only(self::FILTER_TERKUNCI), fn ($v) => is_string($v) && $v !== '');
        \Illuminate\Support\Facades\Cookie::queue($pilihan === []
            ? \Illuminate\Support\Facades\Cookie::forget('kunci_filter_laporan')
            : cookie('kunci_filter_laporan', json_encode(['user' => (int) session('user_id'), 'filter' => $pilihan]), 60 * 24 * 365));

        return $pilihan !== [];
    }

    /**
     * Pilihan filter daftar laporan: [jenis pekerjaan, kelompok (mitra / biasa)]; nilai asing diabaikan.
     * Tautan lama ?jenis_mitra=... tetap berarti "jenis itu, hanya mitra".
     */
    private function filterPekerjaan(Request $request): array
    {
        $pekerjaan = $request->input('pekerjaan');
        $kelompok = $request->input('kelompok');
        if (! $request->has('pekerjaan') && $request->filled('jenis_mitra')) {
            [$pekerjaan, $kelompok] = [$request->input('jenis_mitra'), 'mitra'];
        }
        $pekerjaan = is_string($pekerjaan) && isset(LaporanKerja::JENIS_PEKERJAAN[$pekerjaan]) ? $pekerjaan : '';

        return [$pekerjaan, in_array($kelompok, ['mitra', 'biasa'], true) ? $kelompok : ''];
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(Request $request)
    {
        // antrean dipisah: laporan mitra (ada tagihannya) dan laporan biasa
        $jumlahKelompok = [
            'mitra' => LaporanKerja::where('status', 'pending')->kelompokMitra()->count(),
            'biasa' => LaporanKerja::where('status', 'pending')->kelompokMitra(false)->count(),
        ];
        $kelompok = $request->input('kelompok');
        if (! is_string($kelompok) || ! isset($jumlahKelompok[$kelompok])) {
            $kelompok = $jumlahKelompok['mitra'] > 0 || $jumlahKelompok['biasa'] === 0 ? 'mitra' : 'biasa';
        }

        // pagination size
        $perPage = 6;

        // ambil laporan (SUDAH pagination)
        $laporans = LaporanKerja::with(array_merge(['teknisi', 'galeri', 'kendaraan'], LaporanKerja::adaKolomMitraLuar() ? ['mitraLuar'] : []))
            ->where('status', 'pending')
            ->kelompokMitra($kelompok === 'mitra')
            ->orderBy('tanggal_kegiatan', 'asc')
            ->paginate($perPage)
            ->appends('kelompok', $kelompok);

        // laporan terakhir di halaman ini baru saja diproses: mundur ke halaman yang masih ada isinya
        if ($laporans->isEmpty() && $laporans->currentPage() > 1) {
            $request->session()->reflash();

            return redirect($laporans->url($laporans->lastPage()));
        }

        // jumlah komentar belum dibaca per laporan (per user)
        $unreadChat = NotifikasiService::unreadPerLaporan()->pluck('jumlah', 'laporan_id');

        foreach ($laporans as $laporan) {
            $laporan->chatCount = (int) ($unreadChat[$laporan->id] ?? 0);
            $laporan->transport_hari_ini = LaporanKerja::samaPelanggan($laporan)
                ->whereDate('tanggal_kegiatan', $laporan->tanggal_kegiatan)
                ->where('user_id', $laporan->user_id)
                ->where('status', 'selesai')
                ->where('id', '!=', $laporan->id) // penting
                ->whereHas('tagihan', function ($q) {
                    $q->where('nama_biaya', 'like', '%Transport%');
                })
                ->exists();
        }

        // C5: kartu "Data pekerjaan" untuk laporan yang berasal dari work order (hanya baca)
        try {
            $woAsal = \App\Models\WorkOrder::with('jenis', 'pelanggan', 'tiket', 'penugasan')
                ->whereIn('laporan_kerja_id', $laporans->pluck('id'))->get()->keyBy('laporan_kerja_id');
        } catch (\Throwable $e) {
            $woAsal = collect();
        }
        foreach ($laporans as $laporan) {
            $laporan->wo_asal = $woAsal->get($laporan->id);
            $laporan->transport_perlu_manual = BatasTransport::pemberitahuan($laporan);
        }

        // tandai laporan di hari libur (kalender Hari Libur) agar centang LibNas terisi otomatis
        try {
            $tanggalLaporan = $laporans->map(fn ($l) => \Carbon\Carbon::parse($l->tanggal_kegiatan)->toDateString())->unique()->values();
            $daftarLibur = HariLibur::whereIn('tanggal', $tanggalLaporan)->get()
                ->keyBy(fn ($h) => $h->tanggal->toDateString());
        } catch (\Throwable $e) {
            $daftarLibur = collect();
        }
        foreach ($laporans as $laporan) {
            $libur = $daftarLibur->get(\Carbon\Carbon::parse($laporan->tanggal_kegiatan)->toDateString());
            $laporan->hari_libur_nama = $libur ? $libur->nama . ' (' . (HariLibur::JENIS[$libur->jenis] ?? $libur->jenis) . ')' : null;
        }

        // kendaraan per orang + reimburse (laporan baru) agar rumusnya bisa dicek admin sebelum Accept
        $kendaraanPilihan = collect();
        try {
            if (KendaraanLaporan::tersedia()) {
                $kendaraanPilihan = \App\Models\Kendaraan::where('aktif', true)->orderBy('nama')->get();
                $mesinBaru = PengaturanTagihan::mesinBaruAktif();
                foreach ($laporans as $laporan) {
                    if (! $laporan->kendaraan_per_orang) {
                        continue;
                    }
                    $biayaCustomer = $laporan->isMitraLuar() ? MitraLuarTagihan::biaya()
                        : ($laporan->customer_id ? Biaya::where('customer_id', $laporan->customer_id)->first() : null);
                    $laporan->orang_kendaraan = KendaraanLaporan::daftar($laporan);
                    $laporan->rumus_kendaraan = KendaraanLaporan::rumus($laporan, $biayaCustomer, $mesinBaru);
                    $laporan->daftar_reimburse = \App\Models\Reimburse::where('laporan_id', $laporan->id)->get();
                }
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Rumus kendaraan di halaman approval gagal: ' . $e->getMessage());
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
            $laporan->customer_name = $customer['nama'] ?? ($laporan->isMitraLuar() ? ($laporan->mitraLuar->nama ?? 'Mitra tidak terdaftar') : null);

            // barang keluar & kembali
            $laporan->barangKeluarView = KehadiranLaporan::namaiBarang(BarangHelper::processBarang(
                json_decode($laporan->barang, true),
                $barangGlobal
            ), $laporan->barang, $laporan->user_id);

            $laporan->barangKembaliView = KehadiranLaporan::namaiBarang(BarangHelper::processBarang(
                json_decode($laporan->barang_kembali, true),
                $barangGlobal
            ), $laporan->barang_kembali, $laporan->user_id);

            // garis waktu tim (kosong bila semua ikut jam laporan)
            $laporan->garisWaktu = KehadiranLaporan::garisWaktu($laporan);
        }

        // shift tidak dipilih lagi di card: tiap orang memakai jadwal shift-nya sendiri, card hanya menampilkan pengecualian
        $shifts = ShiftKerja::daftarAktif();
        foreach ($laporans as $laporan) {
            $laporan->keterangan_shift = ShiftOrang::keteranganTim($laporan);
        }

        return view('admin.admin_laporan_kerja_update', [
            'laporans' => $laporans,
            'shifts' => $shifts,
            'kendaraanPilihan' => $kendaraanPilihan,
            'kelompok' => $kelompok,
            'jumlahKelompok' => $jumlahKelompok,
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
    /**
     * Detail satu laporan. Dibuka dari browser (tautan "Laporan #" di WO / aduan) = halaman detail;
     * dipanggil modal Riwayat Laporan (Accept: application/json) = JSON seperti dulu.
     * Data pembuat laporan hanya id & nama (dulu ikut email, no. HP, tanggal lahir, alamat).
     */
    public function show(Request $request, string $id)
    {
        // Ambil laporan berdasarkan ID
        $laporan = LaporanKerja::findOrFail($id);
        $pembuat = UserApi::getUserById($laporan->user_id);
        $laporan->user = ['id' => (int) $laporan->user_id, 'name' => $pembuat['name'] ?? KehadiranLaporan::nama($laporan->user_id)];

        $penjualan = ApiResponse::get('/api/get-penjualan/' . $id)->json();
        $pembelian = ApiResponse::get('/api/get-pembelian/' . $id)->json();

        $barangKeluarView = KehadiranLaporan::namaiBarang(BarangHelper::getBarangKeluarView($penjualan), $laporan->barang, $laporan->user_id);
        $barangKembaliView = KehadiranLaporan::namaiBarang(BarangHelper::getBarangKembaliView($pembelian), $laporan->barang_kembali, $laporan->user_id);

        // Ambil galeri foto
        $galeri = $laporan->galeri; // Ambil galeri terkait
        $tagihan = $laporan->tagihan; // Ambil tagihan

        if (! $request->expectsJson() && ! $request->ajax()) {
            $laporan->loadMissing('teknisi');

            return view('admin.laporan_detail', [
                'laporan' => $laporan,
                'tim' => $laporan->teknisi->map(fn ($t) => ['nama' => KehadiranLaporan::nama($t->teknisi_id), 'helper' => (bool) $t->helper]),
                'garisWaktu' => KehadiranLaporan::garisWaktu($laporan, true),
                'barangKeluarView' => $barangKeluarView,
                'barangKembaliView' => $barangKembaliView,
                'galeri' => $galeri,
                // tagihan hanya untuk laporan mitra (revisi C6)
                'tagihan' => $laporan->ditagihkan() ? $tagihan : collect(),
                'workOrder' => \App\Models\WorkOrder::where('laporan_kerja_id', $laporan->id)->first(),
                'jumlahKomentar' => ChatLaporan::where('laporan_id', $laporan->id)->count(),
            ]);
        }

        // Return sebagai JSON (modal Riwayat Laporan)
        return response()->json([
            'laporan' => $laporan,
            'barangKeluarView' => $barangKeluarView,
            'barangKembaliView' => $barangKembaliView,
            'galeri' => $galeri,
            'tagihan' => $tagihan,
            'jeda' => ['daftar' => JedaLaporan::daftar($laporan), 'bersih' => JedaLaporan::teksBersih($laporan)],
            'rekapJam' => KehadiranLaporan::rekapJam($laporan, true),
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
        // C5 (keputusan K-5): "Minta revisi" wajib disertai catatan untuk teknisi
        $request->validate(
            ['catatan_revisi' => 'nullable|required_if:status,reject|string|max:1000'],
            ['catatan_revisi.required_if' => 'Tulis catatan revisi: apa yang harus diperbaiki teknisi.']
        );
        $response = ApiResponse::get('/api/get-barang');
        $barangs = $response->json();
        $laporan = LaporanKerja::with('penagihan', 'teknisi', 'komentar', 'kendaraan')->findOrFail($id);
        if ($laporan->status === PengajuanWo::LAPORAN_DITUTUP) {
            return redirect()->back()->with('error', 'Laporan ini sudah ditutup karena work order-nya ditolak.');
        }
        // WO ajuan teknisi: admin boleh mengoreksi jenis pekerjaannya sambil menyetujui laporan
        $woAjuan = $request->status === 'selesai' ? PengajuanWo::dariLaporan($laporan) : null;
        $jenisWo = null;
        if (PengajuanWo::menunggu($woAjuan) && $request->filled('jenis_wo') && (int) $request->jenis_wo !== (int) $woAjuan->jenis_pekerjaan_id) {
            $jenisWo = \App\Models\JenisPekerjaan::aktif()->find((int) $request->jenis_wo);
            if (! $jenisWo || ($jenisWo->perlu_pelanggan && $woAjuan->pelanggan->isEmpty())) {
                return redirect()->back()->with('error', $jenisWo ? 'Jenis "' . $jenisWo->nama . '" wajib punya pelanggan, sedangkan WO ini diajukan tanpa pelanggan. Tolak WO-nya bila keliru.' : 'Jenis pekerjaan tidak dikenal.');
            }
        }
        $this->batasiOpsiTagihan($request, $laporan);
        $this->liburOtomatis($request, $laporan);
        $data = $request->all();
        unset($data['jenis_pekerjaan_mitra']); // hanya lewat koreksi khusus laporan mitra di bawah
        unset($data['mitra_luar_id']); // mitra tidak terdaftar hanya lewat koreksi nama/HP di bawah
        $barangKeluar = json_decode($laporan->barang, true);
        $barangKembali = json_decode($laporan->barang_kembali, true);
        $userName = UserApi::getUserById($laporan->user_id);
        $chatIdTeknisi = $userName['id_telegram'];

        try { // shift pembuat laporan menurut jadwalnya, dicatat di laporan sebagai riwayat
            $shiftKerja = ShiftOrang::untuk($laporan, (int) $laporan->user_id, ...KehadiranLaporan::jamUntuk($laporan, $laporan->user_id))['shift'];
        } catch (\Throwable $e) {
            $shiftKerja = null;
        }
        if ($request->diskon > 0) {
            $laporan->update(['diskon' => $request->diskon]);
        }
        // koreksi jenis pekerjaan mitra oleh admin (kosong = biarkan isian teknisi)
        if (LaporanKerja::adaKolomJenisMitra() && $laporan->jenis_kegiatan === 'mitra' && $request->filled('jenis_pekerjaan_mitra') && $request->jenis_pekerjaan_mitra !== $laporan->jenis_pekerjaan_mitra) {
            $laporan->update(['jenis_pekerjaan_mitra' => $request->jenis_pekerjaan_mitra]);
        }

        // koreksi nama/HP mitra tidak terdaftar dari kartu approval (nama lain = mitra lain / dibuat baru)
        if ($laporan->isMitraLuar() && $request->filled('mitra_luar_nama')) {
            $mitraLuar = \App\Models\MitraLuar::cariAtauBuat($request->input('mitra_luar_nama'), $request->input('mitra_luar_telepon'), null, session('user_id'));
            if ((int) $mitraLuar->id !== (int) $laporan->mitra_luar_id) {
                $laporan->update(['mitra_luar_id' => $mitraLuar->id]);
            }
        }

        // Format pesan WhatsApp
        $pesanWhatsApp = "Laporan *" . $userName['name'] . "* :\n" .
                        "Tanggal: " . $laporan->tanggal_kegiatan . "\n" .
                        "Jam Kerja : " . $laporan->jam_mulai . " - " . $laporan->jam_selesai . ($laporan->lewatHari() > 0 ? ' (selesai ' . $laporan->waktuSelesai()->toDateString() . ')' : '') . "\n".
                        "Jenis Kegiatan: " . $laporan->jenis_kegiatan . "\n" .
                        "Keterangan Kegiatan: " . $laporan->keterangan_kegiatan . "\n" .
                        "Barang Keluar: ";
        // Jika status diubah menjadi selesai, kirim data barang ke web lama
        if ($request->status === 'selesai') {
            // cek stok Gudang dulu (stok Gudang global per barang; semua baris semua orang dijumlahkan).
            // Gagal mengambil data stok = lewati cek, Gudang tetap memeriksa saat penjualan dikirim.
            if ($barangKeluar) {
                try {
                    $pesanStok = KehadiranLaporan::cekStok($barangKeluar, $laporan->user_id, ApiResponse::get('/api/get-barang-global')->json());
                } catch (\Throwable $e) {
                    $pesanStok = null;
                }
                if ($pesanStok) {
                    return redirect()->back()->with('error', 'Laporan belum di-Accept. ' . $pesanStok);
                }
            }
            if ($jenisWo && $laporan->jenis_kegiatan !== 'mitra') { // jenis WO dikoreksi: kegiatan laporan ikut
                $laporan->update(['jenis_kegiatan' => \App\Models\JenisPekerjaan::KEGIATAN_LAPORAN[$jenisWo->kode] ?? 'project']);
            }
            // koreksi kendaraan dari admin (hanya role dengan izin opsi tagihan; operator sudah dibuang di batasiOpsiTagihan)
            try {
                KendaraanLaporan::terapkanKoreksi($laporan, KendaraanLaporan::koreksiDariRequest($request), session('user_name'));
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Gagal menyimpan koreksi kendaraan laporan ' . $laporan->id . ': ' . $e->getMessage());
            }
            // catat shift yang dipakai menghitung tagihan (kolom opsional, aman jika belum dimigrasi)
            if ($shiftKerja) {
                try {
                    $laporan->update(['shift_id' => $shiftKerja->id]);
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('Gagal menyimpan shift_id laporan ' . $laporan->id . ': ' . $e->getMessage());
                }
            }
            if (PengaturanTagihan::mesinBaruAktif()) {
                // mesin hitung baru (pengaturan admin): tingkat lembur, kalender libur, transport per orang, markup
                // dihitung dulu sebelum ada yang disimpan; jika gagal, laporan tetap pending
                try {
                    $hasil = (new KalkulatorTagihan())->hitung($laporan, $this->opsiTagihan($request));
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::error('Mesin tagihan gagal untuk laporan ' . $laporan->id . ': ' . $e->getMessage());
                    return redirect()->back()->with('error', 'Perhitungan tagihan gagal, laporan belum di-Accept. Matikan mesin hitung baru di Pengaturan Tagihan jika masalah berlanjut.');
                }
                if (!$hasil['ok']) {
                    return redirect()->back()->with('error', $hasil['error']);
                }
                foreach ($hasil['baris'] as $baris) {
                    $this->createTagihan($laporan->id, $baris['nama'], $baris['total'], $baris['rincian'], $baris['sebelum_diskon'] ?? null, (float) $request->diskon);
                }
            } else {
                // ===== rumus lama (dipakai selama mesin baru belum diaktifkan) =====
                $hasil = $this->hitungTagihanLama($laporan, $request);
                if (! $hasil['ok']) {
                    return redirect()->back()->with('error', $hasil['error']);
                }
                foreach ($hasil['baris'] as $b) {
                    $this->createTagihan($laporan->id, $b['nama'], $b['total'], $b['rincian'], $b['sebelum_diskon'] ?? null, (float) $request->diskon);
                }
            } // akhir rumus lama

            $message = '';
            if ($barangKeluar) {
                $responseKeluar = ApiResponse::post('/api/penjualan', [
                    'user_id' => $laporan->user_id,
                    'barang' => KehadiranLaporan::barangUntukGudang($barangKeluar),
                    'kegiatan' => $laporan->jenis_kegiatan,
                    'tanggal_penjualan' => $laporan->tanggal_kegiatan,
                    'customer_id' => $laporan->customer_id,
                    'laporan_id' => $laporan->id,
                ]);
                if ($responseKeluar->failed()) {
                    $laporan->tagihan()->delete();
                    return redirect()->back()->with('error', 'Gagal mencatat barang keluar (cek stok barang). Pesan Gudang: ' . KehadiranLaporan::pesanGudang($responseKeluar));
                }
                // pesan WA 
                foreach ($barangKeluar as $barang) {
                    // Cari data barang berdasarkan ID di array $barangs
                    $barangDetail = collect($barangs)->firstWhere('id', $barang['id']);
                    // Jika barang ditemukan, tambahkan ke array hasil dengan nama
                    if ($barangDetail) {
                        $pesanWhatsApp .= "\n- " . $barangDetail['nama_barang'] . " (" . $barang['jumlah'] . "x)" . (! empty($barang['kondisi']) ? ' [' . $barang['kondisi'] . ']' : '') . $this->labelPemilik($barang, $laporan);
                    }
                }
                $message .= 'barang keluar ';
            }
            if ($barangKembali) {
                $responseKembali = ApiResponse::post('/api/pembelian', [
                    'user_id' => $laporan->user_id,
                    'barang' => KehadiranLaporan::barangUntukGudang($barangKembali),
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
                        $pesanWhatsApp .= "\n- " . $barangDetail['nama_barang'] . " (" . $barang['jumlah'] . "x)" . (! empty($barang['kondisi']) ? ' [' . $barang['kondisi'] . ']' : ''); // kondisi: Gudang v1.8
                    }
                }
                $message .= 'dan barang kembali ';
            }

            if ($laporan->ditagihkan()) { // barang terpasang ditagihkan juga ke mitra tidak terdaftar (harga jual Gudang)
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
            // booking mitra yang WO-nya bertaut ke laporan ini menjadi selesai (tidak pernah menggagalkan approval)
            \App\Services\BookingMitraService::selesaiDariLaporan($laporan);
            // WO yang diajukan teknisi ikut disetujui: sejak ini dihitung di KPI
            PengajuanWo::setujuiDariLaporan($laporan, $jenisWo?->id);
            if ($barangKeluar || $barangKembali) {
                $laporan->update($data);
                $this->terbitkanMitraLuar($laporan);
                $this->ingatkanTransportManual($laporan);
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
            $this->terbitkanMitraLuar($laporan);
            $this->ingatkanTransportManual($laporan);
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
            PengajuanWo::kembaliMenunggu($laporan);
        }else {
            $laporan->update($data);
            $catatanRevisi = $request->status === 'reject' ? trim((string) $request->input('catatan_revisi')) : '';
            $messageTeknisi = "Laporan Anda telah di reject oleh Admin <b>" . session('user_name') . "</b>, harap dicek kembali";
            if ($catatanRevisi !== '') {
                $messageTeknisi .= "\nCatatan revisi: " . e($catatanRevisi);
            }
            sendMessage($messageTeknisi, $chatIdTeknisi);
            if ($request->status === 'reject') {
                // C5: catatan revisi jadi komentar laporan agar terbaca di halaman teknisi (gagal tidak menggagalkan reject)
                if ($catatanRevisi !== '') {
                    try {
                        $komentar = \App\Models\ChatLaporan::create([
                            'laporan_id' => $laporan->id, 'user_id' => session('user_id'),
                            'isi' => 'Minta revisi: ' . $catatanRevisi, 'is_read' => false,
                        ]);
                        NotifikasiService::tandaiDibaca($laporan->id, $komentar->id, (int) session('user_id'));
                    } catch (\Throwable $e) {
                        \Illuminate\Support\Facades\Log::warning('Catatan revisi laporan ' . $laporan->id . ' gagal disimpan sebagai komentar: ' . $e->getMessage());
                    }
                }
                // data KPI: laporan diminta revisi (Audit gagal tidak menggagalkan reject).
                // Catatan juga di audit karena komentar laporan dihapus saat laporan akhirnya di-Accept.
                \App\Services\Audit::catat('laporan.reject', $laporan, null, 'Laporan #' . $laporan->id . ' direject untuk revisi' . ($catatanRevisi !== '' ? ': ' . $catatanRevisi : ''), null, ['user_id' => $laporan->user_id, 'catatan' => $catatanRevisi ?: null]);
            }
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

    /**
     * Rumus lama (dipakai selama mesin baru belum diaktifkan). Tidak menyimpan apa pun:
     * menghasilkan baris tagihan, dipakai saat Accept dan untuk pratinjau/live update di halaman approval.
     *
     * @return array{ok: bool, error: ?string, baris: array, perjalanan?: ?array}
     */
    private function hitungTagihanLama(LaporanKerja $laporan, Request $request): array
    {
        $userName = UserApi::getUserById($laporan->user_id);
        $baris = [];
        $jamMulaiKerja = strtotime($laporan->jam_mulai);
        $jamSelesaiKerja = strtotime($laporan->jam_selesai);
        // jam normal bawaan (orang tanpa jadwal & tanpa shift yang cocok); orang lain memakai jadwal shift-nya sendiri (ShiftOrang)
        $jamMulai = strtotime("06:00:00");
        if ($request->shift) {
            $jamSelesai = strtotime($request->shift) + 32400; // input jam masuk versi lama: 9 jam kerja
        } else {
            $jamSelesai = strtotime("17:00:00");
        }
        // durasi asli dari tanggal + jam (kegiatan bisa lewat hari). Untuk laporan < 24 jam
        // hasilnya sama dengan aturan lama "jam selesai <= jam mulai = tambah 1 hari".
        $jamSelesaiKerja = $jamMulaiKerja + $laporan->durasiDetik();

        $biayaJarakTempuh = 0;
        $perjalanan = null;
        $biayaTransport = 0;

        if ($laporan->ditagihkan()) {
            $biaya = $laporan->isMitraLuar()
                ? MitraLuarTagihan::biaya(...array_values(MitraLuarTagihan::isianAdmin($request)))
                : Biaya::where('customer_id', $laporan->customer_id)->first();
            if ($biaya === null) {
                return ['ok' => false, 'error' => 'Harap masukkan Biaya Customer yang bersangkutan', 'baris' => []];
            }
            // biaya perjalanan = biaya kendaraan + ganti waktu perjalanan per orang (KendaraanLaporan::rumus)
            $perjalanan = KendaraanLaporan::rumus($laporan, $biaya, false, KendaraanLaporan::koreksiDariRequest($request), [
                'mobil' => $request->boolean('mobil'),
                'jumlah' => (int) $request->kendaraan,
            ]);
            $biayaJarakTempuh = $perjalanan['total'];

            $biayaTransport = $biaya->transport;
        }

        $biayaStaff = GajiDetailDefault::where('teknisi_id', $laporan->user_id)->where('aktif', 1)->get();
        $biayaRole = GajiDetailDefault::where('role', $userName['role'])->where('aktif', 1)->get();
        $itemBiaya = $biayaStaff->isNotEmpty() ? $biayaStaff : $biayaRole;
        // Jika ada biaya di staff atau role
        // tarif per orang + jam masing-masing (tim susulan / pulang lebih awal); tanpa jam khusus = jam laporan
        $tarifOrang = [];
        if ($itemBiaya->isNotEmpty()) {
            $biayaDetails = $this->rumusGaji($itemBiaya);
            $biayaKerja = $biayaDetails['biayaKerja'];
            $biayaLembur = $biayaDetails['biayaLembur'];
            $tarifOrang[] = ['id' => $laporan->user_id, 'kerja' => $biayaDetails['biayaKerja'], 'lembur' => $biayaDetails['biayaLembur']];
        }else {
            return ['ok' => false, 'error' => 'terjadi kesalahan update, harap hubungi SPV perihal input gaji', 'baris' => []];
        }

        $comment = '';
        // jika tag teknisi lain
        if ($laporan->teknisi()->count() > 0) {
            $jumlahTeknisi = $laporan->teknisi()->count() + 1;
            $comment .= ' '.$jumlahTeknisi.'x';
            $biayaTransport *= $jumlahTeknisi;
            foreach ($laporan->teknisi as $teknisi) {
                $userTag = UserApi::getUserById($teknisi->teknisi_id);
                $biayaStaff = GajiDetailDefault::where('teknisi_id', $userTag['id'])->where('aktif', 1)->get();
                $biayaRole = GajiDetailDefault::where('role', $userTag['role'])->where('aktif', 1)->get();
                $itemBiaya = $biayaStaff->isNotEmpty() ? $biayaStaff : $biayaRole;

                if ($itemBiaya->isNotEmpty()) {
                    $biayaDetails = $this->rumusGaji($itemBiaya);
                    $biayaKerja += $biayaDetails['biayaKerja'];
                    $biayaLembur += $biayaDetails['biayaLembur'];
                    $tarifOrang[] = ['id' => $teknisi->teknisi_id, 'kerja' => $biayaDetails['biayaKerja'], 'lembur' => $biayaDetails['biayaLembur']];
                }else {
                    return ['ok' => false, 'error' => 'terjadi kesalahan update, harap hubungi SPV perihal input gaji', 'baris' => []];
                }
            }
        }

        // jika ada diskon
        $faktorDiskon = 1;
        $transportAsli = $biayaTransport; // sebelum diskon, dicatat untuk finance (tidak memengaruhi total)
        if ($request->diskon > 0) {
            $diskon = (100-$request->diskon) / 100;
            $faktorDiskon = $diskon;
            $biayaKerja *= $diskon;
            $biayaLembur *= $diskon;
            $biayaTransport *= $diskon;
            $comment .= ' ('.$request->diskon. '% Off)';
        }
        $commentTagihan = $comment ?? '';

        $biayaTransport += $biayaJarakTempuh; // biaya transport + biaya kendaraan
        $transportAsli += $biayaJarakTempuh;

        $rincianTransport = $perjalanan ? ['mesin' => 'lama', 'jenis' => 'transport', 'transport_dasar' => $biayaTransport - $biayaJarakTempuh, 'perjalanan' => $perjalanan] : null;

        // rumus hitung jam kerja (per orang; hasil sama dengan rumus lama bila semua ikut jam laporan)
        $totalKerja = null;
        $totalLembur = null;
        // semua cabang rumus jam = tarif × faktor diskon (linear): nilai sebelum diskon = hasil ÷ faktor
        $kerjaAsli = null;
        $lemburAsli = null;
        foreach ($tarifOrang as $t) {
            $rentang = null;
            try {
                if (KehadiranLaporan::adaJamKhusus($laporan)) {
                    $rentang = KehadiranLaporan::jamUntuk($laporan, $t['id']);
                }
            } catch (\Throwable $e) {
                $rentang = null;
            }
            if ($rentang) {
                $mulaiOrang = strtotime($rentang[0]->format('H:i:s'));
                $selesaiOrang = $mulaiOrang + ($rentang[1]->getTimestamp() - $rentang[0]->getTimestamp());
            } else {
                [$mulaiOrang, $selesaiOrang] = [$jamMulaiKerja, $jamSelesaiKerja];
            }
            // waktu tunda / break orang ini: mengurangi jam kerja / lembur tempat ia terjadi
            $jeda = JedaLaporan::bingkai($laporan, $t['id'], ...($rentang ?? KehadiranLaporan::jendela($laporan)));
            // jam normal = shift orang ini sendiri dari Jadwal Kerja (bukan lagi satu shift pilihan admin untuk seluruh tim)
            $so = ShiftOrang::untuk($laporan, (int) $t['id'], ...($rentang ?? KehadiranLaporan::jendela($laporan)));
            if ($so['batas'] === null && $so['jenis'] !== 'tanpa_jadwal') {
                // masuk saat hari liburnya sendiri / tidak ada jam kerja hari itu: semua jam lembur
                [$k, $l] = [null, ceil(JedaLaporan::bersih($mulaiOrang, $selesaiOrang, $jeda) / 3600) * $t['lembur'] * $faktorDiskon];
            } elseif ($so['jenis'] === 'luar') {
                // datang sebelum shift-nya: jam di dalam shift = kerja, jam di luar shift (sebelum & sesudah) = lembur
                [$dalam, $luar] = ShiftOrang::pisah($mulaiOrang, $selesaiOrang, $so['batas'], $jeda);
                $k = $dalam > 0 ? ceil($dalam / 3600) * $t['kerja'] * $faktorDiskon * ($request->libur_nasional ? 2 : 1) : null;
                $l = $luar > 0 ? ceil($luar / 3600) * $t['lembur'] * $faktorDiskon : null;
            } else {
                [$batasMulai, $batasSelesai] = $so['batas'] ?? [$jamMulai, $jamSelesai];
                [$k, $l] = $this->rumusJamLama($mulaiOrang, $selesaiOrang, $batasMulai, $batasSelesai, (bool) $request->libur_nasional,
                    $t['kerja'] * $faktorDiskon, $t['lembur'] * $faktorDiskon, $jeda);
            }
            if ($jeda) { // seluruh jam kerja / lembur habis terpotong tunda: tidak ada baris tagihan Rp 0
                $k = $k > 0 ? $k : null;
                $l = $l > 0 ? $l : null;
            }
            if ($k !== null) {
                $totalKerja = ($totalKerja ?? 0) + $k;
                $kerjaAsli = $faktorDiskon > 0 && $kerjaAsli !== false ? ($kerjaAsli ?? 0) + $k / $faktorDiskon : false;
            }
            if ($l !== null) {
                $totalLembur = ($totalLembur ?? 0) + $l;
                $lemburAsli = $faktorDiskon > 0 && $lemburAsli !== false ? ($lemburAsli ?? 0) + $l / $faktorDiskon : false;
            }
        }
        // diskon 100%: nilai asli tidak bisa diturunkan dari hasil → tidak dicatat (false)
        // mitra tidak terdaftar: markup khusus (rumus lama mitra terdaftar tidak memakai markup, tetap seperti dulu)
        $rincianKerja = null;
        if ($laporan->isMitraLuar()) {
            $markup = (float) $biaya->markup_persen;
            $totalKerja = $totalKerja === null ? null : round($totalKerja * (1 + $markup / 100));
            $totalLembur = $totalLembur === null ? null : round($totalLembur * (1 + $markup / 100));
            $kerjaAsli = $kerjaAsli !== null && $kerjaAsli !== false ? round($kerjaAsli * (1 + $markup / 100)) : $kerjaAsli;
            $lemburAsli = $lemburAsli !== null && $lemburAsli !== false ? round($lemburAsli * (1 + $markup / 100)) : $lemburAsli;
            $rincianKerja = ['mesin' => 'lama', 'markup_persen' => $markup, 'mitra_luar' => true];
        }
        if ($totalKerja !== null) {
            $baris[] = ['nama' => 'Biaya Kerja' . $commentTagihan, 'total' => $totalKerja, 'rincian' => $rincianKerja, 'sebelum_diskon' => $kerjaAsli === false ? null : $kerjaAsli];
        }
        if ($totalLembur !== null) {
            $baris[] = ['nama' => 'Biaya Lembur' . $commentTagihan, 'total' => $totalLembur, 'rincian' => $rincianKerja, 'sebelum_diskon' => $lemburAsli === false ? null : $lemburAsli];
        }

        // biaya transport mitra (terdaftar / tidak terdaftar)
        if ($laporan->ditagihkan()) {

            // cek apakah sudah ada transport hari ini untuk customer yang sama
            $sudahAdaTransport = LaporanKerja::samaPelanggan($laporan)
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
                $baris[] = ['nama' => 'Biaya Transport', 'total' => $biayaTransport, 'rincian' => $rincianTransport, 'sebelum_diskon' => $transportAsli];
            } 
            elseif ($request->boolean('transport_mitra')) {
                // sudah pernah ada → admin harus centang manual
                $baris[] = ['nama' => 'Biaya Transport', 'total' => $biayaTransport, 'rincian' => $rincianTransport, 'sebelum_diskon' => $transportAsli];
            }
        }


        if ($request->transport) {
            $baris[] = ['nama' => 'Biaya Transport' . $commentTagihan, 'total' => $biayaTransport, 'rincian' => $rincianTransport, 'sebelum_diskon' => $transportAsli];
        }

        return ['ok' => true, 'error' => null, 'baris' => $baris, 'perjalanan' => $perjalanan];
    }

    /**
     * Rumus jam lama untuk satu orang. Mengembalikan [biaya kerja|null, biaya lembur|null];
     * null = baris itu tidak muncul (sama seperti cabang rumus lama).
     */
    private function rumusJamLama(int $mulai, int $selesai, int $batasMulai, int $batasSelesai, bool $libur, float $tarifKerja, float $tarifLembur, array $jeda = []): array
    {
        $jam = fn ($a, $b) => ceil(JedaLaporan::bersih($a, $b, $jeda) / 3600); // dikurangi waktu tunda, lalu dibulatkan ke atas
        if ($libur) { // Jika Libur nasional jam kerja x2
            if ($selesai <= $batasSelesai && $selesai >= $batasMulai) { // Tidak ada lembur
                return [$jam($mulai, $selesai) * $tarifKerja * 2, null];
            }

            return [$jam($mulai, $batasSelesai) * $tarifKerja * 2, $jam($batasSelesai, $selesai) * $tarifLembur];
        }
        if ($mulai >= $batasMulai && $mulai <= $batasSelesai) { // hari kerja biasa
            if ($selesai <= $batasSelesai && $selesai >= $batasMulai) { // Tidak ada lembur
                return [$jam($mulai, $selesai) * $tarifKerja, null];
            }

            return [$jam($mulai, $batasSelesai) * $tarifKerja, $jam($batasSelesai, $selesai) * $tarifLembur];
        }

        // Semua jam lembur
        return [null, $jam($mulai, $selesai) * $tarifLembur];
    }

    /** " [oleh Nama]" bila barang dikeluarkan oleh anggota tim selain pembuat laporan. */
    private function labelPemilik(array $barang, LaporanKerja $laporan): string
    {
        $oleh = (string) ($barang['user_id'] ?? '');

        return $oleh !== '' && $oleh !== (string) $laporan->user_id ? ' [oleh ' . KehadiranLaporan::nama($oleh) . ']' : '';
    }

    private function createTagihan($laporanId, $namaBiaya, $totalBiaya, $rincian = null, $sebelumDiskon = null, float $diskon = 0)
    {
        $baris = new Tagihan([
            'laporan_id' => $laporanId,
            'nama_biaya' => $namaBiaya,
            'total_biaya' => $totalBiaya,
            'rincian' => $rincian,
        ]);
        // nilai sebelum diskon untuk finance; berdiskon tapi nilai asli tidak diketahui (diskon 100%) → dibiarkan kosong
        if ($sebelumDiskon !== null || $diskon <= 0) {
            $baris->forceFill(\App\Services\DiskonTagihan::kolom((float) $totalBiaya, $sebelumDiskon === null ? null : (float) $sebelumDiskon));
        } else {
            $baris->diskonTidakDiketahui = true;
        }
        $baris->save();
    }

    /** Mitra tidak terdaftar: tagihan langsung terbit untuk laporan yang baru di-Accept (gagal = dicatat, bisa diterbitkan ulang dari menu Mitra Tidak Terdaftar). */
    private function terbitkanMitraLuar(LaporanKerja $laporan): void
    {
        if (! $laporan->isMitraLuar()) {
            return;
        }
        try {
            $penagihan = MitraLuarTagihan::terbitkan($laporan->refresh(), session('user_id'));
            if ($penagihan) { // pemberitahuan + tombol kirim invoice ke mitra di halaman berikutnya
                $penagihan->load(MitraLuarTagihan::RELASI_INVOICE);
                session()->flash('invoiceTerbit', [
                    'nomor' => $penagihan->nomorInvoice(),
                    'mitra' => $penagihan->mitraLuar->nama ?? 'mitra',
                    'adaWa' => MitraLuarTagihan::nomorWa($penagihan->mitraLuar->telepon ?? null) !== null,
                    'whatsapp' => MitraLuarTagihan::tautanWhatsApp($penagihan),
                    'detail' => route('mitra-luar.show', $penagihan->id),
                ]);
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Terbit tagihan mitra tidak terdaftar gagal untuk laporan ' . $laporan->id . ': ' . $e->getMessage());
        }
    }

    /** Jarak di luar batas tetapi Biaya Transport mitra kosong & tidak diisi admin: ingatkan untuk mengisi lewat Ubah tagihan. */
    private function ingatkanTransportManual(LaporanKerja $laporan): void
    {
        $kosong = $laporan->tagihan()->get()->first(fn ($t) => ! empty($t->rincian['batas_transport']['perlu_manual']));
        if ($kosong) {
            session()->flash('transportManual', ['laporan_id' => $laporan->id, 'jarak' => BatasTransport::km($kosong->rincian['batas_transport']['jarak_km'])]);
        }
    }

    /** Opsi dari form Accept yang dipakai mesin hitung tagihan. */
    private function opsiTagihan(Request $request): array
    {
        return [
            'shift' => $request->shift ?: null,
            'shift_kerja' => null, // jam normal per orang dari jadwal (ShiftOrang), bukan pilihan form
            'libur_nasional' => $request->boolean('libur_nasional'),
            'libur_form' => $request->boolean('libur_form'),
            'mobil' => $request->boolean('mobil'),
            'kendaraan' => (int) $request->kendaraan,
            'diskon' => (float) $request->diskon,
            'transport_mitra' => $request->boolean('transport_mitra'),
            'transport' => $request->boolean('transport'),
            'diskon_waktu' => (float) $request->input('diskon_waktu'),
            'transport_manual' => $request->filled('transport_manual') ? (float) $request->input('transport_manual') : null,
            'koreksi_kendaraan' => KendaraanLaporan::koreksiDariRequest($request),
            // mitra tidak terdaftar: Biaya sementara (markup & jarak dari form Accept); diabaikan untuk mitra terdaftar
            'biaya_luar' => MitraLuarTagihan::biaya(...array_values(MitraLuarTagihan::isianAdmin($request))),
        ];
    }

    /** Pratinjau rincian tagihan sebelum Accept (tidak menyimpan apa pun). */
    /**
     * Pratinjau / live update tagihan sebelum Accept (tidak menyimpan apa pun).
     * Memakai rumus yang sedang aktif: mesin baru jika diaktifkan, selain itu rumus lama.
     */
    public function pratinjau(Request $request, LaporanKerja $laporan)
    {
        if (! $laporan->ditagihkan()) { // revisi C6: tagihan hanya untuk laporan mitra (terdaftar / tidak terdaftar)
            return response()->json(['ok' => false, 'error' => 'Laporan ini bukan pekerjaan mitra, jadi tidak punya tagihan.', 'baris' => [], 'total' => 0]);
        }
        $this->validateRequest($request);
        $this->batasiOpsiTagihan($request, $laporan);
        $this->liburOtomatis($request, $laporan);
        $mesinBaru = PengaturanTagihan::mesinBaruAktif();
        $libur = $request->boolean('libur_nasional') ? HariLibur::pada($laporan->tanggal_kegiatan) : null;
        try {
            if ($mesinBaru) {
                $hasil = (new KalkulatorTagihan())->hitung($laporan, $this->opsiTagihan($request));
            } else {
                $lama = $this->hitungTagihanLama($laporan->loadMissing('teknisi', 'kendaraan'), $request);
                $baris = array_map(fn ($b) => ['nama' => $b['nama'], 'total' => round((float) $b['total'])], $lama['baris']);
                $hasil = [
                    'ok' => $lama['ok'],
                    'error' => $lama['error'],
                    'baris' => $baris,
                    'total' => array_sum(array_column($baris, 'total')),
                    'peringatan' => $lama['perjalanan']['peringatan'] ?? [],
                    'ringkasan' => [
                        'hari_libur' => $libur ? (HariLibur::JENIS[$libur->jenis] ?? $libur->jenis) . ': ' . $libur->nama : null,
                        'perjalanan' => $lama['perjalanan'] ?? null,
                    ],
                ];
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Pratinjau tagihan gagal untuk laporan ' . $laporan->id . ': ' . $e->getMessage());
            $hasil = ['ok' => false, 'error' => 'Perhitungan gagal: ' . $e->getMessage(), 'baris' => [], 'total' => 0, 'peringatan' => [], 'ringkasan' => []];
        }
        $hasil['mesin_baru_aktif'] = $mesinBaru;

        return response()->json($hasil);
    }

    /**
     * Role tanpa izin "laporan.opsi_tagihan" (mis. operator) hanya boleh Accept/Reject + memilih shift.
     * Opsi tagihan dari form diabaikan. Tagihan bisa dirapikan admin setelahnya lewat menu "Ubah tagihan".
     */
    private function batasiOpsiTagihan(Request $request, LaporanKerja $laporan): void
    {
        if (\App\Services\HakAkses::punya('laporan.opsi_tagihan')) {
            return;
        }
        foreach (['diskon', 'kendaraan', 'mobil', 'transport', 'transport_mitra', 'shift', 'koreksi_kendaraan', 'markup_luar', 'jarak_luar', 'transport_manual', 'diskon_waktu'] as $kunci) {
            $request->request->remove($kunci);
            $request->query->remove($kunci);
        }
    }

    /**
     * Hari libur selalu otomatis dari kalender Hari Libur (tidak ada lagi centang LibNas di form),
     * berlaku untuk laporan mitra seperti centang LibNas sebelumnya.
     */
    private function liburOtomatis(Request $request, LaporanKerja $laporan): void
    {
        foreach (['libur_nasional', 'libur_form'] as $kunci) {
            $request->request->remove($kunci);
            $request->query->remove($kunci);
        }
        $libur = false;
        try {
            $libur = $laporan->ditagihkan() && HariLibur::pada($laporan->tanggal_kegiatan);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Cek hari libur gagal: ' . $e->getMessage());
        }
        // libur_form = keputusan libur sudah ditentukan di sini, mesin baru tidak menebak ulang
        $request->merge(['libur_form' => '1'] + ($libur ? ['libur_nasional' => 'on'] : []));
    }

    /** Shift yang dipilih admin di form Accept (null = tanpa shift / jam normal). */
    private function shiftDipilih(Request $request): ?ShiftKerja
    {
        if (! $request->filled('shift_id')) {
            return null;
        }
        try {
            return ShiftKerja::find((int) $request->shift_id);
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function validateRequest($request) {
        $request->validate([  
            'diskon' => 'nullable|numeric|min:0|max:100',  
            'kendaraan' => 'nullable|numeric|min:0|max:10', 
            'shift_id' => 'nullable|integer|min:1',
            'jenis_pekerjaan_mitra' => ['nullable', \Illuminate\Validation\Rule::in(array_keys(LaporanKerja::JENIS_MITRA))],
            'koreksi_kendaraan' => 'nullable|array',
            'koreksi_kendaraan.*' => 'nullable|integer|exists:kendaraan,id',
            // mitra tidak terdaftar: markup & jarak tempuh lokasi diisi admin saat Accept, koreksi nama/HP
            'markup_luar' => 'nullable|numeric|min:0|max:1000',
            'jarak_luar' => 'nullable|numeric|min:0|max:1000',
            'transport_manual' => 'nullable|numeric|min:0|max:100000000',
            'diskon_waktu' => 'nullable|numeric|min:0|max:100',
            'mitra_luar_nama' => 'nullable|string|max:100',
            'mitra_luar_telepon' => 'nullable|string|max:30',
        ], [  
            'diskon.min' => 'Diskon gaji tidak boleh kurang dari 0.',  
            'diskon_waktu.*' => 'Diskon ganti waktu harus berupa angka 0 sampai 100.',
            'diskon.max' => 'Diskon gaji tidak boleh lebih dari 100.',  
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
