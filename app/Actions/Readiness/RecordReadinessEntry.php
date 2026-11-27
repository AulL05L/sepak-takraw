<?php

namespace App\Actions\Readiness;

use App\Models\Athlete;
use App\Models\ReadinessEntry;
use App\Models\ReadinessQuestionnaire;
use App\Models\RuleVersion;
use App\Models\User;
use App\Support\Readiness\ReadinessScorer;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Satu-satunya jalur penyimpanan entri readiness: dipakai atlet yang mengisi
 * sendiri dan pelatih fisik yang mengisi atas nama atlet. Rumus skor, baseline,
 * z-score dan status hanya ada di sini, jadi tidak ada dua salinan yang harus
 * diubah bersamaan.
 *
 * Duplikat entri per hari tidak ditangani di sini: kunci unik database melempar
 * UniqueConstraintViolationException dan pemanggil yang menerjemahkannya.
 */
class RecordReadinessEntry
{
    /**
     * Hari ini menurut WIB. Diturunkan dari now() dengan zona aplikasi, bukan
     * dari tanggal UTC, supaya isian jam 06.00 WIB tidak jatuh ke kemarin.
     */
    public static function hariIni(): Carbon
    {
        return Carbon::now(config('app.timezone'))->startOfDay();
    }

    public static function sudahAdaHariIni(Athlete $athlete): bool
    {
        return ReadinessEntry::query()
            ->where('athlete_id', $athlete->id)
            ->whereDate('entry_date', self::hariIni()->toDateString())
            ->exists();
    }

    /**
     * @param  array<int|string, int|string>  $answers  jawaban mentah per id pertanyaan, sudah tervalidasi
     * @param  User  $filledBy  pengguna yang benar-benar mengetik; filled_by_self ditentukan dari athlete_id-nya
     */
    /**
     * $rhrBpm dan $sleepMinutes opsional dan boleh null: atlet tanpa alat ukur
     * tetap harus bisa mengisi kuesionernya. Keduanya hanya disimpan mentah dan
     * tidak ikut menentukan skor maupun status, jadi entri tanpa keduanya tetap
     * menghasilkan warna yang sama seperti sebelum kolom ini ada.
     */
    public function handle(
        Athlete $athlete,
        ReadinessQuestionnaire $questionnaire,
        array $answers,
        bool $complaint,
        ?string $complaintNote,
        User $filledBy,
        ?int $rhrBpm = null,
        ?int $sleepMinutes = null,
    ): ReadinessEntry {
        $tanggal = self::hariIni();

        // Pasangan [pertanyaan, jawaban mentah]; pembalikan arah dilakukan scorer.
        $jawaban = $questionnaire->questions->map(
            fn ($pertanyaan): array => [$pertanyaan, (int) $answers[$pertanyaan->id]],
        );

        $catatan = $complaint ? trim((string) $complaintNote) : '';

        $skor = ReadinessScorer::score($jawaban);
        $baseline = ReadinessScorer::baseline($athlete, $questionnaire->id, $tanggal);
        $z = ReadinessScorer::zScore($skor, $baseline);
        $status = ReadinessScorer::statuses($z, $jawaban, $complaint, $catatan !== '');

        return DB::transaction(function () use ($athlete, $questionnaire, $tanggal, $jawaban, $complaint, $catatan, $rhrBpm, $sleepMinutes, $skor, $baseline, $z, $status, $filledBy): ReadinessEntry {
            $entri = ReadinessEntry::create([
                'athlete_id' => $athlete->id,
                'entry_date' => $tanggal->toDateString(),
                'questionnaire_id' => $questionnaire->id,
                'complaint' => $complaint,
                'complaint_note' => $catatan !== '' ? $catatan : null,
                'rhr_bpm' => $rhrBpm,
                'sleep_minutes' => $sleepMinutes,
                'score' => $skor,
                'baseline_mean' => $baseline['mean'],
                'baseline_sd' => $baseline['sd'],
                'baseline_n' => $baseline['n'],
                'z_score' => $z,
                // D-1: dua status disimpan terpisah; pelatih teknik hanya melihat yang kedua.
                'status' => $status['lengkap'],
                'status_tanpa_keluhan' => $status['tanpa_keluhan'],
                'rule_version' => RuleVersion::current()->version,
                'filled_by_user_id' => $filledBy->id,
                'filled_by_self' => $filledBy->athlete_id === $athlete->id,
            ]);

            foreach ($jawaban as [$pertanyaan, $nilai]) {
                $entri->answers()->create([
                    'question_id' => $pertanyaan->id,
                    'value' => $nilai,
                ]);
            }

            return $entri;
        });
    }
}
