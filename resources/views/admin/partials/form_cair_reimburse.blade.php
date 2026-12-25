{{-- Form "Tandai dicairkan" satu teknisi (semua reimburse disetujui yang belum dicairkan, sekaligus).
     Dipakai di Pencairan Reimburse & Klaim per Teknisi. Butuh: $uid, $periode, $daftar, $total, $rek (RekeningUser|null),
     $rekeningSumber, $buka (tampilkan old()/error), $namaTeknisi, opsional $kembali ('teknisi'). JS cara pencairan: data-metode. --}}
<form method="POST" action="{{ route('pencairan-reimburse.cairkan') }}" enctype="multipart/form-data" class="border rounded p-3 mt-3 bg-lighter" data-satu-kali>
    @csrf
    @if (! empty($kembali))
        <input type="hidden" name="kembali" value="{{ $kembali }}">
    @endif
    <input type="hidden" name="user_id" value="{{ $uid }}">
    <input type="hidden" name="periode" value="{{ $periode }}">
    @foreach ($daftar as $r)<input type="hidden" name="reimburse_ids[]" value="{{ $r->id }}">@endforeach
    @if ($buka && $errors->any())
        <div class="alert alert-danger small py-2"><ul class="mb-0 ps-3">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
    @endif
    <div class="row g-2">
        <div class="col-md-4">
            <label class="form-label" for="metode{{ $uid }}">Cara</label>
            <select class="form-select" id="metode{{ $uid }}" name="metode" data-metode>
                @foreach (\App\Models\PencairanReimburse::METODE as $k => $v)
                    <option value="{{ $k }}" @selected(($buka ? old('metode') : ($rek ? 'transfer' : 'tunai')) === $k) @disabled($k === 'transfer' && ! $rek)>{{ $v }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-4">
            <label class="form-label" for="tanggal{{ $uid }}">Tanggal bayar</label>
            <input type="date" class="form-control" id="tanggal{{ $uid }}" name="tanggal_bayar" value="{{ $buka ? old('tanggal_bayar', date('Y-m-d')) : date('Y-m-d') }}" max="{{ date('Y-m-d') }}" required>
        </div>
        <div class="col-md-4" data-khusus="tunai">
            <label class="form-label" for="kas{{ $uid }}">Dari kas</label>
            <select class="form-select" id="kas{{ $uid }}" name="kas_id">
                <option value="">Pilih kas</option>
                @foreach (\App\Models\KasTunai::aktif()->urut()->get() as $kas)<option value="{{ $kas->id }}" @selected($buka && (string) old('kas_id') === (string) $kas->id)>{{ $kas->nama }}</option>@endforeach

            </select>
        </div>
        <div class="col-md-4" data-khusus="transfer">
            <label class="form-label" for="sumber{{ $uid }}">Dari rekening</label>
            <select class="form-select" id="sumber{{ $uid }}" name="rekening_sumber_id">
                <option value="">Pilih rekening</option>
                @foreach ($rekeningSumber as $rs)<option value="{{ $rs->id }}" @selected($buka && (string) old('rekening_sumber_id') === (string) $rs->id)>{{ $rs->label() }}</option>@endforeach
            </select>
        </div>
        <div class="col-md-4" data-khusus="transfer">
            <label class="form-label" for="waktu{{ $uid }}">Waktu transfer</label>
            <input type="datetime-local" class="form-control" id="waktu{{ $uid }}" name="waktu_transfer" onchange="if (this.value) this.form.tanggal_bayar.value = this.value.slice(0, 10)" value="{{ $buka ? old('waktu_transfer') : '' }}" max="{{ now()->format('Y-m-d\TH:i') }}">
        </div>
        <div class="col-md-4" data-khusus="transfer tunai">
            <label class="form-label" for="ref{{ $uid }}">No. referensi</label>
            <input type="text" class="form-control" id="ref{{ $uid }}" name="nomor_referensi" maxlength="64" value="{{ $buka ? old('nomor_referensi') : '' }}" placeholder="Opsional">
        </div>
        <div class="col-md-4" data-khusus="transfer tunai">
            <label class="form-label" for="bukti{{ $uid }}">Bukti</label>
            <input type="file" class="form-control" id="bukti{{ $uid }}" name="bukti" accept="image/*">
        </div>
        <div class="col-md-4">
            <label class="form-label" for="catatan{{ $uid }}">Catatan</label>
            <input type="text" class="form-control" id="catatan{{ $uid }}" name="catatan" maxlength="255" value="{{ $buka ? old('catatan') : '' }}" placeholder="Wajib bila sudah dibayar sebelumnya">
        </div>
    </div>
    <div class="small text-muted mt-2" data-khusus="sudah_dibayar">
        Untuk reimburse lama yang sudah dibayar di luar sistem: dicatat agar tidak dibayar dua kali, teknisi tidak diberi notifikasi.
    </div>
    <button type="submit" class="btn btn-success mt-3" onclick="return confirm('Tandai {{ formatRupiah($total) }} untuk {{ e($namaTeknisi) }} sudah dicairkan?')">
        <i class="bx bx-check me-1"></i> Tandai dicairkan
    </button>
</form>
