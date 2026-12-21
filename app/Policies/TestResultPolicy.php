<?php

namespace App\Policies;

use App\Models\Athlete;
use App\Models\TestSession;
use App\Models\User;

/**
 * Hak akses hasil tes fisik. Pelatih fisik mencatat dan mengubah, pelatih teknik
 * hanya membaca semua atlet, manajemen tidak punya akses per atlet, dan atlet
 * hanya melihat hasilnya sendiri.
 *
 * Dipanggil dengan [TestResult::class, $argumen] sehingga tidak butuh baris
 * hasil: layar dan simpan bekerja per atlet.
 */
class TestResultPolicy
{
    public function view(User $user, Athlete $athlete): bool
    {
        if ($user->role->viewsAthleteRoster()) {
            return $user->bolehAksesCabor($athlete->sport);
        }

        return $user->role->isAtlet()
            && $user->athlete_id !== null
            && $user->athlete_id === $athlete->id;
    }

    /**
     * Dasbor Biomotor: agregat skuad per item tes, tanpa data keluhan (D-1 tidak
     * berlaku). Pelatih fisik dan pelatih teknik, sama seperti Dasbor Hari Ini;
     * manajemen tidak punya akses roster dan atlet tidak melihat skuad.
     */
    public function viewTeam(User $user): bool
    {
        return $user->role->viewsAthleteRoster();
    }

    /** Mencatat dan mengubah hasil (satu rute simpan untuk keduanya). */
    public function create(User $user, ?TestSession $session = null): bool
    {
        return $user->role->managesAthletes()
            && ($session === null || $user->bolehAksesCabor($session->sport));
    }
}
