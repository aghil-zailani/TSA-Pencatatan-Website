<?php

namespace App\Http\Controllers\Api\SupervisorUmum;

use App\Http\Controllers\Controller;
use App\Models\LaporanAPK;
use App\Models\Notifikasi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Riwayat dan validasi laporan inspeksi dari inspektor perusahaan. */
class LaporanController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate(['status' => 'nullable|in:Pending,Diterima,Ditolak']);

        $laporan = LaporanAPK::query()
            ->when($request->status, fn ($q, $status) => $q->where('status', $status))
            ->orderByDesc('tanggal_inspeksi')
            ->orderByDesc('id_laporan_pemeliharaan')
            ->get()
            ->map->toApiArray();

        return response()->json(['data' => $laporan]);
    }

    public function validasi(Request $request, LaporanAPK $laporan): JsonResponse
    {
        $validated = $request->validate([
            'status' => 'required|in:Diterima,Ditolak',
            'catatan_validasi' => 'required_if:status,Ditolak|nullable|string|max:255',
        ]);

        if ($laporan->status !== 'Pending') {
            return response()->json(['message' => 'Laporan ini sudah divalidasi.'], 422);
        }

        DB::transaction(function () use ($laporan, $validated) {
            $laporan->update($validated);

            Notifikasi::create([
                'barang_id' => $laporan->id_barang,
                'judul' => 'Validasi Laporan',
                'deskripsi' => "Laporan {$laporan->nama_barang} telah divalidasi: {$laporan->status}.",
                'tipe' => $laporan->status === 'Diterima' ? 'success' : 'danger',
                'tanggal' => now()->toDateString(),
                'baru' => true,
            ]);
        });

        return response()->json([
            'message' => 'Laporan berhasil divalidasi.',
            'data' => $laporan->toApiArray(),
        ]);
    }
}
