@extends('nms.layout')
@section('judul', 'Mitra dedicated')
@section('isi')
<div class="atas"><h1>Mitra dedicated</h1></div>
<div class="panel">
  <h2>Belum aktif</h2>
  <p>Pemantauan mitra dedicated IP statis (PTP per VLAN) masih dimatikan.</p>
  <p class="redup">Untuk programmer: isi <span class="mono">NMS_MITRA_AKTIF=true</span>, key Klien API Billing read-only (NMS → Kelola → Kredensial),
    lalu jalankan <span class="mono">php artisan migrate</span>. Router yang memegang VLAN mitra harus sudah ditambahkan di Kelola dengan SNMP aktif.
    Detail: <span class="mono">docs/RANCANGAN-NMS.md</span>.</p>
</div>
@endsection
