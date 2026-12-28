# TSA Pencatatan Website

Backend APK Tracker: website internal PT Tunas Siak Anugrah dan API untuk aplikasi mobile `TSA-Pemeliharaan-Mobile`. Dibangun dengan Laravel 12.

Website dipakai staf PT TSA (supervisor dan staff gudang) untuk stok, pengajuan barang, validasi, dan tiket pemeliharaan klien. API dipakai perusahaan klien (Supervisor Umum dan inspektor) untuk mengelola barang, menginspeksi APAR dan Hydrant lewat QR, dan mengatur pemeliharaan. Data tiap perusahaan terpisah.

## Mulai cepat

```bash
composer install
npm install
cp .env.example .env   # isi DB_*
php artisan key:generate
php artisan migrate
php artisan storage:link
composer run dev
```

Jalankan tes dengan `composer test`.

## Dokumentasi

Mulai dari [docs/README.md](docs/README.md). Untuk developer baru, baca [Panduan developer](docs/developer-guide.md).
