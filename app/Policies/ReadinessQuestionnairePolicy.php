<?php

namespace App\Policies;

use App\Models\ReadinessQuestionnaire;
use App\Models\User;

/**
 * Pengaturan kuesioner readiness hanya untuk pelatih fisik, dan dibatasi
 * status versinya. Mesin statusnya ada di App\Enums\QuestionnaireStatus.
 */
class ReadinessQuestionnairePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->role->managesAthletes();
    }

    public function view(User $user, ReadinessQuestionnaire $questionnaire): bool
    {
        return $user->role->managesAthletes();
    }

    public function create(User $user): bool
    {
        return $user->role->managesAthletes();
    }

    /** Hanya draft yang boleh diubah; versi terbit diganti lewat versi baru. */
    public function update(User $user, ReadinessQuestionnaire $questionnaire): bool
    {
        return $user->role->managesAthletes() && $questionnaire->status()->isEditable();
    }

    public function delete(User $user, ReadinessQuestionnaire $questionnaire): bool
    {
        return $user->role->managesAthletes() && $questionnaire->status()->isDeletable();
    }

    public function publish(User $user, ReadinessQuestionnaire $questionnaire): bool
    {
        return $user->role->managesAthletes() && $questionnaire->status()->isEditable();
    }

    /** Mengunci hanya masuk akal untuk versi yang sedang dipakai. */
    public function lock(User $user, ReadinessQuestionnaire $questionnaire): bool
    {
        return $user->role->managesAthletes() && $questionnaire->status()->isLockable();
    }

    /** Versi baru disalin dari versi yang pernah terbit, bukan dari draft. */
    public function newVersion(User $user, ReadinessQuestionnaire $questionnaire): bool
    {
        return $user->role->managesAthletes() && ! $questionnaire->status()->isEditable();
    }
}
