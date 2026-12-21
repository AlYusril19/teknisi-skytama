<?php

namespace App\Http\Controllers\Nms;

use App\Http\Controllers\Controller;
use App\Nms\Models\InterfaceNms;
use App\Nms\Models\Kejadian;
use App\Nms\Models\Perangkat;
use App\Nms\Models\Tautan;
use App\Nms\Pengumpul;
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Kelola NMS (izin nms.kelola): perangkat, link peta, posisi peta, periksa sekarang. */
class KelolaNmsController extends Controller
{
    public function index()
    {
        if (! Pengumpul::aktif()) {
            return response()->view('nms.nonaktif');
        }
        $perangkat = Perangkat::orderByRaw("FIELD(jenis, 'server', 'router_core', 'router_distribusi', 'isp', 'acuan')")->orderBy('nama')->get();

        return view('nms.kelola', [
            'perangkat' => $perangkat,
            'router' => $perangkat->whereIn('jenis', ['router_core', 'router_distribusi']),
            'simpul' => $perangkat->whereIn('jenis', Perangkat::SIMPUL),
            'tautan' => Tautan::with('a', 'b')->orderBy('id')->get(),
            // nama + comment interface (ifAlias dari SNMP) supaya mudah memilih port saat menghubungkan router
            'interfaces' => InterfaceNms::orderBy('nama')->get(['perangkat_id', 'nama', 'alias'])->groupBy('perangkat_id')
                ->map(fn ($c) => $c->map(fn ($i) => ['n' => $i->nama, 'a' => $i->alias])->values()),
            'aliasIf' => InterfaceNms::whereNotNull('alias')->get(['perangkat_id', 'nama', 'alias'])->mapWithKeys(fn ($i) => [$i->perangkat_id . '|' . $i->nama => $i->alias]),
            'daftarGrup' => $perangkat->pluck('grup')->filter()->unique()->sort()->values(),
            'snmpDefault' => filled(config('nms.snmp.community')) || filled(config('nms.snmp.v3_user')),
            'notif' => \App\Nms\NotifikasiNms::pengaturan(),
            'mikrotikAktif' => \App\Nms\Probe\ProbeMikrotik::aktif(),
        ]);
    }

    private function aturan(?Perangkat $p = null): array
    {
        return [
            'nama' => ['required', 'string', 'max:80'],
            'grup' => ['nullable', 'string', 'max:60'],
            'jenis' => ['required', Rule::in(array_keys(Perangkat::JENIS))],
            'ip' => ['nullable', 'ip', Rule::requiredIf(fn () => in_array(request('jenis'), ['router_core', 'router_distribusi', 'acuan'], true))],
            'induk_id' => ['nullable', 'integer', Rule::requiredIf(fn () => request('jenis') === 'isp'), Rule::exists('nms_perangkat', 'id')->whereIn('jenis', ['router_core', 'router_distribusi'])],
            'lewat_id' => ['nullable', 'integer', 'different:induk_id', Rule::exists('nms_perangkat', 'id')->whereIn('jenis', ['router_core', 'router_distribusi'])],
            'peran_isp' => ['nullable', Rule::in(['utama', 'backup'])],
            'urutan' => ['nullable', 'integer', 'min:1', 'max:20'],
            'if_wan' => ['nullable', 'string', 'max:64'],
            'uji_lewat' => ['nullable', Rule::in(array_keys(\App\Nms\Probe\RouterOsApi::LEWAT))],
            'uji_nilai' => ['nullable', 'required_with:uji_lewat', 'string', 'max:64', 'regex:/^[A-Za-z0-9._:\/@+\-]+$/'],
            'snmp_aktif' => ['nullable', 'boolean'],
            'snmp_versi' => ['nullable', Rule::in(['2c', '3'])],
            'snmp_community' => ['nullable', 'string', 'max:120'],
            'hapus_community' => ['nullable', 'boolean'],
            'aktif' => ['nullable', 'boolean'],
            'catatan' => ['nullable', 'string', 'max:255'],
        ];
    }

