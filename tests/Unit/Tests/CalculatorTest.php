<?php

namespace Tests\Unit\Tests;

use App\Enums\CalcType;
use App\Support\Tests\CalculatorFactory;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Semua angka harapan dihitung tangan di komentar tiap test, tidak diambil dari
 * keluaran kode. Kalkulator tidak membulatkan, jadi nilai penuh dibandingkan
 * pada galat 1e-6 atau 1e-9 dan nilai dua desimal dari Excel pada galat 0.005.
 */
class CalculatorTest extends TestCase
{
    private const WAKTU_RAST = [5.11, 5.94, 5.38, 6.01, 6.02, 5.87];

    private function hitung(CalcType $tipe, array $masukan, ?float $berat = null): array
    {
        return CalculatorFactory::for($tipe)->compute($masukan, $berat);
    }

    public function test_single_meneruskan_angkanya(): void
    {
        $hasil = $this->hitung(CalcType::Single, ['value' => 29]);

        $this->assertSame(29.0, $hasil['value']);
        $this->assertSame([], $hasil['extra']);
    }

    public function test_single_tanpa_angka_atau_bukan_angka_mengembalikan_null(): void
    {
        foreach ([[], ['value' => null], ['value' => ''], ['value' => 'abc'], ['value' => [1]]] as $masukan) {
            $hasil = $this->hitung(CalcType::Single, $masukan);

            $this->assertNull($hasil['value']);
            $this->assertSame('masukan_tidak_lengkap', $hasil['extra']['alasan']);
        }
    }

    public function test_bilateral_meneruskan_per_sisi(): void
    {
        $kanan = $this->hitung(CalcType::Bilateral, ['value' => 31.5]);
        $kiri = $this->hitung(CalcType::Bilateral, ['value' => '28.25']);

        // Tidak dirata-rata: selisih kanan-kiri sering justru temuannya.
        $this->assertSame(31.5, $kanan['value']);
        $this->assertSame(28.25, $kiri['value']);
    }

    public function test_bilateral_tanpa_angka_mengembalikan_null(): void
    {
        $hasil = $this->hitung(CalcType::Bilateral, []);

        $this->assertNull($hasil['value']);
        $this->assertSame('masukan_tidak_lengkap', $hasil['extra']['alasan']);
    }

    public function test_rast_cocok_dengan_excel(): void
    {
        // 67.8 x 35^2 = 67.8 x 1225 = 83055.
        // P_i = 83055 / t_i^3:
        //   5.11^3 = 133.432831  -> 622.44800906...
        //   5.94^3 = 209.585784  -> 396.28391752...
        //   5.38^3 = 155.720872  -> 533.35817436...
        //   6.01^3 = 217.081801  -> 382.59771025...
        //   6.02^3 = 218.167208  -> 380.69424255...
        //   5.87^3 = 202.262003  -> 410.63075994...
        // Jumlah daya = 2726.0128 / 6 = 454.33546895 (rerata).
        // FI = (622.448009 - 380.694243) / (5.11+5.94+5.38+6.01+6.02+5.87 = 34.33)
        //    = 241.753766 / 34.33 = 7.04205553.
        $hasil = $this->hitung(CalcType::Rast, ['times' => self::WAKTU_RAST], 67.8);
        $extra = $hasil['extra'];

        $this->assertEqualsWithDelta(454.33546895, $hasil['value'], 1e-6);
        $this->assertEqualsWithDelta(622.44800907, $extra['max'], 1e-6);
        $this->assertEqualsWithDelta(380.69424255, $extra['min'], 1e-6);
        $this->assertEqualsWithDelta(7.04205553, $extra['fatigue_index'], 1e-6);

        $harapan = [622.44800907, 396.28391752, 533.35817436, 382.59771025, 380.69424255, 410.63075995];
        $this->assertCount(6, $extra['powers']);
        foreach ($harapan as $i => $daya) {
            $this->assertEqualsWithDelta($daya, $extra['powers'][$i], 1e-6);
        }
    }

    public function test_rast_tanpa_berat_mengembalikan_null(): void
    {
        $hasil = $this->hitung(CalcType::Rast, ['times' => self::WAKTU_RAST], null);

        $this->assertNull($hasil['value']);
        $this->assertSame('berat_belum_diisi', $hasil['extra']['alasan']);
    }

    public function test_rast_berat_nol_atau_negatif_mengembalikan_null(): void
    {
        foreach ([0.0, -67.8] as $berat) {
            $hasil = $this->hitung(CalcType::Rast, ['times' => self::WAKTU_RAST], $berat);

            $this->assertNull($hasil['value']);
            $this->assertSame('berat_tidak_sah', $hasil['extra']['alasan']);
        }
    }

