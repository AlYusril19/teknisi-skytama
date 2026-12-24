@extends('nms.layout')
@section('judul', 'Peta pelanggan')
@if ($bolehKelola) @include('nms.partials.format_keterangan') @endif
@push('gaya')
<style>
  .peta-wadah { display: grid; grid-template-columns: minmax(0, 1fr) 320px; gap: 12px; align-items: start; }
  @media (max-width: 1100px) { .peta-wadah { grid-template-columns: 1fr; } }
  #peta { width: 100%; height: calc(100vh - 300px); min-height: 520px; display: block; user-select: none; border: 1px solid var(--garis); border-radius: 10px;
    background: radial-gradient(circle at 50% 35%, #10203a 0, #0a0f1a 65%), #0a0f1a; }
  #peta.geser-peta { cursor: grabbing; }
  .statbar { display: grid; grid-template-columns: repeat(6, minmax(0, 1fr)); gap: 10px; margin-bottom: 12px; }
  .statbar .kartu { padding: 10px 12px; }
  .statbar .nilai { font-size: 20px; }
  .statbar .nilai button { font: inherit; color: inherit; background: #2a1215; border: 1px solid #7f1d1d; border-radius: 7px; padding: 1px 10px; cursor: pointer; display: inline-flex; align-items: center; gap: 6px; }
  .statbar .nilai button:hover, .statbar .nilai button:focus-visible { border-color: #ef4444; background: #3b1519; }
  .statbar .nilai button i { font-size: 16px; }
  @media (max-width: 900px) { .statbar { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
  .simpul { cursor: pointer; }
  .simpul text { pointer-events: none; }
  .simpul .nama { font-weight: 600; font-size: 12px; fill: #e8eef8; }
  .simpul .kecil { fill: #8391a7; font-size: 10.5px; font-family: var(--mono); }
  .simpul .nama-bawah { fill: #d6deeb; font-size: 11px; paint-order: stroke; stroke: #0a0f1a; stroke-width: 3px; }
  .simpul:hover .kartu-node { filter: drop-shadow(0 0 8px rgba(56,189,248,.45)); }
  .pel { cursor: pointer; }
  .pel:hover { stroke: #fff; stroke-width: 1.5; }
  .ruang-judul { fill: #7dd3fc; font-size: 12px; font-weight: 600; cursor: pointer; }
  .ruang-judul:hover { fill: #bae6fd; text-decoration: underline; }
  .cek-label { fill: #fecaca; font-size: 10px; font-weight: 700; letter-spacing: .05em; pointer-events: none; }
  @keyframes kedip { 50% { opacity: .35; } }
  .kedip { animation: kedip 1.2s infinite; }
  @media (prefers-reduced-motion: reduce) { .kedip { animation: none; } }
  #panel { background: var(--panel); border: 1px solid var(--garis); border-radius: 10px; padding: 14px; min-height: 300px; max-height: calc(100vh - 300px); overflow-y: auto; position: sticky; top: 12px; }
  .info-kotak h3 { margin: 0 0 2px; font-size: 15px; display: flex; align-items: center; gap: 7px; }
  .info-kotak .sub { font-size: 11.5px; color: var(--redup); margin-bottom: 10px; }
  .info-kotak .baris { display: flex; justify-content: space-between; gap: 10px; padding: 5px 0; border-bottom: 1px dashed #1b2638; font-size: 12.5px; }
  .info-kotak .baris span:first-child { color: var(--redup); }
  .info-kotak .baris span:last-child { font-family: var(--mono); text-align: right; }
  .info-kotak .judul-kecil { font-size: 11px; text-transform: uppercase; letter-spacing: .06em; color: var(--redup); margin: 12px 0 4px; }
  .info-kotak .daftar-kecil { font-size: 12px; }
  .info-kotak .user-pel { display: block; font-size: 11px; font-weight: 400; color: var(--redup); overflow-wrap: anywhere; }
  .info-kotak .daftar-kecil div { display: flex; justify-content: space-between; gap: 8px; padding: 3px 0; }
  .info-kotak .bulat { width: 9px; height: 9px; border-radius: 50%; display: inline-block; flex: none; }
  .info-kotak .petunjuk { font-size: 11.5px; color: var(--redup); margin-top: 12px; line-height: 1.5; }
  .info-kotak .petunjuk.ket { color: #cbd5e1; font-size: 12.5px; margin-top: 4px; background: #0b1220; border: 1px solid var(--garis); border-radius: 6px; padding: 8px 10px; }
  .info-kotak .petunjuk.ket p, .info-kotak .petunjuk.ket ol, .info-kotak .petunjuk.ket ul { margin: 0 0 6px; } .info-kotak .petunjuk.ket > :last-child { margin-bottom: 0; }
  .info-kotak .petunjuk.ket ol, .info-kotak .petunjuk.ket ul { padding-left: 20px; }
  .info-kotak .gangguan { border: 1px solid #7f1d1d; background: #2a0b0b; color: #fecaca; border-radius: 6px; padding: 8px 10px; font-size: 12px; margin: 8px 0; }
  .peta-wadah.sederhana { grid-template-columns: 1fr; }
  .peta-wadah.sederhana #panel { display: none; }
  #popup { position: fixed; z-index: 60; width: 300px; max-height: 70vh; overflow: hidden; pointer-events: none; display: none;
    background: rgba(13,21,36,.97); border: 1px solid #2a3b55; border-radius: 10px; padding: 12px 14px; box-shadow: 0 10px 30px rgba(0,0,0,.55); }
  #popup.terkunci { pointer-events: auto; overflow-y: auto; border-color: #38bdf8; }
  .bilah-kunci { display: flex; justify-content: space-between; align-items: center; gap: 8px; margin-bottom: 10px; }
  .bilah-kunci .tutup-kunci { margin-left: auto; font-size: 16px; line-height: 1; padding: 4px 8px; }
  .tombol-ciut { cursor: pointer; }
  .tombol-ciut circle { fill: #0c4a6e; stroke: #38bdf8; stroke-width: 1.4; }
  .tombol-ciut:hover circle { fill: #0369a1; }
  .tombol-ciut path { stroke: #fff; stroke-width: 1.8; stroke-linecap: round; }
  #peta.pasang .tombol-ciut, #peta.tambah .tombol-ciut { pointer-events: none; opacity: .4; }
  .pel.dikunci { stroke: #fff; stroke-width: 2; filter: drop-shadow(0 0 4px #38bdf8); }
  .simpul.dikunci .kartu-node { stroke-width: 3; filter: drop-shadow(0 0 5px #38bdf8); }
  .daftar-lihat { display: grid; }
  .daftar-lihat .brs { display: flex; align-items: center; gap: 8px; padding: 5px 0; border-bottom: 1px dashed #1b2638; font-size: 12.5px; }
  .daftar-lihat .brs > span:nth-child(2) { flex: 1; min-width: 0; overflow-wrap: anywhere; }
  .daftar-lihat small { display: block; color: var(--redup); font-size: 11.5px; }
  .bilah-kunci .kembali { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
  .ukur { display: grid; grid-template-columns: 1fr 1fr; gap: 6px; margin: 4px 0 8px; }
  .ukur div { background: #0b1220; border: 1px solid var(--garis); border-radius: 6px; padding: 6px 8px; min-width: 0; }
  .ukur small { display: block; color: var(--redup); font-size: 11px; }
  .ukur b { font-family: var(--mono); font-size: 14px; }
  .mini-grafik { min-height: 78px; margin-bottom: 6px; }
  .mini-grafik svg { display: block; width: 100%; height: 54px; background: #0b1220; border: 1px solid var(--garis); border-radius: 6px; }
  .mini-grafik .ket { display: flex; justify-content: space-between; gap: 8px; font-size: 11px; color: var(--redup); margin-top: 4px; }
  .pilih-warna { display: flex; flex-wrap: wrap; gap: 7px; margin: 6px 0 10px; }
  .pilih-warna button { width: 28px; height: 28px; border-radius: 50%; border: 2px solid #0d1524; outline: 1px solid #33445e; cursor: pointer; padding: 0; }
  .pilih-warna button:hover, .pilih-warna button:focus-visible { outline: 2px solid #38bdf8; }
  .pilih-warna button[aria-pressed=true] { outline: 3px solid #fff; }
  .daftar-patokan { display: flex; flex-wrap: wrap; gap: 6px; margin: 6px 0 8px; }
  .daftar-patokan > span { display: inline-flex; align-items: stretch; border: 1px solid var(--garis); border-radius: 6px; background: #0b1220; overflow: hidden; max-width: 100%; }
  .daftar-patokan > span.dipakai { border-color: #38bdf8; background: #12233d; }
  .daftar-patokan button { background: none; border: 0; color: inherit; font-size: 12.5px; padding: 6px 8px; cursor: pointer; display: flex; align-items: center; gap: 7px; min-width: 0; }
  .daftar-patokan button i { flex: none; width: 14px; height: 14px; border-radius: 50%; border: 1px solid #64748b; }
  .daftar-patokan button b { font-weight: 500; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
  .daftar-patokan button:hover, .daftar-patokan button:focus-visible { background: #1b2c47; }
  .daftar-patokan .buang { color: #94a3b8; padding: 6px 9px; }
  .simpan-patokan { display: flex; gap: 6px; margin-top: 8px; }
  .simpan-patokan input { flex: 1; min-width: 0; }
  .daftar-inti { display: grid; gap: 5px; margin: 6px 0 10px; }
  .daftar-inti button { display: flex; align-items: center; gap: 8px; width: 100%; text-align: left; background: #0b1220; color: inherit; border: 1px solid var(--garis); border-radius: 6px; padding: 6px 9px; font-size: 12.5px; cursor: pointer; }
  .daftar-inti button:hover, .daftar-inti button:focus-visible, .daftar-inti button[aria-pressed=true] { border-color: #38bdf8; }
  .daftar-inti button[aria-pressed=true] { background: #12233d; }
  .daftar-inti i { flex: none; width: 18px; height: 6px; border-radius: 3px; }
  .daftar-inti span { margin-left: auto; color: #94a3b8; }
  .alat-peta { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; justify-content: flex-end; }
  .legenda { display: flex; gap: 14px; flex-wrap: wrap; font-size: 12px; color: var(--redup); margin-top: 8px; }
  .legenda span i { display: inline-block; width: 18px; height: 4px; vertical-align: middle; margin-right: 5px; border-radius: 2px; }
  .legenda span b { display: inline-block; width: 9px; height: 9px; border-radius: 50%; vertical-align: middle; margin-right: 5px; }
  /* cari di peta */
  .cari-peta { position: relative; }
  .cari-peta input { width: 230px; padding: 4px 10px; font-size: 12.5px; }
  #hasil-peta { position: absolute; z-index: 50; top: calc(100% + 4px); left: 0; width: 330px; max-width: 88vw; max-height: 340px; overflow-y: auto; margin: 0; padding: 4px; list-style: none;
    background: #0d1524; border: 1px solid #2a3b55; border-radius: 8px; box-shadow: 0 10px 30px rgba(0,0,0,.55); font-size: 12.5px; }
  #hasil-peta[hidden] { display: none; }
  #hasil-peta li { display: flex; align-items: center; gap: 8px; padding: 6px 8px; border-radius: 6px; }
  #hasil-peta li[role=option] { cursor: pointer; }
  #hasil-peta li[aria-selected=true] { background: #12253b; }
  #hasil-peta li > span:last-child { min-width: 0; overflow-wrap: anywhere; }
  #hasil-peta small { display: block; color: var(--redup); }
  #hasil-peta .bulat { width: 9px; height: 9px; border-radius: 50%; flex: none; }
  .sorot { fill: none; stroke: #fde047; stroke-width: 3; pointer-events: none; animation: kedip 1s 4; }
  @media (prefers-reduced-motion: reduce) { .sorot { animation: none; } }
  /* edit bersama */
  .sedang-edit { display: flex; gap: 6px 14px; flex-wrap: wrap; align-items: center; margin-bottom: 12px; font-size: 12.5px; color: var(--redup); }
  .sedang-edit[hidden] { display: none; }
  .sedang-edit .orang { display: inline-flex; align-items: center; gap: 6px; color: var(--teks); }
  .sedang-edit .orang i { width: 9px; height: 9px; border-radius: 50%; }
  .lapis-editor { pointer-events: none; }
  .lapis-editor text { font-size: 10.5px; font-weight: 700; fill: #0a0f1a; }
  .konflik { border: 1px solid #b45309; background: #241405; color: #fde68a; border-radius: 8px; padding: 10px; font-size: 12.5px; }
  .konflik .aksi { margin-top: 8px; }
  /* mode edit */
  #peta.edit { border-color: #0369a1; }
  #peta.edit .simpul, #peta.edit .ruang-judul, #peta.edit .pegangan { cursor: grab; }
  #peta.edit .garis { cursor: pointer; }
  #peta.edit .garis:not(.pita):hover path:last-child, #peta.edit .pita .inti:hover { stroke: #fff; }
  #peta.pasang .simpul { cursor: crosshair; }
  #peta.tambah, #peta.tambah .simpul { cursor: copy; }
  .calon { fill: rgba(56,189,248,.12); stroke: #38bdf8; stroke-width: 2; stroke-dasharray: 5 4; pointer-events: none; }
  .pegangan { fill: rgba(125,211,252,.09); }
  .pegangan:hover { fill: rgba(125,211,252,.2); }
  .simpul.dipilih .kartu-node { stroke: #38bdf8; stroke-width: 3; }
  .simpul.tak-bisa { opacity: .22; }
  .simpul.tujuan .kartu-node { stroke: #fff; stroke-width: 3.5; }
  .line-baru { stroke: #38bdf8; stroke-width: 3; stroke-dasharray: 8 5; fill: none; pointer-events: none; }
  .bilah-edit { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; padding: 8px 12px; margin-bottom: 12px; border: 1px solid #0369a1; border-radius: 8px; background: #0c1a2e; font-size: 12.5px; }
  .bilah-edit[hidden] { display: none; }
  .bilah-edit .bantuan { color: var(--redup); }
  .tombol.nyala { background: #0c4a6e; border-color: #38bdf8; color: #fff; }
  .tombol:disabled { opacity: .45; cursor: default; }
  .form-peta { display: grid; gap: 10px; }
  .form-peta input, .form-peta select { width: 100%; }
  .form-peta .dua { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; }
  .form-peta .ket-titik { margin-top: 0; }
  .form-peta .bantuan-format { margin: 2px 4px; }
  .blok-pel { border: 1px solid var(--garis); border-radius: 8px; background: #0b1220; padding: 10px; }
  .blok-pel[hidden] { display: none; }
  .blok-pel .daftar-pel-odp { max-height: 190px; overflow-y: auto; margin-top: 6px; font-size: 12.5px; }
  .blok-pel .brs { display: flex; align-items: center; gap: 7px; padding: 4px 0; border-bottom: 1px dashed #1b2638; }
  .blok-pel .brs > span:nth-child(2) { flex: 1; min-width: 0; overflow-wrap: anywhere; }
  .blok-pel .brs small { display: block; color: var(--redup); }
  .blok-pel details { margin-top: 8px; font-size: 12.5px; }
  .blok-pel summary { cursor: pointer; color: var(--aksen); }
  .blok-pel .ket-cari { font-size: 11.5px; color: var(--redup); margin-top: 6px; }
  .form-peta .aksi { display: flex; gap: 6px; flex-wrap: wrap; }
  #kabar { position: fixed; left: 50%; bottom: 24px; transform: translateX(-50%); z-index: 70; max-width: min(560px, 92vw); margin: 0; box-shadow: 0 10px 30px rgba(0,0,0,.55); }
  #kabar[hidden] { display: none; }
  #banner .pesan { margin-bottom: 8px; }
  #banner .pesan a { color: #fecaca; text-decoration: underline; cursor: pointer; }
</style>
@endpush
@section('isi')
<div class="atas">
  <div><h1>Peta pelanggan</h1><div class="sub" id="info">Memuat…</div></div>
  <div class="alat-peta">
    <div class="cari-peta">
      <input type="search" id="cari-peta" maxlength="60" autocomplete="off" placeholder="Cari pelanggan / ODP di peta" aria-label="Cari pelanggan atau titik di peta" role="combobox" aria-expanded="false" aria-controls="hasil-peta" aria-autocomplete="list">
      <ul id="hasil-peta" role="listbox" aria-label="Hasil pencarian" hidden></ul>
    </div>
    <button type="button" class="tombol kecil" id="ciut-semua"><i class="bx bx-collapse"></i> Ciutkan ke ODC</button>
    <button type="button" class="tombol kecil" id="buka-semua"><i class="bx bx-expand"></i> Buka semua</button>
    <button type="button" class="tombol kecil" id="tombol-mode" title="Detail: kartu titik + titik pelanggan + panel info. Sederhana: titik & kabel saja, info lewat popup."><i class="bx bx-detail"></i> <span>Tampilan: Detail</span></button>
    <button type="button" class="tombol kecil" id="tombol-pas"><i class="bx bx-expand-alt"></i> Pas layar</button>
    @if ($bolehKelola)<button type="button" class="tombol" id="tombol-edit" aria-pressed="false"><i class="bx bx-edit"></i> <span>Mode edit</span></button>
    <a href="{{ route('nms.titik') }}" class="tombol"><i class="bx bx-git-branch"></i> Kelola ODP</a>@endif
  </div>
</div>
<div id="banner"></div>
@if ($bolehKelola)
<div class="bilah-edit" id="bilah-edit" hidden>
  <button type="button" class="tombol kecil" id="tombol-tambah" aria-pressed="false"><i class="bx bx-plus"></i> Tambah titik</button>
  <button type="button" class="tombol kecil" id="tombol-line" aria-pressed="false"><i class="bx bx-git-commit"></i> Pasang line</button>
  <button type="button" class="tombol kecil" id="tombol-rapi" title="Susun ulang semua titik secara otomatis"><i class="bx bx-align-left"></i> Rapikan semua</button>
  <button type="button" class="tombol kecil" id="tombol-urung" disabled><i class="bx bx-undo"></i> Urungkan</button>
  <span class="bantuan" id="bantuan-edit"></span>
</div>
<div class="pesan" id="kabar" role="status" hidden></div>
<template id="tpl-form-titik">
  <form class="form-peta" autocomplete="off">
    <div><h3 data-isi="judul"></h3><div class="sub" data-isi="status" style="margin:0"></div></div>
    <div class="blok-pel" data-khusus="pelanggan" hidden>
      <label for="fp-cari-pel" data-isi="jumlah-pel"></label>
      <input id="fp-cari-pel" type="search" maxlength="60" placeholder="Ketik nama, kode, atau username untuk memasang">
      <div data-isi="hasil-pel" aria-live="polite"></div>
      <details data-isi="lipat"><summary data-isi="ringkas-pel"></summary><div class="daftar-pel-odp" data-isi="terpasang"></div></details>
    </div>
    <div data-khusus="jenis"><label for="fp-jenis">Jenis</label><select id="fp-jenis" name="jenis">@foreach (\App\Nms\Models\Titik::JENIS as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
    <div><label for="fp-nama">Nama</label><input id="fp-nama" name="nama" required maxlength="80"></div>
    <div data-khusus="induk"><label for="fp-induk">Line dari (induk)</label><select id="fp-induk" name="induk_id"></select></div>
    <div data-khusus="lewat"><label for="fp-lewat">Lewat box terakhir (hanya numpang lewat, bukan induk)</label><select id="fp-lewat" name="lewat_id"></select><div class="petunjuk">Lewat beberapa box? Pilih box terakhir sebelum titik ini, box sebelumnya ikut otomatis.</div></div>
    <div data-khusus="olt"><label for="fp-ip">IP manajemen OLT (di-ping)</label><input id="fp-ip" name="ip" placeholder="opsional"></div>
    <div data-khusus="odp"><label for="fp-kapasitas">Kapasitas port</label><input id="fp-kapasitas" name="kapasitas" type="number" min="1" max="256" placeholder="mis. 8 / 16"></div>
    <div class="dua">
      <div><label for="fp-lat">Latitude</label><input id="fp-lat" name="lat" inputmode="decimal" placeholder="-7.12345"></div>
      <div><label for="fp-lng">Longitude</label><input id="fp-lng" name="lng" inputmode="decimal" placeholder="112.12345"></div>
    </div>
    <div><label for="fp-alamat">Alamat / patokan</label><input id="fp-alamat" name="alamat" maxlength="160"></div>
    <div class="ket-titik"><label for="fp-ket">Keterangan</label>
      @include('nms.partials.alat_format')
      <textarea id="fp-ket" name="keterangan" rows="5" maxlength="{{ \App\Nms\Models\Titik::KETERANGAN_MAKS }}"></textarea>
    </div>
    <div class="aksi">
      <button class="tombol utama"><i class="bx bx-save"></i> Simpan</button>
      <button type="button" class="tombol" data-aksi="tutup">Tutup</button>
      <button type="button" class="tombol" data-aksi="cabang"><i class="bx bx-plus"></i> Tambah cabang</button>
      <button type="button" class="tombol" data-aksi="ciut"></button>
      <button type="button" class="tombol" data-aksi="rapi" title="Susun ulang semua titik di bawah titik ini"><i class="bx bx-align-left"></i> Rapikan blok</button>
    </div>
    <div class="petunjuk" style="margin:0" data-khusus="kelola"><a data-isi="kelola">Ubah jenis, nonaktifkan, atau hapus di Kelola ODP</a></div>
  </form>
</template>
@endif
<div class="sedang-edit" id="sedang-edit" role="status" hidden></div>
<div class="statbar" id="statbar"></div>
<div class="peta-wadah" id="wadah-peta">
  <svg id="peta"></svg>
  <aside id="panel" class="info-kotak"></aside>
</div>
<div id="popup" class="info-kotak"></div>
<div class="legenda">
  <span><b style="background:var(--up)"></b>Pelanggan online / titik normal</span>
  <span><b style="background:var(--warn)"></b>Sebagian pelanggan offline</span>
  <span><b style="background:var(--down)"></b>Offline / titik down = <b style="background:none;width:auto;height:auto;color:#fecaca">CEK DI SINI</b></span>
  <span><b style="background:var(--dampak)"></b>Terdampak (ikut padam karena titik hulu)</span>
  <span><b style="background:#475569"></b>Tidak diketahui (router PPPoE tidak terbaca)</span>
  <span><b style="background:#1f2937;border:1px solid #475569"></b>Tidak dipantau (isolir / nonaktif / belum online)</span>
  <span>Warna line menurut asalnya: <i style="background:#c084fc;margin-left:6px"></i>dari OLT <i style="background:#60a5fa;margin-left:8px"></i>dari PON <i style="background:#2dd4bf;margin-left:8px"></i>dari ODC <i style="background:#facc15;margin-left:8px"></i>dari ODP (estafet)@if ($bolehKelola), bisa diganti per line lewat Mode edit → klik line @endif</span>
  <span><svg width="26" height="12" viewBox="0 0 26 12" style="vertical-align:middle;margin-right:5px" aria-hidden="true"><path d="M0,10H6A7,7 0 0 1 20,10H26" fill="none" stroke="#2dd4bf" stroke-width="2.4"/></svg>Line melengkung = melompati line lain, tidak tersambung</span>
  <span><svg width="30" height="12" viewBox="0 0 30 12" style="vertical-align:middle;margin-right:5px" aria-hidden="true"><path d="M0,3H30" stroke="#a855f7" stroke-width="3"/><path d="M0,6H30" stroke="#3b82f6" stroke-width="3"/><path d="M0,9H30" stroke="#22d3ee" stroke-width="3"/></svg>Kabel multi core: satu warna untuk satu ODP, berhenti di ODP itu (sisanya hanya numpang lewat)</span>
  <span><b style="background:#b45309;border-radius:6px;width:auto;height:auto;padding:0 6px;color:#fff;font-size:10px">PENUH</b>Port ODP terisi semua (kapasitas diisi di data ODP)</span>
  <span><i style="background:repeating-linear-gradient(90deg,#ef4444 0 5px,transparent 5px 9px)"></i>Kabel menuju titik down: cek kabel / splitter di sini</span>
  @if ($bolehKelola)<span>Mode edit: geser titik atau judul kotak (satu blok ikut pindah), klik titik untuk mengubah data (ODP: sekaligus pasang / lepas pelanggan), Pasang line untuk menghubungkan, Tambah titik untuk membuat OLT/PON/ODC/ODP baru</span>@endif
  <span>Klik titik / pelanggan / judul kotak = kunci detailnya (Esc atau klik area kosong = lepas) · tombol − / + atau klik ganda = ciutkan / buka cabang · scroll = zoom, geser area kosong = pindah</span>
</div>
@endsection

@push('skrip')
<script>
(() => {
  const URL_DATA = @json(route('nms.peta-pelanggan.data'));
  const URL_LIVE = @json(route('nms.peta-pelanggan.live'));
  const URL_POSISI = @json($bolehKelola ? route('nms.titik.posisi') : null);
  const URL_PPPOE = @json(url('/nms/pppoe')) + '/';
  const URL_TITIK = @json($bolehKelola ? route('nms.titik') : null);
  const LEWAT = @json(\App\Nms\Models\Titik::LEWAT);
  const INDUK_BOLEH = @json(\App\Nms\Models\Titik::INDUK_BOLEH);
  const CSRF = document.querySelector('meta[name=csrf-token]').content;
  const svg = document.getElementById('peta');
  const panel = document.getElementById('panel');
  const popup = document.getElementById('popup');
  const NS = 'http://www.w3.org/2000/svg';
  const WARNA = { up: '#22c55e', sebagian: '#f59e0b', down: '#ef4444', terdampak: '#fb923c', kosong: '#64748b', unknown: '#64748b',
    online: '#22c55e', offline: '#ef4444', tak_tahu: '#475569', abaikan: '#1f2937' };
  const LABEL_PEL = { online: 'Online', offline: 'Offline', tak_tahu: 'Tidak diketahui (router PPPoE tidak terbaca)', abaikan: 'Tidak dipantau (isolir / nonaktif / belum online)' };
  const WARNA_JENIS = { olt: '#c084fc', pon: '#60a5fa', odc: '#2dd4bf', odp: '#facc15' };
  const WARNA_KOTAK = { olt: ['#4c3a6b', 'rgba(192,132,252,.03)'], pon: ['#1e3a5f', 'rgba(96,165,250,.035)'], odc: ['#1c4f4a', 'rgba(45,212,191,.03)'], odp: ['#51471a', 'rgba(250,204,21,.03)'] };
  const URUT_JENIS = { olt: 0, pon: 1, odc: 2, odp: 3 };
  const KOLOM = 250, KARTU_W = 168, KARTU_H = 46, PER_BARIS = 10, JARAK_PEL = 13, PAD = 12, JUDUL = 18;
  // mode edit: selalu mati saat halaman dibuka, supaya titik tidak tergeser tanpa sengaja
  let edit = false, pasang = false, tambah = false, calon = null, kotakTampil = [], pilihan = null, kotor = false, sibuk = false, versi = 0, tertunda = false, habisGeser = false;
  const tumpuk = []; // langkah yang bisa diurungkan: { label, balik: () => Promise }
  // edit bersama: versi data yang tampil, editor lain, titik yang simpannya masih berjalan
  let editor = [], gerak = null, revForm = null, nomorSimpan = 0, ditolak = false;
  const menunggu = {}, TAB = Math.random().toString(36).slice(2, 12);
  let data = null, pos = {}, vb = null, vbManual = false, tunjuk = null, berubah = new Set();
  let kunci = null, klikAkhir = null; // detail yang dikunci dengan klik (mode lihat): { id, u } — tidak berganti saat kursor melewati titik lain
  let ciut = new Set(JSON.parse(localStorage.getItem('nms-peta-pel-ciut') || '[]'));
  let sederhana = localStorage.getItem('nms-peta-pel-mode') === 'sederhana';

  const el = (tag, attr = {}, induk = null) => { const e = document.createElementNS(NS, tag); for (const k in attr) e.setAttribute(k, attr[k]); if (induk) induk.appendChild(e); return e; };
  const esc = t => String(t ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const potong = (t, n) => (t = String(t ?? '')).length > n ? t.slice(0, n - 1) + '…' : t;
  const sejak = iso => { if (!iso) return '–'; const d = (Date.now() - new Date(iso)) / 1000; const h = Math.floor(d / 86400), j = Math.floor(d % 86400 / 3600), m = Math.max(0, Math.floor(d % 3600 / 60)); return (h ? `${h} hari ${j} jam` : j ? `${j} jam ${m} mnt` : `${m} mnt`) + ' lalu'; };
  const simpanCiut = () => localStorage.setItem('nms-peta-pel-ciut', JSON.stringify([...ciut]));

  // ---------- struktur pohon ----------
  let byId = {}, anak = {}, pelPer = {}, lewatPer = {}, akar = [];
  const susun = () => {
    byId = {}; anak = {}; pelPer = {};
    data.titik.forEach(t => { byId[t.id] = t; });
    data.titik.forEach(t => { const k = t.induk_id && byId[t.induk_id] ? t.induk_id : 0; (anak[k] = anak[k] || []).push(t); });
    Object.values(anak).forEach(a => a.sort((p, q) => (URUT_JENIS[p.jenis] - URUT_JENIS[q.jenis]) || p.nama.localeCompare(q.nama, 'id', { numeric: true })));
    data.pelanggan.forEach(p => (pelPer[p.titik_id] = pelPer[p.titik_id] || []).push(p));
    akar = anak[0] || [];
    // kabel yang numpang lewat box saudaranya: di tata letak otomatis ditaruh di kanan box itu (induknya tetap)
    lewatPer = {};
    data.titik.forEach(t => { const l = byId[t.lewat_id]; if (l && t.induk_id && l.induk_id === t.induk_id && l.id !== t.id) (lewatPer[l.id] = lewatPer[l.id] || []).push(t); });
  };
  const turunan = (id, hasil = []) => { (anak[id] || []).forEach(c => { if (!hasil.includes(c.id)) { hasil.push(c.id); turunan(c.id, hasil); } }); return hasil; };
  const tersembunyi = id => { const seen = new Set(); for (let t = byId[byId[id]?.induk_id]; t && !seen.has(t.id); t = byId[t.induk_id]) { seen.add(t.id); if (ciut.has(t.id)) return true; } return false; };
  const namaT = t => `${t.label_jenis} ${t.nama}`;
  const ditaruhLewat = t => (lewatPer[t.lewat_id] || []).includes(t);
  const punyaAnak = id => (anak[id] || []).length > 0;

  // ---------- tata letak otomatis (kiri → kanan), posisi tersimpan dipakai bila ada ----------
  // penuh = seolah semua cabang terbuka di tampilan Detail (dipakai Rapikan blok, supaya cukup longgar di semua tampilan)
  const tinggiBaris = (t, penuh = false) => {
    if (sederhana && !penuh) return 54;
    const n = t.jenis === 'odp' && (penuh || !ciut.has(t.id)) ? (pelPer[t.id] || []).length : 0;
    return Math.max(KARTU_H + 22, 26 + Math.ceil(n / PER_BARIS) * JARAK_PEL + 8);
  };
  // lebar kolom berikutnya: ODP (estafet) memberi ruang untuk deretan titik pelanggannya
  const lebarKolom = (t, penuh = false) => {
    const n = t.jenis === 'odp' && (penuh || (!sederhana && !ciut.has(t.id))) ? Math.min(PER_BARIS, (pelPer[t.id] || []).length) : 0;
    return n ? Math.max(KOLOM, KARTU_W + 14 + n * JARAK_PEL + 60) : KOLOM;
  };
  /** Posisi otomatis untuk titik-titik akar dan semua cabangnya. @return [posisi per id, y terakhir] */
  const susunOtomatis = (daftarAkar, penuh = false) => {
    const auto = {}; let yy = 40;
    const tempat = (t, x, jejak) => {
      const c = [...(ciut.has(t.id) && !penuh ? [] : (anak[t.id] || []).filter(x => !ditaruhLewat(x))), ...(lewatPer[t.id] || [])].filter(x => !jejak.has(x.id));
      if (!c.length) { const h = tinggiBaris(t, penuh); auto[t.id] = { x, y: yy + h / 2 }; yy += h; return; }
      yy += PAD + JUDUL; // ruang untuk judul & tepi kotak grup
      c.forEach(a => tempat(a, x + lebarKolom(t, penuh), new Set([...jejak, a.id])));
      yy += PAD;
      auto[t.id] = { x, y: (auto[c[0].id].y + auto[c[c.length - 1].id].y) / 2 };
    };
    daftarAkar.forEach(t => { tempat(t, 60, new Set([t.id])); yy += 34; });
    return [auto, yy];
  };
  const tataLetak = () => {
    gerak = null;
    let [auto, yy] = susunOtomatis(akar);
    data.titik.forEach(t => {
      if (berubah.has(t.id) && pos[t.id]) return; // sedang digeser / simpannya belum dijawab server
      pos[t.id] = (t.x != null && t.y != null) ? { x: t.x, y: t.y } : (auto[t.id] || { x: 60, y: yy += 60 });
    });
  };

  // ---------- gambar ----------
  // warna line: gangguan selalu menang (merah / oranye), lalu pilihan user, lalu bawaan: urutan pelangi untuk inti kabel multi core, selain itu menurut jenis induk
  const PELANGI = ['#a855f7', '#3b82f6', '#22d3ee', '#22c55e', '#facc15', '#f472b6', '#f8fafc', '#b45309']; // tanpa merah & oranye: itu tanda gangguan
  let ruasKabel = [], warnaInti = {}; // potongan kabel yang tampil: { a, b, inti: [titik yang dilayani] }
  const warnaBawaan = t => warnaInti[t.id] || WARNA_JENIS[byId[t.induk_id]?.jenis] || '#94a3b8';
  /** Nama warna patokan yang dipakai line ini, kosong bila bukan warna patokan. */
  const namaWarna = t => (t.warna && (data.patokan_warna || []).find(p => p.warna === t.warna)?.nama) || '';
  const warnaKabel = t => ({ down: WARNA.down, terdampak: WARNA.terdampak }[t.status] || t.warna || warnaBawaan(t));
  const gelap = w => { const n = parseInt(w.slice(1), 16); return ((n >> 16) * 299 + (n >> 8 & 255) * 587 + (n & 255) * 114) / 1000 < 80; };
  const lengkung = ruas => ruas.map(([x1, y1, x2, y2], n) => { const m = (x1 + x2) / 2; return `${n ? '' : `M${x1},${y1} `}C${m},${y1} ${m},${y2} ${x2},${y2}`; }).join(' ');
  /** Semua box yang dilewati kabel ke t, urut dari induk (ODC → ODP-1 → ODP-2 → t): lewat_id = box terakhir, sisanya mengikuti asal kabel box itu. Sama dengan Titik::rantaiLewat. */
  const rantaiLewat = t => {
    const hasil = [], ada = new Set([t.id, t.induk_id]);
    for (let l = byId[t.lewat_id]; l && LEWAT.includes(l.jenis) && !ada.has(l.id); l = byId[l.lewat_id || l.induk_id]) { ada.add(l.id); hasil.unshift(l); }
    return hasil;
  };
  const boxLewat = t => rantaiLewat(t).filter(l => !tersembunyi(l.id)); // yang sedang tampil saja
  /** Kabel per potongan antar box. Line yang melewati potongan yang sama = inti dari satu kabel multi core; yang berhenti lebih dulu di tepi atas. */
  const susunKabel = line => {
    const per = new Map(), rute = new Map(line.map(t => [t, [byId[t.induk_id], ...boxLewat(t), t]])); warnaInti = {};
    const urut = [...line].sort((p, q) => rute.get(p).length - rute.get(q).length || p.nama.localeCompare(q.nama, 'id', { numeric: true }));
    urut.forEach(t => {
      const r = rute.get(t);
      for (let n = 1; n < r.length; n++) { const k = r[n - 1].id + '-' + r[n].id; if (!per.has(k)) per.set(k, { a: r[n - 1], b: r[n], inti: [] }); per.get(k).inti.push(t); }
    });
    ruasKabel = [...per.values()];
    // warna bawaan inti: berbeda dari semua inti lain yang pernah satu kabel dengannya
    const teman = new Map();
    ruasKabel.filter(k => k.inti.length > 1).forEach(k => k.inti.forEach(t => { if (!teman.has(t)) teman.set(t, new Set()); k.inti.forEach(x => teman.get(t).add(x)); }));
    urut.filter(t => teman.has(t)).forEach((t, n) => { const pakai = new Set([...teman.get(t)].map(x => warnaInti[x.id])); warnaInti[t.id] = PELANGI.find(w => !pakai.has(w)) || PELANGI[n % PELANGI.length]; });
    return ruasKabel;
  };
  const LOMPAT = 7, RUAS = 28, TEBAL_INTI = 3; // jari-jari lompatan; jumlah ruas lurus untuk mencari persilangan; lebar satu inti
  const uraikan = ruas => {
    const p = []; let s = 0;
    ruas.forEach(([x1, y1, x2, y2], k) => {
      const m = (x1 + x2) / 2;
      for (let n = k ? 1 : 0; n <= RUAS; n++) {
        const t = n / RUAS, u = 1 - t, x = u ** 3 * x1 + 3 * u * t * m + t ** 3 * x2, y = (u ** 3 + 3 * u * u * t) * y1 + (3 * u * t * t + t ** 3) * y2, a = p[p.length - 1];
        if (a) s += Math.hypot(x - a.x, y - a.y);
        p.push({ x, y, s });
      }
    });
    p.potong = [];
    for (let n = 0; n < p.length - 1; n += 7) {
      const ke = Math.min(n + 7, p.length - 1), b = { dari: n, ke, x1: Infinity, y1: Infinity, x2: -Infinity, y2: -Infinity };
      for (let k = n; k <= ke; k++) { b.x1 = Math.min(b.x1, p[k].x); b.x2 = Math.max(b.x2, p[k].x); b.y1 = Math.min(b.y1, p[k].y); b.y2 = Math.max(b.y2, p[k].y); }
      p.potong.push(b);
    }
    return p;
  };
  /** Jarak (sepanjang line p) tempat p menyilang q. Ujung line dan yang hampir sejajar tidak dihitung. */
  const persilangan = (p, q, R) => {
    const hasil = [], akhir = p[p.length - 1].s, qAkhir = q[q.length - 1].s, tepi = R + 5;
    // potongan 7 ruas yang kotaknya tidak bertemu dilewati sekaligus, supaya peta besar tetap ringan
    for (const kp of p.potong) for (const kq of q.potong) {
      if (kp.x1 > kq.x2 || kp.x2 < kq.x1 || kp.y1 > kq.y2 || kp.y2 < kq.y1) continue;
      for (let i = kp.dari; i < kp.ke; i++) {
        const a = p[i], b = p[i + 1], ax = b.x - a.x, ay = b.y - a.y, x1 = Math.min(a.x, b.x), x2 = Math.max(a.x, b.x), y1 = Math.min(a.y, b.y), y2 = Math.max(a.y, b.y);
        for (let j = kq.dari; j < kq.ke; j++) {
          const c = q[j], d = q[j + 1];
          if ((c.x < x1 && d.x < x1) || (c.x > x2 && d.x > x2) || (c.y < y1 && d.y < y1) || (c.y > y2 && d.y > y2)) continue;
          const bx = d.x - c.x, by = d.y - c.y, silang = ax * by - ay * bx;
          if (Math.abs(silang) < .2 * Math.hypot(ax, ay) * Math.hypot(bx, by)) continue;
          const f = ((c.x - a.x) * by - (c.y - a.y) * bx) / silang, h = ((c.x - a.x) * ay - (c.y - a.y) * ax) / silang;
          if (f < 0 || f >= 1 || h < 0 || h >= 1) continue;
          const s = a.s + f * (b.s - a.s), r = c.s + h * (d.s - c.s);
          if (s > tepi && s < akhir - tepi && r > 6 && r < qAkhir - 6) hasil.push(s);
        }
      }
    }
    return hasil;
  };
  /** Line yang melompati line lain: di tiap persilangan diganti busur (selalu ke atas) berjari-jari R. @return [titik-titik line, titik-titik per busur] */
  const lintasan = (p, silang, R) => {
    const lompat = [], N = p.length - 1, akhir = p[N].s;
    silang.sort((a, b) => a - b).forEach(s => { const l = lompat[lompat.length - 1]; if (l && s - R < l[1] + 3) l[1] = Math.min(akhir, s + R); else lompat.push([Math.max(0, s - R), Math.min(akhir, s + R)]); });
    const di = s => { let n = 1; while (n < N && p[n].s < s) n++; const a = p[n - 1], b = p[n], f = Math.min(1, (s - a.s) / (b.s - a.s || 1)); return [a.x + (b.x - a.x) * f, a.y + (b.y - a.y) * f]; };
    const q = [p[0]], busur = []; let n = 1;
    lompat.forEach(([s1, s2]) => {
      while (n < N && p[n].s < s1) q.push(p[n++]);
      while (n < N && p[n].s <= s2) n++;
      const [ax, ay] = di(s1), [bx, by] = di(s2), l = Math.hypot(bx - ax, by - ay) || 1, arah = bx >= ax ? 1 : -1, nx = arah * (by - ay) / l, ny = -arah * (bx - ax) / l, b = [];
      for (let k = 0; k <= 12; k++) { const u = Math.PI * k / 12, f = (1 - Math.cos(u)) / 2, h = Math.sin(u) * R; b.push({ x: ax + (bx - ax) * f + nx * h, y: ay + (by - ay) * f + ny * h }); }
      q.push(...b); busur.push(b);
    });
    for (; n <= N; n++) q.push(p[n]);
    return [q, busur];
  };
  const jalur = q => 'M' + q.map(t => `${t.x.toFixed(1)},${t.y.toFixed(1)}`).join(' L');
  /** Garis sejajar sejauh o dari q (inti-inti kabel multi core menempel berdampingan). */
  const sejajar = (q, o) => q.map((t, n) => { const a = q[Math.max(0, n - 1)], b = q[Math.min(q.length - 1, n + 1)], l = Math.hypot(b.x - a.x, b.y - a.y) || 1; return { x: t.x - (b.y - a.y) / l * o, y: t.y + (b.x - a.x) / l * o }; });
  const kanan = t => pos[t.id].x + (sederhana ? 16 : KARTU_W / 2);
  const kiri = t => pos[t.id].x - (sederhana ? 16 : KARTU_W / 2);
  /** Isi port ODP dibanding kapasitasnya (hanya bila kapasitas diisi). */
  const penuh = t => { const n = (pelPer[t.id] || []).length; return t.jenis !== 'odp' || !t.kapasitas || n < t.kapasitas ? '' : n > t.kapasitas ? 'LEBIH' : 'PENUH'; };
  const ringkasCiut = id => {
    const ids = [id, ...turunan(id)]; let on = 0, tot = 0, odp = 0, down = 0;
    ids.forEach(i => { const t = byId[i]; if (t.jenis === 'odp') { odp++; if (t.status === 'down' || t.status === 'terdampak') down++; } });
    const t = byId[id]; on = t.pantau - t.offline; tot = t.pantau;
    return { on, tot, odp, down };
  };

  const gambar = () => {
    svg.innerHTML = '';
    const kotak = el('g', {}, svg), kabel = el('g', {}, svg), simpul = el('g', {}, svg);
    const tampak = data.titik.filter(t => !tersembunyi(t.id));
    const tampakSet = new Set(tampak.map(t => t.id));

    // kotak blok untuk setiap titik bercabang (OLT, PON, ODC, ODP estafet); kotak anak selalu di dalam kotak induknya
    const kotakGrup = [];
    const batas = (t, dalam) => {
      const p = pos[t.id], n = t.jenis === 'odp' && !sederhana ? (pelPer[t.id] || []).length : 0;
      const b = { x1: p.x - (sederhana ? 20 : KARTU_W / 2), y1: p.y - (sederhana ? 20 : KARTU_H / 2),
        x2: p.x + (sederhana ? 20 : KARTU_W / 2) + (n ? 10 + Math.min(PER_BARIS, n) * JARAK_PEL : 0),
        y2: p.y + Math.max(sederhana ? 34 : KARTU_H / 2, n ? Math.ceil(n / PER_BARIS) * JARAK_PEL - KARTU_H / 2 + 6 : 0) };
      if (ciut.has(t.id) || !punyaAnak(t.id)) return b;
      const k = { t, dalam }; kotakGrup.push(k);
      anak[t.id].forEach(a => { const c = batas(a, dalam + 1); b.x1 = Math.min(b.x1, c.x1); b.y1 = Math.min(b.y1, c.y1); b.x2 = Math.max(b.x2, c.x2); b.y2 = Math.max(b.y2, c.y2); });
      return Object.assign(k, { x1: b.x1 - PAD, y1: b.y1 - PAD - JUDUL, x2: b.x2 + PAD, y2: b.y2 + PAD });
    };
    akar.forEach(t => batas(t, 0));
    kotakTampil = kotakGrup;
    kotakGrup.sort((a, b) => a.dalam - b.dalam).forEach(k => {
      const [garis, isi] = WARNA_KOTAK[k.t.jenis], putus = k.t.status === 'down';
      el('rect', { x: k.x1, y: k.y1, width: k.x2 - k.x1, height: k.y2 - k.y1, rx: 12, fill: isi,
        stroke: putus ? WARNA.down : garis, 'stroke-width': putus ? 2 : 1.2, 'stroke-dasharray': '6 5' }, kotak);
      const geserBlok = e => mulaiGeser(e, k.t.id, true);
      if (edit) el('rect', { x: k.x1 + 4, y: k.y1 + 3, width: k.x2 - k.x1 - 8, height: JUDUL, rx: 6, class: 'pegangan' }, kotak).addEventListener('mousedown', geserBlok);
      const jdl = el('text', { x: k.x1 + 12, y: k.y1 + 16, class: 'ruang-judul' }, kotak);
      jdl.textContent = `${namaT(k.t)} · ${k.t.pantau - k.t.offline}/${k.t.pantau} online`;
      jdl.addEventListener('mouseenter', () => tampilkan({ titik: k.t }));
      jdl.addEventListener('mousedown', geserBlok);
    });

    // kabel antar box; yang digambar belakangan (ODP, kabel multi core, lalu yang down) melompati yang sudah ada
    const urutLine = k => (k.inti.some(t => t.status === 'down') ? 10 : 0) + (k.inti.length > 1 ? 5 : 0) + URUT_JENIS[k.b.jenis], sudah = [];
    const lompati = tampak.length < 80 || !(gerak || geser?.pindah); // peta besar: lompatan dihitung setelah titik selesai digeser
    susunKabel(tampak.filter(t => byId[t.induk_id] && tampakSet.has(t.induk_id))).slice().sort((a, b) => urutLine(a) - urutLine(b)).forEach(({ a, b, inti }) => {
      const u = [[kanan(a), pos[a.id].y, kiri(b), pos[b.id].y]], p = uraikan(u), xs = p.map(q => q.x), ys = p.map(q => q.y), multi = inti.length > 1, lebar = multi ? inti.length * TEBAL_INTI : 0;
      const k = { p, lebar, x1: Math.min(...xs), x2: Math.max(...xs), y1: Math.min(...ys), y2: Math.max(...ys) };
      const temu = !lompati ? [] : sudah.filter(o => o.x1 < k.x2 && o.x2 > k.x1 && o.y1 < k.y2 && o.y2 > k.y1).map(o => { const R = LOMPAT + (lebar + o.lebar) / 2; return [persilangan(p, o.p, R), R]; }).filter(([s]) => s.length);
      sudah.push(k);
      const [q, busur] = temu.length ? lintasan(p, temu.flatMap(([s]) => s), Math.max(...temu.map(([, R]) => R))) : [p, []];
      const g = el('g', { class: 'garis' + (multi ? ' pita' : ''), 'data-line': inti.map(t => t.id).join(' ') }, kabel);
      const d = temu.length ? jalur(q) : lengkung(u), t0 = inti[0], tebal = multi ? lebar : t0.status === 'down' ? 3.6 : (t0.jenis === 'odp' ? 2.4 : 3.4);
      el('path', { d, fill: 'none', stroke: 'transparent', 'stroke-width': tebal + 10 }, g);
      busur.forEach(b => el('path', { d: jalur(b), fill: 'none', stroke: '#0a0f1a', 'stroke-width': tebal + 5 }, g)); // celah di line yang dilompati
      if (multi) el('path', { d, fill: 'none', stroke: '#475569', 'stroke-width': lebar + 2.4 }, g); // selubung kabel
      else if (gelap(warnaKabel(t0))) el('path', { d, fill: 'none', stroke: '#94a3b8', 'stroke-width': tebal + 2 }, g); // warna gelap diberi tepi terang
      inti.forEach((t, n) => {
        const putus = t.status === 'down';
        const e = el('path', { d: multi ? jalur(sejajar(q, (n - (inti.length - 1) / 2) * TEBAL_INTI)) : d, fill: 'none', stroke: warnaKabel(t), 'stroke-width': multi ? TEBAL_INTI : tebal,
          'stroke-dasharray': putus ? '7 5' : (t.status === 'terdampak' ? '3 4' : ''), class: 'inti' + (putus ? ' kedip' : ''), opacity: !multi && ['kosong', 'unknown'].includes(t.status) ? .8 : 1 }, g);
        e.addEventListener('click', () => { g.dataset.klik = t.id; });
      });
      g.addEventListener('mouseenter', () => tampilkan({ kabel: multi ? [a, b, inti] : [byId[t0.induk_id], t0] }));
      g.addEventListener('click', () => { const id = +(g.dataset.klik || t0.id); delete g.dataset.klik; if (edit && !tambah && !habisGeser) pilihKabel(id); });
    });

    // titik
    tampak.forEach(t => {
      const p = pos[t.id], w = WARNA[t.status] || '#64748b';
      const g = el('g', { class: 'simpul' + (edit && pilihan === t.id ? ' dipilih' : '') + (kunci?.id === t.id && !kunci.u ? ' dikunci' : ''), 'data-titik': t.id, transform: `translate(${p.x},${p.y})` }, simpul);
      const isCiut = ciut.has(t.id) && punyaAnak(t.id);
      if (t.status === 'down') {
        el('rect', { x: -40, y: (sederhana ? -36 : -KARTU_H / 2 - 18), width: 80, height: 14, rx: 7, fill: '#7f1d1d', class: 'kedip' }, g);
        el('text', { x: 0, y: (sederhana ? -26 : -KARTU_H / 2 - 8), 'text-anchor': 'middle', class: 'cek-label' }, g).textContent = 'CEK DI SINI';
      }
      if (sederhana) {
        el('circle', { r: 16, fill: '#0f1b2e', stroke: w, 'stroke-width': t.status === 'down' ? 3.5 : 2.2, class: 'kartu-node' }, g);
        el('text', { y: 3.5, 'text-anchor': 'middle', fill: WARNA_JENIS[t.jenis], style: 'font-size:8.5px;font-weight:700' }, g).textContent = t.label_jenis;
        el('text', { y: 30, 'text-anchor': 'middle', class: 'nama-bawah' }, g).textContent = potong(t.nama, 18);
      } else {
        el('rect', { x: -KARTU_W / 2, y: -KARTU_H / 2, width: KARTU_W, height: KARTU_H, rx: 8, fill: '#0f1b2e', stroke: w, 'stroke-width': t.status === 'down' ? 3 : 1.6, class: 'kartu-node' }, g);
        el('rect', { x: -KARTU_W / 2, y: -KARTU_H / 2, width: 5, height: KARTU_H, rx: 2, fill: w }, g);
        el('text', { x: -KARTU_W / 2 + 12, y: -5, class: 'nama' }, g).innerHTML = `<tspan fill="${WARNA_JENIS[t.jenis]}">${esc(t.label_jenis)}</tspan> ${esc(potong(t.nama, 17))}`;
        let sub;
        if (isCiut) { const r = ringkasCiut(t.id); sub = `${r.on}/${r.tot} online · ${r.odp} ODP${r.down ? ' · ' + r.down + ' down' : ''}`; }
        else if (t.jenis === 'olt' && t.ip) sub = (t.ping_ok === false ? 'ping gagal' : t.ping_ms != null ? `ping ${(+t.ping_ms).toFixed(1)} ms` : 'ping –') + ` · ${t.pantau - t.offline}/${t.pantau}`;
        else sub = t.pantau ? `${t.pantau - t.offline}/${t.pantau} online${t.tak_tahu ? ' · ' + t.tak_tahu + ' ?' : ''}` : (t.tak_tahu ? `${t.tak_tahu} tidak diketahui` : 'tanpa pelanggan dipantau');
        el('text', { x: -KARTU_W / 2 + 12, y: 12, class: 'kecil' }, g).textContent = sub;
        // pelanggan ODP = titik kecil di kanan kartu
        if (t.jenis === 'odp' && !ciut.has(t.id)) (pelPer[t.id] || []).forEach((c, n) => {
          const cx = KARTU_W / 2 + 14 + (n % PER_BARIS) * JARAK_PEL, cy = -KARTU_H / 2 + 7 + Math.floor(n / PER_BARIS) * JARAK_PEL;
          const d = el('circle', { cx, cy, r: 4.6, fill: WARNA[c.status] || '#334155', stroke: c.status === 'abaikan' ? '#475569' : 'none', class: 'pel' + (kunci?.id === t.id && kunci.u === c.u ? ' dikunci' : '') }, g);
          d.addEventListener('mouseenter', e => { e.stopPropagation(); tampilkan({ pel: c }); });
          d.addEventListener('mousedown', e => e.stopPropagation());
          d.addEventListener('click', e => { e.stopPropagation(); if (edit) klikTitik(t.id); else aturKunci(t.id, c.u); });
        });
      }
      const isiPort = penuh(t);
      if (isiPort) {
        const [bx, by] = sederhana ? [0, 44] : [KARTU_W / 2 - 27, -KARTU_H / 2];
        el('rect', { x: bx - 23, y: by - 7, width: 46, height: 14, rx: 7, fill: isiPort === 'LEBIH' ? '#b91c1c' : '#b45309' }, g);
        el('text', { x: bx, y: by + 3.5, 'text-anchor': 'middle', style: 'font-size:9px;font-weight:700;fill:#fff' }, g).textContent = isiPort;
      }
      g.addEventListener('mouseenter', () => tampilkan({ titik: t }));
      g.addEventListener('mousedown', e => mulaiGeser(e, t.id, false));
      if (punyaAnak(t.id)) {
        const b = el('g', { class: 'tombol-ciut', transform: `translate(${sederhana ? 19 : KARTU_W / 2},0)` }, g);
        el('circle', { r: 8 }, b); el('path', { d: isCiut ? 'M-3.5,0H3.5M0,-3.5V3.5' : 'M-3.5,0H3.5' }, b);
        el('title', {}, b).textContent = isCiut ? 'Buka cabang' : 'Ciutkan cabang';
        b.addEventListener('mousedown', e => { e.stopPropagation(); if (e.button === 0) { e.preventDefault(); akhiriGerak(); toggleCiut(t.id); } });
      }
    });
    if (calon && calon.x != null) el('rect', { x: calon.x - (sederhana ? 16 : KARTU_W / 2), y: calon.y - (sederhana ? 16 : KARTU_H / 2), width: sederhana ? 32 : KARTU_W, height: sederhana ? 32 : KARTU_H, rx: sederhana ? 16 : 8, class: 'calon' }, svg);
    gambarEditor();
    if (!vbManual) pas(); else terapkanVb();
  };

  // ---------- editor lain & gerakan dari user lain ----------
  const WARNA_EDITOR = ['#f472b6', '#a78bfa', '#38bdf8', '#34d399', '#fb923c', '#facc15'];
  const warnaEditor = e => WARNA_EDITOR[e.id % WARNA_EDITOR.length];
  const gambarEditor = () => {
    svg.querySelector('.lapis-editor')?.remove();
    const lapis = el('g', { class: 'lapis-editor' }, svg), per = {};
    editor.forEach(e => { if (e.titik && byId[e.titik] && !tersembunyi(e.titik)) (per[e.titik] = per[e.titik] || []).push(e); });
    Object.entries(per).forEach(([id, orang]) => {
      const p = pos[id], w = warnaEditor(orang[0]), lw = sederhana ? 44 : KARTU_W + 10, lh = sederhana ? 44 : KARTU_H + 10, nama = potong(orang.map(o => o.nama).join(', '), 26);
      el('rect', { x: p.x - lw / 2, y: p.y - lh / 2, width: lw, height: lh, rx: sederhana ? 22 : 11, fill: 'none', stroke: w, 'stroke-width': 2.5 }, lapis);
      el('rect', { x: p.x - lw / 2, y: p.y + lh / 2 + 2, width: nama.length * 6.4 + 14, height: 16, rx: 5, fill: w }, lapis);
      el('text', { x: p.x - lw / 2 + 7, y: p.y + lh / 2 + 14 }, lapis).textContent = nama;
    });
    const b = document.getElementById('sedang-edit'); b.hidden = !editor.length;
    b.innerHTML = '<span>Sedang mengedit:</span>' + editor.map(e => `<span class="orang"><i style="background:${warnaEditor(e)}"></i>${esc(e.nama)}${e.titik && byId[e.titik] ? ` · ${esc(namaT(byId[e.titik]))}` : ''}</span>`).join('');
  };
  /** Titik yang berpindah (digeser / dipasang user lain) bergerak halus dari posisi lama ke posisi barunya. */
  const gerakkan = lama => {
    const ids = data.titik.map(t => t.id).filter(i => lama[i] && !tersembunyi(i) && Math.hypot(lama[i].x - pos[i].x, lama[i].y - pos[i].y) > 1);
    if (!ids.length || document.hidden || matchMedia('(prefers-reduced-motion: reduce)').matches) return gambar();
    const g = gerak = { tuju: Object.fromEntries(ids.map(i => [i, pos[i]])) }, t0 = performance.now();
    const langkah = kini => {
      if (gerak !== g) return;
      const f = Math.min(1, (kini - t0) / 400), h = 1 - (1 - f) ** 3;
      ids.forEach(i => { pos[i] = f < 1 ? { x: lama[i].x + (g.tuju[i].x - lama[i].x) * h, y: lama[i].y + (g.tuju[i].y - lama[i].y) * h } : g.tuju[i]; });
      if (f === 1) gerak = null;
      gambar(); if (f < 1) requestAnimationFrame(langkah);
    };
    langkah(t0); requestAnimationFrame(langkah);
    setTimeout(() => { if (gerak === g) akhiriGerak(); }, 700); // browser menahan animasi (jendela tertutup): langsung ke posisi akhir
  };
  const akhiriGerak = () => { if (gerak) { Object.assign(pos, gerak.tuju); gerak = null; gambar(); } };

  // ---------- panel / popup ----------
  const baris = (a, b) => `<div class="baris"><span>${a}</span><span>${b}</span></div>`;
  const bulat = w => `<span class="bulat" style="background:${w}"></span>`;
  const URUT_PEL = { offline: 0, tak_tahu: 1, online: 2, abaikan: 3 };
  const angka = (v, n) => v.toLocaleString('id-ID', { maximumFractionDigits: n });
  const satuan = (v, daftar, dasar) => { if (v == null) return '–'; for (const [b, s] of daftar) if (v >= b) return angka(v / b, v / b >= 100 ? 0 : 1) + ' ' + s; return Math.round(v) + ' ' + dasar; };
  const bps = v => satuan(v, [[1e9, 'Gbps'], [1e6, 'Mbps'], [1e3, 'kbps']], 'bps');
  const byte = v => satuan(v, [[1e12, 'TB'], [1e9, 'GB'], [1e6, 'MB'], [1e3, 'KB']], 'B');
  const WARNA_KUALITAS = { baik: '#86efac', buruk: '#fbbf24', tak_balas: '#94a3b8' };
  /** User PPPoE kecil di bawah nama; tanpa nama, username sudah jadi judulnya. */
  const userPel = c => c.nama ? `<small class="user-pel">${esc(c.u)}</small>` : '';
  /** Satu baris di daftar ODP: trafik bila online, lama putus bila offline. */
  const ringkasPel = c => c.status === 'offline' ? `offline ${sejak(c.sejak)}` : c.status === 'online' ? `↓ ${bps(c.unduh)} · ↑ ${bps(c.unggah)}${c.kualitas === 'buruk' ? ' · <b style="color:#fbbf24">ping buruk</b>' : ''}`
    : c.status === 'abaikan' ? 'tidak dipantau' : 'tidak diketahui';
  // trafik 1 jam & pemakaian hari ini: diambil hanya untuk pelanggan yang detailnya dikunci
  const ringkas = {};
  const muatRingkas = c => {
    const s = ringkas[c.pppoe_id]; if (s && (s.jalan || Date.now() - s.t < 55000)) return;
    const n = ringkas[c.pppoe_id] = { ...s, jalan: true };
    fetch(`${URL_PPPOE}${c.pppoe_id}/ringkas`, { headers: { Accept: 'application/json', 'X-Idle-Ignore': '1' } }).then(r => { if (!r.ok || r.redirected) throw 0; return r.json(); })
      .then(d => { n.d = d; n.galat = false; }).catch(() => { n.galat = true; })
      .finally(() => { n.jalan = false; n.t = Date.now(); if (kunci?.u === c.u && !edit) segarKunci(); });
  };
  const miniGrafik = c => {
    const s = ringkas[c.pppoe_id], d = s?.d?.titik; if (!d) return `<div class="mini-grafik"><div class="petunjuk" style="margin:0">${s?.galat ? 'Trafik 1 jam gagal dimuat.' : 'Memuat trafik 1 jam…'}</div></div>`;
    const ada = d.filter(p => p[1] != null || p[2] != null); if (ada.length < 2) return '<div class="mini-grafik"><div class="petunjuk" style="margin:0">Belum ada trafik dalam 1 jam terakhir.</div></div>';
    const t1 = d[0][0], t2 = d[d.length - 1][0], maks = Math.max(1, ...ada.flatMap(p => [p[1] || 0, p[2] || 0])), x = t => ((t - t1) / (t2 - t1) * 280).toFixed(1), y = v => (50 - v / maks * 44).toFixed(1);
    const garis = (i, w) => { let q = '', putus = true; d.forEach(p => { if (p[i] == null) { putus = true; return; } q += `${putus ? 'M' : 'L'}${x(p[0])},${y(p[i])} `; putus = false; }); return `<path d="${q}" fill="none" stroke="${w}" stroke-width="1.8" vector-effect="non-scaling-stroke"/>`; };
    const loss = d.filter(p => p[4] != null).map(p => p[4]);
    return `<div class="mini-grafik"><svg viewBox="0 0 280 54" preserveAspectRatio="none" role="img" aria-label="Trafik 1 jam terakhir, puncak ${bps(maks)}">${garis(1, '#22c55e')}${garis(2, '#3b82f6')}</svg>` +
      `<div class="ket"><span><span style="color:#22c55e">unduh</span> / <span style="color:#60a5fa">unggah</span> 1 jam</span><span>puncak ${bps(maks)}</span></div>${loss.length ? `<div class="ket"><span>Loss rata-rata 1 jam</span><span>${angka(loss.reduce((a, b) => a + b, 0) / loss.length, 1)}%</span></div>` : ''}</div>`;
  };
  const ukurPel = c => {
    const w = WARNA_KUALITAS[c.kualitas] || '';
    let h = c.status !== 'online' && c.unduh == null ? '' : `<div class="ukur"><div><small>Unduh</small><b>↓ ${bps(c.unduh)}</b></div><div><small>Unggah</small><b>↑ ${bps(c.unggah)}</b></div>` +
      `<div><small>Ping</small><b style="color:${w}">${c.kualitas === 'tak_balas' ? 'tidak membalas' : c.ping != null ? angka(c.ping, 1) + ' ms' : '–'}</b></div><div><small>Loss ping</small><b style="color:${w}">${c.kualitas !== 'tak_balas' && c.loss != null ? angka(c.loss, 1) + '%' : '–'}</b></div></div>`;
    if (kunci && c.pppoe_id) { muatRingkas(c); h += miniGrafik(c); }
    return h + baris('Paket', esc(c.paket || '–')) + (kunci && ringkas[c.pppoe_id]?.d ? baris('Pemakaian hari ini', byte(ringkas[c.pppoe_id].d.hari)) : '');
  };
  const isiTitik = t => {
    let h = `<h3><span class="bulat" style="background:${WARNA[t.status]}"></span>${esc(t.label_jenis)} ${esc(t.nama)}</h3><div class="sub">${esc(t.status_label)} · sejak ${sejak(t.sejak)}</div>`;
    if (t.gangguan) h += `<div class="gangguan"><b>Cek di sini.</b> ${esc(t.gangguan.keterangan)}</div>`;
    if (t.akar_id && byId[t.akar_id]) h += `<div class="gangguan" style="border-color:#7c2d12;background:#24140a;color:#fed7aa">Ikut padam karena <b>${esc(byId[t.akar_id].label_jenis + ' ' + byId[t.akar_id].nama)}</b> down.</div>`;
    h += baris('Pelanggan dipantau', t.pantau) + baris('Online', t.pantau - t.offline) + baris('Offline', t.offline);
    if (t.tak_tahu) h += baris('Tidak diketahui', t.tak_tahu);
    if (t.jenis === 'odp') { const n = (pelPer[t.id] || []).length; h += baris('Terpasang / kapasitas', n + (t.kapasitas ? ' / ' + t.kapasitas : '') + (penuh(t) ? ` <b style="color:#fbbf24">${penuh(t)}</b>` : '')); }
    if (t.ip) h += baris('IP OLT', esc(t.ip)) + baris('Ping', t.ping_ok === false ? '<span style="color:#ef4444">gagal</span>' : t.ping_ms != null ? (+t.ping_ms).toFixed(1) + ' ms' : '–');
    if (byId[t.induk_id]) h += baris('Kabel dari', esc(byId[t.induk_id].label_jenis + ' ' + byId[t.induk_id].nama));
    if (byId[t.lewat_id]) h += baris('Kabel lewat box', esc(rantaiLewat(t).map(namaT).join(' → ') || namaT(byId[t.lewat_id])));
    const numpang = data.titik.filter(x => x.lewat_id && rantaiLewat(x).includes(t));
    if (numpang.length) h += baris('Dilewati kabel ke', esc(numpang.map(namaT).join(', ')));
    const bawah = turunan(t.id).map(i => byId[i]), odpBawah = bawah.filter(x => x.jenis === 'odp');
    if (t.jenis !== 'odp' || odpBawah.length) h += baris(t.jenis === 'odp' ? 'ODP estafet di bawahnya' : 'Jumlah ODP', odpBawah.length) +
      baris(t.jenis === 'odp' ? 'Pelanggan termasuk estafet' : 'Jumlah pelanggan', [t, ...odpBawah].reduce((n, x) => n + (pelPer[x.id] || []).length, 0));
    if (t.lat != null) h += baris('Koordinat', `${(+t.lat).toFixed(6)}, ${(+t.lng).toFixed(6)}`);
    if (t.alamat) h += baris('Alamat', esc(t.alamat));
    if (t.keterangan_html) h += `<div class="judul-kecil">Keterangan</div><div class="petunjuk ket">${t.keterangan_html}</div>`; // sudah di-escape & disaring server
    if (t.jenis === 'odp') {
      const isi = [...(pelPer[t.id] || [])].sort((a, b) => (URUT_PEL[a.status] - URUT_PEL[b.status]) || (a.nama || a.u).localeCompare(b.nama || b.u, 'id', { numeric: true }));
      h += `<div class="judul-kecil">Pelanggan di ODP ini (${isi.length})</div>` + (isi.length ? '<div class="daftar-lihat">' + isi.map(c =>
        `<div class="brs">${bulat(WARNA[c.status] || '#475569')}<span>${esc(c.nama || c.u)}${userPel(c)}<small>${ringkasPel(c)}</small></span><button type="button" class="tombol kecil" data-lihat="${t.id}" data-u="${esc(c.u)}" aria-label="Lihat ${esc(c.nama || c.u)}">Lihat</button></div>`).join('') + '</div>'
        : '<div class="petunjuk" style="margin-top:4px">Belum ada pelanggan dipasang.</div>');
    }
    if (odpBawah.length) h += `<div class="judul-kecil">${t.jenis === 'odp' ? 'ODP estafet' : 'Daftar ODP'} (${odpBawah.length})</div><div class="daftar-lihat">` + odpBawah.map(o =>
      `<div class="brs">${bulat(WARNA[o.status] || '#64748b')}<span>${esc(o.nama)}<small>${(pelPer[o.id] || []).length} pelanggan${o.offline ? ` · ${o.offline} offline` : ''}</small></span><button type="button" class="tombol kecil" data-lihat="${o.id}" aria-label="Lihat ${esc(namaT(o))}">Lihat</button></div>`).join('') + '</div>';
    const off = (t.jenis === 'odp' ? turunan(t.id) : [t.id, ...turunan(t.id)]).flatMap(i => (pelPer[i] || []).filter(c => c.status === 'offline'));
    if (off.length) {
      h += `<div class="judul-kecil">Pelanggan offline${t.jenis === 'odp' ? ' di ODP estafet' : ''} (${off.length})</div><div class="daftar-kecil">` +
        off.slice(0, 15).map(c => `<div><span>${esc(c.nama || c.u)}${userPel(c)}</span><span class="redup">${sejak(c.sejak)}</span></div>`).join('') +
        (off.length > 15 ? `<div class="redup">… ${off.length - 15} lainnya</div>` : '') + '</div>';
    }
    if (t.maps && !sederhana) h += `<div class="petunjuk"><a href="${esc(t.maps)}" target="_blank" rel="noopener"><i class="bx bx-map"></i> Buka di Google Maps</a></div>`;
    return h;
  };
  const isiPel = c => {
    const odp = byId[c.titik_id];
    return `<h3><span class="bulat" style="background:${WARNA[c.status]};${c.status === 'abaikan' ? 'border:1px solid #475569' : ''}"></span>${esc(c.nama || c.u)}</h3>${userPel(c)}` +
      `<div class="sub">${esc(LABEL_PEL[c.status] || c.status)}${c.sejak ? ' · sejak ' + sejak(c.sejak) : ''}</div>` +
      ukurPel(c) + baris('Kode', esc(c.kode || '–')) + baris('ODP', esc(odp ? odp.nama : '–')) +
      baris('Router', esc(c.router || '–')) + baris('IP', esc(c.ip || '–')) + baris('Terakhir terlihat', sejak(c.terlihat)) +
      (c.isolir ? '<div class="petunjuk">Isolir / nonaktif / belum pernah online di Billing: tidak dihitung saat menentukan ODP down.</div>' : '') +
      (!kunci ? '<div class="petunjuk">Klik supaya detailnya tetap terbuka.</div>'
        : c.pppoe_id ? `<div style="margin-top:12px"><a class="tombol utama" href="${URL_PPPOE + c.pppoe_id}"><i class="bx bx-user"></i> Buka halaman pelanggan</a></div>`
        : '<div class="petunjuk">Halaman pelanggan belum ada: username ini belum pernah terlihat di router.</div>');
  };
  const isiKabel = ([a, b, inti]) => inti ? `<h3>Kabel multi core</h3><div class="sub">${esc(namaT(a))} → ${esc(namaT(b))} · ${inti.length} jalur</div>` +
    inti.map(t => baris(bulat(warnaKabel(t)) + ' ' + esc(namaT(t)) + (namaWarna(t) ? ` (${esc(namaWarna(t))})` : ''), `${t.pantau - t.offline}/${t.pantau} online${['down', 'terdampak'].includes(t.status) ? ` · <b style="color:${WARNA[t.status]}">${esc(t.status_label)}</b>` : ''}`)).join('') : `<h3>Kabel</h3><div class="sub">${esc(a.label_jenis + ' ' + a.nama)} → ${esc(b.label_jenis + ' ' + b.nama)}</div>` +
    (byId[b.lewat_id] ? baris('Lewat box', esc(rantaiLewat(b).map(namaT).join(' → ') || namaT(byId[b.lewat_id]))) : '') + (namaWarna(b) ? baris('Warna', esc(namaWarna(b))) : '') + baris('Status hilir', esc(b.status_label)) + baris('Pelanggan di hilir', `${b.pantau - b.offline}/${b.pantau} online`) +
    (b.status === 'down' ? `<div class="gangguan"><b>Cek kabel ini</b> atau splitter di ${esc(b.nama)}: semua pelanggan di hilirnya padam sementara ${esc(a.nama)} masih ada yang hidup.</div>` : '');
  const kosong = () => `<h3>Info</h3><div class="petunjuk">Arahkan kursor ke titik, kabel, atau pelanggan untuk melihat detail di sini. Klik titik supaya detailnya tetap terbuka.</div>`;
  /** Semua pelanggan offline di peta, dikelompokkan per ODP: ODP down dulu, lalu yang paling banyak offline. */
  const isiOffline = () => {
    const odp = data.titik.map(t => [t, (pelPer[t.id] || []).filter(c => c.status === 'offline')]).filter(([, off]) => off.length)
      .sort(([a, x], [b, y]) => (b.status === 'down') - (a.status === 'down') || y.length - x.length || a.nama.localeCompare(b.nama, 'id', { numeric: true }));
    const total = odp.reduce((n, [, off]) => n + off.length, 0);
    return `<h3>${total ? bulat(WARNA.offline) : ''}Pelanggan offline (${total})</h3>` + (total ? `<div class="sub">di ${odp.length} ODP</div>` : '<div class="petunjuk">Semua pelanggan yang dipantau sedang online.</div>') +
      odp.map(([t, off]) => `<div class="judul-kecil">${esc(namaT(t))} · ${off.length} dari ${t.pantau}${['down', 'terdampak'].includes(t.status) ? ` · <span style="color:${WARNA[t.status]}">${t.status === 'down' ? 'ODP down' : 'terdampak'}</span>` : ''}</div><div class="daftar-lihat">` +
        off.sort((a, b) => (a.nama || a.u).localeCompare(b.nama || b.u, 'id', { numeric: true })).map(c =>
          `<div class="brs">${bulat(WARNA.offline)}<span>${esc(c.nama || c.u)}${userPel(c)}<small>${ringkasPel(c)}</small></span><button type="button" class="tombol kecil" data-lihat="${t.id}" data-u="${esc(c.u)}" aria-label="Lihat ${esc(c.nama || c.u)}">Lihat</button></div>`).join('') + '</div>').join('');
  };
  let geserOffline = 0; // posisi gulir daftar offline, dipakai saat kembali dari detail pelanggan
  const bukaOffline = (gulir = 0) => {
    if (edit || !data) return;
    kunci = { offline: true }; segarKunci(); gambar();
    const wadah = sederhana ? popup : panel; wadah.scrollTop = gulir;
    if (!sederhana && panel.getBoundingClientRect().top > innerHeight - 150) panel.scrollIntoView({ block: 'start' }); // layar sempit: panel ada di bawah peta
  };
  /** Kunci (klik / hasil cari) atau lepas detail di mode lihat. */
  const aturKunci = (id, u = null, dariOffline = false) => { kunci = id ? { id, u, dariOffline } : null; panel.scrollTop = popup.scrollTop = 0; if (kunci) segarKunci(); else tampilkan(null); gambar(); };
  const segarKunci = () => {
    if (kunci.offline) return tampilkan({ offline: true }, true);
    const t = byId[kunci.id], c = kunci.u && (pelPer[kunci.id] || []).find(c => c.u === kunci.u);
    if (!t) { kunci = null; return tampilkan(null); } // titiknya sudah dihapus
    tampilkan(c ? { pel: c } : { titik: t }, true);
  };
  const tampilkan = (x, paksa = false) => {
    if (edit || (kunci && !paksa)) return; // mode edit / detail dikunci: tidak mengikuti kursor
    tunjuk = x;
    const html = (kunci ? `<div class="bilah-kunci">${kunci.dariOffline ? '<button type="button" class="tombol kecil kembali" data-offline><i class="bx bx-arrow-back"></i> Pelanggan offline</button>' : kunci.u && byId[kunci.id] ? `<button type="button" class="tombol kecil kembali" data-lihat="${kunci.id}"><i class="bx bx-arrow-back"></i> ${esc(namaT(byId[kunci.id]))}</button>` : ''}${!kunci.u && punyaAnak(kunci.id) ? `<button type="button" class="tombol kecil ciut-kunci">${ciut.has(kunci.id) ? 'Buka cabang' : 'Ciutkan cabang'}</button>` : ''}<button type="button" class="tombol kecil tutup-kunci" title="Tutup detail (Esc)" aria-label="Tutup detail">&times;</button></div>` : '') + (!x ? kosong() : x.offline ? isiOffline() : x.titik ? isiTitik(x.titik) : x.pel ? isiPel(x.pel) : isiKabel(x.kabel));
    const wadah = sederhana ? popup : panel, geserTurun = wadah.scrollTop, baru = kunci && !popup.classList.contains('terkunci');
    popup.classList.toggle('terkunci', !!kunci && sederhana);
    wadah.innerHTML = html;
    if (sederhana) { popup.style.display = x ? 'block' : 'none'; posisiPopup(baru); }
    if (kunci) {
      wadah.scrollTop = geserTurun;
      if (sederhana) popup.style.top = Math.max(8, Math.min(popup.offsetTop, innerHeight - popup.offsetHeight - 8)) + 'px'; // isinya bertambah: tetap di dalam layar
      wadah.querySelector('.tutup-kunci').addEventListener('click', () => aturKunci(null));
      wadah.querySelector('.ciut-kunci')?.addEventListener('click', () => toggleCiut(kunci.id));
    }
  };
  /** Tombol Lihat di daftar: buka detail titik / pelanggan itu, dan geser peta hanya bila tempatnya di luar layar. */
  const lihat = (id, u = null) => {
    if (!byId[id]) return;
    const dariOffline = !!kunci?.offline; if (dariOffline) geserOffline = (sederhana ? popup : panel).scrollTop;
    let ubah = u ? ciut.delete(id) : false; for (let t = byId[byId[id].induk_id]; t; t = byId[t.induk_id]) if (ciut.delete(t.id)) ubah = true;
    if (ubah) { simpanCiut(); tataLetak(); }
    const p = pos[id], tx = KARTU_W / 2 + (sederhana ? 0 : 60);
    if (p.x - tx < vb.x || p.x + tx > vb.x + vb.w || p.y - 40 < vb.y || p.y + 40 > vb.y + vb.h) { vbManual = true; vb = { ...vb, x: p.x - vb.w / 2, y: p.y - vb.h / 2 }; }
    aturKunci(id, u, dariOffline); sorot(id, u);
  };
  [panel, popup].forEach(w => w.addEventListener('click', e => { const b = !edit && e.target.closest('[data-lihat]'); if (b) lihat(+b.dataset.lihat, b.dataset.u || null); else if (!edit && e.target.closest('[data-offline]')) bukaOffline(geserOffline); }));
  document.getElementById('statbar').addEventListener('click', e => { if (e.target.closest('[data-offline]')) bukaOffline(); });
  let mx = 0, my = 0;
  const posisiPopup = (paksa = false) => {
    if (popup.style.display !== 'block' || (kunci && !paksa)) return; // dikunci: popup diam di tempatnya
    const w = popup.offsetWidth, h = popup.offsetHeight;
    popup.style.left = Math.min(mx + 16, innerWidth - w - 8) + 'px';
    popup.style.top = Math.min(my + 16, innerHeight - h - 8) + 'px';
  };
  document.addEventListener('mousemove', e => { mx = e.clientX; my = e.clientY; posisiPopup(); });
  svg.addEventListener('mouseleave', () => { if (sederhana && !kunci) popup.style.display = 'none'; });

  // ---------- zoom & geser ----------
  const ukuran = () => ({ w: svg.clientWidth || 1000, h: svg.clientHeight || 600 });
  const terapkanVb = () => svg.setAttribute('viewBox', `${vb.x} ${vb.y} ${vb.w} ${vb.h}`);
  const pas = () => {
    const ids = data.titik.filter(t => !tersembunyi(t.id)).map(t => t.id);
    if (!ids.length) { vb = { x: 0, y: 0, ...ukuran() }; return terapkanVb(); }
    let x1 = Infinity, y1 = Infinity, x2 = -Infinity, y2 = -Infinity;
    ids.forEach(i => { const p = pos[i]; x1 = Math.min(x1, p.x - 110); y1 = Math.min(y1, p.y - 60); x2 = Math.max(x2, p.x + 260); y2 = Math.max(y2, p.y + 60); });
    const u = ukuran(), s = Math.max((x2 - x1) / u.w, (y2 - y1) / u.h, 0.6);
    vb = { x: (x1 + x2) / 2 - u.w * s / 2, y: (y1 + y2) / 2 - u.h * s / 2, w: u.w * s, h: u.h * s };
    terapkanVb();
  };
  const titikSvg = e => { const pt = svg.createSVGPoint(); pt.x = e.clientX; pt.y = e.clientY; return pt.matrixTransform(svg.getScreenCTM().inverse()); };
  svg.addEventListener('wheel', e => {
    e.preventDefault(); vbManual = true;
    const p = titikSvg(e), f = e.deltaY > 0 ? 1.15 : 1 / 1.15;
    if ((vb.w * f) < 200 || (vb.w * f) > 30000) return;
    vb = { x: p.x - (p.x - vb.x) * f, y: p.y - (p.y - vb.y) * f, w: vb.w * f, h: vb.h * f }; terapkanVb();
  }, { passive: false });

  let geser = null;
  const mulaiGeser = (e, id, grup) => {
    e.stopPropagation(); if (e.button !== 0) return;
    e.preventDefault(); document.activeElement?.blur?.(); akhiriGerak();
    const p = titikSvg(e); habisGeser = false;
    if (edit && pasang && !grup) { mulaiLine(id, p); return; }
    const ids = grup || ciut.has(id) ? [id, ...turunan(id)] : [id]; // titik yang diciutkan membawa isinya
    geser = { jenis: 'titik', id, grup, ids, awal: p, cx: e.clientX, cy: e.clientY, vb: { ...vb }, asal: Object.fromEntries(ids.map(i => [i, { ...pos[i] }])), pindah: false };
  };
  svg.addEventListener('mousedown', e => { if (e.button !== 0) return; habisGeser = false; geser = { jenis: 'peta', cx: e.clientX, cy: e.clientY, vb: { ...vb } }; svg.classList.add('geser-peta'); });
  let rafAntre = false;
  window.addEventListener('mousemove', e => {
    if (!geser) return;
    if (geser.jenis === 'line') { seretLine(e); return; }
    if (geser.jenis === 'peta') {
      habisGeser = habisGeser || Math.hypot(e.clientX - geser.cx, e.clientY - geser.cy) > 4;
      const s = vb.w / svg.clientWidth; vbManual = true;
      vb = { ...geser.vb, x: geser.vb.x - (e.clientX - geser.cx) * s, y: geser.vb.y - (e.clientY - geser.cy) * s }; terapkanVb(); return;
    }
    const p = titikSvg(e), dx = p.x - geser.awal.x, dy = p.y - geser.awal.y;
    if (!geser.pindah && Math.hypot(e.clientX - geser.cx, e.clientY - geser.cy) < 4) return;
    if (!edit) { geser = { jenis: 'peta', cx: geser.cx, cy: geser.cy, vb: geser.vb }; habisGeser = true; svg.classList.add('geser-peta'); return; } // titik terkunci: yang bergeser petanya
    geser.pindah = true; vbManual = true;
    geser.ids.forEach(i => { pos[i] = { x: geser.asal[i].x + dx, y: geser.asal[i].y + dy }; berubah.add(i); });
    if (!rafAntre) { rafAntre = true; requestAnimationFrame(() => { rafAntre = false; gambar(); }); }
  });
  window.addEventListener('mouseup', e => {
    if (!geser) return;
    const g = geser; geser = null; svg.classList.remove('geser-peta');
    if (g.jenis === 'line') selesaiLine(e, g);
    else if (g.jenis === 'titik' && !g.pindah) { // klik
      const ganda = !tambah && klikAkhir?.id === g.id && performance.now() - klikAkhir.t < 400; // dihitung sendiri: gambar ulang membuat dblclick browser tidak andal
      klikAkhir = ganda ? null : { id: g.id, t: performance.now() };
      if (ganda) { if (punyaAnak(g.id)) toggleCiut(g.id); }
      else if (edit) klikTitik(g.id);
      else aturKunci(g.id);
    } else if (g.jenis === 'titik') {
      const baru = Object.fromEntries(g.ids.map(i => [i, { ...pos[i] }]));
      simpanPosisi(baru, g.asal).then(ok => { if (ok) catat(`geser ${g.ids.length > 1 ? 'blok ' : ''}${namaT(byId[g.id])}`, () => simpanPosisi(g.asal, baru, true)); });
    } else if (g.jenis === 'peta' && !edit && kunci && !habisGeser) aturKunci(null); // klik area kosong
    else if (g.jenis === 'peta' && tambah && !habisGeser && svg.contains(e.target)) taruhTitik(titikSvg(e));
    if (tertunda && data) { tertunda = false; tataLetak(); gambar(); }
  });
  const toggleCiut = id => { ciut.has(id) ? ciut.delete(id) : ciut.add(id); simpanCiut(); tataLetak(); gambar();
    if (kunci) segarKunci();
    const b = edit && pilihan === id && panel.querySelector('[data-aksi=ciut]'); if (b) b.textContent = ciut.has(id) ? 'Buka cabang' : 'Ciutkan cabang';
  };

  const klikTitik = id => tambah ? taruhCabang(id) : pilihTitik(id);

  // ---------- simpan ke server ----------
  let waktuKabar = null;
  const kabar = (teks, jenis = 'ok') => {
    const k = document.getElementById('kabar'); if (!k) return;
    k.textContent = teks; k.className = 'pesan ' + jenis; k.hidden = false;
    clearTimeout(waktuKabar); waktuKabar = setTimeout(() => { k.hidden = true; }, jenis === 'ok' ? 3500 : 8000);
  };
  const kirim = async (url, method, isi) => {
    let r, j = null;
    try { r = await fetch(url, { method, headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF, Accept: 'application/json' }, body: JSON.stringify(isi) }); }
    catch { throw new Error('Tidak tersambung ke server. Perubahan belum tersimpan.'); }
    try { j = await r.json(); } catch { /* bukan JSON */ }
    ditolak = [404, 409, 422].includes(r.status); // ditolak karena isinya, bukan karena koneksi
    if ([404, 409].includes(r.status)) setTimeout(() => muat(), 0); // sudah diubah / dihapus user lain: tampilkan yang terbaru
    if (r.status === 404) throw new Error('Titik ini sudah dihapus user lain.');
    if (!r.ok || r.redirected || !j) throw new Error([401, 419].includes(r.status) || r.redirected ? 'Sesi habis atau akses berubah. Muat ulang halaman, lalu coba lagi.'
      : (j?.errors ? Object.values(j.errors)[0][0] : j?.message) || 'Gagal menyimpan. Coba lagi.');
    versi++; // jawaban data yang diminta sebelum simpan ini sudah basi
    return j;
  };
  // x null = titik itu kembali memakai tata letak otomatis
  const pakaiPosisi = p => {
    let otomatis = false;
    for (const i in p) {
      if (p[i].x != null) { pos[i] = { ...p[i] }; berubah.add(+i); continue; }
      otomatis = true; delete pos[i]; berubah.delete(+i); if (byId[i]) byId[i].x = byId[i].y = null;
    }
    if (otomatis) tataLetak();
    gambar();
  };
  const bulatkan = p => Object.fromEntries(Object.entries(p).map(([i, q]) => [i, q.x == null ? { x: null, y: null } : { x: Math.round(q.x * 10) / 10, y: Math.round(q.y * 10) / 10 }]));
  // simpan posisi baru; bila gagal, titik kembali ke posisi lama. cek = tolak bila sudah digeser user lain (dipakai Urungkan)
  const simpanPosisi = async (baru, lama, cek = false) => {
    const n = ++nomorSimpan, milikku = i => menunggu[i] === n;
    for (const i in baru) menunggu[i] = n;
    pakaiPosisi(baru);
    let galat = null;
    try { await kirim(URL_POSISI, 'POST', { posisi: bulatkan(baru), ...(cek ? { dari: bulatkan(lama) } : {}) }); } catch (err) { galat = err; }
    // selesai: titik mengikuti data server lagi, jadi geseran user lain sesudah ini langsung terlihat
    for (const i in baru) if (milikku(i)) { const p = galat ? lama[i] : baru[i]; delete menunggu[i]; berubah.delete(+i); if (byId[i]) { byId[i].x = p.x; byId[i].y = p.y; } }
    if (galat) { if (!geser) { tataLetak(); gambar(); } kabar(galat.message, 'gagal'); return false; }
    return true;
  };

@if ($bolehKelola)
  // ---------- urungkan ----------
  const tombolUrung = document.getElementById('tombol-urung');
  const segarUrung = () => { const u = tumpuk[tumpuk.length - 1]; tombolUrung.disabled = !u || sibuk; tombolUrung.title = u ? `Urungkan: ${u.label} (Ctrl+Z)` : 'Belum ada yang bisa diurungkan'; };
  const catat = (label, balik) => { tumpuk.push({ label, balik }); if (tumpuk.length > 30) tumpuk.shift(); segarUrung(); };
  const urungkan = async () => {
    const u = tumpuk[tumpuk.length - 1]; if (!u || sibuk || geser) return;
    sibuk = true; segarUrung();
    ditolak = false; const ok = await u.balik();
    sibuk = false; if (ok) kabar(`Diurungkan: ${u.label}.`);
    if (ok || ditolak) tumpuk.splice(tumpuk.indexOf(u), 1); // ditolak = sudah diubah user lain, langkah ini tidak berlaku lagi
    segarUrung();
  };
  tombolUrung.addEventListener('click', urungkan);

  // ---------- rapikan otomatis ----------
  const rapikan = async (baru, label) => {
    if (sibuk) return;
    const lama = Object.fromEntries(Object.keys(baru).map(i => [i, { x: byId[i].x, y: byId[i].y }]));
    sibuk = true; segarUrung();
    const ok = await simpanPosisi(baru, lama); sibuk = false; segarUrung();
    if (ok) { kabar(`Selesai: ${label}.`); catat(label, () => simpanPosisi(lama, baru, true)); }
    return ok;
  };
  const KOSONG = { x: null, y: null };
  const rapikanSemua = async () => {
    const manual = data ? data.titik.filter(t => t.x != null) : [];
    if (!manual.length) return kabar('Semua titik sudah memakai susunan otomatis.');
    if (!confirm(`${manual.length} titik yang posisinya diatur manual akan disusun ulang.\nBisa dikembalikan dengan Urungkan.${editor.length ? `\n\nPERHATIAN: ${editor.map(e => e.nama).join(', ')} juga sedang mengedit peta ini.` : ''}\n\nLanjutkan?`)) return;
    vbManual = false;
    await rapikan(Object.fromEntries(manual.map(t => [t.id, KOSONG])), 'rapikan semua');
  };
  const rapikanBlok = id => {
    const t = byId[id], bawah = turunan(id);
    if (t.x == null) { // induk masih otomatis: cabangnya ikut otomatis lagi
      const manual = bawah.filter(i => byId[i].x != null);
      return manual.length ? rapikan(Object.fromEntries(manual.map(i => [i, KOSONG])), `rapikan blok ${namaT(t)}`) : kabar('Blok ini sudah memakai susunan otomatis.');
    }
    const [auto] = susunOtomatis([t], true), dx = pos[id].x - auto[id].x, dy = pos[id].y - auto[id].y; // titik induknya tetap di tempat
    return rapikan(Object.fromEntries(bawah.map(i => [i, { x: auto[i].x + dx, y: auto[i].y + dy }])), `rapikan blok ${namaT(t)}`);
  };
  document.getElementById('tombol-rapi').addEventListener('click', rapikanSemua);

  // ---------- line (induk → cabang) ----------
  const bolehInduk = (i, t) => INDUK_BOLEH[t.jenis].includes(i.jenis);
  /** Arah line antara dua titik yang diseret: {induk, cabang} atau {alasan}. Jenis menentukan arah; sesama ODC/ODP: dari = induk. */
  const arahLine = (a, b) => {
    if (!bolehInduk(a, b)) { if (!bolehInduk(b, a)) return { alasan: `${namaT(a)} dan ${namaT(b)} tidak bisa dihubungkan langsung.` }; [a, b] = [b, a]; }
    if (b.induk_id === a.id) return { alasan: `${namaT(b)} sudah terhubung ke ${namaT(a)}.` };
    if (turunan(b.id).includes(a.id)) return { alasan: `${namaT(a)} ada di bawah ${namaT(b)}, jadi tidak bisa menjadi induknya.` };
    return { induk: a, cabang: b };
  };
  const simpanInduk = async (id, induk, dari, lewat = null) => {
    try {
      const j = await kirim(`${URL_TITIK}/${id}/induk`, 'PUT', { induk_id: induk, dari, lewat_id: lewat }); kabar(j.pesan);
      if (pilihan === id) { revForm = j.rev; const s = kotor && panel.querySelector('[name=induk_id]'); if (s) { s.value = induk ?? ''; panel.querySelector('[name=lewat_id]').value = lewat ?? ''; } } // isian lain yang belum disimpan tetap ada
    } catch (err) { kabar(err.message, 'gagal'); return false; }
    await muat();
    if (pilihan === id && !kotor) formTitik(id);
    return true;
  };
  const gantiInduk = async (t, induk, label, lewat = null) => {
    const lama = t.induk_asli, lamaLewat = t.lewat_id ?? null; sibuk = true; segarUrung();
    const ok = await simpanInduk(t.id, induk, lama, lewat); sibuk = false; segarUrung();
    if (ok) catat(label, () => simpanInduk(t.id, lama, induk, lamaLewat));
    return ok;
  };
  const mulaiLine = (id, p) => {
    const a = byId[id];
    geser = { jenis: 'line', id, pindah: false, tujuan: null, garis: el('path', { class: 'line-baru', d: '' }, svg), awal: p };
    svg.querySelectorAll('.simpul').forEach(g => { const t = byId[g.dataset.titik]; if (t.id !== id && arahLine(a, t).alasan) g.classList.add('tak-bisa'); });
  };
  const titikDiBawah = e => { const g = document.elementFromPoint(e.clientX, e.clientY)?.closest?.('.simpul'); return g ? byId[g.dataset.titik] : null; };
  const seretLine = e => {
    const p = titikSvg(e), a = pos[geser.id];
    if (!geser.pindah && Math.hypot(p.x - geser.awal.x, p.y - geser.awal.y) < 5) return;
    geser.pindah = true;
    geser.garis.setAttribute('d', `M${a.x},${a.y} L${p.x},${p.y}`);
    const t = titikDiBawah(e), sah = t && t.id !== geser.id && !arahLine(byId[geser.id], t).alasan;
    svg.querySelectorAll('.simpul.tujuan').forEach(g => g.classList.remove('tujuan'));
    if (sah) svg.querySelector(`.simpul[data-titik="${t.id}"]`).classList.add('tujuan');
  };
  const selesaiLine = (e, g) => {
    gambar(); // buang garis sementara & peredupan
    if (!g.pindah) return pilihTitik(g.id);
    const t = titikDiBawah(e); if (!t || t.id === g.id) return;
    if (sibuk) return;
    const h = arahLine(byId[g.id], t);
    if (h.alasan) return kabar(h.alasan, 'warn');
    const lama = byId[h.cabang.induk_id], pel = h.cabang.pantau;
    if (h.cabang.induk_asli && !confirm(`${namaT(h.cabang)} sekarang terhubung ke ${lama ? namaT(lama) : 'induk yang nonaktif'}.\nPindahkan ke ${namaT(h.induk)}?${pel ? `\n\n${pel} pelanggan dipantau di bawahnya ikut pindah jalur.` : ''}`)) return;
    gantiInduk(h.cabang, h.induk.id, `line ${namaT(h.induk)} → ${namaT(h.cabang)}`);
  };

  // ---------- panel mode edit ----------
  const bolehTinggalkan = () => !kotor || confirm('Perubahan di form belum disimpan. Buang perubahan itu?');
  const panelAwal = () => {
    pilihan = null; calon = null; kotor = false;
    panel.innerHTML = tambah ? '<h3>Tambah titik</h3><div class="petunjuk"><b>Klik titik yang ada</b> untuk membuat cabang di bawahnya, mis. klik ODC untuk ODP baru.<br><br><b>Klik tempat kosong</b> untuk menaruh titik di situ. Di dalam kotak ODC, induknya langsung ODC itu.</div>'
      : '<h3>Mode edit</h3><div class="petunjuk">Klik titik untuk mengubah datanya, atau klik line untuk melepasnya. Geser titik atau judul kotak untuk mengatur tata letak.</div>';
  };
  const keFormBilaSempit = () => { if (innerWidth <= 1100) panel.scrollIntoView({ block: 'nearest', behavior: 'smooth' }); };
  const pilihTitik = id => { if (pilihan === id || !bolehTinggalkan()) return; formTitik(id); gambar(); keFormBilaSempit(); };
  // merah tidak ada di pilihan: dipakai untuk line yang down
  const PALET = [['#3b82f6', 'Biru'], ['#22d3ee', 'Toska'], ['#22c55e', 'Hijau'], ['#a3e635', 'Hijau muda'], ['#facc15', 'Kuning'], ['#b45309', 'Cokelat'], ['#f472b6', 'Pink'], ['#a855f7', 'Ungu'], ['#f8fafc', 'Putih'], ['#94a3b8', 'Abu-abu']];
  const simpanWarna = async (id, warna, dari) => {
    try { const j = await kirim(`${URL_TITIK}/${id}/warna`, 'PUT', { warna, dari }); kabar(j.pesan); } catch (err) { kabar(err.message, 'gagal'); return false; }
    await muat();
    if (panel.querySelector(`.pilih-warna[data-id="${id}"]`)) setTimeout(() => pilihKabel(id), 0); // panel line yang masih terbuka: tandai warna barunya
    return true;
  };
  const gantiWarna = async (id, warna) => {
    const t = byId[id], lama = t?.warna ?? null; if (!t || sibuk || warna === lama) return;
    sibuk = true; segarUrung();
    const ok = await simpanWarna(id, warna, lama); sibuk = false; segarUrung();
    if (ok) catat(`warna line ${namaT(t)}`, () => simpanWarna(id, lama, warna));
  };
  const kirimPatokan = async (id, method, isi) => {
    if (sibuk) return; sibuk = true; let ok = false;
    try { const j = await kirim(`${URL_TITIK}/warna-patokan`, method, isi); kabar(j.pesan); ok = true; } catch (err) { kabar(err.message, 'gagal'); }
    if (ok) await muat();
    sibuk = false;
    if (ok && byId[id] && panel.querySelector(`.pilih-warna[data-id="${id}"]`)) pilihKabel(id);
  };
  const pilihKabel = id => {
    if (sibuk || !bolehTinggalkan()) return;
    const t = byId[id], i = byId[t.induk_id]; if (!i) return;
    pilihan = null; calon = null; kotor = false; gambar();
    const patokan = data.patokan_warna || [];
    // induknya sesama box (estafet) dan box itu punya hulu: bisa jadi sebenarnya hanya numpang lewat
    const inti = ruasKabel.filter(k => k.inti.includes(t)).sort((p, q) => q.inti.length - p.inti.length)[0]?.inti || [t];
    const kakek = t.jenis === 'odp' && i.jenis === 'odp' && byId[i.induk_id] && INDUK_BOLEH[t.jenis].includes(byId[i.induk_id].jenis) ? byId[i.induk_id] : null;
    panel.innerHTML = `<h3>Line</h3><div class="sub">${esc(namaT(i))} → ${esc(namaT(t))}</div>` + baris('Pelanggan di hilir', `${t.pantau - t.offline}/${t.pantau} online`) +
      (inti.length > 1 ? `<div class="judul-kecil">Kabel multi core, ${inti.length} jalur</div><div class="daftar-inti">${inti.map(x => `<button type="button" data-inti="${x.id}" aria-pressed="${x === t}"><i style="background:${x.warna || warnaBawaan(x)}"></i>${esc(namaT(x))}<span>${x.pantau - x.offline}/${x.pantau} online</span></button>`).join('')}</div>` : '') +
      `<div class="judul-kecil">Warna ${inti.length > 1 ? `jalur ${esc(t.nama)}` : 'line'}</div><div class="pilih-warna" data-id="${id}">${PALET.map(([w, n]) => `<button type="button" data-warna="${w}" style="background:${w}" title="${n}" aria-label="${n}" aria-pressed="${t.warna === w}"></button>`).join('')}</div>` +
      `<div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap"><label style="display:flex;gap:6px;align-items:center;margin:0">Warna lain <input type="color" value="${t.warna || warnaBawaan(t)}" style="width:44px;height:28px;padding:2px"></label>` +
      `<button type="button" class="tombol kecil" data-warna="" ${t.warna ? '' : 'disabled'}>Pakai warna bawaan</button></div>` +
      `<div class="judul-kecil">Warna patokan</div>` + (patokan.length ? `<div class="daftar-patokan">${patokan.map(p => `<span class="${t.warna === p.warna ? 'dipakai' : ''}"><button type="button" data-warna="${esc(p.warna)}" title="Pakai warna ini" aria-pressed="${t.warna === p.warna}"><i style="background:${esc(p.warna)}"></i><b>${esc(p.nama)}</b></button><button type="button" class="buang" data-buang="${esc(p.warna)}" title="Hapus dari patokan" aria-label="Hapus ${esc(p.nama)} dari patokan">&times;</button></span>`).join('')}</div>` : '<div class="petunjuk" style="margin-top:0">Belum ada. Simpan warna yang sering dipakai supaya bisa dipilih lagi di line lain oleh semua user.</div>') +
      `<form class="simpan-patokan"><input type="text" maxlength="40" required placeholder="Nama, mis. Core 1" aria-label="Nama warna patokan" value="${esc(namaWarna(t))}"><button type="submit" class="tombol kecil">${namaWarna(t) ? 'Ganti nama' : 'Simpan warna ini'}</button></form>` +
      (['down', 'terdampak'].includes(t.status) ? '<div class="petunjuk">Line ini sedang gangguan, jadi tampil merah / oranye. Warna pilihanmu terlihat lagi setelah pulih.</div>' : '') +
      (kakek ? `<div class="judul-kecil">Jalur kabel</div><div class="petunjuk" style="margin-top:0">Kalau kabel ${esc(t.nama)} sebenarnya dari ${esc(namaT(kakek))} dan hanya numpang lewat box ${esc(i.nama)}:</div><button type="button" class="tombol kecil" data-jalur="lewat" style="margin-top:6px">Jadikan numpang lewat</button>` : '') +
      (byId[t.lewat_id] ? `<div class="judul-kecil">Jalur kabel</div><div class="petunjuk" style="margin-top:0">Numpang lewat box ${esc(rantaiLewat(t).map(namaT).join(' → ') || namaT(byId[t.lewat_id]))}, bukan cabangnya.</div><button type="button" class="tombol kecil" data-jalur="langsung" style="margin-top:6px">Jadikan langsung</button>` : '') +
      '<div class="petunjuk">Untuk memindah, nyalakan Pasang line lalu seret dari induk yang baru.</div><div style="margin-top:12px"><button type="button" class="tombol bahaya"><i class="bx bx-unlink"></i> Lepas line</button></div>';
    panel.querySelector('[data-jalur=lewat]')?.addEventListener('click', async () => { if (await gantiInduk(t, kakek.id, `${namaT(t)} numpang lewat ${namaT(i)}`, byId[t.lewat_id] ? t.lewat_id : i.id)) pilihKabel(id); });
    panel.querySelector('[data-jalur=langsung]')?.addEventListener('click', async () => { if (await gantiInduk(t, t.induk_id, `${namaT(t)} langsung`)) pilihKabel(id); });
    panel.querySelectorAll('[data-inti]').forEach(b => b.addEventListener('click', () => pilihKabel(+b.dataset.inti)));
    panel.querySelectorAll('[data-warna]').forEach(b => b.addEventListener('click', () => gantiWarna(id, b.dataset.warna || null)));
    panel.querySelectorAll('[data-buang]').forEach(b => b.addEventListener('click', () => { const p = patokan.find(p => p.warna === b.dataset.buang); if (confirm(`Hapus "${p.nama}" dari warna patokan? Line yang memakainya tidak berubah.`)) kirimPatokan(id, 'DELETE', { warna: p.warna }); }));
    panel.querySelector('.simpan-patokan').addEventListener('submit', e => { e.preventDefault(); kirimPatokan(id, 'POST', { warna: panel.querySelector('input[type=color]').value, nama: e.target.querySelector('input').value }); });
    panel.querySelector('input[type=color]').addEventListener('change', e => gantiWarna(id, e.target.value));
    panel.querySelector('.bahaya').addEventListener('click', async ev => { ev.currentTarget.disabled = true; await gantiInduk(t, null, `lepas line ${namaT(i)} → ${namaT(t)}`); panelAwal(); });
    keFormBilaSempit();
  };
  const ISIAN = ['nama', 'induk_id', 'lewat_id', 'ip', 'kapasitas', 'lat', 'lng', 'alamat', 'keterangan'];
  const dataTitik = t => ({ jenis: t.jenis, nama: t.nama, induk_id: t.induk_asli, lewat_id: t.lewat_id, ip: t.ip, kapasitas: t.kapasitas, lat: t.lat, lng: t.lng, alamat: t.alamat, keterangan: t.keterangan, aktif: 1 });
  /** @return rev baru dari server, atau false bila gagal */
  const simpanTitik = async (id, isi, rev) => {
    let j;
    try { j = await kirim(`${URL_TITIK}/${id}`, 'PUT', { ...isi, rev }); kabar(j.pesan); } catch (err) { kabar(err.message, 'gagal'); return false; }
    if (pilihan === id) { kotor = false; revForm = j.rev; }
    await muat();
    if (pilihan === id) formTitik(id);
    return j.rev;
  };
  /** Dipanggil setiap data baru datang: form yang sedang terbuka mungkin sudah diubah / dihapus user lain. */
  const cekForm = () => {
    if (!edit || !pilihan) return;
    const t = byId[pilihan];
    if (!t) { kabar('Titik yang kamu buka sudah dihapus atau dinonaktifkan user lain.', 'warn'); panelAwal(); return; }
    if (t.rev === revForm) { panel.querySelector('.konflik')?.remove(); segarPel?.(false); return; }
    if (!kotor) { formTitik(t.id); return; }
    if (panel.querySelector('.konflik')) return;
    const k = document.createElement('div'); k.className = 'konflik';
    k.innerHTML = '<b>Titik ini baru saja diubah user lain.</b> Isianmu belum disimpan.<div class="aksi"><button type="button" class="tombol kecil">Pakai data terbaru</button><button type="button" class="tombol kecil">Tetap pakai isianku</button></div>';
    const [terbaru, isianku] = k.querySelectorAll('button');
    terbaru.addEventListener('click', () => { formTitik(t.id); });
    isianku.addEventListener('click', () => { revForm = byId[t.id]?.rev ?? revForm; k.remove(); });
    panel.querySelector('form')?.prepend(k); panel.scrollTop = 0;
  };
  /** Form dari template + pilihan induk sesuai jenis. tanpa = id yang tidak boleh jadi induk (titik itu sendiri & turunannya). */
  const formKosong = () => { const f = document.getElementById('tpl-form-titik').content.firstElementChild.cloneNode(true); return [f, n => f.querySelector(`[data-isi="${n}"]`), n => f.querySelector(`[data-aksi="${n}"]`)]; };
  const aturJenis = (f, jenis, induk, tanpa = new Set(), lewat = null) => {
    f.querySelector('[data-khusus=induk]').hidden = jenis === 'olt'; f.querySelector('[data-khusus=olt]').hidden = jenis !== 'olt'; f.querySelector('[data-khusus=odp]').hidden = jenis !== 'odp';
    const pil = f.elements.induk_id; pil.replaceChildren(new Option('— tanpa induk —', ''));
    if (induk && !byId[induk]) pil.add(new Option('(induk nonaktif, tidak tampil di peta)', induk));
    data.titik.filter(i => bolehInduk(i, { jenis }) && !tanpa.has(i.id)).sort((a, b) => (URUT_JENIS[a.jenis] - URUT_JENIS[b.jenis]) || a.nama.localeCompare(b.nama, 'id', { numeric: true })).forEach(i => pil.add(new Option(namaT(i), i.id)));
    pil.value = induk ?? ''; if (pil.selectedIndex < 0) pil.value = '';
    f.querySelector('[data-khusus=lewat]').hidden = !LEWAT.includes(jenis);
    const lw = f.elements.lewat_id, isiLw = lw.value; lw.replaceChildren(new Option('— langsung —', ''));
    if (lewat && !byId[lewat]) lw.add(new Option('(box nonaktif, tidak tampil di peta)', lewat));
    data.titik.filter(i => LEWAT.includes(i.jenis) && !tanpa.has(i.id)).sort((a, b) => (URUT_JENIS[a.jenis] - URUT_JENIS[b.jenis]) || a.nama.localeCompare(b.nama, 'id', { numeric: true })).forEach(i => lw.add(new Option(namaT(i), i.id)));
    lw.value = (LEWAT.includes(jenis) && (lewat ?? isiLw)) || ''; if (lw.selectedIndex < 0) lw.value = '';
  };
  const sembunyi = (e, ya) => { e.style.display = ya ? 'none' : ''; };
  const bacaForm = f => Object.fromEntries(ISIAN.map(n => { const v = f.elements[n].value.trim(); return [n, v === '' ? null : ['lat', 'lng'].includes(n) ? v.replace(',', '.') : v]; }));
  const pasangForm = (f, simpan) => {
    f.addEventListener('input', () => { kotor = true; });
    f.addEventListener('submit', async e => {
      e.preventDefault(); if (sibuk) return;
      const b = f.querySelector('.utama'); b.disabled = sibuk = true;
      try { await simpan(bacaForm(f)); } finally { sibuk = false; b.disabled = false; segarUrung(); }
    });
    f.querySelector('[data-aksi=tutup]').addEventListener('click', () => { if (bolehTinggalkan()) { panelAwal(); gambar(); } });
    panel.replaceChildren(f); panel.scrollTop = 0; nmsFormatKeterangan(f.querySelector('.ket-titik'));
    f.querySelector('.alat-format').addEventListener('click', () => { kotor = true; });
  };
  const formTitik = id => {
    const t = byId[id]; if (!t) return panelAwal();
    if (pilihan !== id) setTimeout(live, 0); // beri tahu user lain titik mana yang dibuka
    pilihan = id; calon = null; kotor = false; revForm = t.rev;
    const [f, isi, aksi] = formKosong(), lama = dataTitik(t);
    isi('judul').textContent = namaT(t); isi('status').textContent = t.status_label;
    isi('kelola').href = `${URL_TITIK}?ubah=${id}`;
    f.querySelector('[data-khusus=jenis]').hidden = true; f.elements.jenis.value = t.jenis;
    aturJenis(f, t.jenis, t.induk_asli, new Set([id, ...turunan(id)]), t.lewat_id);
    ISIAN.filter(n => !['induk_id', 'lewat_id'].includes(n)).forEach(n => { f.elements[n].value = lama[n] ?? ''; });
    const c = aksi('ciut'); c.textContent = ciut.has(id) ? 'Buka cabang' : 'Ciutkan cabang';
    sembunyi(c, !punyaAnak(id)); c.addEventListener('click', () => toggleCiut(id));
    sembunyi(aksi('rapi'), !punyaAnak(id)); aksi('rapi').addEventListener('click', () => rapikanBlok(id));
    aksi('cabang').addEventListener('click', () => taruhCabang(id));
    if (t.jenis === 'odp') blokPelanggan(f, isi, id);
    pasangForm(f, async isian => { const rev = await simpanTitik(id, { ...lama, ...isian }, revForm); if (rev) catat(`ubah ${lama.jenis.toUpperCase()} ${lama.nama}`, () => simpanTitik(id, lama, rev)); });
  };

  // ---------- pelanggan ODP (pasang / lepas langsung dari panel) ----------
  let lipatBuka = false; // daftar terpasang dibuka / dilipat; diingat antar ODP
  let segarPel = null; // menggambar ulang blok pelanggan di panel yang sedang terbuka
  const bulatPel = w => `<span class="bulat" style="background:${w}"></span>`;
  /** Pasang username ke ODP tujuan (null = lepas). Dipakai juga untuk mengurungkan. */
  const setPelanggan = async (u, tujuan, dari) => {
    try {
      const j = await kirim(`${URL_TITIK}/pelanggan${tujuan ? '' : '/lepas'}`, 'POST', tujuan ? { username: [u], titik_id: tujuan, dari } : { username: [u], dari });
      kabar(j.pesan, j.lebih ? 'warn' : 'ok');
    } catch (err) { kabar(err.message, 'gagal'); segarPel?.(); return false; }
    await muat(); segarPel?.();
    return true;
  };
  const gantiPelanggan = async (u, nama, tujuan, lama) => {
    if (sibuk) return false;
    sibuk = true; segarUrung();
    const ok = await setPelanggan(u, tujuan, lama); sibuk = false;
    if (ok) catat(tujuan ? `pasang ${nama} ke ${byId[tujuan]?.nama ?? 'ODP'}` : `lepas ${nama}`, () => setPelanggan(u, lama, tujuan)); else segarUrung();
    return ok;
  };
  const blokPelanggan = (f, isi, id) => {
    const blok = f.querySelector('[data-khusus=pelanggan]'), cari = blok.querySelector('input'); blok.hidden = false;
    let hasil = null, minta = 0, jeda = null;
    blok.addEventListener('input', e => e.stopPropagation()); // bukan isian form titik
    cari.addEventListener('keydown', e => { if (e.key === 'Enter') e.preventDefault(); });
    const gambarBlok = () => {
      const t = byId[id]; if (!t) return;
      const isiOdp = pelPer[id] || [], punya = new Set(isiOdp.map(c => c.u));
      const label = 'Pelanggan terpasang: ' + isiOdp.length + (t.kapasitas ? ` / ${t.kapasitas} port` : '');
      isi('jumlah-pel').textContent = label;
      isi('lipat').hidden = !isiOdp.length; isi('ringkas-pel').textContent = `Lihat ${isiOdp.length} pelanggan terpasang`;
      const brs = (c, warna, ket, tombol) => `<div class="brs">${bulatPel(warna)}<span>${esc(c.nama || c.u)}<small>${esc([c.kode, c.nama ? c.u : ''].filter(Boolean).join(' · '))}${ket}</small></span>${tombol}</div>`;
      const lepas = c => `<button type="button" class="tombol kecil" data-lepas="${esc(c.u)}" aria-label="Lepas ${esc(c.nama || c.u)}">Lepas</button>`;
      isi('terpasang').innerHTML = isiOdp.map(c => brs(c, WARNA[c.status] || '#475569', '', lepas(c))).join('');
      // hasil hanya ada selama kolom cari diisi, supaya form di bawahnya tetap dekat
      if (!hasil) { isi('hasil-pel').innerHTML = ''; return; }
      if (hasil.galat) { isi('hasil-pel').innerHTML = `<div class="ket-cari" style="color:#fca5a5">${esc(hasil.galat)}</div>`; return; }
      isi('hasil-pel').innerHTML = '<div class="daftar-pel-odp">' + hasil.pelanggan.map(c => brs(c, c.online == null ? '#475569' : c.online ? WARNA.online : WARNA.offline,
        punya.has(c.u) ? ' · <b style="color:#86efac">sudah di ODP ini</b>' : c.odp ? ` · <b style="color:#fde68a">di ${esc(c.odp)}</b>` : '',
        punya.has(c.u) ? lepas(c) : `<button type="button" class="tombol kecil utama" data-pasang="${esc(c.u)}" aria-label="Pasang ${esc(c.nama || c.u)}">${c.titik_id ? 'Pindah' : 'Pasang'}</button>`)).join('') + '</div>' +
        `<div class="ket-cari">${!hasil.pelanggan.length ? 'Tidak ada pelanggan yang cocok.' : hasil.jumlah > hasil.pelanggan.length ? `Tampil ${hasil.pelanggan.length} dari ${hasil.jumlah}. Ketik lebih lengkap untuk mempersempit.` : ''}${hasil.billing_gagal ? ' Billing tidak terbaca: hanya pelanggan yang pernah terlihat di router.' : ''}</div>`;
    };
    const ambil = async () => {
      const n = ++minta; let h;
      if (!cari.value.trim()) { hasil = null; gambarBlok(); return; }
      try { const r = await fetch(`${URL_TITIK}/pelanggan?cari=${encodeURIComponent(cari.value.trim())}`, { headers: { Accept: 'application/json' } }); if (!r.ok || r.redirected) throw 0; h = await r.json(); }
      catch { h = { galat: 'Daftar pelanggan gagal dimuat. Coba ketik lagi.' }; }
      if (n === minta) { hasil = h; gambarBlok(); } // jawaban pencarian lama diabaikan
    };
    isi('lipat').open = lipatBuka; isi('lipat').addEventListener('toggle', () => { lipatBuka = isi('lipat').open; });
    cari.addEventListener('input', () => { clearTimeout(jeda); if (cari.value.trim()) jeda = setTimeout(ambil, 300); else ambil(); });
    blok.addEventListener('click', async e => {
      const b = e.target.closest('button'); if (!b || sibuk) return;
      const u = b.dataset.pasang ?? b.dataset.lepas, c = (b.dataset.pasang ? hasil.pelanggan : pelPer[id] || []).find(x => x.u === u); if (!c) return;
      const nama = c.nama || u;
      if (b.dataset.pasang && c.titik_id && !confirm(`${nama} sekarang di ${c.odp}.\nPindahkan ke ${byId[id].nama}?`)) return;
      b.disabled = true;
      if (!await gantiPelanggan(u, nama, b.dataset.pasang ? id : null, b.dataset.pasang ? c.titik_id : id)) b.disabled = false;
    });
    // setelah pasang / lepas / urungkan: daftar terpasang langsung, hasil cari (ODP asal) diambil ulang
    segarPel = (cariUlang = true) => { if (!blok.isConnected) return; gambarBlok(); if (hasil && cariUlang) ambil(); };
    gambarBlok();
  };

  // ---------- tambah titik ----------
  const JENIS_CABANG = { olt: 'pon', pon: 'odc', odc: 'odp', odp: 'odp' };
  let jenisAkhir = 'odp', namaAkhir = {};
  /** Usul nama: lanjutkan nomor dari saudara terakhir / titik yang baru ditambah (ODP-KRJ-01 → ODP-KRJ-02). Kosong bila tidak ada pola. */
  const usulNama = (jenis, induk) => {
    const saudara = (anak[induk] || []).filter(t => induk && t.jenis === jenis).map(t => t.nama), acuan = saudara[saudara.length - 1] || namaAkhir[jenis];
    const m = acuan?.match(/^(.*?)(\d+)$/); if (!m) return '';
    const pakai = new Set(data.titik.filter(t => t.jenis === jenis).map(t => t.nama.toLowerCase()));
    for (let n = +m[2] + 1; n < +m[2] + 1000; n++) { const u = m[1] + String(n).padStart(m[2].length, '0'); if (!pakai.has(u.toLowerCase())) return u; }
    return '';
  };
  const taruhCabang = id => {
    if (sibuk || !bolehTinggalkan()) return;
    if (ciut.has(id)) toggleCiut(id);
    const p = byId[id], a = anak[id] || [];
    // induk belum pernah digeser: biarkan tata letak otomatis; kalau sudah, taruh di kanan induk / di bawah cabang terakhir
    const akhir = a.reduce((m, t) => !m || pos[t.id].y > pos[m.id].y ? t : m, null);
    const tempat = p.x == null ? {} : akhir ? { x: pos[akhir.id].x, y: pos[akhir.id].y + tinggiBaris(akhir) } : { x: pos[id].x + KOLOM, y: pos[id].y };
    formBaru(JENIS_CABANG[p.jenis], id, tempat);
  };
  const taruhTitik = p => {
    if (sibuk || !bolehTinggalkan()) return;
    // di dalam kotak blok: induk = kotak terdalam yang memuat titik klik
    const k = kotakTampil.filter(k => p.x >= k.x1 && p.x <= k.x2 && p.y >= k.y1 && p.y <= k.y2).sort((a, b) => b.dalam - a.dalam)[0];
    formBaru(k ? JENIS_CABANG[k.t.jenis] : data.titik.length ? jenisAkhir : 'olt', k ? k.t.id : null, { x: p.x, y: p.y });
  };
  const formBaru = (jenis, induk, tempat) => {
    pilihan = null; kotor = false; calon = { ...tempat };
    const [f, isi, aksi] = formKosong(), pil = f.elements.jenis, nama = f.elements.nama;
    isi('judul').textContent = 'Titik baru'; isi('status').textContent = 'Lokasi, alamat, dan keterangan bisa diisi nanti.';
    f.querySelector('[data-khusus=kelola]').hidden = true; sembunyi(aksi('ciut'), true); sembunyi(aksi('rapi'), true); sembunyi(aksi('cabang'), true); aksi('tutup').textContent = 'Batal';
    pil.value = jenis; aturJenis(f, jenis, induk);
    let usul = nama.value = usulNama(jenis, induk);
    // jenis / induk diganti: sesuaikan pilihan induk dan usul nama, selama nama belum diketik sendiri
    const sesuaikan = () => { if (nama.value === usul) usul = nama.value = usulNama(pil.value, +f.elements.induk_id.value || null); };
    pil.addEventListener('change', () => { aturJenis(f, pil.value, byId[+f.elements.induk_id.value]?.id ?? induk); sesuaikan(); });
    f.elements.induk_id.addEventListener('change', sesuaikan);
    pasangForm(f, async isian => {
      const jenis = pil.value, bulat = v => Math.round(v * 10) / 10, xy = calon?.x != null ? { x: bulat(calon.x), y: bulat(calon.y) } : {};
      let j;
      try { j = await kirim(URL_TITIK, 'POST', { ...isian, induk_id: jenis === 'olt' ? null : isian.induk_id, jenis, aktif: 1, ...xy }); } catch (err) { return kabar(err.message, 'gagal'); }
      jenisAkhir = jenis; namaAkhir[jenis] = isian.nama; kabar(j.pesan);
      kotor = false; calon = null;
      await muat();
      const rev = byId[j.id]?.rev; catat(`tambah ${jenis.toUpperCase()} ${isian.nama}`, () => hapusBaru(j.id, rev));
      if (tambah) { panelAwal(); gambar(); } else { formTitik(j.id); gambar(); } // Tambah titik tetap menyala: langsung klik tempat berikutnya
    });
    gambar(); keFormBilaSempit(); nama.focus({ preventScroll: true }); nama.select();
  };
  const hapusBaru = async (id, rev) => {
    try { await kirim(`${URL_TITIK}/${id}`, 'DELETE', { rev }); } catch (err) { kabar(err.message, 'gagal'); return false; }
    delete pos[id]; berubah.delete(id);
    if (pilihan === id) panelAwal();
    await muat();
    return true;
  };

  // ---------- nyala / mati ----------
  const terapkanEdit = () => {
    const te = document.getElementById('tombol-edit'), tl = document.getElementById('tombol-line'), tt = document.getElementById('tombol-tambah');
    tt.classList.toggle('nyala', tambah); tt.setAttribute('aria-pressed', tambah);
    te.classList.toggle('nyala', edit); te.setAttribute('aria-pressed', edit); te.querySelector('span').textContent = edit ? 'Selesai edit' : 'Mode edit';
    tl.classList.toggle('nyala', pasang); tl.setAttribute('aria-pressed', pasang);
    document.getElementById('bilah-edit').hidden = !edit;
    document.getElementById('bantuan-edit').textContent = tambah ? 'Klik titik = cabang baru di bawahnya · klik tempat kosong = titik baru di situ. Esc = selesai.'
      : pasang ? 'Seret dari induk ke cabang, mis. ODC → ODP. Titik yang tidak bisa dihubungkan diredupkan. Esc = selesai.'
      : 'Klik titik = ubah data · geser titik atau judul kotak = pindah · klik line = warna / jalur / lepas · − / + atau klik ganda = ciutkan / buka · Ctrl+Z = urungkan';
    svg.classList.toggle('edit', edit); svg.classList.toggle('pasang', pasang); svg.classList.toggle('tambah', tambah);
    terapkanMode(); if (data) gambar();
  };
  // Pasang line dan Tambah titik bergantian; form yang belum disimpan ditanyakan dulu
  const aturAlat = (alat, nyala) => {
    if ((nyala || tambah) && !bolehTinggalkan()) return;
    if (nyala || tambah) { pasang = tambah = false; if (alat === 'tambah') tambah = nyala; panelAwal(); }
    if (alat === 'pasang') pasang = nyala;
    terapkanEdit();
  };
  document.getElementById('tombol-edit').addEventListener('click', () => {
    if (edit && !bolehTinggalkan()) return;
    edit = !edit; pasang = tambah = false; pilihan = null; calon = null; kotor = false; tunjuk = null; kunci = klikAkhir = null; popup.classList.remove('terkunci');
    if (edit) panelAwal(); else tampilkan(null);
    if (data) ringkasan(); // angka Offline hanya bisa diklik di mode lihat
    terapkanEdit(); live();
  });
  document.getElementById('tombol-line').addEventListener('click', () => aturAlat('pasang', !pasang));
  document.getElementById('tombol-tambah').addEventListener('click', () => aturAlat('tambah', !tambah));
  document.addEventListener('keydown', e => {
    if (!edit) return;
    if (e.key === 'Escape') {
      if (geser?.jenis === 'line') { geser = null; gambar(); } else if (tambah) aturAlat('tambah', false); else if (pasang) aturAlat('pasang', false);
    } else if ((e.ctrlKey || e.metaKey) && !e.shiftKey && e.key.toLowerCase() === 'z' && !e.target.closest?.('input, textarea, select')) { e.preventDefault(); urungkan(); }
  });
  window.addEventListener('beforeunload', e => { if (kotor) e.preventDefault(); });
  segarUrung();
@endif

  document.addEventListener('keydown', e => { if (e.key === 'Escape' && !edit && kunci && !e.target.closest?.('input')) aturKunci(null); });

  // ---------- tombol ----------
  const terapkanMode = () => {
    document.getElementById('wadah-peta').classList.toggle('sederhana', sederhana && !edit); // mode edit selalu butuh panel
    document.querySelector('#tombol-mode span').textContent = sederhana ? 'Tampilan: Sederhana' : 'Tampilan: Detail';
    popup.style.display = 'none';
  };
  document.getElementById('tombol-mode').addEventListener('click', () => {
    sederhana = !sederhana; localStorage.setItem('nms-peta-pel-mode', sederhana ? 'sederhana' : 'detail');
    kunci = null; popup.classList.remove('terkunci'); terapkanMode(); vbManual = false; if (data) { tataLetak(); gambar(); tampilkan(null); }
  });
  document.getElementById('tombol-pas').addEventListener('click', () => { vbManual = false; pas(); });
  document.getElementById('ciut-semua').addEventListener('click', () => { ciut = new Set(data.titik.filter(t => t.jenis === 'odc' && punyaAnak(t.id)).map(t => t.id)); simpanCiut(); vbManual = false; tataLetak(); gambar(); });
  document.getElementById('buka-semua').addEventListener('click', () => { ciut = new Set(); simpanCiut(); vbManual = false; tataLetak(); gambar(); });

  // ---------- ringkasan & banner ----------
  const kartu = (lbl, nilai, warna) => `<div class="kartu"><div class="lbl">${lbl}</div><div class="nilai" style="${warna ? 'color:' + warna : ''}">${nilai}</div></div>`;
  const ringkasan = () => {
    const r = data.ringkas;
    document.getElementById('statbar').innerHTML = kartu('Pelanggan dipantau', r.pelanggan) + kartu('Online', r.online, '#22c55e') +
      kartu('Offline', r.offline && !edit ? `<button type="button" data-offline title="Lihat pelanggan yang offline" aria-label="${r.offline} offline, lihat daftarnya">${r.offline}<i class="bx bx-list-ul"></i></button>` : r.offline, r.offline ? '#ef4444' : '') + kartu('ODP down', r.odp_down, r.odp_down ? '#ef4444' : '') +
      kartu('Jalur down (ODC/PON/OLT)', r.jalur_down, r.jalur_down ? '#ef4444' : '') + kartu('Tidak dipantau / ?', `${r.abaikan} <small>/ ${r.tak_tahu}</small>`);
    const down = data.titik.filter(t => t.status === 'down');
    document.getElementById('banner').innerHTML = down.map(t =>
      `<div class="pesan gagal"><b>${esc(t.label_jenis)} ${esc(t.nama)}</b> down — ${esc(t.gangguan ? t.gangguan.keterangan : t.status_label)} · <a data-fokus="${t.id}">tunjukkan di peta</a>${t.maps ? ` · <a href="${esc(t.maps)}" target="_blank" rel="noopener">lokasi</a>` : ''}</div>`).join('');
    document.querySelectorAll('[data-fokus]').forEach(a => a.addEventListener('click', () => fokus(+a.dataset.fokus)));
    document.getElementById('info').textContent = `${data.titik.length} titik · ${data.pelanggan.length} pelanggan terpasang` +
      (data.waktu ? ` · putaran ${new Date(data.waktu).toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' })}` : '') + ' · diperbarui tiap menit';
  };
  const fokus = id => {
    let ubah = false; for (let t = byId[byId[id]?.induk_id]; t; t = byId[t.induk_id]) if (ciut.delete(t.id)) ubah = true;
    if (ubah) { simpanCiut(); tataLetak(); gambar(); }
    const p = pos[id], u = ukuran(); vbManual = true; vb = { x: p.x - u.w * .6, y: p.y - u.h * .6, w: u.w * 1.2, h: u.h * 1.2 }; terapkanVb();
    const k = svg.getBoundingClientRect(); mx = k.x + k.width / 2; my = k.y + k.height / 2; // popup tampilan Sederhana di dekat titiknya
    if (!edit) aturKunci(id);
  };

  // ---------- cari di peta (pelanggan, titik, alamat) ----------
  let waktuSorot = null;
  const sorot = (id, u) => {
    svg.querySelectorAll('.sorot').forEach(e => e.remove());
    const urut = u && !sederhana ? (pelPer[id] || []).findIndex(c => c.u === u) : -1, p = pos[id];
    if (urut >= 0) el('circle', { cx: p.x + KARTU_W / 2 + 14 + (urut % PER_BARIS) * JARAK_PEL, cy: p.y - KARTU_H / 2 + 7 + Math.floor(urut / PER_BARIS) * JARAK_PEL, r: 9, class: 'sorot' }, svg);
    else if (sederhana) el('circle', { cx: p.x, cy: p.y, r: 24, class: 'sorot' }, svg);
    else el('rect', { x: p.x - KARTU_W / 2 - 7, y: p.y - KARTU_H / 2 - 7, width: KARTU_W + 14, height: KARTU_H + 14, rx: 12, class: 'sorot' }, svg);
    clearTimeout(waktuSorot); waktuSorot = setTimeout(() => svg.querySelectorAll('.sorot').forEach(e => e.remove()), 8000);
  };
  const kolomCari = document.getElementById('cari-peta'), hasilCari = document.getElementById('hasil-peta');
  let temuan = [], aktifCari = 0;
  const tutupCari = () => { hasilCari.hidden = true; kolomCari.setAttribute('aria-expanded', 'false'); kolomCari.removeAttribute('aria-activedescendant'); };
  const tandaiCari = () => { [...hasilCari.children].forEach((li, i) => { if (li.id) li.setAttribute('aria-selected', i === aktifCari); }); if (temuan.length) { kolomCari.setAttribute('aria-activedescendant', 'hp-' + aktifCari); hasilCari.children[aktifCari]?.scrollIntoView({ block: 'nearest' }); } };
  const cariPeta = () => {
    const q = kolomCari.value.trim().toLowerCase(); if (!q || !data) return tutupCari();
    const cocok = (...t) => t.some(x => String(x ?? '').toLowerCase().includes(q));
    const titik = data.titik.filter(t => cocok(namaT(t), t.alamat)).map(t => ({ id: t.id, judul: namaT(t), sub: t.alamat || t.status_label, warna: WARNA[t.status] }));
    const pel = data.pelanggan.filter(c => byId[c.titik_id] && cocok(c.nama, c.kode, c.u)).map(c => ({ id: c.titik_id, u: c.u, judul: c.nama || c.u, sub: [c.kode, 'di ' + byId[c.titik_id].nama].filter(Boolean).join(' · '), warna: WARNA[c.status] }));
    const semua = [...titik, ...pel].sort((a, b) => (b.judul.toLowerCase().startsWith(q) - a.judul.toLowerCase().startsWith(q)) || a.judul.localeCompare(b.judul, 'id', { numeric: true }));
    temuan = semua.slice(0, 20); aktifCari = 0;
    hasilCari.innerHTML = temuan.map((h, i) => `<li role="option" id="hp-${i}" data-i="${i}"><span class="bulat" style="background:${h.warna || '#475569'}"></span><span>${esc(h.judul)}<small>${esc(h.sub)}</small></span></li>`).join('') +
      (!semua.length ? '<li class="redup">Tidak ada di peta. Pelanggan yang belum dipasang ke ODP tidak muncul di sini.</li>' : semua.length > 20 ? `<li class="redup">${semua.length - 20} lainnya, ketik lebih lengkap.</li>` : '');
    hasilCari.hidden = false; kolomCari.setAttribute('aria-expanded', 'true'); tandaiCari();
  };
  const tujuCari = h => {
    if (!h || !byId[h.id]) return;
    tutupCari();
    if (ciut.has(h.id) && h.u) toggleCiut(h.id); // titik pelanggan tersembunyi saat ODP diciutkan
    fokus(h.id);
@if ($bolehKelola)
    if (edit && !tambah && pilihan !== h.id) pilihTitik(h.id);
@endif
    const c = h.u && (pelPer[h.id] || []).find(c => c.u === h.u); if (c && !edit) aturKunci(h.id, h.u);
    sorot(h.id, h.u);
  };
  kolomCari.addEventListener('input', cariPeta);
  kolomCari.addEventListener('focus', cariPeta);
  kolomCari.addEventListener('blur', tutupCari);
  kolomCari.addEventListener('keydown', e => {
    if (e.key === 'Escape') { e.stopPropagation(); if (!hasilCari.hidden) { e.preventDefault(); tutupCari(); } return; }
    if (hasilCari.hidden || !temuan.length) return;
    if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); aktifCari = (aktifCari + (e.key === 'ArrowDown' ? 1 : -1) + temuan.length) % temuan.length; tandaiCari(); }
    else if (e.key === 'Enter') { e.preventDefault(); tujuCari(temuan[aktifCari]); }
  });
  hasilCari.addEventListener('mousedown', e => { e.preventDefault(); const li = e.target.closest('[data-i]'); if (li) tujuCari(temuan[+li.dataset.i]); });

  const muat = (v = versi) => fetch(URL_DATA, { headers: { Accept: 'application/json', 'X-Idle-Ignore': '1' } }).then(r => r.json()).then(d => {
    if (v !== versi) return muat(); // ada simpan di tengah jalan: ambil ulang
    const lama = data ? { ...pos } : {}; if (gerak) Object.assign(lama, gerak.tuju);
    data = d; susun();
    for (const i in pos) if (!byId[i]) { delete pos[i]; berubah.delete(+i); }
@if ($bolehKelola)
    cekForm();
@endif
    if (!data.titik.length) {
      document.getElementById('info').textContent = 'Belum ada titik.';
      pos = {}; svg.innerHTML = ''; pas(); // viewBox tetap ada supaya titik pertama bisa ditaruh
      if (!edit) panel.innerHTML = `<h3>Belum ada titik</h3><div class="petunjuk">Tambahkan OLT, PON, ODC, dan ODP lewat Mode edit → Tambah titik, lalu klik ODP untuk memasang pelanggan.</div>`;
      return;
    }
    if (!geser) { tataLetak(); gerakkan(lama); } else tertunda = true;
    ringkasan();
    if (kunci && !edit) segarKunci(); else if (tunjuk && tunjuk.titik && byId[tunjuk.titik.id]) tampilkan({ titik: byId[tunjuk.titik.id] }); else if (!tunjuk) tampilkan(null);
  }).catch(() => { document.getElementById('info').textContent = 'Gagal memuat data peta.'; });

  // ---------- kabar berkala: ada perubahan? siapa yang sedang mengedit? ----------
  // Buka/tutup blok, zoom, dan tampilan Detail/Sederhana tidak dikirim: milik tiap user (localStorage).
  let waktuLive = null, liveJalan = false, liveLagi = false;
  const live = async () => {
    clearTimeout(waktuLive);
    if (liveJalan) { liveLagi = true; return; }
    let jeda = edit ? 2500 : 5000;
    if (!document.hidden) {
      liveJalan = true;
      try {
        const r = await fetch(URL_LIVE, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF, Accept: 'application/json', 'X-Idle-Ignore': '1' },
          body: JSON.stringify({ tab: TAB, edit, titik: geser && geser.jenis === 'titik' ? geser.id : pilihan }) });
        if (window.SesiIdle?.handle(r)) return; // sesi habis: ke halaman login
        if (!r.ok || r.redirected) throw new Error('live');
        const j = await r.json(), beda = JSON.stringify(j.editor) !== JSON.stringify(editor);
        editor = j.editor; if (beda && data && !geser) gambarEditor();
        if (data && j.versi !== data.versi && !sibuk) await muat();
      } catch { jeda = 15000; } finally { liveJalan = false; }
    }
    if (liveLagi) { liveLagi = false; jeda = 0; }
    waktuLive = setTimeout(live, jeda);
  };
  document.addEventListener('visibilitychange', () => { if (!document.hidden) live(); });

  terapkanMode(); muat().then(live); setInterval(() => { if (!document.hidden) muat(); }, 60000);
  window.addEventListener('resize', () => { if (data && !vbManual) pas(); });
})();
</script>
@endpush
