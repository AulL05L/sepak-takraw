<?php

namespace Tests\Unit\Tests;

use App\Support\Tests\Bmi;
use PHPUnit\Framework\TestCase;

/**
 * Angka dan batas kategori berasal dari workbook Excel klien, bukan dari
 * standar WHO. Jangan "dibetulkan" ke nilai baku.
 */
class BmiTest extends TestCase
{
    public function test_bmi_cocok_dengan_excel(): void
    {
        // 67.8 / 1.70^2 = 23.4602... dibulatkan 2 desimal.
        $this->assertSame(23.46, Bmi::value(67.8, 170));
    }

    public function test_kategori_rendah(): void
    {
        $this->assertSame('RENDAH', Bmi::category(18.6));
    }

    public function test_kategori_normal_di_batas(): void
    {
        $this->assertSame('NORMAL', Bmi::category(18.7));
        $this->assertSame('NORMAL', Bmi::category(23.8));
    }

    public function test_kategori_tinggi(): void
    {
        $this->assertSame('TINGGI', Bmi::category(23.9));
    }

    public function test_nilai_di_antara_23_8_dan_23_9_masuk_normal(): void
    {
        // Batas atas NORMAL adalah "kurang dari 23.9", bukan "sampai 23.8":
        // tiga kategori bersambung tanpa celah untuk BMI dua desimal.
        $this->assertSame('NORMAL', Bmi::category(23.85));
        $this->assertSame('NORMAL', Bmi::category(23.89));
    }

    public function test_nilai_di_antara_18_6_dan_18_7_masuk_rendah(): void
    {
        $this->assertSame('RENDAH', Bmi::category(18.69));
    }
}
