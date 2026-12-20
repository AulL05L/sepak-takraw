<?php

namespace App\Policies;

use App\Models\Athlete;
use App\Models\ReadinessEntry;
use App\Models\User;

/**
 * Hak akses entri readiness. Controller dan FormRequest sama-sama memanggilnya,
 * jadi peran yang tidak berhak mendapat 403, bukan 422.
 *
 * Pelatih teknik dan manajemen sengaja tidak punya hak di sini: mereka hanya
 * boleh melihat status_tanpa_keluhan (D-1), dan itu disajikan lewat layar lain.
 */
class ReadinessEntryPolicy
{
    /** Pelatih fisik melihat entri semua atlet. */
    public function viewAny(User $user): bool
    {
        return $user->role->managesAthletes();
    }

    /** Atlet hanya melihat entrinya sendiri. */
    public function view(User $user, ReadinessEntry $entry): bool
    {
        if ($user->role->managesAthletes()) {
            return true;
        }

        return $user->role->isAtlet()
            && $user->athlete_id !== null
            && $user->athlete_id === $entry->athlete_id;
    }

    /** Atlet yang akunnya terhubung ke profil atlet mengisi untuk dirinya sendiri. */
    public function create(User $user): bool
    {
        return $user->role->isAtlet() && $user->athlete_id !== null;
    }

    /** Pelatih fisik mengisikan atas nama atlet lewat POST /readiness/atlet/{athlete}. */
    public function createOnBehalf(User $user, ?Athlete $athlete = null): bool
    {
        return $user->role->managesAthletes()
            && ($athlete === null || $user->bolehAksesCabor($athlete->sport));
    }

    /**
     * Membuka seri readiness satu atlet (JSON untuk grafik). Pelatih fisik dan
     * pelatih teknik melihat semua atlet, atlet hanya dirinya sendiri.
     * Manajemen tidak: tampilan agregat mereka datang lewat layar lain.
     */
    public function viewSeries(User $user, ?Athlete $athlete = null): bool
    {
        return ($user->role->viewsAthleteRoster() && ($athlete === null || $user->bolehAksesCabor($athlete->sport)))
            || $this->pemilik($user, $athlete);
    }

    /**
     * Dasbor Hari Ini: kesiapan seluruh skuad per atlet. Pelatih fisik dan
     * pelatih teknik, sama seperti daftar atlet. Manajemen tidak: dasbor ini
     * per atlet, bukan agregat, dan manajemen tidak punya akses ke roster.
     */
    public function viewTeam(User $user): bool
    {
        return $user->role->viewsAthleteRoster();
    }

    /**
     * Ringkasan manajemen: hitungan dan rerata tingkat skuad, tanpa data per
     * atlet. Ability tersendiri, bukan viewTeam, karena himpunan perannya lain:
     * manajemen termasuk (dan tetap tanpa akses roster), pelatih teknik tidak.
     */
    public function viewSummary(User $user): bool
    {
        return $user->role->viewsSquadSummary();
    }

    /**
     * D-1: boleh melihat keluhan (data kesehatan) atlet ini? Pelatih fisik dan
     * atlet pemilik, ya. Pelatih teknik tidak, sehingga ia hanya menerima
     * status_tanpa_keluhan.
     */
    public function viewComplaints(User $user, ?Athlete $athlete = null): bool
    {
        return ($user->role->managesAthletes() && ($athlete === null || $user->bolehAksesCabor($athlete->sport)))
            || $this->pemilik($user, $athlete);
    }

    private function pemilik(User $user, ?Athlete $athlete): bool
    {
        return $athlete !== null
            && $user->role->isAtlet()
            && $user->athlete_id !== null
            && $user->athlete_id === $athlete->id;
    }
}
