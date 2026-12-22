@extends('nms.layout')
@section('judul', 'Kelola ODP & pelanggan')
@php
  $warna = ['up' => 'var(--up)', 'sebagian' => 'var(--warn)', 'down' => 'var(--down)', 'terdampak' => 'var(--dampak)', 'kosong' => 'var(--unk)', 'unknown' => 'var(--unk)'];
  $t0 = $ubah;
@endphp
@push('gaya')
<style>
  .pohon td.nama { white-space: nowrap; }
  .pohon .cabang { color: #3b4a63; font-family: var(--mono); }
  .jenis-olt { color: #c084fc; } .jenis-pon { color: #60a5fa; } .jenis-odc { color: #2dd4bf; } .jenis-odp { color: #facc15; }
  .bilah-aksi { position: sticky; bottom: 0; background: var(--panel); border-top: 1px solid var(--garis); padding: 10px 0 2px; display: flex; gap: 8px; align-items: center; flex-wrap: wrap; }
  .daftar-pel { max-height: 520px; overflow: auto; }
  .terpilih { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; padding: 10px 0 0; font-size: 12.5px; }
  .terpilih .chip { display: inline-flex; align-items: center; gap: 4px; background: #0c2238; border: 1px solid #1e4a72; border-radius: 12px; padding: 2px 4px 2px 10px; margin: 2px 4px 2px 0; }
  .terpilih .chip button { background: none; border: 0; color: var(--redup); cursor: pointer; font-size: 14px; line-height: 1; padding: 0 4px; }
  .terpilih .chip button:hover { color: #fca5a5; }
  .ket-titik { margin-top: 12px; }
  .ket-titik label { display: block; margin-bottom: 4px; }
  .ket-titik textarea { width: 100%; min-height: 110px; resize: vertical; font: inherit; line-height: 1.5; border-top-left-radius: 0; border-top-right-radius: 0; }
  .alat-format { display: flex; align-items: center; gap: 2px; flex-wrap: wrap; padding: 4px; background: #0b1220; border: 1px solid var(--garis); border-bottom: 0; border-radius: 6px 6px 0 0; }
  .alat-format button { min-width: 30px; height: 28px; background: transparent; border: 1px solid transparent; border-radius: 4px; color: var(--teks, #e2e8f0); cursor: pointer; font-size: 14px; }
  .alat-format button:hover, .alat-format button:focus-visible { background: #16233a; border-color: #2a3b57; }
  .alat-format .sekat { width: 1px; height: 18px; background: var(--garis); margin: 0 4px; }
  .alat-format .bantuan-format { font-size: 11.5px; margin-left: 8px; }
  .ket-ringkas { font-size: 12px; max-width: 320px; }
  .ket-ringkas p, .ket-ringkas ol, .ket-ringkas ul { margin: 0 0 4px; } .ket-ringkas ol, .ket-ringkas ul { padding-left: 18px; }
</style>
@endpush
@section('isi')
<div class="atas">
  <div><h1>Kelola ODP & pelanggan</h1><div class="sub">Titik OLT → PON → ODC → ODP (ODP boleh diambil dari ODP lain / estafet), lalu centang pelanggan PPPoE untuk dipasang ke ODP.</div></div>
  <a class="tombol" href="{{ route('nms.peta-pelanggan') }}"><i class="bx bx-sitemap"></i> Buka peta pelanggan</a>
</div>

<div class="panel">
  <h2>{{ $t0 ? 'Ubah ' . $t0->namaLengkap() : 'Tambah titik' }}</h2>
  <form method="POST" action="{{ $t0 ? route('nms.titik.ubah', $t0) : route('nms.titik.simpan') }}">
    @csrf @if ($t0) @method('PUT') @endif
    <div class="form-grid">
      <div><label>Jenis</label><select name="jenis" id="jenis-titik" required>@foreach (\App\Nms\Models\Titik::JENIS as $k => $l)<option value="{{ $k }}" @selected(old('jenis', $t0->jenis ?? 'odp') === $k)>{{ $l }}</option>@endforeach</select></div>
      <div><label>Nama</label><input name="nama" required maxlength="80" value="{{ old('nama', $t0->nama ?? '') }}" placeholder="mis. ODP-KRJ-01"></div>
      <div><label>Kabel dari (induk)</label><select name="induk_id"><option value="">— tanpa induk —</option>
        @foreach ($pohon as [$t, $d]) @continue($t0 && $t->id === $t0->id)
          <option value="{{ $t->id }}" @selected((int) old('induk_id', $t0->induk_id ?? 0) === $t->id)>{{ str_repeat('· ', $d) }}{{ $t->namaLengkap() }}</option>
        @endforeach</select></div>
      <div class="khusus-olt"><label>IP manajemen OLT (di-ping)</label><input name="ip" value="{{ old('ip', $t0->ip ?? '') }}" placeholder="opsional"></div>
      <div class="khusus-odp"><label>Kapasitas port</label><input name="kapasitas" type="number" min="1" max="256" value="{{ old('kapasitas', $t0->kapasitas ?? '') }}" placeholder="mis. 8 / 16"></div>
      <div><label>Latitude</label><input name="lat" value="{{ old('lat', $t0->lat ?? '') }}" placeholder="-7.12345"></div>
      <div><label>Longitude</label><input name="lng" value="{{ old('lng', $t0->lng ?? '') }}" placeholder="112.12345"></div>
      <div><label>Alamat / patokan</label><input name="alamat" maxlength="160" value="{{ old('alamat', $t0->alamat ?? '') }}"></div>
      <div><label><input type="hidden" name="aktif" value="0"><input type="checkbox" name="aktif" value="1" @checked(old('aktif', $t0->aktif ?? true))> Aktif dipantau</label></div>
    </div>
    <div class="ket-titik">
      <label for="isi-keterangan">Keterangan <span class="redup">(petunjuk lapangan: jalur kabel, kunci box, kontak pemilik tiang, dll.)</span></label>
      <div class="alat-format" role="toolbar" aria-label="Format keterangan">
        <button type="button" data-format="tebal" title="Tebal (Ctrl+B)"><b>B</b></button>
        <button type="button" data-format="miring" title="Miring (Ctrl+I)"><i>I</i></button>
        <button type="button" data-format="garis" title="Garis bawah (Ctrl+U)"><u>U</u></button>
        <span class="sekat"></span>
        <button type="button" data-format="nomor" title="Daftar bernomor"><i class="bx bx-list-ol"></i></button>
        <button type="button" data-format="butir" title="Daftar butir"><i class="bx bx-list-ul"></i></button>
        <span class="redup bantuan-format">**tebal** · *miring* · ++garis bawah++ · baris diawali "1." atau "-" · Enter = baris baru</span>
      </div>
      <textarea name="keterangan" id="isi-keterangan" rows="5" maxlength="{{ \App\Nms\Models\Titik::KETERANGAN_MAKS }}" placeholder="mis.&#10;1. Kabel feeder lewat tiang PLN depan masjid&#10;2. Box ODP **dikunci**, kunci di pos ronda&#10;- Pemilik tiang: Pak RT 03">{{ old('keterangan', $t0->keterangan ?? '') }}</textarea>
    </div>
    <div style="display:flex;gap:6px;margin-top:10px"><button class="tombol utama"><i class="bx bx-save"></i> Simpan</button>@if ($t0)<a class="tombol" href="{{ route('nms.titik') }}">Batal</a>@endif</div>
  </form>
</div>

<div class="panel">
  <h2>Titik jaringan ({{ $titik->count() }})</h2>
  @if ($titik->isEmpty())
    <p class="redup">Belum ada titik. Mulai dari OLT, lalu PON, ODC, dan ODP.</p>
  @else
  <table class="tabel pohon">
    <thead><tr><th>Nama</th><th>Status</th><th>Pelanggan</th><th>Lokasi</th><th>Keterangan</th><th></th></tr></thead>
    <tbody>
    @foreach ($pohon as [$t, $d])
      <tr @if (! $t->aktif) style="opacity:.5" @endif>
        <td class="nama">@if ($d)<span class="cabang">{{ str_repeat('│ ', $d - 1) }}└─ </span>@endif<b class="jenis-{{ $t->jenis }}">{{ $t->labelJenis() }}</b> {{ $t->nama }}@if ($t->ip)<span class="redup mono"> · {{ $t->ip }}</span>@endif</td>
        <td><span class="lencana" style="--w: {{ $warna[$t->status] ?? 'var(--unk)' }}">{{ $t->labelStatus() }}</span>@if ($t->jenis === 'olt' && $t->ip && $t->ping_at)<div class="redup mono" style="font-size:11px">{{ $t->ping_ok ? 'ping ' . round($t->ping_ms, 1) . ' ms' : 'ping gagal' }}</div>@endif</td>
        <td class="mono">@if ($t->jenis === 'odp'){{ $t->pelanggan_count }}{{ $t->kapasitas ? ' / ' . $t->kapasitas : '' }}@if ($t->kapasitas && $t->pelanggan_count > $t->kapasitas) <span style="color:var(--warn)" title="Melebihi kapasitas">⚠</span>@endif @endif
          @if ($t->jml_pantau)<div class="redup" style="font-size:11px">{{ $t->jml_pantau - $t->jml_offline }}/{{ $t->jml_pantau }} online</div>@endif</td>
        <td>@if ($t->linkMaps())<a href="{{ $t->linkMaps() }}" target="_blank" rel="noopener"><i class="bx bx-map"></i> Maps</a>@endif <span class="redup" style="font-size:12px">{{ $t->alamat }}</span></td>
        <td class="redup ket-ringkas">{!! $t->keteranganHtml() !!}</td>
        <td style="white-space:nowrap">
          <a class="tombol kecil" href="{{ route('nms.titik', ['ubah' => $t->id]) }}" title="Ubah"><i class="bx bx-edit"></i></a>
          <form method="POST" action="{{ route('nms.titik.hapus', $t) }}" style="display:inline" onsubmit="return confirm('Hapus {{ $t->namaLengkap() }}?')">@csrf @method('DELETE')<button class="tombol kecil bahaya" title="Hapus"><i class="bx bx-trash"></i></button></form>
        </td>
      </tr>
    @endforeach
    </tbody>
  </table>
  @endif
</div>

<div class="panel">
  <h2>Pasang pelanggan ke ODP</h2>
  @if ($billingGagal)<div class="pesan warn">Daftar pelanggan dari Billing gagal dibaca ({{ $billingGagal }}). Yang tampil hanya pelanggan yang pernah terlihat di router.</div>@endif
  <form method="GET" class="form-grid" style="margin-bottom:12px" data-langsung>
    <div><label>Cari</label><input name="cari" value="{{ $f['cari'] ?? '' }}" placeholder="nama, kode, username, router"></div>
    <div><label>Tampilkan</label><select name="odp">
      <option value="belum" @selected($f['odp'] === 'belum')>Belum dipasang ({{ $jumlahBelum }})</option>
      <option value="semua" @selected($f['odp'] === 'semua')>Semua pelanggan</option>
      @foreach ($odp as $o)<option value="{{ $o->id }}" @selected($f['odp'] === (string) $o->id)>Di {{ $o->nama }} ({{ $o->pelanggan_count }})</option>@endforeach
    </select></div>
  </form>
  <form method="POST" action="{{ route('nms.titik.pasang') }}" id="form-pasang">
    @csrf
    <div class="daftar-pel" data-hasil="daftar-pel">
    <table class="tabel">
      <thead><tr><th><input type="checkbox" id="centang-semua" title="Centang semua"></th><th>Pelanggan</th><th>Username</th><th>Router</th><th>Sesi</th><th>ODP sekarang</th></tr></thead>
      <tbody>
      @forelse ($daftar as $p)
        <tr>
          <td><input type="checkbox" value="{{ $p['username'] }}" data-label="{{ $p['nama'] ?: $p['username'] }}" class="centang"></td>
          <td>{{ $p['nama'] ?: '—' }} <span class="redup mono" style="font-size:12px">{{ $p['kode'] }}</span>
            @if (in_array($p['state'] ?? null, \App\Nms\Models\TitikPelanggan::STATE_ABAIKAN, true))<span class="lencana" style="--w: var(--unk)" title="Isolir / nonaktif / belum pernah online di Billing: tidak dihitung">tidak dipantau</span>@endif</td>
          <td class="mono">{{ $p['username'] }}</td>
          <td class="redup">{{ $p['router'] ?? '—' }}</td>
          <td>@if ($p['online'] === null)<span class="redup">belum terlihat</span>@else<span class="titik {{ $p['online'] ? 's-up' : 's-down' }}"></span>{{ $p['online'] ? 'online' : 'offline' }}@endif</td>
          <td>{{ $p['tp'] ? optional($titik->firstWhere('id', $p['tp']->titik_id))->nama : '—' }}</td>
        </tr>
      @empty
        <tr><td colspan="6" class="redup">Tidak ada pelanggan untuk filter ini.</td></tr>
      @endforelse
      </tbody>
    </table>
    </div>
    {{-- pilihan disimpan di sini (di luar daftar), jadi tetap ada walau daftar diganti saat mencari nama lain --}}
    <div id="isian-terpilih"></div>
    <div class="terpilih" id="kotak-terpilih" hidden>
      <span class="redup">Terpilih:</span> <span id="chip-terpilih"></span>
      <button type="button" class="tombol kecil" id="kosongkan-pilihan">Kosongkan</button>
    </div>
    <div class="bilah-aksi">
      <span class="redup" id="jumlah-centang">0 dicentang</span>
      <select name="titik_id"><option value="">— pilih ODP —</option>@foreach ($odp as $o)<option value="{{ $o->id }}">{{ $o->nama }} ({{ $o->pelanggan_count }}{{ $o->kapasitas ? '/' . $o->kapasitas : '' }})</option>@endforeach</select>
      <button class="tombol utama"><i class="bx bx-link"></i> Pasang ke ODP</button>
      <button class="tombol bahaya" formaction="{{ route('nms.titik.lepas') }}" onclick="return confirm('Lepas pelanggan yang dicentang dari ODP-nya?')"><i class="bx bx-unlink"></i> Lepas dari ODP</button>
    </div>
  </form>
</div>
@endsection
@push('skrip')
<script>
(function () {
  const jenis = document.getElementById('jenis-titik');
  const atur = () => {
    document.querySelectorAll('.khusus-olt').forEach(e => e.style.display = jenis.value === 'olt' ? '' : 'none');
    document.querySelectorAll('.khusus-odp').forEach(e => e.style.display = jenis.value === 'odp' ? '' : 'none');
  };
  jenis.addEventListener('change', atur); atur();

  // toolbar format keterangan: membungkus teks terpilih / menambah awalan daftar per baris
  const ket = document.getElementById('isi-keterangan');
  const bungkus = tanda => {
    const a = ket.selectionStart, b = ket.selectionEnd, isi = ket.value.slice(a, b) || 'teks';
    ket.setRangeText(tanda + isi + tanda, a, b, 'select');
    ket.setSelectionRange(a + tanda.length, a + tanda.length + isi.length);
  };
  const daftar = nomor => {
    const v = ket.value, a = v.lastIndexOf('\n', ket.selectionStart - 1) + 1;
    let b = v.indexOf('\n', Math.max(ket.selectionEnd - 1, a)); if (b < 0) b = v.length;
    const baris = v.slice(a, b).split('\n').map((t, i) => (nomor ? (i + 1) + '. ' : '- ') + t.replace(/^\s*(\d+\.|[-*])\s+/, ''));
    ket.setRangeText(baris.join('\n'), a, b, 'select');
  };
  const jalankan = f => { ket.focus(); ({ tebal: () => bungkus('**'), miring: () => bungkus('*'), garis: () => bungkus('++'), nomor: () => daftar(true), butir: () => daftar(false) })[f](); };
  document.querySelector('.alat-format').addEventListener('click', e => { const t = e.target.closest('[data-format]'); if (t) jalankan(t.dataset.format); });
  ket.addEventListener('keydown', e => {
    if ((e.ctrlKey || e.metaKey) && ['b', 'i', 'u'].includes(e.key.toLowerCase())) { e.preventDefault(); jalankan({ b: 'tebal', i: 'miring', u: 'garis' }[e.key.toLowerCase()]); return; }
    if (e.key !== 'Enter' || e.shiftKey) return;
    // Enter di baris daftar: lanjutkan nomor / butir; Enter di butir kosong: akhiri daftar
    const v = ket.value, p = ket.selectionStart, awal = v.lastIndexOf('\n', p - 1) + 1, baris = v.slice(awal, p);
    const m = baris.match(/^(\s*)(\d+)\.\s+(.*)$/) || baris.match(/^(\s*)([-*])\s+(.*)$/);
    if (!m) return;
    e.preventDefault();
    if (m[3] === '') { ket.setRangeText('', awal, p, 'end'); return; }
    const lanjut = /\d/.test(m[2]) ? (+m[2] + 1) + '. ' : m[2] + ' ';
    ket.setRangeText('\n' + m[1] + lanjut, p, ket.selectionEnd, 'end');
  });
  // Pilihan pelanggan disimpan di Map (bukan di checkbox), karena daftar diganti otomatis saat filter/cari berubah
  // (layout NMS, data-hasil). Yang dikirim = input tersembunyi di #isian-terpilih, di luar daftar.
  const pilih = new Map();
  const esc = t => String(t).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const segarkan = () => {
    document.querySelectorAll('.centang').forEach(c => { c.checked = pilih.has(c.value); });
    const semua = document.getElementById('centang-semua'), kotak = [...document.querySelectorAll('.centang')];
    if (semua) semua.checked = kotak.length > 0 && kotak.every(c => c.checked);
    document.getElementById('isian-terpilih').innerHTML = [...pilih.keys()].map(u => `<input type="hidden" name="username[]" value="${esc(u)}">`).join('');
    document.getElementById('chip-terpilih').innerHTML = [...pilih].map(([u, l]) =>
      `<span class="chip">${esc(l)} <button type="button" data-hapus="${esc(u)}" title="Batal pilih">×</button></span>`).join('');
    document.getElementById('kotak-terpilih').hidden = pilih.size === 0;
    document.getElementById('jumlah-centang').textContent = pilih.size + ' dicentang';
  };
  document.addEventListener('change', e => {
    if (e.target.id === 'centang-semua') document.querySelectorAll('.centang').forEach(c => e.target.checked ? pilih.set(c.value, c.dataset.label) : pilih.delete(c.value));
    else if (e.target.classList.contains('centang')) e.target.checked ? pilih.set(e.target.value, e.target.dataset.label) : pilih.delete(e.target.value);
    else return;
    segarkan();
  });
  document.addEventListener('click', e => {
    if (e.target.dataset.hapus) { pilih.delete(e.target.dataset.hapus); segarkan(); }
    if (e.target.id === 'kosongkan-pilihan') { pilih.clear(); segarkan(); }
  });
  document.addEventListener('nms:segar', segarkan);
  segarkan();
})();
</script>
@endpush
