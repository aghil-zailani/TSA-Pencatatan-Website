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
 * Barang APAR/HYDRANT milik perusahaan supervisor umum. Satu barang = satu unit
 * dengan satu QR; nomor identifikasi dan gambar QR dibuat otomatis.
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
                'jumlah_barang' => 1,
                'satuan' => 'unit',
                'created_by_id' => $user->id,
                'created_by_role' => $user->role,
                'supervisor_umum_id' => $user->id,
            ]);

            $barang->qrCodes()->create([
                'nomor_identifikasi' => $barang->id_barang,
                'qr_code_path' => $this->simpanGambarQr($barang),
                'tanggal_pembuatan' => now(),
                'status_qr' => 'sudah_generate',
            ]);

            return $barang;
        });

        return response()->json([
            'status' => 'success',
            'message' => 'Barang berhasil ditambahkan dan QR code dibuat.',
            'data' => $this->barangArray($barang),
        ], 201);
    }

    public function update(Request $request, Barang $barang): JsonResponse
    {
        $barang->update($request->validate($this->rules(wajib: false)));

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

    private function rules(bool $wajib = true): array
    {
        $isi = $wajib ? 'required' : 'sometimes';

        return [
            'nama_barang' => [$isi, 'string', 'max:255'],
            'tipe_barang_kategori' => [$isi, Rule::in(Barang::KATEGORI_INSPEKSI)],
            'tipe_barang' => ['nullable', 'string', 'max:255'],
            'merek_barang' => ['nullable', 'string', 'max:255'],
            'ukuran_barang' => ['nullable', 'string', 'max:255'],
            'berat_barang' => ['nullable', 'numeric', 'min:0'],
            'lokasi' => ['nullable', 'string', 'max:255'],
            'kondisi' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * Id unik barang perusahaan, mis. "SU12-APAR-0003". Awalan "SU{id}-" tidak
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

    /** Simpan PNG QR (format isi sama dengan QR buatan web) dan kembalikan path-nya. */
    private function simpanGambarQr(Barang $barang): string
    {
        $isi = implode("\n", [
            'ID Barang: '.$barang->id_barang,
            'Nama Barang: '.$barang->nama_barang,
            'Nomor Identifikasi: '.$barang->id_barang,
            'Tanggal Pembuatan: '.now()->format('d-m-Y H:i:s'),
        ]);

        $path = "qrcodes/{$barang->id_barang}.png";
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
        $qrCode ??= $barang->qrCodes()->first();

        return $barang->only([
            'id_barang', 'nama_barang', 'tipe_barang_kategori', 'tipe_barang', 'merek_barang',
            'ukuran_barang', 'berat_barang', 'lokasi', 'kondisi', 'jumlah_barang',
        ]) + [
            'nomor_identifikasi' => $qrCode?->nomor_identifikasi,
            'qr_code_url' => storage_url($qrCode?->qr_code_path),
        ];
    }
}
