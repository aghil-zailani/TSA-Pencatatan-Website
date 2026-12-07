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

    /** Ubah password akun sendiri; akun mobile juga boleh mengubah username. */
    public function update(Request $request): JsonResponse
    {
        $user = $request->user();
        $rules = ['password' => ['sometimes', 'required', 'min:4']];

        if (in_array($user->role, User::MOBILE_ROLES, true)) {
            $rules['username'] = ['sometimes', 'required', 'string', Rule::unique('users')->ignore($user->id)];
        }

        $user->update($request->validate($rules));

        return response()->json([
            'message' => 'Akun berhasil diperbarui',
            'user' => $user->toApiArray(),
        ]);
    }
}
