{{-- PIC magang per kantor (App\Services\PicMagang) --}}
@php
    $kantorPic = \App\Services\PicMagang::kantor();
    $pic = \App\Services\PicMagang::daftar();
    $calon = \App\Services\PicMagang::calon();
    $kantorAnak = \App\Services\PicMagang::kantorAnggota($calon->pluck('id')->map(fn ($x) => (int) $x)->all());
@endphp
<div class="card">
    <div class="card-header"><h6 class="mb-0">PIC magang per kantor</h6>
        <div class="small text-muted">PIC mengurus absensi anak magang di kantornya: menyetujui absen, wajah, izin telat, dan alasan catatan disiplin, serta menjadwalkan mereka di kantornya.
            PIC kantor pusat bisa langsung mengambil alih jadwal cabang; PIC cabang harus minta izin ke pusat.
            Anda tetap bisa melihat dan memutuskan semuanya. Absen PIC sendiri tetap Anda yang memutuskan.</div></div>
    @if ($kantorPic->isEmpty())
        <div class="card-body text-muted">Belum ada kantor. Minta admin Skytama menandai area kerja sebagai kantor pusat / cabang di menu Absensi.</div>
    @elseif ($calon->isEmpty())
        <div class="card-body text-muted">Belum ada anak magang aktif.</div>
    @else
        <form method="POST" action="{{ route('magang-absensi.pic') }}">
            @csrf
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead><tr><th>Nama</th><th>Kantor sekarang</th><th style="min-width:200px">PIC untuk</th></tr></thead>
                    <tbody>
                    @foreach ($calon as $u)
                        @php $k = $kantorAnak->get($u->id); @endphp
                        <tr>
                            <td><label for="pic-{{ $u->id }}" class="mb-0">{{ $u->name }}</label></td>
                            <td class="small">
                                @if ($k){{ $k['area']->nama }} <span class="text-muted">({{ $k['sumber'] === 'tetap' ? 'kantor tetap' : 'dari absen terakhir' }})</span>
                                @else <span class="text-muted">Belum diketahui, diurus admin magang</span>@endif
                            </td>
                            <td>
                                <select name="pic[{{ $u->id }}]" id="pic-{{ $u->id }}" class="form-select form-select-sm">
                                    <option value="">Bukan PIC</option>
                                    @foreach ($kantorPic as $a)
                                        <option value="{{ $a->id }}" @selected((int) old('pic.' . $u->id, $pic->get($u->id)) === $a->id)>{{ $a->nama }}</option>
                                    @endforeach
                                </select>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="card-body">
                @error('pic.*')<div class="text-danger small mb-2">{{ $message }}</div>@enderror
                <button class="btn btn-primary btn-sm">Simpan PIC</button>
                <div class="small text-muted mt-2">Kantor anak magang mengikuti absen terakhirnya. Supaya tidak berpindah saat ia ditugaskan ke kantor lain, minta admin Skytama mengisi "Kantor tetap" di menu Absensi, tab Area kerja.</div>
            </div>
        </form>
    @endif
</div>
