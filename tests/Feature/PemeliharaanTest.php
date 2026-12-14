<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureSingleActiveSession;
use App\Models\Barang;
use App\Models\LaporanAPK;
use App\Models\Notifikasi;
use App\Models\QrCode;
use App\Models\TiketPemeliharaan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class PemeliharaanTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    public function test_accepted_refill_report_waits_for_the_company_to_request_a_mandiri_ticket_that_locks_the_unit(): void
    {
        $alpha = $this->perusahaan('alpha');
        $insp = $this->inspektor('insp_alpha', $alpha);
        $this->barangApar('APAR-A', $alpha, unit: 2);
        $laporan = $this->lapor($insp, 'APAR-A-001', 'Good', 'Isi Ulang');

        $this->actingAs($alpha, 'sanctum');
        $this->getJson('/api/supervisor-umum/laporan')->assertJsonPath('data.0.butuh_pemeliharaan', true);
        $url = "/api/supervisor-umum/laporan/{$laporan->id_laporan_pemeliharaan}/validasi";
        $this->postJson($url, ['status' => 'Diterima'])->assertOk()
            ->assertJsonPath('perlu_pengajuan.jenis', 'Isi Ulang')
            ->assertJsonPath('perlu_pengajuan.id_laporan', $laporan->id_laporan_pemeliharaan);

        // Menerima laporan hanya verifikasi: unit menunggu pengajuan dari SU.
        $this->assertSame(0, TiketPemeliharaan::count());
        $this->getJson('/api/barangs')->assertJsonPath('data.0.status_unit', 'Perlu tindakan')
            ->assertJsonPath('data.0.perlu_pengajuan.jenis', 'Isi Ulang')
            ->assertJsonPath('data.1.perlu_pengajuan', null);
        $this->getJson('/api/barang/ringkasan')->assertJsonPath('pemeliharaan.perlu_diajukan', 1);
        $this->getJson('/api/barang/detail/APAR-A-001')->assertJsonPath('data.perlu_pengajuan.jenis', 'Isi Ulang');
        $this->getJson('/api/supervisor-umum/laporan')->assertJsonPath('data.0.bisa_ajukan_pemeliharaan', true);
        $this->getJson('/api/supervisor-umum/pemeliharaan/perlu-diajukan')
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.qr_code', 'APAR-A-001');

        $tiket = $this->ajukan($laporan, 'Mandiri')
            ->assertJsonPath('data.jenis', 'Isi Ulang')
            ->assertJsonPath('data.status', 'Dikerjakan mandiri')
            ->assertJsonPath('data.status_unit', 'Dalam pemeliharaan')
            ->json('data');
        $this->postJson('/api/supervisor-umum/pemeliharaan', [
            'id_laporan' => $laporan->id_laporan_pemeliharaan, 'jenis' => 'Isi Ulang', 'pengerjaan' => 'TSA',
        ])->assertUnprocessable();
        $this->getJson('/api/supervisor-umum/pemeliharaan/perlu-diajukan')->assertJsonCount(0, 'data');

        $this->getJson('/api/barangs')->assertJsonPath('data.0.status_unit', 'Dalam pemeliharaan')
            ->assertJsonPath('data.1.status_unit', 'Aktif');
        $this->getJson('/api/barang/ringkasan')->assertJsonPath('pemeliharaan.dalam_pemeliharaan', 1);
        $this->getJson('/api/barang/detail/APAR-A-001')->assertJsonPath('data.tiket.id', $tiket['id']);

        // Unit yang sedang dipelihara tidak bisa diinspeksi.
        $this->actingAs($insp, 'sanctum');
        $this->getJson('/api/barang/APAR-A-001')
            ->assertJsonPath('data.inspection_status.is_due', false)
            ->assertJsonPath('data.inspection_status.dalam_pemeliharaan', true);
        $this->postJson('/api/laporan-apk', $this->isiLaporan('APAR-A-001', 'Good', 'Good'))->assertUnprocessable();

        // Isi ulang wajib mencatat tanggal isi ulang dan kedaluwarsa.
        $this->travel(1)->minutes();
        $this->actingAs($alpha, 'sanctum');
        $selesai = "/api/supervisor-umum/pemeliharaan/{$tiket['id']}/selesai";
        $this->post($selesai, ['foto' => UploadedFile::fake()->image('bukti.jpg')], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors(['tanggal_isi_ulang', 'tanggal_kedaluwarsa']);
        $this->post($selesai, [
            'foto' => UploadedFile::fake()->image('bukti.jpg'),
            'tanggal_isi_ulang' => now()->toDateString(),
            'tanggal_kedaluwarsa' => now()->subDay()->toDateString(),
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('tanggal_kedaluwarsa');
        $this->post($selesai, [
            'foto' => UploadedFile::fake()->image('bukti.jpg'),
            'tanggal_isi_ulang' => now()->toDateString(),
            'tanggal_kedaluwarsa' => now()->addYear()->toDateString(),
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('data.status', 'Selesai');

        $qr = QrCode::where('nomor_identifikasi', 'APAR-A-001')->first();
        $this->assertSame(now()->addYear()->toDateString(), $qr->tanggal_kedaluwarsa->toDateString());
        $this->getJson('/api/barang/detail/APAR-A-001')
            ->assertJsonPath('data.status_unit', 'Aktif')
            ->assertJsonPath('data.tiket', null)
            ->assertJsonPath('data.tanggal_kedaluwarsa', now()->addYear()->format('d-m-Y'));

        // Setelah selesai, unit siap diinspeksi ulang.
        $this->travel(1)->minutes();
        $this->actingAs($insp, 'sanctum');
        $this->getJson('/api/barang/APAR-A-001')
            ->assertJsonPath('data.inspection_status.is_due', true)
            ->assertJsonPath('data.inspection_status.status_text', 'Selesai dipelihara, perlu inspeksi ulang');
        $this->postJson('/api/laporan-apk', $this->isiLaporan('APAR-A-001', 'Good', 'Good'))->assertCreated();
        $this->getJson('/api/barang/APAR-A-001')->assertJsonPath('data.inspection_status.is_due', false);
    }

    public function test_tsa_ticket_is_scheduled_done_on_the_web_and_confirmed_by_the_company(): void
    {
        $alpha = $this->perusahaan('alpha');
        $insp = $this->inspektor('insp_alpha', $alpha);
        $this->barangApar('APAR-B', $alpha);
        $laporan = $this->lapor($insp, 'APAR-B-001', 'Bad', 'Ganti', 'Tabung penyok');

        $this->actingAs($alpha, 'sanctum');
        $id = $this->terimaDanAjukan($laporan, 'TSA')
            ->assertJsonPath('data.status', 'Menunggu TSA')->assertJsonPath('data.catatan_laporan', 'Tabung penyok')->json('data.id');
        $this->getJson('/api/barang/ringkasan')->assertJsonPath('pemeliharaan.perlu_tindakan', 1);

        // Perusahaan lain tidak bisa melihat tiket ini.
        $this->actingAs($this->perusahaan('beta'), 'sanctum');
        $this->getJson("/api/supervisor-umum/pemeliharaan/{$id}")->assertNotFound();
        $this->getJson('/api/supervisor-umum/pemeliharaan')->assertJsonCount(0, 'data');

        // Gudang tidak boleh membuka halaman tiket; supervisor TSA melihat tiket semua klien.
        $this->sebagaiWeb($this->user('gudang', 'staff_gudang'));
        $this->get('/supervisor/tiket-pemeliharaan')->assertRedirect('/home');

        $tsa = $this->user('spv_tsa', 'supervisor');
        $this->sebagaiWeb($tsa);
        $this->get('/supervisor/tiket-pemeliharaan')->assertOk()->assertSee('APAR-B-001')->assertSee('PT alpha');
        $this->post("/supervisor/tiket-pemeliharaan/{$id}/selesai")->assertSessionHas('error');
        $this->post("/supervisor/tiket-pemeliharaan/{$id}/jadwal", ['tanggal_jadwal' => now()->addDays(2)->toDateString()])
            ->assertSessionHas('success');
        $this->post("/supervisor/tiket-pemeliharaan/{$id}/mulai")->assertSessionHas('success');

        // Pengerjaan tidak bisa diganti setelah TSA mulai.
        $this->actingAs($alpha, 'sanctum');
        $this->putJson("/api/supervisor-umum/pemeliharaan/{$id}/pengerjaan", ['pengerjaan' => 'Mandiri'])->assertUnprocessable();
        $this->postJson("/api/supervisor-umum/pemeliharaan/{$id}/konfirmasi")->assertUnprocessable();

        $this->sebagaiWeb($tsa);
        $this->post("/supervisor/tiket-pemeliharaan/{$id}/selesai", [
            'foto' => UploadedFile::fake()->image('baru.jpg'),
            'catatan' => 'Tabung diganti, stiker QR dipindah',
        ])->assertSessionHas('success');

        $this->actingAs($alpha, 'sanctum');
        $this->getJson("/api/supervisor-umum/pemeliharaan/{$id}")->assertJsonPath('data.status', 'Menunggu konfirmasi');
        $this->postJson("/api/supervisor-umum/pemeliharaan/{$id}/komplain", [])->assertUnprocessable();
        $this->postJson("/api/supervisor-umum/pemeliharaan/{$id}/komplain", ['alasan' => 'Segel belum terpasang'])
            ->assertOk()->assertJsonPath('data.status', 'Dikerjakan');

        $this->sebagaiWeb($tsa);
        $this->post("/supervisor/tiket-pemeliharaan/{$id}/selesai", ['foto' => UploadedFile::fake()->image('segel.jpg')])
            ->assertSessionHas('success');

        $this->actingAs($alpha, 'sanctum');
        $this->postJson("/api/supervisor-umum/pemeliharaan/{$id}/konfirmasi")
            ->assertOk()->assertJsonPath('data.status', 'Selesai')->assertJsonPath('data.status_unit', 'Aktif');
        $this->assertSame('baik', Barang::find('APAR-B')->kondisi);
        $this->assertGreaterThanOrEqual(4, Notifikasi::where('judul', 'like', '%Pemeliharaan%')->count());
    }

    public function test_switching_to_tsa_and_rejected_or_good_reports_do_not_create_tickets(): void
    {
        $alpha = $this->perusahaan('alpha');
        $insp = $this->inspektor('insp_alpha', $alpha);
        $this->barangApar('APAR-C', $alpha, unit: 3);
        $baik = $this->lapor($insp, 'APAR-C-001', 'Good', 'Good');
        $ditolak = $this->lapor($insp, 'APAR-C-002', 'Good', 'Isi Ulang');
        $isiUlang = $this->lapor($insp, 'APAR-C-003', 'Good', 'Isi Ulang');

        $this->actingAs($alpha, 'sanctum');
        $this->postJson("/api/supervisor-umum/laporan/{$baik->id_laporan_pemeliharaan}/validasi", ['status' => 'Diterima'])
            ->assertOk()->assertJsonPath('perlu_pengajuan', null);
        $this->postJson("/api/supervisor-umum/laporan/{$ditolak->id_laporan_pemeliharaan}/validasi", [
            'status' => 'Ditolak', 'catatan_validasi' => 'Foto buram',
        ])->assertOk()->assertJsonPath('perlu_pengajuan', null);
        $this->postJson('/api/supervisor-umum/pemeliharaan', [
            'id_laporan' => $ditolak->id_laporan_pemeliharaan, 'jenis' => 'Isi Ulang', 'pengerjaan' => 'Mandiri',
        ])->assertUnprocessable();
        $id = $this->terimaDanAjukan($isiUlang, 'Mandiri')->json('data.id');

        // Mandiri ke TSA wajib beralasan.
        $this->putJson("/api/supervisor-umum/pemeliharaan/{$id}/pengerjaan", ['pengerjaan' => 'TSA'])
            ->assertUnprocessable()->assertJsonValidationErrors('alasan');
        $this->putJson("/api/supervisor-umum/pemeliharaan/{$id}/pengerjaan", [
            'pengerjaan' => 'TSA', 'alasan' => 'Tabung bocor, tidak aman diisi sendiri',
        ])->assertOk()->assertJsonPath('data.status', 'Menunggu TSA')->assertJsonPath('data.bisa_ubah_pengerjaan', true)
            ->assertJsonPath('data.alasan_ke_tsa', 'Tabung bocor, tidak aman diisi sendiri');
        $this->postJson("/api/supervisor-umum/pemeliharaan/{$id}/selesai")->assertUnprocessable();

        $this->assertSame(1, TiketPemeliharaan::count());
        $this->getJson('/api/supervisor-umum/pemeliharaan?status=terbuka')->assertJsonCount(1, 'data');
        $this->getJson('/api/supervisor-umum/pemeliharaan?status=selesai')->assertJsonCount(0, 'data');
    }

    public function test_scheduled_tsa_ticket_needs_tsa_approval_to_switch_to_mandiri(): void
    {
        $alpha = $this->perusahaan('alpha');
        $insp = $this->inspektor('insp_alpha', $alpha);
        $tsa = $this->user('spv_tsa', 'supervisor');
        $this->barangApar('APAR-F', $alpha, unit: 1);
        $laporan = $this->lapor($insp, 'APAR-F-001', 'Good', 'Isi Ulang');

        $this->actingAs($alpha, 'sanctum');
        $id = $this->terimaDanAjukan($laporan, 'TSA')->json('data.id');
        $this->postJson("/api/supervisor-umum/pemeliharaan/{$id}/batal", ['alasan' => 'x'])->assertUnprocessable();

        $this->sebagaiWeb($tsa);
        $this->post("/supervisor/tiket-pemeliharaan/{$id}/jadwal", ['tanggal_jadwal' => now()->addDay()->toDateString()]);

        // Setelah dijadwalkan, SU tidak bisa langsung pindah ke Mandiri.
        $this->actingAs($alpha, 'sanctum');
        $this->putJson("/api/supervisor-umum/pemeliharaan/{$id}/pengerjaan", ['pengerjaan' => 'Mandiri'])
            ->assertUnprocessable()->assertJsonPath('message', 'TSA sudah menjadwalkan tiket ini. Ajukan pembatalan ke TSA.');
        $this->getJson("/api/supervisor-umum/pemeliharaan/{$id}")
            ->assertJsonPath('data.bisa_ubah_pengerjaan', false)->assertJsonPath('data.bisa_ajukan_pembatalan', true);
        $this->postJson("/api/supervisor-umum/pemeliharaan/{$id}/batal", [])->assertJsonValidationErrors('alasan');
        $this->postJson("/api/supervisor-umum/pemeliharaan/{$id}/batal", ['alasan' => 'Vendor lokal lebih cepat'])
            ->assertOk()->assertJsonPath('data.permintaan_batal', 'Vendor lokal lebih cepat')
            ->assertJsonPath('data.bisa_ajukan_pembatalan', false);
        $this->postJson("/api/supervisor-umum/pemeliharaan/{$id}/batal", ['alasan' => 'lagi'])->assertUnprocessable();

        // TSA harus menjawab dulu sebelum mulai; menolak butuh alasan.
        $this->sebagaiWeb($tsa);
        $this->get('/supervisor/tiket-pemeliharaan')->assertSee('Klien minta batal')->assertSee('Vendor lokal lebih cepat');
        $this->post("/supervisor/tiket-pemeliharaan/{$id}/mulai")->assertSessionHas('error');
        $this->post("/supervisor/tiket-pemeliharaan/{$id}/tolak-batal", [])->assertSessionHasErrors('catatan');
        $this->post("/supervisor/tiket-pemeliharaan/{$id}/tolak-batal", ['catatan' => 'Teknisi sudah berangkat'])
            ->assertSessionHas('success');

        $this->actingAs($alpha, 'sanctum');
        $this->getJson("/api/supervisor-umum/pemeliharaan/{$id}")
            ->assertJsonPath('data.status', 'Dijadwalkan')->assertJsonPath('data.permintaan_batal', null)
            ->assertJsonPath('data.catatan_tolak_batal', 'Teknisi sudah berangkat');
        $this->postJson("/api/supervisor-umum/pemeliharaan/{$id}/batal", ['alasan' => 'Mohon dipertimbangkan lagi'])->assertOk();

        // Disetujui: tiket pindah ke Mandiri dan hilang dari daftar TSA.
        $this->sebagaiWeb($tsa);
        $this->post("/supervisor/tiket-pemeliharaan/{$id}/setujui-batal")->assertSessionHas('success');
        $this->get('/supervisor/tiket-pemeliharaan')->assertDontSee('APAR-F-001');

        $this->actingAs($alpha, 'sanctum');
        $this->getJson("/api/supervisor-umum/pemeliharaan/{$id}")
            ->assertJsonPath('data.status', 'Dikerjakan mandiri')->assertJsonPath('data.pengerjaan', 'Mandiri')
            ->assertJsonPath('data.tanggal_jadwal', null)->assertJsonPath('data.permintaan_batal', null);
        $this->assertSame(1, Notifikasi::where('judul', 'like', 'Pembatalan Disetujui%')->count());
    }

    public function test_condition_is_kept_per_unit(): void
    {
        $alpha = $this->perusahaan('alpha');
        $insp = $this->inspektor('insp_alpha', $alpha);
        $this->barangApar('APAR-D', $alpha, unit: 2);
        $this->lapor($insp, 'APAR-D-001', 'Bad', 'Good');

        $this->actingAs($alpha, 'sanctum');
        $this->getJson('/api/barangs')
            ->assertJsonPath('data.0.kondisi', 'rusak')
            ->assertJsonPath('data.1.kondisi', 'baik');
        $this->getJson('/api/barang/ringkasan')->assertJsonPath('apar.baik', 1)->assertJsonPath('apar.perlu_cek', 1);
        $this->assertSame('rusak', Barang::find('APAR-D')->kondisi);

        // Kondisi yang diubah langsung di form barang berlaku untuk semua unit.
        $this->putJson('/api/supervisor-umum/barang/APAR-D', ['kondisi' => 'baik'])->assertOk();
        $this->getJson('/api/barangs')->assertJsonPath('data.0.kondisi', 'baik');
    }

    public function test_expiry_reminders_and_manual_refill_requests(): void
    {
        $alpha = $this->perusahaan('alpha');
        $this->barangApar('APAR-E', $alpha, unit: 2);
        QrCode::where('nomor_identifikasi', 'APAR-E-001')->update(['tanggal_kedaluwarsa' => now()->addDays(10)->toDateString()]);
        QrCode::where('nomor_identifikasi', 'APAR-E-002')->update(['tanggal_kedaluwarsa' => now()->addDays(90)->toDateString()]);

        $this->actingAs($alpha, 'sanctum');
        $this->postJson('/api/notifikasi/generate')->assertOk();
        $this->postJson('/api/notifikasi/generate')->assertOk();
        $this->assertSame(1, Notifikasi::where('judul', 'like', 'Isi Ulang Mendekati%')->count());
        $this->artisan('pemeliharaan:pengingat-kedaluwarsa')->assertSuccessful();
        $this->assertSame(1, Notifikasi::where('judul', 'like', 'Isi Ulang Mendekati%')->count());

        $this->postJson('/api/supervisor-umum/pemeliharaan', [
            'qr_code' => 'APAR-E-001', 'jenis' => 'Isi Ulang', 'pengerjaan' => 'TSA',
        ])->assertCreated()->assertJsonPath('data.status', 'Menunggu TSA');
        $this->postJson('/api/supervisor-umum/pemeliharaan', [
            'qr_code' => 'APAR-E-001', 'jenis' => 'Isi Ulang', 'pengerjaan' => 'Mandiri',
        ])->assertUnprocessable();

        $this->actingAs($this->perusahaan('beta'), 'sanctum');
        $this->postJson('/api/supervisor-umum/pemeliharaan', [
            'qr_code' => 'APAR-E-002', 'jenis' => 'Isi Ulang', 'pengerjaan' => 'TSA',
        ])->assertNotFound();
    }

    /** Login web tanpa kunci satu-sesi, karena sesi tes berganti tiap request. */
    private function sebagaiWeb(User $user): void
    {
        $this->withoutMiddleware(EnsureSingleActiveSession::class);
        $this->actingAs($user, 'web');
    }

    /** SU menerima laporan, lalu mengajukan pemeliharaannya. */
    private function terimaDanAjukan(LaporanAPK $laporan, string $pengerjaan): TestResponse
    {
        $this->postJson("/api/supervisor-umum/laporan/{$laporan->id_laporan_pemeliharaan}/validasi", ['status' => 'Diterima'])
            ->assertOk();

        return $this->ajukan($laporan, $pengerjaan);
    }

    private function ajukan(LaporanAPK $laporan, string $pengerjaan): TestResponse
    {
        return $this->postJson('/api/supervisor-umum/pemeliharaan', [
            'id_laporan' => $laporan->id_laporan_pemeliharaan,
            'jenis' => $laporan->fresh()->jenisPemeliharaan(),
            'pengerjaan' => $pengerjaan,
        ])->assertCreated();
    }

    private function lapor(User $insp, string $qr, string $kondisi, string $tindakan, ?string $catatan = null): LaporanAPK
    {
        $this->actingAs($insp, 'sanctum');
        $this->postJson('/api/laporan-apk', $this->isiLaporan($qr, $kondisi, $tindakan, $catatan))->assertCreated();

        return LaporanAPK::withoutGlobalScopes()->latest('id_laporan_pemeliharaan')->first();
    }

    private function isiLaporan(string $qr, string $kondisi, string $tindakan, ?string $catatan = null): array
    {
        return [
            'qr_code_data' => $qr, 'tanggal_inspeksi' => now()->toDateString(), 'lokasi_alat' => 'Lobi',
            'kondisi_fisik' => $kondisi, 'tindakan' => $tindakan, 'catatan_tindakan' => $catatan,
            'selang' => 'Good', 'pressure_gauge' => 'Good', 'safety_pin' => 'Good',
        ];
    }

    private function barangApar(string $id, User $perusahaan, int $unit = 1): void
    {
        Barang::create([
            'id_barang' => $id, 'nama_barang' => "APAR {$id}", 'tipe_barang_kategori' => 'APAR',
            'kondisi' => 'baik', 'jumlah_barang' => $unit, 'lokasi' => 'Gudang', 'supervisor_umum_id' => $perusahaan->id,
        ]);

        for ($i = 1; $i <= $unit; $i++) {
            QrCode::create(['id_barang' => $id, 'nomor_identifikasi' => sprintf('%s-%03d', $id, $i)]);
        }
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
        return $this->user("su_{$nama}", User::SUPERVISOR_UMUM, [
            'nama_instansi' => "PT {$nama}",
            'lokasi_instansi' => "Kota {$nama}",
        ]);
    }

    private function inspektor(string $username, User $perusahaan): User
    {
        return $this->user($username, User::INSPEKTOR, ['supervisor_umum_id' => $perusahaan->id]);
    }
}
