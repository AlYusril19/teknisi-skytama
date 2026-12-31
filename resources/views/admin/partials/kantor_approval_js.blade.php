{{-- Isian jarak per kantor muncul hanya bila ada orang yang berangkat dari kantor itu --}}
<script>
document.addEventListener('DOMContentLoaded', function () {
  function selaraskan(kartu) {
    const dipakai = new Set([...kartu.querySelectorAll('[data-pilih-kantor]')].map((s) => s.value)
      .concat([...kartu.querySelectorAll('[data-kantor-id]')].map((d) => d.dataset.kantorId)));
    kartu.querySelectorAll('[data-jarak-kantor]').forEach((b) => {
      const tampil = dipakai.has(b.dataset.jarakKantor);
      b.classList.toggle('d-none', !tampil);
      b.querySelectorAll('input').forEach((i) => { i.disabled = !tampil; });
    });
  }
  document.querySelectorAll('[data-kantor-kartu]').forEach((kartu) => {
    kartu.addEventListener('change', () => selaraskan(kartu));
    selaraskan(kartu);
  });
});
</script>