    private function isi(array $d, ?Perangkat $p = null): array
    {
        $isi = [
            'nama' => $d['nama'], 'jenis' => $d['jenis'], 'ip' => $d['ip'] ?? null,
            'grup' => filled($d['grup'] ?? null) ? trim(preg_replace('/\s+/', ' ', $d['grup'])) : null,
            'induk_id' => $d['jenis'] === 'isp' ? ($d['induk_id'] ?? null) : null,
            'lewat_id' => $d['jenis'] === 'isp' ? ($d['lewat_id'] ?? null) : null,
            'peran_isp' => $d['jenis'] === 'isp' ? ($d['peran_isp'] ?? 'utama') : null,
            'urutan' => (int) ($d['urutan'] ?? 1),
            'if_wan' => $d['jenis'] === 'isp' ? ($d['if_wan'] ?? null) : null,
            'uji_lewat' => $d['jenis'] === 'isp' && filled($d['uji_nilai'] ?? null) ? ($d['uji_lewat'] ?? null) : null,
            'uji_nilai' => $d['jenis'] === 'isp' && filled($d['uji_lewat'] ?? null) ? ($d['uji_nilai'] ?? null) : null,
            'snmp_aktif' => in_array($d['jenis'], ['router_core', 'router_distribusi'], true) && ! empty($d['snmp_aktif']),
            'snmp_versi' => $d['snmp_versi'] ?? null,
            'aktif' => ! array_key_exists('aktif', $d) || ! empty($d['aktif']),
            'catatan' => $d['catatan'] ?? null,
        ];
        if (filled($d['snmp_community'] ?? null)) {
            $isi['snmp_community'] = $d['snmp_community'];
        } elseif (! empty($d['hapus_community'])) {
            $isi['snmp_community'] = null;
        }

        return $isi;
    }

    public function simpanPerangkat(Request $request)
    {
        $d = $request->validate($this->aturan());
        $p = Perangkat::create($this->isi($d));
        Audit::catat('nms.perangkat.tambah', $p, null, "Tambah perangkat NMS {$p->nama} ({$p->labelJenis()})");

        return redirect()->route('nms.kelola')->with('success', "Perangkat {$p->nama} ditambahkan.");
    }

    public function ubahPerangkat(Request $request, Perangkat $perangkat)
    {
        $d = $request->validate($this->aturan($perangkat));
        if ((int) ($d['induk_id'] ?? 0) === $perangkat->id) {
            return back()->withErrors(['induk_id' => 'Router induk tidak boleh perangkat itu sendiri.']);
        }
        $perangkat->update($this->isi($d, $perangkat));
        Audit::catat('nms.perangkat.ubah', $perangkat, null, "Ubah perangkat NMS {$perangkat->nama}");

        return redirect()->route('nms.kelola')->with('success', "Perangkat {$perangkat->nama} disimpan.");
    }

    public function hapusPerangkat(Perangkat $perangkat)
    {
        DB::transaction(function () use ($perangkat) {
            Tautan::where('a_perangkat_id', $perangkat->id)->orWhere('b_perangkat_id', $perangkat->id)->delete();
            Perangkat::where('induk_id', $perangkat->id)->update(['induk_id' => null]);
            Perangkat::where('lewat_id', $perangkat->id)->update(['lewat_id' => null]);
            Tautan::where('trafik_perangkat_id', $perangkat->id)->update(['trafik_perangkat_id' => null, 'trafik_if' => null]);
            InterfaceNms::where('perangkat_id', $perangkat->id)->delete();
            DB::table('nms_sampel')->where('perangkat_id', $perangkat->id)->delete();
            DB::table('nms_rollup')->where('perangkat_id', $perangkat->id)->delete();
            Kejadian::where('perangkat_id', $perangkat->id)->whereNull('selesai')->update(['selesai' => now()]);
            $perangkat->delete();
        });
        Audit::catat('nms.perangkat.hapus', 'Perangkat', $perangkat->id, "Hapus perangkat NMS {$perangkat->nama}");

        return redirect()->route('nms.kelola')->with('success', "Perangkat {$perangkat->nama} dihapus.");
    }

    /** "Trafik diukur di": kedua isian kosong = pakai interface ujung link. */
    private function rapikanTrafik(array $d): array
    {
        $if = filled($d['trafik_if'] ?? null) ? trim($d['trafik_if']) : null;
        $d['trafik_if'] = $if;
        $d['trafik_perangkat_id'] = $if ? (int) $d['trafik_perangkat_id'] : null;

        return $d;
    }

