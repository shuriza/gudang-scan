# Roadmap Gudang Scan

Aplikasi inventaris gudang berbasis **Laravel 13 + Livewire 4 + NativePHP Mobile (Android)** dengan database SQLite offline untuk satu perangkat.

Status saat ini: master produk + arsip, lokasi gudang, scan barcode, mutasi stok atomik, dokumen penerimaan/pengeluaran, opname resumable, alert stok menipis, laporan + ekspor CSV, serta backup/restore berchecksum.

## Temuan audit

| # | Temuan | Dampak |
|---|--------|--------|
| 1 | `InventoryDocumentService::post()/cancel()` menulis stok & mutasi tanpa memanggil `StockAlertService::sync()` | Alert stok menipis bisa basi |
| 2 | Middleware `EnsureDatabaseSeeded` auto-seed data demo saat tabel produk kosong | Produksi bisa diam-diam terisi data contoh |
| 3 | Tanpa auth & tanpa pencatatan operator | Tidak ada jejak audit siapa melakukan mutasi |
| 4 | `stock_opnames.location_id` ada tapi tidak pernah diisi | Opname selalu mencakup semua produk |
| 5 | Ekspor laporan memuat semua movement ke memori; opname membuat item untuk semua produk | Melambat / kehabisan memori pada data besar |
| 6 | Nomor dokumen/opname diinput manual; draft tidak bisa diedit/dihapus | Rentan error duplikat, draft salah tak bisa diperbaiki |
| 7 | Backup hanya manual dan hanya "restore terakhir" | Risiko kehilangan data |
| 8 | Scanner hanya kamera, belum mendukung HID/Bluetooth atau scan-ke-dokumen | Entry dokumen tidak efisien |
| 9 | Tidak ada CI atau static analysis | Regresi mudah lolos |
| 10 | `config('app.version')` tidak ada di `config/app.php`; `APP_LOCALE=en` padahal UI Indonesia | Kosmetik tapi menyesatkan |

## Fase

### Fase 0 — Perbaikan cepat & fondasi mutu (selesai)
- Sinkronkan alert stok pada `post()` dan `cancel()` dokumen; tambah test regresi.
- Batasi `EnsureDatabaseSeeded` ke `local`/`testing`.
- Saran nomor dokumen otomatis (`RCP-YYYYMMDD-001` / `ISS-...`) dan validasi duplikat yang ramah.
- Rapikan `APP_LOCALE`, tampilan versi, dan `README.md`.
- Tambah CI: `pint --test`, `php artisan test`, dan (opsional) PHPStan.

Kriteria selesai: CI hijau, alert konsisten di semua jalur mutasi, seed tidak lagi otomatis di produksi.

### Fase 1 — Audit trail & multi-operator (selesai)
- Autentikasi operator ringan (PIN) memakai tabel `users`; tambah `user_id` ke `stock_movements`, `inventory_documents`, `stock_opnames`.
- Tampilkan nama operator di riwayat & detail dokumen.
- Peran sederhana: operator vs admin.

Kriteria selesai: setiap mutasi punya atribusi operator; uji otorisasi per peran.

### Fase 2 — Penyempurnaan operasional (selesai)
- Opname per lokasi (isi `location_id`, filter item, opname sebagian).
- Dokumen: edit/hapus draft, kelola item, alur scan-langsung-ke-dokumen.
- Dukungan scanner HID/Bluetooth selain kamera (event `barcode-scanned`).
- Batasi ekspor & query berat (streaming/chunk, filter wajib, atau queue).

Kriteria selesai: opname per lokasi berfungsi; entry dokumen bisa lewat scan.

### Fase 3 — Ketahanan data & backup (selesai)
- Halaman daftar backup: lihat, hapus, restore dari file pilihan, backup otomatis berkala.
- Impor/ekspor master data (produk & lokasi) via CSV.
- Verifikasi integritas DB (`PRAGMA integrity_check`) setelah restore.

Kriteria selesai: restore dapat dipilih & terverifikasi; impor master data jalan.

### Fase 4 — Rilis Play Store (dokumentasi selesai; build & signing menunggu perangkat)
- Signing key (di luar repo), naikkan `NATIVEPHP_APP_VERSION`/`VERSION_CODE`, ikon & splash, privacy policy.
- Crash reporting & log produksi, matikan `APP_DEBUG` di build release.
- Uji perangkat: min SDK, orientasi, izin kamera, alur scan & backup.

Kriteria selesai: AAB release tertandatangan dan lolos uji perangkat.

### Fase 5 — Opsional / jangka panjang (sebagian)
- ~~Laporan periodik kartu stok (stok awal–akhir)~~ (selesai).
- ~~Notifikasi/rekomendasi restock (target 2x minimum, ekspor CSV, draft penerimaan otomatis)~~ (selesai).
- ~~Kelola supplier (CRUD + arsip, dipakai dokumen penerimaan)~~ (selesai).
- ~~Rekap dokumen per supplier & per tujuan pengeluaran (halaman Laporan + CSV)~~ (selesai).
- Multi-gudang (`warehouse_id`) — ditunda (butuh keputusan produk).
- Sinkronisasi multi-perangkat/server (butuh desain konflik & backend) — ditunda.

## Keputusan terbuka
- Prioritas 2-4 minggu ke depan (disarankan Fase 0).
- Arah jangka panjang: tetap offline satu perangkat, atau multi-perangkat dengan server/sinkronisasi.

## Keputusan tercatat
- **Arah jangka panjang (2026-10-04): tetap offline satu perangkat** untuk saat ini. Multi-gudang dan sinkronisasi multi-perangkat (Fase 5) ditunda karena butuh backend dan desain resolusi konflik; SQLite offline tidak mendukungnya tanpa itu. Tabel `locations` sudah cukup untuk memodelkan rak/bin dalam satu gudang.
