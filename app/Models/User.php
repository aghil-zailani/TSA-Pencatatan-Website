<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    public const SUPERVISOR_UMUM = 'supervisor_umum';

    public const INSPEKTOR = 'inspektor';

    /** Role yang boleh login ke web internal PT TSA. */
    public const WEB_ROLES = ['supervisor', 'staff_gudang'];

    /** Aturan username akun mobile; sama dengan validasi login di aplikasi. */
    public const USERNAME_RULES = ['string', 'min:3', 'max:255', 'regex:/^[A-Za-z0-9_]+$/'];

    /** Nama tampilan unik dari bagian depan email, misalnya budi.santoso@x.id -> budi_santoso. */
    public static function usernameDariEmail(string $email): string
    {
        $dasar = preg_replace('/[^A-Za-z0-9_]+/', '_', strstr($email, '@', true) ?: $email);
        $dasar = str_pad(trim($dasar, '_') ?: 'akun', 3, '0');
        $username = $dasar;

        for ($i = 2; static::where('username', $username)->exists(); $i++) {
            $username = $dasar.$i;
        }

        return $username;
    }

    /** Aturan password baru akun mobile (daftar, akun inspektor, ubah password). */
    public const PASSWORD_RULES = ['string', 'min:8', 'confirmed'];

    /** Role yang boleh login ke aplikasi mobile. */
    public const MOBILE_ROLES = [self::SUPERVISOR_UMUM, self::INSPEKTOR];

    protected $fillable = [
        'id',
        'username',
        'email',
        'password',
        'role',
        'nama_instansi',
        'lokasi_instansi',
        'nama_kontak',
        'foto_instansi',
        'no_hp',
        'supervisor_umum_id',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
    ];

    /** Akun inspektor milik supervisor umum (perusahaan) ini. */
    public function inspectors(): HasMany
    {
        return $this->hasMany(self::class, 'supervisor_umum_id');
    }

    public function supervisor(): BelongsTo
    {
        return $this->belongsTo(self::class, 'supervisor_umum_id');
    }

    /**
     * Id supervisor umum pemilik data yang boleh diakses user ini.
     * Null berarti data internal PT TSA (role web dan inspektor TSA).
     */
    public function perusahaanId(): ?int
    {
        return match ($this->role) {
            self::SUPERVISOR_UMUM => $this->id,
            self::INSPEKTOR => $this->supervisor_umum_id,
            default => null,
        };
    }

    /** Data user yang dikirim ke aplikasi mobile, termasuk identitas perusahaannya. */
    public function toApiArray(): array
    {
        $perusahaan = $this->role === self::SUPERVISOR_UMUM ? $this : $this->supervisor;

        return [
            'id' => $this->id,
            'username' => $this->username,
            'email' => $this->email,
            'no_hp' => $this->no_hp,
            'role' => $this->role,
            'perusahaan' => $perusahaan?->perusahaanArray(),
        ];
    }

    public function perusahaanArray(): array
    {
        return [
            'nama_instansi' => $this->nama_instansi,
            'lokasi_instansi' => $this->lokasi_instansi,
            'nama_kontak' => $this->nama_kontak,
            'no_hp' => $this->no_hp,
            'foto_instansi' => $this->foto_instansi,
            'foto_instansi_url' => storage_url($this->foto_instansi),
        ];
    }
}
