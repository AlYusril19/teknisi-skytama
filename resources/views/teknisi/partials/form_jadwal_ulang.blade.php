{{-- Form jadwal ulang (pelanggan tidak di rumah), di kartu tugas atau popup Tunda. Variabel: $wo, $sisaJu. --}}
@if ($sisaJu > 0)
    <form method="POST" action="{{ route('tugas.jadwal-ulang', $wo->id) }}" enctype="multipart/form-data" class="row g-2">
        @csrf
        <div class="col-md-4">
            <label class="form-label small mb-1">Jadwal baru</label>
            <input type="datetime-local" class="form-control form-control-sm" name="jadwal_baru" value="{{ old('jadwal_baru') }}" required>
        </div>
        <div class="col-md-4">
            <label class="form-label small mb-1">Foto bukti (wajib)</label>
            <input type="file" class="form-control form-control-sm foto-tunggal" name="foto" accept="image/*" capture="environment" required>
        </div>
        <div class="col-md-4">
            <label class="form-label small mb-1">Alasan</label>
            <input type="text" class="form-control form-control-sm" name="alasan" maxlength="500" value="{{ old('alasan') }}" required placeholder="mis. rumah kosong, ditelepon tidak aktif">
        </div>
        <div class="col-12"><button class="btn btn-outline-warning btn-sm" onclick="return confirm('Jadwalkan ulang WO ini?')">Jadwalkan ulang</button></div>
    </form>
@else
    <div class="small text-danger">Batas jadwal ulang tercapai. Hubungi admin untuk mengubah jadwal.</div>
@endif
