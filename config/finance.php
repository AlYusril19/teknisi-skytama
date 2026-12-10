<?php

/** Integrasi web finance (API baca /api/finance/v1). */
return [
    // tolak permintaan non-HTTPS di production (matikan hanya bila HTTPS diterminasi proxy yang belum dipercaya TrustProxies)
    'wajib_https' => (bool) env('FINANCE_API_WAJIB_HTTPS', true),
    // batas permintaan per token per menit
    'batas_per_menit' => (int) env('FINANCE_API_BATAS_PER_MENIT', 120),
    // masa berlaku URL bukti / nota bertanda tangan (menit)
    'url_berkas_menit' => 10,
];
