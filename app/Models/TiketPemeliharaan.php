<?php

namespace App\Models;

use App\Models\Concerns\MilikPerusahaan;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Tiket pemeliharaan satu unit (QR): isi ulang, ganti, atau perbaikan.
 *
 * Alur Mandiri: Dikerjakan mandiri → Selesai (ditandai supervisor umum).
 * Alur TSA: Menunggu TSA → Dijadwalkan → Dikerjakan → Menunggu konfirmasi →
 * Selesai (dikonfirmasi supervisor umum; komplain mengembalikan ke Dikerjakan).
 * Selama tiket terbuka, unitnya tidak bisa diinspeksi.
 */
class TiketPemeliharaan extends Model
{
    use MilikPerusahaan;

    public const MANDIRI = 'Mandiri';

    public const TSA = 'TSA';

    public const PENGERJAAN = [self::MANDIRI, self::TSA];

    public const ISI_ULANG = 'Isi Ulang';

    public const GANTI = 'Ganti';

    public const PERBAIKAN = 'Perbaikan';

    public const JENIS = [self::ISI_ULANG, self::GANTI, self::PERBAIKAN];

    /** Tindakan di laporan inspeksi yang membutuhkan tiket, beserta jenis tiketnya. */
    public const JENIS_DARI_TINDAKAN = [
        'Isi Ulang' => self::ISI_ULANG,
        'Ganti' => self::GANTI,
        'Repair' => self::PERBAIKAN,
        'Broken' => self::PERBAIKAN,
    ];

    public const MENUNGGU_TSA = 'Menunggu TSA';

    public const DIJADWALKAN = 'Dijadwalkan';

    public const DIKERJAKAN = 'Dikerjakan';

    public const MENUNGGU_KONFIRMASI = 'Menunggu konfirmasi';

    public const DIKERJAKAN_MANDIRI = 'Dikerjakan mandiri';

    public const SELESAI = 'Selesai';

    /**
     * Status yang pengerjaannya bisa langsung diubah supervisor umum:
     * Mandiri ke TSA (dengan alasan), atau TSA ke Mandiri selama TSA belum
     * menjadwalkan. Tiket yang sudah dijadwalkan hanya bisa ditarik lewat
     * permintaan pembatalan yang disetujui TSA.
     */
    public const BISA_UBAH_PENGERJAAN = [self::MENUNGGU_TSA, self::DIKERJAKAN_MANDIRI];

    public const STATUS_UNIT_AKTIF = 'Aktif';

    public const STATUS_UNIT_PERLU_TINDAKAN = 'Perlu tindakan';

    public const STATUS_UNIT_DALAM_PEMELIHARAAN = 'Dalam pemeliharaan';

    protected $table = 'tiket_pemeliharaan';

    protected $fillable = [
        'nomor', 'id_qr', 'id_barang', 'id_laporan', 'jenis', 'pengerjaan', 'status', 'catatan_laporan',
        'alasan_ke_tsa', 'permintaan_batal', 'permintaan_batal_at', 'catatan_tolak_batal', 'tanggal_jadwal', 'tanggal_mulai', 'tanggal_selesai', 'tanggal_isi_ulang', 'tanggal_kedaluwarsa',
        'foto_bukti', 'catatan_selesai', 'catatan_komplain', 'dibuat_oleh_id', 'diselesaikan_oleh_id',
    ];

    protected $casts = [
        'tanggal_jadwal' => 'date',
        'permintaan_batal_at' => 'datetime',
        'tanggal_mulai' => 'datetime',
        'tanggal_selesai' => 'datetime',
        'tanggal_isi_ulang' => 'date',
        'tanggal_kedaluwarsa' => 'date',
    ];

    public function barang(): BelongsTo
    {
        return $this->belongsTo(Barang::class, 'id_barang', 'id_barang');
    }

    public function qrCode(): BelongsTo
    {
        return $this->belongsTo(QrCode::class, 'id_qr', 'nomor_identifikasi');
    }

