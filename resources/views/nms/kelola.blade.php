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
        <td><b>{{ $p->nama }}</b></td>
        <td>{{ $p->labelJenis() }}@if ($p->jenis === 'isp')<div class="redup" style="font-size:11px">{{ $p->peran_isp === 'backup' ? 'Backup' : 'Utama' }} · urutan {{ $p->urutan }}</div>@endif</td>
        <td class="mono">{{ $p->ip ?? '–' }}</td>
        <td class="mono">{{ $p->induk?->nama ?? '–' }}{{ $p->if_wan ? ' / ' . $p->if_wan : '' }}</td>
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
  <form method="POST" action="{{ route('nms.tautan.simpan') }}" class="form-grid" style="margin-bottom:14px">
    @csrf
    <div><label>Dari</label><select name="a_perangkat_id" class="pilih-simpul" data-if="a_if" required><option value="">Pilih…</option>@foreach ($simpul as $s)<option value="{{ $s->id }}">{{ $s->nama }}</option>@endforeach</select></div>
    <div><label>Interface (opsional)</label><input name="a_if" list="dl-a_if" maxlength="64" placeholder="mis. sfp-sfpplus1"><datalist id="dl-a_if"></datalist></div>
    <div><label>Ke</label><select name="b_perangkat_id" class="pilih-simpul" data-if="b_if" required><option value="">Pilih…</option>@foreach ($simpul as $s)<option value="{{ $s->id }}">{{ $s->nama }}</option>@endforeach</select></div>
    <div><label>Interface (opsional)</label><input name="b_if" list="dl-b_if" maxlength="64"><datalist id="dl-b_if"></datalist></div>
    <div><label>Kapasitas (Mbps)</label><input type="number" name="kapasitas_mbps" min="1" placeholder="1000"></div>
    <div><label>Jenis</label><select name="jenis">@foreach (\App\Nms\Models\Tautan::JENIS as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
    <div><label>Label (opsional)</label><input name="label" maxlength="80"></div>
    <div><button class="tombol utama"><i class="bx bx-link"></i> Tambah link</button></div>
  </form>
  <p class="redup" style="font-size:12px">Interface dipakai untuk status link (down bila interface down) dan angka trafik di peta. Daftar interface muncul setelah SNMP router terbaca.</p>
  <table class="tabel">
    <thead><tr><th>Link</th><th>Interface</th><th>Kapasitas</th><th>Jenis</th><th>Status</th><th></th></tr></thead>
    <tbody>
    @forelse ($tautan as $t)
      <tr>
        <td>{{ $t->nama() }}</td>
        <td class="mono">{{ $t->a_if ?? '–' }} ↔ {{ $t->b_if ?? '–' }}</td>
        <td class="mono">{{ $t->kapasitas_mbps ? $t->kapasitas_mbps . ' Mbps' : '–' }}</td>
        <td>{{ \App\Nms\Models\Tautan::JENIS[$t->jenis] ?? $t->jenis }}</td>
        <td><span class="lencana s-{{ $t->status === 'up' ? 'up' : ($t->status === 'down' ? 'down' : 'unknown') }}">{{ ucfirst($t->status) }}</span></td>
        <td><form method="POST" action="{{ route('nms.tautan.hapus', $t->id) }}" onsubmit="return confirm('Hapus link ini?')">@csrf @method('DELETE')<button class="tombol kecil bahaya"><i class="bx bx-trash"></i></button></form></td>
      </tr>
    @empty
      <tr><td colspan="6" class="redup">Belum ada link.</td></tr>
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
          <label style="font-weight:normal"><input type="checkbox" name="jenis[]" value="{{ $kode }}" @checked(in_array($kode, old('jenis', $notif['jenis']), true))> {{ $label }}</label>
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
@endsection

@push('skrip')
<script>
(() => {
  const IF = @json($interfaces);
  const isiDatalist = (id, perangkat) => {
    const dl = document.getElementById(id); if (!dl) return;
    dl.innerHTML = (IF[perangkat] || []).map(n => `<option value="${String(n).replace(/"/g, '&quot;')}">`).join('');
  };
  document.querySelectorAll('.pilih-simpul').forEach(s => s.addEventListener('change', () => isiDatalist('dl-' + s.dataset.if, s.value)));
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
