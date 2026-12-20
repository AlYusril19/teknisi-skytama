@php($kq = ['baik' => 'up', 'buruk' => 'peringatan', 'tak_balas' => 'unknown'][$k ?? ''] ?? null)
@if ($kq)<span class="lencana s-{{ $kq }}">{{ \App\Nms\Models\Pppoe::KUALITAS[$k] }}</span>@else<span class="redup">–</span>@endif
