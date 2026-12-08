<?php

namespace App\Http\Controllers\Supervisor;

use App\Http\Controllers\Api\SupervisorUmum\PemeliharaanController;
use App\Http\Controllers\Controller;
use App\Models\TiketPemeliharaan;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Tiket pemeliharaan dari perusahaan klien yang memilih dikerjakan PT TSA.
 * Supervisor TSA menjadwalkan, memulai, dan menyelesaikan pekerjaannya;
 * supervisor umum klien lalu mengonfirmasi lewat aplikasi mobile.
 */
class TiketPemeliharaanController extends Controller
{
    private const FILTER = ['aktif' => 'Aktif', 'selesai' => 'Selesai', 'semua' => 'Semua'];

    public function index(Request $request): View
    {
        $filter = array_key_exists($request->status, self::FILTER) ? $request->status : 'aktif';

        $tiket = $this->query()
            ->when($filter === 'aktif', fn (Builder $q) => $q->terbuka())
            ->when($filter === 'selesai', fn (Builder $q) => $q->where('status', TiketPemeliharaan::SELESAI))
            ->orderByRaw('CASE status WHEN ? THEN 0 WHEN ? THEN 1 WHEN ? THEN 2 ELSE 3 END', [
                TiketPemeliharaan::MENUNGGU_TSA, TiketPemeliharaan::DIKERJAKAN, TiketPemeliharaan::DIJADWALKAN,
            ])
            ->orderByDesc('id')
            ->get();

        $jumlah = $this->query()->terbuka()->get()->countBy('status');

        return view('supervisor.pemeliharaan.tiket', [
            'judul' => 'Tiket Pemeliharaan Klien',
            'tiket' => $tiket,
            'filter' => $filter,
            'daftarFilter' => self::FILTER,
            'jumlah' => $jumlah,
        ]);
    }

    public function jadwal(Request $request, int $id): RedirectResponse
    {
        $tiket = $this->cari($id);
        $data = $request->validate(['tanggal_jadwal' => 'required|date|after_or_equal:today']);

        if (! in_array($tiket->status, [TiketPemeliharaan::MENUNGGU_TSA, TiketPemeliharaan::DIJADWALKAN], true)) {
            return back()->with('error', "Tiket {$tiket->nomor} sudah dikerjakan, jadwal tidak bisa diubah.");
        }

        $tiket->jadwalkan($data['tanggal_jadwal']);

        return back()->with('success', "Tiket {$tiket->nomor} dijadwalkan.");
    }

    public function mulai(int $id): RedirectResponse
    {
        $tiket = $this->cari($id);

        if (! in_array($tiket->status, [TiketPemeliharaan::MENUNGGU_TSA, TiketPemeliharaan::DIJADWALKAN], true)) {
            return back()->with('error', "Tiket {$tiket->nomor} tidak bisa dimulai.");
        }

        if ($tiket->menungguPembatalan()) {
            return back()->with('error', "Klien meminta tiket {$tiket->nomor} dibatalkan. Setujui atau tolak dulu.");
        }

        $tiket->mulai();

        return back()->with('success', "Tiket {$tiket->nomor} mulai dikerjakan.");
    }

    public function selesai(Request $request, int $id): RedirectResponse
    {
        $tiket = $this->cari($id);

        if ($tiket->status !== TiketPemeliharaan::DIKERJAKAN) {
            return back()->with('error', "Tiket {$tiket->nomor} belum dikerjakan.");
        }

        $data = $request->validate(PemeliharaanController::rulesHasil($tiket));
        $tiket->catatHasil($data, $request->file('foto'), $request->user());

        return back()->with('success', "Tiket {$tiket->nomor} selesai, menunggu konfirmasi klien.");
    }

    /** Klien jadi mengerjakan sendiri; tiket pindah ke jalur Mandiri dan hilang dari daftar TSA. */
    public function setujuiBatal(int $id): RedirectResponse
    {
        $tiket = $this->cari($id);

        if (! $tiket->menungguPembatalan()) {
            return back()->with('error', "Tiket {$tiket->nomor} tidak punya permintaan pembatalan.");
        }

        $tiket->setujuiPembatalan();

        return back()->with('success', "Pembatalan {$tiket->nomor} disetujui. Klien mengerjakan mandiri.");
    }

    public function tolakBatal(Request $request, int $id): RedirectResponse
    {
        $tiket = $this->cari($id);
        $data = $request->validate(['catatan' => 'required|string|max:500']);

        if (! $tiket->menungguPembatalan()) {
            return back()->with('error', "Tiket {$tiket->nomor} tidak punya permintaan pembatalan.");
        }

        $tiket->tolakPembatalan($data['catatan']);

        return back()->with('success', "Pembatalan {$tiket->nomor} ditolak. Tiket tetap dikerjakan TSA.");
    }

    /** Tiket jalur TSA dari semua perusahaan, beserta barang dan perusahaannya. */
    private function query(): Builder
    {
        return TiketPemeliharaan::withoutGlobalScope('perusahaan')
            ->where('pengerjaan', TiketPemeliharaan::TSA)
            ->with(['barang' => fn ($q) => $q->withoutGlobalScope('perusahaan'), 'barang.perusahaan']);
    }

    private function cari(int $id): TiketPemeliharaan
    {
        return $this->query()->findOrFail($id);
    }
}
