<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Barang;
use App\Models\Notifikasi;
use App\Models\TiketPemeliharaan;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;

class NotifikasiController extends Controller
{
    public function index(): JsonResponse
    {
        $notifikasi = Notifikasi::with('barang')
            ->orderByDesc('tanggal')
            ->orderByDesc('id')
            ->get()
            ->map(fn (Notifikasi $n) => [
                'id' => $n->id,
                'judul' => $n->judul,
                'deskripsi' => $n->deskripsi,
                'tipe' => $n->tipe,
                'tanggal' => $n->tanggal,
                'baru' => $n->baru,
                'barang' => [
                    'id_barang' => $n->barang?->id_barang,
                    'nama_barang' => $n->barang?->nama_barang ?? 'Tidak Diketahui',
                    'lokasi' => $n->barang?->lokasi ?? 'Tidak Diketahui',
                    'tipe_barang' => $n->barang?->tipe_barang ?? '-',
                ],
            ]);

        return response()->json(['message' => 'List notifikasi', 'data' => $notifikasi]);
    }

    /**
     * Buat pengingat hari ini untuk barang yang belum pernah dicek,
     * sudah lebih dari 60 hari, atau mendekati 60 hari (lebih dari 50 hari),
     * serta pengingat isi ulang untuk unit yang mendekati kedaluwarsa.
     */
    public function generate(): JsonResponse
    {
        $hariIni = now()->toDateString();

        foreach (Barang::withMax('laporan', 'tanggal_inspeksi')->get() as $barang) {
            $terakhir = $barang->laporan_max_tanggal_inspeksi ? Carbon::parse($barang->laporan_max_tanggal_inspeksi) : null;
            $selisih = $terakhir ? (int) $terakhir->diffInDays(now()) : null;

            $isi = match (true) {
                $terakhir === null => ['Barang Belum Pernah Dicek ❌', "Barang {$barang->nama_barang} belum pernah dicek sejak didaftarkan.", 'warning'],
                $selisih > 60 => ['Barang Belum Dicek ⏰', "Barang {$barang->nama_barang} belum dicek lebih dari 2 bulan.", 'warning'],
                $selisih > 50 => ['Barang Akan Jatuh Tempo 📅', "Barang {$barang->nama_barang} terakhir dicek {$selisih} hari lalu.", 'info'],
                default => null,
            };

            if ($isi) {
                Notifikasi::updateOrCreate(
                    ['barang_id' => $barang->id_barang, 'tanggal' => $hariIni],
                    ['judul' => $isi[0], 'deskripsi' => $isi[1], 'tipe' => $isi[2], 'baru' => true],
                );
            }
        }

        TiketPemeliharaan::kirimPengingatKedaluwarsa();

        return response()->json(['message' => 'Notifikasi berhasil digenerate']);
    }
}
