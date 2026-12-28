<?php

namespace Tests\Feature;

use App\Models\Barang;
use App\Models\LaporanAPK;
use App\Models\Notifikasi;
use App\Models\QrCode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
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

        $this->postJson('/api/login-android', ['email' => 'insp-alpha@example.com', 'password' => 'password123'])
            ->assertOk()
            ->assertJsonPath('user.role', 'inspektor')
            ->assertJsonPath('user.perusahaan.nama_instansi', 'PT alpha')
            ->assertJsonStructure(['access_token']);

        $this->postJson('/api/login-android', ['email' => 'gudang@example.com', 'password' => 'password123'])
            ->assertForbidden();

        $this->postJson('/api/login-android', ['email' => 'insp-alpha@example.com', 'password' => 'salah'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        $this->postJson('/api/login-android', ['username' => 'insp-alpha', 'password' => 'password123'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');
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

    public function test_supervisor_umum_manages_barang_with_a_qr_per_unit(): void
    {
        Storage::fake('public');
        $alpha = $this->perusahaan('alpha');
        $this->actingAs($alpha, 'sanctum');

        $response = $this->postJson('/api/supervisor-umum/barang', [
            'nama_barang' => 'APAR Powder 6Kg',
            'tipe_barang_kategori' => 'APAR',
            'jumlah_barang' => 2,
            'media' => 'Powder',
            'lokasi' => 'Lobi',
        ])->assertCreated();

        $id = $response->json('data.id_barang');
        $this->assertSame("SU{$alpha->id}-APAR-0001", $id);
        $this->assertSame(["{$id}-001", "{$id}-002"], array_column($response->json('data.qr_codes'), 'nomor_identifikasi'));
        Storage::disk('public')->assertExists(["qrcodes/{$id}-001.png", "qrcodes/{$id}-002.png"]);
        $this->assertDatabaseHas('barangs', [
            'id_barang' => $id, 'supervisor_umum_id' => $alpha->id, 'tipe_barang' => 'Barang Jadi',
            'media' => 'Powder', 'satuan' => 'unit', 'lokasi' => 'Lobi',
        ]);

        $this->getJson('/api/barangs')->assertOk()->assertJsonCount(2, 'data');
        $this->postJson('/api/supervisor-umum/scan-qr', ['nomor_identifikasi' => "ID Barang: {$id}
Nomor Identifikasi: {$id}-002"])
            ->assertOk()->assertJsonPath('status', 'exists');

        $this->putJson("/api/supervisor-umum/barang/{$id}", ['lokasi' => 'Gudang', 'jumlah_barang' => 3])
            ->assertOk()->assertJsonPath('data.lokasi', 'Gudang')->assertJsonCount(3, 'data.qr_codes');
        $this->putJson("/api/supervisor-umum/barang/{$id}", ['jumlah_barang' => 1])
            ->assertUnprocessable()->assertJsonValidationErrors('jumlah_barang');

        $this->actingAs($this->perusahaan('beta'), 'sanctum');
        $this->putJson("/api/supervisor-umum/barang/{$id}", ['lokasi' => 'Curian'])->assertNotFound();
        $this->deleteJson("/api/supervisor-umum/barang/{$id}")->assertNotFound();

        $this->actingAs($alpha, 'sanctum');
        $this->deleteJson("/api/supervisor-umum/barang/{$id}")->assertOk();
        $this->assertDatabaseMissing('barangs', ['id_barang' => $id]);
        $this->assertDatabaseMissing('qr_codes', ['id_barang' => $id]);
        Storage::disk('public')->assertMissing("qrcodes/{$id}-001.png");
    }

    public function test_old_format_barang_and_inspection_status_per_unit(): void
    {
        $alpha = $this->perusahaan('alpha');
        Barang::create([
            'id_barang' => 'APARCO-101125', 'nama_barang' => 'APAR CO2 3Kg', 'tipe_barang' => 'APAR',
            'kondisi' => 'bagus', 'jumlah_barang' => 2, 'supervisor_umum_id' => $alpha->id,
        ]);
        QrCode::create(['id_barang' => 'APARCO-101125', 'nomor_identifikasi' => 'APAR-CO2-001']);
        QrCode::create(['id_barang' => 'APARCO-101125', 'nomor_identifikasi' => 'APAR-CO2-002']);

        $this->actingAs($alpha, 'sanctum');
        $this->getJson('/api/barangs')->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.tipe_barang_kategori', 'APAR');
        $this->getJson('/api/barang/ringkasan')->assertOk()
            ->assertJsonPath('apar.total', 2)->assertJsonPath('apar.baik', 2);

        $this->actingAs($this->inspektor('insp_alpha', $alpha), 'sanctum');
        $this->postJson('/api/laporan-apk', [
            'qr_code_data' => 'APAR-CO2-001', 'tanggal_inspeksi' => now()->toDateString(), 'lokasi_alat' => 'Lobi',
            'kondisi_fisik' => 'Good', 'tindakan' => 'Good', 'selang' => 'Good', 'pressure_gauge' => 'Good', 'safety_pin' => 'Good',
        ])->assertCreated()->assertJsonPath('tipe_terdeteksi', 'APAR');

        $this->getJson('/api/barang/APAR-CO2-001')->assertJsonPath('data.inspection_status.is_due', false);
        $this->getJson('/api/barang/APAR-CO2-002')->assertJsonPath('data.inspection_status.is_due', true);
        $this->getJson('/api/barang/detail/APAR-CO2-002')->assertJsonPath('data.laporan_terakhir', null);

        // Laporan yang ditolak membuat unit kembali perlu diinspeksi.
        LaporanAPK::where('id_qr', 'APAR-CO2-001')->update(['status' => 'Ditolak']);
        $this->getJson('/api/barang/APAR-CO2-001')
            ->assertJsonPath('data.inspection_status.is_due', true)
            ->assertJsonPath('data.inspection_status.next_inspection', null);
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
        $this->getJson('/api/supervisor-umum/laporan/menunggu')->assertOk()
            ->assertJsonPath('jumlah', 1)
            ->assertJsonPath('terbaru.id', $laporan->id_laporan_pemeliharaan);
        $url = "/api/supervisor-umum/laporan/{$laporan->id_laporan_pemeliharaan}/validasi";
        $this->postJson($url, ['status' => 'Ditolak'])->assertUnprocessable();
        $this->postJson($url, ['status' => 'Diterima'])->assertOk()
            ->assertJsonPath('data.status', 'Diterima')
            ->assertJsonPath('perlu_pengajuan.jenis', 'Perbaikan');
        $this->postJson($url, ['status' => 'Ditolak', 'catatan_validasi' => 'x'])->assertUnprocessable();
        $this->getJson('/api/supervisor-umum/laporan/menunggu')->assertJsonPath('jumlah', 0)->assertJsonPath('terbaru', null);

        // Laporan baru dan validasi; tiket baru dibuat saat SU mengajukannya.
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

    public function test_mobile_user_changes_password_with_current_password_and_logs_out(): void
    {
        $insp = $this->inspektor('insp-alpha', $this->perusahaan('alpha'));
        $token = $insp->createToken('mobile')->plainTextToken;
        $headers = ['Authorization' => "Bearer {$token}"];

        $this->putJson('/api/user/update', [
            'current_password' => 'salah',
            'password' => 'passwordbaru',
            'password_confirmation' => 'passwordbaru',
        ], $headers)->assertUnprocessable()->assertJsonValidationErrors('current_password');

        $this->putJson('/api/user/update', [
            'current_password' => 'password123',
            'password' => 'pendek',
            'password_confirmation' => 'pendek',
        ], $headers)->assertUnprocessable()->assertJsonValidationErrors('password');

        $this->putJson('/api/user/update', [
            'current_password' => 'password123',
            'password' => 'passwordbaru',
            'password_confirmation' => 'passwordbaru',
        ], $headers)->assertOk();
        $this->assertTrue(Hash::check('passwordbaru', $insp->fresh()->password));

        $this->postJson('/api/logout', [], $headers)->assertOk();
        $this->assertSame(0, $insp->tokens()->count());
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
