# 0002. Penarikan tiket TSA yang sudah dijadwalkan butuh persetujuan TSA

Status: Diterima (2026-12-08). Menggantikan aturan pengubahan pengerjaan di [0001](0001-tiket-pemeliharaan-per-unit.md).

## Context

ADR 0001 membolehkan Supervisor Umum memindahkan tiket antara Mandiri dan TSA kapan saja selama TSA belum mulai mengerjakan. Akibatnya, Supervisor Umum bisa menarik tiket yang sudah dijadwalkan TSA tanpa sepengetahuan TSA, padahal TSA mungkin sudah menyiapkan teknisi atau suku cadang.

Arah sebaliknya juga tidak mencatat apa pun. Pengguna menjelaskan bahwa isi ulang mandiri seharusnya aman. Tiket diserahkan ke TSA justru karena ada yang tidak aman, dan TSA perlu tahu alasannya.

## Decision

- **Mandiri → TSA:** boleh selama tiket `Dikerjakan mandiri`, dengan alasan wajib. Alasan disimpan di `alasan_ke_tsa` dan tampil di halaman web TSA.
- **TSA → Mandiri secara langsung:** hanya selama tiket `Menunggu TSA`, karena TSA belum menjadwalkan.
- **TSA → Mandiri setelah `Dijadwalkan`:** Supervisor Umum mengirim permintaan pembatalan dengan alasan (`permintaan_batal`, `permintaan_batal_at`).
  - Bila supervisor TSA menyetujui di web, tiket pindah ke `Dikerjakan mandiri`.
  - Bila menolak, supervisor TSA wajib menulis catatan (`catatan_tolak_batal`). Tiket tetap dijadwalkan, dan Supervisor Umum boleh mengajukan lagi.
  - Selama permintaan belum dijawab, TSA tidak bisa memulai tiket itu.
- **Setelah TSA mulai (`Dikerjakan`):** pengerjaan tidak bisa dipindahkan lagi.

## Alternatives Considered

### Tetap bebas berpindah sampai TSA mulai (aturan 0001)

- Pros: paling sederhana bagi Supervisor Umum.
- Cons: jadwal dan persiapan TSA bisa dibatalkan sepihak tanpa pemberitahuan.
- Rejected: pengguna ingin penarikan tiket yang sudah dijadwalkan disetujui TSA.

### Selalu minta persetujuan TSA, termasuk sebelum dijadwalkan

- Pros: TSA selalu tahu setiap penarikan.
- Cons: menambah langkah untuk tiket yang belum disentuh TSA sama sekali.
- Rejected: sebelum ada jadwal, TSA belum menanggung apa pun.

### Tiket TSA tidak bisa ditarik sama sekali

- Pros: tidak perlu alur persetujuan.
- Cons: klien terkunci pada TSA meski punya alasan kuat untuk mengerjakan sendiri.
- Rejected: terlalu kaku.

### Alasan Mandiri → TSA opsional

- Pros: lebih cepat diisi.
- Cons: TSA tidak tahu kenapa pekerjaan dialihkan, misalnya tabung bocor yang tidak aman diisi sendiri.
- Rejected: pengguna memilih alasan wajib.

## Consequences

- Tabel `tiket_pemeliharaan` mendapat kolom `alasan_ke_tsa`, `permintaan_batal`, `permintaan_batal_at`, dan `catatan_tolak_batal`.
- API: `PUT /supervisor-umum/pemeliharaan/{id}/pengerjaan` menolak tiket `Dijadwalkan` dengan 422, dan endpoint baru `POST /supervisor-umum/pemeliharaan/{id}/batal` menangani permintaan pembatalan. Respons tiket menambah `bisa_ajukan_pembatalan`.
- Web TSA punya aksi Setujui Batal dan Tolak Batal, dan memblokir Mulai selama permintaan menunggu.
- Supervisor Umum mendapat notifikasi saat permintaan disetujui atau ditolak. TSA belum punya notifikasi sendiri; permintaan hanya terlihat sebagai badge di halaman tiket web.