    public function laporan(): BelongsTo
    {
        return $this->belongsTo(LaporanAPK::class, 'id_laporan', 'id_laporan_pemeliharaan');
    }

    public function scopeTerbuka(Builder $query): void
    {
        $query->where($query->qualifyColumn('status'), '!=', self::SELESAI);
    }

    public function statusUnit(): string
    {
        return match ($this->status) {
            self::SELESAI => self::STATUS_UNIT_AKTIF,
            self::MENUNGGU_TSA, self::DIJADWALKAN => self::STATUS_UNIT_PERLU_TINDAKAN,
            default => self::STATUS_UNIT_DALAM_PEMELIHARAAN,
        };
    }

    /** Buat tiket untuk unit, lalu beri tahu supervisor umum lewat notifikasi. */
    public static function buat(QrCode $qrCode, string $jenis, string $pengerjaan, ?User $oleh, ?LaporanAPK $laporan = null, ?string $catatan = null): self
    {
        return DB::transaction(function () use ($qrCode, $jenis, $pengerjaan, $oleh, $laporan, $catatan) {
            $tiket = self::create([
                'id_qr' => $qrCode->nomor_identifikasi,
                'id_barang' => $qrCode->id_barang,
                'id_laporan' => $laporan?->id_laporan_pemeliharaan,
                'jenis' => $jenis,
                'pengerjaan' => $pengerjaan,
                'status' => $pengerjaan === self::MANDIRI ? self::DIKERJAKAN_MANDIRI : self::MENUNGGU_TSA,
                'catatan_laporan' => $catatan ?? $laporan?->catatan_tindakan,
                'dibuat_oleh_id' => $oleh?->id,
            ]);
            $tiket->update(['nomor' => 'PML-'.now()->format('ymd').'-'.str_pad((string) $tiket->id, 4, '0', STR_PAD_LEFT)]);

            $tiket->beriTahu(
                'Tiket Pemeliharaan Dibuat 🛠️',
                "{$tiket->jenis} untuk unit {$tiket->id_qr} dikerjakan ".($pengerjaan === self::MANDIRI ? 'mandiri.' : 'oleh TSA.'),
                'info',
            );

            return $tiket;
        });
    }

    /**
     * Ganti jalur pengerjaan. Ke TSA menyimpan alasan supervisor umum
     * (mis. isi ulang mandiri tidak aman); ke Mandiri membersihkan jadwal
     * dan permintaan pembatalan.
     */
    public function ubahPengerjaan(string $pengerjaan, ?string $alasan = null): void
    {
        $keMandiri = $pengerjaan === self::MANDIRI;

        $this->update([
            'pengerjaan' => $pengerjaan,
            'status' => $keMandiri ? self::DIKERJAKAN_MANDIRI : self::MENUNGGU_TSA,
            'tanggal_jadwal' => null,
            'alasan_ke_tsa' => $keMandiri ? null : $alasan,
            'permintaan_batal' => null,
            'permintaan_batal_at' => null,
            'catatan_tolak_batal' => null,
        ]);
    }

    public function menungguPembatalan(): bool
    {
        return $this->permintaan_batal_at !== null;
    }

    /** Supervisor umum minta tiket TSA yang sudah dijadwalkan dikerjakan mandiri. */
    public function ajukanPembatalan(string $alasan): void
    {
        $this->update([
            'permintaan_batal' => $alasan,
            'permintaan_batal_at' => now(),
            'catatan_tolak_batal' => null,
        ]);
    }

    /** TSA menyetujui pembatalan: tiket pindah ke jalur Mandiri. */
    public function setujuiPembatalan(): void
    {
        $this->ubahPengerjaan(self::MANDIRI);
        $this->beriTahu('Pembatalan Disetujui TSA ✅', "TSA menyetujui {$this->jenis} unit {$this->id_qr} dikerjakan mandiri.", 'success');
    }

