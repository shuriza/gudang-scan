# Audit & Pengujian Gudang Scan

Tanggal: 2026-10-04. Cakupan: seluruh kode aplikasi (Laravel 13 + Livewire 4 + NativePHP Mobile).

## Ringkasan

| Tingkat | Jumlah | Status |
|---------|--------|--------|
| Kritis | 1 | Diperbaiki |
| Tinggi | 1 | Diperbaiki |
| Sedang | 2 | Diperbaiki |
| Rendah | 4 | 2 diperbaiki, 2 dicatat |

Hasil akhir: `pint --test` lulus, PHPStan level 5 lulus, `composer audit` bersih,
**76 test / 230 assertion** lulus.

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

### 2. Tinggi — Backup otomatis berhenti setelah sekali jalan (DIPERBAIKI)
`autoBackupIfDue()` memakai `now()->diffInHours($last)` yang bernilai **negatif**
di Carbon 3 (arah terbalik). Akibatnya `-72 < 24` bernilai true dan backup
dianggap belum waktunya, sehingga backup otomatis hanya berjalan sekali lalu
tidak pernah lagi. Diperbaiki memakai `Carbon::parse($last)->diffInHours(now(), true)`.

Regression test: `AutoBackupTest` (berjalan lalu dilewati dalam 24 jam; berjalan
lagi setelah dua hari).

### 3. Sedang — Kerentanan dependency `league/commonmark` (DIPERBAIKI)
`composer audit` melaporkan 2 advisory (1 high: quadratic-time DoS pada tabel
GFM; 1 medium: bypass DisallowedRawHtml) pada versi 2.10.1. Diperbarui ke versi
patched (2.10.3). `composer audit` kini bersih.

### 4. Sedang — Rollback migrasi `users` pada SQLite (DIPERBAIKI)
`dropColumn` yang dikombinasikan dengan index pada SQLite dapat meninggalkan
tabel dalam kondisi rusak (`error in index users_role_index after drop
column`). Index `role` dihapus dari migrasi; kolom `pin`/`role` kini aman
di-rollback. Untuk instalasi lama yang terkena, tabel `users` perlu dibangun
ulang (lihat riwayat perbaikan).

### 5. Rendah — Anotasi tipe Eloquent (DIPERBAIKI)
PHPStan level 5 menemukan 15 masalah, mayoritas properti/relasi Eloquent tanpa
anotasi tipe. Ditambahkan `@property` pada model dan generic `@return` pada
relasi. PHPStan kini 0 error. Ditambahkan `phpstan.neon` + langkah PHPStan di CI.

### 6. Rendah — Impor CSV tidak menyimpan operator (DICATAT)
`MasterDataService::import()` mengubah nama/satuan/min_stock produk tanpa
jejak mutasi. Saat ini hanya field master (bukan stok) yang berubah untuk
produk lama; stok berjalan tidak ditimpa. Bila kelak field stok ikut diimpor,
tambahkan pencatatan mutasi bertanda operator.

### 7. Rendah — `EnsureDatabaseSeeded` melakukan backup otomatis (DICATAT)
Backup otomatis berjalan pada request pertama (termasuk sebelum login). Ini
disengaja (backup best-effort), namun berarti request tamu pun memicu I/O
disk satu kali per 24 jam.

### 8. Rendah — `APP_DEBUG=true` pada `.env` lokal (DICATAT)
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

76 test, mencakup: mutasi stok (delta bertanda, stok negatif, produk arsip,
jenis tak dikenal), dokumen (posting atomik, pembatalan, kelola draft, HID),
opname (per lokasi, item belum dihitung), alert (buat/selesai), autentikasi &
otorisasi (login PIN, admin vs operator, eskalasi hak akses), audit trail,
backup (checksum, integritas, daftar/hapus, otomatis berkala), master data
(impor/ekspor), kartu stok, dan riwayat/filter.

## Rekomendasi lanjutan (opsional)

- Naikkan level PHPStan secara bertahap (6+) seiring bertambahnya anotasi.
- Aktifkan `composer audit` di CI sebagai gerbang.
- Bila field stok kelak ikut diimpor, catat mutasi bertanda operator.
