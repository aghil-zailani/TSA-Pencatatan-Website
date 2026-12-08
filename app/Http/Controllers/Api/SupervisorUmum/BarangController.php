<?php

namespace App\Http\Controllers\Api\SupervisorUmum;

use App\Http\Controllers\Controller;
use App\Models\Barang;
use App\Models\QrCode;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Writer\PngWriter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * Barang APAR/HYDRANT milik perusahaan supervisor umum. Sama seperti web,
 * satu barang punya jumlah_barang unit dan setiap unit punya QR sendiri
 * ("{id_barang}-001", "-002", ...); inspeksi dilakukan per QR.
 */
class BarangController extends Controller
{
    /** Cek isi QR yang discan: sudah terdaftar di perusahaan ini atau belum. */
    public function scan(Request $request): JsonResponse
    {
        $nomor = trim($request->validate(['nomor_identifikasi' => 'required|string'])['nomor_identifikasi']);
        $qrCode = QrCode::with('barang')->nomor($nomor)->first();

        if (! $qrCode?->barang) {
            return response()->json(['status' => 'not_found', 'message' => 'Barang belum diinputkan.']);
        }

        return response()->json([
            'status' => 'exists',
            'message' => 'Data barang ditemukan',
            'data' => $this->barangArray($qrCode->barang, $qrCode),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate($this->rules());
        $user = $request->user();

        $barang = DB::transaction(function () use ($validated, $user) {
            $barang = Barang::create($validated + [
                'id_barang' => $this->idBaru($user->id, $validated['tipe_barang_kategori']),
                'tipe_barang' => 'Barang Jadi',
                'satuan' => $validated['satuan'] ?? 'unit',
                'kondisi' => $validated['kondisi'] ?? 'baik',
                'created_by_id' => $user->id,
                'created_by_role' => $user->role,
                'supervisor_umum_id' => $user->id,
            ]);
            $this->lengkapiQr($barang);

            return $barang;
        });

        return response()->json([
            'status' => 'success',
            'message' => "Barang berhasil ditambahkan dan {$barang->jumlah_barang} QR code dibuat.",
            'data' => $this->barangArray($barang),
        ], 201);
    }

    /** Ubah data barang; menambah jumlah membuat QR untuk unit barunya. */
    public function update(Request $request, Barang $barang): JsonResponse
    {
        $validated = $request->validate([
            'jumlah_barang' => ['sometimes', 'integer', 'min:'.max(1, $barang->qrCodes()->count()), 'max:100'],
        ] + $this->rules(wajib: false), ['jumlah_barang.min' => 'Jumlah tidak boleh kurang dari unit yang sudah punya QR (:min).']);

        DB::transaction(function () use ($barang, $validated) {
            // Kondisi yang diubah langsung oleh supervisor umum berlaku untuk semua unit.
            if (array_key_exists('kondisi', $validated) && $validated['kondisi'] !== $barang->kondisi) {
                $barang->qrCodes()->update(['kondisi' => null]);
            }

            $barang->update($validated);
            $this->lengkapiQr($barang);
        });

        return response()->json([
            'status' => 'success',
            'message' => 'Barang berhasil diperbarui.',
            'data' => $this->barangArray($barang),
        ]);
    }

    /** Hapus barang beserta QR, laporan, dan notifikasinya. */
    public function destroy(Barang $barang): JsonResponse
    {
        $files = $barang->qrCodes()->pluck('qr_code_path')
            ->merge($barang->laporan()->pluck('foto'))
            ->filter();

        $barang->delete();
        Storage::disk('public')->delete($files->all());

        return response()->json(['status' => 'success', 'message' => 'Barang berhasil dihapus.']);
    }

    /** Field mengikuti form barang APAR/HYDRANT di web, ditambah lokasi. */
    private function rules(bool $wajib = true): array
    {
        $isi = $wajib ? 'required' : 'sometimes';

        return [
            'nama_barang' => [$isi, 'string', 'max:255'],
            'tipe_barang_kategori' => [$isi, Rule::in(Barang::KATEGORI_INSPEKSI)],
            'jumlah_barang' => [$isi, 'integer', 'min:1', 'max:100'],
            'jenis_barang' => ['nullable', 'string', 'max:255'],
            'media' => ['nullable', 'string', 'max:255'],
            'merek_barang' => ['nullable', 'string', 'max:255'],
            'ukuran_barang' => ['nullable', 'string', 'max:255'],
            'berat_barang' => ['nullable', 'numeric', 'min:0'],
            'satuan' => ['nullable', 'string', 'max:50'],
            'kondisi' => ['nullable', 'string', 'max:255'],
            'lokasi' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * Id unik barang perusahaan, mis. "SU12-APAR-0003"; QR unitnya
     * "SU12-APAR-0003-001". Awalan "SU{id}-" tidak
     * pernah dipakai web internal sehingga tidak bentrok dengan id barang TSA.
     */
    private function idBaru(int $perusahaanId, string $kategori): string
    {
        $awalan = "SU{$perusahaanId}-{$kategori}-";
        $nomor = Barang::withoutGlobalScopes()->where('id_barang', 'like', "{$awalan}%")->count();

        do {
            $id = $awalan.str_pad((string) ++$nomor, 4, '0', STR_PAD_LEFT);
        } while (Barang::withoutGlobalScopes()->whereKey($id)->exists());

        return $id;
    }

    /** Buat QR untuk unit yang belum punya, sampai sebanyak jumlah_barang. */
    private function lengkapiQr(Barang $barang): void
    {
        for ($unit = $barang->qrCodes()->count() + 1; $unit <= $barang->jumlah_barang; $unit++) {
            $nomor = $barang->id_barang.'-'.str_pad((string) $unit, 3, '0', STR_PAD_LEFT);

            $barang->qrCodes()->create([
                'nomor_identifikasi' => $nomor,
                'qr_code_path' => $this->simpanGambarQr($barang, $nomor),
                'tanggal_pembuatan' => now(),
                'status_qr' => 'sudah_generate',
            ]);
        }
    }

    /** Simpan PNG QR (format isi sama dengan QR buatan web) dan kembalikan path-nya. */
    private function simpanGambarQr(Barang $barang, string $nomor): string
    {
        $isi = implode("\n", [
            'ID Barang: '.$barang->id_barang,
            'Nama Barang: '.$barang->nama_barang,
            'Nomor Identifikasi: '.$nomor,
            'Tanggal Pembuatan: '.now()->format('d-m-Y H:i:s'),
        ]);

        $path = "qrcodes/{$nomor}.png";
        Storage::disk('public')->put($path, Builder::create()
            ->writer(new PngWriter)
            ->data($isi)
            ->size(300)
            ->margin(10)
            ->build()
            ->getString());

        return $path;
    }

    private function barangArray(Barang $barang, ?QrCode $qrCode = null): array
    {
        $qrCodes = $barang->qrCodes()->orderBy('nomor_identifikasi')->get();
        $qrCode ??= $qrCodes->first();

        return $barang->only([
            'id_barang', 'nama_barang', 'tipe_barang_kategori', 'jenis_barang', 'media', 'merek_barang',
            'ukuran_barang', 'berat_barang', 'satuan', 'lokasi', 'kondisi', 'jumlah_barang',
        ]) + [
            'nomor_identifikasi' => $qrCode?->nomor_identifikasi,
            'qr_code_url' => storage_url($qrCode?->qr_code_path),
            'qr_codes' => $qrCodes->map(fn (QrCode $qr) => [
                'nomor_identifikasi' => $qr->nomor_identifikasi,
                'qr_code_url' => storage_url($qr->qr_code_path),
            ])->all(),
        ];
    }
}
