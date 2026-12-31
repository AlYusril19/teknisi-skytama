<?php

namespace App\Http\Controllers;

use App\Models\JenisPekerjaan;
use App\Models\Tiket;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderPelanggan;
use App\Services\AlurWorkOrder;
use App\Services\Audit;
use App\Services\PrioritasWorkOrder;
use App\Services\Billing\BillingClient;
use App\Services\Billing\BillingTidakTersedia;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

/**
 * Work order di panel admin. Admin cukup menulis pekerjaannya; teknisi siapa saja yang mengambil.
 * Sasaran: satu/lebih pelanggan, satu desa (gangguan massal), atau tanpa pelanggan.
 */
class WorkOrderController extends Controller
{
    private const MAKS_PELANGGAN = 50;

    public function __construct(private BillingClient $billing)
    {
    }

    public function index(Request $request)
    {
        $request->validate([
            'status' => ['nullable', Rule::in(array_merge(array_keys(WorkOrder::STATUS), ['aktif', 'semua', 'berjalan', 'ajuan']))],
            'jenis' => 'nullable|integer',
            'teknisi' => 'nullable|integer',
            'q' => 'nullable|string|max:100',
        ]);
        $status = $request->input('status', 'aktif');

        $wo = PrioritasWorkOrder::urutkan(WorkOrder::with(['jenis', 'penugasan', 'pelanggan'])
            ->when($status === 'aktif', fn ($q) => $q->whereIn('status', WorkOrder::AKTIF))
            ->when($status === 'berjalan', fn ($q) => $q->whereIn('status', ['ditugaskan', 'dikerjakan'])) // C6: kartu Beranda Kerja
            ->when($status === 'ajuan', fn ($q) => \App\Services\PengajuanWo::siap() ? $q->where('pengajuan', \App\Services\PengajuanWo::MENUNGGU) : $q->whereRaw('1 = 0'))
            ->when(isset(WorkOrder::STATUS[$status]), fn ($q) => $q->where('status', $status))
            ->when($request->filled('jenis'), fn ($q) => $q->where('jenis_pekerjaan_id', $request->integer('jenis')))
            ->when($request->filled('teknisi'), fn ($q) => $q->untukTeknisi($request->integer('teknisi')))
            ->when($request->filled('q'), function ($q) use ($request) {
                $kata = '%' . $request->input('q') . '%';
                $q->where(fn ($w) => $w->where('nomor', 'like', $kata)->orWhere('desa', 'like', $kata)->orWhere('alamat', 'like', $kata)
                    ->orWhereHas('pelanggan', fn ($p) => $p->where('snapshot->nama', 'like', $kata)->orWhere('snapshot->kode', 'like', $kata)));
            })
            ->orderByRaw("FIELD(status, 'baru', 'tertunda', 'ditugaskan', 'dikerjakan', 'selesai', 'dibatalkan')"))
            ->paginate(25)->withQueryString();

        $rekap = WorkOrder::selectRaw('status, count(*) as jumlah')->groupBy('status')->pluck('jumlah', 'status');
        $nama = $this->namaUser($wo->getCollection()->flatMap(fn ($w) => $w->penugasan->pluck('user_id')));

        return view('admin.fsm.work_order_index', [
            'wo' => $wo, 'rekap' => $rekap, 'status' => $status, 'nama' => $nama,
            // kartu urutan gangguan massal hanya di daftar tanpa saringan
            'blok' => ($request->filled('q') || $request->filled('jenis') || $request->filled('teknisi'))
                ? collect() : PrioritasWorkOrder::peringkatBlok(),
            'menungguSaran' => WorkOrder::where('saran_prioritas', 'menunggu')->whereIn('status', WorkOrder::AKTIF)->count(),
            'jenis' => JenisPekerjaan::orderBy('urutan')->get(),
            'teknisi' => $this->daftarTeknisi(),
            // jumlah tiket aktif tertaut, untuk teks konfirmasi tombol Close
            'tiketAktif' => Tiket::whereIn('work_order_id', $wo->getCollection()->pluck('id'))->whereIn('status', Tiket::AKTIF)
                ->selectRaw('work_order_id, COUNT(*) as n')->groupBy('work_order_id')->pluck('n', 'work_order_id'),
        ]);
    }

