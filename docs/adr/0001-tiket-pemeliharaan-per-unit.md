# 0001. Tiket pemeliharaan per unit, dikerjakan Mandiri atau oleh TSA

Status: Diterima (2026-12-08). Aturan pengubahan pengerjaan Mandiri/TSA digantikan oleh [0002](0002-penarikan-tiket-tsa-butuh-persetujuan.md).

## Context

Inspektor bisa melaporkan unit yang perlu isi ulang, ganti, atau perbaikan. Sebelumnya laporan itu hanya dicatat. Tidak ada catatan siapa yang mengerjakan, kapan selesai, atau kapan isi APAR kedaluwarsa. Laporan berikutnya untuk unit yang sama juga bisa masuk sebelum pekerjaannya selesai.

Kondisi (`baik`, `korosif`, `rusak`) tersimpan di `barang`, padahal satu barang bisa punya beberapa unit (QR) dengan kondisi berbeda.

Di lapangan, perusahaan klien sering mengisi ulang APAR sendiri. PT TSA juga menawarkan jasa isi ulang. Keputusan siapa yang mengerjakan ada di Supervisor Umum, per pekerjaan.

## Decision

- Tabel baru `tiket_pemeliharaan` mencatat satu pekerjaan untuk satu unit (`id_qr`), dengan `jenis` `Isi Ulang`, `Ganti`, atau `Perbaikan`. Satu unit hanya boleh punya satu tiket terbuka.
- Tiket dibuat otomatis saat Supervisor Umum menerima laporan dengan tindakan `Isi Ulang`, `Ganti`, `Repair`, atau `Broken`. Tiket juga bisa diajukan manual dari detail unit.
- Setiap tiket punya `pengerjaan` `Mandiri` atau `TSA`, dipilih saat laporan diterima. Pilihan bisa diubah selama TSA belum mulai (`Menunggu TSA`, `Dijadwalkan`, `Dikerjakan mandiri`).
- Jalur Mandiri: Supervisor Umum menandai selesai dengan foto bukti, dan tiket langsung `Selesai`.
- Jalur TSA: supervisor TSA menjadwalkan, mengerjakan, dan menyelesaikan di web. Tiket lalu `Menunggu konfirmasi` sampai Supervisor Umum mengonfirmasi. Komplain mengembalikan tiket ke `Dikerjakan`.
- Unit dengan tiket terbuka tidak bisa diinspeksi: `is_due` bernilai `false` dan laporan baru ditolak 422. Setelah tiket selesai, unit wajib diinspeksi ulang.
- Kondisi disimpan per unit di `qr_codes.kondisi`. Nilai `null` berarti unit mengikuti kondisi barangnya. Kondisi barang adalah kondisi terburuk dari unit-unitnya.
- Isi Ulang wajib mencatat `tanggal_isi_ulang` dan `tanggal_kedaluwarsa` di tiket dan di unit. Pengingat dikirim 30 hari sebelum kedaluwarsa, sekali per tanggal kedaluwarsa (`pengingat_kedaluwarsa_at`).
- Pada `Ganti`, nomor QR tidak berubah. Stiker dipindahkan ke unit baru supaya riwayat inspeksi tetap tersambung.

## Alternatives Considered

### Semua tiket dikerjakan PT TSA

- Pros: satu alur saja, dan semua pekerjaan tercatat oleh pihak yang sama.
- Cons: tidak sesuai kenyataan. Klien sering mengisi ulang APAR sendiri atau lewat vendor lain.
- Rejected: pengguna memutuskan pilihan Mandiri atau TSA per tiket.

### Status pemeliharaan disimpan langsung di unit, tanpa tabel tiket

- Pros: lebih sedikit tabel dan relasi.
- Cons: tidak ada riwayat pekerjaan, jadwal, foto bukti, atau komplain. Pekerjaan berikutnya menimpa yang sebelumnya.
- Rejected: Supervisor Umum dan TSA perlu riwayat per pekerjaan.

### Kondisi tetap per barang

- Pros: tidak ada perubahan skema untuk kondisi.
- Cons: satu unit rusak membuat semua unit dalam barang itu tampak rusak, dan tiket selesai tidak bisa mengembalikan satu unit saja ke `baik`.
- Rejected: tiket bekerja per unit, jadi kondisinya juga harus per unit.

### Nomor QR baru saat unit diganti

- Pros: unit baru punya identitas sendiri.
- Cons: harus mencetak stiker baru, dan riwayat inspeksi unit lama terputus dari lokasinya.
- Rejected: pengguna memilih QR tetap.

## Consequences

- Semua query tiket di API memakai global scope `perusahaan` lewat relasi `barang`. Halaman web TSA (`/supervisor/tiket-pemeliharaan`) sengaja memakai `withoutGlobalScope('perusahaan')` dan hanya menampilkan tiket jalur TSA.
- Mengubah kondisi barang dari form barang mengosongkan `qr_codes.kondisi` semua unitnya, sehingga semua unit kembali mengikuti barang.
- Ringkasan dashboard dan daftar inventaris menghitung kondisi per unit, bukan per barang.
- Pengingat kedaluwarsa butuh scheduler (`php artisan schedule:work` atau cron) untuk perintah `pemeliharaan:pengingat-kedaluwarsa`. Tanpa scheduler, pengingat hanya dibuat saat aplikasi memanggil `POST /api/notifikasi/generate`.
- Biaya pekerjaan dan menonaktifkan satu unit belum didukung. Pengguna menundanya.
