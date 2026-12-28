<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\LaporanAPK;
use App\Models\Notifikasi;
use App\Models\QrCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Laporan inspeksi APAR/HYDRANT yang dikirim inspektor. */
class LaporanAPKController extends Controller
{
    /** Kondisi fisik di laporan → kondisi yang disimpan di unit dan barang. */
    private const KONDISI_BARANG = ['Good' => 'baik', 'Korosif' => 'korosif', 'Bad' => 'rusak'];

    public function terakhir(string $qr): JsonResponse
    {
        $qrCode = QrCode::with(['barang', 'laporanTerakhir'])->nomor($qr)->first();

        if (! $qrCode?->barang) {
            return response()->json(['message' => 'QR Code atau barang tidak ditemukan.'], 404);
        }

        $laporan = $qrCode->laporanTerakhir;

        return response()->json([
            'message' => $laporan ? 'Data inspeksi terakhir ditemukan.' : 'Belum ada riwayat inspeksi.',
            'data' => $laporan?->toApiArray(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'qr_code_data' => 'required|string',
            'tanggal_inspeksi' => 'required|date',
            'lokasi_alat' => 'required|string|max:255',
            'foto' => 'nullable|file|image|max:5120',
            'kondisi_fisik' => ['required', 'string', Rule::in(array_keys(self::KONDISI_BARANG))],
            'catatan_tindakan' => 'nullable|string|max:500',
        ]);

        $qrCode = QrCode::with('barang')->nomor($request->qr_code_data)->first();

        if (! $qrCode) {
            return response()->json(['message' => 'QR Code tidak ditemukan di sistem.'], 404);
        }

        if (! $qrCode->barang) {
            return response()->json(['message' => 'Barang terkait QR Code tidak ditemukan.'], 404);
        }

        if ($qrCode->tiketTerbuka()->exists()) {
            return response()->json(['message' => 'Unit ini sedang dalam pemeliharaan, inspeksi setelah pemeliharaan selesai.'], 422);
        }

        $tipe = $qrCode->kategori();
        $data = $request->validate($this->rulesPerTipe($tipe));
        $user = $request->user();
        $barang = $qrCode->barang;

        $laporan = DB::transaction(function () use ($request, $data, $qrCode, $barang, $tipe, $user) {
            $laporan = LaporanAPK::create($data + [
                'id_qr' => $qrCode->nomor_identifikasi,
                'id_barang' => $barang->id_barang,
                'id_user' => $user->id,
                'created_by_role' => $user->role,
                'username' => $user->username,
                'nama_barang' => $barang->nama_barang,
                'tipe_barang' => $tipe,
                'tanggal_inspeksi' => $request->tanggal_inspeksi,
                'lokasi_alat' => $request->lokasi_alat,
                'kondisi_fisik' => $request->kondisi_fisik,
                'catatan_tindakan' => $request->catatan_tindakan,
                'foto' => $request->file('foto')?->store('foto_laporan', 'public'),
                'status' => 'Pending',
            ]);

            $barang->setKondisiUnit($qrCode, self::KONDISI_BARANG[$request->kondisi_fisik]);

            Notifikasi::create([
                'barang_id' => $barang->id_barang,
                'judul' => 'Laporan Baru Dikirim ✉️',
                'deskripsi' => "Laporan untuk {$barang->nama_barang} sedang menunggu verifikasi.",
                'tipe' => 'info',
                'tanggal' => now()->toDateString(),
                'baru' => true,
            ]);

            return $laporan;
        });

        return response()->json([
            'message' => 'Laporan berhasil disimpan!',
            'data' => $laporan->toApiArray(),
            'tipe_terdeteksi' => $tipe,
        ], 201);
    }

    /** Field khusus APAR/HYDRANT; catatan wajib saat tindakan Ganti (APAR) atau Repair (HYDRANT). */
    private function rulesPerTipe(string $tipe): array
    {
        return match ($tipe) {
            'APAR' => [
                'tindakan' => 'required|string|in:Good,Isi Ulang,Ganti',
                'selang' => 'required|string|in:Good,Bad,Crack',
                'pressure_gauge' => 'required|string|in:Good,Bad',
                'safety_pin' => 'required|string|in:Good,Crack',
                'catatan_tindakan' => 'required_if:tindakan,Ganti|nullable|string|max:500',
            ],
            'HYDRANT' => [
                'tindakan' => 'required|string|in:Good,Broken,Repair',
                'tekanan_air' => 'sometimes|nullable|string|in:Good,Low,Bad',
                'katup' => 'sometimes|nullable|string|in:Good,Bad,Stuck',
                'selang_hydrant' => 'sometimes|nullable|string|in:Good,Bad,Crack',
                'catatan_tindakan' => 'required_if:tindakan,Repair|nullable|string|max:500',
            ],
            default => ['tindakan' => 'nullable|string'],
        };
    }
}
