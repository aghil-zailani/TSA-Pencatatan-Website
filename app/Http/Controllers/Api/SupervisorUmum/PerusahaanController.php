<?php

namespace App\Http\Controllers\Api\SupervisorUmum;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** Identitas perusahaan, disimpan pada akun supervisor umum. */
class PerusahaanController extends Controller
{
    public static function rules(bool $wajib = true): array
    {
        $isi = $wajib ? 'required' : 'sometimes';

        return [
            'nama_instansi' => [$isi, 'string', 'max:255'],
            'lokasi_instansi' => [$isi, 'string', 'max:1000'],
            'nama_kontak' => ['nullable', 'string', 'max:255'],
            'no_hp' => ['nullable', 'string', 'max:20'],
            'foto_instansi' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ];
    }

    public function show(Request $request): JsonResponse
    {
        return response()->json(['perusahaan' => $request->user()->perusahaanArray()]);
    }

    public function update(Request $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validate(self::rules(wajib: false));

        if ($request->hasFile('foto_instansi')) {
            $fotoLama = $user->foto_instansi;
            $validated['foto_instansi'] = $request->file('foto_instansi')->store('foto_instansi', 'public');
        } else {
            unset($validated['foto_instansi']);
        }

        $user->update($validated);

        if (isset($fotoLama)) {
            Storage::disk('public')->delete($fotoLama);
        }

        return response()->json([
            'message' => 'Identitas perusahaan berhasil diperbarui',
            'perusahaan' => $user->perusahaanArray(),
        ]);
    }
}
