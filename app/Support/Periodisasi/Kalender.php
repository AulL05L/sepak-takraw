<?php

namespace App\Support\Periodisasi;

use App\Enums\FasePeriodisasi;
use App\Models\Competition;
use App\Models\TrainingPhase;
use Carbon\Carbon;
use Carbon\CarbonInterface;

/**
 * Kalender periodisasi beberapa cabor pada satu rentang tanggal, dimuat dengan
 * dua query berapa pun jumlah hari dan cabornya.
 */
final class Kalender
{
    /** Pertandingan dianggap dekat dari sehari sesudah sampai tiga hari sebelumnya. */
    public const DEKAT_SEBELUM = 3;

    public const DEKAT_SESUDAH = 1;

    /** @var array<string, list<TrainingPhase>> */
    private array $fase = [];

    /** @var array<string, list<string>> tanggal pertandingan per cabor */
    private array $tanding = [];

    /**
     * @param  list<string>  $cabor
     */
    public function __construct(array $cabor, CarbonInterface $awal, CarbonInterface $akhir)
    {
        $cabor = array_values(array_unique(array_filter($cabor)));
        if ($cabor === []) {
            return;
        }

        TrainingPhase::query()
            ->whereIn('sport', $cabor)
            ->whereDate('start_date', '<=', $akhir->toDateString())
            ->whereDate('end_date', '>=', $awal->toDateString())
            ->orderBy('start_date')
            ->get()
            ->each(function (TrainingPhase $f): void {
                $this->fase[$f->sport][] = $f;
            });

        Competition::query()
            ->whereIn('sport', $cabor)
            ->whereDate('match_date', '>=', $awal->copy()->subDays(self::DEKAT_SESUDAH)->toDateString())
            ->whereDate('match_date', '<=', $akhir->copy()->addDays(self::DEKAT_SEBELUM)->toDateString())
            ->orderBy('match_date')
            ->get(['sport', 'match_date'])
            ->each(function (Competition $c): void {
                $this->tanding[$c->sport][] = $c->match_date->toDateString();
            });
    }

    public function fasePada(?string $cabor, CarbonInterface $hari): ?FasePeriodisasi
    {
        $t = $hari->toDateString();
        foreach ($this->fase[$cabor ?? ''] ?? [] as $f) {
            if ($f->start_date->toDateString() <= $t && $f->end_date->toDateString() >= $t) {
                return $f->phase;
            }
        }

        return null;
    }

    /**
     * Selisih hari ke pertandingan terdekat dalam jendela "dekat", positif bila
     * pertandingan masih akan datang, 0 pada harinya, -1 sehari sesudahnya.
     * Pertandingan yang akan datang didahulukan dari yang baru lewat.
     */
    public function hariKePertandingan(?string $cabor, CarbonInterface $hari): ?int
    {
        $hasil = null;
        foreach ($this->tanding[$cabor ?? ''] ?? [] as $tanggal) {
            $selisih = (int) round($hari->copy()->startOfDay()->diffInDays(Carbon::parse($tanggal, $hari->getTimezone())->startOfDay(), false));
            if ($selisih < -self::DEKAT_SESUDAH || $selisih > self::DEKAT_SEBELUM) {
                continue;
            }
            if ($hasil === null || ($selisih >= 0 && ($hasil < 0 || $selisih < $hasil))) {
                $hasil = $selisih;
            }
        }

        return $hasil;
    }

    /**
     * Ringkasan untuk kepala layar: fase hari ini dan pertandingan berikutnya
     * (paling jauh 30 hari) tiap cabor. Dua query.
     *
     * @param  list<string>  $cabor
     * @return list<array{cabor: string, fase: ?FasePeriodisasi, tanding: ?Competition, hariLagi: ?int}>
     */
    public static function ringkasan(array $cabor, CarbonInterface $hari): array
    {
        $fase = TrainingPhase::query()->whereIn('sport', $cabor)
            ->whereDate('start_date', '<=', $hari->toDateString())
            ->whereDate('end_date', '>=', $hari->toDateString())
            ->get()->keyBy('sport');
        $tanding = Competition::query()->whereIn('sport', $cabor)
            ->whereDate('match_date', '>=', $hari->toDateString())
            ->whereDate('match_date', '<=', $hari->copy()->addDays(30)->toDateString())
            ->orderBy('match_date')->get()->groupBy('sport');

        return array_map(function (string $k) use ($fase, $tanding, $hari): array {
            $t = $tanding->get($k)?->first();

            return [
                'cabor' => $k,
                'fase' => $fase->get($k)?->phase,
                'tanding' => $t,
                'hariLagi' => $t === null ? null : (int) round($hari->copy()->startOfDay()->diffInDays($t->match_date->copy()->startOfDay())),
            ];
        }, $cabor);
    }
}
