<?php

namespace App\Support\Tests\Items;

use App\Models\Athlete;
use App\Models\TestItem;
use App\Models\TestResult;
use App\Models\TestSession;
use App\Models\User;
use App\Support\Tests\AlasanHasil;
use Illuminate\Support\Collection;

/**
 * Butir hasil tes fisik pada layar sesi tes. Satu kelas untuk semua item tes:
 * item beda hanya data (tipe hitung, bilateral), bukan perilaku layar, jadi
 * layar sesi hanya menampilkan ringkasan per atlet dan menautkan ke layar isian
 * /tes/{sesi}/atlet/{atlet}.
 */
class TestResultItem implements ItemButirTes
{
    public static function partial(): string
    {
        return 'tes.butir.hasil';
    }

    public static function label(): string
    {
        return 'Hasil tes fisik (atlet bertes)';
    }

    public static function countsFor(array $sesiIds, array $atletIds): array
    {
        return TestResult::query()
            ->whereIn('test_session_id', $sesiIds)
            ->whereIn('athlete_id', $atletIds)
            ->selectRaw('test_session_id, count(distinct athlete_id) as jumlah')
            ->groupBy('test_session_id')
            ->pluck('jumlah', 'test_session_id')
            ->map(fn ($n) => (int) $n)
            ->all();
    }

    /**
     * @return array{ringkasan: Collection<int, array{atlet: Athlete, terisi: int, diharapkan: int, menunggu: int}>, bisaUbah: bool}
     */
    public static function data(TestSession $sesi, User $pengguna): array
    {
        $baris = $sesi->testResults()->visibleTo($pengguna)->get(['athlete_id', 'value', 'extra']);

        $perAtlet = $baris->groupBy('athlete_id');

        // Sesi tes milik satu cabor: hanya atlet cabor itu.
        $atlet = Athlete::query()
            ->where('sport', $sesi->sport)
            ->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $perAtlet->keys()))
            ->when($pengguna->role->isAtlet(), fn ($q) => $q->whereKey($pengguna->athlete_id ?? 0))
            ->orderBy('code')
            ->get(['id', 'code', 'sport', 'position']);

        // Jumlah hasil yang diharapkan per atlet: satu per item aktif, dua untuk item
        // dua sisi (kanan dan kiri). Dipakai untuk status Lengkap / Kurang N tes.
        // Item khusus cabor hanya diharapkan dari atlet cabor itu.
        $aktif = TestItem::query()->where('is_active', true)->get();
        $diharapkanUntuk = fn (Athlete $a): int => (int) $aktif->filter(fn ($i) => $i->berlakuUntuk($a->sport, $a->position))
            ->sum(fn (TestItem $i) => $i->isBilateral() ? 2 : 1);

        $ringkasan = $atlet->map(function (Athlete $a) use ($perAtlet, $diharapkanUntuk) {
            $milik = $perAtlet->get($a->id, collect());

            return [
                'atlet' => $a,
                'terisi' => $milik->count(),
                'diharapkan' => $diharapkanUntuk($a),
                'menunggu' => $milik->filter(
                    fn (TestResult $r) => $r->value === null && ($r->extra['alasan'] ?? null) === AlasanHasil::MENUNGGU_BERAT,
                )->count(),
            ];
        });

        return [
            'ringkasan' => $ringkasan,
            'bisaUbah' => $pengguna->can('create', [TestResult::class, $sesi]),
        ];
    }
}
