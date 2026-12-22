<?php

namespace App\Http\Controllers\Nms;

use App\Http\Controllers\Controller;
use App\Nms\Models\Kejadian;
use App\Nms\Models\Pppoe;
use App\Nms\Models\Titik;
use App\Nms\Models\TitikPelanggan;
use App\Nms\Pengumpul;

/** Peta pelanggan PPPoE per OLT → PON → ODC → ODP (hanya baca; status dari AnalisisTitik tiap putaran). */
class PetaPelangganController extends Controller
{
    public function peta()
    {
        if (! Pengumpul::aktif()) {
            return response()->view('nms.nonaktif');
        }
        if (! Titik::aktif()) {
            return response()->view('nms.titik_nonaktif');
        }

        return view('nms.peta_pelanggan', ['bolehKelola' => punyaIzin('nms.pelanggan.kelola')]);
    }

    public function data()
    {
        abort_unless(Pengumpul::aktif() && Titik::aktif(), 404);

        $titik = Titik::where('aktif', true)->get()->keyBy('id');
        $kejadian = Kejadian::terbuka()->whereNotNull('titik_id')->get()->keyBy('titik_id');
        $akarDari = function (Titik $t) use ($titik) {
            $jejak = [];
            for ($i = $titik->get($t->induk_id); $i && ! isset($jejak[$i->id]); $i = $titik->get($i->induk_id)) {
                $jejak[$i->id] = true;
                if ($i->status === 'down') {
                    return $i->id;
                }
            }

            return null;
        };

        $sesi = [];
        foreach (Pppoe::with('perangkat:id,nama')->get(['id', 'username', 'perangkat_id', 'online', 'pelanggan_nama', 'pelanggan_kode', 'ip', 'terlihat_at']) as $p) {
            $u = mb_strtolower($p->username);
            if (! isset($sesi[$u]) || $p->online) {
                $sesi[$u] = $p;
            }
        }
        $pelanggan = TitikPelanggan::whereIn('titik_id', $titik->keys())->orderBy('username')->get()->map(function ($tp) use ($sesi) {
            $s = $sesi[$tp->username] ?? null;

            return [
                'u' => $tp->username, 'titik_id' => (int) $tp->titik_id, 'status' => $tp->status ?? 'abaikan',
                'sejak' => $tp->status_sejak?->toIso8601String(), 'nama' => $s?->pelanggan_nama, 'kode' => $s?->pelanggan_kode,
                'router' => $s?->perangkat?->nama, 'ip' => $s?->ip, 'terlihat' => $s?->terlihat_at?->toIso8601String(),
                'isolir' => in_array($tp->billing_state, TitikPelanggan::STATE_ABAIKAN, true), 'pppoe_id' => $s?->id,
            ];
        })->values();

        $data = $titik->values()->map(fn (Titik $t) => [
            'id' => $t->id, 'jenis' => $t->jenis, 'label_jenis' => $t->labelJenis(), 'nama' => $t->nama,
            'induk_id' => $t->induk_id && $titik->has($t->induk_id) ? $t->induk_id : null,
            'induk_asli' => $t->induk_id, // termasuk induk nonaktif (tidak tampil di peta), dipakai form edit supaya tidak hilang
            'status' => $t->status, 'status_label' => $t->labelStatus(), 'sejak' => $t->status_sejak?->toIso8601String(),
            'pantau' => $t->jml_pantau, 'offline' => $t->jml_offline, 'tak_tahu' => $t->jml_tak_tahu,
            'kapasitas' => $t->kapasitas, 'ip' => $t->ip, 'ping_ok' => $t->ping_ok, 'ping_ms' => $t->ping_ms,
            'lat' => $t->lat, 'lng' => $t->lng, 'maps' => $t->linkMaps(), 'alamat' => $t->alamat, 'keterangan' => $t->keterangan, 'keterangan_html' => $t->keteranganHtml(),
            'x' => $t->x, 'y' => $t->y,
            'akar_id' => $t->status === 'terdampak' ? $akarDari($t) : null,
            'gangguan' => ($k = $kejadian->get($t->id)) ? ['keterangan' => $k->keterangan, 'mulai' => $k->mulai->toIso8601String()] : null,
        ]);

        $dipantau = $pelanggan->whereIn('status', ['online', 'offline']);

        return response()->json([
            'waktu' => (Pengumpul::terakhir()['waktu'] ?? null),
            'titik' => $data,
            'pelanggan' => $pelanggan,
            'ringkas' => [
                'pelanggan' => $dipantau->count(),
                'online' => $dipantau->where('status', 'online')->count(),
                'offline' => $dipantau->where('status', 'offline')->count(),
                'abaikan' => $pelanggan->where('status', 'abaikan')->count(),
                'tak_tahu' => $pelanggan->where('status', 'tak_tahu')->count(),
                'odp_down' => $data->where('status', 'down')->where('jenis', 'odp')->count(),
                'jalur_down' => $data->where('status', 'down')->where('jenis', '!=', 'odp')->count(),
            ],
        ]);
    }
}
