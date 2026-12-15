<?php

namespace App\Support\Pemulihan;

use App\Enums\KeputusanPelatih;
use App\Models\RecoveryDecision;
use Illuminate\Support\Collection;

/**
 * Langkah "evaluasi": apakah kondisi atlet membaik sehari setelah pelatih
 * memutuskan. Hasilnya dibaca dari arah pemulihan keesokan harinya:
 * lebih ringan = membaik, sama = tetap, lebih berat = memburuk, tidak ada
 * isian = belum bisa dinilai.
 */
final class EvaluasiKeputusan
{
    /** Bobot arah: makin besar makin perlu ditangani. */
    public const BOBOT = ['lanjut' => 0, 'kurangi' => 1, 'pulihkan' => 2];

    public const HASIL = ['membaik' => 'Membaik', 'tetap' => 'Tetap', 'memburuk' => 'Memburuk', 'belum' => 'Belum bisa dinilai'];

    public static function hasil(string $arahHariItu, ?string $arahBesok): string
    {
        $a = self::BOBOT[$arahHariItu] ?? null;
        $b = $arahBesok === null ? null : (self::BOBOT[$arahBesok] ?? null);

        return match (true) {
            $a === null || $b === null => 'belum',
            $b < $a => 'membaik',
            $b === $a => 'tetap',
            default => 'memburuk',
        };
    }

    /**
     * Rekap per keputusan.
     *
     * @param  Collection<int, RecoveryDecision>  $keputusan
     * @param  array<int, array<string, ?string>>  $arahPer  [idAtlet][tanggal] => arah
     * @return array<string, array<string, int>> [keputusan][hasil] => jumlah, plus 'jumlah'
     */
    public static function rekap(Collection $keputusan, array $arahPer): array
    {
        $rekap = [];
        foreach (KeputusanPelatih::cases() as $k) {
            $rekap[$k->value] = array_fill_keys(array_keys(self::HASIL), 0) + ['jumlah' => 0];
        }
        foreach ($keputusan as $d) {
            $besok = $d->decided_for->copy()->addDay()->toDateString();
            $h = self::hasil($d->arah, $arahPer[$d->athlete_id][$besok] ?? null);
            $rekap[$d->keputusan->value][$h]++;
            $rekap[$d->keputusan->value]['jumlah']++;
        }

        return $rekap;
    }
}
