<?php

namespace App\Http\Controllers;

use App\Services\PengaturanTagihan;
use App\Services\PersetujuanGaji;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Halaman pengaturan mesin hitung tagihan (khusus superadmin).
 * Nilai disimpan di tabel `pengaturan`; kunci yang tidak diisi memakai default di PengaturanTagihan.
 */
class PengaturanTagihanController extends Controller
{
    private const ANGKA = [
        'pembagi_jam' => 'required|numeric|min:1|max:1000',
        'durasi_shift_jam' => 'required|numeric|min:1|max:24',
        'markup_persen' => 'required|numeric|min:0|max:1000',
        'toleransi_jarak_persen' => 'required|numeric|min:0|max:100',
        'menit_per_km_motor' => 'required|numeric|min:0',
        'menit_per_km_mobil' => 'required|numeric|min:0',
        'bbm_per_km_motor' => 'required|numeric|min:0',
        'bbm_per_km_mobil' => 'required|numeric|min:0',
    ];

    public function index()
    {
        return view('admin.admin_pengaturan_tagihan', [
            'nilai' => PengaturanTagihan::semua(),
            'lemburTingkat' => PengaturanTagihan::tingkat('lembur_tingkat'),
            'liburTingkat' => PengaturanTagihan::tingkat('libur_tingkat'),
            'mesinAktif' => PengaturanTagihan::mesinBaruAktif(),
        ]);
    }

