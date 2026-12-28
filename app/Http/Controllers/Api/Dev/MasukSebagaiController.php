<?php

namespace App\Http\Controllers\Api\Dev;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Khusus develop: masuk sebagai akun mobile mana pun tanpa password, supaya
 * tidak bolak-balik login saat menguji. Rutenya hanya terdaftar di APP_ENV
 * local/testing dengan DEV_MASUK_KUNCI terisi, dan setiap permintaan wajib
 * membawa kunci itu di header X-Dev-Kunci, karena server lokal bisa terbuka
 * ke publik lewat tunnel.
 */
class MasukSebagaiController extends Controller
{
    /** Semua akun Supervisor Umum dan inspektor, dikelompokkan per perusahaan oleh aplikasi. */
    public function akun(Request $request): JsonResponse
    {
        $this->cekKunci($request);

        $akun = User::whereIn('role', User::MOBILE_ROLES)
            ->orderByRaw('COALESCE(supervisor_umum_id, id)')
            ->orderBy('role', 'desc')
            ->orderBy('username')
            ->get()
            ->map(fn (User $u) => [
                'id' => $u->id,
                'username' => $u->username,
                'email' => $u->email,
                'role' => $u->role,
                'perusahaan' => ($u->role === User::SUPERVISOR_UMUM ? $u : $u->supervisor)?->nama_instansi,
            ]);

        return response()->json(['data' => $akun]);
    }

    public function masuk(Request $request, User $user): JsonResponse
    {
        $this->cekKunci($request);

        abort_unless(in_array($user->role, User::MOBILE_ROLES, true), 403, 'Hanya akun aplikasi mobile.');

        return response()->json([
            'message' => "Masuk sebagai {$user->username} (dev)",
            'user' => $user->toApiArray(),
            'access_token' => $user->createToken('dev-masuk-sebagai')->plainTextToken,
        ]);
    }

    private function cekKunci(Request $request): void
    {
        abort_unless(hash_equals((string) config('app.dev_masuk_kunci'), (string) $request->header('X-Dev-Kunci')), 403);
    }
}
