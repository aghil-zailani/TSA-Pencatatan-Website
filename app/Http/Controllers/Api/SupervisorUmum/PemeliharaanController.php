<?php

namespace App\Http\Controllers\Api\SupervisorUmum;

use App\Http\Controllers\Controller;
use App\Models\LaporanAPK;
use App\Models\QrCode;
use App\Models\TiketPemeliharaan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Tiket pemeliharaan perusahaan supervisor umum: daftar, pengajuan manual
 * (mis. dari pengingat kedaluwarsa), pilihan Mandiri/TSA, penyelesaian
 * Mandiri, serta konfirmasi atau komplain atas pekerjaan TSA.
 */
class PemeliharaanController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate(['status' => 'nullable|in:terbuka,selesai']);

        $tiket = TiketPemeliharaan::with('barang')
            ->when($request->status === 'terbuka', fn ($q) => $q->terbuka())
            ->when($request->status === 'selesai', fn ($q) => $q->where('status', TiketPemeliharaan::SELESAI))
            ->orderByDesc('id')
            ->get()
            ->map->toApiArray();

        return response()->json(['data' => $tiket]);
    }

    /** Laporan diterima yang butuh pemeliharaan tapi belum diajukan. */
    public function perluDiajukan(): JsonResponse
    {
        return response()->json(['data' => LaporanAPK::perluPengajuan()->values()->map->toPengajuanArray()]);
    }

    public function show(TiketPemeliharaan $tiket): JsonResponse
    {
        return response()->json(['data' => $tiket->load('barang')->toApiArray()]);
    }

    /**
     * Ajukan tiket untuk satu unit: dari laporan yang sudah diterima
     * (id_laporan), atau manual tanpa laporan (mis. pengingat kedaluwarsa).
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'id_laporan' => 'nullable|integer',
            'qr_code' => 'required_without:id_laporan|nullable|string',
            'jenis' => ['required', Rule::in(TiketPemeliharaan::JENIS)],
            'pengerjaan' => ['required', Rule::in(TiketPemeliharaan::PENGERJAAN)],
            'catatan' => 'nullable|string|max:500',
        ]);

        $laporan = null;

        if (isset($validated['id_laporan'])) {
            $laporan = LaporanAPK::find($validated['id_laporan']);

            if (! $laporan) {
                return response()->json(['message' => 'Laporan tidak ditemukan.'], 404);
            }

            if (! LaporanAPK::perluPengajuan([$laporan->id_qr])->first()?->is($laporan)) {
                return response()->json(['message' => 'Laporan ini tidak sedang menunggu pengajuan pemeliharaan.'], 422);
            }
        }

        $qrCode = QrCode::with('barang')->nomor($laporan?->id_qr ?? $validated['qr_code'])->first();

        if (! $qrCode?->barang) {
            return response()->json(['message' => 'Unit tidak ditemukan.'], 404);
        }

        if ($qrCode->tiketTerbuka()->exists()) {
            return response()->json(['message' => 'Unit ini masih punya tiket pemeliharaan yang berjalan.'], 422);
        }

        $tiket = TiketPemeliharaan::buat(
            $qrCode, $validated['jenis'], $validated['pengerjaan'], $request->user(), $laporan, $validated['catatan'] ?? null,
        );

        return response()->json([
            'message' => "Tiket {$tiket->nomor} dibuat.",
            'data' => $tiket->load('barang')->toApiArray(),
        ], 201);
    }

    /**
     * Ganti Mandiri ke TSA (alasan wajib), atau TSA ke Mandiri selama TSA
     * belum menjadwalkan.
     */
    public function pengerjaan(Request $request, TiketPemeliharaan $tiket): JsonResponse
    {
        $validated = $request->validate([
            'pengerjaan' => ['required', Rule::in(TiketPemeliharaan::PENGERJAAN)],
            'alasan' => ['nullable', 'string', 'max:500', Rule::requiredIf(
                $request->input('pengerjaan') === TiketPemeliharaan::TSA && $tiket->pengerjaan === TiketPemeliharaan::MANDIRI,
            )],
        ]);

        if ($tiket->status === TiketPemeliharaan::DIJADWALKAN) {
            return response()->json(['message' => 'TSA sudah menjadwalkan tiket ini. Ajukan pembatalan ke TSA.'], 422);
        }

        if (! in_array($tiket->status, TiketPemeliharaan::BISA_UBAH_PENGERJAAN, true)) {
            return response()->json(['message' => 'Pengerjaan tidak bisa diubah karena TSA sudah mulai mengerjakan.'], 422);
        }

        $tiket->ubahPengerjaan($validated['pengerjaan'], $validated['alasan'] ?? null);

        return $this->berhasil(
            $validated['pengerjaan'] === TiketPemeliharaan::TSA ? 'Tiket diserahkan ke TSA.' : 'Tiket dikerjakan mandiri.',
            $tiket,
        );
    }

    /** Minta TSA membatalkan tiket yang sudah dijadwalkan agar dikerjakan mandiri. */
    public function batal(Request $request, TiketPemeliharaan $tiket): JsonResponse
    {
        $validated = $request->validate(['alasan' => 'required|string|max:500']);

        if ($tiket->status !== TiketPemeliharaan::DIJADWALKAN) {
            return response()->json(['message' => 'Pembatalan hanya untuk tiket TSA yang sudah dijadwalkan.'], 422);
        }

        if ($tiket->menungguPembatalan()) {
            return response()->json(['message' => 'Permintaan pembatalan masih menunggu jawaban TSA.'], 422);
        }

        $tiket->ajukanPembatalan($validated['alasan']);

        return $this->berhasil('Permintaan pembatalan dikirim ke TSA.', $tiket);
    }

    /** Tandai tiket Mandiri selesai beserta bukti dan tanggal isi ulang. */
    public function selesai(Request $request, TiketPemeliharaan $tiket): JsonResponse
    {
        if ($tiket->status !== TiketPemeliharaan::DIKERJAKAN_MANDIRI) {
            return response()->json(['message' => 'Hanya tiket Mandiri yang sedang dikerjakan yang bisa ditandai selesai.'], 422);
        }

        $validated = $request->validate(self::rulesHasil($tiket));
        $tiket->catatHasil($validated, $request->file('foto'), $request->user());

        return $this->berhasil('Pemeliharaan selesai. Unit siap diinspeksi ulang.', $tiket);
    }

    public function konfirmasi(TiketPemeliharaan $tiket): JsonResponse
    {
        if ($tiket->status !== TiketPemeliharaan::MENUNGGU_KONFIRMASI) {
            return response()->json(['message' => 'Tiket ini tidak sedang menunggu konfirmasi.'], 422);
        }

        $tiket->konfirmasi();

        return $this->berhasil('Pekerjaan TSA dikonfirmasi. Unit siap diinspeksi ulang.', $tiket);
    }

    public function komplain(Request $request, TiketPemeliharaan $tiket): JsonResponse
    {
        $validated = $request->validate(['alasan' => 'required|string|max:500']);

        if ($tiket->status !== TiketPemeliharaan::MENUNGGU_KONFIRMASI) {
            return response()->json(['message' => 'Tiket ini tidak sedang menunggu konfirmasi.'], 422);
        }

        $tiket->komplain($validated['alasan']);

        return $this->berhasil('Komplain dikirim ke TSA.', $tiket);
    }

    /** Aturan hasil pengerjaan; isi ulang wajib mencatat tanggal isi ulang dan kedaluwarsa. */
    public static function rulesHasil(TiketPemeliharaan $tiket): array
    {
        $tanggal = $tiket->jenis === TiketPemeliharaan::ISI_ULANG ? 'required' : 'nullable';

        return [
            'foto' => 'required|image|max:5120',
            'catatan' => 'nullable|string|max:500',
            'tanggal_isi_ulang' => [$tanggal, 'date', 'before_or_equal:today'],
            'tanggal_kedaluwarsa' => [$tanggal, 'required_with:tanggal_isi_ulang', 'date', 'after:tanggal_isi_ulang'],
        ];
    }

    private function berhasil(string $pesan, TiketPemeliharaan $tiket): JsonResponse
    {
        return response()->json(['message' => $pesan, 'data' => $tiket->fresh('barang')->toApiArray()]);
    }
}