    private function aturanTautan(): array
    {
        $simpul = Rule::exists('nms_perangkat', 'id')->whereIn('jenis', Perangkat::SIMPUL);

        return [
            'a_perangkat_id' => ['required', 'integer', $simpul],
            'a_if' => ['nullable', 'string', 'max:64'],
            'b_perangkat_id' => ['required', 'integer', 'different:a_perangkat_id', $simpul],
            'b_if' => ['nullable', 'string', 'max:64'],
            'kapasitas_mbps' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'jenis' => ['required', Rule::in(array_keys(Tautan::JENIS))],
            'label' => ['nullable', 'string', 'max:80'],
            'ping_ip' => ['nullable', 'ip'],
            'ping_if' => ['nullable', 'string', 'max:64', 'regex:/^[^\x00-\x1f]+$/u'],
            // trafik diukur di interface perangkat lain (mis. VLAN master di router core)
            'trafik_perangkat_id' => ['nullable', 'required_with:trafik_if', 'integer', Rule::exists('nms_perangkat', 'id')->whereIn('jenis', ['router_core', 'router_distribusi'])],
            'trafik_if' => ['nullable', 'string', 'max:64'],
            'ping_aktif' => ['nullable', 'boolean'],
        ];
    }

    public function simpanTautan(Request $request)
    {
        $d = $request->validate($this->aturanTautan());
        $d['ping_aktif'] = ! array_key_exists('ping_aktif', $d) || ! empty($d['ping_aktif']);
        $d['ping_if'] = filled($d['ping_if'] ?? null) ? trim($d['ping_if']) : null;
        $d = $this->rapikanTrafik($d);
        $t = Tautan::create($d);
        Audit::catat('nms.tautan.tambah', $t, null, 'Tambah link NMS ' . $t->nama());

        return redirect()->route('nms.kelola')->with('success', 'Link ' . $t->nama() . ' ditambahkan.');
    }

    /**
     * Ubah link. Dari tombol Ubah (semua kolom: ujung, interface, kapasitas, jenis, label, ping) atau
     * dari form ping di tabel (hanya ping_ip & ping_aktif, tanpa a_perangkat_id).
     */
    public function ubahTautan(Request $request, Tautan $tautan)
    {
        if (! $request->has('a_perangkat_id')) {
            $d = $request->validate(['ping_ip' => ['nullable', 'ip'], 'ping_aktif' => ['nullable', 'boolean']]);
            $tautan->update(['ping_ip' => $d['ping_ip'] ?? null, 'ping_aktif' => ! empty($d['ping_aktif'])]
                + (empty($d['ping_aktif']) ? ['ping_ok' => null, 'ping_ms' => null, 'ping_loss' => null, 'ping_error' => null] : []));
            Audit::catat('nms.tautan.ubah', $tautan, null, 'Ubah ping link NMS ' . $tautan->nama());

            return redirect()->to(route('nms.kelola') . '#tautan')->with('success', 'Link ' . $tautan->nama() . ' disimpan.');
        }

        $d = $request->validate($this->aturanTautan());
        $d['ping_aktif'] = ! empty($d['ping_aktif']);
        $d['a_if'] = filled($d['a_if'] ?? null) ? trim($d['a_if']) : null;
        $d['b_if'] = filled($d['b_if'] ?? null) ? trim($d['b_if']) : null;
        $d['ping_if'] = filled($d['ping_if'] ?? null) ? trim($d['ping_if']) : null;
        $d = $this->rapikanTrafik($d);
        $namaLama = $tautan->nama();
        $tautan->fill($d);
        $ujungBerubah = $tautan->isDirty(['a_perangkat_id', 'b_perangkat_id', 'a_if', 'b_if', 'ping_ip', 'ping_if']);
        if ($ujungBerubah || ! $d['ping_aktif']) {
            // hasil ping & status lama tidak berlaku lagi untuk ujung / interface baru; diukur ulang putaran berikutnya
            $tautan->fill(['ping_ok' => null, 'ping_ms' => null, 'ping_loss' => null, 'ping_error' => null, 'ping_at' => null]);
        }
        if ($tautan->isDirty(['a_perangkat_id', 'b_perangkat_id', 'a_if', 'b_if'])) {
            $tautan->fill(['status' => 'unknown', 'status_sejak' => now()]);
            Kejadian::where('tautan_id', $tautan->id)->whereNull('selesai')->update(['selesai' => now()]);
        }
        $tautan->save();
        $tautan->load('a', 'b');
        Audit::catat('nms.tautan.ubah', $tautan, null, "Ubah link NMS {$namaLama}" . ($namaLama !== $tautan->nama() ? ' → ' . $tautan->nama() : ''));

        return redirect()->to(route('nms.kelola') . '#tautan')->with('success', 'Link ' . $tautan->nama() . ' diperbarui.');
    }

