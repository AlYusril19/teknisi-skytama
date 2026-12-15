<?php  
// config/api.php
return [
    'base_url' => env('APP_URL_API', 'http://localhost:8000'),
    // Saklar kondisi barang (Gudang v1.8): form laporan bisa memilih kondisi barang keluar (normal/second)
    // dan barang kembali (normal/rusak/second). Default mati = form & kiriman ke Gudang persis seperti dulu.
    // Nyalakan hanya setelah Web Gudang v1.8 (kolom kondisi + GET /api/get-barang-second) terpasang.
    'kondisi_barang' => (bool) env('GUDANG_KONDISI_BARANG', false),
];