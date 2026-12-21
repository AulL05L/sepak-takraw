<?php

namespace App\Policies;

use App\Models\TestSession;
use App\Models\User;

/**
 * Hak akses sesi tes. Controller dan FormRequest sama-sama memanggilnya, jadi
 * peran yang tidak berhak mendapat 403, bukan 422.
 *
 * Pelatih fisik membuat dan mengubah; pelatih teknik hanya melihat; manajemen
 * tidak punya akses. Atlet membuka sesi tes, tetapi barisnya disaring ke
 * miliknya sendiri di controller.
 */
class TestSessionPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->membaca($user);
    }

    public function view(User $user, TestSession $session): bool
    {
        if ($user->role->isAtlet()) {
            return $this->membaca($user) && $user->athlete?->sport === $session->sport;
        }

        return $this->membaca($user) && $user->bolehAksesCabor($session->sport);
    }

    public function create(User $user): bool
    {
        return $user->role->managesAthletes();
    }

    public function update(User $user, TestSession $session): bool
    {
        return $user->role->managesAthletes() && $user->bolehAksesCabor($session->sport);
    }

    private function membaca(User $user): bool
    {
        return $user->role->viewsAthleteRoster()
            || ($user->role->isAtlet() && $user->athlete_id !== null);
    }
}