    public function create(Request $request)
    {
        $desa = [];
        $desaGalat = null;
        if ($this->billing->siap()) {
            try {
                $desa = $this->billing->daftarDesa();
            } catch (BillingTidakTersedia $e) {
                $desaGalat = $e->getMessage();
            }
        }
        $dipilih = collect((array) $request->input('tiket', []))->map(fn ($v) => (int) $v)->filter()->all();
        $tiket = Tiket::where('status', 'terbuka')->orderByDesc('id')->limit(200)->get();
        $awal = $tiket->whereIn('id', $dipilih);

        return view('admin.fsm.work_order_create', [
            'jenis' => JenisPekerjaan::aktif()->orderBy('urutan')->get(),
            'billingSiap' => $this->billing->siap(),
            'wajibBilling' => \App\Services\WajibPelangganBilling::berlaku($this->billing),
            'desa' => $desa,
            'desaGalat' => $desaGalat,
            'tiket' => $tiket,
            'tiketDipilih' => $dipilih,
            'deskripsiAwal' => $awal->map(fn ($t) => (Tiket::KATEGORI[$t->kategori] ?? $t->kategori) . ': ' . $t->keluhan)->implode("\n"),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'jenis_pekerjaan_id' => ['required', Rule::exists('jenis_pekerjaan', 'id')->where('aktif', true)],
            'prioritas' => ['required', Rule::in(array_keys(WorkOrder::PRIORITAS))],
            'cakupan' => ['required', Rule::in(array_keys(WorkOrder::CAKUPAN))],
            'jadwal' => 'nullable|date',
            'deskripsi' => 'required|string|max:2000',
            'alamat' => 'nullable|string|max:255',
            'titik' => ['nullable', 'string', 'max:500', function ($a, $v, $gagal) { if (trim((string) $v) !== '' && ! \App\Services\DisiplinWorkOrder::bacaTitik($v)) { $gagal('Titik lokasi tidak dikenali. Tempel koordinat "-7.12345, 112.12345" atau tautan Google Maps yang berisi koordinat.'); } }],
            'pelanggan_kode' => 'nullable|array|max:' . self::MAKS_PELANGGAN,
            'pelanggan_kode.*' => 'string|max:40',
            'manual' => 'nullable|array|max:20',
            'manual.*.nama' => 'required|string|max:150',
            'manual.*.telepon' => 'nullable|string|max:30',
            'manual.*.alamat' => 'required|string|max:255',
            'desa' => 'nullable|required_if:cakupan,desa|string|max:150',
            'tiket_ids' => 'nullable|array',
            'tiket_ids.*' => 'integer',
        ], [
            'desa.required_if' => 'Pilih desa yang terdampak.',
            'manual.*.nama.required' => 'Nama pelanggan (isi manual) wajib diisi.',
            'manual.*.alamat.required' => 'Alamat pelanggan (isi manual) wajib diisi.',
            'pelanggan_kode.max' => 'Maksimal ' . self::MAKS_PELANGGAN . ' pelanggan per work order. Untuk gangguan lebih luas, pilih sasaran desa.',
        ]);
        $wajibBilling = \App\Services\WajibPelangganBilling::berlaku($this->billing);
        if ($wajibBilling && $data['cakupan'] === 'pelanggan' && ! empty($data['manual'])) {
            return back()->withInput()->with('error', 'Pelanggan wajib dipilih dari Billing (pelanggan isi manual dimatikan di Pengaturan).');
        }
        $jenis = JenisPekerjaan::find($data['jenis_pekerjaan_id']);
        $cakupan = $data['cakupan'];
        $tiket = Tiket::whereIn('id', $data['tiket_ids'] ?? [])->where('status', 'terbuka')->get();

        // --- kumpulkan pelanggan (diverifikasi ulang ke Billing di server) ---
        $pelanggan = collect();
        $desa = null;
        $jumlahDesa = null;
        if ($cakupan === 'pelanggan') {
            foreach (array_unique($data['pelanggan_kode'] ?? []) as $kode) {
                try {
                    $p = $this->billing->pelanggan($kode);
                } catch (BillingTidakTersedia $e) {
                    return back()->withInput()->with('error', $e->getMessage() . ($wajibBilling
                        ? ' Coba lagi beberapa saat. Bila Billing lama tidak bisa dihubungi, admin bisa mematikan sementara "Wajib pelanggan Billing" di Pengaturan.'
                        : ' Tambahkan pelanggan lewat "isi manual" untuk tetap membuat work order.'));
                }
                if (! $p) {
                    return back()->withInput()->with('error', 'Pelanggan ' . $kode . ' tidak ditemukan di Billing.');
                }
                $pelanggan->put('b' . $p['id'], ['billing_customer_id' => $p['id'], 'snapshot' => BillingClient::snapshot($p), 'manual' => false]);
            }
            // pelanggan dari tiket yang ditautkan ikut masuk (pakai data saat tiket dibuat)
            foreach ($tiket as $t) {
                $kunci = $t->billing_customer_id ? 'b' . $t->billing_customer_id : 't' . $t->id;
                if ($t->pelanggan && ! $pelanggan->has($kunci)) {
                    $pelanggan->put($kunci, ['billing_customer_id' => $t->billing_customer_id, 'snapshot' => $t->pelanggan, 'manual' => $t->pelanggan_manual]);
                }
            }
            foreach ($data['manual'] ?? [] as $i => $m) {
                $pelanggan->put('m' . $i, ['billing_customer_id' => null, 'manual' => true, 'snapshot' => [
                    'nama' => $m['nama'], 'telepon' => $m['telepon'] ?? null, 'alamat' => $m['alamat'], 'kode' => null,
                    'diambil_at' => now()->toIso8601String(),
                ]]);
            }
            if ($pelanggan->count() > self::MAKS_PELANGGAN) {
                return back()->withInput()->with('error', 'Maksimal ' . self::MAKS_PELANGGAN . ' pelanggan per work order. Untuk gangguan lebih luas, pilih sasaran desa.');
            }
            if ($pelanggan->isEmpty() && $jenis->perlu_pelanggan) {
                return back()->withInput()->with('error', 'Jenis "' . $jenis->nama . '" wajib memilih minimal satu pelanggan, atau pilih sasaran desa.');
            }
        } elseif ($cakupan === 'desa') {
            $desa = trim($data['desa']);
            try {
                $cocok = collect($this->billing->daftarDesa())->first(fn ($d) => mb_strtolower($d['nama']) === mb_strtolower($desa));
                $desa = $cocok['nama'] ?? $desa;
                $jumlahDesa = $cocok['jumlah'] ?? null;
            } catch (BillingTidakTersedia $e) {
                // Billing mati: nama desa diketik admin tetap dipakai
            }
        } elseif ($jenis->perlu_pelanggan) {
            return back()->withInput()->with('error', 'Jenis "' . $jenis->nama . '" wajib punya sasaran pelanggan atau desa.');
        }

        $wo = DB::transaction(function () use ($data, $cakupan, $desa, $jumlahDesa, $pelanggan, $tiket) {
            $wo = WorkOrder::create([
                'nomor' => AlurWorkOrder::nomorBaru(),
                'jenis_pekerjaan_id' => $data['jenis_pekerjaan_id'],
                'prioritas' => $data['prioritas'],
                'cakupan' => $cakupan,
                'desa' => $desa,
                'jumlah_pelanggan_desa' => $jumlahDesa,
                'alamat' => $data['alamat'] ?? null,
                'lat' => \App\Services\DisiplinWorkOrder::bacaTitik($data['titik'] ?? null)[0] ?? null,
                'lng' => \App\Services\DisiplinWorkOrder::bacaTitik($data['titik'] ?? null)[1] ?? null,
                'deskripsi' => $data['deskripsi'],
                'jadwal' => $data['jadwal'] ?? null,
                'status' => 'baru',
                'dibuat_oleh' => session('user_id'),
            ]);
            foreach ($pelanggan as $p) {
                WorkOrderPelanggan::create($p + ['work_order_id' => $wo->id]);
            }
            Tiket::whereIn('id', $tiket->pluck('id'))->update(['status' => 'diproses', 'work_order_id' => $wo->id, 'updated_at' => now()]);

            $info = [];
            if ($pelanggan->contains('manual', true)) {
                $info[] = 'ada pelanggan isi manual (belum terverifikasi Billing)';
            }
            if ($tiket->isNotEmpty()) {
                $info[] = 'tiket: ' . $tiket->pluck('nomor')->implode(', ');
            }
            AlurWorkOrder::catat($wo, 'buat', null, 'baru', $info ? ucfirst(implode('; ', $info)) : null);

            return $wo;
        });
        PrioritasWorkOrder::hitung($wo); // rating Billing, terdampak, massal/urgen, saran (aman bila Billing mati)
        // gangguan jaringan pelanggan ini = sudah ditindak (data KPI operator)
        \App\Services\PantauJaringan::tautkanKode($wo->pelanggan()->get()->map(fn ($p) => $p->snapshot['kode'] ?? null)->all(), 'work_order', null, $wo->id);
        Audit::catat('work_order.buat', $wo, null, $wo->nomor . ' dibuat');
        AlurWorkOrder::umumkan($wo);

        return redirect()->route('work-order.show', $wo->id)->with('success', 'Work order ' . $wo->nomor . ' dibuat dan diumumkan ke teknisi.');
    }

