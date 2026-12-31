<?php

namespace Tests\Unit\Support\Benchmark;

use App\Support\Benchmark\Perubahan;
use Tests\TestCase;

/**
 * Perubahan satu item antara dua sesi (spesifikasi 9.9). Tidak pernah
 * membandingkan antar item.
 */
class PerubahanTest extends TestCase
{
    public function test_persen_memakai_nilai_lama_sebagai_pembagi(): void
    {
        $this->assertEqualsWithDelta(-12.0, Perubahan::persen(50.0, 44.0), 0.0001);
        $this->assertEqualsWithDelta(10.0, Perubahan::persen(50.0, 55.0), 0.0001);
    }

    public function test_nilai_lama_nol_tidak_menghasilkan_catatan(): void
    {
        $this->assertNull(Perubahan::persen(0.0, 50.0));
    }

    public function test_nilai_yang_hilang_tidak_menghasilkan_catatan(): void
    {
        $this->assertNull(Perubahan::persen(null, 50.0));
        $this->assertNull(Perubahan::persen(50.0, null));
    }

    public function test_arah_ikut_item_bukan_tanda_angka(): void
    {
        // Sprint: waktu MENGECIL berarti MEMBAIK.
        $this->assertSame('membaik', Perubahan::arah(-8.0, false));
        $this->assertSame('memburuk', Perubahan::arah(-8.0, true));
        $this->assertSame('memburuk', Perubahan::arah(8.0, false));
        $this->assertSame('membaik', Perubahan::arah(8.0, true));
    }

    public function test_teks_item_tinggi_baik_memakai_gerak_angkanya(): void
    {
        $this->assertSame('Vertical jump turun 12,0% dari Tes 2', Perubahan::teks('Vertical jump', -12.0, true, 'Tes 2'));
        $this->assertSame('Vertical jump naik 9,0% dari Tes 2', Perubahan::teks('Vertical jump', 9.0, true, 'Tes 2'));
    }

    public function test_teks_item_rendah_baik_memakai_mutunya_bukan_gerak_angkanya(): void
    {
        // Waktu mengecil berarti lebih cepat. "naik" akan terbaca sebagai kabar baik.
        $this->assertSame('Sprint 20 m membaik 6,0% dari Tes 3', Perubahan::teks('Sprint 20 m', -6.0, false, 'Tes 3'));
        $this->assertSame('Sprint 20 m memburuk 6,0% dari Tes 3', Perubahan::teks('Sprint 20 m', 6.0, false, 'Tes 3'));
    }

    public function test_persen_di_teks_selalu_nilai_mutlak_dengan_satu_desimal(): void
    {
        $this->assertSame('Lompat turun 12,6% dari Tes 1', Perubahan::teks('Lompat', -12.6, true, 'Tes 1'));
        $this->assertStringNotContainsString('-', Perubahan::teks('Lompat', -12.6, true, 'Tes 1'));
    }

    public function test_persen_di_kalimat_cocok_dengan_hitungan_dari_dua_nilai_di_baris_yang_sama(): void
    {
        // 36,0 menjadi 34,0 adalah -5,555...%. Dibulatkan ke bilangan bulat ia tercetak "6%",
        // dan pembaca yang menghitung ulang dari dua nilai itu mendapat 5,6.
        $persen = (34.0 - 36.0) / 36.0 * 100.0;
        $this->assertSame('Lompat turun 5,6% dari Tes 1', Perubahan::teks('Lompat', $persen, true, 'Tes 1'));
        // Perubahan 5,4% harus terbaca sebagai 5,4, di atas ambang "5% atau lebih".
        $this->assertSame('Lompat naik 5,4% dari Tes 1', Perubahan::teks('Lompat', 5.4, true, 'Tes 1'));
    }

    public function test_dari_nilai_negatif_ke_positif_adalah_membaik(): void
    {
        $persen = Perubahan::persen(-5.0, 2.0);

        $this->assertSame(140.0, $persen);
        $this->assertSame('membaik', Perubahan::arah($persen, true));
    }
}
