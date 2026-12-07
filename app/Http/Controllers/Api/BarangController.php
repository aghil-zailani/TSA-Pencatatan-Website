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

    /** Inventaris: setiap QR APAR/HYDRANT beserta barangnya. */
    public function index(): JsonResponse
    {
        $inventory = Barang::query()
            ->join('qr_codes', 'qr_codes.id_barang', '=', 'barangs.id_barang')
            ->whereIn('barangs.tipe_barang_kategori', Barang::KATEGORI_INSPEKSI)
            ->orderBy('barangs.tipe_barang_kategori')
            ->orderBy('barangs.nama_barang')
            ->get([
                'qr_codes.id_qr_code',
                'qr_codes.nomor_identifikasi',
                'qr_codes.qr_code_path',
                'qr_codes.tanggal_pembuatan',
                'barangs.id_barang',
                'barangs.nama_barang',
                'barangs.tipe_barang',
                'barangs.tipe_barang_kategori',
                'barangs.kondisi',
                'barangs.lokasi',
                'barangs.merek_barang',
                'barangs.ukuran_barang',
                'barangs.berat_barang',
                'barangs.status',
            ])
            ->each(fn ($item) => $item->qr_code_url = storage_url($item->qr_code_path));

        return response()->json(['message' => 'List inventory (QR based)', 'data' => $inventory]);
    }

    /** Ringkasan dashboard: jumlah QR berkondisi baik / perlu cek per kategori. */
    public function ringkasan(Request $request): JsonResponse
    {
        $barang = QrCode::with('barang:id_barang,tipe_barang_kategori,kondisi')->get()->pluck('barang')->filter();

        $hitung = function (Collection $items): array {
            $baik = $items->filter(fn ($b) => in_array(strtolower((string) $b->kondisi), Barang::KONDISI_BAIK, true))->count();

            return ['total' => $items->count(), 'baik' => $baik, 'perlu_cek' => $items->count() - $baik];
        };

        $perKategori = fn (string $kategori) => $hitung(
            $barang->filter(fn ($b) => strtoupper((string) $b->tipe_barang_kategori) === $kategori)
        );

        return response()->json($hitung($barang) + [
            'apar' => $perKategori('APAR'),
            'hydrant' => $perKategori('HYDRANT'),
            'user_role' => $request->user()->role,
        ]);
    }

    /** Hasil scan QR oleh inspektor: data barang dan apakah sudah waktunya inspeksi. */
    public function scan(string $qr): JsonResponse
    {
        $qrCode = QrCode::with('barang')->nomor($qr)->first();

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
                'tipe_barang_kategori' => $barang->tipe_barang_kategori ?? $qrCode->kategori(),
                'kondisi' => $barang->kondisi,
                'lokasi_barang' => $barang->lokasi,
                'qr_code' => $qrCode->nomor_identifikasi,
                'inspection_status' => $this->statusInspeksi($barang),
            ],
        ]);
    }

    /** Detail barang beserta laporan inspeksi terakhirnya. */
    public function detail(string $qr): JsonResponse
    {
        $qrCode = QrCode::with('barang.laporanTerakhir')->nomor($qr)->first();

        if (! $qrCode?->barang) {
            return response()->json(['message' => 'QR Code tidak ditemukan'], 404);
        }

        $barang = $qrCode->barang;

        return response()->json([
            'message' => 'Detail barang',
            'data' => [
                'id_barang' => $barang->id_barang,
                'qr_code' => $qrCode->nomor_identifikasi,
                'qr_code_url' => storage_url($qrCode->qr_code_path),
                'nama_barang' => $barang->nama_barang,
                'tipe_barang' => $barang->tipe_barang,
                'tipe_barang_kategori' => $barang->tipe_barang_kategori,
                'kondisi' => $barang->kondisi,
                'lokasi' => $barang->lokasi,
                'merek_barang' => $barang->merek_barang,
                'ukuran_barang' => $barang->ukuran_barang,
                'berat_barang' => $barang->berat_barang,
                'inspection_status' => $this->statusInspeksi($barang),
                'laporan_terakhir' => $barang->laporanTerakhir?->toApiArray(),
            ],
        ]);
    }

    private function statusInspeksi(Barang $barang): array
    {
        $terakhir = $barang->laporanTerakhir?->tanggal_inspeksi;

        if (! $terakhir) {
            return ['is_due' => true, 'status_text' => 'Siap inspeksi', 'last_inspection' => null, 'next_inspection' => null];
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
