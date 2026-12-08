<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Modul pemeliharaan: tiket isi ulang/ganti/perbaikan per unit (QR), yang
 * dikerjakan perusahaan sendiri (Mandiri) atau oleh PT TSA. Kondisi dan
 * tanggal isi ulang/kedaluwarsa kini disimpan per unit di qr_codes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('qr_codes', function (Blueprint $table) {
            $table->string('kondisi')->nullable()->after('status_qr');
            $table->date('tanggal_isi_ulang')->nullable()->after('kondisi');
            $table->date('tanggal_kedaluwarsa')->nullable()->after('tanggal_isi_ulang');
            $table->timestamp('pengingat_kedaluwarsa_at')->nullable()->after('tanggal_kedaluwarsa');
        });

        Schema::create('tiket_pemeliharaan', function (Blueprint $table) {
            $table->id();
            $table->string('nomor')->nullable()->unique();
            $table->string('id_qr');
            $table->foreign('id_qr')->references('nomor_identifikasi')->on('qr_codes')->cascadeOnDelete();
            $table->string('id_barang', 50);
            $table->foreign('id_barang')->references('id_barang')->on('barangs')->cascadeOnDelete();
            $table->unsignedBigInteger('id_laporan')->nullable();
            $table->foreign('id_laporan')->references('id_laporan_pemeliharaan')->on('laporan_apk')->nullOnDelete();
            $table->string('jenis');
            $table->string('pengerjaan');
            $table->string('status');
            $table->text('catatan_laporan')->nullable();
            $table->date('tanggal_jadwal')->nullable();
            $table->timestamp('tanggal_mulai')->nullable();
            $table->timestamp('tanggal_selesai')->nullable();
            $table->date('tanggal_isi_ulang')->nullable();
            $table->date('tanggal_kedaluwarsa')->nullable();
            $table->string('foto_bukti')->nullable();
            $table->text('catatan_selesai')->nullable();
            $table->text('catatan_komplain')->nullable();
            $table->foreignId('dibuat_oleh_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('diselesaikan_oleh_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['id_qr', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tiket_pemeliharaan');

        Schema::table('qr_codes', function (Blueprint $table) {
            $table->dropColumn(['kondisi', 'tanggal_isi_ulang', 'tanggal_kedaluwarsa', 'pengingat_kedaluwarsa_at']);
        });
    }
};
