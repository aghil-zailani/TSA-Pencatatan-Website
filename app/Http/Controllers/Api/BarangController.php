<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Barang;
use App\Models\QrCode;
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
            ])
            ->each(function (Barang $item) {
                $item->tipe_barang_kategori = $item->kategoriInspeksi();
                $item->qr_code_url = storage_url($item->qr_code_path);
            });

        return response()->json(['message' => 'List inventory (QR based)', 'data' => $inventory]);
    }

    /** Ringkasan dashboard: jumlah unit (QR) berkondisi baik / perlu cek per kategori. */
    public function ringkasan(Request $request): JsonResponse
    {
        $unit = QrCode::with('barang:id_barang,tipe_barang,tipe_barang_kategori,kondisi')->get()
            ->pluck('barang')
            ->filter(fn (?Barang $b) => $b?->kategoriInspeksi());

        $hitung = function (Collection $items): array {
            $baik = $items->filter(fn ($b) => in_array(strtolower((string) $b->kondisi), Barang::KONDISI_BAIK, true))->count();

            return ['total' => $items->count(), 'baik' => $baik, 'perlu_cek' => $items->count() - $baik];
        };

        $perKategori = fn (string $kategori) => $hitung(
            $unit->filter(fn (Barang $b) => $b->kategoriInspeksi() === $kategori)
        );

        return response()->json($hitung($unit) + [
            'apar' => $perKategori('APAR'),
            'hydrant' => $perKategori('HYDRANT'),
            'user_role' => $request->user()->role,
        ]);
    }

    /** Hasil scan QR oleh inspektor: data unit dan apakah sudah waktunya inspeksi. */
    public function scan(string $qr): JsonResponse
    {
        $qrCode = QrCode::with(['barang', 'laporanTerakhir'])->nomor($qr)->first();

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
                'kondisi' => $barang->kondisi,
                'lokasi_barang' => $barang->lokasi,
                'qr_code' => $qrCode->nomor_identifikasi,
                'inspection_status' => $this->statusInspeksi($qrCode),
            ],
        ]);
    }

    /** Detail satu unit (QR) beserta laporan inspeksi terakhirnya. */
    public function detail(string $qr): JsonResponse
    {
        $qrCode = QrCode::with(['barang', 'laporanTerakhir'])->nomor($qr)->first();

        if (! $qrCode?->barang) {
            return response()->json(['message' => 'QR Code tidak ditemukan'], 404);
        }

        $barang = $qrCode->barang;

        return response()->json([
            'message' => 'Detail barang',
            'data' => $barang->only([
                'id_barang', 'nama_barang', 'tipe_barang', 'jenis_barang', 'media', 'kondisi', 'lokasi',
                'merek_barang', 'ukuran_barang', 'berat_barang', 'satuan', 'jumlah_barang',
            ]) + [
                'tipe_barang_kategori' => $qrCode->kategori(),
                'qr_code' => $qrCode->nomor_identifikasi,
                'qr_code_url' => storage_url($qrCode->qr_code_path),
                'inspection_status' => $this->statusInspeksi($qrCode),
                'laporan_terakhir' => $qrCode->laporanTerakhir?->toApiArray(),
            ],
        ]);
    }

    private function statusInspeksi(QrCode $qrCode): array
    {
        $laporan = $qrCode->laporanTerakhir;
        $terakhir = $laporan?->tanggal_inspeksi;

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
