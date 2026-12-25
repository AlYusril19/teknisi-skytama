<?php

namespace App\Http\Controllers;

use App\Models\PencairanReimburse;
use App\Models\RekeningBank;
use App\Models\User;
use App\Services\PencairanReimburseLayanan;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

/**
 * Menu "Pencairan Reimburse" (admin berizin reimburse): draf per teknisi dari reimburse disetujui yang belum dicairkan,
 * tandai dicairkan (transfer / tunai), tandai sudah dibayar sebelumnya, dan batalkan pencairan.
 */
class PencairanReimburseController extends Controller
{
    public function index(Request $request)
    {
        $periode = $this->periode($request->input('periode'));
        $draf = PencairanReimburseLayanan::draf();
        $pencairan = PencairanReimburse::with('rekeningSumber', 'kas')->where('periode', $periode)->latest('id')->get();
        $nama = User::whereIn('id', $draf->keys()->merge($pencairan->pluck('user_id'))->unique())->pluck('name', 'id');

        return view('admin.pencairan_reimburse_index', [
            'periode' => $periode,
            'draf' => $draf,
            'pencairan' => $pencairan,
            'nama' => $nama,
            'rekeningSumber' => RekeningBank::aktif()->urut()->get(),
        ]);
    }

    public function cairkan(Request $request)
    {
        $data = $request->validate([
            'user_id' => 'required|integer',
            'periode' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'reimburse_ids' => 'required|array|min:1',
            'reimburse_ids.*' => 'integer',
            'metode' => ['required', Rule::in(array_keys(PencairanReimburse::METODE))],
            // setiap uang keluar punya sumber; "sudah dibayar sebelumnya" bukan uang keluar baru
            'rekening_sumber_id' => ['required_if:metode,transfer', 'nullable', Rule::exists('rekening_bank', 'id')->where('aktif', true)],
            'kas_id' => ['required_if:metode,tunai', 'nullable', Rule::exists('kas_tunai', 'id')->where('aktif', true)],
            'tanggal_bayar' => ['required', 'date', 'before_or_equal:today', function ($kolom, $nilai, $gagal) use ($request) {
                $jam = $request->input('metode') === 'transfer' ? strtotime((string) $request->input('waktu_transfer')) : false;
                if ($jam && date('Y-m-d', $jam) !== date('Y-m-d', strtotime((string) $nilai))) {
                    $gagal('Tanggal bayar harus sama dengan tanggal di waktu transfer.');
                }
            }],
            'nomor_referensi' => 'nullable|string|max:64',
            'waktu_transfer' => 'nullable|date|before_or_equal:' . now()->addDay()->toDateString(),
            'catatan' => [Rule::requiredIf(fn () => $request->input('metode') === 'sudah_dibayar'), 'nullable', 'string', 'max:255'],
            'bukti' => 'nullable|file|mimes:jpg,jpeg,png,webp,gif,heic,heif|max:5120',
        ], [
            'catatan.required' => 'Tulis keterangan kapan / bagaimana reimburse ini dibayar sebelumnya.',
            'waktu_transfer.before_or_equal' => 'Waktu transfer tidak boleh di masa depan.',
            'rekening_sumber_id.required_if' => 'Pilih rekening yang dipakai mentransfer.',
            'kas_id.required_if' => 'Pilih kas yang dipakai membayar.',
            'tanggal_bayar.required' => 'Isi tanggal bayar.',
            'tanggal_bayar.before_or_equal' => 'Tanggal bayar tidak boleh setelah hari ini.',
        ]);

        try {
            $p = PencairanReimburseLayanan::cairkan((int) $data['user_id'], $data['periode'], $data['reimburse_ids'], $data, $request->file('bukti'));
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        // dicairkan dari halaman Klaim per Teknisi: kembali ke halaman teknisi itu
        $tujuan = $request->input('kembali') === 'teknisi'
            ? redirect()->route('reimburse-admin.teknisi.show', (int) $data['user_id'])
            : redirect()->route('pencairan-reimburse.index', ['periode' => $data['periode']]);

        return $tujuan
            ->with('success', ($p->metode === 'sudah_dibayar' ? 'Ditandai sudah dibayar: ' : 'Dicairkan: ') . formatRupiah($p->total) . '.');
    }

    public function batal(Request $request, PencairanReimburse $pencairan)
    {
        $data = $request->validate(['alasan_batal' => 'required|string|max:255'], ['alasan_batal.required' => 'Isi alasan pembatalan.']);
        try {
            PencairanReimburseLayanan::batalkan($pencairan, $data['alasan_batal']);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Pencairan dibatalkan. Reimburse-nya kembali ke draf.');
    }

    private function periode(?string $periode): string
    {
        return $periode && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $periode) ? $periode : now()->format('Y-m');
    }
}
