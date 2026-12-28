<?php

namespace App\Support\Tests\Items;

use App\Models\Anthropometric;
use App\Models\Athlete;
use App\Models\TestSession;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Butir tes antropometri pada layar sesi tes. Contoh bentuk untuk butir tes
 * lain: partial() menyebut partial Blade-nya, data() menyiapkan isinya.
 * Mendaftarkan butir baru = satu kelas seperti ini, satu partial di
 * resources/views/tes/butir, dan satu baris di TestSessionController::BUTIR.
 */
class AnthropometricItem implements ItemButirTes
{
    public static function partial(): string
    {
        return 'tes.butir.antropometri';
    }

    public static function label(): string
    {
        return 'Pengukuran tubuh (atlet terukur)';
    }

    public static function countsFor(array $sesiIds, array $atletIds): array
    {
        return Anthropometric::query()
            ->whereIn('test_session_id', $sesiIds)
            ->whereIn('athlete_id', $atletIds)
            ->selectRaw('test_session_id, count(*) as jumlah')
            ->groupBy('test_session_id')
            ->pluck('jumlah', 'test_session_id')
            ->map(fn ($n) => (int) $n)
            ->all();
    }

    /**
     * @return array{baris: Collection<int, Anthropometric>, belumDiukur: Collection<int, Athlete>}
     */
    public static function data(TestSession $sesi, User $pengguna): array
    {
        $baris = $sesi->anthropometrics()
            ->visibleTo($pengguna)
            ->with('athlete:id,code')
            ->get()
            ->sortBy(fn (Anthropometric $b) => $b->athlete->code)
            ->values();

        // Atlet yang belum diukur, untuk formulir pengisian. Hanya atlet aktif
        // (aturan atlet nonaktif ada di StoreAnthropometricRequest).
        $belumDiukur = $pengguna->can('create', [Anthropometric::class, $sesi])
            ? Athlete::query()
                ->where('is_active', true)
                ->where('sport', $sesi->sport)
                ->whereNotIn('id', $sesi->anthropometrics()->select('athlete_id'))
                ->orderBy('code')
                ->get(['id', 'code'])
            : collect();

        return ['baris' => $baris, 'belumDiukur' => $belumDiukur];
    }
}
