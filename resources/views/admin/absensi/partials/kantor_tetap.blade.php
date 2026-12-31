{{-- Kantor tetap per staf, opsional (App\Services\KantorLaporan::tetap) --}}
@php $tetap = \App\Services\KantorLaporan::tetap(); $pilihanKantor = \App\Services\KantorLaporan::daftar(); $cabangAktif = \App\Services\KantorLaporan::aktif(); @endphp
<div class="card mt-4" id="kantor-tetap">
    <div class="card-header"><h6 class="mb-0">Kantor tetap staf (opsional)</h6>
        <div class="small text-muted">Bila dipilih, transport selalu dihitung dari kantor itu, walaupun hari itu staf ditugaskan absen di kantor lain. Absennya sendiri tidak berubah.
            @unless ($cabangAktif)<strong>Saklar Kantor cabang di Pengaturan Tagihan sedang mati</strong>, jadi pilihan ini belum memengaruhi tagihan; hanya menentukan PIC anak magang.@endunless</div></div>
    <div class="card-body">
        <form method="POST" action="{{ route('absensi.kantor-tetap') }}">
            @csrf
            <div class="row g-3">
                @foreach ($stafKantor as $s)
                    <div class="col-md-6 col-xl-4">
                        <label class="form-label mb-1" for="kantor-tetap-{{ $s->id }}">{{ $s->name }}</label>
                        <select name="kantor_tetap[{{ $s->id }}]" id="kantor-tetap-{{ $s->id }}" class="form-select form-select-sm">
                            <option value="">Mengikuti absen</option>
                            @foreach ($pilihanKantor as $a)
                                <option value="{{ $a->id }}" @selected((int) old('kantor_tetap.' . $s->id, $tetap->get($s->id)) === $a->id)>{{ $a->nama }}</option>
                            @endforeach
                        </select>
                    </div>
                @endforeach
            </div>
            @error('kantor_tetap.*')<div class="text-danger small mt-2">{{ $message }}</div>@enderror
            <button class="btn btn-primary btn-sm mt-3">Simpan kantor tetap</button>
        </form>
    </div>
</div>
