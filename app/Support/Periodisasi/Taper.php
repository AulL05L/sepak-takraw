<?php

namespace App\Support\Periodisasi;

use App\Models\Athlete;
use App\Models\Competition;
use App\Models\SessionParticipation;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Jendela taper menjelang pertandingan (Bosquet dkk., 2007): selama sekitar
 * dua minggu sebelum pertandingan, volume latihan turun 41 sampai 60 persen
 * dari biasanya, intensitas dan frekuensi tetap.
 *
 * "Biasanya" = rata-rata beban mingguan per atlet pada empat minggu sebelum
 * jendela taper dibuka. "Kini" = beban 7 hari terakhir per atlet. Keduanya
 * rata-rata atlet aktif cabor itu yang punya beban acuan, dari sRPE (AU). Tiga query, berapa pun
 * jumlah cabor dan atletnya.
 */
class Taper
{
    public const JENDELA_HARI = 14;

    public const TURUN_MIN = 0.41;

    public const TURUN_MAKS = 0.60;

    /**
     * @param  list<string>  $cabor
     * @return array<string, array{tanding: Competition, hariLagi: int, mulai: CarbonImmutable, acuan: ?int, kini: ?int, turun: ?float, targetBawah: ?int, targetAtas: ?int, status: string}>
     */
    public static function untuk(array $cabor, CarbonInterface $hari): array
    {
        $hari = CarbonImmutable::parse($hari->toDateString());

        // Pertandingan pertama dalam jendela; hari kedua turnamen ikut jendela yang sama.
        $tanding = Competition::query()->whereIn('sport', $cabor)
            ->whereDate('match_date', '>=', $hari->toDateString())
            ->whereDate('match_date', '<=', $hari->addDays(self::JENDELA_HARI)->toDateString())
            ->orderBy('match_date')->get()->groupBy('sport')->map->first();
        if ($tanding->isEmpty()) {
            return [];
        }

        $atlet = Athlete::query()->whereIn('sport', $tanding->keys())->where('is_active', true)->get(['id', 'sport']);
        $mulaiPaling = $tanding->min(fn ($t) => $t->match_date)->copy()->subDays(self::JENDELA_HARI + 28);
        $beban = SessionParticipation::query()
            ->join('training_sessions', 'training_sessions.id', '=', 'session_participations.training_session_id')
            ->whereIn('session_participations.athlete_id', $atlet->pluck('id'))
            ->whereDate('training_sessions.session_date', '>=', $mulaiPaling->toDateString())
            ->whereDate('training_sessions.session_date', '<=', $hari->toDateString())
            ->get(['session_participations.athlete_id', 'session_participations.load_au', 'training_sessions.session_date']);
        $caborAtlet = $atlet->pluck('sport', 'id');

        $hasil = [];
        foreach ($tanding as $k => $t) {
            $tgl = CarbonImmutable::parse($t->match_date->toDateString());
            $mulai = $tgl->subDays(self::JENDELA_HARI);
            // Hanya atlet yang punya beban acuan: atlet baru tidak menarik rata-rata.
            $di = fn ($baris, CarbonImmutable $a, CarbonImmutable $z) => (int) $baris
                ->filter(fn ($b) => ($d = CarbonImmutable::parse($b->session_date)->startOfDay())->gte($a) && $d->lte($z))
                ->sum('load_au');
            $perAtlet = $beban->filter(fn ($b) => $caborAtlet[$b->athlete_id] === $k)->groupBy('athlete_id')
                ->map(fn ($baris) => [$di($baris, $mulai->subDays(28), $mulai->subDay()), $di($baris, $hari->subDays(6), $hari)])
                ->filter(fn ($x) => $x[0] > 0);
            $n = $perAtlet->count();
            $acuan = $n > 0 ? (int) round($perAtlet->sum(fn ($x) => $x[0]) / $n / 4) : null;
            $kini = $n > 0 ? (int) round($perAtlet->sum(fn ($x) => $x[1]) / $n) : null;
            $turun = $acuan ? 1 - $kini / $acuan : null;

            $hasil[$k] = [
                'tanding' => $t,
                'hariLagi' => (int) $hari->diffInDays($tgl),
                'mulai' => $mulai,
                'acuan' => $acuan,
                'kini' => $kini,
                'turun' => $turun,
                'targetBawah' => $acuan ? (int) round($acuan * (1 - self::TURUN_MAKS)) : null,
                'targetAtas' => $acuan ? (int) round($acuan * (1 - self::TURUN_MIN)) : null,
                'status' => match (true) {
                    $turun === null => 'tanpa_acuan',
                    $turun < self::TURUN_MIN => 'belum_turun',
                    $turun > self::TURUN_MAKS => 'terlalu_turun',
                    default => 'sesuai',
                },
            ];
        }

        return $hasil;
    }
}
