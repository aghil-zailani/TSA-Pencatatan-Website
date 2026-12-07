<?php

namespace App\Http\Controllers\Api\SupervisorUmum;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Akun inspektor milik perusahaan supervisor umum yang login. */
class InspektorController extends Controller
{
    private const KOLOM = ['id', 'username', 'email', 'no_hp', 'role', 'created_at'];

    public function index(Request $request): JsonResponse
    {
        return response()->json(['inspectors' => $this->inspektor($request)->get(self::KOLOM)]);
    }

    public function store(Request $request): JsonResponse
    {
        $inspector = $this->inspektor($request)->create(
            ['role' => User::INSPEKTOR] + $request->validate($this->rules())
        );

        return response()->json([
            'message' => 'Inspektor berhasil ditambahkan',
            'inspector' => $inspector->only(self::KOLOM),
        ], 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $inspector = $this->inspektor($request)->findOrFail($id);
        $validated = $request->validate($this->rules($inspector));

        if ($validated === []) {
            return response()->json(['message' => 'Minimal satu field harus dikirim untuk diperbarui.'], 422);
        }

        $inspector->update($validated);

        return response()->json([
            'message' => 'Data inspektor berhasil diperbarui',
            'inspector' => $inspector->only(self::KOLOM),
        ]);
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $this->inspektor($request)->findOrFail($id)->delete();

        return response()->json(['message' => 'Inspektor berhasil dihapus']);
    }

    private function inspektor(Request $request): HasMany
    {
        return $request->user()->inspectors()->where('role', User::INSPEKTOR);
    }

    /** Aturan validasi; saat ubah ($inspector diisi) semua field opsional. */
    private function rules(?User $inspector = null): array
    {
        $isi = $inspector ? ['sometimes', 'required'] : ['required'];

        return [
            'username' => [...$isi, ...User::USERNAME_RULES, Rule::unique('users', 'username')->ignore($inspector?->id)],
            'email' => [...$isi, 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($inspector?->id)],
            'no_hp' => [...$isi, 'string', 'max:20'],
            'password' => [...$isi, 'string', 'min:8', 'confirmed'],
        ];
    }
}
