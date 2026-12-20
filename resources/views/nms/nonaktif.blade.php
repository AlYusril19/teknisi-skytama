@extends('nms.layout')
@section('judul', 'NMS belum aktif')
@section('isi')
<div class="atas"><h1>Monitoring jaringan (NMS)</h1></div>
<div class="panel">
  <h2>Modul belum aktif</h2>
  <p>Modul NMS masih dimatikan, jadi belum ada data yang dikumpulkan.</p>
  <p class="redup">Untuk programmer: isi <span class="mono">NMS_AKTIF=true</span> dan community SNMP read-only
    (<span class="mono">NMS_SNMP_COMMUNITY</span>) di <span class="mono">.env</span>, jalankan <span class="mono">php artisan migrate</span>,
    lalu pastikan cron <span class="mono">schedule:run</span> berjalan. Langkah lengkap: <span class="mono">docs/RANCANGAN-NMS.md</span>.</p>
</div>
@endsection
