# Graph Report - teknisi  (2026-12-03)

## Corpus Check
- Large corpus: 351 files · ~523,403 words. Semantic extraction will be expensive (many Claude tokens). Consider running on a subfolder.

## Summary
- 917 nodes · 1458 edges · 161 communities (16 shown, 145 thin omitted)
- Extraction: 97% EXTRACTED · 3% INFERRED · 0% AMBIGUOUS · INFERRED: 45 edges (avg confidence: 0.85)
- Token cost: 0 input · 0 output

## Community Hubs (Navigation)
- Helpers & Barang Processing
- Composer Dependencies
- Gaji & Chat Models
- Laporan Kerja Migrations
- Admin Laporan Kerja
- Beranda & Penagihan Admin
- Chat Laporan
- Core Table Migrations
- Support Table Migrations
- Frontend Build (Vite)
- Penagihan Mitra & Telegram
- Service Providers
- API Response & Mitra Laporan
- Auth & Role Middleware
- Kendaraan
- Config & User Factory
- Gaji Detail Default
- Route Service Provider
- Tests Bootstrap
- Telegram Notification Job
- Biaya
- Login
- Pembayaran Mitra & Web Routes
- Teknisi Beranda Actions
- Admin Beranda
- Gaji Staff
- Item Gaji
- Penagihan
- Event Service Provider
- Mitra Beranda
- Console Kernel
- Exception Handler
- Mitra Laporan Kerja
- User Model
- Community 38
- Community 39
- Community 40
- Community 41
- Community 42
- Community 43
- Community 44
- Community 45
- Community 46
- Community 47
- Community 48
- Community 49
- Community 50
- Community 51
- Community 52
- Community 53
- Community 54
- Community 55
- Community 56
- Community 57
- Community 58
- Community 59
- Community 60
- Community 61
- Community 62
- Community 63
- Community 64
- Community 65
- Community 66
- Community 67
- Community 68
- Community 69
- Community 70
- Community 71
- Community 72
- Community 73
- Community 74
- Community 75
- Community 76
- Community 77
- Community 78
- Community 80
- Community 81
- Community 82
- Community 83
- Community 84
- Community 85
- Community 86
- Community 87
- Community 88
- Community 89
- Community 90
- Community 91
- Community 92
- Community 93
- Community 94
- Community 95
- Community 96
- Community 97
- Community 98
- Community 99
- Community 100
- Community 101
- Community 102
- Community 103
- Community 105
- Community 106
- Community 107
- Community 108
- Community 109
- Community 110
- Community 111
- Community 112
- Community 113
- Community 114
- Community 115
- Community 116
- Community 117
- Community 118
- Community 119
- Community 120
- Community 121
- Community 122
- Community 123
- Community 124
- Community 125
- Community 126
- Community 127
- Community 128
- Community 129
- Community 130
- Community 131
- Community 132
- Community 133
- Community 134

## God Nodes (most connected - your core abstractions)
1. `Controller` - 23 edges
2. `LaporanKerja` - 23 edges
3. `ApiResponse` - 22 edges
4. `getTeknisi()` - 15 edges
5. `UserApi` - 15 edges
6. `Penagihan` - 14 edges
7. `GajiDetailDefaultController` - 13 edges
8. `LaporanKerjaAdminController` - 13 edges
9. `LaporanKerjaController` - 13 edges
10. `AdminBerandaController` - 12 edges

## Surprising Connections (you probably didn't know these)
- `{closure#1}()` --calls--> `formatDuration()`  [INFERRED]
  app/Http/Controllers/AdminBerandaController.php → app/Helpers/helpers.php
- `AdminBerandaController` --inherits--> `Controller`  [EXTRACTED]
  app/Http/Controllers/AdminBerandaController.php → app/Http/Controllers/Controller.php
- `BiayaController` --inherits--> `Controller`  [EXTRACTED]
  app/Http/Controllers/BiayaController.php → app/Http/Controllers/Controller.php
- `ChatLaporanController` --inherits--> `Controller`  [EXTRACTED]
  app/Http/Controllers/ChatLaporanController.php → app/Http/Controllers/Controller.php
- `LaporanKerjaAdminController` --inherits--> `Controller`  [EXTRACTED]
  app/Http/Controllers/backup/LaporanKerjaAdminController copy2.php → app/Http/Controllers/Controller.php

## Import Cycles
- None detected.

## Communities (161 total, 145 thin omitted)

