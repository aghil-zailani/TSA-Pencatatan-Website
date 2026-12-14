<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DevMasukSebagaiTest extends TestCase
{
    use RefreshDatabase;

    public function test_dev_switch_needs_the_key_and_only_logs_in_as_mobile_accounts(): void
    {
        $su = User::create([
            'username' => 'su_alpha', 'email' => 'su@alpha.test', 'password' => 'password123',
            'role' => User::SUPERVISOR_UMUM, 'nama_instansi' => 'PT Alpha',
        ]);
        $insp = User::create([
            'username' => 'insp_alpha', 'email' => 'insp@alpha.test', 'password' => 'password123',
            'role' => User::INSPEKTOR, 'supervisor_umum_id' => $su->id,
        ]);
        $gudang = User::create([
            'username' => 'gudang', 'email' => 'gudang@tsa.test', 'password' => 'password123', 'role' => 'staff_gudang',
        ]);

        $this->getJson('/api/dev/akun')->assertForbidden();
        $this->getJson('/api/dev/akun', ['X-Dev-Kunci' => 'salah'])->assertForbidden();
        $this->postJson("/api/dev/masuk-sebagai/{$insp->id}")->assertForbidden();

        $kunci = ['X-Dev-Kunci' => 'kunci-uji'];
        $this->getJson('/api/dev/akun', $kunci)->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.perusahaan', 'PT Alpha')
            ->assertJsonPath('data.1.perusahaan', 'PT Alpha');
        $this->postJson("/api/dev/masuk-sebagai/{$gudang->id}", [], $kunci)->assertForbidden();

        $token = $this->postJson("/api/dev/masuk-sebagai/{$insp->id}", [], $kunci)->assertOk()
            ->assertJsonPath('user.role', 'inspektor')
            ->json('access_token');
        $this->getJson('/api/user', ['Authorization' => "Bearer {$token}"])
            ->assertOk()->assertJsonPath('user.username', 'insp_alpha');
    }
}
