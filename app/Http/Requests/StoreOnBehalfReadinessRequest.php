<?php

namespace App\Http\Requests;

use App\Models\Athlete;
use App\Models\ReadinessEntry;

/**
 * Pelatih fisik mengisi readiness atas nama atlet. Aturan validasinya sama
 * dengan isian atlet sendiri; yang berbeda hanya siapa yang berhak.
 */
class StoreOnBehalfReadinessRequest extends StoreReadinessRequest
{
    /**
     * Otorisasi di sini supaya peran lain, termasuk atlet, mendapat 403
     * sebelum validasi berjalan.
     */
    public function authorize(): bool
    {
        $athlete = $this->route('athlete');

        return $athlete instanceof Athlete
            && ($this->user()?->can('createOnBehalf', [ReadinessEntry::class, $athlete]) ?? false);
    }
}
