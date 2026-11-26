<?php

namespace App\Support\Tests;

use App\Enums\CalcType;
use App\Support\Tests\Calculators\BilateralCalculator;
use App\Support\Tests\Calculators\BleepCalculator;
use App\Support\Tests\Calculators\Calculator;
use App\Support\Tests\Calculators\EpleyCalculator;
use App\Support\Tests\Calculators\RastCalculator;
use App\Support\Tests\Calculators\SingleCalculator;

/**
 * Memilih kalkulator untuk satu tipe hitung. Match tanpa default, sehingga
 * menambah kasus pada CalcType tanpa kalkulatornya gagal keras saat dipanggil.
 */
class CalculatorFactory
{
    public static function for(CalcType $type): Calculator
    {
        return match ($type) {
            CalcType::Single => new SingleCalculator,
            CalcType::Bilateral => new BilateralCalculator,
            CalcType::Rast => new RastCalculator,
            CalcType::Bleep => new BleepCalculator,
            CalcType::Epley => new EpleyCalculator,
        };
    }
}
