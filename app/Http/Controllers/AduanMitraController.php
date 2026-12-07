<?php

namespace App\Http\Controllers;

use App\Models\AduanMitra;
use App\Models\LaporanKerja;
use App\Models\Penagihan;
use App\Models\Teknisi;
use App\Models\User;
use App\Services\AlurWorkOrder;
use App\Services\Audit;
use App\Services\Kpi\HitungKpi;
use App\Services\PrioritasWorkOrder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

/**
 * Aduan kejanggalan dari mitra (hitungan tagihan / pekerjaan teknisi).
 * Mitra mengajukan; admin (izin penagihan) memeriksa lalu memutuskan siapa yang salah.
 * Aduan yang diterima masuk pengurangan KPI pelanggar (teknisi atau operator) pada bulan diputuskan.
 */
class AduanMitraController extends Controller
{
    // ---------------- portal mitra ----------------

    public function mitraIndex(Request $request)
    {
        $pelanggan = $this->pelangganMitra();

        return view('mitra.aduan_index', [
            'aduan' => AduanMitra::with('penagihan:id,tanggal_tagihan', 'laporan:id,tanggal_kegiatan,jenis_kegiatan')
                ->where('mitra_id', session('user_id'))->orderByDesc('id')->paginate(20),
            'penagihan' => Penagihan::whereIn('customer_id', $pelanggan)->orderByDesc('tanggal_tagihan')->limit(50)->get(),
            'laporan' => LaporanKerja::whereIn('customer_id', $pelanggan)->where('status', 'selesai')->orderByDesc('tanggal_kegiatan')->limit(100)->get(),
            'pilihPenagihan' => (int) $request->query('penagihan'),
            'pilihLaporan' => (int) $request->query('laporan'),
        ]);
    }

    public function mitraStore(Request $request)
    {
        $data = $request->validate([
            'penagihan_id' => 'nullable|integer',
            'laporan_kerja_id' => 'nullable|integer',
            'kategori' => ['required', Rule::in(array_keys(AduanMitra::KATEGORI))],
            'dugaan' => ['required', Rule::in(array_keys(AduanMitra::DUGAAN))],
            'isi' => 'required|string|min:10|max:3000',
        ], ['isi.min' => 'Jelaskan kejanggalannya (minimal 10 huruf).']);
        if (empty($data['penagihan_id']) && empty($data['laporan_kerja_id'])) {
            return back()->withInput()->with('error', 'Pilih tagihan atau laporan kerja yang dianggap janggal.');
        }
        // hanya tagihan / laporan milik pelanggan mitra ini
        $pelanggan = $this->pelangganMitra();
        if (! empty($data['penagihan_id']) && ! Penagihan::whereKey($data['penagihan_id'])->whereIn('customer_id', $pelanggan)->exists()) {
            return back()->withInput()->with('error', 'Tagihan tidak ditemukan.');
        }
        if (! empty($data['laporan_kerja_id']) && ! LaporanKerja::whereKey($data['laporan_kerja_id'])->whereIn('customer_id', $pelanggan)->exists()) {
            return back()->withInput()->with('error', 'Laporan kerja tidak ditemukan.');
        }

        $aduan = DB::transaction(fn () => AduanMitra::create($data + [
            'nomor' => AlurWorkOrder::nomorBaru('ADU', AduanMitra::class),
            'mitra_id' => session('user_id'),
            'mitra_nama' => session('user_name'),
            'status' => 'baru',
        ]));
        Audit::catat('aduan.buat', $aduan, null, $aduan->nomor . ' · ' . AduanMitra::KATEGORI[$aduan->kategori]);
        try {
            PrioritasWorkOrder::kirimKeAdmin("📣 Aduan kejanggalan dari mitra {$aduan->mitra_nama}\n{$aduan->nomor} · " . AduanMitra::KATEGORI[$aduan->kategori]
                . ' (' . AduanMitra::DUGAAN[$aduan->dugaan] . ")\n" . \Illuminate\Support\Str::limit($aduan->isi, 200) . "\n" . route('aduan.show', $aduan->id));
        } catch (\Throwable $e) {
            Log::info('Notifikasi aduan gagal: ' . $e->getMessage());
        }

        return redirect()->route('aduan-mitra.index')->with('success', 'Aduan ' . $aduan->nomor . ' terkirim. Admin akan memeriksa dan memberi jawaban.');
    }

    private function pelangganMitra()
    {
        try {
            return collect(getCustomerId(session('user_id')))->filter()->values()->all();
        } catch (\Throwable $e) {
            return [];
        }
    }

    // ---------------- panel admin ----------------

    public function index(Request $request)
    {
        $tab = $request->query('tab', 'terbuka');

        return view('admin.aduan_index', [
            'aduan' => AduanMitra::query()
                ->when($tab === 'terbuka', fn ($q) => $q->whereIn('status', ['baru', 'diproses']))
                ->when(in_array($tab, ['diterima', 'ditolak'], true), fn ($q) => $q->where('status', $tab))
                ->orderByRaw("FIELD(status, 'baru', 'diproses', 'diterima', 'ditolak')")->orderByDesc('id')
                ->paginate(25)->withQueryString(),
            'tab' => $tab,
            'jumlahTerbuka' => AduanMitra::whereIn('status', ['baru', 'diproses'])->count(),
        ]);
    }

