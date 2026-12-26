<?php

namespace App\Support\Readiness;

use App\Enums\ReadinessStatus;
use App\Models\Athlete;
use App\Models\ReadinessEntry;
use App\Models\ReadinessQuestion;
use App\Models\Setting;
use App\Support\Pemulihan\ArahPemulihan;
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
    /**
     * Baseline pribadi untuk satu kolom ukuran mentah: RHR atau lama tidur.
     *
     * Beda dengan baseline() di tiga hal, dan ketiganya disengaja:
     *
     * 1. Tidak disaring per kuesioner. Nadi dan lama tidur tidak berubah artinya
     *    ketika pelatih menerbitkan kuesioner versi baru, sedangkan skor
     *    berubah artinya karena pertanyaannya berbeda.
     * 2. Baris yang kolomnya kosong dibuang, bukan dihitung nol. Atlet tanpa
     *    alat ukur tetap mengisi kuesionernya, dan nol bpm bukan nadi.
     * 3. Hasilnya tidak disimpan. Ia hanya pembanding tampilan, bukan dasar
     *    status warna, jadi tidak ada keputusan yang perlu direproduksi.
     *
     * Jendela dan jumlah minimal mengikuti pengaturan yang sama dengan skor,
     * supaya "biasanya" berarti hal yang sama di seluruh layar.
     *
     * @param  'rhr_bpm'|'sleep_minutes'  $kolom
     * @return array{mean: ?float, sd: ?float, n: int}
     */
    public static function baselineUkuran(Athlete $athlete, string $kolom, CarbonInterface $date): array
    {
        if (! in_array($kolom, ['rhr_bpm', 'sleep_minutes'], true)) {
            throw new InvalidArgumentException("Kolom ukuran tidak dikenal: {$kolom}.");
        }

        $jendela = (int) Setting::get('readiness.baseline_window_days', 28);
        $minimal = (int) Setting::get('readiness.baseline_min_entries', 14);

        $hari = $date->copy()->startOfDay();

        $nilai = ReadinessEntry::query()
            ->where('athlete_id', $athlete->id)
            ->whereNotNull($kolom)
            ->whereDate('entry_date', '>=', $hari->copy()->subDays($jendela)->toDateString())
            ->whereDate('entry_date', '<=', $hari->copy()->subDay()->toDateString())
            ->pluck($kolom)
            ->map(fn ($n): float => (float) $n);

        $n = $nilai->count();

        if ($n < $minimal || $n === 0) {
            return ['mean' => null, 'sd' => null, 'n' => $n];
        }

        $mean = $nilai->avg();
        $varians = $nilai->sum(fn (float $v): float => ($v - $mean) ** 2) / $n;

        return ['mean' => $mean, 'sd' => sqrt($varians), 'n' => $n];
    }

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

    /**
     * Dua status warna dari satu entri: lengkap dan tanpa_keluhan.
     *
     * Status lengkap = yang paling buruk dari tiga sinyal: z-score, jawaban tunggal
     * terendah, dan keluhan. Status tanpa_keluhan memakai dua sinyal pertama saja,
     * dan jawaban kesehatan serta nyeri otot tidak ikut sinyal jawaban terendah,
     * sehingga tidak pernah lebih buruk dari lengkap. Pemisahan ini disengaja (D-1):
     * pelatih teknik dan manajemen hanya boleh melihat status tanpa_keluhan, supaya
     * data kesehatan tidak bisa disimpulkan dari warna.
     *
     * $z null berarti baseline belum cukup: kedua status BelumAdaBaseline, berapa pun
     * sinyal lainnya. Ambang z dibaca dari Setting; fungsi ini tidak menyentuh database.
     *
     * Sinyal jawaban terendah memakai nilai ternormalisasi dikurangi scale_min
     * pertanyaannya sendiri: 0 merah, 1 kuning, selebihnya hijau. Nilai mentah tidak
     * dipakai karena pada pertanyaan berarah terbalik nilai terbaik akan tampak terburuk.
     *
     * $complaintNote hanya bermakna bila $complaint true: keluhan dengan catatan merah,
     * tanpa catatan kuning.
     *
     * @param  Collection<int, array{0: ReadinessQuestion, 1: int}>  $answers
     * @return array{lengkap: ReadinessStatus, tanpa_keluhan: ReadinessStatus}
     */
    public static function statuses(?float $z, Collection $answers, bool $complaint, bool $complaintNote): array
    {
        if ($z === null) {
            return [
                'lengkap' => ReadinessStatus::BelumAdaBaseline,
                'tanpa_keluhan' => ReadinessStatus::BelumAdaBaseline,
            ];
        }

        $kuning = (float) Setting::get('readiness.z_yellow', -1.0);
        $merah = (float) Setting::get('readiness.z_red', -1.5);

        $statusZ = match (true) {
            $z <= $merah => ReadinessStatus::Merah,
            $z <= $kuning => ReadinessStatus::Kuning,
            default => ReadinessStatus::Hijau,
        };

        // Jawaban kesehatan dan nyeri otot adalah data kesehatan: hanya untuk status lengkap.
        $jawabanUmum = $answers->reject(fn (array $pasangan): bool => in_array(
            ArahPemulihan::tema((string) $pasangan[0]->text),
            ArahPemulihan::TEMA_KESEHATAN,
            true,
        ));

        $statusKeluhan = match (true) {
            ! $complaint => ReadinessStatus::Hijau,
            $complaintNote => ReadinessStatus::Merah,
            default => ReadinessStatus::Kuning,
        };

        return [
            'lengkap' => self::terburuk(
                self::terburuk($statusZ, self::statusJawaban($answers)),
                $statusKeluhan,
            ),
            'tanpa_keluhan' => self::terburuk($statusZ, self::statusJawaban($jawabanUmum)),
        ];
    }

    /** Status dari jawaban terendah: nilai terburuk merah, satu di atasnya kuning. */
    private static function statusJawaban(Collection $answers): ReadinessStatus
    {
        $jarakTerendah = $answers
            ->map(fn (array $pasangan): int => $pasangan[0]->normalise($pasangan[1]) - $pasangan[0]->scale_min)
            ->min();

        return match (true) {
            $jarakTerendah === null => ReadinessStatus::Hijau,
            $jarakTerendah <= 0 => ReadinessStatus::Merah,
            $jarakTerendah === 1 => ReadinessStatus::Kuning,
            default => ReadinessStatus::Hijau,
        };
    }

    /**
     * Status paling buruk di antara dua status warna (Hijau < Kuning < Merah).
     */
    private static function terburuk(ReadinessStatus $a, ReadinessStatus $b): ReadinessStatus
    {
        $urutan = [
            ReadinessStatus::Hijau->value => 0,
            ReadinessStatus::Kuning->value => 1,
            ReadinessStatus::Merah->value => 2,
        ];

        return $urutan[$a->value] >= $urutan[$b->value] ? $a : $b;
    }
}
