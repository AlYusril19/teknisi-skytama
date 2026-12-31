{{-- Titik lokasi mitra, dipakai tombol "Lihat rute" (App\Services\KantorLaporan). $biaya null = form tambah --}}
@if (\App\Services\KantorLaporan::tersedia())
    <div class="row mb-3">
        <label class="col-sm-2 col-form-label" for="titik">Titik Lokasi</label>
        <div class="col-sm-10">
            <input type="text" class="form-control @error('titik') is-invalid @enderror" id="titik" name="titik" maxlength="500" placeholder="-7.2575,112.7521"
                value="{{ old('titik', $biaya && $biaya->lat !== null ? (float) $biaya->lat . ',' . (float) $biaya->lng : '') }}">
            @error('titik')<div class="invalid-feedback">{{ $message }}</div>@enderror
            <div class="form-text">Titik koordinat mitra (lat,lng) atau tautan Google Maps. Tekan <strong>Lihat rute</strong> untuk membuka jaraknya di Google Maps, lalu ketik angka kilometernya sendiri.</div>
        </div>
    </div>
    <script>
        document.addEventListener('click', function (e) {
            const tombol = e.target.closest('[data-lihat-rute]');
            if (!tombol) return;
            let teks = document.getElementById('titik').value.trim();
            try { teks = decodeURIComponent(teks); } catch (err) {}
            const m = teks.match(/(-?\d{1,2}\.\d+)\s*,\s*(-?\d{1,3}\.\d+)/) || teks.match(/!3d(-?\d+\.\d+)!4d(-?\d+\.\d+)/);
            if (!m) {
                alert(teks ? 'Titik lokasi tidak terbaca. Isi lat,lng, misalnya -7.2575,112.7521.' : 'Isi Titik Lokasi mitra dulu.');
                document.getElementById('titik').focus();
                return;
            }
            window.open('https://www.google.com/maps/dir/?api=1&origin=' + encodeURIComponent(tombol.dataset.lihatRute)
                + '&destination=' + encodeURIComponent(m[1] + ',' + m[2]) + '&travelmode=driving', '_blank', 'noopener');
        });
    </script>
@endif
