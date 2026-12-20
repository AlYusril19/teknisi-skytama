<?php

namespace App\Nms;

/** Format angka untuk tampilan NMS. */
class Format
{
    public static function bps(?float $v): string
    {
        if ($v === null) {
            return '–';
        }
        foreach ([[1e9, 'Gbps'], [1e6, 'Mbps'], [1e3, 'kbps']] as [$batas, $satuan]) {
            if ($v >= $batas) {
                return number_format($v / $batas, $v / $batas >= 100 ? 0 : 1, ',', '.') . ' ' . $satuan;
            }
        }

        return number_format($v, 0, ',', '.') . ' bps';
    }

    public static function byte(?float $v): string
    {
        if ($v === null) {
            return '–';
        }
        foreach ([[1e12, 'TB'], [1e9, 'GB'], [1e6, 'MB'], [1e3, 'KB']] as [$batas, $satuan]) {
            if ($v >= $batas) {
                return number_format($v / $batas, $v / $batas >= 100 ? 0 : 1, ',', '.') . ' ' . $satuan;
            }
        }

        return number_format($v, 0, ',', '.') . ' B';
    }

    public static function durasi(?int $detik): string
    {
        if ($detik === null) {
            return '–';
        }
        $hari = intdiv($detik, 86400);
        $jam = intdiv($detik % 86400, 3600);
        $menit = intdiv($detik % 3600, 60);
        if ($hari > 0) {
            return "{$hari} hari {$jam} jam";
        }
        if ($jam > 0) {
            return "{$jam} jam {$menit} mnt";
        }

        return $menit > 0 ? "{$menit} mnt" : ($detik % 60) . ' dtk';
    }

    public static function ms(?float $v): string
    {
        return $v === null ? '–' : number_format($v, $v < 10 ? 1 : 0, ',', '.') . ' ms';
    }

    public static function persen(?float $v): string
    {
        return $v === null ? '–' : rtrim(rtrim(number_format($v, 1, ',', '.'), '0'), ',') . '%';
    }
}
