<?php

namespace App\Http\Controllers;

use App\Models\BookingMitra;
use App\Models\JenisPekerjaan;
use App\Models\LaporanKerja;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\AlurWorkOrder;
use App\Services\Audit;
use App\Services\BookingMitraService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

/**
 * Booking order jasa: mitra memesan pekerjaan, admin (izin work_order) menerima & menjadikannya Work Order.
 * Mitra hanya melihat booking untuk pelanggan miliknya (getCustomerId).
 */
class BookingMitraController extends Controller
{
    // ---------------- portal mitra ----------------

    public function mitraIndex(Request $request)
    {
        if (! BookingMitra::tersedia()) {
            return redirect()->route('mitra.index')->with('error', 'Fitur booking belum aktif (menunggu pembaruan database).');
        }
        $pelanggan = BookingMitraService::pelangganMitra(session('user_id'), true);
        $booking = BookingMitra::with('workOrder.penugasan')
            ->whereIn('customer_id', getCustomerId(session('user_id')))
            ->when(array_key_exists((string) $request->query('status'), BookingMitra::STATUS), fn ($q) => $q->where('status', $request->query('status')))
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        return view('mitra.booking_index', [
            'booking' => $booking,
            'pelanggan' => $pelanggan,
            'ketersediaan' => BookingMitraService::ketersediaan(),
            'namaTeknisi' => $this->namaUser($booking->getCollection()->flatMap(fn ($b) => $b->workOrder?->penugasan?->pluck('user_id') ?? [])),
        ]);
    }

    /** Keterangan kesibukan teknisi untuk jam permintaan (JSON). Hanya keterangan; tidak membatasi order. */
    public function mitraKetersediaan(Request $request)
    {
        try {
            $waktu = $request->filled('waktu') ? \Carbon\Carbon::parse((string) $request->query('waktu')) : null;
        } catch (\Throwable $e) {
            $waktu = null;
        }

        return response()->json(BookingMitraService::ketersediaan($waktu));
    }

    public function mitraStore(Request $request)
    {
        abort_unless(BookingMitra::tersedia(), 503);
        $pelanggan = BookingMitraService::pelangganMitra(session('user_id'), true);
        $data = $request->validate($this->aturanBooking(array_keys($pelanggan)), $this->pesanBooking());
        $booking = $this->simpanBooking($request, $data, (int) session('user_id'), (string) session('user_name'), null);
        BookingMitraService::kabariAdminBaru($booking, $pelanggan[(int) $booking->customer_id] ?? '-');

        return redirect()->route('booking-mitra.index')->with('success', 'Booking ' . $booking->nomor . ' terkirim. Jam yang Anda pilih masih berupa permintaan; admin akan mengonfirmasi jadwalnya.');
    }

