{{-- Tampilan baru (saklar tampilan_baru) lalu CSS tema pengguna. Harus paling akhir di <head>; tema.css hanya dimuat bila
     pengguna memilih tema selain bawaan (App\Services\Tema). --}}
@if (\App\Services\Tema::gayaBaru())
<link rel="stylesheet" href="{{ asset('css/tampilan-baru.css') }}?v={{ filemtime(public_path('css/tampilan-baru.css')) }}" />
<script>try { if (localStorage.getItem('sisiCiut') === '1') document.documentElement.setAttribute('data-ciut', ''); } catch (e) {}</script>
@endif
@if (\App\Services\Tema::dipakai())
<link rel="stylesheet" href="{{ asset('css/tema.css') }}?v={{ filemtime(public_path('css/tema.css')) }}" id="temaCss" />
@endif
