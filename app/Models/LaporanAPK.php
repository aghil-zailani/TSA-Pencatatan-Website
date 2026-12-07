<?php

namespace App\Models;

use App\Models\Concerns\MilikPerusahaan;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LaporanAPK extends Model
{
    use HasFactory, MilikPerusahaan;

    protected $table = 'laporan_apk';

    protected $primaryKey = 'id_laporan_pemeliharaan';

    protected $fillable = [
        'id_qr',
        'id_barang',
        'id_user',
        'created_by_role',
        'username',
        'nama_barang',
        'tipe_barang',
        'tanggal_inspeksi',
        'lokasi_alat',
        'foto',
        'kondisi_fisik',
        'selang',
        'pressure_gauge',
        'safety_pin',
        'tekanan_air',
        'katup',
        'selang_hydrant',
        'tindakan',
        'status',
        'catatan_validasi',
        'catatan_tindakan',
    ];

    protected $casts = [
        'tanggal_inspeksi' => 'datetime',
    ];

    public function barang(): BelongsTo
    {
        return $this->belongsTo(Barang::class, 'id_barang', 'id_barang');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_user', 'id');
    }

    public function qrCode(): BelongsTo
    {
        return $this->belongsTo(QrCode::class, 'id_qr', 'nomor_identifikasi');
    }

    /** Isi laporan yang dikirim ke aplikasi mobile. */
    public function toApiArray(): array
    {
        return [
            'id' => $this->id_laporan_pemeliharaan,
            'id_barang' => $this->id_barang,
            'nama_barang' => $this->nama_barang,
            'tipe_barang' => $this->tipe_barang,
            'qr_code' => $this->id_qr,
            'username' => $this->username,
            'tanggal_inspeksi' => $this->tanggal_inspeksi,
            'lokasi_alat' => $this->lokasi_alat,
            'kondisi_fisik' => $this->kondisi_fisik,
            'tindakan' => $this->tindakan,
            'catatan_tindakan' => $this->catatan_tindakan,
            'foto' => $this->foto,
            'foto_url' => storage_url($this->foto),
            'selang' => $this->selang,
            'pressure_gauge' => $this->pressure_gauge,
            'safety_pin' => $this->safety_pin,
            'tekanan_air' => $this->tekanan_air,
            'katup' => $this->katup,
            'selang_hydrant' => $this->selang_hydrant,
            'status' => $this->status,
            'catatan_validasi' => $this->catatan_validasi,
        ];
    }
}
