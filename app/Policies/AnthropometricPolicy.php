<?php

namespace App\Policies;

use App\Models\Anthropometric;
use App\Models\TestSession;
use App\Models\User;

/**
 * Hak akses antropometri. Pelatih fisik menulis, pelatih teknik membaca semua
 * atlet, manajemen tidak punya akses per atlet, dan atlet hanya melihat
 * barisnya sendiri.
 */
class AnthropometricPolicy
{
    public function view(User $user, Anthropometric $baris): bool
    {
        if ($user->role->viewsAthleteRoster()) {
            return $user->bolehAksesCabor($baris->athlete?->sport);
        }

        return $user->role->isAtlet()
            && $user->athlete_id !== null
            && $user->athlete_id === $baris->athlete_id;
    }

    public function create(User $user, ?TestSession $session = null): bool
    {
        return $user->role->managesAthletes()
            && ($session === null || $user->bolehAksesCabor($session->sport));
    }

    public function update(User $user, Anthropometric $baris): bool
    {
        return $user->role->managesAthletes() && $user->bolehAksesCabor($baris->athlete?->sport);
    }
}
