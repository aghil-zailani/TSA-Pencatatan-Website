<?php

namespace App\Models;

use App\Models\Concerns\MilikPerusahaan;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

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
        'kondisi',
        'tanggal_isi_ulang',
        'tanggal_kedaluwarsa',
        'pengingat_kedaluwarsa_at',
    ];

    protected $casts = [
        'tanggal_pembuatan' => 'datetime',
        'tanggal_isi_ulang' => 'date',
        'tanggal_kedaluwarsa' => 'date',
        'pengingat_kedaluwarsa_at' => 'datetime',
    ];

    public function barang(): BelongsTo
    {
        return $this->belongsTo(Barang::class, 'id_barang', 'id_barang');
    }

    /** Laporan inspeksi terakhir unit ini (laporan menyimpan nomor QR di id_qr). */
    public function laporanTerakhir(): HasOne
    {
        return $this->hasOne(LaporanAPK::class, 'id_qr', 'nomor_identifikasi')
            ->orderByDesc('tanggal_inspeksi')
            ->orderByDesc('created_at');
    }

    /** Tiket pemeliharaan yang masih berjalan (paling banyak satu per unit). */
    public function tiketTerbuka(): HasOne
    {
        return $this->hasOne(TiketPemeliharaan::class, 'id_qr', 'nomor_identifikasi')->terbuka()->orderByDesc('id');
    }

    /** Tiket pemeliharaan terakhir yang sudah selesai. */
    public function tiketSelesaiTerakhir(): HasOne
    {
        return $this->hasOne(TiketPemeliharaan::class, 'id_qr', 'nomor_identifikasi')
            ->where('status', TiketPemeliharaan::SELESAI)
            ->orderByDesc('tanggal_selesai')
            ->orderByDesc('id');
    }

    /** Kondisi unit ini; unit yang belum pernah dilaporkan mengikuti barangnya. */
    public function kondisiUnit(): ?string
    {
        return $this->kondisi ?? $this->barang?->kondisi;
    }

    /**
     * Aktif, Perlu tindakan, atau Dalam pemeliharaan. Mengikuti tiket yang
     * terbuka; tanpa tiket, unit yang laporannya diterima dan butuh
     * pemeliharaan tapi belum diajukan juga Perlu tindakan.
     */
    public function statusUnit(): string
    {
        if ($this->tiketTerbuka) {
            return $this->tiketTerbuka->statusUnit();
        }

        return $this->laporanPerluPengajuan()
            ? TiketPemeliharaan::STATUS_UNIT_PERLU_TINDAKAN
            : TiketPemeliharaan::STATUS_UNIT_AKTIF;
    }

    /** Laporan diterima unit ini yang menunggu pengajuan pemeliharaan, bila ada. */
    public function laporanPerluPengajuan(): ?LaporanAPK
    {
        return LaporanAPK::perluPengajuan([$this->nomor_identifikasi])->first();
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
     * Kategori inspeksi (APAR/HYDRANT) dari data barang, lalu ditebak dari
     * nomor QR atau nama barang.
     */
    public function kategori(): string
    {
        if ($kategori = $this->barang?->kategoriInspeksi()) {
            return $kategori;
        }

        foreach ([$this->nomor_identifikasi, $this->barang?->nama_barang] as $teks) {
            $teks = strtoupper((string) $teks);

            if (str_contains($teks, 'APAR') || str_contains($teks, 'APACO')) {
                return 'APAR';
            }

            if (str_contains($teks, 'HYD')) {
                return 'HYDRANT';
            }
        }

        return 'UNKNOWN';
    }
}
