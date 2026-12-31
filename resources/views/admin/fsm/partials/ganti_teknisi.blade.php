{{-- Yang mengerjakan bukan yang mengambil WO (App\Services\GantiTeknisi) --}}
@php $tidakBisaGanti = \App\Services\GantiTeknisi::alasanTidakBisa($wo); @endphp
<details class="border-top mt-3 pt-2" @if (old('dari')) open @endif>
    <summary class="small text-primary" style="cursor: pointer">Ganti teknisi (yang mengerjakan beda orang)</summary>
    @if ($tidakBisaGanti)
        <div class="small text-muted mt-2">Tidak bisa diganti: {{ $tidakBisaGanti }}</div>
    @else
        <form method="POST" action="{{ route('work-order.ganti-teknisi', $wo->id) }}" class="mt-2">
            @csrf
            <label class="form-label" for="gantiDari">Yang tercatat</label>
            <select class="form-select mb-2" name="dari" id="gantiDari" required>
                @foreach ($wo->penugasan as $t)
                    <option value="{{ $t->user_id }}" @selected(old('dari') == $t->user_id)>{{ $nama[$t->user_id] ?? '#' . $t->user_id }}{{ $t->utama ? ' (utama)' : '' }}</option>
                @endforeach
            </select>
            <label class="form-label" for="gantiKe">Yang mengerjakan</label>
            <select class="form-select mb-2" name="ke" id="gantiKe" required>
                <option value="">Pilih teknisi</option>
                @foreach ($teknisi as $t)
                    <option value="{{ $t['id'] }}" @selected(old('ke') == $t['id'])>{{ $t['nama'] }} ({{ $t['peran'] }}){{ in_array($t['id'], $dipilih) ? ', sudah di tim' : '' }}</option>
                @endforeach
            </select>
            <label class="form-label" for="gantiAlasan">Alasan</label>
            <input type="text" class="form-control mb-2" name="alasan" id="gantiAlasan" value="{{ old('alasan') }}" minlength="5" maxlength="255" required placeholder="mis. salah ambil, dikerjakan Budi">
            <div class="form-text mb-2">
                @if ($wo->status === 'selesai')
                    Work order{{ $wo->laporan ? ', laporan #' . $wo->laporan->id . ',' : '' }} dan nilai KPI pindah ke pengganti. Jam laporan tidak berubah.
                @elseif ($wo->status === 'dikerjakan')
                    Status tetap sedang dikerjakan. Jam kerja pengganti dihitung mulai sekarang.
                @else
                    Status work order tidak berubah.
                @endif
            </div>
            <button class="btn btn-outline-primary w-100"><i class="bx bx-transfer me-1"></i> Ganti teknisi & kabari keduanya</button>
        </form>
    @endif
</details>
