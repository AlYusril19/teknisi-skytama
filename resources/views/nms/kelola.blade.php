@extends('nms.layout')
@section('judul', 'Kelola perangkat')
@section('isi')
<div class="atas">
  <div><h1>Kelola perangkat</h1><div class="sub">Router core &amp; distribusi diisi manual. Akses SNMP hanya baca (read-only).</div></div>
  <form method="POST" action="{{ route('nms.periksa') }}">@csrf<button class="tombol"><i class="bx bx-refresh"></i> Periksa sekarang</button></form>
</div>

@unless ($snmpDefault)
  <div class="pesan info">Community SNMP bawaan belum diisi di server (<span class="mono">NMS_SNMP_COMMUNITY</span>). Router dengan SNMP aktif perlu community sendiri di bawah, atau minta programmer mengisi .env.</div>
@endunless

<div class="panel">
  <h2>Tambah perangkat</h2>
  <form method="POST" action="{{ route('nms.perangkat.simpan') }}" class="form-perangkat">
    @csrf
    @include('nms._form_perangkat', ['p' => null])
    <div style="margin-top:10px"><button class="tombol utama"><i class="bx bx-plus"></i> Tambah</button></div>
  </form>
  <p class="redup" style="font-size:12px;margin:10px 0 0">
    Tips: tambahkan satu perangkat jenis <b>Server NMS</b> (tanpa IP) lalu hubungkan dengan link ke router tempat server ini tersambung. Itu titik awal analisis jalur ring.
    ISP diisi IP gateway ISP dan nama interface WAN di router induknya. Acuan internet: IP publik seperti 1.1.1.1 dan 8.8.8.8.
  </p>
</div>

<div class="panel" style="overflow-x:auto">
  <h2>Perangkat ({{ $perangkat->count() }})</h2>
  <table class="tabel">
    <thead><tr><th>Nama</th><th>Jenis</th><th>IP</th><th>Induk / WAN</th><th>SNMP</th><th>Aktif</th><th>Status</th><th></th></tr></thead>
    <tbody>
    @forelse ($perangkat as $p)
      <tr>
        <td><b>{{ $p->nama }}</b>@if ($p->grup)<div class="redup" style="font-size:11px"><i class="bx bx-grid-alt"></i> {{ $p->grup }}</div>@endif</td>
        <td>{{ $p->labelJenis() }}@if ($p->jenis === 'isp')<div class="redup" style="font-size:11px">{{ $p->peran_isp === 'backup' ? 'Backup' : 'Utama' }} · urutan {{ $p->urutan }}</div>@endif</td>
        <td class="mono">{{ $p->ip ?? '–' }}</td>
        <td class="mono">{{ $p->induk?->nama ?? '–' }}{{ $p->if_wan ? ' / ' . $p->if_wan : '' }}@if ($p->lewat_id)<div class="redup" style="font-size:11px">kabel lewat {{ $perangkat->firstWhere('id', $p->lewat_id)?->nama ?? '#' . $p->lewat_id }}</div>@endif</td>
        <td>@if ($p->snmp_aktif)v{{ $p->snmp_versi ?: config('nms.snmp.versi') }}{{ $p->getRawOriginal('snmp_community') ? ' · community sendiri' : '' }}@if ($p->snmp_ok === false) <span class="lencana s-down" title="{{ $p->info['snmp_error'] ?? '' }}">gagal</span>@if (! empty($p->info['snmp_error']))<div class="redup" style="font-size:11px;max-width:260px">{{ $p->info['snmp_error'] }}</div>@endif @endif @else<span class="redup">–</span>@endif</td>
        <td>{{ $p->aktif ? 'Ya' : 'Tidak' }}</td>
        <td>@include('nms._status', ['s' => $p->status])</td>
        <td style="white-space:nowrap">
          <a href="#" class="tombol kecil" onclick="document.getElementById('ubah-{{ $p->id }}').toggleAttribute('hidden');return false"><i class="bx bx-edit"></i> Ubah</a>
          <form method="POST" action="{{ route('nms.perangkat.hapus', $p->id) }}" style="display:inline" onsubmit="return confirm('Hapus {{ $p->nama }} beserta grafik dan link-nya? Riwayat kejadian tetap disimpan.')">@csrf @method('DELETE')<button class="tombol kecil bahaya"><i class="bx bx-trash"></i></button></form>
        </td>
      </tr>
      <tr id="ubah-{{ $p->id }}" hidden><td colspan="8" style="background:#0d1524">
        <form method="POST" action="{{ route('nms.perangkat.ubah', $p->id) }}" class="form-perangkat">
          @csrf @method('PUT')
          @include('nms._form_perangkat', ['p' => $p])
          <div style="margin-top:10px"><button class="tombol utama"><i class="bx bx-save"></i> Simpan</button></div>
        </form>
      </td></tr>
    @empty
      <tr><td colspan="8" class="redup">Belum ada perangkat.</td></tr>
    @endforelse
    </tbody>
  </table>
