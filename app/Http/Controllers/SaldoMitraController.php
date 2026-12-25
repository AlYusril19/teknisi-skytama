<?php

namespace App\Http\Controllers;

use App\Models\Pembayaran;
use App\Models\Penagihan;
use App\Models\PencairanSaldo;
use App\Models\RekeningBank;
use App\Models\SaldoMitra;
use App\Services\PersetujuanPembayaran;
use App\Services\SaldoMitraLayanan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Menu "Saldo Mitra" (izin pembayaran; mitra tidak terdaftar: izin penagihan). Aturan: SaldoMitraLayanan. */
class SaldoMitraController extends Controller
{
    /** Saklar mati = semua halaman menu ini tidak ada. */
    public function callAction($method, $parameters)
    {
        abort_unless(SaldoMitraLayanan::aktif(), 404);

        return parent::callAction($method, $parameters);
    }

    public function index()
    {
        $boleh = fn ($q) => $q->unless(punyaIzin('pembayaran'), fn ($q) => $q->whereNull('customer_id'))->unless(punyaIzin('penagihan'), fn ($q) => $q->whereNotNull('customer_id'));

        return view('admin.saldo_mitra_index', [
            'daftar' => $boleh(SaldoMitra::query())->orderByDesc('saldo')->orderBy('nama')->get(),
            'proses' => PencairanSaldo::with('saldoMitra')->whereHas('saldoMitra', $boleh)->whereIn('status', ['menunggu', 'disetujui'])->oldest('id')->get(),
        ]);
    }

    public function show(Request $request, SaldoMitra $saldo)
    {
        $this->izin($saldo);
        $kembalikan = SaldoMitraLayanan::bisaDikembalikan($saldo);

        return view('admin.saldo_mitra_show', [
            'saldo' => $saldo,
            'pencairan' => $saldo->pencairan()->with('rekeningSumber', 'kas')->latest('id')->limit(50)->get(),
            'riwayat' => SaldoMitraLayanan::riwayat($saldo),
            'kembalikan' => $kembalikan,
            'pilihan' => $kembalikan->firstWhere('id', (int) $request->query('kembali')),
            'rekening' => RekeningBank::aktif()->urut()->get(),
            'superadmin' => PersetujuanPembayaran::superadmin(),
        ]);
    }

    public function pindahkan(Request $request, int $pembayaran)
    {
        $pembayaran = Pembayaran::findOrFail($pembayaran);
        abort_unless(PersetujuanPembayaran::bolehKelola($pembayaran), 403);

        return $this->jalankan(function () use ($request, $pembayaran) {
            $d = $this->validasi($request, ['jumlah' => 'required|integer|min:1', 'alasan' => 'required|string|max:255']);
            SaldoMitraLayanan::pindahkan($pembayaran, (int) $d['jumlah'], $d['alasan']);

            return formatRupiah($d['jumlah']) . ' dipindah ke saldo mitra. Status tagihan sudah dihitung ulang.';
        });
    }

    public function bayarTagihan(Request $request, int $penagihan)
    {
        $penagihan = Penagihan::findOrFail($penagihan);
        abort_unless(punyaIzin($penagihan->customer_id ? 'pembayaran' : 'penagihan'), 403);

        return $this->jalankan(function () use ($request, $penagihan) {
            $d = $this->validasi($request, ['jumlah' => 'required|integer|min:1', 'kunci_kirim' => 'nullable|uuid']);
            SaldoMitraLayanan::bayarTagihan($penagihan, (int) $d['jumlah'], $d['kunci_kirim'] ?? null);

            return 'Tagihan dibayar ' . formatRupiah($d['jumlah']) . ' dari saldo.';
        });
    }

