<?php

namespace App\Http\Controllers\Nms;

use App\Http\Controllers\Controller;
use App\Nms\BillingNms;
use App\Nms\Models\Kejadian;
use App\Nms\Models\Pppoe;
use App\Nms\Models\Titik;
use App\Nms\Models\TitikPelanggan;
use App\Nms\EditorPeta;
use App\Nms\Pengumpul;
use Illuminate\Http\Request;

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

    /** Kabar berkala dari browser: versi data terkini + siapa saja yang sedang mengedit. */
    public function live(Request $request)
    {
        abort_unless(Pengumpul::aktif() && Titik::aktif(), 404);
        $d = $request->validate([
            'tab' => ['required', 'string', 'alpha_num', 'max:20'],
            'edit' => ['required', 'boolean'],
            'titik' => ['nullable', 'integer'],
        ]);
        $edit = (bool) $d['edit'] && punyaIzin('nms.pelanggan.kelola');

        return response()->json([
            'versi' => EditorPeta::versi(),
            'editor' => EditorPeta::kabar($d['tab'], (int) session('user_id'), mb_substr((string) (session('user_name') ?: 'User'), 0, 40), $edit, isset($d['titik']) ? (int) $d['titik'] : null),
        ]);
    }

    public function data(BillingNms $billing)
    {
        abort_unless(Pengumpul::aktif() && Titik::aktif(), 404);

        $versi = EditorPeta::versi(); // sebelum membaca data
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
        foreach (Pppoe::with('perangkat:id,nama')->get(['id', 'username', 'perangkat_id', 'online', 'pelanggan_nama', 'pelanggan_kode', 'ip', 'terlihat_at',
            'paket', 'unduh_bps', 'unggah_bps', 'ping_ms', 'ping_loss', 'kualitas']) as $p) {
            $u = mb_strtolower($p->username);
            if (! isset($sesi[$u]) || $p->online) {
                $sesi[$u] = $p;
            }
        }
        $kenal = $billing->petaPppoeTersimpan(); // nama pelanggan yang belum pernah terlihat di router
        $pelanggan = TitikPelanggan::whereIn('titik_id', $titik->keys())->orderBy('username')->get()->map(function ($tp) use ($sesi, $kenal) {
            $s = $sesi[$tp->username] ?? null;

            return [
                'u' => $tp->username, 'titik_id' => (int) $tp->titik_id, 'status' => $tp->status ?? 'abaikan',
                'sejak' => $tp->status_sejak?->toIso8601String(), 'nama' => $s?->pelanggan_nama ?? $kenal[$tp->username]['nama'] ?? null, 'kode' => $s?->pelanggan_kode ?? $kenal[$tp->username]['kode'] ?? null,
                'router' => $s?->perangkat?->nama, 'ip' => $s?->ip, 'terlihat' => $s?->terlihat_at?->toIso8601String(),
                'isolir' => in_array($tp->billing_state, TitikPelanggan::STATE_ABAIKAN, true), 'pppoe_id' => $s?->id,
                'paket' => $s?->paket ?? $kenal[$tp->username]['paket'] ?? null,
                // angka putaran terakhir; saat offline nilai ping lama tidak ikut ditampilkan
                'unduh' => $s?->online ? $s->unduh_bps : null, 'unggah' => $s?->online ? $s->unggah_bps : null,
                'ping' => $s?->online && $s->kualitas ? $s->ping_ms : null, 'loss' => $s?->online && $s->kualitas ? $s->ping_loss : null,
                'kualitas' => $s?->online ? $s->kualitas : null,
            ];
        })->values();

        $data = $titik->values()->map(fn (Titik $t) => [
            'id' => $t->id, 'rev' => $t->rev(), 'jenis' => $t->jenis, 'label_jenis' => $t->labelJenis(), 'nama' => $t->nama,
            'induk_id' => $t->induk_id && $titik->has($t->induk_id) ? $t->induk_id : null,
            'induk_asli' => $t->induk_id, // termasuk induk nonaktif (tidak tampil di peta), dipakai form edit supaya tidak hilang
            'lewat_id' => $t->lewat_id, // box yang hanya dilewati kabelnya
            'warna' => $t->warna, // warna line dari induknya (null = bawaan)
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
            'versi' => $versi,
            'waktu' => (Pengumpul::terakhir()['waktu'] ?? null),
            'titik' => $data,
            'patokan_warna' => Titik::patokanWarna(),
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
