<?php

namespace App\Http\Resources;

use App\Models\ReadinessEntry;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Entri readiness TANPA sinyal keluhan (D-1), untuk pembaca yang tidak boleh
 * melihat data kesehatan.
 *
 * Kunci `status` di sini sengaja diisi dari kolom status_tanpa_keluhan, bukan
 * kolom status. Kalau status penuh ikut keluar, pembaca bisa membandingkannya
 * dengan skor kuesioner dan menyimpulkan siapa yang melapor keluhan. complaint
 * dan complaint_note juga tidak ada sama sekali (bukan null).
 *
 * @mixin ReadinessEntry
 */
class ReadinessStatusResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'entry_date' => $this->entry_date->toDateString(),
            'score' => (float) $this->score,
            'z_score' => $this->z_score === null ? null : (float) $this->z_score,
            'status' => $this->status_tanpa_keluhan->value,
        ];
    }
}
