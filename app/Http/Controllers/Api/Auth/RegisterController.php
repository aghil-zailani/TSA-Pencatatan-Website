<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Api\SupervisorUmum\PerusahaanController;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Throwable;

/** Registrasi perusahaan baru: membuat akun supervisor umum beserta identitas perusahaannya. */
class RegisterController extends Controller
{
    public function register(Request $request): JsonResponse
    {
        $validated = $request->validate(PerusahaanController::rules() + [
            'username' => ['required', ...User::USERNAME_RULES, 'unique:users,username'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:6', 'confirmed'],
        ]);

        $validated['foto_instansi'] = $request->file('foto_instansi')?->store('foto_instansi', 'public');

        try {
            $user = User::create(['role' => User::SUPERVISOR_UMUM] + $validated);
        } catch (Throwable $e) {
            if ($validated['foto_instansi']) {
                Storage::disk('public')->delete($validated['foto_instansi']);
            }

            throw $e;
        }

        return response()->json([
            'message' => 'Registrasi berhasil',
            'user' => $user->toApiArray(),
            'token_type' => 'Bearer',
            'access_token' => $user->createToken('api-token-'.$user->id)->plainTextToken,
        ], 201);
    }
}