    public function test_rast_menolak_waktu_nol_atau_negatif(): void
    {
        foreach ([0, 0.0, -5.0, -0.01] as $buruk) {
            foreach ([0, 3, 5] as $posisi) {
                $waktu = self::WAKTU_RAST;
                $waktu[$posisi] = $buruk;

                $hasil = $this->hitung(CalcType::Rast, ['times' => $waktu], 67.8);

                $this->assertNull($hasil['value']);
                $this->assertSame(['alasan' => 'waktu_tidak_sah'], $hasil['extra']);
            }
        }
    }

    public function test_rast_berat_nan_atau_tak_berhingga_mengembalikan_null(): void
    {
        foreach ([NAN, INF, -INF] as $berat) {
            $hasil = $this->hitung(CalcType::Rast, ['times' => self::WAKTU_RAST], $berat);

            $this->assertNull($hasil['value']);
            $this->assertSame('berat_tidak_sah', $hasil['extra']['alasan']);
        }
    }

    public function test_rast_daya_meluap_mengembalikan_null_bukan_inf(): void
    {
        // 1e308 x 1225 meluap menjadi INF.
        $hasil = $this->hitung(CalcType::Rast, ['times' => self::WAKTU_RAST], 1e308);

        $this->assertNull($hasil['value']);
        $this->assertSame('berat_tidak_sah', $hasil['extra']['alasan']);
    }

    public function test_rast_waktu_terlalu_kecil_tidak_melempar_dan_mengembalikan_null(): void
    {
        // 1e-200 pangkat tiga underflow ke 0.0; PHP 8 melempar DivisionByZeroError
        // pada pembagian itu. 0.5 detik untuk 35 m mustahil secara fisik.
        foreach ([1e-200, 1e-110, 0.001, 0.5] as $kecil) {
            $waktu = self::WAKTU_RAST;
            $waktu[2] = $kecil;

            $hasil = $this->hitung(CalcType::Rast, ['times' => $waktu], 67.8);

            $this->assertNull($hasil['value']);
            $this->assertSame(['alasan' => 'waktu_tidak_sah'], $hasil['extra']);
        }
    }

    public function test_rast_waktu_tepat_batas_minimum_masih_dihitung(): void
    {
        // 1.0 detik: 67.8 x 1225 / 1 = 83055 W pada keenam sprint, FI = 0.
        $hasil = $this->hitung(CalcType::Rast, ['times' => [1, 1, 1, 1, 1, 1]], 67.8);

        $this->assertEqualsWithDelta(83055.0, $hasil['value'], 1e-9);
        $this->assertEqualsWithDelta(0.0, $hasil['extra']['fatigue_index'], 1e-9);
    }

    public function test_rast_waktu_tidak_lengkap_mengembalikan_null(): void
    {
        $kasus = [
            'tanpa kunci' => [],
            'kosong' => ['times' => []],
            'bukan array' => ['times' => '5.11'],
            'lima waktu' => ['times' => array_slice(self::WAKTU_RAST, 0, 5)],
            'tujuh waktu' => ['times' => [...self::WAKTU_RAST, 6.0]],
            'ada null' => ['times' => [5.11, null, 5.38, 6.01, 6.02, 5.87]],
            'ada kosong' => ['times' => [5.11, '', 5.38, 6.01, 6.02, 5.87]],
            'ada teks' => ['times' => [5.11, 'abc', 5.38, 6.01, 6.02, 5.87]],
        ];

        foreach ($kasus as $nama => $masukan) {
            $hasil = $this->hitung(CalcType::Rast, $masukan, 67.8);

            $this->assertNull($hasil['value'], $nama);
            $this->assertSame('waktu_tidak_lengkap', $hasil['extra']['alasan'], $nama);
        }
    }

    public function test_rast_menerima_waktu_berupa_teks_angka(): void
    {
        $hasil = $this->hitung(CalcType::Rast, ['times' => ['5.11', '5.94', '5.38', '6.01', '6.02', '5.87']], 67.8);

        $this->assertEqualsWithDelta(454.33546895, $hasil['value'], 1e-6);
    }

    public function test_bleep_cocok_dengan_excel(): void
    {
        // 8 x 0.4325 + 7.0048 = 10.4648; 6 / 10.4648 = 0.573352...
        // 3.46 x (8 + 0.573352) + 12.2 = 3.46 x 8.573352 + 12.2 = 41.8637933
        $hasil = $this->hitung(CalcType::Bleep, ['level' => 8, 'shuttle' => 6]);

        $this->assertEqualsWithDelta(41.8637933, $hasil['value'], 1e-6);
        $this->assertEqualsWithDelta(41.86, $hasil['value'], 0.005);
        $this->assertSame([], $hasil['extra']);
    }

    public function test_bleep_menolak_level_nol(): void
    {
        $hasil = $this->hitung(CalcType::Bleep, ['level' => 0, 'shuttle' => 6]);

        $this->assertNull($hasil['value']);
        $this->assertSame('level_tidak_sah', $hasil['extra']['alasan']);
    }

