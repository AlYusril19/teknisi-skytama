<?php

namespace App\Http\Controllers;

use App\Services\PengaturanTagihan;
use App\Services\Performa\PerformaTeknisi;
use App\Services\Performa\RekapTim;
use Carbon\Carbon;
use Illuminate\Http\Request;

/** Rekap KPI (izin gaji) + performa (izin performa.lihat) per bulan, siap cetak / simpan PDF. Pemegang satu izin hanya melihat bagiannya. */
class RekapTimController extends Controller
{
    public function index(Request $request)
    {
        $bolehKpi = punyaIzin('gaji');
        $bolehPerforma = punyaIzin(PerformaTeknisi::IZIN);
        $pilih = fn (string $k, array $boleh, $bawaan) => is_scalar($v = $request->query($k)) && array_key_exists($v, $boleh) ? $v : $bawaan;
        $bagian = $bolehKpi && $bolehPerforma ? $pilih('bagian', RekapTim::BAGIAN, 'semua') : ($bolehKpi ? 'kpi' : 'performa');
        $rentang = (int) $pilih('rentang', RekapTim::RENTANG, 6);
        $kelompok = $pilih('kelompok', PerformaTeknisi::KELOMPOK, 'sendiri');
        $b = $request->query('bulan');
        $bulan = is_string($b) && preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', $b) && $b <= now()->format('Y-m')
            ? Carbon::parse($b . '-01') : RekapTim::bulanBawaan($bolehKpi);

        return view('admin.performa.rekap', [
            'bulan' => $bulan, 'bagian' => $bagian, 'rentang' => $rentang, 'kelompok' => $kelompok,
            'bolehKpi' => $bolehKpi, 'bolehPerforma' => $bolehPerforma,
            'denganInsentif' => $bolehKpi && $request->boolean('insentif'),
            'kpi' => $bagian !== 'performa' ? RekapTim::kpi($bulan) : null,
            'performa' => $bagian !== 'kpi' ? RekapTim::performa($bulan, $rentang, $kelompok) : null,
            'usaha' => PengaturanTagihan::get('invoice_nama_usaha') ?: 'Skytama',
            'logo' => PengaturanTagihan::logoUrl(),
        ]);
    }
}