</div>

<div class="panel" id="tautan">
  <h2>Link peta jaringan</h2>
  <div id="judul-ubah-link" class="pesan info" hidden style="display:flex;justify-content:space-between;align-items:center;gap:10px"></div>
  <form method="POST" action="{{ route('nms.tautan.simpan') }}" id="form-link" data-tambah="{{ route('nms.tautan.simpan') }}" data-ubah="{{ route('nms.tautan.ubah', 999999999) }}" class="form-grid" style="margin-bottom:14px">
    @csrf
    <input type="hidden" name="_method" value="PUT" disabled>
    <div><label>Dari</label><select name="a_perangkat_id" class="pilih-simpul" data-if="a_if" required><option value="">Pilih…</option>@foreach ($simpul as $s)<option value="{{ $s->id }}">{{ $s->nama }}</option>@endforeach</select></div>
    <div><label>Interface (opsional)</label><input name="a_if" list="dl-a_if" maxlength="64" placeholder="mis. sfp-sfpplus1"><datalist id="dl-a_if"></datalist></div>
    <div><label>Ke</label><select name="b_perangkat_id" class="pilih-simpul" data-if="b_if" required><option value="">Pilih…</option>@foreach ($simpul as $s)<option value="{{ $s->id }}">{{ $s->nama }}</option>@endforeach</select></div>
    <div><label>Interface (opsional)</label><input name="b_if" list="dl-b_if" maxlength="64"><datalist id="dl-b_if"></datalist></div>
    <div><label>Kapasitas (Mbps)</label><input type="number" name="kapasitas_mbps" min="1" placeholder="1000"></div>
    <div><label>Jenis</label><select name="jenis">@foreach (\App\Nms\Models\Tautan::JENIS as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
    <div><label>Label (opsional)</label><input name="label" maxlength="80"></div>
    <div><label>IP ujung “Ke” untuk ping (opsional)</label><input name="ping_ip" maxlength="45" placeholder="kosong = IP router tujuan"></div>
    <div><label>Interface ping (opsional)</label><input name="ping_if" list="dl-a_if" maxlength="64" placeholder="kosong = interface “Dari”; CRS: bridge"></div>
    <div><label>Trafik diukur di (opsional)</label><select name="trafik_perangkat_id" id="trafik-perangkat"><option value="">Port ujung link</option>@foreach ($simpul->whereIn('jenis', ['router_core', 'router_distribusi']) as $s)<option value="{{ $s->id }}">{{ $s->nama }}</option>@endforeach</select></div>
    <div><label>Interface trafik</label><input name="trafik_if" list="dl-trafik_if" maxlength="64" placeholder="mis. vlan50-crs-client"><datalist id="dl-trafik_if"></datalist></div>
    <div><label><input type="hidden" name="ping_aktif" value="0"><input type="checkbox" name="ping_aktif" value="1" checked> Ping antar router</label></div>
    <div style="display:flex;gap:6px"><button class="tombol utama" id="tombol-link"><i class="bx bx-link"></i> Tambah link</button>
      <button type="button" class="tombol" id="batal-ubah-link" hidden><i class="bx bx-x"></i> Batal</button></div>
  </form>
  <div id="saran-if" class="redup" style="font-size:12px;margin:-6px 0 10px"></div>
  <p class="redup" style="font-size:12px">Interface dipakai untuk status link (down bila interface down) dan angka trafik di peta. Daftar interface beserta <b>comment</b>-nya
    (<span class="mono">/interface set … comment=</span> di MikroTik) muncul setelah SNMP router terbaca. Beri comment nama router tujuan, mis. <span class="mono">ke-Core-2</span>, agar mudah dipasangkan.<br>
    <b>Ping antar router</b> (butuh API MikroTik aktif): router “Dari” ping IP ujung “Ke” keluar lewat interface link-nya, tiap 5 menit. Paling akurat bila diisi IP point-to-point
    di link itu; kosong = IP router tujuan. Bila ping gagal padahal kedua router menjawab server, link dinyatakan putus.<br>
    <b>Interface ping</b>: isi bila “Dari” adalah CRS/switch yang port-nya anggota bridge (IP ada di bridge/VLAN), mis. <span class="mono">bridge</span>. Port anggota bridge tidak bisa dipakai
    <span class="mono">/ping interface=</span>. Ping tetap dipaksa lewat interface lokal itu (tidak lolos lewat VPN); status kabel tetap dari port di kolom Interface.<br>
    <b>Trafik diukur di</b>: isi bila port ujung link ikut membawa VLAN lain (mis. CRS → switch Ruijie → CRS), lalu pilih router master VLAN dan interface VLAN-nya
    (mis. Router Core · <span class="mono">vlan50</span>). Angka & arah trafik di peta diambil dari situ (keluar = menuju ujung seberang); status kabel tetap dari port ujung link.</p>
  <table class="tabel">
    <thead><tr><th>Link</th><th>Interface dari</th><th>Interface ke</th><th>Kapasitas</th><th>Jenis</th><th>Status</th><th>Ping antar router</th><th></th></tr></thead>
    <tbody>
    @forelse ($tautan as $t)
      <tr>
        <td style="white-space:nowrap">{{ $t->nama() }}</td>
        <td class="mono">{{ $t->a_if ?? '–' }}@if ($t->a_if && ($al = $aliasIf[$t->a_perangkat_id . '|' . $t->a_if] ?? null))<div class="redup" style="font-size:11px">{{ $al }}</div>@endif
          @if ($t->ping_if)<div class="redup" style="font-size:11px" title="Interface keluar untuk ping antar router">ping lewat {{ $t->ping_if }}</div>@endif
          @if ($t->trafik_if)<div class="redup" style="font-size:11px" title="Trafik link diukur di interface ini">trafik: {{ $perangkat->firstWhere('id', $t->trafik_perangkat_id)?->nama ?? '?' }} · {{ $t->trafik_if }}</div>@endif</td>
        <td class="mono">{{ $t->b_if ?? '–' }}@if ($t->b_if && ($al = $aliasIf[$t->b_perangkat_id . '|' . $t->b_if] ?? null))<div class="redup" style="font-size:11px">{{ $al }}</div>@endif</td>
        <td class="mono">{{ $t->kapasitas_mbps ? $t->kapasitas_mbps . ' Mbps' : '–' }}</td>
        <td>{{ \App\Nms\Models\Tautan::JENIS[$t->jenis] ?? $t->jenis }}</td>
        <td><span class="lencana s-{{ $t->status === 'up' ? 'up' : ($t->status === 'down' ? 'down' : 'unknown') }}">{{ ucfirst($t->status) }}</span></td>
        <td style="min-width:230px">
          @if (! $t->ping_aktif)<span class="redup">tidak diukur</span>
          @elseif ($t->ping_ok === true)<span class="lencana s-{{ $t->kualitasPing() === 'lambat' ? 'peringatan' : 'up' }}">{{ round((float) $t->ping_ms, 1) }} ms · loss {{ (float) $t->ping_loss }}%</span>
          @elseif ($t->ping_ok === false)<span class="lencana s-down" title="{{ $t->ping_error }}">gagal</span>
          @else<span class="redup" title="{{ $t->ping_error }}">{{ $t->ping_error ? \Illuminate\Support\Str::limit($t->ping_error, 60) : ($mikrotikAktif && config('nms.mikrotik.ping_link') ? 'menunggu putaran' : 'API MikroTik nonaktif') }}</span>@endif
          <form method="POST" action="{{ route('nms.tautan.ubah', $t->id) }}" style="display:flex;gap:4px;align-items:center;margin-top:4px">@csrf @method('PUT')
            <input name="ping_ip" value="{{ $t->ping_ip }}" maxlength="45" placeholder="IP ujung {{ $t->b?->nama ?? 'B' }}" style="width:120px;padding:3px 6px;font-size:12px">
            <label style="font-size:12px;font-weight:normal"><input type="hidden" name="ping_aktif" value="0"><input type="checkbox" name="ping_aktif" value="1" @checked($t->ping_aktif)> ukur</label>
            <button class="tombol kecil" title="Simpan"><i class="bx bx-save"></i></button>
          </form>
        </td>
        <td style="white-space:nowrap">
          <button type="button" class="tombol kecil ubah-link" title="Ubah link" data-link="{{ json_encode(['id' => $t->id, 'nama' => $t->nama(), 'a_perangkat_id' => $t->a_perangkat_id, 'a_if' => $t->a_if, 'b_perangkat_id' => $t->b_perangkat_id, 'b_if' => $t->b_if, 'kapasitas_mbps' => $t->kapasitas_mbps, 'jenis' => $t->jenis, 'label' => $t->label, 'ping_ip' => $t->ping_ip, 'ping_if' => $t->ping_if, 'trafik_perangkat_id' => $t->trafik_perangkat_id, 'trafik_if' => $t->trafik_if, 'ping_aktif' => (bool) $t->ping_aktif]) }}"><i class="bx bx-edit"></i></button>
          <form method="POST" action="{{ route('nms.tautan.hapus', $t->id) }}" onsubmit="return confirm('Hapus link ini?')" style="display:inline">@csrf @method('DELETE')<button class="tombol kecil bahaya" title="Hapus link"><i class="bx bx-trash"></i></button></form></td>
      </tr>
    @empty
      <tr><td colspan="8" class="redup">Belum ada link.</td></tr>
    @endforelse
    </tbody>
  </table>
</div>
<div class="panel" id="kredensial">
  <h2>Kredensial (khusus baca)</h2>
  <p class="redup" style="font-size:12px;margin:0 0 10px">Disimpan terenkripsi di database dan tidak pernah ditampilkan kembali. Kosongkan kolom untuk tetap memakai nilai lama.
    Nilai dari web dipakai lebih dulu; bila kosong, server memakai nilai <span class="mono">.env</span>.</p>
  <form method="POST" action="{{ route('nms.kredensial') }}" autocomplete="off">
    @csrf
    <table class="tabel">
      <thead><tr><th>Kredensial</th><th>Status</th><th>Isi baru</th><th></th></tr></thead>
      <tbody>
      @foreach (\App\Nms\KredensialNms::DAFTAR as $nama => [$kunci, $cfg, $rahasia, $label])
        @php($sumber = \App\Nms\KredensialNms::sumber($nama))
        <tr>
          <td>{{ \Illuminate\Support\Str::before($label, ' (') }}<div class="redup mono" style="font-size:11px">{{ \Illuminate\Support\Str::between($label, '(', ')') }}</div></td>
          <td>@if ($sumber === 'web')<span class="lencana s-up">tersimpan di web</span>@if (! $rahasia) <span class="mono">{{ \App\Nms\KredensialNms::tampil($nama) }}</span>@endif
              @elseif ($sumber === 'env')<span class="lencana s-unknown">dari .env</span>
              @else<span class="lencana s-peringatan">kosong</span>@endif</td>
          <td><input name="{{ $nama }}" type="{{ $rahasia ? 'password' : 'text' }}" autocomplete="new-password" maxlength="200" style="width:100%"
                placeholder="{{ $sumber ? 'isi untuk mengganti' : 'belum diisi' }}">
              @error($nama)<div style="color:var(--down);font-size:12px">{{ $message }}</div>@enderror</td>
          <td>@if ($sumber === 'web')<label style="font-weight:normal;white-space:nowrap"><input type="checkbox" name="hapus[]" value="{{ $nama }}"> hapus</label>@endif</td>
        </tr>
      @endforeach
      </tbody>
    </table>
    <div style="margin-top:10px"><button class="tombol utama"><i class="bx bx-lock-alt"></i> Simpan kredensial</button></div>
  </form>
  <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:12px;align-items:center">
    <span class="redup" style="font-size:12px">Uji koneksi:</span>
    <form method="POST" action="{{ route('nms.kredensial.uji') }}">@csrf<input type="hidden" name="jenis" value="billing"><button class="tombol"><i class="bx bx-data"></i> Billing</button></form>
    <form method="POST" action="{{ route('nms.kredensial.uji') }}">@csrf<input type="hidden" name="jenis" value="telegram"><button class="tombol"><i class="bx bxl-telegram"></i> Bot Telegram</button></form>
    @if ($router->isNotEmpty())
      <form method="POST" action="{{ route('nms.kredensial.uji') }}" style="display:flex;gap:6px">@csrf<input type="hidden" name="jenis" value="mikrotik">
        <select name="router">@foreach ($router as $r)<option value="{{ $r->id }}">{{ $r->nama }}</option>@endforeach</select>
        <button class="tombol"><i class="bx bx-chip"></i> API MikroTik</button></form>
    @endif
  </div>
</div>

<div class="panel" id="notifikasi">
  <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap">
    <h2 style="margin:0">Notifikasi Telegram</h2>
    @if ($notif['aktif'])<span class="lencana s-up">Aktif</span>@else<span class="lencana s-unknown">Nonaktif</span>@endif
  </div>
  @unless (\App\Nms\NotifikasiNms::tokenAda())
    <div class="pesan info" style="margin-top:10px">Token bot belum diisi (bagian Kredensial di atas). Pengaturan bisa disimpan, tapi pesan belum terkirim sebelum token diisi.</div>
  @endunless
  <form method="POST" action="{{ route('nms.notifikasi') }}" style="margin-top:12px">
    @csrf
    <div class="form-grid">
      <div><label><input type="hidden" name="aktif" value="0"><input type="checkbox" name="aktif" value="1" @checked(old('aktif', $notif['aktif']))> Kirim notifikasi gangguan NMS</label></div>
      <div style="grid-column:span 2"><label>Chat ID tujuan (pisahkan dengan koma)</label>
        <input name="chat" value="{{ old('chat', $notif['chat']) }}" maxlength="300" placeholder="mis. -1001234567890 (grup NOC), 123456789" style="width:100%">
        @error('chat')<div style="color:var(--down);font-size:12px">{{ $message }}</div>@enderror</div>
      <div><label>Tunda sebelum dikirim</label>
        <select name="tunda">@foreach (\App\Nms\NotifikasiNms::TUNDA as $m => $l)<option value="{{ $m }}" @selected((int) old('tunda', $notif['tunda']) === $m)>{{ $l }}</option>@endforeach</select></div>
      <div><label><input type="hidden" name="pulih" value="0"><input type="checkbox" name="pulih" value="1" @checked(old('pulih', $notif['pulih']))> Kabari juga saat pulih</label></div>
    </div>
    <div style="margin-top:10px"><label>Jenis kejadian yang dikirim</label>
      <div style="display:flex;flex-wrap:wrap;gap:6px 16px;margin-top:4px">
        @foreach (\App\Nms\Models\Kejadian::JENIS as $kode => $label)
          <label style="font-weight:normal"><input type="checkbox" name="jenis[]" value="{{ $kode }}" @checked(in_array($kode, is_array(old('jenis')) ? old('jenis') : $notif['jenis'], true))> {{ $label }}</label>
        @endforeach
      </div>
    </div>
    <p class="redup" style="font-size:12px;margin:10px 0">Satu pesan ringkas per putaran (5 menit). Gangguan yang pulih sebelum masa tunda tidak dikirim, untuk menghindari pesan saat jaringan sekadar berkedip.
      Akun tujuan harus sudah menekan Start di bot, atau bot sudah dimasukkan ke grup.</p>
    <button class="tombol utama"><i class="bx bx-save"></i> Simpan</button>
  </form>
  <form method="POST" action="{{ route('nms.notifikasi.uji') }}" style="margin-top:8px">@csrf<button class="tombol" @disabled(! \App\Nms\NotifikasiNms::tokenAda() || ! $notif['chat'])><i class="bx bx-send"></i> Kirim pesan uji</button></form>
</div>

<div class="panel">
  <h2>Uji internet per ISP (API MikroTik)</h2>
  @if ($mikrotikAktif)
    <p>Aktif. Router induk menjalankan ping ke <span class="mono">{{ config('nms.mikrotik.target') }}</span> lewat jalur tiap ISP yang diisi "Uji internet lewat" pada form ISP.
      Gateway menjawab tapi internet gagal = ISP dianggap down.</p>
  @else
    <p class="redup">Belum aktif. Programmer menyalakan <span class="mono">NMS_PROBE_MIKROTIK=true</span>, lalu isi user &amp; password API di bagian Kredensial di atas
      (user MikroTik khusus baca, group dengan policy <span class="mono">read,api,test</span>). Detail di <span class="mono">docs/RANCANGAN-NMS.md</span>.</p>
  @endif
</div>
<datalist id="dl-grup">@foreach ($daftarGrup as $g)<option value="{{ $g }}">@endforeach</datalist>
@endsection

@push('skrip')
<script>
(() => {
  const IF = @json($interfaces);
  const esc = v => String(v ?? '').replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;');
  // option: value = nama interface, label = comment (ifAlias) agar terlihat saat memilih
  const isiDatalist = (id, perangkat) => {
    const dl = document.getElementById(id); if (!dl) return;
    dl.innerHTML = (IF[perangkat] || []).map(i => `<option value="${esc(i.n)}"${i.a ? ` label="${esc(i.a)}"` : ''}>${i.a ? esc(i.a) : ''}</option>`).join('');
  };
  // saran pasangan: interface yang comment-nya menyebut nama router seberang
  const formLink = document.getElementById('form-link');
  const namaSimpul = id => { const o = formLink.querySelector(`[name=a_perangkat_id] option[value="${id}"]`); return o ? o.textContent.trim() : ''; };
  const cocok = (dari, ke) => {
    const kunci = namaSimpul(ke).toLowerCase().replace(/[^a-z0-9]+/g, '');
    if (kunci.length < 3) return null;
    return (IF[dari] || []).find(i => i.a && i.a.toLowerCase().replace(/[^a-z0-9]+/g, '').includes(kunci)) || null;
  };
  const saran = () => {
    const a = formLink.querySelector('[name=a_perangkat_id]').value, b = formLink.querySelector('[name=b_perangkat_id]').value;
    const box = document.getElementById('saran-if'); box.innerHTML = '';
    if (!a || !b || a === b) return;
    [['a_if', cocok(a, b)], ['b_if', cocok(b, a)]].forEach(([nama, i]) => {
      const input = formLink.querySelector(`[name=${nama}]`);
      if (i && !input.value) {
        input.value = i.n;
        box.innerHTML += `<span><i class="bx bx-bulb"></i> ${nama === 'a_if' ? 'Dari' : 'Ke'}: <span class="mono">${esc(i.n)}</span> dipilih dari comment “${esc(i.a)}”. </span>`;
      }
    });
  };
  document.getElementById('trafik-perangkat').addEventListener('change', e => { formLink.querySelector('[name=trafik_if]').value = ''; isiDatalist('dl-trafik_if', e.target.value); });
  document.querySelectorAll('.pilih-simpul').forEach(s => s.addEventListener('change', () => { formLink.querySelector(`[name=${s.dataset.if}]`).value = ''; isiDatalist('dl-' + s.dataset.if, s.value); saran(); }));
  // ubah link: isi form di atas dengan data link, kirim sebagai PUT; Batal = kembali ke mode tambah
  const judulUbah = document.getElementById('judul-ubah-link'), batal = document.getElementById('batal-ubah-link'), tombolLink = document.getElementById('tombol-link');
  const modeTambah = () => {
    formLink.reset(); formLink.action = formLink.dataset.tambah;
    formLink.querySelector('[name=_method]').disabled = true;
    tombolLink.innerHTML = '<i class="bx bx-link"></i> Tambah link'; batal.hidden = true; judulUbah.hidden = true;
    document.getElementById('saran-if').innerHTML = '';
  };
  document.querySelectorAll('.ubah-link').forEach(b => b.addEventListener('click', () => {
    const d = JSON.parse(b.dataset.link);
    formLink.action = formLink.dataset.ubah.replace('999999999', d.id);
    formLink.querySelector('[name=_method]').disabled = false;
    ['a_perangkat_id', 'a_if', 'b_perangkat_id', 'b_if', 'kapasitas_mbps', 'jenis', 'label', 'ping_ip', 'ping_if', 'trafik_perangkat_id', 'trafik_if'].forEach(k => { formLink.querySelector(`[name=${k}]`).value = d[k] ?? ''; });
    formLink.querySelector('[name=ping_aktif][type=checkbox]').checked = !!d.ping_aktif;
    isiDatalist('dl-a_if', d.a_perangkat_id); isiDatalist('dl-b_if', d.b_perangkat_id); isiDatalist('dl-trafik_if', d.trafik_perangkat_id);
    tombolLink.innerHTML = '<i class="bx bx-save"></i> Simpan perubahan'; batal.hidden = false;
    judulUbah.hidden = false; judulUbah.innerHTML = `<span><i class="bx bx-edit"></i> Mengubah link <b>${esc(d.nama)}</b>. Ganti router atau interface akan mengulang status & ping link ini.</span>`;
    document.getElementById('saran-if').innerHTML = '';
    document.getElementById('tautan').scrollIntoView({ behavior: 'smooth', block: 'start' });
  }));
  batal.addEventListener('click', modeTambah);

  // form perangkat: tampilkan field sesuai jenis
  document.querySelectorAll('.form-perangkat').forEach(f => {
    const jenis = f.querySelector('[name=jenis]');
    const atur = () => {
      const j = jenis.value;
      f.querySelectorAll('[data-untuk]').forEach(el => { el.hidden = !el.dataset.untuk.split(' ').includes(j); });
      const induk = f.querySelector('[name=induk_id]');
      if (induk) isiDatalist(f.querySelector('[name=if_wan]').getAttribute('list'), induk.value);
    };
    jenis.addEventListener('change', atur);
    const induk = f.querySelector('[name=induk_id]');
    if (induk) induk.addEventListener('change', atur);
    atur();
  });
})();
</script>
@endpush
