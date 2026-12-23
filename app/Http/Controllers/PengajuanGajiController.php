<?php

namespace App\Http\Controllers;

use App\Services\PersetujuanGaji;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Putusan superadmin / owner atas pengajuan perubahan gaji. Aturan: PersetujuanGaji. */
class PengajuanGajiController extends Controller
{
    public function setujui(int $pengajuan)
    {
        $this->hanyaPemutus();

        return $this->jalankan(function () use ($pengajuan) {
            PersetujuanGaji::setujui($pengajuan);

            return 'Pengajuan disetujui dan gaji sudah diperbarui.';
        });
    }

    public function tolak(Request $request, int $pengajuan)
    {
        $this->hanyaPemutus();

        return $this->jalankan(function () use ($request, $pengajuan) {
            $data = $request->validate(['catatan' => 'required|string|max:255'], ['catatan.required' => 'Alasan penolakan wajib diisi.']);
            PersetujuanGaji::tolak($pengajuan, $data['catatan']);

            return 'Pengajuan ditolak. Gaji tidak berubah.';
        });
    }

    public function tarik(int $pengajuan)
    {
        return $this->jalankan(function () use ($pengajuan) {
            PersetujuanGaji::tarik($pengajuan);

            return 'Pengajuan ditarik.';
        });
    }

    private function hanyaPemutus(): void
    {
        abort_unless(PersetujuanGaji::pemutus(), 403, 'Hanya superadmin / owner yang bisa memutuskan.');
    }

    private function jalankan(callable $aksi)
    {
        try {
            return back()->with('success', $aksi());
        } catch (ValidationException $e) {
            return back()->with('error', $e->validator->errors()->first());
        }
    }
}
