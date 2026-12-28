<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return response()->json(['user' => $request->user()->toApiArray()]);
    }

    /**
     * Ubah password akun sendiri (wajib menyertakan password lama);
     * akun mobile juga boleh mengubah username.
     */
    public function update(Request $request): JsonResponse
    {
        $user = $request->user();
        $rules = [
            'current_password' => ['required_with:password', 'current_password:sanctum'],
            'password' => ['sometimes', 'required', ...User::PASSWORD_RULES],
        ];

        if (in_array($user->role, User::MOBILE_ROLES, true)) {
            $rules['username'] = ['sometimes', 'required', 'string', Rule::unique('users')->ignore($user->id)];
        }

        $data = $request->validate($rules, [
            'current_password.current_password' => 'Password lama salah.',
            'current_password.required_with' => 'Password lama wajib diisi.',
            'password.min' => 'Password baru minimal 8 karakter.',
            'password.confirmed' => 'Konfirmasi password baru tidak sama.',
        ]);

        $user->update(collect($data)->except('current_password')->all());

        return response()->json([
            'message' => 'Akun berhasil diperbarui',
            'user' => $user->toApiArray(),
        ]);
    }
}
