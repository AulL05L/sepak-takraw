<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ReadinessEntryResource;
use App\Http\Resources\ReadinessStatusResource;
use App\Models\Athlete;
use App\Models\ReadinessEntry;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Seri readiness satu atlet sebagai JSON, untuk grafik.
 *
 * Bentuk datanya ditentukan Policy, bukan peran: siapa yang boleh melihat
 * keluhan dijawab satu kali oleh ReadinessEntryPolicy::viewComplaints.
 */
class ReadinessSeriesController extends Controller
{
    public function __invoke(Athlete $athlete): AnonymousResourceCollection
    {
        // Otorisasi sebelum satu baris pun dimuat.
        $this->authorize('viewSeries', [ReadinessEntry::class, $athlete]);

        $resource = request()->user()->can('viewComplaints', [ReadinessEntry::class, $athlete])
            ? ReadinessEntryResource::class
            : ReadinessStatusResource::class;

        $entri = ReadinessEntry::query()
            ->where('athlete_id', $athlete->id)
            ->orderBy('entry_date')
            ->get();

        return $resource::collection($entri);
    }
}
