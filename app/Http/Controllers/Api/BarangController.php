<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Barang;
use App\Models\LaporanAPK;
use App\Models\QrCode;
use App\Models\TiketPemeliharaan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/** Data barang perusahaan untuk dashboard, inventaris, dan scan QR. */
class BarangController extends Controller
{
    /** Bulan antar inspeksi sebelum barang wajib diinspeksi lagi. */
    private const INTERVAL_INSPEKSI_BULAN = 6;

    /** Inventaris: setiap QR (unit) APAR/HYDRANT beserta barangnya. */
    public function index(): JsonResponse
    {
        $inventory = Barang::query()
            ->inspeksi()
            ->join('qr_codes', 'qr_codes.id_barang', '=', 'barangs.id_barang')
            ->orderBy('barangs.nama_barang')
            ->orderBy('qr_codes.nomor_identifikasi')
            ->get([
                'qr_codes.id_qr_code',
                'qr_codes.nomor_identifikasi',
                'qr_codes.qr_code_path',
                'qr_codes.tanggal_pembuatan',
                'qr_codes.kondisi as kondisi_unit',
                'qr_codes.tanggal_kedaluwarsa',
                'barangs.id_barang',
                'barangs.nama_barang',
                'barangs.tipe_barang',
                'barangs.tipe_barang_kategori',
                'barangs.jenis_barang',
                'barangs.media',
                'barangs.kondisi',
                'barangs.lokasi',
                'barangs.merek_barang',
                'barangs.ukuran_barang',
                'barangs.berat_barang',
                'barangs.satuan',
                'barangs.status',
            ]);

        $tiketTerbuka = TiketPemeliharaan::terbuka()
            ->whereIn('id_qr', $inventory->pluck('nomor_identifikasi'))
            ->get()
            ->keyBy('id_qr');
        $perluPengajuan = LaporanAPK::perluPengajuan($inventory->pluck('nomor_identifikasi')->all());

        $inventory->each(function (Barang $item) use ($tiketTerbuka, $perluPengajuan) {
            $tiket = $tiketTerbuka->get($item->nomor_identifikasi);
            $pengajuan = $tiket ? null : $perluPengajuan->get($item->nomor_identifikasi);
            $item->tipe_barang_kategori = $item->kategoriInspeksi();
            $item->qr_code_url = storage_url($item->qr_code_path);
            $item->kondisi = $item->kondisi_unit ?? $item->kondisi;
            $item->tanggal_kedaluwarsa = $item->tanggal_kedaluwarsa ? date('d-m-Y', strtotime($item->tanggal_kedaluwarsa)) : null;
            $item->status_unit = $tiket?->statusUnit()
                ?? ($pengajuan ? TiketPemeliharaan::STATUS_UNIT_PERLU_TINDAKAN : TiketPemeliharaan::STATUS_UNIT_AKTIF);
            $item->perlu_pengajuan = $pengajuan?->toPengajuanArray();
            $item->tiket = $tiket ? $tiket->only(['id', 'nomor', 'jenis', 'pengerjaan', 'status']) : null;
            unset($item->kondisi_unit);
        });

        return response()->json(['message' => 'List inventory (QR based)', 'data' => $inventory]);
    }

    /**
     * Ringkasan dashboard: jumlah unit (QR) berkondisi baik / perlu cek per
     * kategori, dan jumlah unit yang sedang dalam alur pemeliharaan.
     */
    public function ringkasan(Request $request): JsonResponse
    {
        $unit = QrCode::with(['barang:id_barang,tipe_barang,tipe_barang_kategori,kondisi', 'tiketTerbuka'])->get()
            ->filter(fn (QrCode $qr) => $qr->barang?->kategoriInspeksi());

        $hitung = function (Collection $items): array {
            $baik = $items->filter(fn (QrCode $qr) => in_array(strtolower((string) $qr->kondisiUnit()), Barang::KONDISI_BAIK, true))->count();

            return ['total' => $items->count(), 'baik' => $baik, 'perlu_cek' => $items->count() - $baik];
        };

        $perKategori = fn (string $kategori) => $hitung(
            $unit->filter(fn (QrCode $qr) => $qr->barang->kategoriInspeksi() === $kategori)
        );

        $perluPengajuan = LaporanAPK::perluPengajuan($unit->pluck('nomor_identifikasi')->values()->all());
        $statusUnit = $unit->map(fn (QrCode $qr) => $qr->tiketTerbuka?->statusUnit()
            ?? ($perluPengajuan->has($qr->nomor_identifikasi)
                ? TiketPemeliharaan::STATUS_UNIT_PERLU_TINDAKAN
                : TiketPemeliharaan::STATUS_UNIT_AKTIF))->countBy();

        return response()->json($hitung($unit) + [
            'apar' => $perKategori('APAR'),
            'hydrant' => $perKategori('HYDRANT'),
            'pemeliharaan' => [
                'perlu_tindakan' => $statusUnit[TiketPemeliharaan::STATUS_UNIT_PERLU_TINDAKAN] ?? 0,
                'dalam_pemeliharaan' => $statusUnit[TiketPemeliharaan::STATUS_UNIT_DALAM_PEMELIHARAAN] ?? 0,
                'menunggu_konfirmasi' => TiketPemeliharaan::where('status', TiketPemeliharaan::MENUNGGU_KONFIRMASI)->count(),
                'perlu_diajukan' => $unit->filter(fn (QrCode $qr) => ! $qr->tiketTerbuka && $perluPengajuan->has($qr->nomor_identifikasi))->count(),
            ],
            'user_role' => $request->user()->role,
        ]);
    }

