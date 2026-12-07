<?php

namespace App\Http\Controllers;

use App\Models\JenisPekerjaan;
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Master jenis pekerjaan work order. Tidak ada hapus: jenis yang tidak dipakai dinonaktifkan. */
class JenisPekerjaanController extends Controller
{
    public function index()
    {
        $jenis = JenisPekerjaan::orderBy('urutan')->orderBy('nama')->get();

        return view('admin.fsm.jenis_pekerjaan', compact('jenis'));
    }

    public function store(Request $request)
    {
        $data = $this->data($request);
        $data['kode'] = $this->kodeUnik($request->input('kode') ?: $data['nama']);
        $data['urutan'] = (int) JenisPekerjaan::max('urutan') + 1;
        $jenis = JenisPekerjaan::create($data);
        Audit::catat('jenis_pekerjaan.buat', $jenis, null, 'Jenis pekerjaan ' . $jenis->nama . ' dibuat', null, $jenis->only(array_keys($data)));

        return back()->with('success', 'Jenis pekerjaan "' . $jenis->nama . '" ditambahkan.');
    }

    public function update(Request $request, JenisPekerjaan $jenisPekerjaan)
    {
        $jenisPekerjaan->fill($this->data($request));
        [$sebelum, $sesudah] = Audit::perubahan($jenisPekerjaan);
        $jenisPekerjaan->save();
        if ($sesudah) {
            Audit::catat('jenis_pekerjaan.ubah', $jenisPekerjaan, null, 'Jenis pekerjaan ' . $jenisPekerjaan->nama . ' diubah', $sebelum, $sesudah);
        }

        return back()->with('success', 'Jenis pekerjaan "' . $jenisPekerjaan->nama . '" diperbarui.');
    }

    private function data(Request $request): array
    {
        $data = $request->validate([
            'nama' => 'required|string|max:100',
            'tingkat_kesulitan' => ['required', 'integer', Rule::in(array_keys(JenisPekerjaan::KESULITAN))],
            'durasi_standar_menit' => 'required|integer|min:5|max:2880',
            'bobot_kpi' => 'required|numeric|min:0|max:10',
            'keterangan' => 'nullable|string|max:255',
        ]);
        $data['perlu_qc'] = $request->boolean('perlu_qc');
        $data['perlu_pelanggan'] = $request->boolean('perlu_pelanggan');
        if (\Illuminate\Support\Facades\Schema::hasColumn('jenis_pekerjaan', 'garansi')) {
            $data['garansi'] = $request->boolean('garansi');
        }
        $data['aktif'] = $request->boolean('aktif');

        return $data;
    }

    private function kodeUnik(string $dasar): string
    {
        $kode = Str::limit(Str::slug($dasar, '_'), 26, '') ?: 'jenis';
        $hasil = $kode;
        for ($i = 2; JenisPekerjaan::where('kode', $hasil)->exists(); $i++) {
            $hasil = $kode . '_' . $i;
        }

        return $hasil;
    }
}