    public function show(WorkOrder $workOrder)
    {
        $workOrder->load(['jenis', 'penugasan', 'log', 'laporan', 'pelanggan', 'tiket']);
        try {
            $workOrder->load('jadwalUlang');
        } catch (\Throwable $e) {
            $workOrder->setRelation('jadwalUlang', collect()); // tabel belum dimigrasi
        }

        return view('admin.fsm.work_order_show', [
            'wo' => $workOrder,
            'nama' => $this->namaUser($workOrder->penugasan->pluck('user_id')->push($workOrder->pengingat_jeda_oleh)->filter()),
            'teknisi' => $this->daftarTeknisi(),
            'mintaBantuan' => AlurWorkOrder::permintaanBantuan($workOrder),
            'tiketTerbuka' => in_array($workOrder->status, WorkOrder::AKTIF, true)
                ? Tiket::where('status', 'terbuka')->orderByDesc('id')->limit(200)->get() : collect(),
        ]);
    }

    /** Ubah jadwal, prioritas, keterangan, alamat (selama masih berjalan). */
    public function update(Request $request, WorkOrder $workOrder)
    {
        if (! in_array($workOrder->status, WorkOrder::AKTIF, true)) {
            return back()->with('error', 'Work order yang sudah selesai / dibatalkan tidak bisa diubah.');
        }
        $data = $request->validate([
            'prioritas' => ['required', Rule::in(array_keys(WorkOrder::PRIORITAS))],
            'jadwal' => 'nullable|date',
            'deskripsi' => 'required|string|max:2000',
            'alamat' => 'nullable|string|max:255',
            'titik' => ['nullable', 'string', 'max:500', function ($a, $v, $gagal) { if (trim((string) $v) !== '' && ! \App\Services\DisiplinWorkOrder::bacaTitik($v)) { $gagal('Titik lokasi tidak dikenali. Tempel koordinat "-7.12345, 112.12345" atau tautan Google Maps yang berisi koordinat.'); } }],
        ]);
        $titik = \App\Services\DisiplinWorkOrder::bacaTitik($data['titik'] ?? null);
        unset($data['titik']);
        $workOrder->fill($data + ['jadwal' => null, 'alamat' => null]);
        if ($request->has('titik')) {
            $workOrder->lat = $titik[0] ?? null;
            $workOrder->lng = $titik[1] ?? null;
        }
        [$sebelum, $sesudah] = Audit::perubahan($workOrder);
        if (! $sesudah) {
            return back()->with('success', 'Tidak ada perubahan.');
        }
        $workOrder->save();
        AlurWorkOrder::catat($workOrder, 'ubah', $workOrder->status, $workOrder->status, 'Diubah: ' . implode(', ', array_keys($sesudah)));
        Audit::catat('work_order.ubah', $workOrder, null, $workOrder->nomor . ' diubah', $sebelum, $sesudah);

        return back()->with('success', 'Work order diperbarui.');
    }