### Community 0 - "Helpers & Barang Processing"
Cohesion: 0.06
Nodes (16): BarangHelper, {closure#1}(), {closure#2}(), formatRupiah(), getCustomerId(), getHelper(), getMitraId(), getTeknisi() (+8 more)

### Community 1 - "Composer Dependencies"
Cohesion: 0.04
Nodes (45): pestphp/pest-plugin, php-http/discovery, autoload, autoload-dev, psr-4, files, psr-4, config (+37 more)

### Community 2 - "Gaji & Chat Models"
Cohesion: 0.14
Nodes (10): ChatLaporan, GajiDetail, GajiDetailDefault, GajiStaff, Galeri, ItemGaji, Penjualan, Saldo (+2 more)

### Community 3 - "Laporan Kerja Migrations"
Cohesion: 0.11
Nodes (10): {closure#1}(), {closure#2}(), {closure#1}(), {closure#2}(), {closure#1}(), {closure#2}(), {closure#1}(), {closure#2}() (+2 more)

### Community 4 - "Admin Laporan Kerja"
Cohesion: 0.10
Nodes (3): Biaya, Tagihan, UserApi

### Community 5 - "Beranda & Penagihan Admin"
Cohesion: 0.11
Nodes (3): {closure#2}(), Pembayaran, Penagihan

### Community 6 - "Chat Laporan"
Cohesion: 0.12
Nodes (3): ChatLaporanController, {closure#1}(), LaporanKerja

### Community 7 - "Core Table Migrations"
Cohesion: 0.12
Nodes (4): {closure#1}(), {closure#1}(), {closure#1}(), {closure#1}()

### Community 8 - "Support Table Migrations"
Cohesion: 0.12
Nodes (4): {closure#1}(), {closure#1}(), {closure#1}(), {closure#1}()

### Community 9 - "Frontend Build (Vite)"
Cohesion: 0.16
Nodes (12): devDependencies, axios@^1.6.4, laravel-vite-plugin@^1.0.0, vite@^5.0.0, private, scripts, build, dev (+4 more)

### Community 11 - "Service Providers"
Cohesion: 0.16
Nodes (3): AppServiceProvider, {closure#1}(), BroadcastServiceProvider

### Community 12 - "API Response & Mitra Laporan"
Cohesion: 0.15
Nodes (3): ApiResponse, {closure#1}(), {closure#2}()

### Community 13 - "Auth & Role Middleware"
Cohesion: 0.23
Nodes (4): getUserRole(), AuthWithToken, RedirectIfAuthenticated, RoleMiddleware

### Community 19 - "Route Service Provider"
Cohesion: 0.20
Nodes (3): {closure#1}(), RouteServiceProvider, GET /user()

### Community 20 - "Tests Bootstrap"
Cohesion: 0.24
Nodes (3): CreatesApplication, ExampleTest, TestCase

### Community 25 - "Teknisi Beranda Actions"
Cohesion: 0.22
Nodes (3): formatDuration(), {closure#1}(), TeknisiBerandaController

## Knowledge Gaps
- **62 isolated node(s):** `layouts.app_sneat_admin`, `layouts.app_sneat_admin`, `layouts.app_sneat_admin`, `layouts.app_sneat_admin`, `layouts.app_sneat_admin` (+57 more)
  These have ≤1 connection - possible missing edges. (Counts symbols only; 432 node(s) total have ≤1 connection when file, concept and rationale nodes are included.)
- **145 thin communities (<3 nodes) omitted from report** — run `graphify query` to explore isolated nodes.

## Suggested Questions
_Questions this graph is uniquely positioned to answer:_

- **Why does `ApiResponse` connect `API Response & Mitra Laporan` to `Helpers & Barang Processing`, `Admin Laporan Kerja`, `Beranda & Penagihan Admin`, `Chat Laporan`, `Penagihan Mitra & Telegram`, `Service Providers`, `Laporan Kerja Legacy Copy`, `Teknisi Beranda`, `Telegram Notification Job`, `Biaya`, `Teknisi Laporan Kerja`?**
  _High betweenness centrality (0.025) - this node is a cross-community bridge._
- **What connects `layouts.app_sneat_admin`, `layouts.app_sneat_admin`, `layouts.app_sneat_admin` to the rest of the system?**
  _62 weakly-connected nodes found - possible missing edges._
- **Should `Helpers & Barang Processing` be split into smaller, more focused modules?**
  _Cohesion score 0.05878332194121668 - nodes in this community are weakly interconnected._
- **Why does `Controller` connect `Login` to `Helpers & Barang Processing`, `Mitra Beranda`, `Mitra Laporan Kerja`, `Chat Laporan`, `Penagihan Mitra & Telegram`, `Kendaraan`, `Gaji Detail Default`, `Biaya`, `Pembayaran Mitra & Web Routes`, `Teknisi Beranda Actions`, `Admin Beranda`, `Gaji Staff`, `Item Gaji`, `Penagihan`?**
  _High betweenness centrality (0.017) - this node is a cross-community bridge._
- **Should `Composer Dependencies` be split into smaller, more focused modules?**
  _Cohesion score 0.043478260869565216 - nodes in this community are weakly interconnected._
- **Why does `LaporanKerja` connect `Chat Laporan` to `Gaji & Chat Models`, `Admin Laporan Kerja`, `Beranda & Penagihan Admin`, `Penagihan Mitra & Telegram`, `API Response & Mitra Laporan`, `Laporan Kerja Legacy Copy`, `Teknisi Beranda`, `Teknisi Laporan Kerja`?**
  _High betweenness centrality (0.015) - this node is a cross-community bridge._
- **Should `Gaji & Chat Models` be split into smaller, more focused modules?**
  _Cohesion score 0.14039408866995073 - nodes in this community are weakly interconnected._