    public function show(AduanMitra $aduan)
    {
        $aduan->load('penagihan.laporan_kerja', 'laporan');

        return view('admin.aduan_show', ['aduan' => $aduan, 'calon' => $this->calonPelanggar($aduan)]);
    }

    public function proses(AduanMitra $aduan)
    {
        if ($aduan->status !== 'baru') {
            return back()->with('error', 'Aduan sudah diproses.');
        }
        $aduan->update(['status' => 'diproses']);
        Audit::catat('aduan.proses', $aduan, null, $aduan->nomor . ' sedang diperiksa');
        $this->kabariMitra($aduan, "Aduan {$aduan->nomor} sedang diperiksa admin.");

        return back()->with('success', 'Status aduan: sedang diperiksa.');
    }

    public function putuskan(Request $request, AduanMitra $aduan)
    {
        if (! $aduan->terbuka()) {
            return back()->with('error', 'Aduan sudah diputuskan.');
        }
        $data = $request->validate([
            'keputusan' => 'required|in:diterima,ditolak',
            'keputusan_catatan' => 'required|string|max:2000',
            'pelanggar_id' => 'nullable|required_if:keputusan,diterima|integer',
        ], [
            'keputusan_catatan.required' => 'Tulis hasil pemeriksaan (akan dibaca mitra).',
            'pelanggar_id.required_if' => 'Pilih siapa yang bersalah.',
        ]);
        $pelanggar = null;
        if ($data['keputusan'] === 'diterima') {
            $pelanggar = User::aktif()->where('role', '!=', 'mitra')->find($data['pelanggar_id']);
            if (! $pelanggar) {
                return back()->withInput()->with('error', 'Pengguna yang dipilih tidak ditemukan atau akunnya nonaktif.');
            }
            if ((int) $pelanggar->id === (int) session('user_id')) {
                return back()->withInput()->with('error', 'Aduan tentang kesalahan Anda sendiri harus diputuskan admin lain.');
            }
        }
        $kelompok = $pelanggar ? (in_array($pelanggar->role, ['staff', 'magang', 'helper', 'teknisi'], true) ? 'teknisi' : 'operator') : null;
        $aduan->update([
            'status' => $data['keputusan'],
            'keputusan_catatan' => $data['keputusan_catatan'],
            'pelanggar_id' => $pelanggar?->id,
            'pelanggar_nama' => $pelanggar?->name,
            'pelanggar_kelompok' => $kelompok,
            'diputuskan_oleh' => session('user_id'),
            'diputuskan_at' => now(),
        ]);
        Audit::catat('aduan.' . $data['keputusan'], $aduan, null, $aduan->nomor . ($pelanggar ? ' · kesalahan ' . $pelanggar->name : ' ditolak') . ': ' . $data['keputusan_catatan']);

        $this->kabariMitra($aduan, "Aduan {$aduan->nomor} " . ($data['keputusan'] === 'diterima' ? 'DITERIMA' : 'ditolak') . ".\n" . $data['keputusan_catatan']);
        if ($pelanggar) {
            HitungKpi::kabari($pelanggar->id, "Aduan mitra {$aduan->nomor} dinyatakan kesalahan Anda dan masuk pengurangan KPI bulan ini.\n"
                . AduanMitra::KATEGORI[$aduan->kategori] . ': ' . $data['keputusan_catatan']);
        }

        return back()->with('success', 'Aduan ' . ($data['keputusan'] === 'diterima' ? 'diterima: masuk pengurangan KPI ' . $pelanggar->name : 'ditolak') . '. Mitra sudah dikabari.');
    }

    /** Calon pelanggar: teknisi laporan, admin pembuat tagihan, lalu semua pengguna panel admin. */
    private function calonPelanggar(AduanMitra $aduan): array
    {
        $laporan = collect([$aduan->laporan])->filter()->merge($aduan->penagihan?->laporan_kerja ?? []);
        $teknisi = $laporan->pluck('user_id')->merge(Teknisi::whereIn('laporan_id', $laporan->pluck('id'))->pluck('teknisi_id'))->unique()->filter();
        $admin = collect([$aduan->penagihan?->user_id])->filter();
        $users = User::aktif()->where('role', '!=', 'mitra')->orderBy('name')->get(['id', 'name', 'role']);

        return [
            'teknisi' => $users->whereIn('id', $teknisi)->values(),
            'pembuat_tagihan' => $users->whereIn('id', $admin)->values(),
            'semua' => $users,
        ];
    }

    private function kabariMitra(AduanMitra $aduan, string $pesan): void
    {
        HitungKpi::kabari($aduan->mitra_id, $pesan . "\n" . route('aduan-mitra.index'));
    }
}
