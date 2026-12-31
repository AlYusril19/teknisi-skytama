<?php

namespace App\Http\Controllers;

use App\Models\Kendaraan;
use App\Models\Reimburse;
use App\Services\KendaraanLaporan;
use App\Services\KomentarReimburse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * Reimburse BBM yang diajukan teknisi sendiri (menu "Reimburse BBM"):
 * teknisi membeli bensin dengan uang sendiri untuk kendaraan kantor (kendaraan pribadi diklaim admin dari laporannya),
 * mengunggah foto struk, lalu admin menyetujui / menolak (dengan alasan) di menu Reimburse admin.
 */
class ReimburseSayaController extends Controller
{
    public function index(Request $request)
    {
        $userId = (string) session('user_id');
        $reimburse = Reimburse::with(['kendaraan', 'laporan', 'pencairan'])
            ->where('user_id', $userId)
            ->when(array_key_exists((string) $request->status, Reimburse::STATUS), fn ($q) => $q->where('status', $request->status))
            ->latest('id')
            ->paginate(15)
            ->withQueryString();
        $belumDibaca = KomentarReimburse::belumDibaca($reimburse->pluck('id')->all());
        $rekap = Reimburse::where('user_id', $userId)
            ->selectRaw('status, count(*) as jumlah, sum(coalesce(nominal_disetujui, nominal)) as total')
            ->groupBy('status')->get()->keyBy('status');
        $kendaraans = $this->kendaraanPilihan();

        return view('teknisi.reimburse_saya', compact('reimburse', 'belumDibaca', 'rekap', 'kendaraans'));
    }

    public function store(Request $request)
    {
        $data = $this->validasi($request, true);
        $r = Reimburse::create([
            'laporan_id' => null,
            'user_id' => (string) session('user_id'),
            'kendaraan_id' => $data['kendaraan_id'],
            'jenis' => 'bbm',
            'tanggal_beli' => $data['tanggal_beli'],
            'nominal' => $data['nominal'],
            'keterangan' => $data['keterangan'] ?? null,
            'foto_nota' => KendaraanLaporan::kompresGambar($request->file('foto_nota'), 'nota_reimburse'),
            'status' => 'diajukan',
        ]);
        KomentarReimburse::kabari($r->load('kendaraan'), '⛽ Pengajuan reimburse BBM baru', $r->keterangan);

        return redirect()->route('reimburse-saya.index')->with('success', 'Pengajuan reimburse dikirim. Admin akan memeriksa struk Anda.');
    }

    /** Perbaiki pengajuan (mis. setelah ditolak): status kembali "diajukan". */
    public function update(Request $request, Reimburse $reimburse)
    {
        if ($tolak = $this->tolakUbah($reimburse)) {
            return $tolak;
        }
        $data = $this->validasi($request, false, $reimburse);
        $ubah = [
            'kendaraan_id' => $data['kendaraan_id'],
            'tanggal_beli' => $data['tanggal_beli'],
            'nominal' => $data['nominal'],
            'keterangan' => $data['keterangan'] ?? null,
            'status' => 'diajukan',
            'nominal_disetujui' => null,
            'diproses_oleh' => null,
            'diproses_pada' => null,
        ];
        if ($request->hasFile('foto_nota')) {
            $ubah['foto_nota'] = KendaraanLaporan::kompresGambar($request->file('foto_nota'), 'nota_reimburse');
            if ($reimburse->foto_nota) {
                Storage::disk('public')->delete($reimburse->foto_nota);
            }
        }
        $ditolak = $reimburse->status === 'ditolak';
        $reimburse->update($ubah);
        if ($ditolak) {
            KomentarReimburse::tambah($reimburse, 'Pengajuan sudah diperbaiki dan diajukan ulang.');
        }
        KomentarReimburse::kabari($reimburse->load('kendaraan'), '🔁 Reimburse BBM diperbarui', $reimburse->keterangan);

        return redirect()->route('reimburse-saya.index')->with('success', 'Pengajuan diperbarui dan menunggu pemeriksaan admin.');
    }

    public function destroy(Reimburse $reimburse)
    {
        if ($tolak = $this->tolakUbah($reimburse)) {
            return $tolak;
        }
        if ($reimburse->foto_nota) {
            Storage::disk('public')->delete($reimburse->foto_nota);
        }
        $reimburse->load('kendaraan');
        $reimburse->delete();
        // jejak hapus: notifikasi lama yang menunjuk pengajuan ini akan menerangkan "sudah dihapus oleh ..."
        KomentarReimburse::catatTerhapus($reimburse);
        KomentarReimburse::kabari($reimburse, '🗑 Reimburse BBM dihapus', 'Pengajuan ini dihapus oleh teknisi yang mengajukan.');

        return redirect()->route('reimburse-saya.index')->with('success', 'Pengajuan reimburse dihapus.');
    }

    /** null = boleh diubah; selain itu redirect berisi pesan penolakan. */
    private function tolakUbah(Reimburse $r)
    {
        abort_unless((string) $r->user_id === (string) session('user_id'), 403);
        if (! $r->mandiri()) {
            return redirect()->route('reimburse-saya.index')->with('error', 'Reimburse ini berasal dari laporan kerja; ubah lewat laporannya.');
        }
        if (! $r->bolehDiubahPemilik()) {
            return redirect()->route('reimburse-saya.index')->with('error', 'Reimburse sudah disetujui admin, tidak bisa diubah.');
        }

        return null;
    }

    private function validasi(Request $request, bool $baru, ?Reimburse $lama = null): array
    {
        // pengajuan lama yang memakai kendaraan pribadi tetap bisa diperbaiki
        $kendaraanIds = $this->kendaraanPilihan()->pluck('id')->push($lama?->kendaraan_id)->filter()->all();

        return $request->validate([
            'kendaraan_id' => ['required', 'integer', \Illuminate\Validation\Rule::in($kendaraanIds)],
            'tanggal_beli' => 'required|date|before_or_equal:today|after_or_equal:' . now()->subDays(60)->toDateString(),
            'nominal' => 'required|numeric|min:1000|max:' . KendaraanLaporan::MAKS_REIMBURSE,
            'keterangan' => 'nullable|string|max:255',
            'foto_nota' => ($baru ? 'required' : 'nullable') . '|file|mimes:jpg,jpeg,png,webp|max:10240',
        ], [
            'kendaraan_id.required' => 'Pilih kendaraan yang diisi bensin.',
            'kendaraan_id.in' => 'Pilih kendaraan kantor yang masih aktif.',
            'tanggal_beli.before_or_equal' => 'Tanggal beli tidak boleh setelah hari ini.',
            'tanggal_beli.after_or_equal' => 'Struk lebih dari 60 hari tidak bisa diajukan.',
            'nominal.min' => 'Nominal minimal Rp1.000.',
            'nominal.max' => 'Nominal terlalu besar.',
            'foto_nota.required' => 'Foto struk wajib diunggah.',
            'foto_nota.mimes' => 'Foto struk harus berupa gambar (jpg, png, webp).',
            'foto_nota.max' => 'Foto struk maksimal 10MB.',
        ]);
    }

    private function kendaraanPilihan()
    {
        return Kendaraan::where('aktif', true)->where(fn ($q) => $q->where('kepemilikan', '!=', 'pribadi')->orWhereNull('kepemilikan'))->orderBy('nama')->get();
    }
}