    /** Hasil scan QR oleh inspektor: data unit dan apakah sudah waktunya inspeksi. */
    public function scan(string $qr): JsonResponse
    {
        $qrCode = QrCode::with(['barang', 'laporanTerakhir', 'tiketTerbuka', 'tiketSelesaiTerakhir'])->nomor($qr)->first();

        if (! $qrCode?->barang) {
            return response()->json(['status' => 'not_recognized', 'message' => 'QR Code atau barang tidak dikenali.'], 404);
        }

        if (! in_array($qrCode->kategori(), Barang::KATEGORI_INSPEKSI, true)) {
            return response()->json(['status' => 'invalid_type', 'message' => 'Barang bukan APAR atau HYDRANT.'], 400);
        }

        $barang = $qrCode->barang;

        return response()->json([
            'status' => 'valid',
            'message' => 'Barang valid',
            'data' => [
                'id_barang' => $barang->id_barang,
                'nama_barang' => $barang->nama_barang,
                'tipe_barang_kategori' => $qrCode->kategori(),
                'jenis_barang' => $barang->jenis_barang,
                'media' => $barang->media,
                'kondisi' => $qrCode->kondisiUnit(),
                'lokasi_barang' => $barang->lokasi,
                'qr_code' => $qrCode->nomor_identifikasi,
                'inspection_status' => $this->statusInspeksi($qrCode),
            ],
        ]);
    }

    /** Detail satu unit (QR) beserta laporan inspeksi terakhirnya. */
    public function detail(string $qr): JsonResponse
    {
        $qrCode = QrCode::with(['barang', 'laporanTerakhir', 'tiketTerbuka.barang', 'tiketSelesaiTerakhir'])->nomor($qr)->first();

        if (! $qrCode?->barang) {
            return response()->json(['message' => 'QR Code tidak ditemukan'], 404);
        }

        $barang = $qrCode->barang;

        return response()->json([
            'message' => 'Detail barang',
            'data' => $barang->only([
                'id_barang', 'nama_barang', 'tipe_barang', 'jenis_barang', 'media', 'lokasi',
                'merek_barang', 'ukuran_barang', 'berat_barang', 'satuan', 'jumlah_barang',
            ]) + [
                'kondisi' => $qrCode->kondisiUnit(),
                'tipe_barang_kategori' => $qrCode->kategori(),
                'qr_code' => $qrCode->nomor_identifikasi,
                'qr_code_url' => storage_url($qrCode->qr_code_path),
                'status_unit' => $qrCode->statusUnit(),
                'tiket' => $qrCode->tiketTerbuka?->toApiArray(),
                'perlu_pengajuan' => $qrCode->tiketTerbuka ? null : $qrCode->laporanPerluPengajuan()?->toPengajuanArray(),
                'tanggal_isi_ulang' => $qrCode->tanggal_isi_ulang?->format('d-m-Y'),
                'tanggal_kedaluwarsa' => $qrCode->tanggal_kedaluwarsa?->format('d-m-Y'),
                'inspection_status' => $this->statusInspeksi($qrCode),
                'laporan_terakhir' => $qrCode->laporanTerakhir?->toApiArray(),
            ],
        ]);
    }

    private function statusInspeksi(QrCode $qrCode): array
    {
        $laporan = $qrCode->laporanTerakhir;
        $terakhir = $laporan?->tanggal_inspeksi;

        // Unit yang sedang dipelihara dikunci sampai tiketnya selesai.
        if ($tiket = $qrCode->tiketTerbuka) {
            return [
                'is_due' => false,
                'status_text' => "{$tiket->statusUnit()}: {$tiket->jenis} ({$tiket->status})",
                'last_inspection' => $terakhir?->format('d-m-Y'),
                'next_inspection' => null,
                'dalam_pemeliharaan' => true,
            ];
        }

        // Setelah pemeliharaan selesai, unit diperiksa ulang.
        $selesai = $qrCode->tiketSelesaiTerakhir;

        if ($selesai && $terakhir && $selesai->tanggal_selesai?->gt($laporan->created_at)) {
            return [
                'is_due' => true,
                'status_text' => 'Selesai dipelihara, perlu inspeksi ulang',
                'last_inspection' => $terakhir->format('d-m-Y'),
                'next_inspection' => null,
            ];
        }

        if (! $terakhir) {
            return ['is_due' => true, 'status_text' => 'Siap inspeksi', 'last_inspection' => null, 'next_inspection' => null];
        }

        // Laporan yang ditolak supervisor harus diulang, jadi tidak menunda jadwal.
        if ($laporan->status === 'Ditolak') {
            return [
                'is_due' => true,
                'status_text' => 'Laporan terakhir ditolak, perlu inspeksi ulang',
                'last_inspection' => $terakhir->format('d-m-Y'),
                'next_inspection' => null,
            ];
        }

        $berikutnya = $terakhir->copy()->addMonths(self::INTERVAL_INSPEKSI_BULAN);
        $jatuhTempo = now()->gte($berikutnya);

        return [
            'is_due' => $jatuhTempo,
            'status_text' => $jatuhTempo ? 'Sudah waktunya inspeksi' : 'Belum waktunya inspeksi',
            'last_inspection' => $terakhir->format('d-m-Y'),
            'next_inspection' => $berikutnya->format('d-m-Y'),
        ];
    }
}
