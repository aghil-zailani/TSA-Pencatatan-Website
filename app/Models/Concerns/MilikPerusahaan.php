<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;

/**
 * Membatasi query ke data perusahaan milik user yang sedang login:
 * supervisor umum dan inspektornya hanya melihat barang perusahaannya,
 * sedangkan user web dan inspektor TSA hanya melihat barang PT TSA
 * (supervisor_umum_id NULL). Tanpa user login (console, seeder) tidak dibatasi.
 *
 * Model Barang dibatasi lewat kolomnya sendiri; model lain (QR, laporan,
 * notifikasi) mengikuti barangnya lewat relasi "barang".
 */
trait MilikPerusahaan
{
    protected static function bootMilikPerusahaan(): void
    {
        static::addGlobalScope('perusahaan', function (Builder $query) {
            $user = auth()->user();

            if (! $user) {
                return;
            }

            $model = $query->getModel();

            if ($model instanceof \App\Models\Barang) {
                $query->where($model->qualifyColumn('supervisor_umum_id'), $user->perusahaanId());
            } else {
                $query->whereHas('barang');
            }
        });
    }
}
