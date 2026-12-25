{{-- Pilihan untuk uang di atas sisa tagihan (saklar saldo_mitra). Muncul bila nominal melebihi batas.
     Butuh: $nominal (id input nominal), $batas (angka sisa tagihan, atau id select yang opsinya ber-data-sisa). --}}
@if (\App\Services\SaldoMitraLayanan::aktif())
<div class="mb-3 d-none" data-kelebihan data-nominal="{{ $nominal }}" data-batas="{{ $batas }}">
    <label class="form-label" for="kelebihan_{{ $nominal }}">Kelebihan <span data-isi-lebih></span></label>
    <select class="form-select" id="kelebihan_{{ $nominal }}" name="kelebihan_ke" disabled>
        <option value="">Pilih untuk apa</option>
        <option value="saldo" @selected(old('kelebihan_ke') === 'saldo')>Masuk saldo mitra</option>
        <option value="kembali" @selected(old('kelebihan_ke') === 'kembali')>Transfer kembali ke mitra (perlu persetujuan)</option>
    </select>
</div>
@once
<script>
    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('[data-kelebihan]').forEach(function (kotak) {
            var nominal = document.getElementById(kotak.dataset.nominal), pilih = kotak.querySelector('select');
            var sumber = document.getElementById(kotak.dataset.batas);
            function atur() {
                var batas = sumber ? Number(sumber.selectedOptions[0]?.dataset.sisa || 0) : Number(kotak.dataset.batas);
                var lebih = Number(nominal.value || 0) - Math.max(0, batas);
                kotak.classList.toggle('d-none', lebih <= 0);
                pilih.disabled = lebih <= 0;
                pilih.required = lebih > 0;
                kotak.querySelector('[data-isi-lebih]').textContent = 'Rp ' + lebih.toLocaleString('id-ID');
            }
            nominal.addEventListener('input', atur);
            kotak.addEventListener('atur', atur); // batas atau nominal diubah lewat skrip
            if (sumber) sumber.addEventListener('change', atur);
            atur();
        });
    });
</script>
@endonce
@endif
