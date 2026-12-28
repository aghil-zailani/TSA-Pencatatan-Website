<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Data barang dipisah per perusahaan: barangs.supervisor_umum_id menunjuk akun
 * supervisor umum pemiliknya, dan NULL berarti barang internal PT TSA.
 * Inspektor kini hanya akun users ber-role inspektor, jadi tabel inspektors
 * (yang hanya berisi nama) dihapus.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('barangs', function (Blueprint $table) {
            $table->foreignId('supervisor_umum_id')
                ->nullable()
                ->after('created_by_id')
                ->constrained('users')
                ->cascadeOnDelete();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('nama_kontak')->nullable()->after('lokasi_instansi');
        });

        Schema::dropIfExists('inspektors');
    }

    public function down(): void
    {
        Schema::create('inspektors', function (Blueprint $table) {
            $table->id('id_inspektor');
            $table->foreignId('id_supervisor')->constrained('users')->cascadeOnDelete();
            $table->string('nama');
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('nama_kontak');
        });

        Schema::table('barangs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('supervisor_umum_id');
        });
    }
};
