@extends('nms.layout')
@section('judul', 'Riwayat')
@section('isi')
<div class="atas"><div><h1>Riwayat down / up</h1><div class="sub">Setiap kejadian dicatat saat mulai dan ditutup saat pulih.</div></div></div>
<form class="panel form-grid" method="GET">
  <div><label>Jenis</label><select name="jenis"><option value="">Semua</option>@foreach (\App\Nms\Models\Kejadian::JENIS as $k => $l)<option value="{{ $k }}" @selected(($f['jenis'] ?? '') === $k)>{{ $l }}</option>@endforeach</select></div>
  <div><label>Perangkat</label><select name="perangkat"><option value="">Semua</option>@foreach ($perangkat as $p)<option value="{{ $p->id }}" @selected((int) ($f['perangkat'] ?? 0) === $p->id)>{{ $p->nama }}</option>@endforeach</select></div>
  <div><label>Status</label><select name="status"><option value="">Semua</option><option value="terbuka" @selected(($f['status'] ?? '') === 'terbuka')>Masih berlangsung</option><option value="selesai" @selected(($f['status'] ?? '') === 'selesai')>Sudah pulih</option></select></div>
  <div><button class="tombol utama"><i class="bx bx-filter-alt"></i> Saring</button></div>
</form>
<div class="panel" style="overflow-x:auto">
  <table class="tabel">
    <thead><tr><th>Jenis</th><th>Perangkat / link</th><th>Mulai</th><th>Pulih</th><th>Durasi</th><th>Keterangan</th></tr></thead>
    <tbody>
    @forelse ($kejadian as $k)
      <tr>
        <td><span class="lencana s-{{ in_array($k->jenis, ['peringatan', 'failover', 'tautan_putus']) ? 'peringatan' : ($k->jenis === 'terdampak' ? 'terdampak' : 'down') }}">{{ $k->labelJenis() }}</span></td>
        <td>@if ($k->perangkat)<a href="{{ route('nms.perangkat', $k->perangkat_id) }}">{{ $k->perangkat->nama }}</a>@elseif ($k->mitra_id && $k->mitra)<a href="{{ route('nms.mitra.detail', $k->mitra_id) }}">{{ $k->namaObjek() }}</a>@else{{ $k->namaObjek() }}@endif</td>
        <td class="mono">{{ $k->mulai->format('d M Y H:i') }}</td>
        <td class="mono">@if ($k->selesai){{ $k->selesai->format('d M H:i') }}@else<span class="lencana s-down">Berlangsung</span>@endif</td>
        <td class="mono">{{ \App\Nms\Format::durasi($k->durasiDetik()) }}</td>
        <td class="redup">{{ $k->keterangan }}</td>
      </tr>
    @empty
      <tr><td colspan="6" class="redup">Belum ada kejadian.</td></tr>
    @endforelse
    </tbody>
  </table>
  <div style="margin-top:10px">{{ $kejadian->links() }}</div>
</div>
@endsection
