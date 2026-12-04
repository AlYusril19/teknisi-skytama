{{-- Isian pengajuan reimburse BBM. $nilai: model Reimburse (ubah), old() sebagai objek, atau null; $kendaraans; opsional $notaLama (URL). --}}
@php
    $v = fn ($k, $d = null) => $nilai->{$k} ?? $d;
    $tgl = $v('tanggal_beli');
    $tgl = $tgl instanceof \Carbon\Carbon ? $tgl->toDateString() : ($tgl ?: now()->toDateString());
    $nominal = $v('nominal');
    $notaLama = $notaLama ?? null;
@endphp
<div class="mb-3">
    <label class="form-label">Kendaraan yang diisi bensin</label>
    <select name="kendaraan_id" class="form-select pilih-kendaraan-reimburse" required>
        <option value="">Pilih kendaraan</option>
        @foreach ($kendaraans->groupBy(fn ($k) => $k->kepemilikan === 'pribadi' ? 'Kendaraan mandiri' : 'Kendaraan kantor') as $grup => $daftar)
            <optgroup label="{{ $grup }}">
                @foreach ($daftar as $k)
                    <option value="{{ $k->id }}" data-pribadi="{{ $k->kepemilikan === 'pribadi' ? 1 : 0 }}" @selected((string) $v('kendaraan_id') === (string) $k->id)>
                        {{ $k->nama }} ({{ $k->jenis }})
                    </option>
                @endforeach
            </optgroup>
        @endforeach
    </select>
    <div class="form-text info-kendaraan"></div>
</div>
<div class="row g-2 mb-3">
    <div class="col-6">
        <label class="form-label">Tanggal beli</label>
        <input type="date" name="tanggal_beli" class="form-control" required max="{{ now()->toDateString() }}" value="{{ $tgl }}">
    </div>
    <div class="col-6">
        <label class="form-label">Nominal struk</label>
        <div class="input-group">
            <span class="input-group-text">Rp</span>
            <input type="number" name="nominal" class="form-control" required min="1000" step="1" inputmode="numeric" placeholder="50000" value="{{ $nominal !== null && $nominal !== '' ? round((float) $nominal) : '' }}">
        </div>
    </div>
</div>
<div class="mb-3">
    <label class="form-label">Foto struk {!! $notaLama ? '<span class="text-muted small">(kosongkan jika tidak diganti)</span>' : '' !!}</label>
    <input type="file" name="foto_nota" class="form-control input-struk" accept="image/*" {{ $notaLama ? '' : 'required' }}>
    <div class="form-text">Pastikan nominal & tanggal di struk terbaca. Foto otomatis dikecilkan.</div>
    <img class="pratinjau-struk rounded border mt-2 {{ $notaLama ? '' : 'd-none' }}" src="{{ $notaLama }}" alt="pratinjau struk" style="max-height: 160px; max-width: 100%;">
</div>
<div class="mb-2">
    <label class="form-label">Keterangan <span class="text-muted small">(opsional)</span></label>
    <input type="text" name="keterangan" class="form-control" maxlength="255" placeholder="mis. isi bensin untuk ke lokasi PSB Kalikatir" value="{{ $v('keterangan') }}">
</div>