    public function hapusTautan(Tautan $tautan)
    {
        $nama = $tautan->nama();
        DB::table('nms_sampel')->where('sensor', 'link')->where('interface_id', $tautan->id)->delete();
        DB::table('nms_rollup')->where('sensor', 'link')->where('interface_id', $tautan->id)->delete();
        Kejadian::where('tautan_id', $tautan->id)->whereNull('selesai')->update(['selesai' => now()]);
        $tautan->delete();
        Audit::catat('nms.tautan.hapus', 'Tautan', $tautan->id, "Hapus link NMS {$nama}");

        return redirect()->route('nms.kelola')->with('success', "Link {$nama} dihapus.");
    }

    /** Simpan posisi node peta (hasil geser). */
    public function simpanPosisi(Request $request)
    {
        $d = $request->validate([
            'posisi' => ['required', 'array', 'max:500'],
            'posisi.*.id' => ['required', 'integer'],
            'posisi.*.x' => ['required', 'integer', 'between:-5000,10000'],
            'posisi.*.y' => ['required', 'integer', 'between:-5000,10000'],
        ]);
        foreach ($d['posisi'] as $p) {
            Perangkat::where('id', $p['id'])->update(['peta_x' => $p['x'], 'peta_y' => $p['y']]);
        }

        return response()->json(['ok' => true]);
    }

    /** Jalankan satu putaran sekarang (dibatasi sekali per menit supaya tidak membebani server). */
    public function simpanNotifikasi(Request $request)
    {
        $d = $request->validate([
            'aktif' => ['nullable', 'boolean'],
            'chat' => ['nullable', 'string', 'max:300', Rule::requiredIf(fn () => $request->boolean('aktif'))],
            'jenis' => ['nullable', 'array'],
            'jenis.*' => [Rule::in(array_keys(\App\Nms\Models\Kejadian::JENIS))],
            'pulih' => ['nullable', 'boolean'],
            'tunda' => ['nullable', Rule::in(array_keys(\App\Nms\NotifikasiNms::TUNDA))],
        ], ['chat.required' => 'Isi minimal satu chat ID Telegram sebelum mengaktifkan notifikasi.']);
        if (filled($d['chat'] ?? null) && ! \App\Nms\NotifikasiNms::daftarChat($d['chat'])) {
            return back()->withErrors(['chat' => 'Chat ID tidak sah. Contoh: 123456789, -1001234567890 (grup), atau @namakanal.'])->withInput();
        }
        \App\Nms\NotifikasiNms::simpan($d, session('user_id'));
        Audit::catat('nms.notifikasi', null, null, 'Notifikasi Telegram NMS ' . (! empty($d['aktif']) ? 'diaktifkan' : 'dinonaktifkan'));

        return back()->with('success', 'Pengaturan notifikasi Telegram disimpan' . (! empty($d['aktif']) ? ' dan aktif.' : ' (nonaktif).'));
    }

    public function ujiNotifikasi(\App\Nms\NotifikasiNms $notif)
    {
        if (! \App\Nms\NotifikasiNms::tokenAda()) {
            return back()->with('error', 'Token bot Telegram belum diisi (bagian Kredensial di bawah).');
        }
        $chat = \App\Nms\NotifikasiNms::pengaturan()['chat'];
        if (! \App\Nms\NotifikasiNms::daftarChat($chat)) {
            return back()->with('error', 'Simpan chat ID Telegram dulu.');
        }
        if (! Cache::add('nms:uji-telegram', 1, 30)) {
            return back()->with('error', 'Pesan uji baru saja dikirim. Coba lagi sebentar lagi.');
        }
        $ok = $notif->kirim("✅ <b>NMS Skytama</b>\nPesan uji notifikasi monitoring jaringan dari " . e((string) session('user_name')) . '.', $chat);
        Audit::catat('nms.notifikasi', null, null, 'Kirim pesan uji Telegram NMS: ' . ($ok ? 'berhasil' : 'gagal'));

        return back()->with($ok ? 'success' : 'error', $ok ? 'Pesan uji terkirim. Cek Telegram.'
            : 'Pesan uji gagal. Pastikan bot sudah di-Start oleh akun tujuan / sudah dimasukkan ke grup, dan chat ID benar.');
    }

