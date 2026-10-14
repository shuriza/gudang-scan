# Gudang Scan

Aplikasi inventaris gudang berbasis scan barcode untuk perangkat Android. Dibangun dengan **Laravel 13 + Livewire 4 + NativePHP Mobile**, berjalan offline dengan database SQLite lokal.

## Tangkapan Layar

<p align="center">
  <img src="docs/screenshots/01-login.png" width="24%" alt="Pilih operator + PIN" />
  <img src="docs/screenshots/02-dashboard.png" width="24%" alt="Dashboard Ringkas" />
  <img src="docs/screenshots/03-scan.png" width="24%" alt="Scan barcode" />
  <img src="docs/screenshots/04-produk.png" width="24%" alt="Master produk" />
</p>
<p align="center">
  <img src="docs/screenshots/12-detail-produk.png" width="24%" alt="Detail produk & riwayatnya" />
  <img src="docs/screenshots/07-dokumen.png" width="24%" alt="Dokumen penerimaan/pengeluaran" />
  <img src="docs/screenshots/08-opname.png" width="24%" alt="Opname hitung fisik" />
  <img src="docs/screenshots/10-alert.png" width="24%" alt="Alert & rekomendasi restock" />
</p>
<p align="center">
  <img src="docs/screenshots/05-riwayat.png" width="24%" alt="Riwayat mutasi" />
  <img src="docs/screenshots/09-laporan.png" width="24%" alt="Laporan & kartu stok" />
  <img src="docs/screenshots/06-lokasi.png" width="24%" alt="Lokasi gudang" />
  <img src="docs/screenshots/13-supplier.png" width="24%" alt="Supplier" />
  <img src="docs/screenshots/11-setelan.png" width="24%" alt="Setelan, operator, dan backup" />
</p>

<sub>Semua tangkapan layar diambil dari aplikasi yang berjalan (viewport ponsel 390×844). Lihat `docs/screenshots/` untuk indeks lengkap.</sub>

## Fitur

- **Master produk** dengan barcode, satuan, lokasi, batas stok minimum, dan arsip.
- **Lokasi gudang** (rak/bin) dengan kode unik dan arsip.
- **Supplier** dengan nama, telepon, dan catatan; dipakai pada dokumen penerimaan.
- **Scan** barcode via kamera (plugin scanner), scanner HID/Bluetooth, atau input manual, untuk mutasi masuk/keluar/koreksi.
- **Dokumen** penerimaan dan pengeluaran multi-item dengan nomor otomatis (`RCP-YYYYMMDD-001` / `ISS-YYYYMMDD-001`); draft bisa diedit lewat scan barcode; posting bersifat atomik.
- **Opname** hitung fisik resumable, bisa dibatasi per lokasi dan dipercepat dengan scan barcode; item yang belum dihitung tidak boleh difinalisasi.
- **Alert & restock** stok menipis otomatis (satu alert terbuka per produk) plus rekomendasi restock: ekspor CSV dan buat draft penerimaan sekali klik.
- **Operator & audit trail**: login PIN, peran admin/operator, dan pencatatan operator di setiap mutasi, dokumen, dan opname.
- **Laporan** stok per satuan, stok menipis, kartu stok per produk (stok awal–akhir), rekap dokumen terposting per supplier/tujuan, dan ekspor CSV.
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
