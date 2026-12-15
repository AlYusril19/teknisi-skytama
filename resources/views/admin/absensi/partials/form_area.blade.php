{{-- Form tambah / ubah area kerja absensi. $aksi, $metode, $ar (null = baru). --}}
<form method="POST" action="{{ $aksi }}" class="row g-2 align-items-end">
    @csrf
    @if ($metode !== 'POST') @method($metode) @endif
    <div class="col-md-3">
        <label class="form-label small mb-0">Nama area</label>
        <input type="text" name="nama" class="form-control form-control-sm" maxlength="100" required value="{{ $ar->nama ?? '' }}" placeholder="Kantor pusat">
    </div>
    <div class="col-md-4">
        <label class="form-label small mb-0">Titik (lat,lng atau tautan Google Maps)</label>
        <div class="input-group input-group-sm">
            <input type="text" name="titik" class="form-control" maxlength="500" required value="{{ $ar ? $ar->lat . ',' . $ar->lng : '' }}" placeholder="-7.2575,112.7521" data-titik>
            <button type="button" class="btn btn-outline-secondary" title="Pakai lokasi saya sekarang"
                onclick="const i=this.previousElementSibling; if(!navigator.geolocation){alert('Browser tidak mendukung lokasi');return;} navigator.geolocation.getCurrentPosition(p=>{i.value=p.coords.latitude.toFixed(7)+','+p.coords.longitude.toFixed(7);},e=>alert('Lokasi tidak didapat: '+e.message),{enableHighAccuracy:true,timeout:20000});"><i class="bx bx-current-location"></i></button>
        </div>
    </div>
    <div class="col-md-2">
        <label class="form-label small mb-0">Radius (m)</label>
        <input type="number" name="radius_m" class="form-control form-control-sm" min="10" max="5000" required value="{{ $ar->radius_m ?? 100 }}">
    </div>
    <div class="col-md-1">
        <div class="form-check">
            <input type="hidden" name="aktif" value="0">
            <input class="form-check-input" type="checkbox" name="aktif" value="1" @checked($ar ? $ar->aktif : true)>
            <label class="form-check-label small">Aktif</label>
        </div>
    </div>
    <div class="col-md-2"><button class="btn btn-sm btn-primary w-100">{{ $ar ? 'Simpan' : 'Tambah' }}</button></div>
</form>
