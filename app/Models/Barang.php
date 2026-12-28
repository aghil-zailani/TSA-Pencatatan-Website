<?php

namespace App\Models;

use App\Models\Concerns\MilikPerusahaan;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Barang extends Model
{
    use HasFactory, MilikPerusahaan;

    /** Kategori barang yang bisa diinspeksi lewat aplikasi mobile. */
    public const KATEGORI_INSPEKSI = ['APAR', 'HYDRANT'];

    /** Nilai kondisi yang dihitung "baik" di ringkasan dashboard. */
    public const KONDISI_BAIK = ['baik', 'bagus', 'oke', 'good'];

    /** Urutan keparahan kondisi; kondisi barang = kondisi unit terburuk. */
    private const BOBOT_KONDISI = ['korosif' => 1, 'rusak' => 2];

    protected $table = 'barangs';

    protected $primaryKey = 'id_barang';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'id_barang',
        'created_by_id',
        'created_by_role',
        'supervisor_umum_id',
        'nama_barang',
        'slug',
        'short_description',
        'deskripsi',
        'stok_status',
        'featured',
        'jumlah_barang',
        'tipe_barang',
        'tipe_barang_kategori',
        'jenis_barang',
        'media',
        'berat_barang',
        'category_id',
        'brand_id',
        'satuan',
        'kondisi',
        'status',
        'harga_beli',
        'harga_jual',
        'ukuran_barang',
        'panjang',
        'lebar',
        'tinggi',
        'lokasi',
        'merek_barang',
    ];

    protected $casts = [
        'jumlah_barang' => 'integer',
        'harga_beli' => 'decimal:2',
        'harga_jual' => 'decimal:2',
        'berat_barang' => 'decimal:2',
    ];

    /**
     * Kategori inspeksi barang. Data web terbaru menyimpannya di
     * tipe_barang_kategori; data lama menyimpannya di tipe_barang.
     */
    public function kategoriInspeksi(): ?string
    {
        foreach ([$this->tipe_barang_kategori, $this->tipe_barang] as $nilai) {
            $nilai = strtoupper(trim((string) $nilai));

            if (in_array($nilai, self::KATEGORI_INSPEKSI, true)) {
                return $nilai;
            }
        }

        return null;
    }

    /** Hanya barang APAR/HYDRANT, baik format data lama maupun baru. */
    public function scopeInspeksi(Builder $query): void
    {
        $query->where(fn (Builder $q) => $q
            ->whereIn($query->qualifyColumn('tipe_barang_kategori'), self::KATEGORI_INSPEKSI)
            ->orWhereIn($query->qualifyColumn('tipe_barang'), self::KATEGORI_INSPEKSI));
    }

    public function qrCodes(): HasMany
    {
        return $this->hasMany(QrCode::class, 'id_barang', 'id_barang');
    }

    public function qrCode(): HasOne
    {
        return $this->hasOne(QrCode::class, 'id_barang', 'id_barang');
    }

    public function laporan(): HasMany
    {
        return $this->hasMany(LaporanAPK::class, 'id_barang', 'id_barang');
    }

    /** Akun supervisor umum (perusahaan) pemilik barang; null untuk barang PT TSA. */
    public function perusahaan(): BelongsTo
    {
        return $this->belongsTo(User::class, 'supervisor_umum_id');
    }

    /**
     * Simpan kondisi satu unit, lalu jadikan kondisi barang sama dengan unit
     * terburuknya. Unit yang belum punya kondisi sendiri memakai kondisi
     * barang saat ini, supaya satu unit rusak tidak mengubah unit lain.
     */
    public function setKondisiUnit(QrCode $qrCode, string $kondisi): void
    {
        $units = QrCode::withoutGlobalScopes()->where('id_barang', $this->id_barang);
        (clone $units)->whereNull('kondisi')->update(['kondisi' => $this->kondisi ?: 'baik']);
        (clone $units)->whereKey($qrCode->getKey())->update(['kondisi' => $kondisi]);
        $qrCode->kondisi = $kondisi;

        $terburuk = (clone $units)->pluck('kondisi')
            ->sortByDesc(fn ($k) => self::BOBOT_KONDISI[strtolower((string) $k)] ?? 0)
            ->first();

        $this->update(['kondisi' => $terburuk]);
    }
}
