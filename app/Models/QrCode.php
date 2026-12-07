<?php

namespace App\Models;

use App\Models\Concerns\MilikPerusahaan;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QrCode extends Model
{
    use HasFactory, MilikPerusahaan;

    const STATUS_AKTIF = 'Aktif';

    const STATUS_TIDAK_AKTIF = 'Tidak Aktif';

    protected $table = 'qr_codes';

    protected $primaryKey = 'id_qr_code';

    protected $fillable = [
        'id_barang',
        'nomor_identifikasi',
        'qr_code_path',
        'tanggal_pembuatan',
        'status_qr',
    ];

    protected $casts = [
        'tanggal_pembuatan' => 'datetime',
    ];

    public function barang(): BelongsTo
    {
        return $this->belongsTo(Barang::class, 'id_barang', 'id_barang');
    }

    /**
     * Cari berdasarkan nomor identifikasi, tanpa membedakan huruf besar/kecil
     * dan spasi. Menerima isi QR lengkap ("...\nNomor Identifikasi: X\n...")
     * maupun nomornya saja.
     */
    public function scopeNomor(Builder $query, string $isiQr): Builder
    {
        $nomor = $isiQr;

        foreach (preg_split('/\R/', $isiQr) as $baris) {
            if (stripos($baris, 'nomor identifikasi') !== false) {
                $nomor = substr($baris, strrpos($baris, ':') + 1);
                break;
            }
        }

        $nomor = strtolower(preg_replace('/\s+/', '', $nomor));

        return $query->whereRaw('LOWER(TRIM(nomor_identifikasi)) = ?', [$nomor]);
    }

    /**
     * Kategori inspeksi (APAR/HYDRANT) dari kategori barang, nomor QR,
     * atau nama barang, berurutan.
     */
    public function kategori(): string
    {
        foreach ([$this->barang?->tipe_barang_kategori, $this->nomor_identifikasi, $this->barang?->nama_barang] as $teks) {
            $teks = strtoupper((string) $teks);

            if (str_contains($teks, 'APAR') || str_contains($teks, 'APACO')) {
                return 'APAR';
            }

            if (str_contains($teks, 'HYD')) {
                return 'HYDRANT';
            }
        }

        return strtoupper((string) $this->barang?->tipe_barang_kategori) ?: 'UNKNOWN';
    }
}
