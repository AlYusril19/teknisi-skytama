<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\WorkOrder;
use App\Services\AlurWorkOrder;
use App\Services\PrioritasWorkOrder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

/**
 * Work order di portal teknisi.
 * - Tersedia: WO yang belum diambil → siapa saja boleh Ambil.
 * - Berjalan milik orang lain → boleh Gabung (ikut membantu).
 * - Mulai / tunda / selesai hanya oleh teknisi yang sudah ikut di WO tersebut.
 */
class TugasTeknisiController extends Controller
{
    public function index()
    {
        $userId = session('user_id');
        $dasar = fn () => WorkOrder::with(['jenis', 'pelanggan', 'penugasan']);

        // urutan: urgen → gangguan massal (peringkat blok) → diutamakan → prioritas → urutan masuk
        $tersedia = PrioritasWorkOrder::urutkan($dasar()->where('status', 'baru')->whereDoesntHave('penugasan'))->get();
        $saya = $dasar()->untukTeknisi($userId)->whereIn('status', WorkOrder::AKTIF)
            ->orderByRaw("FIELD(status, 'dikerjakan', 'ditugaskan', 'tertunda', 'baru')")->orderByRaw('jadwal IS NULL, jadwal')->get();
        $lain = PrioritasWorkOrder::urutkan($dasar()->whereIn('status', ['ditugaskan', 'dikerjakan', 'tertunda'])
            ->whereDoesntHave('penugasan', fn ($q) => $q->where('user_id', $userId)))->get();
        $selesai = $dasar()->untukTeknisi($userId)->whereIn('status', ['selesai', 'dibatalkan'])->orderByDesc('updated_at')->limit(20)->get();
        $nama = User::whereIn('id', $lain->flatMap(fn ($w) => $w->penugasan->pluck('user_id'))->unique())->pluck('name', 'id');
        // WO teknisi lain yang sedang minta bantuan (24 jam terakhir) tampil paling atas
        $butuhBantuan = $lain->isEmpty() ? collect() : \App\Models\WorkOrderLog::whereIn('work_order_id', $lain->pluck('id'))
            ->where('aksi', 'minta_bantuan')->where('created_at', '>=', now()->subDay())
            ->orderBy('id')->get()->keyBy('work_order_id');
        $lain = $lain->sortBy(fn ($w) => $butuhBantuan->has($w->id) ? 0 : 1)->values();

        return view('teknisi.tugas_index', compact('tersedia', 'saya', 'lain', 'selesai', 'nama', 'butuhBantuan'));
    }

    public function show(WorkOrder $workOrder)
    {
        $workOrder->load(['jenis', 'penugasan', 'log', 'laporan', 'pelanggan', 'tiket']);
        try {
            $workOrder->load('jadwalUlang');
        } catch (\Throwable $e) {
            $workOrder->setRelation('jadwalUlang', collect()); // tabel belum dimigrasi
        }
        $ikut = $workOrder->ditugaskanKe(session('user_id'));
        // WO yang masih berjalan boleh dilihat semua teknisi (untuk diambil / gabung); yang sudah selesai hanya pesertanya
        abort_unless($ikut || in_array($workOrder->status, WorkOrder::AKTIF, true), 404);
        $nama = User::whereIn('id', $workOrder->penugasan->pluck('user_id'))->pluck('name', 'id');

        // garansi & catatan disiplin (aman bila tabel belum dimigrasi)
        $catatan = collect();
        $garansiDari = null;
        if (\App\Services\DisiplinWorkOrder::siap()) {
            $uid = (int) session('user_id');
            $catatan = \App\Models\WorkOrderCatatan::with('workOrder', 'user')
                ->where(fn ($q) => $q->where(fn ($x) => $x->where('work_order_id', $workOrder->id)->where('user_id', $uid))
                    ->orWhere(fn ($x) => $x->where('jenis', 'garansi')->where('referensi_wo_id', $workOrder->id)))
                ->orderBy('id')->get();
            $garansiDari = $workOrder->garansi_dari_id ? WorkOrder::with('penugasan.user', 'jenis')->find($workOrder->garansi_dari_id) : null;
        }

        $mintaBantuan = AlurWorkOrder::permintaanBantuan($workOrder);
        // calon teknisi yang bisa diminta membantu (di luar tim); daftar ringan dari cermin user
        $calonBantuan = $ikut && in_array($workOrder->status, AlurWorkOrder::BERJALAN, true)
            ? User::aktif()->whereIn('role', ['staff', 'magang'])->whereNotIn('id', $workOrder->penugasan->pluck('user_id'))->orderBy('name')->pluck('name', 'id')
            : collect();

        return view('teknisi.tugas_show', ['wo' => $workOrder, 'nama' => $nama, 'ikut' => $ikut, 'catatan' => $catatan, 'garansiDari' => $garansiDari,
            'mintaBantuan' => $mintaBantuan, 'calonBantuan' => $calonBantuan,
            // null = saklar mati / bukan tim / WO tidak berjalan
            'barangWo' => $ikut && \App\Services\BarangWorkOrder::aktif() && \App\Services\BarangWorkOrder::bisaDicatat($workOrder) ? \App\Services\BarangWorkOrder::semua($workOrder) : null]);
    }

