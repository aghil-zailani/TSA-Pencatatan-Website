<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Alasan saat tiket Mandiri diserahkan ke TSA, dan permintaan pembatalan
 * tiket TSA yang sudah dijadwalkan (perlu persetujuan TSA).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tiket_pemeliharaan', function (Blueprint $table) {
            $table->string('alasan_ke_tsa', 500)->nullable()->after('catatan_laporan');
            $table->string('permintaan_batal', 500)->nullable()->after('catatan_komplain');
            $table->timestamp('permintaan_batal_at')->nullable()->after('permintaan_batal');
            $table->string('catatan_tolak_batal', 500)->nullable()->after('permintaan_batal_at');
        });
    }

    public function down(): void
    {
        Schema::table('tiket_pemeliharaan', function (Blueprint $table) {
            $table->dropColumn(['alasan_ke_tsa', 'permintaan_batal', 'permintaan_batal_at', 'catatan_tolak_batal']);
        });
    }
};
