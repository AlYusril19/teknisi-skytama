@foreach ([
    'perlu' => 'Perlu tindakan (' . $jumlah['perlu'] . ')',
    'jadwal' => 'Dijadwalkan (' . $jumlah['jadwal'] . ')',
    'down' => 'Masih down (' . $jumlah['down'] . ')',
    'semua' => 'Semua',
    'pengecualian' => 'Pengecualian (' . $jumlah['pengecualian'] . ')',
] as $k => $v)
    <li class="nav-item"><a class="nav-link {{ $tab === $k ? 'active' : '' }}" href="{{ route('gangguan.index', ['tab' => $k]) }}">{{ $v }}</a></li>
@endforeach
