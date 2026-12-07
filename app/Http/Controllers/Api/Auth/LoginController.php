<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class LoginController extends Controller
{
    /** Login dengan ID user. */
    public function login(Request $request): JsonResponse
    {
        $request->validate([
            'id' => 'required|string',
            'password' => 'required|string',
        ]);

        $user = $this->cekPassword(User::find($request->id), $request->password, 'id', 'ID Perusahaan atau Password salah.');

        return $this->berhasil($user, ['token_type' => 'Bearer']);
    }

    /** Login aplikasi mobile dengan username; hanya supervisor umum dan inspektor. */
    public function loginAndroid(Request $request): JsonResponse
    {
        $request->validate([
            'username' => 'required|string',
            'password' => 'required|string',
        ]);

        $user = $this->cekPassword(
            User::where('username', $request->username)->first(),
            $request->password,
            'username',
            'Username atau Password salah.',
        );

        if (! in_array($user->role, User::MOBILE_ROLES, true)) {
            return response()->json(['message' => 'Akun ini tidak memiliki akses ke aplikasi mobile.'], 403);
        }

        return $this->berhasil($user);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Berhasil logout dari API']);
    }

    private function cekPassword(?User $user, string $password, string $field, string $pesan): User
    {
        if (! $user || ! Hash::check($password, $user->password)) {
            throw ValidationException::withMessages([$field => [$pesan]]);
        }

        return $user;
    }

    private function berhasil(User $user, array $tambahan = []): JsonResponse
    {
        return response()->json([
            'message' => 'Login berhasil',
            'user' => $user->toApiArray(),
            'access_token' => $user->createToken('api-token-'.$user->id)->plainTextToken,
        ] + $tambahan);
    }
}
