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
            ->get();
        $perluPengajuan = LaporanAPK::perluPengajuan($laporan->pluck('id_qr')->unique()->values()->all());

        $laporan = $laporan->map(fn (LaporanAPK $l) => $l->toApiArray() + [
            'butuh_pemeliharaan' => $l->jenisPemeliharaan() !== null,
            'jenis_pemeliharaan' => $l->jenisPemeliharaan(),
            'bisa_ajukan_pemeliharaan' => $perluPengajuan->get($l->id_qr)?->is($l) ?? false,
        ]);

        return response()->json(['data' => $laporan]);
    }

    /** Jumlah laporan yang menunggu validasi dan laporan terbarunya, untuk badge dan notifikasi aplikasi. */
    public function menunggu(): JsonResponse
    {
        $menunggu = LaporanAPK::where('status', 'Pending');
        $terbaru = (clone $menunggu)->orderByDesc('id_laporan_pemeliharaan')->first();

        return response()->json([
            'jumlah' => $menunggu->count(),
            'terbaru' => $terbaru ? [
                'id' => $terbaru->id_laporan_pemeliharaan,
                'nama_barang' => $terbaru->nama_barang,
                'qr_code' => $terbaru->id_qr,
                'username' => $terbaru->username,
            ] : null,
        ]);
    }

    /**
     * Terima atau tolak laporan. Ini verifikasi saja: laporan diterima yang
     * butuh isi ulang/ganti/perbaikan membuat unit "Perlu tindakan", lalu
     * supervisor umum mengajukan pemeliharaannya sendiri lewat
     * POST /supervisor-umum/pemeliharaan dengan id_laporan.
     */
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
        });

        $pengajuan = $laporan->status === 'Diterima'
            ? LaporanAPK::perluPengajuan([$laporan->id_qr])->first()
            : null;
        $pengajuan = $pengajuan?->is($laporan) ? $pengajuan : null;

        return response()->json([
            'message' => $pengajuan
                ? "Laporan diterima. Unit perlu {$pengajuan->jenisPemeliharaan()}: ajukan pemeliharaannya."
                : 'Laporan berhasil divalidasi.',
            'data' => $laporan->toApiArray(),
            'perlu_pengajuan' => $pengajuan?->toPengajuanArray(),
        ]);
    }
}
