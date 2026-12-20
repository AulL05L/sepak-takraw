<?php

namespace App\Policies;

use App\Models\SessionParticipation;
use App\Models\TrainingSession;
use App\Models\User;

/**
 * Hak akses sesi latihan. Controller dan FormRequest sama-sama memanggilnya,
 * jadi peran yang tidak berhak mendapat 403, bukan 422.
 *
 * Pelatih fisik membuat dan mengubah; pelatih teknik hanya melihat; manajemen
 * tidak punya akses. Atlet melihat sesi yang diikutinya dan mengisi RPE-nya
 * sendiri, tidak lebih.
 */
class TrainingSessionPolicy
{
    /** Atlet membuka daftar yang hanya berisi sesi miliknya (disaring di controller). */
    public function viewAny(User $user): bool
    {
        return $user->role->viewsAthleteRoster()
            || ($user->role->isAtlet() && $user->athlete_id !== null);
    }

    public function view(User $user, TrainingSession $session): bool
    {
        if ($user->role->viewsAthleteRoster()) {
            return $user->bolehAksesCabor($session->sport);
        }

        return $user->role->isAtlet()
            && $user->athlete_id !== null
            && $session->participations()->where('athlete_id', $user->athlete_id)->exists();
    }

    public function create(User $user): bool
    {
        return $user->role->managesAthletes();
    }

    public function update(User $user, TrainingSession $session): bool
    {
        return $user->role->managesAthletes() && $user->bolehAksesCabor($session->sport);
    }

    /**
     * Atlet mengisi RPE barisnya sendiri. Pelatih fisik tidak memakai hak ini:
     * ia mengubah RPE lewat formulir sesi.
     */
    public function updateRpe(User $user, SessionParticipation $participation): bool
    {
        return $user->role->isAtlet()
            && $user->athlete_id !== null
            && $user->athlete_id === $participation->athlete_id;
    }
}
