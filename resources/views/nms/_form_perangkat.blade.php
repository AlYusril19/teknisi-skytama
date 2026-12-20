@php($k = $p?->id ?? 'baru')
<div class="form-grid">
  <div><label>Nama</label><input name="nama" value="{{ old('nama', $p?->nama) }}" maxlength="80" required></div>
  <div data-untuk="server router_core router_distribusi"><label>Grup / room peta (opsional)</label><input name="grup" list="dl-grup" value="{{ old('grup', $p?->grup) }}" maxlength="60" placeholder="mis. Area Utara"></div>
  <div><label>Jenis</label>
    <select name="jenis">@foreach (\App\Nms\Models\Perangkat::JENIS as $kode => $label)<option value="{{ $kode }}" @selected(old('jenis', $p?->jenis ?? 'router_core') === $kode)>{{ $label }}</option>@endforeach</select>
  </div>
  <div data-untuk="router_core router_distribusi isp acuan"><label>IP <span data-untuk="isp">(gateway ISP)</span></label><input name="ip" value="{{ old('ip', $p?->ip) }}" maxlength="45" placeholder="10.0.0.1"></div>
  <div data-untuk="isp"><label>Router induk</label>
    <select name="induk_id"><option value="">Pilih…</option>@foreach ($router as $r)@continue($p && $r->id === $p->id)<option value="{{ $r->id }}" @selected((int) old('induk_id', $p?->induk_id) === $r->id)>{{ $r->nama }}</option>@endforeach</select>
  </div>
  <div data-untuk="isp"><label>Kabel masuk lewat (opsional)</label>
    <select name="lewat_id" title="Perangkat tempat kabel/modem ISP terpasang bila berbeda dari router induk, mis. CRS yang meneruskan VLAN ISP ke router core. Hanya untuk gambar jalur di peta & status terdampak; trafik dan uji internet tetap dari router induk.">
      <option value="">Langsung ke router induk</option>@foreach ($router as $r)@continue($p && $r->id === $p->id)<option value="{{ $r->id }}" @selected((int) old('lewat_id', $p?->lewat_id) === $r->id)>{{ $r->nama }}</option>@endforeach</select>
  </div>
  <div data-untuk="isp"><label>Interface WAN di router induk</label><input name="if_wan" list="dl-wan-{{ $k }}" value="{{ old('if_wan', $p?->if_wan) }}" maxlength="64" placeholder="mis. ether1-ISP-A"><datalist id="dl-wan-{{ $k }}"></datalist></div>
  <div data-untuk="isp"><label>Peran</label>
    <select name="peran_isp"><option value="utama" @selected(($p?->peran_isp ?? 'utama') === 'utama')>Utama</option><option value="backup" @selected($p?->peran_isp === 'backup')>Backup</option></select>
  </div>
  <div data-untuk="isp"><label>Uji internet lewat (API MikroTik)</label>
    <select name="uji_lewat"><option value="">Tidak diuji</option>@foreach (['routing_table' => 'Routing table', 'interface' => 'Interface', 'src_address' => 'Src address'] as $kode => $label)<option value="{{ $kode }}" @selected(old('uji_lewat', $p?->uji_lewat) === $kode)>{{ $label }}</option>@endforeach</select>
  </div>
  <div data-untuk="isp"><label>Nilai jalur uji</label><input name="uji_nilai" value="{{ old('uji_nilai', $p?->uji_nilai) }}" maxlength="64" placeholder="mis. to-ISP-A / ether1 / 100.64.1.2"></div>
  <div data-untuk="isp"><label>Urutan (1 = utama)</label><input type="number" name="urutan" min="1" max="20" value="{{ old('urutan', $p?->urutan ?? 1) }}"></div>
  <div data-untuk="router_core router_distribusi"><label><input type="hidden" name="snmp_aktif" value="0"><input type="checkbox" name="snmp_aktif" value="1" @checked(old('snmp_aktif', $p?->snmp_aktif ?? true))> Baca SNMP (trafik, CPU, memori)</label></div>
  <div data-untuk="router_core router_distribusi"><label>Versi SNMP</label>
    <select name="snmp_versi"><option value="">Bawaan server (v{{ config('nms.snmp.versi') }})</option><option value="2c" @selected($p?->snmp_versi === '2c')>v2c</option><option value="3" @selected($p?->snmp_versi === '3')>v3 (kredensial dari .env)</option></select>
  </div>
  <div data-untuk="router_core router_distribusi"><label>Community read-only (opsional)</label><input type="password" name="snmp_community" autocomplete="new-password" maxlength="120" placeholder="{{ $p?->getRawOriginal('snmp_community') ? 'tersimpan, isi untuk mengganti' : 'kosong = bawaan server' }}"></div>
  @if ($p?->getRawOriginal('snmp_community'))
    <div data-untuk="router_core router_distribusi"><label><input type="checkbox" name="hapus_community" value="1"> Hapus community sendiri</label></div>
  @endif
  <div><label><input type="hidden" name="aktif" value="0"><input type="checkbox" name="aktif" value="1" @checked($p?->aktif ?? true)> Dipantau</label></div>
  <div style="grid-column:span 2"><label>Catatan</label><input name="catatan" value="{{ old('catatan', $p?->catatan) }}" maxlength="255" style="width:100%"></div>
</div>
