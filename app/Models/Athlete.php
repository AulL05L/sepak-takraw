<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\AthleteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Master atlet. CB-6: tanpa nama asli, identitas hanya kode A01 sampai A24.
 */
#[Fillable(['code', 'gender', 'birth_date', 'position', 'height_cm', 'is_active'])]
class Athlete extends Model
{
    /** @use HasFactory<AthleteFactory> */
    use HasFactory;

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
     * Tanggal lahir yang belum diketahui menghasilkan false. Dua belas baris
     * Excel klien belum punya tanggal lahir; statusnya ditanyakan ke klien
     * (butir 3 pada daftar konfirmasi di docs/temuan-excel-klien.md).
     */
    public function requiresGuardianConsent(): bool
    {
        $age = $this->ageOn();

        return $age !== null && $age < 18;
    }
}
