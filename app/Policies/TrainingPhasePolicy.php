<?php

namespace App\Policies;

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
}
