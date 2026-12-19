<?php

namespace App\Http\Controllers;

use App\Models\Tiket;
use App\Models\WorkOrder;
use App\Services\AlurWorkOrder;
use App\Services\Audit;
use App\Services\PrioritasWorkOrder;
use App\Services\WoAktifPelanggan;
use App\Services\Billing\BillingClient;
use App\Services\Billing\BillingTidakTersedia;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

/**
 * Tiket keluhan pelanggan (dicatat admin/CS).
 * Alur: terbuka → diproses (ditautkan ke WO) → selesai (otomatis saat WO selesai) / ditutup manual.
 */
class TiketController extends Controller
{
    public function __construct(private BillingClient $billing)
    {
    }

    public function index(Request $request)
    {
        $status = $request->input('status', 'aktif');
        $q = trim((string) $request->input('q', ''));

        $tiket = Tiket::with('workOrder')
            ->when($status === 'aktif', fn ($w) => $w->whereIn('status', Tiket::AKTIF))
            ->when(array_key_exists($status, Tiket::STATUS), fn ($w) => $w->where('status', $status))
            ->when($request->filled('desa'), fn ($w) => $w->where('desa', $request->input('desa')))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('nomor', 'like', "%{$q}%")
                ->orWhere('keluhan', 'like', "%{$q}%")
                ->orWhere('desa', 'like', "%{$q}%")
                ->orWhere('pelanggan->nama', 'like', "%{$q}%")
                ->orWhere('pelanggan->kode', 'like', "%{$q}%")))
            ->orderByRaw("FIELD(status, 'terbuka', 'diproses', 'selesai', 'ditutup')")
            ->when($request->input('urut') === 'rating', fn ($w) => $w->orderByRaw('rating IS NULL, rating DESC'))
            ->orderByDesc('id')
            ->paginate(25)->withQueryString();

        $jumlah = Tiket::selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status');
        // desa dengan tiket terbuka terbanyak: tanda gangguan massal
        $desaRamai = Tiket::where('status', 'terbuka')->whereNotNull('desa')->where('desa', '!=', '')
            ->selectRaw('desa, COUNT(*) as n')->groupBy('desa')->having('n', '>=', 2)->orderByDesc('n')->limit(5)->get();

        // WO selesai 30 hari terakhir: pilihan "tutup lewat WO" untuk tiket yang pelanggannya terlewat
        $woSelesai = WorkOrder::with('jenis')->where('status', 'selesai')->where('selesai_at', '>=', now()->subDays(30))
            ->orderByDesc('selesai_at')->limit(100)->get();

        return view('admin.fsm.tiket_index', compact('tiket', 'status', 'q', 'jumlah', 'desaRamai', 'woSelesai'));
    }

    public function create()
    {
        $desa = [];
        $desaGalat = null;
        try {
            $desa = $this->billing->daftarDesa();
        } catch (BillingTidakTersedia $e) {
            $desaGalat = $e->getMessage();
        }

        return view('admin.fsm.tiket_create', [
            'desa' => $desa,
            'desaGalat' => $desaGalat,
            'billingSiap' => $this->billing->siap(),
            'wajibBilling' => \App\Services\WajibPelangganBilling::berlaku($this->billing),
            // C2: kanal terakhir yang dipakai admin ini jadi bawaan (dulu selalu WhatsApp)
            'kanalTerakhir' => array_key_exists((string) session('tiket_kanal_terakhir'), Tiket::KANAL) ? session('tiket_kanal_terakhir') : 'whatsapp',
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'sumber' => ['required', Rule::in(['billing', 'manual'])],
            'pelanggan_kode' => 'nullable|required_if:sumber,billing|string|max:40',
            'nama' => 'nullable|required_if:sumber,manual|string|max:150',
            'telepon' => 'nullable|string|max:30',
            'alamat' => 'nullable|required_if:sumber,manual|string|max:255',
            'desa' => 'nullable|string|max:150',
            'kanal' => ['required', Rule::in(array_keys(Tiket::KANAL))],
            'kategori' => ['required', Rule::in(array_keys(Tiket::KATEGORI))],
            'keluhan' => 'required|string|max:2000',
            'wo_gabung' => 'nullable|integer|min:1', // C2: gabungkan ke WO berjalan milik pelanggan ini
        ], [
            'pelanggan_kode.required_if' => 'Pilih pelanggan dari Billing, atau isi manual.',
            'nama.required_if' => 'Nama pelanggan wajib diisi.',
            'alamat.required_if' => 'Alamat pelanggan wajib diisi.',
        ]);

        $wajibBilling = \App\Services\WajibPelangganBilling::berlaku($this->billing);
        if ($wajibBilling && $data['sumber'] === 'manual') {
            return back()->withInput()->with('error', 'Pelanggan wajib dipilih dari Billing (pelanggan isi manual dimatikan di Pengaturan).');
        }

        $billingId = null;
        $rating = null;
        $manual = $data['sumber'] === 'manual';
        if ($manual) {
            $snapshot = [
                'nama' => $data['nama'], 'telepon' => $data['telepon'] ?? null, 'alamat' => $data['alamat'],
                'desa' => $data['desa'] ?? null, 'kode' => null, 'diambil_at' => now()->toIso8601String(),
            ];
        } else {
            try {
                $p = $this->billing->pelanggan($data['pelanggan_kode']);
            } catch (BillingTidakTersedia $e) {
                return back()->withInput()->with('error', $e->getMessage() . ($wajibBilling
                    ? ' Coba lagi beberapa saat. Bila Billing lama tidak bisa dihubungi, admin bisa mematikan sementara "Wajib pelanggan Billing" di Pengaturan.'
                    : ' Pilih "isi manual" untuk tetap mencatat tiket.'));
            }
            if (! $p) {
                return back()->withInput()->with('error', 'Pelanggan ' . $data['pelanggan_kode'] . ' tidak ditemukan di Billing.');
            }
            $snapshot = BillingClient::snapshot($p);
            $billingId = $p['id'];
            // rating semu 1–10 dari Billing; gagal dibaca = kosong, tiket tetap tersimpan
            try {
                $rating = $this->billing->ratingPelanggan([$snapshot['kode'] ?? ''])[strtoupper((string) ($snapshot['kode'] ?? ''))] ?? null;
            } catch (BillingTidakTersedia $e) {
                $rating = null;
            }
        }
        $desa = trim((string) ($data['desa'] ?? '')) ?: ($snapshot['desa'] ?? null);

        $tiket = DB::transaction(fn () => Tiket::create([
            'nomor' => AlurWorkOrder::nomorBaru('TKT', Tiket::class),
            'billing_customer_id' => $billingId,
            'pelanggan' => $snapshot,
            'pelanggan_manual' => $manual,
            'rating' => $rating['score'] ?? null,
            'rating_tier' => $rating['tier'] ?? null,
            'desa' => $desa ?: null,
            'kanal' => $data['kanal'],
            'kategori' => $data['kategori'],
            'keluhan' => $data['keluhan'],
            'status' => 'terbuka',
            'dibuat_oleh' => session('user_id'),
            'dibuat_nama' => session('user_name'),
        ]));
        Audit::catat('tiket.buat', $tiket, null, $tiket->nomor . ' · ' . $tiket->namaPelanggan());
        PrioritasWorkOrder::cekTiketMassal($tiket->desa);
        \App\Services\PantauJaringan::tautkanKode([$snapshot['kode'] ?? null], 'tiket', $tiket->id, null);
        session(['tiket_kanal_terakhir' => $data['kanal']]);
        $pesan = 'Tiket ' . $tiket->nomor . ' dicatat.';

        // C2: admin memilih "Gabungkan ke WO ini". Diperiksa ulang di server: WO harus masih berjalan
        // dan memang milik pelanggan ini (atau WO desa-nya). Gagal = tiket tetap tersimpan terbuka seperti dulu.
        if (! $manual && ! empty($data['wo_gabung'])) {
            $wo = WorkOrder::find($data['wo_gabung']);
            try {
                if (! $wo || ! WoAktifPelanggan::cocok($wo, $billingId, $snapshot['kode'] ?? null, $desa)) {
                    throw new InvalidArgumentException('Work order yang dipilih sudah tidak berjalan / bukan milik pelanggan ini.');
                }
                AlurWorkOrder::tautkanTiket($wo, [$tiket->id]);

                return redirect()->route('tiket.show', $tiket->id)
                    ->with('success', $pesan . ' Digabungkan ke ' . $wo->nomor . ': tiket selesai otomatis saat work order selesai.');
            } catch (InvalidArgumentException $e) {
                return redirect()->route('tiket.show', $tiket->id)
                    ->with('warning', $pesan . ' Belum digabungkan: ' . $e->getMessage() . ' Tautkan manual di bawah jika perlu.');
            }
        }

        // gangguan massal: beri tahu kalau sudah ada WO berjalan di desa yang sama
        $woDesa = $desa ? WorkOrder::whereIn('status', WorkOrder::AKTIF)->where('cakupan', 'desa')->where('desa', $desa)->first() : null;
        if ($woDesa) {
            $pesan .= ' Ada work order berjalan untuk desa ' . $desa . ' (' . $woDesa->nomor . '): tautkan di bawah jika keluhannya sama.';
        }

        return redirect()->route('tiket.show', $tiket->id)->with('success', $pesan);
    }

    public function show(Tiket $tiket)
    {
        $tiket->load('workOrder');
        // WO berjalan untuk ditautkan; yang desanya sama ditaruh paling atas
        $woBerjalan = WorkOrder::with('jenis', 'pelanggan')->whereIn('status', WorkOrder::AKTIF)
            ->orderByRaw('desa = ? DESC', [(string) $tiket->desa])->orderByDesc('id')->limit(100)->get();
        $tiketLain = $tiket->desa
            ? Tiket::where('status', 'terbuka')->where('desa', $tiket->desa)->where('id', '!=', $tiket->id)->count()
            : 0;

        return view('admin.fsm.tiket_show', compact('tiket', 'woBerjalan', 'tiketLain'));
    }

    public function tautkan(Request $request, Tiket $tiket)
    {
        $data = $request->validate(['work_order_id' => 'required|integer|exists:work_order,id'], ['work_order_id.required' => 'Pilih work order.']);
        try {
            $wo = WorkOrder::findOrFail($data['work_order_id']);
            AlurWorkOrder::tautkanTiket($wo, [$tiket->id]);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Tiket ditautkan ke ' . $wo->nomor . '. Tiket akan selesai otomatis saat work order selesai.');
    }

    /** Jadwalkan ulang batas tutup otomatis (mis. belum ada teknisi): tiket tidak ditutup & admin tidak dikurangi KPI sampai batas baru. */
    public function jadwalTutup(Request $request, Tiket $tiket)
    {
        $data = $request->validate([
            'batas' => 'required|date|after:now|before:' . now()->addDays(14)->toDateTimeString(),
            'alasan' => 'required|string|min:5|max:255',
        ], ['batas.before' => 'Paling lama 14 hari dari sekarang.'], ['batas' => 'batas baru', 'alasan' => 'alasan']);
        try {
            \App\Services\TutupOtomatis::jadwalkanTiket($tiket, \Carbon\Carbon::parse($data['batas']), $data['alasan'], (int) session('user_id'));
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Batas tutup otomatis ' . $tiket->nomor . ' dijadwalkan ulang ke ' . \Carbon\Carbon::parse($data['batas'])->format('d-m-Y H:i') . '.');
    }

    public function tutup(Request $request, Tiket $tiket)
    {
        $data = $request->validate(['catatan_tutup' => 'required|string|max:1000'], ['catatan_tutup.required' => 'Tulis alasan / penyelesaian.']);
        if (! in_array($tiket->status, Tiket::AKTIF, true)) {
            return back()->with('error', 'Tiket sudah selesai / ditutup.');
        }
        $dari = $tiket->status;
        $tiket->update([
            'status' => 'ditutup',
            'catatan_tutup' => $data['catatan_tutup'],
            'ditutup_oleh' => session('user_id'),
            'ditutup_at' => now(),
        ]);
        AlurWorkOrder::tandaiDitangani([$tiket->id]);
        Audit::catat('tiket.tutup', $tiket, null, $tiket->nomor . ' ditutup: ' . $data['catatan_tutup'], ['status' => $dari], ['status' => 'ditutup']);

        return back()->with('success', 'Tiket ditutup.');
    }

    /** Centang tiket terbuka di daftar lalu tutup lewat WO yang sudah selesai (pelanggan terlewat dari daftar WO). */
    public function tutupLewatWo(Request $request)
    {
        $data = $request->validate([
            'tiket_ids' => 'required|array|min:1|max:100',
            'tiket_ids.*' => 'integer',
            'work_order_id' => 'required|integer|exists:work_order,id',
            'catatan' => 'nullable|string|max:500',
        ], ['tiket_ids.required' => 'Centang minimal satu tiket terbuka.', 'work_order_id.required' => 'Pilih work order yang sudah selesai.']);
        $wo = WorkOrder::findOrFail($data['work_order_id']);
        try {
            $tiket = AlurWorkOrder::tutupTiketLewatWo($wo, $data['tiket_ids'], $data['catatan'] ?? null);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $tiket->count() . ' tiket ditutup lewat ' . $wo->nomor . ': ' . $tiket->pluck('nomor')->implode(', ') . '.');
    }

    public function buka(Tiket $tiket)
    {
        if (in_array($tiket->status, Tiket::AKTIF, true)) {
            return back()->with('error', 'Tiket masih aktif.');
        }
        $dari = $tiket->status;
        $woLama = $tiket->work_order_id; // disimpan di audit: dasar KPI "tiket dibuka kembali"
        $ditutupOleh = $tiket->ditutup_oleh;
        $ditutupAt = $tiket->ditutup_at?->toIso8601String();
        // WO lama sudah selesai/batal: tiket dibuka lagi tanpa WO agar bisa dibuatkan WO baru
        $tiket->update(['status' => 'terbuka', 'work_order_id' => null, 'ditutup_oleh' => null, 'ditutup_at' => null]);
        Audit::catat('tiket.buka', $tiket, null, $tiket->nomor . ' dibuka kembali', ['status' => $dari, 'work_order_id' => $woLama, 'ditutup_oleh' => $ditutupOleh, 'ditutup_at' => $ditutupAt], ['status' => 'terbuka']);

        return back()->with('success', 'Tiket dibuka kembali.');
    }
}
