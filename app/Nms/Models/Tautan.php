<?php

namespace App\Nms\Models;

use Illuminate\Database\Eloquent\Model;

/** Link antar simpul (ring / uplink) untuk peta jaringan & analisis jalur. */
class Tautan extends Model
{
    protected $table = 'nms_tautan';

    protected $guarded = ['id'];

    public const JENIS = ['ring' => 'Ring', 'uplink' => 'Uplink'];

    protected $casts = ['status_sejak' => 'datetime', 'ping_aktif' => 'boolean', 'ping_ok' => 'boolean', 'ping_at' => 'datetime'];

    /** Ujung yang menjalankan ping & tujuannya: [router sumber, IP tujuan, interface keluar], null bila tak bisa diukur. */
    public function jalurPing(\Illuminate\Support\Collection $byId): ?array
    {
        if (! $this->ping_aktif) {
            return null;
        }
        $router = fn ($id) => ($p = $byId->get($id)) && in_array($p->jenis, ['router_core', 'router_distribusi'], true) && filled($p->ip) ? $p : null;
        foreach ([[$this->a_perangkat_id, $this->a_if, $this->b_perangkat_id], [$this->b_perangkat_id, $this->b_if, $this->a_perangkat_id]] as $i => [$dari, $if, $ke]) {
            if (! ($sumber = $router($dari))) {
                continue;
            }
            // ping_ip ditulis sebagai IP ujung B (dilihat dari A); bila sumber pindah ke B, tujuan = IP perangkat A
            $tujuan = $i === 0 ? ($this->ping_ip ?: $byId->get($ke)?->ip) : $byId->get($ke)?->ip;

            // ping_if (mis. bridge di CRS) menggantikan interface port, hanya bila A yang mengukur
            $keluar = $i === 0 && filled($this->ping_if) ? $this->ping_if : $if;

            return filled($tujuan) ? [$sumber, $tujuan, $keluar ?: null] : null;
        }

        return null;
    }

    /** Kualitas ping link: up | lambat | gagal | null (belum diukur). */
    public function kualitasPing(): ?string
    {
        if ($this->ping_ok === null) {
            return null;
        }
        if (! $this->ping_ok) {
            return 'gagal';
        }

        return ((float) $this->ping_ms > (float) config('nms.ambang_latensi_ms', 100) || (float) $this->ping_loss >= (float) config('nms.ambang_loss_persen', 20))
            ? 'lambat' : 'up';
    }

    public function a()
    {
        return $this->belongsTo(Perangkat::class, 'a_perangkat_id');
    }

    public function b()
    {
        return $this->belongsTo(Perangkat::class, 'b_perangkat_id');
    }

    public function nama(): string
    {
        return $this->label ?: (($this->a->nama ?? '?') . ' ↔ ' . ($this->b->nama ?? '?'));
    }
}