    /** TSA menolak pembatalan: tiket tetap dikerjakan TSA sesuai jadwal. */
    public function tolakPembatalan(string $catatan): void
    {
        $this->update([
            'permintaan_batal' => null,
            'permintaan_batal_at' => null,
            'catatan_tolak_batal' => $catatan,
        ]);
        $this->beriTahu('Pembatalan Ditolak TSA', "TSA tetap mengerjakan {$this->jenis} unit {$this->id_qr}: {$catatan}", 'warning');
    }

    /**
     * Catat hasil pengerjaan (foto bukti, tanggal isi ulang/kedaluwarsa).
     * Mandiri langsung selesai; TSA menunggu konfirmasi supervisor umum.
     */
    public function catatHasil(array $data, UploadedFile $foto, User $oleh): void
    {
        DB::transaction(function () use ($data, $foto, $oleh) {
            $this->update([
                'status' => $this->pengerjaan === self::MANDIRI ? self::SELESAI : self::MENUNGGU_KONFIRMASI,
                'tanggal_selesai' => now(),
                'tanggal_isi_ulang' => $data['tanggal_isi_ulang'] ?? null,
                'tanggal_kedaluwarsa' => $data['tanggal_kedaluwarsa'] ?? null,
                'catatan_selesai' => $data['catatan'] ?? null,
                'foto_bukti' => $foto->store('foto_pemeliharaan', 'public'),
                'diselesaikan_oleh_id' => $oleh->id,
            ]);

            if ($this->status === self::SELESAI) {
                $this->terapkanKeUnit();
            } else {
                $this->beriTahu('Pemeliharaan Selesai, Mohon Konfirmasi ✅', "TSA selesai mengerjakan {$this->jenis} unit {$this->id_qr}. Cek hasilnya lalu konfirmasi.", 'success');
            }
        });
    }

    /** Supervisor umum menerima hasil pekerjaan TSA. */
    public function konfirmasi(): void
    {
        DB::transaction(function () {
            $this->update(['status' => self::SELESAI, 'catatan_komplain' => null]);
            $this->terapkanKeUnit();
        });
    }

    /** Supervisor umum menolak hasil pekerjaan TSA; tiket kembali dikerjakan TSA. */
    public function komplain(string $alasan): void
    {
        $this->update(['status' => self::DIKERJAKAN, 'catatan_komplain' => $alasan]);
    }

    /** Status pengerjaan TSA, dengan notifikasi ke supervisor umum. */
    public function jadwalkan(string $tanggal): void
    {
        $this->update(['status' => self::DIJADWALKAN, 'tanggal_jadwal' => $tanggal]);
        $this->beriTahu('Pemeliharaan Dijadwalkan 📅', "TSA menjadwalkan {$this->jenis} unit {$this->id_qr} pada {$this->tanggal_jadwal->format('d-m-Y')}.", 'info');
    }

    public function mulai(): void
    {
        $this->update(['status' => self::DIKERJAKAN, 'tanggal_mulai' => now()]);
        $this->beriTahu('Pemeliharaan Dikerjakan 🔧', "TSA mulai mengerjakan {$this->jenis} unit {$this->id_qr}.", 'info');
    }

    /** Unit kembali baik dan mencatat tanggal isi ulang/kedaluwarsa terbaru. */
    private function terapkanKeUnit(): void
    {
        $qrCode = QrCode::withoutGlobalScopes()->where('nomor_identifikasi', $this->id_qr)->first();
        $barang = Barang::withoutGlobalScopes()->find($this->id_barang);

        if (! $qrCode || ! $barang) {
            return;
        }

        if ($this->tanggal_kedaluwarsa) {
            $qrCode->update([
                'tanggal_isi_ulang' => $this->tanggal_isi_ulang,
                'tanggal_kedaluwarsa' => $this->tanggal_kedaluwarsa,
                'pengingat_kedaluwarsa_at' => null,
            ]);
        }

        $barang->setKondisiUnit($qrCode, 'baik');
    }

