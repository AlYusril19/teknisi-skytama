@extends('nms.layout')
@section('judul', 'Pelanggan PPPoE')
@section('isi')
<div class="atas"><h1>Pelanggan PPPoE</h1></div>
<div class="panel">
  <h2>Belum aktif</h2>
  <p>Pemantauan bandwidth per pelanggan PPPoE masih dimatikan.</p>
  <p class="redup">Untuk programmer: isi <span class="mono">NMS_PPPOE_AKTIF=true</span> (dan <span class="mono">NMS_PING_PELANGGAN=true</span> untuk ping kualitas),
    key Klien API Billing read-only di <span class="mono">NMS_BILLING_API_KEY</span>, lalu jalankan <span class="mono">php artisan migrate</span>.
    Router distribusi harus sudah ditambahkan di Kelola dengan SNMP aktif. Detail: <span class="mono">docs/RANCANGAN-NMS.md</span>.</p>
</div>
@endsection
