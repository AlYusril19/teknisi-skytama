{{-- Panel samping "Atur Tampilan": dibuka dari tombol di tepi kanan layar atau menu profil. Perubahan langsung terlihat dan
     tersimpan per akun; "Menu samping" per perangkat (localStorage, sama dengan tombol ciut). JS: public/js/tema.js --}}
@php
  $temaSaya = \App\Services\Tema::milik();
  $gayaBaru = \App\Services\Tema::gayaBaru();
  $warnaLain = ! isset(\App\Services\Tema::WARNA[$temaSaya['warna']]);

  // gambar kecil tata letak: [lebar menu, atas navbar (null = tidak ada), kiri isi, kanan isi, bergaris]
  $sketsa = function (int $menu, ?int $bar, int $kiri, int $kanan, bool $garis = false) {
      $k = $garis ? 'g' : 'i';
      $kotak = fn ($x, $y, $w, $h, $kelas) => "<rect x=\"$x\" y=\"$y\" width=\"$w\" height=\"$h\" rx=\"2\" class=\"$kelas\"/>";
      $s = '';
      if ($menu) {
          $s .= $garis ? '' : $kotak(0, 0, $menu, 66, 'm');
          $lebar = $menu > 20 ? 16 : 7;
          $x = ($menu - $lebar) / 2;
          $s .= $kotak(($menu - min(9, $lebar)) / 2, 7, min(9, $lebar), 9, 't');
          foreach ([24, 34, 44, 54] as $y) {
              $s .= $kotak($x, $y, $lebar, 2.5, 't');
          }
      }
      $w = $kanan - $kiri;
      if ($bar !== null) {
          $s .= $kotak($kiri, $bar, $w, 9, $k) . $kotak($kiri + 3, $bar + 2.5, 4, 4, 't');
          foreach ([6, 12, 18] as $d) {
              $s .= $kotak($kanan - $d - 1, $bar + 2.5, 4, 4, 't');
          }
      }
      $y = $bar === null ? 6 : $bar + 14;
      $s .= $kotak($kiri, $y, round($w * .3), 16, $k) . $kotak($kiri + round($w * .3) + 5, $y, $w - round($w * .3) - 5, 16, $k);
      $s .= $kotak($kiri, $y + 21, $w, max(8, 61 - $y - 21), $k);

      return '<svg viewBox="0 0 104 66" aria-hidden="true">' . $s . '</svg>';
  };
  $ikon = fn (string $n) => '<i class="bx ' . $n . '"></i>';

  $bagian = [
      'Tema' => [
          'tema' => ['Mode', ['terang' => ['Terang', $ikon('bx-sun')], 'gelap' => ['Gelap', $ikon('bx-moon')], 'sistem' => ['Ikut perangkat', $ikon('bx-desktop')]]],
          'kulit' => ['Gaya kartu', ['bawaan' => ['Bawaan', $sketsa(28, 5, 34, 99)], 'garis' => ['Bergaris', $sketsa(28, 5, 34, 99, true)]]],
      ],
      'Tata letak' => array_filter([
          'menu' => $gayaBaru ? ['Menu samping', ['lebar' => ['Lebar', $sketsa(28, 5, 34, 99)], 'ciut' => ['Ciut', $sketsa(14, 5, 20, 99)]]] : null,
          'bar' => $gayaBaru ? ['Bar atas', ['lengket' => ['Menempel', $sketsa(28, 5, 34, 99)], 'statis' => ['Ikut bergulir', $sketsa(28, -4, 34, 99)], 'sembunyi' => ['Tersembunyi', $sketsa(28, null, 34, 99)]]] : null,
          'isi' => ['Lebar isi halaman', ['ringkas' => ['Ringkas', $sketsa(0, 5, 20, 84)], 'lebar' => ['Lebar', $sketsa(0, 5, 5, 99)]]],
      ]),
  ];
@endphp
<button type="button" class="tema-tombol" data-tema-buka aria-controls="temaPanel" aria-label="Atur tampilan" title="Atur tampilan"><i class="bx bx-cog"></i></button>
<dialog class="tema-panel" id="temaPanel" aria-labelledby="temaJudul" data-url="{{ route('tema.update') }}" data-token="{{ csrf_token() }}"
        data-awal="{{ json_encode(['isi' => $temaSaya, 'atribut' => \App\Services\Tema::atribut($temaSaya)]) }}" data-bawaan="{{ json_encode(\App\Services\Tema::BAWAAN) }}"
        data-css="{{ asset('css/tema.css') }}?v={{ filemtime(public_path('css/tema.css')) }}">
  <div class="tema-kepala">
    <div>
      <h5 id="temaJudul" tabindex="-1" autofocus>Atur Tampilan</h5>
      <span id="temaStatus" role="status">Sesuaikan dan lihat hasilnya langsung</span>
    </div>
    <button type="button" id="temaBawaan" title="Kembali ke bawaan" aria-label="Kembali ke bawaan"><i class="bx bx-refresh"></i></button>
    <button type="button" id="temaTutup" title="Tutup" aria-label="Tutup"><i class="bx bx-x"></i></button>
  </div>
  <div class="tema-isi">
    @foreach ($bagian as $judul => $kelompok)
      <section>
        <span class="tema-label">{{ $judul }}</span>
        @if ($loop->first)
          <fieldset>
            <legend>Warna utama</legend>
            <div class="tema-warna">
              @foreach (\App\Services\Tema::WARNA as $hex => $nama)
                <label title="{{ $nama }}"><input type="radio" name="warna" value="{{ $hex }}" @checked($temaSaya['warna'] === $hex)><span><b style="background: {{ $hex }}"></b></span><span class="visually-hidden">{{ $nama }}</span></label>
              @endforeach
              <label title="Warna sendiri" class="sendiri {{ $warnaLain ? 'dipakai' : '' }}"><input type="color" id="temaWarna" value="{{ $temaSaya['warna'] }}" aria-label="Pilih warna sendiri"><span><i class="bx bxs-color-fill"></i></span></label>
            </div>
          </fieldset>
        @endif
        @foreach ($kelompok as $kunci => [$nama, $pilihan])
          <fieldset @class(['tema-lebar' => $kunci === 'menu' || $kunci === 'isi'])>
            <legend>{{ $nama }}</legend>
            <div class="tema-pilih">
              @foreach ($pilihan as $nilai => [$label, $gambar])
                <label><input type="radio" name="{{ $kunci }}" value="{{ $nilai }}" @checked(($temaSaya[$kunci] ?? 'lebar') === $nilai)><span>{!! $gambar !!}</span>{{ $label }}</label>
              @endforeach
            </div>
          </fieldset>
        @endforeach
        @if ($loop->first)
          <label class="tema-saklar form-check form-switch"><span>Menu samping gelap</span><input class="form-check-input" type="checkbox" role="switch" name="sisi" @checked($temaSaya['sisi'] === 'gelap')></label>
        @endif
      </section>
    @endforeach
  </div>
</dialog>
<script src="{{ asset('js/tema.js') }}?v={{ filemtime(public_path('js/tema.js')) }}" defer></script>