    public function simpanKredensial(Request $request)
    {
        $d = $request->validate([
            'billing_key' => ['nullable', 'string', 'max:200'],
            'telegram_token' => ['nullable', 'string', 'max:100', 'regex:/^\d{5,15}:[A-Za-z0-9_-]{20,60}$/'],
            'mikrotik_user' => ['nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9._@-]+$/'],
            'mikrotik_password' => ['nullable', 'string', 'max:128'],
            'hapus' => ['nullable', 'array'],
            'hapus.*' => [Rule::in(array_keys(\App\Nms\KredensialNms::DAFTAR))],
        ], ['telegram_token.regex' => 'Format token bot tidak sah (contoh 123456789:AAH…).', 'mikrotik_user.regex' => 'User hanya huruf, angka, titik, minus, garis bawah.']);
        $ubah = \App\Nms\KredensialNms::simpan($d, $d['hapus'] ?? [], session('user_id'));
        if (! $ubah) {
            return back()->with('error', 'Tidak ada kredensial yang diubah.');
        }
        Cache::forget('nms:billing:pppoe');
        // hanya nama kolom yang dicatat, bukan nilainya
        Audit::catat('nms.kredensial', null, null, 'Kredensial NMS diubah: ' . implode(', ', $ubah));

        return back()->with('success', 'Kredensial disimpan (terenkripsi): ' . implode(', ', array_map(fn ($n) => \App\Nms\KredensialNms::DAFTAR[$n][3], $ubah)) . '.');
    }

    public function ujiKredensial(Request $request, \App\Nms\BillingNms $billing, \App\Nms\Probe\PengujiMikrotik $mikrotik)
    {
        $d = $request->validate([
            'jenis' => ['required', Rule::in(['billing', 'telegram', 'mikrotik'])],
            'router' => ['nullable', 'integer', Rule::requiredIf(fn () => $request->input('jenis') === 'mikrotik'),
                Rule::exists('nms_perangkat', 'id')->whereIn('jenis', ['router_core', 'router_distribusi'])],
        ]);
        if (! Cache::add('nms:uji-kredensial:' . $d['jenis'], 1, 10)) {
            return back()->with('error', 'Uji baru saja dijalankan. Coba lagi beberapa detik lagi.');
        }
        try {
            $pesan = match ($d['jenis']) {
                'billing' => $billing->uji(),
                'telegram' => app(\App\Nms\NotifikasiNms::class)->ujiToken(),
                'mikrotik' => 'Login API berhasil ke router "' . $mikrotik->identitas(Perangkat::findOrFail($d['router'])) . '".',
            };
            $hasil = ['success', $pesan];
        } catch (\Throwable $e) {
            $hasil = ['error', 'Uji ' . $d['jenis'] . ' gagal: ' . $e->getMessage()];
        }
        Audit::catat('nms.kredensial', null, null, 'Uji kredensial ' . $d['jenis'] . ': ' . ($hasil[0] === 'success' ? 'berhasil' : 'gagal'));

        return back()->with($hasil[0], $hasil[1]);
    }

    public function periksa(Pengumpul $pengumpul)
    {
        abort_unless(Pengumpul::aktif(), 404);
        if (! Cache::add('nms:periksa-manual', 1, 60)) {
            return back()->with('error', 'Pemeriksaan baru saja dijalankan. Coba lagi dalam satu menit.');
        }
        $h = $pengumpul->jalankan();
        Audit::catat('nms.periksa', null, null, "Periksa NMS manual: {$h['perangkat']} perangkat, {$h['lama_detik']} detik");

        return back()->with('success', "Pemeriksaan selesai: {$h['perangkat']} perangkat dalam {$h['lama_detik']} detik.");
    }
}
