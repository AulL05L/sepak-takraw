<?php

namespace App\Http\Resources;

use App\Models\ReadinessEntry;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Entri readiness LENGKAP, termasuk keluhan dan status penuh.
 *
 * Hanya dipakai untuk pembaca yang lolos ReadinessEntryPolicy::viewComplaints
 * (pelatih fisik, atau atlet pemilik entri). Pembaca lain wajib memakai
 * ReadinessStatusResource.
 *
 * @mixin ReadinessEntry
 */
class ReadinessEntryResource extends JsonResource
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
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'complaint' => $this->complaint,
            'complaint_note' => $this->complaint_note,
        ];
    }
}
