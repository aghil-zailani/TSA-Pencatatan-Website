<?php

namespace Tests\Feature;

use App\Models\Barang;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WebLoginRoleTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_internal_roles_can_log_in_to_the_web(): void
    {
        foreach (['supervisor_umum', 'inspektor'] as $role) {
            $user = $this->user($role);

            $this->post('/login', ['login_id' => (string) $user->id, 'password' => 'password123'])
                ->assertSessionHas('loginError');
            $this->assertGuest();
        }

        $supervisor = $this->user('supervisor');
        $this->post('/login', ['login_id' => (string) $supervisor->id, 'password' => 'password123'])
            ->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($supervisor);
    }

    public function test_web_users_only_see_tsa_barang(): void
    {
        $perusahaan = $this->user('supervisor_umum');
        Barang::create(['id_barang' => 'LUAR-1', 'nama_barang' => 'APAR Luar', 'supervisor_umum_id' => $perusahaan->id]);
        Barang::create(['id_barang' => 'TSA-1', 'nama_barang' => 'APAR TSA']);

        $this->actingAs($this->user('staff_gudang'));

        $this->assertSame(['TSA-1'], Barang::pluck('id_barang')->all());
    }

    private function user(string $role): User
    {
        return User::create([
            'username' => $role,
            'email' => "{$role}@example.com",
            'password' => 'password123',
            'role' => $role,
        ]);
    }
}
