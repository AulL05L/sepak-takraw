<?php

namespace Tests\Unit\Tests;

use App\Support\Tests\PresisiNilai;
use PHPUnit\Framework\TestCase;

/**
 * Satu-satunya tempat yang memutuskan desimal nilai tes tersimpan. Dulu layar
 * pengisian memakai dua desimal dan dasbor memakai aturan per satuan, sehingga
 * satu hasil RAST terbaca 622,45 W di satu layar dan 622,4 W di layar lain.
 */
class PresisiNilaiTest extends TestCase
{
    public function test_detik_dua_desimal_satuan_lain_satu(): void
    {
        $this->assertSame(2, PresisiNilai::desimal('detik'));
        $this->assertSame(1, PresisiNilai::desimal('watt'));
        $this->assertSame(1, PresisiNilai::desimal('cm'));
        $this->assertSame(1, PresisiNilai::desimal('kg'));
        $this->assertSame(1, PresisiNilai::desimal('kali'));
        $this->assertSame(1, PresisiNilai::desimal(''));
        $this->assertSame(1, PresisiNilai::desimal(null));
    }

    public function test_teks_memakai_koma_desimal_dan_titik_ribuan(): void
    {
        $this->assertSame('622,4', PresisiNilai::teks(622.448, 'watt'));
        $this->assertSame('3,25', PresisiNilai::teks(3.2456, 'detik'));
        $this->assertSame('1.234,5', PresisiNilai::teks(1234.45, 'watt'));
    }
}