    private function beriTahu(string $judul, string $deskripsi, string $tipe): void
    {
        Notifikasi::create([
            'barang_id' => $this->id_barang,
            'judul' => $judul,
            'deskripsi' => $deskripsi,
            'tipe' => $tipe,
            'tanggal' => now()->toDateString(),
            'baru' => true,
        ]);
    }

    /**
     * Ingatkan supervisor umum (sekali per tanggal kedaluwarsa) untuk unit
     * yang kedaluwarsa dalam 30 hari atau sudah lewat.
     */
    public static function kirimPengingatKedaluwarsa(): int
    {
        $units = QrCode::query()
            ->whereNotNull('tanggal_kedaluwarsa')
            ->whereNull('pengingat_kedaluwarsa_at')
            ->whereDate('tanggal_kedaluwarsa', '<=', now()->addDays(30)->toDateString())
            ->get();

        foreach ($units as $qrCode) {
            $tanggal = $qrCode->tanggal_kedaluwarsa->format('d-m-Y');

            Notifikasi::create([
                'barang_id' => $qrCode->id_barang,
                'judul' => 'Isi Ulang Mendekati Kedaluwarsa ⏳',
                'deskripsi' => $qrCode->tanggal_kedaluwarsa->isPast()
                    ? "Isi unit {$qrCode->nomor_identifikasi} sudah kedaluwarsa sejak {$tanggal}. Ajukan isi ulang."
                    : "Isi unit {$qrCode->nomor_identifikasi} kedaluwarsa pada {$tanggal}. Ajukan isi ulang.",
                'tipe' => 'warning',
                'tanggal' => now()->toDateString(),
                'baru' => true,
            ]);
            $qrCode->update(['pengingat_kedaluwarsa_at' => now()]);
        }

        return $units->count();
    }

    /** Isi tiket yang dikirim ke aplikasi mobile. */
    public function toApiArray(): array
    {
        $barang = $this->barang;

        return [
            'id' => $this->id,
            'nomor' => $this->nomor,
            'status' => $this->status,
            'status_unit' => $this->statusUnit(),
            'jenis' => $this->jenis,
            'pengerjaan' => $this->pengerjaan,
            'bisa_ubah_pengerjaan' => in_array($this->status, self::BISA_UBAH_PENGERJAAN, true),
            'bisa_ajukan_pembatalan' => $this->status === self::DIJADWALKAN && ! $this->menungguPembatalan(),
            'alasan_ke_tsa' => $this->alasan_ke_tsa,
            'permintaan_batal' => $this->permintaan_batal,
            'permintaan_batal_at' => $this->permintaan_batal_at?->format('d-m-Y'),
            'catatan_tolak_batal' => $this->catatan_tolak_batal,
            'qr_code' => $this->id_qr,
            'id_barang' => $this->id_barang,
            'nama_barang' => $barang?->nama_barang,
            'tipe_barang_kategori' => $barang?->kategoriInspeksi(),
            'lokasi' => $barang?->lokasi,
            'id_laporan' => $this->id_laporan,
            'catatan_laporan' => $this->catatan_laporan,
            'dibuat' => $this->created_at?->format('d-m-Y'),
            'tanggal_jadwal' => $this->tanggal_jadwal?->format('d-m-Y'),
            'tanggal_mulai' => $this->tanggal_mulai?->format('d-m-Y'),
            'tanggal_selesai' => $this->tanggal_selesai?->format('d-m-Y'),
            'tanggal_isi_ulang' => $this->tanggal_isi_ulang?->format('d-m-Y'),
            'tanggal_kedaluwarsa' => $this->tanggal_kedaluwarsa?->format('d-m-Y'),
            'foto_bukti_url' => storage_url($this->foto_bukti),
            'catatan_selesai' => $this->catatan_selesai,
            'catatan_komplain' => $this->catatan_komplain,
        ];
    }
}
