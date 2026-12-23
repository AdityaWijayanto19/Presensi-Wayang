<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class Karyawan extends Authenticatable
{
    use Notifiable, HasFactory;

    protected $table = 'karyawans';
    protected $primaryKey = 'nik';
    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'nik',
        'nama_lengkap',
        'jabatan',      // hierarchy level (Intern/Staff/SPV/Manager/GM/Direktur)
        'posisi',       // job title (Web Developer, Staff Accounting, etc)
        'role_approved', // Role Approved dropdown (Staff/SPV/Manager/GM/Direktur)
        'atasan_nik',
        'unit',
        'unit_id',
        'no_hp',
        'foto',
        'jatah_cuti',
        'tanggal_masuk',
        'tanggal_keluar',
        'tanggal_lahir',
        'password',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'password' => 'hashed',
        'tanggal_masuk' => 'date',
        'tanggal_keluar' => 'date',
        'tanggal_lahir' => 'date',
    ];

    /**
     * Interval masa kerja dari tanggal_masuk ke tanggal_keluar
     * (atau hari ini bila karyawan belum/tidak punya tanggal keluar).
     */
    private function intervalMasaKerja(): ?\Carbon\CarbonInterval
    {
        if (empty($this->tanggal_masuk)) {
            return null;
        }

        $mulai = $this->tanggal_masuk instanceof \Carbon\Carbon
            ? $this->tanggal_masuk
            : \Carbon\Carbon::parse($this->tanggal_masuk);
        $akhir = !empty($this->tanggal_keluar)
            ? ($this->tanggal_keluar instanceof \Carbon\Carbon
                ? $this->tanggal_keluar
                : \Carbon\Carbon::parse($this->tanggal_keluar))
            : now('Asia/Jakarta');

        return $mulai->diff($akhir);
    }

    /**
     * Masa kerja karyawan, format "X Tahun Y Bulan" (otomatis dari
     * rentang tanggal_masuk dan tanggal_keluar).
     */
    public function getMasaKerjaKaryawanAttribute(): string
    {
        $selisih = $this->intervalMasaKerja();
        if ($selisih === null) {
            return '-';
        }

        if ($selisih->y > 0 && $selisih->m > 0) {
            return $selisih->y . ' Tahun ' . $selisih->m . ' Bulan';
        }
        if ($selisih->y > 0) {
            return $selisih->y . ' Tahun';
        }

        return $selisih->m . ' Bulan';
    }

    /**
     * Status cuti: "Aktif" setelah masa kerja mencapai 1 tahun.
     */
    public function getStatusCutiAttribute(): string
    {
        $selisih = $this->intervalMasaKerja();
        if ($selisih === null) {
            return 'Belum Aktif';
        }

        return $selisih->y >= 1 ? 'Aktif' : 'Belum Aktif';
    }

    public function unitperusahaan(): BelongsTo
    {
        return $this->belongsTo(Unitperusahaan::class, 'unit_id', 'id');
    }

    public function atasan(): BelongsTo
    {
        return $this->belongsTo(self::class, 'atasan_nik', 'nik');
    }

    public function presensi(): HasMany
    {
        return $this->hasMany(Presensi::class, 'nik', 'nik');
    }

    public function izin(): HasMany
    {
        return $this->hasMany(Izin::class, 'nik', 'nik');
    }

    public function lembur(): HasMany
    {
        return $this->hasMany(Lembur::class, 'nik', 'nik');
    }

    public function wfh(): HasMany
    {
        return $this->hasMany(Wfh::class, 'nik', 'nik');
    }

    public function cuti(): HasMany
    {
        return $this->hasMany(Cuti::class, 'nik', 'nik');
    }

    /**
     * Jumlah hari cuti (approved) pada tahun kalender tertentu.
     *
     * Kuota cuti bersifat tahunan: konsumsi dihitung per tahun kalender,
     * sehingga otomatis "reset" setiap 1 Januari dan sisa tahun lalu hangus.
     *
     * @param  int|null  $tahun     Tahun (YYYY), default tahun berjalan
     * @param  int|null  $kecualiId Kecualikan satu baris cuti (mis. saat edit/approve)
     */
    public function cutiTerpakaiTahun(?int $tahun = null, ?int $kecualiId = null): int
    {
        $tahun = $tahun ?? (int) now('Asia/Jakarta')->year;
        $prefix = $tahun . '-';
        $terpakai = 0;

        foreach ($this->cuti()->approved()->get() as $cuti) {
            if ($kecualiId !== null && (int) $cuti->id === (int) $kecualiId) {
                continue;
            }
            foreach ((array) $cuti->tanggal_cuti as $tgl) {
                if (str_starts_with((string) $tgl, $prefix)) {
                    $terpakai++;
                }
            }
        }

        return $terpakai;
    }

    public function totalCutiTerpakai(?int $tahun = null): int
    {
        // Kuota hanya berkurang untuk cuti yang sudah disetujui superadmin,
        // dan hanya pada tahun yang bersangkutan (kuota cuti tahunan).
        return $this->cutiTerpakaiTahun($tahun);
    }

    public function sisaCuti(?int $tahun = null): int
    {
        return max(0, (int) $this->jatah_cuti - $this->totalCutiTerpakai($tahun));
    }
}
