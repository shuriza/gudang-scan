# Gudang Scan

Aplikasi inventaris gudang berbasis scan barcode untuk perangkat Android. Dibangun dengan **Laravel 13 + Livewire 4 + NativePHP Mobile**, berjalan offline dengan database SQLite lokal.

## Tangkapan Layar

Tangkapan layar Gudang Scan dari aplikasi yang berjalan pada viewport ponsel 390 × 844. Klik gambar untuk melihat ukuran penuh.

**Akses & pemindaian**

| Login operator | Dashboard | Scan barcode |
| :---: | :---: | :---: |
| [![Pilih operator dan masukkan PIN](docs/screenshots/01-login.png)](docs/screenshots/01-login.png) | [![Dashboard ringkasan inventaris](docs/screenshots/02-dashboard.png)](docs/screenshots/02-dashboard.png) | [![Layar pemindaian barcode](docs/screenshots/03-scan.png)](docs/screenshots/03-scan.png) |

**Produk & stok**

| Daftar produk | Detail produk | Riwayat mutasi | Peringatan stok |
| :---: | :---: | :---: | :---: |
| [![Daftar master produk](docs/screenshots/04-produk.png)](docs/screenshots/04-produk.png) | [![Detail produk dan riwayatnya](docs/screenshots/12-detail-produk.png)](docs/screenshots/12-detail-produk.png) | [![Riwayat mutasi stok](docs/screenshots/05-riwayat.png)](docs/screenshots/05-riwayat.png) | [![Peringatan stok menipis dan rekomendasi restock](docs/screenshots/10-alert.png)](docs/screenshots/10-alert.png) |

**Operasional gudang**

| Dokumen | Opname | Laporan |
| :---: | :---: | :---: |
| [![Dokumen penerimaan dan pengeluaran](docs/screenshots/07-dokumen.png)](docs/screenshots/07-dokumen.png) | [![Opname hitung fisik](docs/screenshots/08-opname.png)](docs/screenshots/08-opname.png) | [![Laporan inventaris dan kartu stok](docs/screenshots/09-laporan.png)](docs/screenshots/09-laporan.png) |

**Data master & setelan**

| Lokasi | Supplier | Setelan |
| :---: | :---: | :---: |
| [![Daftar lokasi gudang](docs/screenshots/06-lokasi.png)](docs/screenshots/06-lokasi.png) | [![Daftar supplier](docs/screenshots/13-supplier.png)](docs/screenshots/13-supplier.png) | [![Setelan operator dan backup](docs/screenshots/11-setelan.png)](docs/screenshots/11-setelan.png) |

[Lihat indeks tangkapan layar](docs/screenshots/README.md).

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