    public function test_bleep_menolak_level_atau_shuttle_negatif(): void
    {
        foreach ([['level' => -1, 'shuttle' => 6], ['level' => 8, 'shuttle' => -1]] as $masukan) {
            $hasil = $this->hitung(CalcType::Bleep, $masukan);

            $this->assertNull($hasil['value']);
            $this->assertSame('level_tidak_sah', $hasil['extra']['alasan']);
        }
    }

    public function test_bleep_shuttle_nol_sah(): void
    {
        // 3.46 x (8 + 0) + 12.2 = 39.88
        $hasil = $this->hitung(CalcType::Bleep, ['level' => 8, 'shuttle' => 0]);

        $this->assertEqualsWithDelta(39.88, $hasil['value'], 1e-9);
    }

    public function test_bleep_nilai_ekstrem_mengembalikan_null_bukan_inf(): void
    {
        $hasil = $this->hitung(CalcType::Bleep, ['level' => 1e308, 'shuttle' => 6]);

        $this->assertNull($hasil['value']);
        $this->assertSame('level_tidak_sah', $hasil['extra']['alasan']);
    }

    public function test_bleep_masukan_kurang_atau_bukan_angka_mengembalikan_null(): void
    {
        foreach ([[], ['level' => 8], ['shuttle' => 6], ['level' => 'x', 'shuttle' => 6], ['level' => 8, 'shuttle' => null]] as $masukan) {
            $hasil = $this->hitung(CalcType::Bleep, $masukan);

            $this->assertNull($hasil['value']);
            $this->assertSame('masukan_tidak_lengkap', $hasil['extra']['alasan']);
        }
    }

    public function test_epley_cocok_dengan_excel(): void
    {
        // Spec bagian 9: 1RM = beban x (1 + 0.0333 x repetisi).
        // 80 x (1 + 0.0333 x 2) = 80 x 1.0666 = 85.328
        $hasil = $this->hitung(CalcType::Epley, ['load' => 80, 'reps' => 2]);

        $this->assertEqualsWithDelta(85.328, $hasil['value'], 1e-9);
        $this->assertEqualsWithDelta(85.33, $hasil['value'], 0.005);
        $this->assertSame([], $hasil['extra']);
    }

    public function test_epley_satu_repetisi_tetap_sedikit_di_atas_bebannya(): void
    {
        // 80 x (1 + 0.0333 x 1) = 80 x 1.0333 = 82.664. Tanpa kasus khusus r = 1.
        $hasil = $this->hitung(CalcType::Epley, ['load' => 80, 'reps' => 1]);

        $this->assertEqualsWithDelta(82.664, $hasil['value'], 1e-9);
        $this->assertEqualsWithDelta(82.66, $hasil['value'], 0.005);
        $this->assertGreaterThan(80.0, $hasil['value']);
    }

    public function test_epley_repetisi_nol_sah_dan_hasilnya_bebannya(): void
    {
        $hasil = $this->hitung(CalcType::Epley, ['load' => 80, 'reps' => 0]);

        $this->assertSame(80.0, $hasil['value']);
    }

    public function test_epley_nilai_ekstrem_mengembalikan_null_bukan_inf(): void
    {
        $hasil = $this->hitung(CalcType::Epley, ['load' => 1.7e308, 'reps' => 2]);

        $this->assertNull($hasil['value']);
        $this->assertSame('masukan_tidak_sah', $hasil['extra']['alasan']);
    }

    public function test_epley_menolak_beban_nol_negatif_dan_repetisi_negatif(): void
    {
        foreach ([['load' => 0, 'reps' => 2], ['load' => -80, 'reps' => 2], ['load' => 80, 'reps' => -1]] as $masukan) {
            $hasil = $this->hitung(CalcType::Epley, $masukan);

            $this->assertNull($hasil['value']);
            $this->assertSame('masukan_tidak_sah', $hasil['extra']['alasan']);
        }
    }

    public function test_epley_masukan_kurang_atau_bukan_angka_mengembalikan_null(): void
    {
        foreach ([[], ['load' => 80], ['reps' => 2], ['load' => 'x', 'reps' => 2], ['load' => 80, 'reps' => null]] as $masukan) {
            $hasil = $this->hitung(CalcType::Epley, $masukan);

            $this->assertNull($hasil['value']);
            $this->assertSame('masukan_tidak_lengkap', $hasil['extra']['alasan']);
        }
    }

    public function test_factory_memetakan_tiap_tipe_ke_kalkulatornya(): void
    {
        foreach (CalcType::cases() as $tipe) {
            $kelas = (new ReflectionClass(CalculatorFactory::for($tipe)))->getShortName();

            $this->assertSame($tipe->name.'Calculator', $kelas);
        }
    }
}
