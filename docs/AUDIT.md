# Audit & Pengujian Gudang Scan

Tanggal: 2026-10-04. Cakupan: seluruh kode aplikasi (Laravel 13 + Livewire 4 + NativePHP Mobile).

## Ringkasan

| Tingkat | Jumlah | Status |
|---------|--------|--------|
| Kritis | 1 | Diperbaiki |
| Tinggi | 0 | — |
| Sedang | 1 | Diperbaiki (migrasi) |
| Rendah | 3 | 1 diperbaiki, 2 dicatat |

Hasil akhir: `pint --test` lulus, **74 test / 225 assertion** lulus.

## Temuan

### 1. Kritis — Eskalasi hak akses melalui komponen Setelan (DIPERBAIKI)
Middleware route **tidak ditegakkan pada request update Livewire**. Livewire
memakai allowlist `PersistentMiddleware` yang hanya memuat `Authenticate`,
`Authorize`, `SubstituteBindings`, dan beberapa bawaan lain — middleware
kustom `admin` tidak termasuk. Akibatnya operator yang sudah login dapat
memanggil aksi komponen `settings` (menambah admin, menghapus operator,
restore backup) walau route `/settings` diberi `->middleware('admin')`.

Perbaikan: otorisasi dijalankan di lifecycle komponen
(`booted()` → `$this->authorize('manage-master')`) sehingga berlaku pada
setiap request, termasuk update. Komponen `products` dan `locations` sudah
aman karena memakai `authorize()` per aksi.

Regression test: `test_operator_cannot_escalate_privileges_via_settings`,
`test_operator_cannot_delete_operators_via_settings`.

### 2. Sedang — Rollback migrasi `users` pada SQLite (DIPERBAIKI)
`dropColumn` yang dikombinasikan dengan index pada SQLite dapat meninggalkan
tabel dalam kondisi rusak (`error in index users_role_index after drop
column`). Index `role` dihapus dari migrasi; kolom `pin`/`role` kini aman
di-rollback. Untuk instalasi lama yang terkena, tabel `users` perlu dibangun
ulang (lihat riwayat perbaikan).

### 3. Rendah — Impor CSV tidak menyimpan operator (DICATAT)
`MasterDataService::import()` mengubah nama/satuan/min_stock produk tanpa
jejak mutasi. Saat ini hanya field master (bukan stok) yang berubah untuk
produk lama; stok berjalan tidak ditimpa. Bila kelak field stok ikut diimpor,
tambahkan pencatatan mutasi bertanda operator.

### 4. Rendah — `EnsureDatabaseSeeded` melakukan backup otomatis (DICATAT)
Backup otomatis berjalan pada request pertama (termasuk sebelum login). Ini
disengaja (backup best-effort), namun berarti request tamu pun memicu I/O
disk satu kali per 24 jam.

### 5. Rendah — `APP_DEBUG=true` pada `.env` lokal (DICATAT)
`.env` tidak masuk repository dan tidak dikirim ke produksi. Checklist rilis
(`docs/RELEASE.md`) sudah mewajibkan `APP_DEBUG=false` pada build release.

## Yang diperiksa dan dinyatakan aman

- **Injeksi SQL**: tidak ada input pengguna yang masuk ke `raw` SQL. Satu-
  satunya `orderByRaw` memakai ekspresi kolom tetap.
- **Fungsi berbahaya**: tidak ada `eval`, `unserialize`, `shell_exec`, dsb.
- **Path traversal backup**: `restore`/`delete` memvalidasi `basename` dan
  prefix direktori (`BackupService::isManaged`).
- **Mass assignment**: seluruh model memakai `$fillable` eksplisit.
- **Atomicitas stok**: `StockService` mengunci baris produk dalam transaksi;
  kegagalan tidak menyisakan perubahan (diuji).
- **Integritas restore**: `PRAGMA integrity_check` setelah restore.
- **Route caching**: `php artisan route:cache` berhasil (tidak ada Closure
  yang tidak dapat diserialisasi).
- **Config caching**: `php artisan config:cache` berhasil.
- **PIN**: disimpan ter-hash; `email`/`password` nullable agar operator cukup PIN.
- **Rahasia**: `.env` dan `*.key` masuk `.gitignore`; keystore Android wajib
  di luar repo (didokumentasikan).

## Cakupan pengujian

74 test, mencakup: mutasi stok (delta bertanda, stok negatif, produk arsip,
jenis tak dikenal), dokumen (posting atomik, pembatalan, kelola draft, HID),
opname (per lokasi, item belum dihitung), alert (buat/selesai), autentikasi &
otorisasi (login PIN, admin vs operator, eskalasi hak akses), audit trail,
backup (checksum, integritas, daftar/hapus), master data (impor/ekspor),
kartu stok, dan riwayat/filter.

## Rekomendasi lanjutan (opsional)

- Aktifkan PHPStan/Larastan level 5+ di CI untuk menangkap regresi tipe.
- Tambahkan test umur backup otomatis (`autoBackupIfDue`) dengan waktu yang
  dimanipulasi.
- Bila field stok kelak ikut diimpor, catat mutasi bertanda operator.
