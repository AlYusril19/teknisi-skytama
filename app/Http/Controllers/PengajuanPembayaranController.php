<?php

namespace App\Http\Controllers;

use App\Models\Pembayaran;
use App\Models\PengajuanPembayaran;
use App\Services\PersetujuanPembayaran;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Edit pembayaran lewat pengajuan, dan putusan superadmin. Aturan: PersetujuanPembayaran. */
class PengajuanPembayaranController extends Controller
{
    public function edit(Request $request, int $pembayaran)
    {
        $pembayaran = Pembayaran::findOrFail($pembayaran);
        abort_unless(PersetujuanPembayaran::aktif(), 404);
        abort_unless(PersetujuanPembayaran::bolehKelola($pembayaran), 403);

        return $this->jalankan(function () use ($request, $pembayaran) {
            $batasTanggal = max(now()->toDateString(), (string) $pembayaran->tanggal_bayar);
            $data = Validator::make($request->all(), [
                'jumlah_dibayar' => 'required|integer|min:1',
                'tanggal_bayar' => 'required|date|before_or_equal:' . $batasTanggal,
                'metode' => 'nullable|in:' . implode(',', array_keys(Pembayaran::METODE)),
                'bank_id' => ['nullable', Rule::exists('rekening_bank', 'id')],
                'nama_pengirim' => 'nullable|string|max:100',
                'alasan' => 'required|string|max:255',
            ] + Pembayaran::aturanPengirim(), Pembayaran::pesanPengirim() + [
                'alasan.required' => 'Alasan perubahan wajib diisi.',
                'tanggal_bayar.before_or_equal' => 'Tanggal bayar tidak boleh setelah hari ini.',
            ])->validate();

            return PersetujuanPembayaran::edit($pembayaran, $data, $data['alasan']);
        });
    }

    public function setujui(int $pengajuan)
    {
        abort_unless(PersetujuanPembayaran::superadmin(), 403, 'Hanya superadmin yang bisa memutuskan.');

        return $this->jalankan(function () use ($pengajuan) {
            PersetujuanPembayaran::setujui(PengajuanPembayaran::findOrFail($pengajuan));

            return 'Pengajuan disetujui dan data pembayaran sudah diperbarui.';
        });
    }

    public function tolak(Request $request, int $pengajuan)
    {
        abort_unless(PersetujuanPembayaran::superadmin(), 403, 'Hanya superadmin yang bisa memutuskan.');

        return $this->jalankan(function () use ($request, $pengajuan) {
            $data = Validator::make($request->all(), ['catatan' => 'required|string|max:255'], ['catatan.required' => 'Alasan penolakan wajib diisi.'])->validate();
            PersetujuanPembayaran::tolak(PengajuanPembayaran::findOrFail($pengajuan), $data['catatan']);

            return 'Pengajuan ditolak. Data pembayaran tidak berubah.';
        });
    }

    public function tarik(int $pengajuan)
    {
        return $this->jalankan(function () use ($pengajuan) {
            PersetujuanPembayaran::tarik(PengajuanPembayaran::findOrFail($pengajuan));

            return 'Pengajuan ditarik.';
        });
    }

    /** Galat aturan ditampilkan sebagai pesan error halaman (modal tidak menampilkan error per kolom). */
    private function jalankan(callable $aksi)
    {
        try {
            return back()->with('success', $aksi());
        } catch (ValidationException $e) {
            return back()->with('error', $e->validator->errors()->first());
        }
    }
}
