@php $id = $j?->id ?? 'baru'; @endphp
<div class="row g-3">
    <div class="col-md-5">
        <label class="form-label" for="nama-{{ $id }}">Nama</label>
        <input type="text" class="form-control" id="nama-{{ $id }}" name="nama" maxlength="100" value="{{ $j?->nama }}" required>
    </div>
    <div class="col-md-3">
        <label class="form-label" for="sulit-{{ $id }}">Tingkat kesulitan</label>
        <select class="form-select" id="sulit-{{ $id }}" name="tingkat_kesulitan">
            @foreach ($kesulitan as $k => $v)
                <option value="{{ $k }}" {{ ($j?->tingkat_kesulitan ?? 2) == $k ? 'selected' : '' }}>{{ $k }} · {{ $v }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-md-2">
        <label class="form-label" for="durasi-{{ $id }}">Durasi standar (menit)</label>
        <input type="number" class="form-control" id="durasi-{{ $id }}" name="durasi_standar_menit" min="5" max="2880" value="{{ $j?->durasi_standar_menit ?? 60 }}" required>
    </div>
    <div class="col-md-2">
        <label class="form-label" for="bobot-{{ $id }}">Bobot KPI</label>
        <input type="number" class="form-control" id="bobot-{{ $id }}" name="bobot_kpi" min="0" max="10" step="0.05" value="{{ $j?->bobot_kpi ?? 1 }}" required>
    </div>
    <div class="col-md-6">
        <label class="form-label" for="ket-{{ $id }}">Keterangan (opsional)</label>
        <input type="text" class="form-control" id="ket-{{ $id }}" name="keterangan" maxlength="255" value="{{ $j?->keterangan }}">
    </div>
    <div class="col-md-6 d-flex flex-wrap gap-3 align-items-end pb-2">
        <div class="form-check">
            <input class="form-check-input" type="checkbox" name="perlu_qc" value="1" id="qc-{{ $id }}" {{ ($j?->perlu_qc ?? true) ? 'checked' : '' }}>
            <label class="form-check-label" for="qc-{{ $id }}">Wajib QC</label>
        </div>
        <div class="form-check">
            <input class="form-check-input" type="checkbox" name="perlu_pelanggan" value="1" id="plg-{{ $id }}" {{ ($j?->perlu_pelanggan ?? true) ? 'checked' : '' }}>
            <label class="form-check-label" for="plg-{{ $id }}">Wajib pelanggan Billing</label>
        </div>
        @if (\Illuminate\Support\Facades\Schema::hasColumn('jenis_pekerjaan', 'garansi'))
        <div class="form-check" title="WO jenis ini untuk pelanggan yang baru selesai dikerjakan dihitung keluhan berulang (masa garansi) dan mengurangi KPI teknisi sebelumnya">
            <input class="form-check-input" type="checkbox" name="garansi" value="1" id="gar-{{ $id }}" {{ ($j?->garansi ?? true) ? 'checked' : '' }}>
            <label class="form-check-label" for="gar-{{ $id }}">Masuk garansi perbaikan (keluhan berulang)</label>
        </div>
        @endif
        <div class="form-check">
            <input class="form-check-input" type="checkbox" name="aktif" value="1" id="aktif-{{ $id }}" {{ ($j?->aktif ?? true) ? 'checked' : '' }}>
            <label class="form-check-label" for="aktif-{{ $id }}">Aktif</label>
        </div>
    </div>
</div>
