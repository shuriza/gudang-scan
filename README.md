# Gudang Scan

Aplikasi inventaris gudang berbasis scan barcode untuk perangkat Android. Dibangun dengan **Laravel 13 + Livewire 4 + NativePHP Mobile**, berjalan offline dengan database SQLite lokal.

## Fitur

- **Master produk** dengan barcode, satuan, lokasi, batas stok minimum, dan arsip.
- **Lokasi gudang** (rak/bin) dengan kode unik dan arsip.
- **Scan** barcode via kamera (plugin scanner), scanner HID/Bluetooth, atau input manual, untuk mutasi masuk/keluar/koreksi.
- **Dokumen** penerimaan dan pengeluaran multi-item dengan nomor otomatis (`RCP-YYYYMMDD-001` / `ISS-YYYYMMDD-001`); draft bisa diedit lewat scan barcode; posting bersifat atomik.
- **Opname** hitung fisik resumable, bisa dibatasi per lokasi dan dipercepat dengan scan barcode; item yang belum dihitung tidak boleh difinalisasi.
- **Alert & restock** stok menipis otomatis (satu alert terbuka per produk) plus rekomendasi restock: ekspor CSV dan buat draft penerimaan sekali klik.
- **Operator & audit trail**: login PIN, peran admin/operator, dan pencatatan operator di setiap mutasi, dokumen, dan opname.
- **Laporan** stok per satuan, stok menipis, kartu stok per produk (stok awal–akhir), dan ekspor mutasi CSV.
- **Backup & restore** SQLite dengan verifikasi checksum SHA-256, daftar backup, backup otomatis berkala, dan impor/ekspor master data CSV.

Semua mutasi stok bersifat atomik (row lock di dalam transaksi) sehingga aman dari lost update. Lihat `docs/OPERATIONS.md` untuk alur operator, `docs/RELEASE.md` untuk rilis Android, dan `docs/ROADMAP.md` untuk rencana pengembangan.

## Persyaratan

- PHP 8.3+
- Composer
- Node.js & npm
- (Untuk build Android) Android SDK + NativePHP

## Setup

```bash
composer setup
```

Atau manual:

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --force
npm install && npm run build
```

## Menjalankan

Saat pertama dibuka, aplikasi meminta PIN operator. Data contoh membuat dua akun: admin `1234` dan operator `5678` — ganti segera dari menu Setelan.

Pengembangan web (browser):

```bash
composer run dev
```

Aplikasi native Android:

```bash
php artisan native:run android --build=debug --no-interaction --no-tty
```

## Testing

```bash
php artisan test --compact
```

## Rilis Android

```bash
php artisan native:run android --build=release --no-interaction --no-tty
```

Signing key tidak boleh masuk repository. Naikkan `NATIVEPHP_APP_VERSION` dan `NATIVEPHP_APP_VERSION_CODE` sebelum rilis.

## Lisensi

MIT.