    /** Aturan isian booking (dipakai portal mitra & input manual admin). */
    private function aturanBooking(array $pelangganSah): array
    {
        return [
            'customer_id' => ['required', 'integer', Rule::in($pelangganSah)],
            'jenis_pekerjaan' => ['required', Rule::in(array_keys(LaporanKerja::JENIS_MITRA))],
            'jadwal_minta' => 'required|date|after_or_equal:' . now()->startOfDay()->toDateTimeString() . '|before:' . now()->addMonths(3)->toDateTimeString(),
            'alamat' => 'required|string|max:255',
            'link_maps' => ['nullable', 'string', 'max:500', function ($a, $v, $fail) {
                if (! preg_match('#^https?://#i', $v) && ! preg_match('/^-?\d{1,2}(\.\d+)?\s*,\s*-?\d{1,3}(\.\d+)?$/', $v)) {
                    $fail('Titik lokasi harus berupa link (https://...) atau koordinat, mis. -7.12345, 112.12345.');
                }
            }],
            'kontak_nama' => 'nullable|string|max:100',
            'kontak_hp' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+\-\s()]{6,30}$/'],
            'deskripsi' => 'required|string|min:10|max:2000',
            'foto' => 'nullable|array|max:' . BookingMitra::MAKS_FOTO,
            'foto.*' => 'image|mimes:jpeg,png,jpg,webp|max:5120',
        ];
    }

    private function pesanBooking(): array
    {
        return [
            'customer_id.required' => 'Pilih pelanggan.',
            'customer_id.in' => 'Pelanggan tidak ditemukan.',
            'jenis_pekerjaan.required' => 'Pilih jenis pekerjaan.',
            'jadwal_minta.after_or_equal' => 'Permintaan jadwal tidak boleh sebelum hari ini.',
            'jadwal_minta.before' => 'Permintaan jadwal paling jauh 3 bulan ke depan.',
            'deskripsi.min' => 'Jelaskan pekerjaannya (minimal 10 huruf).',
            'kontak_hp.regex' => 'Nomor HP hanya boleh angka, spasi, +, -, dan tanda kurung.',
            'foto.max' => 'Maksimal ' . BookingMitra::MAKS_FOTO . ' foto.',
            'foto.*.image' => 'Lampiran harus berupa foto.',
            'foto.*.max' => 'Ukuran foto maksimal 5 MB.',
        ];
    }

    /** Simpan booking berstatus menunggu (foto dihapus lagi bila gagal simpan). */
    private function simpanBooking(Request $request, array $data, int $mitraId, string $mitraNama, ?int $dibuatOleh): BookingMitra
    {
        $foto = [];
        foreach ((array) $request->file('foto', []) as $f) {
            $foto[] = $f->store('booking_mitra', 'public');
        }
        $isi = [
            'nomor' => AlurWorkOrder::nomorBaru('BKM', BookingMitra::class),
            'mitra_id' => $mitraId,
            'mitra_nama' => $mitraNama,
            'customer_id' => $data['customer_id'],
            'jenis_pekerjaan' => $data['jenis_pekerjaan'],
            'jadwal_minta' => $data['jadwal_minta'],
            'alamat' => $data['alamat'],
            'link_maps' => $data['link_maps'] ?? null,
            'kontak_nama' => $data['kontak_nama'] ?? null,
            'kontak_hp' => $data['kontak_hp'] ?? null,
            'deskripsi' => $data['deskripsi'],
            'foto' => $foto ?: null,
            'status' => 'menunggu',
        ];
        if ($dibuatOleh && BookingMitra::adaKolomDibuatOleh()) {
            $isi['dibuat_oleh'] = $dibuatOleh;
        }
        try {
            $booking = DB::transaction(fn () => BookingMitra::create($isi));
        } catch (\Throwable $e) {
            Storage::disk('public')->delete($foto); // jangan tinggalkan berkas yatim
            throw $e;
        }
        Audit::catat('booking_mitra.buat', $booking, null, $booking->nomor . ' · ' . $booking->labelJenis() . ($dibuatOleh ? ' (dicatat admin, permintaan via telepon)' : ''));

        return $booking;
    }

    public function mitraBatal(BookingMitra $booking)
    {
        abort_unless(getCustomerId(session('user_id'))->contains($booking->customer_id), 404);
        try {
            BookingMitraService::batal($booking);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Booking ' . $booking->nomor . ' dibatalkan.');
    }

    // ---------------- admin (izin work_order) ----------------

    public function index(Request $request)
    {
        if (! BookingMitra::tersedia()) {
            return redirect()->route('work-order.index')->with('error', 'Tabel booking belum ada. Jalankan php artisan migrate.');
        }
        $status = (string) $request->query('status', 'menunggu');
        $booking = BookingMitra::with('workOrder')
            ->when($status !== 'semua' && array_key_exists($status, BookingMitra::STATUS), fn ($q) => $q->where('status', $status))
            ->orderByRaw("FIELD(status, 'menunggu', 'diterima', 'selesai', 'ditolak', 'dibatalkan')")
            ->orderBy('jadwal_minta')
            ->paginate(20)
            ->withQueryString();

        return view('admin.booking_mitra_index', [
            'booking' => $booking,
            'status' => $status,
            'jumlahMenunggu' => BookingMitra::where('status', 'menunggu')->count(),
            'pelanggan' => $this->namaPelanggan(),
        ]);
    }

    /** Form booking manual: mitra minta lewat telepon, admin yang mencatat. */
    public function create()
    {
        if (! BookingMitra::tersedia()) {
            return redirect()->route('work-order.index')->with('error', 'Tabel booking belum ada. Jalankan php artisan migrate.');
        }
        [$mitra, $pelangganPerMitra] = $this->daftarMitra();

        return view('admin.booking_mitra_create', ['mitra' => $mitra, 'pelangganPerMitra' => $pelangganPerMitra]);
    }

    public function store(Request $request)
    {
        abort_unless(BookingMitra::tersedia(), 503);
        [$mitra, $pelangganPerMitra] = $this->daftarMitra();
        $request->validate(['mitra_id' => ['required', 'integer', Rule::in(array_keys($mitra))]], ['mitra_id.required' => 'Pilih mitra.', 'mitra_id.in' => 'Mitra tidak ditemukan / tidak aktif.']);
        $mitraId = (int) $request->input('mitra_id');
        $pelanggan = $pelangganPerMitra[$mitraId] ?? [];
        $data = $request->validate($this->aturanBooking(array_keys($pelanggan)), $this->pesanBooking() + ['customer_id.in' => 'Pelanggan ini bukan milik mitra yang dipilih.']);

        $booking = $this->simpanBooking($request, $data, $mitraId, $mitra[$mitraId], (int) session('user_id'));
        BookingMitraService::kabariMitra($booking, "📞 Booking {$booking->nomor} ({$booking->labelJenis()}) dicatat admin atas permintaan Anda.\n"
            . 'Permintaan jadwal: ' . $booking->jadwal_minta->translatedFormat('d M Y H:i') . "\nAdmin akan mengonfirmasi jadwalnya. Pantau di menu Booking Order Jasa.");

        return redirect()->route('booking-admin.show', $booking->id)->with('success', 'Booking ' . $booking->nomor . ' dicatat atas nama ' . $mitra[$mitraId] . '. Tetapkan jadwal lalu terima untuk menjadikannya Work Order.');
    }

    /**
     * Mitra aktif yang punya pelanggan: [[id => nama], [mitraId => [customerId => nama]]].
     * Sumber pelanggan: Gudang /api/get-customer (sama dengan portal mitra).
     */
    private function daftarMitra(): array
    {
        // mitra yang belum pernah login belum ada di mirror: salin dulu dari gudang (gagal = mirror apa adanya)
        \App\Services\UserMirror::syncMitra(session('api_token'));
        try {
            $mitra = User::aktif()->get(['id', 'name', 'role'])
                ->filter(fn ($u) => \App\Services\HakAkses::portal($u->role) === 'mitra')
                ->sortBy('name')->mapWithKeys(fn ($u) => [(int) $u->id => $u->name])->all();
        } catch (\Throwable $e) {
            $mitra = [];
        }
        $pelanggan = [];
        try {
            foreach ((array) (\ApiResponse::get('/api/get-customer')->json() ?: []) as $c) {
                $m = (int) ($c['mitra_id'] ?? 0);
                if ($m && isset($mitra[$m], $c['id']) && pelangganDipilih($c)) { // customer arsip di gudang tidak ditawarkan
                    $pelanggan[$m][(int) $c['id']] = $c['nama'] ?? ('Pelanggan #' . $c['id']);
                }
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::info('Daftar pelanggan mitra (admin) gagal: ' . $e->getMessage());
        }
        foreach ($pelanggan as &$p) {
            asort($p);
        }

        return [$mitra, $pelanggan];
    }

    public function show(BookingMitra $booking)
    {
        $booking->load('workOrder.penugasan');
        $mulai = $booking->jadwal_minta->copy()->startOfDay();

        return view('admin.booking_mitra_show', [
            'b' => $booking,
            'pelanggan' => $this->namaPelanggan(),
            'jenis' => JenisPekerjaan::aktif()->orderBy('urutan')->get(),
            'jenisSaran' => JenisPekerjaan::where('kode', BookingMitra::JENIS_WO[$booking->jenis_pekerjaan] ?? '')->value('id'),
            // cek bentrok: WO aktif di hari yang diminta, agar admin bisa menyesuaikan jam
            'woHariItu' => WorkOrder::with('jenis')->whereIn('status', WorkOrder::AKTIF)
                ->whereBetween('jadwal', [$mulai, $mulai->copy()->endOfDay()])->orderBy('jadwal')->get(),
            'namaTeknisi' => $this->namaUser($booking->workOrder?->penugasan?->pluck('user_id') ?? collect()),
        ]);
    }

    public function terima(Request $request, BookingMitra $booking)
    {
        $data = $request->validate([
            'jadwal_setuju' => 'required|date',
            'prioritas' => ['required', Rule::in(array_keys(WorkOrder::PRIORITAS))],
            'jenis_pekerjaan_id' => ['nullable', Rule::exists('jenis_pekerjaan', 'id')->where('aktif', true)],
            'tanggapan' => 'nullable|string|max:1000',
        ], ['jadwal_setuju.required' => 'Tentukan jadwal pengerjaan.']);
        try {
            $wo = BookingMitraService::terima($booking, \Carbon\Carbon::parse($data['jadwal_setuju']), $data['prioritas'], $data['jenis_pekerjaan_id'] ?? null, $data['tanggapan'] ?? null);
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('booking-admin.show', $booking->id)->with('success', 'Booking diterima. Work order ' . $wo->nomor . ' dibuat dan diumumkan ke teknisi; mitra dikabari.');
    }

    public function tolak(Request $request, BookingMitra $booking)
    {
        $data = $request->validate(['alasan' => 'required|string|max:1000'], ['alasan.required' => 'Tulis alasan penolakan untuk mitra.']);
        try {
            BookingMitraService::tolak($booking, $data['alasan']);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('booking-admin.show', $booking->id)->with('success', 'Booking ditolak; mitra dikabari.');
    }

    private function namaPelanggan(): array
    {
        try {
            return collect(\ApiResponse::get('/api/get-customer')->json() ?: [])->mapWithKeys(fn ($c) => [(int) $c['id'] => $c['nama'] ?? '-'])->all();
        } catch (\Throwable $e) {
            return [];
        }
    }

    private function namaUser($ids): array
    {
        $ids = collect($ids)->filter()->unique()->values();
        if ($ids->isEmpty()) {
            return [];
        }
        try {
            return User::whereIn('id', $ids)->pluck('name', 'id')->all();
        } catch (\Throwable $e) {
            return [];
        }
    }
}
