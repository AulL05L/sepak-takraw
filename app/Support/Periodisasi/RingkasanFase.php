<?php

namespace App\Support\Periodisasi;

use App\Enums\Attendance;
use App\Models\Athlete;
use App\Models\Competition;
use App\Models\ReadinessEntry;
use App\Models\SessionParticipation;
use App\Models\TrainingPhase;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Dasbor satu fase periodisasi: beban latihan dan kesiapan atlet cabor itu
 * selama fase berjalan, per minggu fase (minggu ke-1 mulai di tanggal mulai
 * fase, bukan Senin kalender). Hari setelah hari ini tidak dihitung.
 *
 * D-1: warna kesiapan memakai status_tanpa_keluhan bagi pembaca yang tidak
 * boleh melihat keluhan atlet itu.
 */
class RingkasanFase
{
    public const STATUS = ['hijau', 'kuning', 'merah'];

    public static function buat(TrainingPhase $fase, User $pembaca, CarbonImmutable $hariIni): array
    {
        $mulai = CarbonImmutable::parse($fase->start_date->toDateString());
        $selesai = CarbonImmutable::parse($fase->end_date->toDateString());
        $akhirData = $selesai->min($hariIni);
        $panjang = (int) $mulai->diffInDays($selesai) + 1;
        $berjalan = $hariIni->lt($mulai) ? 0 : (int) min($panjang, $mulai->diffInDays($hariIni) + 1);
        $nMinggu = (int) ceil($panjang / 7);

        $atlet = Athlete::query()->where('sport', $fase->sport)->where('is_active', true)->orderBy('code')->get(['id', 'code', 'name']);
        $ids = $atlet->pluck('id');
        $bolehKeluhan = $pembaca->can('viewComplaints', [ReadinessEntry::class, null]);

        $ikut = collect();
        $entri = collect();
        if ($berjalan > 0 && $ids->isNotEmpty()) {
            $ikut = SessionParticipation::query()
                ->join('training_sessions', 'training_sessions.id', '=', 'session_participations.training_session_id')
                ->whereIn('session_participations.athlete_id', $ids)
                ->whereDate('training_sessions.session_date', '>=', $mulai->toDateString())
                ->whereDate('training_sessions.session_date', '<=', $akhirData->toDateString())
                ->get(['session_participations.athlete_id', 'session_participations.training_session_id', 'session_participations.attendance',
                    'session_participations.rpe', 'session_participations.load_au', 'training_sessions.session_date']);
            $entri = ReadinessEntry::query()
                ->whereIn('athlete_id', $ids)
                ->whereDate('entry_date', '>=', $mulai->toDateString())
                ->whereDate('entry_date', '<=', $akhirData->toDateString())
                ->get(['athlete_id', 'entry_date', 'status', 'status_tanpa_keluhan']);
        }

        $statusDari = fn (ReadinessEntry $e): ?string => ($bolehKeluhan ? $e->status : $e->status_tanpa_keluhan)?->value;
        $mingguKe = fn ($t): int => (int) floor($mulai->diffInDays(CarbonImmutable::parse($t)->startOfDay()) / 7);
        $nAtlet = max(1, $atlet->count());

        $minggu = [];
        for ($i = 0; $i < $nMinggu; $i++) {
            $awalM = $mulai->addDays($i * 7);
            $akhirM = $awalM->addDays(6)->min($selesai);
            $hariData = $awalM->gt($akhirData) ? 0 : (int) $awalM->diffInDays($akhirM->min($akhirData)) + 1;
            $minggu[$i] = [
                'ke' => $i + 1, 'awal' => $awalM, 'akhir' => $akhirM, 'hariData' => $hariData,
                'beban' => 0, 'sesi' => [], 'status' => array_fill_keys(self::STATUS, 0), 'terisi' => 0,
            ];
        }

        foreach ($ikut as $p) {
            $i = $mingguKe($p->session_date);
            if (isset($minggu[$i])) {
                $minggu[$i]['beban'] += (int) $p->load_au;
                $minggu[$i]['sesi'][$p->training_session_id] = true;
            }
        }
        foreach ($entri as $e) {
            $i = $mingguKe($e->entry_date);
            $s = $statusDari($e);
            if (isset($minggu[$i])) {
                $minggu[$i]['terisi']++;
                if (isset($minggu[$i]['status'][$s])) {
                    $minggu[$i]['status'][$s]++;
                }
            }
        }
        foreach ($minggu as &$m) {
            $m['sesi'] = count($m['sesi']);
            $m['bebanPerAtlet'] = $m['hariData'] > 0 ? (int) round($m['beban'] / $nAtlet) : null;
            $m['pengisian'] = $m['hariData'] > 0 ? $m['terisi'] / ($nAtlet * $m['hariData']) : null;
        }
        unset($m);

        $hadir = $ikut->filter(fn ($p) => $p->attendance instanceof Attendance && $p->attendance->countsAsPresent());
        $rpe = $hadir->pluck('rpe')->filter();
        $hitungStatus = array_fill_keys(self::STATUS, 0);
        foreach ($entri as $e) {
            $s = $statusDari($e);
            if (isset($hitungStatus[$s])) {
                $hitungStatus[$s]++;
            }
        }

        $perAtlet = $atlet->map(function (Athlete $a) use ($ikut, $entri, $statusDari): array {
            $p = $ikut->where('athlete_id', $a->id);
            $h = $p->filter(fn ($x) => $x->attendance instanceof Attendance && $x->attendance->countsAsPresent());
            $st = array_fill_keys(self::STATUS, 0);
            $e = $entri->where('athlete_id', $a->id);
            foreach ($e as $x) {
                $s = $statusDari($x);
                if (isset($st[$s])) {
                    $st[$s]++;
                }
            }

            return [
                'atlet' => $a,
                'hadir' => $h->count(),
                'sesi' => $p->count(),
                'beban' => (int) $p->sum('load_au'),
                'rpe' => $h->pluck('rpe')->filter()->avg(),
                'status' => $st,
                'terisi' => $e->count(),
            ];
        });

        $hariData = $berjalan;

        return [
            'fase' => $fase,
            'panjang' => $panjang,
            'berjalan' => $berjalan,
            'minggu' => array_values($minggu),
            'nAtlet' => $atlet->count(),
            'sesi' => $ikut->pluck('training_session_id')->unique()->count(),
            'bebanPerAtletPerMinggu' => $hariData > 0 ? (int) round($ikut->sum('load_au') / $nAtlet / max(1, $hariData / 7)) : null,
            'rpe' => $rpe->isEmpty() ? null : round($rpe->avg(), 1),
            'kehadiran' => $ikut->isEmpty() ? null : $hadir->count() / $ikut->count(),
            'status' => $hitungStatus,
            'pengisian' => $hariData > 0 && $atlet->isNotEmpty() ? $entri->count() / ($atlet->count() * $hariData) : null,
            'perAtlet' => $perAtlet,
            'tanding' => Competition::query()->where('sport', $fase->sport)
                ->whereDate('match_date', '>=', $mulai->toDateString())
                ->whereDate('match_date', '<=', $selesai->toDateString())
                ->orderBy('match_date')->get(),
            'sebelum' => TrainingPhase::query()->where('sport', $fase->sport)->whereDate('start_date', '<', $mulai->toDateString())->orderByDesc('start_date')->first(),
            'sesudah' => TrainingPhase::query()->where('sport', $fase->sport)->whereDate('start_date', '>', $mulai->toDateString())->orderBy('start_date')->first(),
        ];
    }
}
