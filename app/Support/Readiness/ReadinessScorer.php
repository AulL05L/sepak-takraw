<?php

namespace App\Support\Readiness;

use App\Models\Athlete;
use App\Models\ReadinessEntry;
use App\Models\ReadinessQuestion;
use App\Models\Setting;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * Penghitung skor readiness. score() murni perhitungan: jawaban diterima sebagai
 * argumen, tanpa HTTP dan tanpa basis data. baseline() membaca entri dan Setting dari database.
 */
class ReadinessScorer
{
    /**
     * Skor rata-rata semua jawaban setelah arahnya diseragamkan.
     *
     * Bentuk $answers: Collection berisi pasangan array [ReadinessQuestion $pertanyaan, int $nilai],
     * dengan $nilai adalah jawaban mentah sebelum dibalik. Pembalikan dilakukan di sini
     * lewat ReadinessQuestion::normalise(), supaya aturan arah hanya ada di satu tempat.
     *
     * Pembulatan dilakukan pada rata-rata akhir, bukan per jawaban, agar
     * selisih pembulatan tidak menumpuk di skor gabungan.
     *
     * Kuesioner tanpa jawaban melempar exception, bukan mengembalikan 0.0: angka 0.0 berada
     * di bawah minimum skala dan akan tampak sebagai skor sangat rendah yang sah, sehingga
     * status turunan bisa salah tanpa tanda kesalahan. Kosong berarti bug pemanggil, bukan skor.
     *
     * @param  Collection<int, array{0: ReadinessQuestion, 1: int}>  $answers
     *
     * @throws InvalidArgumentException jika $answers kosong.
     */
    public static function score(Collection $answers): float
    {
        if ($answers->isEmpty()) {
            throw new InvalidArgumentException('Skor readiness tidak bisa dihitung tanpa jawaban. Pemanggil harus memberi minimal satu jawaban.');
        }

        $normalised = $answers->map(
            fn (array $pasangan): int => $pasangan[0]->normalise($pasangan[1]),
        );

        return round((float) $normalised->avg(), 2);
    }

    /**
     * Baseline pribadi atlet: rata-rata dan simpangan baku skor pada jendela
     * [D-N, D-1], inklusif di kedua ujung dan tanpa hari D itu sendiri. Hari D
     * dikecualikan supaya skor yang sedang dinilai tidak ikut menentukan
     * pembandingnya. N dan minimal entri dibaca dari Setting, bukan ditulis mati.
     *
     * Hanya entri pada kuesioner yang sama yang dihitung, karena skor antar
     * versi kuesioner tidak sebanding.
     *
     * Jika jumlah entri (n) di bawah minimum, n dikembalikan apa adanya tetapi
     * mean dan sd null: baseline setipis itu belum layak dipakai, dan null
     * mencegah pemanggil memakai angkanya tanpa sengaja.
     *
     * Simpangan baku memakai rumus populasi (dibagi n). Nilai sd yang dilaporkan
     * adalah nilai nyata; lantai sd baru diterapkan saat membagi di zScore().
     *
     * @return array{mean: ?float, sd: ?float, n: int}
     */
    public static function baseline(Athlete $athlete, int $questionnaireId, CarbonInterface $date): array
    {
        $jendela = (int) Setting::get('readiness.baseline_window_days', 28);
        $minimal = (int) Setting::get('readiness.baseline_min_entries', 14);

        $hari = $date->copy()->startOfDay();

        $skor = ReadinessEntry::query()
            ->where('athlete_id', $athlete->id)
            ->where('questionnaire_id', $questionnaireId)
            ->whereDate('entry_date', '>=', $hari->copy()->subDays($jendela)->toDateString())
            ->whereDate('entry_date', '<=', $hari->copy()->subDay()->toDateString())
            ->pluck('score')
            ->map(fn ($nilai): float => (float) $nilai);

        $n = $skor->count();

        if ($n < $minimal || $n === 0) {
            return ['mean' => null, 'sd' => null, 'n' => $n];
        }

        $mean = $skor->avg();
        $varians = $skor->sum(fn (float $nilai): float => ($nilai - $mean) ** 2) / $n;

        return ['mean' => $mean, 'sd' => sqrt($varians), 'n' => $n];
    }

    /**
     * Z-score skor terhadap baseline: (skor - mean) / max(sd, lantai).
     *
     * Mengembalikan null bila baseline belum cukup (mean null). Lantai sd dari
     * Setting mencegah pembagian dengan nol atau z yang meledak saat skor atlet
     * hampir tidak bervariasi.
     *
     * @param  array{mean: ?float, sd: ?float, n: int}  $baseline
     */
    public static function zScore(float $score, array $baseline): ?float
    {
        if ($baseline['mean'] === null || $baseline['sd'] === null) {
            return null;
        }

        $lantai = (float) Setting::get('readiness.sd_floor', 0.1);

        return ($score - $baseline['mean']) / max($baseline['sd'], $lantai);
    }
}
