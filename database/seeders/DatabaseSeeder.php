<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\Athlete;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Data contoh TERSAMAR untuk pengembangan dan demo.
 *
 * Tidak ada satu pun data atlet sungguhan di sini. Tanggal lahir, posisi, dan
 * tinggi adalah angka buatan. Yang ditiru hanya BENTUK data klien: 24 atlet,
 * 13 profil lengkap (8 putra, 5 putri; Smash 7, Umpan 3, Tekong 3) dan 11
 * baris yang profilnya belum lengkap.
 *
 * Data sungguhan masuk lewat importer P7 dari database/data/ yang di-gitignore.
 */
class DatabaseSeeder extends Seeder
{
    /**
     * Profil lengkap buatan: [kode, gender, tanggal lahir, posisi, tinggi].
     *
     * @var list<array{string, string, string, string, int}>
     */
    private const COMPLETE = [
        ['A01', 'L', '2004-03-11', 'smash', 171],
        ['A02', 'L', '2003-07-24', 'smash', 176],
        ['A03', 'L', '2005-01-09', 'smash', 168],
        ['A04', 'L', '2006-10-02', 'smash', 178],
        ['A05', 'L', '2007-02-18', 'umpan', 159],
        ['A06', 'L', '2004-11-05', 'tekong', 181],
        ['A07', 'L', '2004-08-27', 'tekong', 173],
        ['A08', 'L', '2006-05-14', 'umpan', 174],
        ['A09', 'P', '2006-04-30', 'tekong', 170],
        ['A10', 'P', '2006-09-16', 'smash', 165],
        ['A11', 'P', '2003-12-03', 'smash', 167],
        ['A12', 'P', '2005-06-21', 'smash', 164],
        ['A13', 'P', '2005-03-08', 'umpan', 157],
    ];

    public function run(): void
    {
        // Data acuan, bukan data contoh: idempoten, jadi aman dan perlu jalan
        // di produksi. Harus di atas penjagaan di bawah.
        $this->call(TestItemSeeder::class);

        if (app()->isProduction()) {
            throw new RuntimeException('Seeder data contoh tidak boleh dijalankan di produksi.');
        }

        $this->call(ReadinessSettingsSeeder::class);

        $password = (string) env('SEED_PASSWORD', 'ubah-sandi-ini');

        foreach (self::COMPLETE as [$code, $gender, $birthDate, $position, $height]) {
            Athlete::firstOrCreate(
                ['code' => $code],
                [
                    'gender' => $gender,
                    'birth_date' => $birthDate,
                    'position' => $position,
                    'height_cm' => $height,
                    'is_active' => true,
                ]
            );
        }

        // Sebelas baris tanpa gender, tanggal lahir, dan posisi, seperti di Excel klien.
        foreach (range(14, 24) as $number) {
            Athlete::firstOrCreate(['code' => 'A'.str_pad((string) $number, 2, '0', STR_PAD_LEFT)]);
        }

        $this->staff('pelatih.fisik@pplm.test', 'Staf Fisik', Role::PelatihFisik, $password);
        $this->staff('pelatih.teknik@pplm.test', 'Staf Teknik', Role::PelatihTeknik, $password);
        $this->staff('manajemen@pplm.test', 'Staf Manajemen', Role::Manajemen, $password);

        // Satu akun atlet contoh supaya alur peran atlet bisa didemokan.
        $first = Athlete::where('code', 'A01')->firstOrFail();

        if (! $first->user()->exists()) {
            $user = new User;
            $user->name = $first->code;
            $user->email = 'a01@pplm.test';
            $user->password = $password;
            $user->role = Role::Atlet;
            $user->athlete_id = $first->id;
            $user->must_change_password = self::forcePasswordChange();
            $user->save();
        }

        // Empat minggu data contoh untuk demo. Di bawah penjagaan produksi, dan
        // idempoten: dijalankan ulang tidak menggandakan apa pun.
        $this->call(DemoDataSeeder::class);
    }

    private function staff(string $email, string $name, Role $role, string $password): void
    {
        if (User::where('email', $email)->exists()) {
            return;
        }

        $user = new User;
        $user->name = $name;
        $user->email = $email;
        $user->password = $password;
        $user->role = $role;
        $user->must_change_password = self::forcePasswordChange();   // CB-5
        $user->save();
    }

    /**
     * CB-5 tetap berlaku di mana pun kecuali mesin pengembangan.
     *
     * Di lokal, memaksa ganti sandi tiap kali basis data diseed ulang hanya
     * menambah langkah tanpa menambah keamanan apa pun: sandinya ada di berkas
     * seeder ini juga. Di lingkungan lain nilainya tetap true.
     */
    public static function forcePasswordChange(): bool
    {
        return ! app()->environment('local');
    }
}
