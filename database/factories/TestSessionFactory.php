<?php

namespace Database\Factories;

use App\Models\TestSession;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Sesi tes tersamar untuk test.
 *
 * @extends Factory<TestSession>
 */
class TestSessionFactory extends Factory
{
    /**
     * Penghitung hari berurutan, seperti ReadinessEntryFactory. Tanggal sesi
     * tes tidak unik di database; penghitung ini hanya menjaga tiap sesi yang
     * dibuat tanpa override punya tanggal berbeda dan dapat dibedakan di daftar.
     */
    private static int $hariKe = 0;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $hari = self::$hariKe++;

        return [
            'test_date' => Carbon::parse('2026-01-01')->addDays($hari)->toDateString(),
            'label' => 'Tes '.($hari + 1),
            // Sesi selalu punya cabor (akses per cabor); bawaannya cabor data demo.
            'sport' => 'sepak_takraw',
        ];
    }
}
