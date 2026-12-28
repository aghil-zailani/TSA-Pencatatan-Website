# Panduan developer

APK Tracker terdiri dari dua repo:

| Repo | Isi | Pengguna |
| --- | --- | --- |
| `TSA-Pencatatan-Website` (repo ini) | Laravel 12: website internal PT TSA dan API untuk aplikasi mobile | Staf PT TSA lewat web, aplikasi mobile lewat API |
| `TSA-Pemeliharaan-Mobile` | Aplikasi Flutter Android | Supervisor Umum dan inspektor perusahaan klien |

Panduan untuk pengguna akhir ada di dokumen terpisah, "Panduan Pengguna APK Tracker".

## Menjalankan secara lokal

Butuh PHP 8.2+, Composer, Node.js, dan MySQL.

1. `composer install` dan `npm install`.
2. Salin `.env.example` menjadi `.env`, isi `DB_*`, lalu jalankan `php artisan key:generate`.
3. `php artisan migrate` untuk membuat tabel.
4. `php artisan storage:link` supaya foto laporan, logo, dan foto bukti bisa diakses.
5. `composer run dev` menjalankan server Laravel, queue, dan Vite sekaligus. Untuk API saja cukup `php artisan serve`.
6. Untuk pengingat kedaluwarsa harian, jalankan `php artisan schedule:work`.

Aplikasi mobile membaca alamat server dari `LOCAL_SERVER` di `.env` repo mobile. Emulator Android bisa memakai alamat LAN laptop atau tunnel HTTPS.

### Ganti akun cepat (khusus develop)

Supaya tidak bolak-balik login saat menguji, build debug aplikasi mobile punya tombol "Ganti akun (dev)". Tombol itu memanggil `GET /api/dev/akun` dan `POST /api/dev/masuk-sebagai/{id}`.

- Rute ini hanya terdaftar bila `APP_ENV` bernilai `local` (atau `testing`) dan `DEV_MASUK_KUNCI` terisi.
- Setiap permintaan wajib membawa header `X-Dev-Kunci` yang sama dengan `DEV_MASUK_KUNCI`. Server lokal bisa terbuka ke publik lewat tunnel, jadi kunci ini tetap perlu.
- Isi `DEV_MASUK_KUNCI` dengan nilai acak yang sama di `.env` backend dan `.env` mobile. Jangan isi di server produksi.
- Hanya akun Supervisor Umum dan inspektor yang bisa dimasuki.

## Tes

- `composer test` menjalankan semua tes PHPUnit.
- `php artisan test tests/Feature/PemeliharaanTest.php` menjalankan satu file.
- Tes memakai SQLite in-memory, jadi PHP perlu ekstensi `pdo_sqlite`.

Tes alur mobile ada di `MobileApiTest`, `SupervisorUmumInspectorApiTest`, dan `PemeliharaanTest`.

## Peran dan pemisahan data

| Peran (`users.role`) | Masuk lewat | Data yang terlihat |
| --- | --- | --- |
| `supervisor`, `staff_gudang` | Web, `/login` | Data PT TSA (`supervisor_umum_id` null), ditambah tiket pemeliharaan klien jalur TSA untuk `supervisor` |
| `supervisor_umum` | Mobile, `/api/login-android` | Data perusahaannya sendiri |
| `inspektor` | Mobile, `/api/login-android` | Data perusahaan Supervisor Umum yang membuat akunnya, atau data PT TSA bila tanpa perusahaan |

Satu perusahaan klien = satu akun `supervisor_umum`. Identitas perusahaan (nama, alamat, logo) tersimpan di baris user itu. `User::perusahaanId()` mengembalikan id perusahaan untuk user mana pun.

Pemisahan data dipasang di model lewat trait `App\Models\Concerns\MilikPerusahaan`:

- `Barang` disaring dengan `supervisor_umum_id = auth()->user()->perusahaanId()`.
- `QrCode`, `LaporanAPK`, `Notifikasi`, dan `TiketPemeliharaan` disaring lewat relasi `barang`.
- Tanpa user login (console, seeder, scheduler), tidak ada saringan.

Kode yang memang perlu melihat data lintas perusahaan harus memanggil `withoutGlobalScope('perusahaan')` secara eksplisit. Contohnya halaman web tiket TSA.

Aplikasi mobile login dengan email. `username` hanya nama tampilan (misalnya nama inspektor di laporan); saat daftar tanpa username, `User::usernameDariEmail()` membuatnya dari email. Aturan username dan password ada di `User::USERNAME_RULES` dan `User::PASSWORD_RULES` (minimal 8 karakter, dengan konfirmasi).

## Alur utama

1. **Pendaftaran:** `POST /api/register` membuat akun `supervisor_umum` beserta identitas perusahaannya.
2. **Barang dan QR:** Supervisor Umum menambah barang. Backend membuat ID barang (`SU{id}-APAR-0001`) dan satu QR per unit (`…-001`, `…-002`).
3. **Inspeksi:** inspektor memindai QR. `GET /api/barang/{qr}` mengembalikan `inspection_status.is_due`. Unit jatuh tempo bila belum pernah diinspeksi, laporan terakhir lewat 6 bulan, laporan terakhir ditolak, atau pemeliharaannya baru selesai.
4. **Validasi:** Supervisor Umum menerima atau menolak laporan lewat `POST /api/supervisor-umum/laporan/{id}/validasi`.
5. **Pemeliharaan:** laporan diterima dengan tindakan Isi Ulang, Ganti, Repair, atau Broken membuat unit "Perlu tindakan" (`LaporanAPK::perluPengajuan()`). Supervisor Umum lalu mengajukan tiketnya sendiri dan memilih Mandiri atau TSA. Lihat [ADR 0001](adr/0001-tiket-pemeliharaan-per-unit.md) untuk status, jalur Mandiri dan TSA, dan alasannya, serta [ADR 0002](adr/0002-penarikan-tiket-tsa-butuh-persetujuan.md) untuk aturan memindahkan tiket antara Mandiri dan TSA.

## Letak kode

| Area | Lokasi |
| --- | --- |
| API mobile umum (barang, laporan, notifikasi, user) | `app/Http/Controllers/Api/` |
| API khusus Supervisor Umum | `app/Http/Controllers/Api/SupervisorUmum/` |
| Login dan register mobile | `app/Http/Controllers/Api/Auth/` |
| Halaman web supervisor TSA, termasuk tiket klien | `app/Http/Controllers/Supervisor/` dan `resources/views/supervisor/` |
| Model dan aturan domain | `app/Models/`, terutama `Barang`, `QrCode`, `LaporanAPK`, `TiketPemeliharaan`, `User` |
| Middleware peran dan satu sesi web | `app/Http/Middleware/` |
| Rute | `routes/api.php`, `routes/web.php`, perintah terjadwal di `routes/console.php` |

## Dokumen lain

- [API untuk Postman](api-postman.md): semua endpoint, field, dan aturan validasi.
- [Sitemap](sitemap.md): halaman web per peran.
- [ADR](adr/README.md): alasan keputusan arsitektur.
- Repo mobile: `docs/README.md` berisi cara menjalankan aplikasi, struktur proyek, dan alur layar.
