<?php

namespace App\Policies;

use App\Models\Competition;
use App\Models\TrainingPhase;
use App\Models\User;

/**
 * Kalender periodisasi (fase dan pertandingan). Pelatih fisik menyusunnya,
 * pelatih teknik membaca, atlet dan manajemen tidak membuka layarnya.
 */
class TrainingPhasePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->role->viewsAthleteRoster();
    }

    public function manage(User $user): bool
    {
        return $user->role->managesAthletes();
    }

    /** Membuka satu fase atau pertandingan: hanya cabor yang boleh diakses. */
    public function viewRecord(User $user, TrainingPhase|Competition $baris): bool
    {
        return $user->role->viewsAthleteRoster() && $user->bolehAksesCabor($baris->sport);
    }

    /** Menghapus satu fase atau pertandingan: hanya cabor yang boleh diakses. */
    public function manageRecord(User $user, TrainingPhase|Competition $baris): bool
    {
        return $user->role->managesAthletes() && $user->bolehAksesCabor($baris->sport);
    }
}
