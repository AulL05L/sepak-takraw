<?php

namespace Tests\Unit\Support;

use App\Support\Biomotor\Sparkline;
use PHPUnit\Framework\TestCase;

class SparklineTest extends TestCase
{
    public function test_tinggi_baik_memetakan_nilai_terbesar_ke_puncak(): void
    {
        $this->assertSame(1.0, Sparkline::baik(70.0, 60.0, 70.0, true));
        $this->assertSame(0.0, Sparkline::baik(60.0, 60.0, 70.0, true));
        $this->assertSame(0.5, Sparkline::baik(65.0, 60.0, 70.0, true));
    }

    public function test_rendah_baik_membalik_pemetaan(): void
    {
        // Sprint 3,27 s lebih baik dari 3,30 s, jadi nilai terkecil ada di puncak.
        $this->assertSame(1.0, Sparkline::baik(3.27, 3.27, 3.30, false));
        $this->assertSame(0.0, Sparkline::baik(3.30, 3.27, 3.30, false));
    }

    public function test_rentang_nol_menjadi_garis_datar_di_tengah(): void
    {
        $this->assertSame(0.5, Sparkline::baik(5.0, 5.0, 5.0, true));
        $this->assertSame(0.5, Sparkline::baik(5.0, 5.0, 5.0, false));
    }
}
