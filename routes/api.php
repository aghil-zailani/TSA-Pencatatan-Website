<?php

use App\Http\Controllers\Api\Auth\LoginController;
use App\Http\Controllers\Api\Auth\RegisterController;
use App\Http\Controllers\Api\BarangController;
use App\Http\Controllers\Api\Dev\MasukSebagaiController;
use App\Http\Controllers\Api\LaporanAPKController;
use App\Http\Controllers\Api\NotifikasiController;
use App\Http\Controllers\Api\SupervisorUmum\BarangController as SupervisorUmumBarangController;
use App\Http\Controllers\Api\SupervisorUmum\InspektorController;
use App\Http\Controllers\Api\SupervisorUmum\LaporanController as SupervisorUmumLaporanController;
use App\Http\Controllers\Api\SupervisorUmum\PemeliharaanController;
use App\Http\Controllers\Api\SupervisorUmum\PerusahaanController;
use App\Http\Controllers\Api\UserController;
use Illuminate\Support\Facades\Route;

/*
| API untuk aplikasi mobile. Data barang, QR, laporan, dan notifikasi otomatis
| dibatasi ke perusahaan user yang login (lihat App\Models\Concerns\MilikPerusahaan).
*/

Route::post('/login', [LoginController::class, 'login']);
Route::post('/login-android', [LoginController::class, 'loginAndroid']);
Route::post('/register', [RegisterController::class, 'register']);
Route::get('/test', fn () => ['message' => 'API Test Berhasil!']);

// Khusus develop: ganti akun cepat tanpa password. Tidak terdaftar di
// produksi, dan tetap butuh header X-Dev-Kunci = DEV_MASUK_KUNCI.
if (app()->environment('local', 'testing') && config('app.dev_masuk_kunci')) {
    Route::get('/dev/akun', [MasukSebagaiController::class, 'akun']);
    Route::post('/dev/masuk-sebagai/{user}', [MasukSebagaiController::class, 'masuk']);
}

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [LoginController::class, 'logout']);
    Route::get('/user', [UserController::class, 'show']);
    Route::put('/user/update', [UserController::class, 'update']);

    // Dipakai supervisor umum dan inspektor.
    Route::middleware('role:supervisor_umum,inspektor')->group(function () {
        Route::get('/barangs', [BarangController::class, 'index']);
        Route::get('/barang/ringkasan', [BarangController::class, 'ringkasan']);
        Route::get('/barang/detail/{qr}', [BarangController::class, 'detail']);
        Route::get('/notifikasi', [NotifikasiController::class, 'index']);
        Route::post('/notifikasi/generate', [NotifikasiController::class, 'generate']);
    });

    // Inspeksi hanya dilakukan inspektor.
    Route::middleware('role:inspektor')->group(function () {
        Route::get('/barang/{qr}', [BarangController::class, 'scan']);
        Route::get('/laporan-apk/terakhir/{qr}', [LaporanAPKController::class, 'terakhir']);
        Route::post('/laporan-apk', [LaporanAPKController::class, 'store']);
    });

    // Pengelolaan perusahaan oleh supervisor umum.
    Route::middleware('role:supervisor_umum')->prefix('supervisor-umum')->group(function () {
        Route::get('/perusahaan', [PerusahaanController::class, 'show']);
        Route::post('/perusahaan', [PerusahaanController::class, 'update']);

        Route::apiResource('inspektor', InspektorController::class)->except('show');

        Route::post('/scan-qr', [SupervisorUmumBarangController::class, 'scan']);
        Route::post('/barang', [SupervisorUmumBarangController::class, 'store']);
        Route::put('/barang/{barang}', [SupervisorUmumBarangController::class, 'update']);
        Route::delete('/barang/{barang}', [SupervisorUmumBarangController::class, 'destroy']);

        Route::get('/laporan', [SupervisorUmumLaporanController::class, 'index']);
        Route::get('/laporan/menunggu', [SupervisorUmumLaporanController::class, 'menunggu']);
        Route::post('/laporan/{laporan}/validasi', [SupervisorUmumLaporanController::class, 'validasi']);

        Route::get('/pemeliharaan', [PemeliharaanController::class, 'index']);
        Route::get('/pemeliharaan/perlu-diajukan', [PemeliharaanController::class, 'perluDiajukan']);
        Route::post('/pemeliharaan', [PemeliharaanController::class, 'store']);
        Route::get('/pemeliharaan/{tiket}', [PemeliharaanController::class, 'show']);
        Route::put('/pemeliharaan/{tiket}/pengerjaan', [PemeliharaanController::class, 'pengerjaan']);
        Route::post('/pemeliharaan/{tiket}/batal', [PemeliharaanController::class, 'batal']);
        Route::post('/pemeliharaan/{tiket}/selesai', [PemeliharaanController::class, 'selesai']);
        Route::post('/pemeliharaan/{tiket}/konfirmasi', [PemeliharaanController::class, 'konfirmasi']);
        Route::post('/pemeliharaan/{tiket}/komplain', [PemeliharaanController::class, 'komplain']);
    });
});
