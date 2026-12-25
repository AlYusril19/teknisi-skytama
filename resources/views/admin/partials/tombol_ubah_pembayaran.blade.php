{{-- Tombol Edit + Batalkan satu pembayaran. Variabel: $bayar, $aksiBatal, $metodeBatal, $menungguIds (id pembayaran yang punya pengajuan menunggu). --}}
@php
    $persetujuan = \App\Services\PersetujuanPembayaran::aktif();
    $ajukanBatal = $persetujuan && \App\Services\PersetujuanPembayaran::perluPersetujuanBatal($bayar);
@endphp
@if ($menungguIds->contains($bayar->id))
    <a href="#pengajuan" class="badge bg-label-warning align-self-center">Menunggu persetujuan</a>
@elseif ($bayar->status !== 'cancel')
    @if ($persetujuan && $bayar->sudahSah() && ! $bayar->dariSaldo() && \App\Services\PersetujuanPembayaran::bolehKelola($bayar))
        <button type="button" class="btn btn-sm btn-outline-primary" title="Edit pembayaran" aria-label="Edit pembayaran" data-edit-bayar='@json(\App\Services\PersetujuanPembayaran::nilai($bayar))'
            data-action="{{ route('pengajuan-pembayaran.edit', $bayar->id) }}"><i class="bx bx-edit"></i><span class="d-none d-md-inline ms-1">Edit</span></button>
    @endif
    @if (\App\Services\SaldoMitraLayanan::aktif() && $bayar->sudahSah() && ! $bayar->dariSaldo() && $bayar->jumlah_dibayar > 0 && \App\Services\PersetujuanPembayaran::bolehKelola($bayar))
        <button type="button" class="btn btn-sm btn-outline-secondary" title="Pindahkan ke saldo mitra" aria-label="Pindahkan ke saldo mitra" data-pindah-saldo
            data-action="{{ route('saldo-mitra.pindahkan', $bayar->id) }}" data-jumlah="{{ (int) $bayar->jumlah_dibayar }}"><i class="bx bx-wallet"></i></button>
    @endif
    <button type="button" class="btn btn-sm btn-outline-danger" title="Batalkan pembayaran" aria-label="Batalkan pembayaran" data-batal-bayar
        data-action="{{ $aksiBatal }}" data-method="{{ $metodeBatal }}" data-nominal="{{ formatRupiah($bayar->jumlah_dibayar) }}"
        @if ($ajukanBatal) data-ajukan="1" @endif @if ($bayar->sudahSah()) data-wajib-alasan="1" @endif>
        <i class="bx bx-x"></i><span class="d-none d-md-inline ms-1">Batalkan</span>
    </button>
@endif
