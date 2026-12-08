<?php

namespace App\Http\Controllers\Api\SupervisorUmum;

use App\Http\Controllers\Controller;
use App\Models\LaporanAPK;
use App\Models\Notifikasi;
use App\Models\TiketPemeliharaan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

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
            ->map(fn (LaporanAPK $l) => $l->toApiArray() + [
                'butuh_pemeliharaan' => $this->jenisTiket($l) !== null,
            ]);

        return response()->json(['data' => $laporan]);
    }

    /**
     * Terima atau tolak laporan. Laporan diterima yang tindakannya butuh
     * isi ulang/ganti/perbaikan otomatis membuat tiket pemeliharaan, dan
     * supervisor umum memilih pengerjaannya: Mandiri atau TSA.
     */
    public function validasi(Request $request, LaporanAPK $laporan): JsonResponse
    {
        $jenis = $this->jenisTiket($laporan);
        $qrCode = $laporan->qrCode;
        $buatTiket = $jenis && $qrCode && ! $qrCode->tiketTerbuka()->exists();

        $validated = $request->validate([
            'status' => 'required|in:Diterima,Ditolak',
            'catatan_validasi' => 'required_if:status,Ditolak|nullable|string|max:255',
            'pengerjaan' => [
                Rule::requiredIf($buatTiket && $request->status === 'Diterima'),
                'nullable',
                Rule::in(TiketPemeliharaan::PENGERJAAN),
            ],
        ], ['pengerjaan.required' => 'Pilih pengerjaan pemeliharaan: Mandiri atau TSA.']);

        if ($laporan->status !== 'Pending') {
            return response()->json(['message' => 'Laporan ini sudah divalidasi.'], 422);
        }

        $tiket = DB::transaction(function () use ($laporan, $validated, $buatTiket, $jenis, $qrCode, $request) {
            $laporan->update([
                'status' => $validated['status'],
                'catatan_validasi' => $validated['catatan_validasi'] ?? null,
            ]);

            Notifikasi::create([
                'barang_id' => $laporan->id_barang,
                'judul' => 'Validasi Laporan',
                'deskripsi' => "Laporan {$laporan->nama_barang} telah divalidasi: {$laporan->status}.",
                'tipe' => $laporan->status === 'Diterima' ? 'success' : 'danger',
                'tanggal' => now()->toDateString(),
                'baru' => true,
            ]);

            if (! $buatTiket || $laporan->status !== 'Diterima') {
                return null;
            }

            return TiketPemeliharaan::buat($qrCode, $jenis, $validated['pengerjaan'], $request->user(), $laporan);
        });

        return response()->json([
            'message' => $tiket ? "Laporan diterima dan tiket {$tiket->nomor} dibuat." : 'Laporan berhasil divalidasi.',
            'data' => $laporan->toApiArray(),
            'tiket' => $tiket?->toApiArray(),
        ]);
    }

    /** Jenis tiket yang dibutuhkan laporan, atau null bila tindakannya Good. */
    private function jenisTiket(LaporanAPK $laporan): ?string
    {
        return TiketPemeliharaan::JENIS_DARI_TINDAKAN[$laporan->tindakan] ?? null;
    }
}
