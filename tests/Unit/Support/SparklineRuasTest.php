<?php

namespace Tests\Unit\Support;

use App\Support\Biomotor\Sparkline;
use PHPUnit\Framework\TestCase;

/**
 * Pemutus garis grafik: nilai kosong adalah celah, garis tidak menyambung lewat nol.
 */
class SparklineRuasTest extends TestCase
{
    public function test_celah_memutus_garis_menjadi_ruas(): void
    {
        $titik = [
            ['x' => 8.0, 'y' => 10.0], ['x' => 24.0, 'y' => 20.0],
            ['x' => 40.0, 'y' => null],
            ['x' => 56.0, 'y' => 30.0], ['x' => 72.0, 'y' => 40.0], ['x' => 88.0, 'y' => 50.0],
        ];

        $this->assertSame(['8,10 24,20', '56,30 72,40 88,50'], Sparkline::ruas($titik));
    }

    public function test_titik_tunggal_tidak_membentuk_garis(): void
    {
        $this->assertSame([], Sparkline::ruas([['x' => 8.0, 'y' => 10.0], ['x' => 24.0, 'y' => null], ['x' => 40.0, 'y' => 20.0]]));
        $this->assertSame([], Sparkline::ruas([]));
    }
}
