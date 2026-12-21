@extends('nms.layout')
@section('judul', 'Peta pelanggan')
@section('isi')
<div class="atas"><h1>Peta pelanggan</h1></div>
<div class="panel">
  <h2>Belum aktif</h2>
  <p>Peta pelanggan per OLT, PON, ODC, dan ODP masih dimatikan.</p>
  <p class="redup">Untuk programmer: aktifkan dulu pemantauan PPPoE (<span class="mono">NMS_PPPOE_AKTIF=true</span>), lalu isi
    <span class="mono">NMS_PETA_PELANGGAN=true</span> dan jalankan <span class="mono">php artisan migrate</span>.
    Detail: <span class="mono">docs/RANCANGAN-NMS-PETA-PELANGGAN.md</span>.</p>
</div>
@endsection
