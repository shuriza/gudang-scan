# Gudang Scan

## Operator

0. Pilih nama operator, lalu masukkan PIN. Operator awal: admin `1234`, operator `5678` — ganti segera di menu **Setelan**.
1. Buka tab **Ringkas** untuk melihat stok menipis, mutasi hari ini, dan lokasi.
2. Gunakan **Scan** untuk mutasi satuan. Produk arsip harus diaktifkan dulu. Scanner HID/Bluetooth yang terhubung langsung mengirim barcode tanpa mengetik manual.
3. Gunakan **Dokumen** untuk penerimaan atau pengeluaran multi-item. Pilih supplier untuk penerimaan (kelola di menu **Supplier**). Draft dapat diubah: scan barcode untuk menambah item, ubah jumlah, atau hapus item. Posting bersifat atomik.
4. Gunakan **Opname** untuk hitung fisik. Pilih satu lokasi untuk opname sebagian. Saat sesi draft, pindai barcode produk untuk menambah hitungan satu per satu. Item yang belum dihitung tidak boleh difinalisasi.
5. Gunakan **Laporan** untuk melihat stok menipis, kartu stok per produk, rekap dokumen terposting per supplier/tujuan, dan mengunduh CSV.
6. Gunakan **Alert** untuk melihat stok menipis, rekomendasi restock, dan membuat draft penerimaan otomatis (target dua kali batas minimum).
7. Gunakan **Setelan** untuk backup, restore, mengelola operator, serta impor/ekspor master data. Restore menolak file dengan checksum rusak.

Setiap mutasi, dokumen, dan opname mencatat operator yang mengerjakannya. Peran **admin** dapat mengelola master produk, lokasi, dan setelan; peran **operator** hanya dapat melakukan scan, dokumen, dan opname.

## Developer

```bash
php artisan migrate --force
php artisan db:seed --force
php artisan test --compact
php artisan native:run android --build=debug --no-interaction --no-tty
```

Release Android:

```bash
php artisan native:run android --build=release --no-interaction --no-tty
```

Signing key tidak boleh masuk repository. Naikkan `NATIVEPHP_APP_VERSION` dan `NATIVEPHP_APP_VERSION_CODE` sebelum rilis.
