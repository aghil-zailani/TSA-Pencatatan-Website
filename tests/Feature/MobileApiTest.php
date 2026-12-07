<?php

namespace Tests\Feature;

use App\Models\Barang;
use App\Models\LaporanAPK;
use App\Models\Notifikasi;
use App\Models\QrCode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MobileApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_android_returns_company_identity_and_rejects_web_roles(): void
    {
        $perusahaan = $this->perusahaan('alpha');
        $this->inspektor('insp-alpha', $perusahaan);
        $this->user('gudang', 'staff_gudang');

        $this->postJson('/api/login-android', ['username' => 'insp-alpha', 'password' => 'password123'])
            ->assertOk()
            ->assertJsonPath('user.role', 'inspektor')
            ->assertJsonPath('user.perusahaan.nama_instansi', 'PT alpha')
            ->assertJsonStructure(['access_token']);

        $this->postJson('/api/login-android', ['username' => 'gudang', 'password' => 'password123'])
            ->assertForbidden();

        $this->postJson('/api/login-android', ['username' => 'insp-alpha', 'password' => 'salah'])
            ->assertUnprocessable();
    }

    public function test_unauthenticated_and_wrong_role_requests_get_json_errors(): void
    {
        $this->get('/api/barangs')->assertUnauthorized()->assertJsonPath('message', 'Unauthenticated.');

        $this->actingAs($this->perusahaan('alpha'), 'sanctum');
        $this->post('/api/laporan-apk', [])->assertForbidden()->assertJsonStructure(['message']);
    }

    public function test_each_company_only_sees_its_own_barang(): void
    {
        $alpha = $this->perusahaan('alpha');
        $beta = $this->perusahaan('beta');
        $this->barang('ALPHA-APAR-1', 'APAR', $alpha);
        $this->barang('BETA-HYD-1', 'HYDRANT', $beta);
        $this->barang('TSA-APAR-1', 'APAR');

        $this->actingAs($this->inspektor('insp-alpha', $alpha), 'sanctum');
        $this->getJson('/api/barangs')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.nomor_identifikasi', 'ALPHA-APAR-1');
        $this->getJson('/api/barang/ringkasan')->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('apar.total', 1)
            ->assertJsonPath('hydrant.total', 0);
        $this->getJson('/api/barang/ALPHA-APAR-1')->assertOk()->assertJsonPath('status', 'valid');
        $this->getJson('/api/barang/BETA-HYD-1')->assertNotFound();
        $this->getJson('/api/barang/detail/TSA-APAR-1')->assertNotFound();

        $this->actingAs($this->inspektor('insp-tsa'), 'sanctum');
        $this->getJson('/api/barangs')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.nomor_identifikasi', 'TSA-APAR-1');
    }

    public function test_supervisor_umum_manages_barang_with_generated_qr(): void
    {
        Storage::fake('public');
        $alpha = $this->perusahaan('alpha');
        $this->actingAs($alpha, 'sanctum');

        $response = $this->postJson('/api/supervisor-umum/barang', [
            'nama_barang' => 'APAR Powder 6Kg',
            'tipe_barang_kategori' => 'APAR',
            'lokasi' => 'Lobi',
        ])->assertCreated();

        $id = $response->json('data.id_barang');
        $this->assertSame("SU{$alpha->id}-APAR-0001", $id);
        $this->assertSame($id, $response->json('data.nomor_identifikasi'));
        $this->assertNotNull($response->json('data.qr_code_url'));
        Storage::disk('public')->assertExists("qrcodes/{$id}.png");
        $this->assertDatabaseHas('barangs', ['id_barang' => $id, 'supervisor_umum_id' => $alpha->id, 'lokasi' => 'Lobi']);

        $this->postJson('/api/supervisor-umum/scan-qr', ['nomor_identifikasi' => "ID Barang: {$id}\nNomor Identifikasi: {$id}"])
            ->assertOk()->assertJsonPath('status', 'exists');

        $this->putJson("/api/supervisor-umum/barang/{$id}", ['lokasi' => 'Gudang'])
            ->assertOk()->assertJsonPath('data.lokasi', 'Gudang');

        $this->actingAs($this->perusahaan('beta'), 'sanctum');
        $this->putJson("/api/supervisor-umum/barang/{$id}", ['lokasi' => 'Curian'])->assertNotFound();
        $this->deleteJson("/api/supervisor-umum/barang/{$id}")->assertNotFound();

        $this->actingAs($alpha, 'sanctum');
        $this->deleteJson("/api/supervisor-umum/barang/{$id}")->assertOk();
        $this->assertDatabaseMissing('barangs', ['id_barang' => $id]);
        $this->assertDatabaseMissing('qr_codes', ['nomor_identifikasi' => $id]);
        Storage::disk('public')->assertMissing("qrcodes/{$id}.png");
    }

    public function test_hydrant_report_is_saved_and_validated_by_its_supervisor_umum(): void
    {
        $alpha = $this->perusahaan('alpha');
        $this->barang('ALPHA-HYD-1', 'HYDRANT', $alpha);

        $this->actingAs($this->inspektor('insp-alpha', $alpha), 'sanctum');
        $this->postJson('/api/laporan-apk', [
            'qr_code_data' => 'alpha-hyd-1',
            'tanggal_inspeksi' => '2026-12-01',
            'lokasi_alat' => 'Parkiran',
            'kondisi_fisik' => 'Korosif',
            'tindakan' => 'Repair',
        ])->assertUnprocessable()->assertJsonValidationErrors('catatan_tindakan');

        $this->postJson('/api/laporan-apk', [
            'qr_code_data' => 'alpha-hyd-1',
            'tanggal_inspeksi' => '2026-12-01',
            'lokasi_alat' => 'Parkiran',
            'kondisi_fisik' => 'Korosif',
            'tindakan' => 'Repair',
            'catatan_tindakan' => 'Ganti katup',
            'tekanan_air' => 'Low',
            'katup' => 'Stuck',
            'selang_hydrant' => 'Crack',
        ])->assertCreated()->assertJsonPath('tipe_terdeteksi', 'HYDRANT');

        $laporan = LaporanAPK::withoutGlobalScopes()->sole();
        $this->assertSame(['Low', 'Stuck', 'Crack'], [$laporan->tekanan_air, $laporan->katup, $laporan->selang_hydrant]);
        $this->assertSame('korosif', Barang::withoutGlobalScopes()->find('ALPHA-HYD-1')->kondisi);

        $this->getJson('/api/laporan-apk/terakhir/ALPHA-HYD-1')->assertOk()->assertJsonPath('data.katup', 'Stuck');

        $this->actingAs($this->perusahaan('beta'), 'sanctum');
        $this->getJson('/api/supervisor-umum/laporan')->assertOk()->assertJsonCount(0, 'data');
        $this->postJson("/api/supervisor-umum/laporan/{$laporan->id_laporan_pemeliharaan}/validasi", ['status' => 'Diterima'])
            ->assertNotFound();

        $this->actingAs($alpha, 'sanctum');
        $this->getJson('/api/supervisor-umum/laporan?status=Pending')->assertOk()->assertJsonCount(1, 'data');
        $url = "/api/supervisor-umum/laporan/{$laporan->id_laporan_pemeliharaan}/validasi";
        $this->postJson($url, ['status' => 'Ditolak'])->assertUnprocessable();
        $this->postJson($url, ['status' => 'Diterima'])->assertOk()->assertJsonPath('data.status', 'Diterima');
        $this->postJson($url, ['status' => 'Ditolak', 'catatan_validasi' => 'x'])->assertUnprocessable();

        $this->getJson('/api/notifikasi')->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_supervisor_umum_updates_company_identity(): void
    {
        Storage::fake('public');
        $alpha = $this->perusahaan('alpha');
        $alpha->update(['foto_instansi' => UploadedFile::fake()->image('lama.png')->store('foto_instansi', 'public')]);
        $fotoLama = $alpha->foto_instansi;

        $this->actingAs($alpha, 'sanctum');
        $this->post('/api/supervisor-umum/perusahaan', [
            'nama_instansi' => 'PT Alpha Baru',
            'nama_kontak' => 'Budi',
            'foto_instansi' => UploadedFile::fake()->image('baru.png'),
        ])->assertOk()
            ->assertJsonPath('perusahaan.nama_instansi', 'PT Alpha Baru')
            ->assertJsonPath('perusahaan.nama_kontak', 'Budi')
            ->assertJsonPath('perusahaan.lokasi_instansi', 'Kota alpha');

        Storage::disk('public')->assertMissing($fotoLama);
        Storage::disk('public')->assertExists($alpha->fresh()->foto_instansi);

        $this->actingAs($this->inspektor('insp-alpha', $alpha), 'sanctum');
        $this->postJson('/api/supervisor-umum/perusahaan', ['nama_instansi' => 'X'])->assertForbidden();
        $this->getJson('/api/user')->assertOk()->assertJsonPath('user.perusahaan.nama_instansi', 'PT Alpha Baru');
    }

    public function test_generated_notifications_only_cover_own_company(): void
    {
        $alpha = $this->perusahaan('alpha');
        $this->barang('ALPHA-APAR-1', 'APAR', $alpha);
        $this->barang('TSA-APAR-1', 'APAR');

        $this->actingAs($this->inspektor('insp-alpha', $alpha), 'sanctum');
        $this->postJson('/api/notifikasi/generate')->assertOk();

        $this->assertSame(['ALPHA-APAR-1'], Notifikasi::withoutGlobalScopes()->pluck('barang_id')->all());
        $this->getJson('/api/notifikasi')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.judul', 'Barang Belum Pernah Dicek ❌');
    }

    private function user(string $username, string $role, array $extra = []): User
    {
        return User::create($extra + [
            'username' => $username,
            'email' => "{$username}@example.com",
            'password' => 'password123',
            'role' => $role,
        ]);
    }

    private function perusahaan(string $nama): User
    {
        return $this->user("su-{$nama}", User::SUPERVISOR_UMUM, [
            'nama_instansi' => "PT {$nama}",
            'lokasi_instansi' => "Kota {$nama}",
        ]);
    }

    private function inspektor(string $username, ?User $perusahaan = null): User
    {
        return $this->user($username, User::INSPEKTOR, ['supervisor_umum_id' => $perusahaan?->id]);
    }

    private function barang(string $nomor, string $kategori, ?User $perusahaan = null): Barang
    {
        $barang = Barang::create([
            'id_barang' => $nomor,
            'nama_barang' => "{$kategori} {$nomor}",
            'tipe_barang_kategori' => $kategori,
            'kondisi' => 'baik',
            'supervisor_umum_id' => $perusahaan?->id,
        ]);
        QrCode::create(['id_barang' => $nomor, 'nomor_identifikasi' => $nomor]);

        return $barang;
    }
}