    /** Admin menolak jadwal ulang teknisi (pelanggan tidak di rumah) yang dinilai tidak sesuai. */
    public function tolakJadwalUlang(Request $request, \App\Models\WorkOrderJadwalUlang $jadwalUlang)
    {
        $data = $request->validate(['catatan' => 'required|string|max:500'], ['catatan.required' => 'Tulis alasan penolakan.']);
        try {
            AlurWorkOrder::tolakJadwalUlang($jadwalUlang, $data['catatan']);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Jadwal ulang ditolak. Teknisi sudah dikabari.');
    }

    /** Tautkan tiket terbuka ke WO yang sedang berjalan (gangguan massal: keluhan baru masuk belakangan). */
    public function tautkanTiket(Request $request, WorkOrder $workOrder)
    {
        $data = $request->validate(['tiket_ids' => 'required|array|min:1', 'tiket_ids.*' => 'integer'], ['tiket_ids.required' => 'Pilih minimal satu tiket.']);
        try {
            $tiket = AlurWorkOrder::tautkanTiket($workOrder, $data['tiket_ids']);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $tiket->count() . ' tiket ditautkan.');
    }

    /** Admin menerima / menolak saran "utamakan pelanggan rating tinggi". */
    public function saran(Request $request, WorkOrder $workOrder)
    {
        $data = $request->validate(['keputusan' => ['required', Rule::in(['terima', 'tolak'])]]);
        try {
            PrioritasWorkOrder::putuskan($workOrder, $data['keputusan'] === 'terima');
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $data['keputusan'] === 'terima'
            ? 'Work order diutamakan: tampil paling atas di daftar teknisi (setelah gangguan massal).'
            : 'Saran ditolak: work order mengikuti urutan masuk.');
    }

    public function tugaskan(Request $request, WorkOrder $workOrder)
    {
        $teknisiSah = $this->daftarTeknisi()->pluck('id')->all();
        $data = $request->validate([
            'teknisi_utama' => ['required', 'integer', Rule::in($teknisiSah)],
            'pendamping' => 'nullable|array',
            'pendamping.*' => ['integer', Rule::in($teknisiSah)],
            'catatan' => 'nullable|string|max:255',
        ], ['teknisi_utama.in' => 'Teknisi tidak ditemukan / tidak aktif.']);

        try {
            AlurWorkOrder::tugaskan($workOrder, (int) $data['teknisi_utama'], $data['pendamping'] ?? [], $data['catatan'] ?? null);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Teknisi ditugaskan.');
    }

    /** Perintah gabung: tambah teknisi ke WO yang sedang berjalan tanpa mengganti tim yang ada. */
    public function tambahTim(Request $request, WorkOrder $workOrder)
    {
        $teknisiSah = $this->daftarTeknisi()->pluck('id')->all();
        $data = $request->validate([
            'tambahan' => 'required|array|min:1',
            'tambahan.*' => ['integer', Rule::in($teknisiSah)],
            'catatan' => 'nullable|string|max:255',
        ], ['tambahan.required' => 'Pilih minimal satu teknisi.', 'tambahan.*.in' => 'Teknisi tidak ditemukan / tidak aktif.']);
        try {
            $baru = AlurWorkOrder::tambahTim($workOrder, $data['tambahan'], $data['catatan'] ?? null);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with($baru ? 'success' : 'error', $baru
            ? count($baru) . ' teknisi ditambahkan ke tim dan dikabari via Telegram.'
            : 'Teknisi yang dipilih sudah ada di tim.');
    }

    /** Yang mengerjakan bukan yang mengambil: ganti satu orang di tim, juga setelah WO selesai (GantiTeknisi). */
    public function gantiTeknisi(Request $request, WorkOrder $workOrder)
    {
        $data = $request->validate([
            'dari' => 'required|integer',
            'ke' => ['required', 'integer', Rule::in($this->daftarTeknisi()->pluck('id')->all())],
            'alasan' => 'required|string|min:5|max:255',
        ], ['ke.required' => 'Pilih teknisi pengganti.', 'ke.in' => 'Teknisi tidak ditemukan / tidak aktif.', 'alasan.required' => 'Tulis alasan pergantian.',
            'alasan.min' => 'Tulis alasan yang lebih jelas.']);
        try {
            $periksa = \App\Services\GantiTeknisi::ganti($workOrder, (int) $data['dari'], (int) $data['ke'], $data['alasan']);
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Teknisi diganti dan keduanya dikabari.' . ($periksa ? ' Periksa: ' . implode('; ', $periksa) . '.' : ''));
    }

    /** Admin menandai WO selesai (kendala sudah terselesaikan). Dipakai dari daftar & halaman detail. */
    public function selesaikan(Request $request, WorkOrder $workOrder)
    {
        $data = $request->validate(['catatan' => 'required|string|max:2000'], ['catatan.required' => 'Tulis catatan penyelesaian.']);
        try {
            AlurWorkOrder::selesaikanAdmin($workOrder, $data['catatan']);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $workOrder->nomor . ' ditandai selesai. Tiket tertaut ikut selesai; teknisi diminta melengkapi laporan kerja.');
    }

    public function batalkan(Request $request, WorkOrder $workOrder)
    {
        $data = $request->validate(['alasan' => 'required|string|max:255'], ['alasan.required' => 'Tulis alasan pembatalan.']);
        try {
            AlurWorkOrder::batalkan($workOrder, $data['alasan']);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Work order dibatalkan.');
    }

    /** Jeda pengingat "WO belum diambil" untuk WO ini (durasi menit / jam + alasan). */
    public function jedaPengingat(Request $request, WorkOrder $workOrder)
    {
        $data = $request->validate([
            'lama' => 'required|integer|min:1|max:1440',
            'satuan' => 'required|in:menit,jam',
            'alasan' => 'required|string|max:255',
        ], ['alasan.required' => 'Tulis alasan jeda pengingat.']);
        if ($workOrder->status !== 'baru' || $workOrder->penugasan()->exists()) {
            return back()->with('error', 'Pengingat hanya untuk work order baru yang belum diambil teknisi.');
        }
        $menit = (int) $data['lama'] * ($data['satuan'] === 'jam' ? 60 : 1);
        if ($menit > 72 * 60) {
            return back()->withErrors(['lama' => 'Jeda paling lama 72 jam.'])->withInput();
        }
        \App\Services\PengingatWorkOrder::jeda($workOrder, $menit, trim($data['alasan']));

        return back()->with('success', 'Pengingat dijeda ' . \App\Services\PengingatWorkOrder::durasi($menit) . '.');
    }

    public function lanjutkanPengingat(WorkOrder $workOrder)
    {
        \App\Services\PengingatWorkOrder::lanjutkan($workOrder);

        return back()->with('success', 'Jeda pengingat dihentikan.');
    }

    /** JSON daftar desa Billing (untuk form). */
    public function desa()
    {
        try {
            return response()->json(['ok' => true, 'data' => $this->billing->daftarDesa()]);
        } catch (BillingTidakTersedia $e) {
            return response()->json(['ok' => false, 'pesan' => $e->getMessage(), 'data' => []], 503);
        }
    }

    /**
     * Teknisi & helper aktif dari Gudang (sumber yang sama dengan form laporan).
     * Jika Gudang tidak bisa dihubungi, pakai cermin user lokal.
     */
    private function daftarTeknisi()
    {
        static $cache = null;
        if ($cache !== null) {
            return $cache;
        }
        $hasil = collect();
        try {
            foreach (['/api/get-teknisi/0' => 'Teknisi', '/api/get-helper/0' => 'Helper'] as $ep => $peran) {
                $res = \ApiResponse::get($ep);
                if ($res->successful() && is_array($res->json())) {
                    foreach ($res->json() as $u) {
                        if (isset($u['id'], $u['name'])) {
                            $hasil->push(['id' => (int) $u['id'], 'nama' => $u['name'], 'peran' => $peran]);
                        }
                    }
                }
            }
        } catch (\Throwable $e) {
            $hasil = collect();
        }
        if ($hasil->isEmpty()) {
            $hasil = User::aktif()->whereIn('role', ['staff', 'magang'])
                ->orderBy('name')->get()
                ->map(fn ($u) => ['id' => (int) $u->id, 'nama' => $u->name, 'peran' => $u->role === 'magang' ? 'Helper' : 'Teknisi']);
        }

        return $cache = $hasil->unique('id')->sortBy([['peran', 'desc'], ['nama', 'asc']])->values();
    }

    private function namaUser($ids)
    {
        $ids = collect($ids)->unique()->filter()->values();

        return $ids->isEmpty() ? collect() : User::whereIn('id', $ids)->pluck('name', 'id');
    }
}
