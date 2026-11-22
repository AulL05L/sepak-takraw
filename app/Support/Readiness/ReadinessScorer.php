<?php

namespace App\Support\Readiness;

use App\Models\ReadinessQuestion;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * Penghitung skor readiness. Murni perhitungan: jawaban diterima sebagai
 * argumen, tanpa HTTP dan tanpa basis data, supaya bisa diuji tanpa database.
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
}
