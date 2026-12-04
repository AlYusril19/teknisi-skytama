@extends('layouts.app_sneat_admin')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
    <div>
        <h4 class="fw-bold mb-1">Ubah tagihan laporan</h4>
        <p class="text-muted mb-0">
            {{ $laporan->jenis_kegiatan }} · {{ $laporan->user['name'] ?? '-' }} ·
            {{ \Carbon\Carbon::parse($laporan->tanggal_kegiatan)->format('d-m-Y') }}
            {{ formatTime($laporan->jam_mulai) }}–{{ formatTime($laporan->jam_selesai) }}{{ $laporan->labelLewatHari() }}
        </p>
    </div>
    <a href="{{ route('laporan-admin.index') }}" class="btn btn-outline-secondary">Kembali ke laporan</a>
</div>

@if ($errors->any())
    <div class="alert alert-danger">
        <ul class="mb-0">
            @foreach ($errors->all() as $e)
                <li>{{ $e }}</li>
            @endforeach
        </ul>
    </div>
@endif

<form method="POST" action="{{ route('tagihan-laporan.update', $laporan->id) }}">
    @csrf
    @method('PUT')
    <div class="card mb-4">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th>Nama biaya</th>
                        <th style="width: 220px">Jumlah (Rp)</th>
                        <th class="text-center" style="width: 80px">Hapus</th>
                    </tr>
                </thead>
                <tbody id="baris-tagihan">
                    @foreach ($laporan->tagihan as $i => $t)
                        <tr>
                            <td>
                                <input type="hidden" name="baris[{{ $i }}][id]" value="{{ $t->id }}">
                                <input type="text" class="form-control" name="baris[{{ $i }}][nama_biaya]" value="{{ old("baris.$i.nama_biaya", $t->nama_biaya) }}" maxlength="255">
                                @if (!empty($t->rincian['manual']))
                                    <div class="small text-muted mt-1">diubah manual oleh {{ $t->rincian['manual']['oleh'] ?? '-' }} ({{ $t->rincian['manual']['pada'] ?? '' }})</div>
                                @endif
                            </td>
                            <td><input type="number" class="form-control text-end jumlah-tagihan" name="baris[{{ $i }}][total_biaya]" min="0" step="1" value="{{ old("baris.$i.total_biaya", round($t->total_biaya)) }}"></td>
                            <td class="text-center">
                                <input type="hidden" name="baris[{{ $i }}][hapus]" value="0">
                                <input class="form-check-input hapus-tagihan" type="checkbox" name="baris[{{ $i }}][hapus]" value="1">
                            </td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        <td>
                            <button type="button" class="btn btn-sm btn-outline-primary" id="tambah-baris"><i class="bx bx-plus"></i> Tambah baris</button>
                            <span class="small text-muted ms-2">Contoh: "Biaya Transport", "Biaya Kerja 2x (10% Off)".</span>
                        </td>
                        <td class="text-end"><strong id="total-tagihan">-</strong></td>
                        <td></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>

    <div class="card mb-4">
        <div class="card-body row g-3 align-items-end">
            <div class="col-md-4">
                <label class="form-label" for="diskon">Catatan diskon laporan</label>
                <div class="input-group">
                    <input type="number" class="form-control" id="diskon" name="diskon" min="0" max="100" step="0.01" value="{{ old('diskon', $laporan->diskon) }}">
                    <span class="input-group-text">%</span>
                </div>
            </div>
            <div class="col-md-8">
                <label class="form-label">Bantu hitung diskon</label>
                <div class="input-group">
                    <input type="number" class="form-control" id="persen-bantu" min="0" max="100" step="0.01" placeholder="%">
                    <button type="button" class="btn btn-outline-secondary" id="terapkan-diskon">Potong baris Kerja/Lembur/Transport</button>
                </div>
                <div class="form-text">Mengurangi angka di tabel (belum tersimpan sampai klik Simpan). Nama baris ditambah "(x% Off)".</div>
            </div>
        </div>
    </div>

    <div class="alert alert-warning small">
        Perubahan dicatat (siapa & kapan). Tagihan hanya bisa diubah selama laporan belum masuk penagihan.
    </div>

    <div class="d-flex justify-content-end gap-2 mb-4">
        <a href="{{ route('laporan-admin.index') }}" class="btn btn-outline-secondary">Batal</a>
        <button type="submit" class="btn btn-primary"><i class="bx bx-save me-1"></i> Simpan tagihan</button>
    </div>
</form>
@endsection

@section('js')
<script>
    (function () {
        const tbody = document.getElementById('baris-tagihan');
        const rupiah = n => 'Rp ' + Math.round(n || 0).toLocaleString('id-ID');
        function hitung() {
            let total = 0;
            tbody.querySelectorAll('tr').forEach(tr => {
                const hapus = tr.querySelector('.hapus-tagihan');
                const jml = tr.querySelector('.jumlah-tagihan');
                tr.classList.toggle('opacity-50', !!(hapus && hapus.checked));
                if (jml && !(hapus && hapus.checked)) total += Number(jml.value || 0);
            });
            document.getElementById('total-tagihan').textContent = rupiah(total);
        }
        tbody.addEventListener('input', hitung);
        tbody.addEventListener('change', hitung);

        document.getElementById('tambah-baris').addEventListener('click', () => {
            const i = 'b' + Date.now();
            const tr = document.createElement('tr');
            tr.innerHTML =
                '<td><input type="text" class="form-control" name="baris[' + i + '][nama_biaya]" maxlength="255" placeholder="Nama biaya" required></td>' +
                '<td><input type="number" class="form-control text-end jumlah-tagihan" name="baris[' + i + '][total_biaya]" min="0" step="1" required></td>' +
                '<td class="text-center"><button type="button" class="btn btn-sm btn-icon btn-outline-danger" title="Batal"><i class="bx bx-x"></i></button></td>';
            tr.querySelector('button').addEventListener('click', () => { tr.remove(); hitung(); });
            tbody.appendChild(tr);
        });

        document.getElementById('terapkan-diskon').addEventListener('click', () => {
            const persen = Number(document.getElementById('persen-bantu').value || 0);
            if (persen <= 0 || persen > 100) return;
            tbody.querySelectorAll('tr').forEach(tr => {
                const nama = tr.querySelector('input[name$="[nama_biaya]"]');
                const jml = tr.querySelector('.jumlah-tagihan');
                if (!nama || !jml || !/kerja|lembur|transport/i.test(nama.value)) return;
                jml.value = Math.round(Number(jml.value || 0) * (100 - persen) / 100);
                nama.value = nama.value.replace(/\s*\(\d+(\.\d+)?% Off\)/i, '') + ' (' + persen + '% Off)';
            });
            document.getElementById('diskon').value = persen;
            hitung();
        });
        hitung();
    })();
</script>
@endsection