    public function ambil(WorkOrder $workOrder)
    {
        try {
            AlurWorkOrder::ambil($workOrder, (int) session('user_id'));
        } catch (InvalidArgumentException $e) {
            return redirect()->route('tugas.show', $workOrder->id)->with('error', $e->getMessage());
        }

        return redirect()->route('tugas.show', $workOrder->id)->with('success', 'Work order ' . $workOrder->nomor . ' Anda ambil. Tekan "Mulai kerjakan" saat tiba di lokasi.');
    }

    /** Tim WO meminta teknisi lain bergabung membantu (kabari teknisi terpilih / semua + admin). */
    public function mintaBantuan(Request $request, WorkOrder $workOrder)
    {
        $data = $request->validate([
            'kendala' => 'required|string|min:5|max:500',
            'diminta' => 'nullable|array',
            'diminta.*' => 'integer',
        ], ['kendala.required' => 'Tulis kendalanya, mis. tiang perlu dipanjat 2 orang.', 'kendala.min' => 'Tulis kendalanya lebih jelas.']);
        try {
            $jumlah = AlurWorkOrder::mintaBantuan($workOrder, (int) session('user_id'), $data['diminta'] ?? [], trim($data['kendala']));
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Permintaan bantuan terkirim ke ' . ($jumlah ? $jumlah . ' teknisi' : 'admin') . ($jumlah ? ' dan admin' : '') . '. Teknisi yang bisa akan bergabung lewat tombol Gabung.');
    }

    public function gabung(WorkOrder $workOrder)
    {
        try {
            AlurWorkOrder::gabung($workOrder, (int) session('user_id'));
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('tugas.show', $workOrder->id)->with('success', 'Anda ikut di ' . $workOrder->nomor . '.');
    }

    /** Pelanggan tidak di rumah: jadwal ulang dengan alasan + foto bukti (wajib). Tidak mengurangi KPI tepat jadwal. */
    public function jadwalUlang(Request $request, WorkOrder $workOrder)
    {
        $workOrder->load('penugasan');
        abort_unless($workOrder->ditugaskanKe(session('user_id')), 404);
        $data = $request->validate([
            'alasan' => 'required|string|max:500',
            'jadwal_baru' => 'required|date|after:now',
            'foto' => 'required|image|mimes:jpeg,png,jpg,webp|max:5120', // webp: hasil kompres di browser
        ], [
            'foto.required' => 'Foto bukti wajib (mis. foto depan rumah pelanggan).',
            'jadwal_baru.after' => 'Jadwal baru harus di masa depan.',
        ], ['jadwal_baru' => 'jadwal baru']);

        $maks = (int) \App\Services\Kpi\PengaturanKpi::get('kpi_maks_jadwal_ulang');
        if (\App\Models\WorkOrderJadwalUlang::where('work_order_id', $workOrder->id)->count() >= $maks) {
            return back()->withInput()->with('error', 'Batas jadwal ulang oleh teknisi (' . $maks . ' kali) sudah tercapai. Hubungi admin untuk mengubah jadwal.');
        }
        $path = $this->simpanFotoKompres($request->file('foto'), 'jadwal_ulang');
        try {
            AlurWorkOrder::jadwalUlang($workOrder, $data['alasan'], $path, Carbon::parse($data['jadwal_baru']));
        } catch (InvalidArgumentException $e) {
            try {
                Storage::disk('public')->delete($path);
            } catch (\Throwable $x) {
                Log::info('Hapus foto jadwal ulang gagal: ' . $x->getMessage());
            }

            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('tugas.show', $workOrder->id)->with('success', 'Dijadwalkan ulang ke ' . Carbon::parse($data['jadwal_baru'])->format('d-m-Y H:i')
            . '. Admin sudah dikabari. Tekan "Mulai kerjakan" saat kembali ke lokasi.');
    }

    /**
     * Simpan foto bukti (jadwal ulang, garansi, pengecualian) setelah dikompres server seperti foto aksi:
     * maks 1280 px WebP, EXIF dibuang. Gagal kompres = disimpan asli seperti dulu agar aksi tidak gagal.
     */
    private function simpanFotoKompres(\Illuminate\Http\UploadedFile $file, string $folder): string
    {
        try {
            $hasil = \App\Services\KompresFoto::kompres($file);
            $path = $folder . '/' . \Illuminate\Support\Str::random(40) . '.' . $hasil['ext'];
            Storage::disk('public')->put($path, $hasil['biner']);

            return $path;
        } catch (\Throwable $e) {
            Log::info('Kompres foto ' . $folder . ' gagal, disimpan asli: ' . $e->getMessage());

            return $file->store($folder, 'public');
        }
    }

    /** Simpan foto (sudah dikompres server, maks 1280 px WebP) ke log aksi teknisi terakhir di WO ini. */
    private function simpanFotoLog(WorkOrder $wo, string $aksi, array $berkas): ?string
    {
        try {
            if (! \Illuminate\Support\Facades\Schema::hasColumn('work_order_log', 'foto')) {
                return null;
            }
            $log = \App\Models\WorkOrderLog::where('work_order_id', $wo->id)->where('aksi', $aksi)
                ->where('user_id', session('user_id'))->latest('id')->first();
            if (! $log) {
                return null;
            }
            $path = [];
            foreach (array_slice($berkas, 0, \App\Models\WorkOrderLog::FOTO_MAKS) as $f) {
                $hasil = \App\Services\KompresFoto::kompres($f);
                $p = 'work_order/' . now()->format('Y/m') . '/' . $wo->id . '-' . \Illuminate\Support\Str::random(16) . '.' . $hasil['ext'];
                \Illuminate\Support\Facades\Storage::disk('public')->put($p, $hasil['biner']);
                $path[] = $p;
            }
            if ($path) {
                $log->update(['foto' => array_merge($log->foto ?? [], $path)]);
            }

            return null;
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Foto aksi WO #' . $wo->id . ' gagal disimpan: ' . $e->getMessage());

            return 'Status tersimpan, tetapi foto gagal disimpan: ' . ($e instanceof \InvalidArgumentException ? $e->getMessage() : 'lampirkan lewat laporan kerja.');
        }
    }

    /** Teknisi mengajukan pengecualian atas catatan disiplin / garansi (alasan + bukti). */
    public function ajukanCatatan(Request $request, \App\Models\WorkOrderCatatan $catatan)
    {
        abort_unless(\App\Services\DisiplinWorkOrder::bolehAjukan($catatan, (int) session('user_id')), 403);
        $data = $request->validate([
            'alasan' => 'required|string|min:10|max:1000',
            'penyebab' => ['nullable', Rule::in(array_keys(\App\Models\WorkOrderCatatan::PENYEBAB))],
            'bukti' => 'nullable|image|max:8192',
        ], [], ['bukti' => 'foto bukti']);
        $path = $request->hasFile('bukti') ? $this->simpanFotoKompres($request->file('bukti'), 'bukti_kpi') : null;
        try {
            \App\Services\DisiplinWorkOrder::ajukan($catatan, $data['alasan'], $path, $data['penyebab'] ?? null);
        } catch (InvalidArgumentException $e) {
            if ($path) {
                \Illuminate\Support\Facades\Storage::disk('public')->delete($path);
            }

            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Pengecualian diajukan; menunggu keputusan admin.');
    }

    public function aksi(Request $request, WorkOrder $workOrder)
    {
        $workOrder->load('penugasan');
        abort_unless($workOrder->ditugaskanKe(session('user_id')), 404);
        $data = $request->validate([
            'aksi' => ['required', Rule::in(array_keys(AlurWorkOrder::AKSI_TEKNISI))],
            'catatan' => 'nullable|string|max:2000',
            'lat' => 'nullable|numeric|between:-90,90',
            'lng' => 'nullable|numeric|between:-180,180',
            'akurasi' => 'nullable|numeric|min:0',
            'garansi_penyebab' => ['nullable', Rule::in(array_keys(\App\Models\WorkOrderCatatan::PENYEBAB))],
            'garansi_alasan' => 'nullable|string|max:1000',
            'garansi_bukti' => 'nullable|image|max:8192',
            'jeda_alasan' => ['nullable', Rule::in(array_keys(\App\Services\JedaLaporan::ALASAN))],
            'jeda_catatan' => 'nullable|string|max:250',
            'foto' => 'nullable|array|max:' . \App\Models\WorkOrderLog::FOTO_MAKS,
            'foto.*' => 'image|max:8192',
        ], [], ['garansi_bukti' => 'foto bukti penyebab', 'foto' => 'foto', 'foto.*' => 'foto']);

        if ($data['aksi'] === 'proses' && (blank($data['catatan'] ?? null) || ! $request->hasFile('foto'))) {
            return back()->withInput()->with('error', 'Masih dalam proses: tulis sudah sampai mana dan lampirkan minimal 1 foto.');
        }

        // barang belum dicatat siapa pun: teknisi harus menyatakan memang tidak memakai barang
        $tanpaBarang = $data['aksi'] === 'selesai' && $workOrder->status === 'dikerjakan' && filled($data['catatan'] ?? null)
            && \App\Services\BarangWorkOrder::aktif() && ! \App\Services\BarangWorkOrder::sudahDicatat($workOrder);
        if ($tanpaBarang && ! $request->boolean('tanpa_barang')) {
            return back()->withInput()->with('error', 'Belum ada barang yang dicatat. Catat barangnya, atau tekan Selesai lagi dan pilih "Tidak pakai barang".');
        }

        // WO dalam masa garansi: penyebab kendala berulang wajib diisi saat Selesai
        $isiGaransi = $data['aksi'] === 'selesai' && $workOrder->garansi_dari_id && \App\Services\DisiplinWorkOrder::siap()
            && \App\Models\WorkOrderCatatan::where('jenis', 'garansi')->where('referensi_wo_id', $workOrder->id)->exists();
        $buktiPath = null;
        if ($isiGaransi) {
            $p = $data['garansi_penyebab'] ?? null;
            if (! $p) {
                return back()->withInput()->with('error', 'WO ini keluhan berulang (masa garansi): pilih penyebab kendala sebelum Selesai.');
            }
            if ($p !== 'kelalaian' && (mb_strlen(trim((string) ($data['garansi_alasan'] ?? ''))) < 10 || ! $request->hasFile('garansi_bukti'))) {
                return back()->withInput()->with('error', 'Penyebab selain kelalaian wajib alasan jelas (min. 10 huruf) dan foto bukti.');
            }
            if ($request->hasFile('garansi_bukti')) {
                $buktiPath = $this->simpanFotoKompres($request->file('garansi_bukti'), 'bukti_kpi');
            }
        }

        // break: catatannya sendiri, bukan catatan hasil kerja yang mungkin sudah diketik
        $jeda = $data['aksi'] === 'tunda' && \App\Services\ProgresWorkOrder::aktif() ? $data['jeda_alasan'] ?? null : null;
        try {
            AlurWorkOrder::aksiTeknisi($workOrder, $data['aksi'], $jeda ? $data['jeda_catatan'] ?? null : $data['catatan'] ?? null, $jeda);
        } catch (InvalidArgumentException $e) {
            if ($buktiPath) {
                \Illuminate\Support\Facades\Storage::disk('public')->delete($buktiPath);
            }

            return back()->withInput()->with('error', $e->getMessage());
        }

        if ($tanpaBarang) {
            AlurWorkOrder::catat($workOrder, 'barang', null, null, 'Tidak pakai barang (dinyatakan saat Selesai).');
        }

        // foto dari kamera ikut tercatat di riwayat aksi ini (dikompres; gagal simpan foto tidak membatalkan aksi)
        $fotoGagal = $request->hasFile('foto') ? $this->simpanFotoLog($workOrder, $data['aksi'], $request->file('foto')) : null;
        if ($data['aksi'] === 'selesai') {
            \App\Services\LaporanDariWorkOrder::salinFoto($workOrder->fresh()); // foto Selesai baru tersimpan setelah draf dibuat
        }

        // disiplin: lokasi GPS, status sekaligus, penyebab garansi. Gagal di sini tidak membatalkan aksi.
        $peringatan = [];
        try {
            $wo = $workOrder->fresh();
            if (in_array($data['aksi'], ['mulai', 'selesai'], true)) {
                $peringatan[] = \App\Services\DisiplinWorkOrder::periksaLokasi($wo, $data['aksi'], $data['lat'] ?? null, $data['lng'] ?? null, $data['akurasi'] ?? null);
            }
            if ($data['aksi'] === 'selesai') {
                $peringatan[] = \App\Services\DisiplinWorkOrder::periksaSekaligus($wo);
                if ($isiGaransi) {
                    \App\Services\DisiplinWorkOrder::isiPenyebab($wo, $data['garansi_penyebab'], $data['garansi_alasan'] ?? null, $buktiPath);
                }
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Disiplin aksi WO gagal: ' . $e->getMessage());
        }
        $peringatan[] = $fotoGagal;
        $peringatan = array_values(array_filter($peringatan));
        if ($peringatan) {
            session()->flash('warning', implode(' ', $peringatan));
        }
        $pesan = [
            'mulai' => 'Pekerjaan dimulai.',
            'tunda' => $jeda ? 'Break dimulai. Tekan "Lanjutkan kerja" saat mulai bekerja lagi.' : 'Pekerjaan ditunda.',
            'proses' => 'Ditandai masih dalam proses. Batas waktunya dihitung ulang dari sekarang.',
            'selesai' => 'Pekerjaan selesai. Lanjutkan dengan membuat laporan kerja.',
        ][$data['aksi']];
        if ($data['aksi'] === 'selesai' && $workOrder->fresh()->laporan_kerja_id) {
            $pesan = 'Pekerjaan selesai. Draf laporan kerja sudah dibuat: periksa, lengkapi barang/foto, lalu kirim.';
        }

        return redirect()->route('tugas.show', $workOrder->id)->with('success', $pesan);
    }
}