    public function update(Request $request)
    {
        $request->validate(self::ANGKA + [
            'tagihan_baru_aktif' => 'nullable|boolean',
            'tagihan_baru_mulai' => 'nullable|date',
            'jam_normal_mulai' => 'required|date_format:H:i',
            'jam_normal_selesai' => 'required|date_format:H:i|after:jam_normal_mulai',
            'lembur_tingkat' => 'required|array|min:1',
            'lembur_tingkat.*.mulai_jam' => 'required|integer|min:1|max:24',
            'lembur_tingkat.*.pengali' => 'required|numeric|min:0.1|max:10',
            'libur_tingkat' => 'required|array|min:1',
            'libur_tingkat.*.mulai_jam' => 'required|integer|min:1|max:24',
            'libur_tingkat.*.pengali' => 'required|numeric|min:0.1|max:10',
            'mitra_luar_markup_persen' => 'nullable|numeric|min:0|max:1000',
            'mitra_luar_transport' => 'nullable|numeric|min:0',
            'transport_min_km' => 'nullable|numeric|min:0|max:1000',
            'invoice_nama_usaha' => 'nullable|string|max:100',
            'invoice_kontak' => 'nullable|string|max:150',
            'invoice_logo_file' => 'nullable|image|mimes:png,jpg,jpeg,webp|max:1024',
        ], [
            'jam_normal_selesai.after' => 'Jam normal selesai harus setelah jam mulai.',
        ], [
            'lembur_tingkat.*.mulai_jam' => 'mulai jam ke- (lembur)',
            'lembur_tingkat.*.pengali' => 'pengali (lembur)',
            'libur_tingkat.*.mulai_jam' => 'mulai jam ke- (hari libur)',
            'libur_tingkat.*.pengali' => 'pengali (hari libur)',
            'transport_min_km' => 'minimum jarak transport',
        ]);

        $data = $request->only(array_keys(self::ANGKA));
        $data['tagihan_baru_aktif'] = $request->boolean('tagihan_baru_aktif') ? '1' : '0';
        $data['tagihan_baru_mulai'] = $request->input('tagihan_baru_mulai') ?: null;
        if ($request->has('beranda_kerja_awal')) { // C6; form lama tanpa kotak ini tidak mengubah saklar
            $data['beranda_kerja_awal'] = $request->boolean('beranda_kerja_awal') ? '1' : '0';
        }
        if ($request->has('fsm_wajib_pelanggan_billing')) { // form lama tanpa kotak ini tidak mengubah saklar
            $data['fsm_wajib_pelanggan_billing'] = $request->boolean('fsm_wajib_pelanggan_billing') ? '1' : '0';
        }
        if ($request->has('laporan_draf_otomatis_wo')) { // C4; form lama tanpa kotak ini tidak mengubah saklar
            $data['laporan_draf_otomatis_wo'] = $request->boolean('laporan_draf_otomatis_wo') ? '1' : '0';
        }
        // persetujuan pembayaran: hanya superadmin, agar admin tidak bisa mematikan pemeriksaan atas dirinya
        if ($request->has('pembayaran_perlu_persetujuan') && session('user_role') === 'superadmin') {
            $data['pembayaran_perlu_persetujuan'] = $request->boolean('pembayaran_perlu_persetujuan') ? '1' : '0';
        }
        // persetujuan gaji: hanya yang memutuskan (superadmin / owner)
        if ($request->has('gaji_perlu_persetujuan') && PersetujuanGaji::pemutus()) {
            $data['gaji_perlu_persetujuan'] = $request->boolean('gaji_perlu_persetujuan') ? '1' : '0';
        }
        // mitra tidak terdaftar; form lama tanpa kotak ini tidak mengubah nilainya
        if ($request->has('mitra_luar_markup_persen')) {
            $data['mitra_luar_markup_persen'] = $request->filled('mitra_luar_markup_persen') ? $request->input('mitra_luar_markup_persen') : null;
        }
        if ($request->has('mitra_luar_transport')) {
            $data['mitra_luar_transport'] = $request->filled('mitra_luar_transport') ? $request->input('mitra_luar_transport') : '0';
        }
        if ($request->has('transport_min_km')) { // kosong = tanpa minimum
            $data['transport_min_km'] = $request->filled('transport_min_km') ? $request->input('transport_min_km') : '0';
        }
        if ($request->has('invoice_nama_usaha')) {
            $data['invoice_nama_usaha'] = trim((string) $request->input('invoice_nama_usaha')) ?: 'Skytama';
        }
        if ($request->has('invoice_kontak')) {
            $data['invoice_kontak'] = trim((string) $request->input('invoice_kontak')) ?: null;
        }
        // logo invoice: unggah baru menggantikan yang lama; "pakai logo bawaan" menghapus unggahan
        $logoLama = PengaturanTagihan::get('invoice_logo');
        if ($request->hasFile('invoice_logo_file')) {
            $data['invoice_logo'] = $request->file('invoice_logo_file')->store('logo', 'public');
        } elseif ($request->boolean('invoice_logo_hapus')) {
            $data['invoice_logo'] = null;
        }
        $data['jam_normal_mulai'] = $request->input('jam_normal_mulai');
        $data['jam_normal_selesai'] = $request->input('jam_normal_selesai');
        $data['lembur_tingkat'] = $this->rapikanTingkat($request->input('lembur_tingkat'));
        $data['libur_tingkat'] = $this->rapikanTingkat($request->input('libur_tingkat'));

        // jam pertama wajib ada, kalau tidak jam ke-1 tidak punya pengali yang jelas
        foreach (['lembur_tingkat', 'libur_tingkat'] as $kunci) {
            if (json_decode($data[$kunci], true)[0]['mulai_jam'] !== 1) {
                return back()->withInput()->with('error', 'Tingkat ' . ($kunci === 'lembur_tingkat' ? 'lembur' : 'hari libur') . ' harus dimulai dari jam ke-1.');
            }
        }

        try {
            PengaturanTagihan::simpan($data, session('user_id'));
            if (array_key_exists('invoice_logo', $data) && $logoLama && $logoLama !== $data['invoice_logo']) {
                \Illuminate\Support\Facades\Storage::disk('public')->delete($logoLama);
            }
        } catch (\Throwable $e) {
            Log::error('Gagal menyimpan pengaturan tagihan: ' . $e->getMessage());

            return back()->withInput()->with('error', 'Pengaturan gagal disimpan. Pastikan migrasi sudah dijalankan.');
        }

        return redirect()->route('pengaturan-tagihan.index')->with('success', 'Pengaturan tagihan berhasil disimpan.');
    }

    /** Urutkan, buang duplikat jam yang sama (ambil yang terakhir), simpan sebagai JSON. */
    private function rapikanTingkat(array $baris): string
    {
        $hasil = [];
        foreach ($baris as $b) {
            $hasil[(int) $b['mulai_jam']] = ['mulai_jam' => (int) $b['mulai_jam'], 'pengali' => (float) $b['pengali']];
        }
        ksort($hasil);

        return json_encode(array_values($hasil));
    }
}
