@extends('nms.layout')
@section('judul', 'Pelanggan PPPoE')
@php($F = \App\Nms\Format::class)
@section('isi')
<div class="atas">
  <div><h1>Pelanggan PPPoE</h1><div class="sub">Bandwidth rata-rata 5 menit dari SNMP router · status online resmi tetap dari Billing (menu Gangguan) · diperbarui tiap 5 menit</div></div>
</div>
@unless ($billingSiap)
  <div class="pesan info">Nama pelanggan &amp; IP belum terhubung: <span class="mono">NMS_BILLING_API_KEY</span> (Klien API Billing read-only) belum diisi. Daftar tampil dengan username PPPoE saja, dan ping kualitas tidak berjalan.</div>
@endunless
<div class="kartu-baris">
  <div class="kartu"><div class="lbl">Sesi online</div><div class="nilai">{{ $ringkas['online'] }}<small> / {{ $ringkas['total'] }}</small></div></div>
  <div class="kartu"><div class="lbl">Total unduh saat ini</div><div class="nilai" style="font-size:20px">{{ $F::bps($ringkas['unduh']) }}</div></div>
  <div class="kartu"><div class="lbl">Total unggah saat ini</div><div class="nilai" style="font-size:20px">{{ $F::bps($ringkas['unggah']) }}</div></div>
  <div class="kartu"><div class="lbl">Kuota hari ini (semua)</div><div class="nilai" style="font-size:20px">{{ $F::byte($ringkas['kuota_hari']) }}</div></div>
  @if ($pingAktif)
    <div class="kartu"><div class="lbl">Kualitas buruk / tak membalas</div><div class="nilai"><span style="color:var(--warn)">{{ $ringkas['buruk'] }}</span><small> / {{ $ringkas['tak_balas'] }}</small></div></div>
  @endif
</div>

<form class="panel form-grid" method="GET">
  <div><label>Cari</label><input name="cari" value="{{ $f['cari'] ?? '' }}" placeholder="nama, kode, username, IP"></div>
  <div><label>Router</label><select name="router"><option value="">Semua</option>@foreach ($router as $r)<option value="{{ $r->id }}" @selected((int) ($f['router'] ?? 0) === $r->id)>{{ $r->nama }}</option>@endforeach</select></div>
  <div><label>Status</label><select name="status">@foreach (['online' => 'Online', 'offline' => 'Offline', 'buruk' => 'Kualitas buruk', 'semua' => 'Semua'] as $k => $l)<option value="{{ $k }}" @selected($f['status'] === $k)>{{ $l }}</option>@endforeach</select></div>
  <div><label>Urutkan</label><select name="urut">@foreach (['trafik' => 'Trafik saat ini', 'hari' => 'Kuota hari ini', 'bulan' => 'Kuota bulan ini', 'ping' => 'Ping terburuk', 'nama' => 'Nama'] as $k => $l)<option value="{{ $k }}" @selected($f['urut'] === $k)>{{ $l }}</option>@endforeach</select></div>
  <div><button class="tombol utama"><i class="bx bx-filter-alt"></i> Terapkan</button></div>
</form>

<div class="panel" style="overflow-x:auto">
  <table class="tabel">
    <thead><tr><th>Pelanggan</th><th>Username</th><th>Router</th><th>Status</th><th>Unduh</th><th>Unggah</th><th>Hari ini</th><th>Bulan ini</th>@if ($pingAktif)<th>Ping</th><th>Kualitas</th>@endif</tr></thead>
    <tbody>
    @forelse ($baris as $p)
      <tr>
        <td><a href="{{ route('nms.pppoe.detail', $p->id) }}"><b>{{ $p->namaTampil() }}</b></a>@if ($p->pelanggan_kode)<div class="redup mono" style="font-size:11px">{{ $p->pelanggan_kode }}{{ $p->paket ? ' · ' . $p->paket : '' }}</div>@endif</td>
        <td class="mono">{{ $p->username }}</td>
        <td>{{ $p->perangkat?->nama }}</td>
        <td>@if ($p->online)<span class="lencana s-up">Online</span>@else<span class="lencana s-unknown" title="terakhir {{ $p->terlihat_at?->format('d M H:i') }}">Offline</span>@endif</td>
        <td class="mono">{{ $F::bps($p->unduh_bps) }}</td>
        <td class="mono">{{ $F::bps($p->unggah_bps) }}</td>
        <td class="mono">{{ $F::byte($kuota[$p->id]['hari'] ?? 0) }}</td>
        <td class="mono">{{ $F::byte($kuota[$p->id]['bulan'] ?? 0) }}</td>
        @if ($pingAktif)
          <td class="mono">{{ $p->online ? $F::ms($p->ping_ms) . ($p->ping_loss ? ' · ' . $F::persen($p->ping_loss) : '') : '–' }}</td>
          <td>@include('nms._kualitas', ['k' => $p->online ? $p->kualitas : null])</td>
        @endif
      </tr>
    @empty
      <tr><td colspan="10" class="redup">Belum ada sesi PPPoE. Data muncul setelah SNMP router distribusi terbaca (putaran 5 menit).</td></tr>
    @endforelse
    </tbody>
  </table>
  <div style="margin-top:10px">{{ $baris->links() }}</div>
</div>
@endsection
@push('skrip')
<script>setTimeout(() => location.reload(), 5 * 60 * 1000);</script>
@endpush
