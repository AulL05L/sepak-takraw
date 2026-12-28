<?php

namespace App\Models;

use App\Support\Cabor\Cabor;
use Carbon\CarbonInterface;
use Database\Factories\AthleteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Master atlet. Kode (A01 dan seterusnya) adalah identitas unik; nama lengkap
 * opsional, diisi pelatih fisik atas permintaan klien (5 Desember 2026).
 * Layar memakai label: nama bila ada, kode bila belum.
 */
#[Fillable(['code', 'name', 'sport', 'gender', 'birth_date', 'position', 'height_cm', 'is_active'])]
class Athlete extends Model
{
    /** @use HasFactory<AthleteFactory> */
    use HasFactory;

    /**
     * Posisi cabor bawaan (Sepak Takraw). Posisi cabor lain ada di
     * config/cabor.php; layar memakai Cabor::posisi() atau posisiAktif().
     */
    public const POSITIONS = ['smash', 'umpan', 'tekong'];

    public const GENDERS = ['L', 'P'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'birth_date' => 'date',
            'height_cm' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function getNamaCaborAttribute(): string
    {
        return Cabor::nama($this->sport);
    }

    /** @return HasOne<User, $this> */
    public function user(): HasOne
    {
        return $this->hasOne(User::class);
    }

    /** @return HasOne<Consent, $this> */
    public function consent(): HasOne
    {
        return $this->hasOne(Consent::class);
    }

    /**
     * Usia pada tanggal tertentu, bukan pada hari halaman dibuka.
     *
     * Ini sengaja berbeda dari Excel klien yang memakai TODAY(), sehingga
     * usianya berubah tiap file dibuka. Lihat docs/temuan-excel-klien.md.
     */
    /** Nama untuk ditampilkan: nama lengkap bila sudah diisi, kode bila belum. */
    public function getLabelAttribute(): string
    {
        return filled($this->name) ? $this->name : $this->code;
    }

    public function ageOn(?CarbonInterface $date = null): ?int
    {
        if ($this->birth_date === null) {
            return null;
        }

        return (int) $this->birth_date->diffInYears($date ?? now());
    }

    /**
     * CB-7: persetujuan wali wajib hanya bila usia di bawah 18 tahun.
     *
     * Tanggal lahir yang belum diketahui menghasilkan false. Delapan atlet
     * di Excel klien belum punya tanggal lahir; statusnya ditanyakan ke klien
     * (butir 3 pada daftar konfirmasi di docs/temuan-excel-klien.md).
     */
    public function requiresGuardianConsent(): bool
    {
        $age = $this->ageOn();

        return $age !== null && $age < 18;
    }
}
