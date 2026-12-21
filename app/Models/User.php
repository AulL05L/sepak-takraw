<?php

namespace App\Models;

use App\Enums\Role;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * CB-6: untuk akun atlet, kolom name berisi kode atlet (A01 dan seterusnya).
 * Sejak 20 Desember 2026 nama asli atlet boleh dipakai di web (Ka Naufal),
 * tetapi hanya di database, tidak pernah di kode, seeder, atau tes.
 *
 * role, sport, athlete_id, dan must_change_password sengaja TIDAK fillable.
 * Keempatnya menentukan hak akses, jadi hanya boleh diisi dari sisi server di
 * controller, bukan dari request.
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => Role::class,
            'athlete_id' => 'integer',
            'must_change_password' => 'boolean',
        ];
    }

    /** @return BelongsTo<Athlete, $this> */
    public function athlete(): BelongsTo
    {
        return $this->belongsTo(Athlete::class);
    }

    /**
     * Boleh membaca atau mengubah data milik cabor $sport? Pelatih hanya
     * cabornya sendiri; pelatih tanpa cabor tidak boleh apa pun. Pengelola dan
     * Manajemen semua cabor. Atlet tidak lewat sini: aturannya pemilik data.
     * Hak ubah tetap ditentukan method peran (managesAthletes dan sejenisnya).
     */
    public function bolehAksesCabor(?string $sport): bool
    {
        if ($this->role->isPelatih()) {
            // Sakelar mati (uji coba): pelatih membuka semua cabor, seperti sebelumnya.
            if (! config('app.kunci_cabor_pelatih')) {
                return true;
            }

            return $sport !== null && $this->sport === $sport;
        }

        return $this->role === Role::Pengelola || $this->role === Role::Manajemen;
    }

    /**
     * Halaman pertama setelah login, sesuai peran.
     */
    public function homePath(): string
    {
        // Atlet mendarat di tugas hari ininya, bukan di profil penuh grafik.
        if ($this->role->isAtlet()) {
            return $this->athlete_id === null ? '/beranda' : '/saya';
        }

        // Kedua pelatih mendarat di Hari ini: pertanyaan pagi mereka adalah
        // "siapa yang perlu dilihat", bukan daftar atlet.
        if ($this->role->viewsAthleteRoster()) {
            return '/dasbor';
        }

        // Manajemen hanya punya satu layar, /ringkasan. Mengantarnya ke /beranda
        // membuat kesan pertama berupa halaman kosong.
        return $this->role === Role::Manajemen ? '/ringkasan' : '/beranda';
    }
}
