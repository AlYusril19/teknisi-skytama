<?php

namespace App\Http\Controllers;

use App\Models\LaporanKerja;
use App\Models\Tagihan;
use App\Models\UserApi;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Ubah tagihan laporan setelah di-approve (mis. operator yang Accept, admin yang merapikan diskon/transport).
 * Hanya selama laporan belum masuk penagihan, supaya invoice yang sudah dibuat tidak berubah diam-diam.
 */
class TagihanLaporanController extends Controller
{
    public function edit(LaporanKerja $laporan)
    {
        if ($pesan = $this->terkunci($laporan)) {
            return redirect()->route('laporan-admin.index')->with('error', $pesan);
        }
        $laporan->load('tagihan', 'teknisi');
        $laporan->user = UserApi::getUserById($laporan->user_id);

        return view('admin.admin_tagihan_laporan_edit', compact('laporan'));
    }

    public function update(Request $request, LaporanKerja $laporan)
    {
        if ($pesan = $this->terkunci($laporan)) {
            return redirect()->route('laporan-admin.index')->with('error', $pesan);
        }

        $request->validate([
            'baris' => 'nullable|array',
            'baris.*.id' => 'nullable|integer',
            'baris.*.nama_biaya' => 'required_unless:baris.*.hapus,1|nullable|string|max:255',
            'baris.*.total_biaya' => 'required_unless:baris.*.hapus,1|nullable|numeric|min:0|max:1000000000',
            'baris.*.hapus' => 'nullable|boolean',
            'diskon' => 'nullable|numeric|min:0|max:100',
        ], [], [
            'baris.*.nama_biaya' => 'nama biaya',
            'baris.*.total_biaya' => 'jumlah',
        ]);

        $sebelum = $laporan->tagihan()->get(['id', 'nama_biaya', 'total_biaya'])->toArray();
        $catatan = ['diubah_manual' => true, 'oleh' => session('user_name'), 'oleh_id' => session('user_id'), 'pada' => now()->toDateTimeString()];

        DB::transaction(function () use ($request, $laporan, $catatan) {
            foreach ($request->input('baris', []) as $b) {
                $tagihan = ! empty($b['id']) ? Tagihan::where('laporan_id', $laporan->id)->find($b['id']) : null;

                if (! empty($b['hapus'])) {
                    $tagihan?->delete();
                    continue;
                }
                if ($tagihan) {
                    $berubah = $tagihan->nama_biaya !== $b['nama_biaya'] || (float) $tagihan->total_biaya !== (float) $b['total_biaya'];
                    if ($berubah) {
                        $totalBaru = round((float) $b['total_biaya']);
                        $tagihan->update([
                            'nama_biaya' => $b['nama_biaya'],
                            'total_biaya' => $totalBaru,
                            'rincian' => array_merge($tagihan->rincian ?? [], ['manual' => $catatan + ['sebelum' => ['nama' => $tagihan->nama_biaya, 'total' => (float) $tagihan->total_biaya]]]),
                        ] + \App\Services\DiskonTagihan::kolomUbahManual($tagihan, $totalBaru, $laporan->diskon));
                    }
                } elseif (($b['nama_biaya'] ?? '') !== '') {
                    Tagihan::create([
                        'laporan_id' => $laporan->id,
                        'nama_biaya' => $b['nama_biaya'],
                        'total_biaya' => round((float) $b['total_biaya']),
                        'rincian' => ['manual' => $catatan + ['baris_baru' => true]],
                    ]);
                }
            }

            if ($request->filled('diskon') || $laporan->diskon !== null) {
                $laporan->update(['diskon' => $request->filled('diskon') ? $request->diskon : null]);
            }
        });

        Log::info('Tagihan laporan diubah manual', [
            'laporan_id' => $laporan->id,
            'oleh' => session('user_id'),
            'sebelum' => $sebelum,
            'sesudah' => $laporan->tagihan()->get(['id', 'nama_biaya', 'total_biaya'])->toArray(),
        ]);

        return redirect()->route('tagihan-laporan.edit', $laporan->id)->with('success', 'Tagihan laporan berhasil diperbarui.');
    }

    private function terkunci(LaporanKerja $laporan): ?string
    {
        if (! $laporan->ditagihkan()) {
            return 'Laporan ini bukan pekerjaan mitra, jadi tidak punya tagihan.';
        }
        if ($laporan->status !== 'selesai') {
            return 'Tagihan baru bisa diubah setelah laporan di-approve.';
        }
        if ($laporan->penagihan_id && $laporan->isMitraLuar()
            && ! \App\Models\Pembayaran::where('penagihan_id', $laporan->penagihan_id)->where('status', '!=', 'cancel')->exists()) {
            return null; // mitra tidak terdaftar: tagihan per laporan boleh dirapikan selama belum ada pembayaran
        }
        if ($laporan->penagihan_id) {
            return 'Laporan sudah masuk penagihan. Hapus penagihannya dulu jika tagihan perlu diubah.';
        }

        return null;
    }
}