    public function ajukan(Request $request, SaldoMitra $saldo)
    {
        $this->izin($saldo);

        return $this->jalankan(function () use ($request, $saldo) {
            $d = $this->validasi($request, [
                'jenis' => ['required', Rule::in(array_keys(PencairanSaldo::JENIS))],
                'pembayaran_id' => 'required_if:jenis,transfer_kembali|nullable|integer',
                'total' => 'required|integer|min:1',
                'metode' => ['required', Rule::in(array_keys(PencairanSaldo::METODE))],
                'bank_tujuan' => 'required_if:metode,transfer|nullable|string|max:60',
                'rekening_tujuan' => ['required_if:metode,transfer', 'nullable', 'string', 'max:40', 'regex:/^[0-9\-\s.]+$/'],
                'atas_nama_tujuan' => 'required_if:metode,transfer|nullable|string|max:100',
                'alasan' => 'required|string|max:255',
                'kunci_kirim' => 'nullable|uuid',
            ]);
            $c = SaldoMitraLayanan::ajukan($saldo, $d);

            return $c->status === 'disetujui' ? 'Pencairan dicatat dan langsung disetujui. Isi pembayarannya setelah uang keluar.' : 'Pencairan diajukan ke superadmin.';
        });
    }

    public function setujui(PencairanSaldo $pencairan)
    {
        abort_unless(PersetujuanPembayaran::superadmin(), 403, 'Hanya superadmin yang bisa memutuskan.');

        return $this->jalankan(function () use ($pencairan) {
            SaldoMitraLayanan::setujui($pencairan);

            return 'Pencairan disetujui.';
        });
    }

    public function tolak(Request $request, PencairanSaldo $pencairan)
    {
        abort_unless(PersetujuanPembayaran::superadmin(), 403, 'Hanya superadmin yang bisa memutuskan.');

        return $this->jalankan(function () use ($request, $pencairan) {
            SaldoMitraLayanan::tolak($pencairan, $this->validasi($request, ['catatan' => 'required|string|max:255'])['catatan']);

            return 'Pencairan ditolak. Saldo dikembalikan.';
        });
    }

    public function cairkan(Request $request, PencairanSaldo $pencairan)
    {
        $this->izin($pencairan->saldoMitra);

        return $this->jalankan(function () use ($request, $pencairan) {
            $d = $this->validasi($request, [
                'tanggal_bayar' => 'required|date|before_or_equal:today',
                'rekening_sumber_id' => ['nullable', Rule::exists('rekening_bank', 'id')->where('aktif', true)],
                'kas_id' => ['nullable', Rule::exists('kas_tunai', 'id')->where('aktif', true)],
                'nomor_referensi' => 'nullable|string|max:64',
                'bukti' => 'nullable|file|mimes:jpg,jpeg,png,webp,gif,heic,heif|max:5120',
            ]);
            SaldoMitraLayanan::cairkan($pencairan, $d, $request->file('bukti'));

            return 'Pencairan dicatat sudah dibayar.';
        });
    }

    public function batal(Request $request, PencairanSaldo $pencairan)
    {
        $this->izin($pencairan->saldoMitra);

        return $this->jalankan(function () use ($request, $pencairan) {
            SaldoMitraLayanan::batal($pencairan, $this->validasi($request, ['alasan' => 'required|string|max:255'])['alasan']);

            return 'Pencairan dibatalkan. Saldo dikembalikan.';
        });
    }

    private function izin(SaldoMitra $saldo): void
    {
        abort_unless(SaldoMitraLayanan::bolehKelola($saldo), 403);
    }

    private function validasi(Request $request, array $aturan): array
    {
        return Validator::make($request->all(), $aturan, [
            'alasan.required' => 'Alasan wajib diisi.',
            'catatan.required' => 'Alasan penolakan wajib diisi.',
            'pembayaran_id.required_if' => 'Pilih pembayaran yang kelebihannya ditransfer kembali.',
            'bank_tujuan.required_if' => 'Isi bank tujuan.',
            'rekening_tujuan.required_if' => 'Isi nomor rekening tujuan.',
            'rekening_tujuan.regex' => 'Nomor rekening tujuan hanya angka.',
            'atas_nama_tujuan.required_if' => 'Isi nama pemilik rekening tujuan.',
            'tanggal_bayar.before_or_equal' => 'Tanggal bayar tidak boleh setelah hari ini.',
        ])->validate();
    }

    private function jalankan(callable $aksi)
    {
        try {
            return back()->with('success', $aksi());
        } catch (ValidationException $e) {
            return back()->withInput(request()->except('kunci_kirim', 'bukti'))->with('error', $e->validator->errors()->first());
        }
    }
}
