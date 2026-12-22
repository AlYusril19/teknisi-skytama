{{-- Gaya + skrip toolbar keterangan titik, dipakai Kelola ODP dan mode edit peta pelanggan. Markup: nms.partials.alat_format --}}
@push('gaya')
<style>
  .ket-titik { margin-top: 12px; }
  .ket-titik label { display: block; margin-bottom: 4px; }
  .ket-titik textarea { width: 100%; min-height: 110px; resize: vertical; font: inherit; line-height: 1.5; border-top-left-radius: 0; border-top-right-radius: 0; }
  .alat-format { display: flex; align-items: center; gap: 2px; flex-wrap: wrap; padding: 4px; background: #0b1220; border: 1px solid var(--garis); border-bottom: 0; border-radius: 6px 6px 0 0; }
  .alat-format button { min-width: 30px; height: 28px; background: transparent; border: 1px solid transparent; border-radius: 4px; color: var(--teks, #e2e8f0); cursor: pointer; font-size: 14px; }
  .alat-format button:hover, .alat-format button:focus-visible { background: #16233a; border-color: #2a3b57; }
  .alat-format .sekat { width: 1px; height: 18px; background: var(--garis); margin: 0 4px; }
  .alat-format .bantuan-format { font-size: 11.5px; margin-left: 8px; }
</style>
@endpush
@push('skrip')
<script>
window.nmsFormatKeterangan = wadah => {
  // toolbar format keterangan: membungkus teks terpilih / menambah awalan daftar per baris
  const ket = wadah.querySelector('textarea');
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
  wadah.querySelector('.alat-format').addEventListener('click', e => { const t = e.target.closest('[data-format]'); if (t) jalankan(t.dataset.format); });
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
};
</script>
@endpush
