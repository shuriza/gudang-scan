# Release Gudang Scan (Android)

## Checklist rilis

1. **Versi** — naikkan `NATIVEPHP_APP_VERSION` (mis. `1.1.0`) dan
   `NATIVEPHP_APP_VERSION_CODE` (integer, selalu naik) di `.env` sebelum build.
2. **Debug mati** — pastikan `APP_DEBUG=false` pada build release.
3. **Signing** — siapkan keystore di luar repository; jangan pernah commit
   keystore atau password. Set `NATIVEPHP_ANDROID_*` sesuai kebutuhan.
4. **Aset** — ikon aplikasi dan splash screen.
5. **Test** — `php artisan test --compact` dan `vendor/bin/pint --test` harus hijau.
6. **Build**:

```bash
npm run build
php artisan native:run android --build=release --no-interaction --no-tty
```

## Checklist Play Store

- [ ] Ikon, feature graphic, dan minimal 2 screenshot.
- [ ] Deskripsi singkat & panjang (Bahasa Indonesia).
- [ ] Kebijakan privasi (aplikasi offline; tidak mengirim data ke server).
- [ ] Data safety: tidak ada pengumpulan data; kamera dipakai hanya untuk scan barcode.
- [ ] Target SDK & min SDK sesuai kebijakan Play terbaru (`config/nativephp.php`).
- [ ] Content rating & kategori (Business/Productivity).
- [ ] AAB release tertandatangan diunggah ke jalur internal → closed → production.

## Catatan

- Aplikasi berjalan offline dengan SQLite lokal. Backup otomatis dibuat saat
  aplikasi dibuka (maksimal sekali per 24 jam) dan dapat dikelola dari Setelan.
- PIN operator default (`1234` admin, `5678` operator) **wajib** diganti
  sebelum distribusi.
