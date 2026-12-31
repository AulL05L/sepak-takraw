<?php

namespace App\Support\Impor;

use App\Enums\CalcType;

/**
 * Item tes dan target tiap cabor, disalin dari berkas yang dikirim pelatihnya
 * (docs/data-pplm, tidak masuk repo). Cabor tanpa target di berkasnya memang
 * dibiarkan kosong: target tidak dikarang.
 *
 * Urutan isi: [biomotor, nama, satuan, tipe hitung, tinggi baik, target putra,
 * target putri, nomor/posisi?]. Tipe Bilateral berarti kanan dan kiri.
 *
 * Satu item memakai Single, bukan RAST atau bleep, bila berkasnya hanya memuat
 * hasil akhir tanpa waktu sprint atau level-nya.
 */
final class ItemCabor
{
    private const VO2 = 'ml/kg/menit';

    /** @return list<array<int, mixed>> */
    public static function daftar(string $cabor): array
    {
        [$satu, $dua, $bleep] = [CalcType::Single, CalcType::Bilateral, CalcType::Bleep];

        return match ($cabor) {
            'bulu_tangkis' => [
                ['Flexibility', 'Sit and reach', 'cm', $satu, true, 27, 38],
                ['Speed', 'Sprint 20 m', 'detik', $satu, false, 3, 3.2],
                ['Agility', 'Court agility', 'detik', $satu, false, 9.4, 10.8],
                ['Arm Endurance', 'Push up 1 menit', 'repetisi', $satu, true, 54, 48],
                ['Abdominal Endurance', 'Sit up 2 menit', 'repetisi', $satu, true, 98, 86],
                ['Leg Power', 'Standing broad jump', 'cm', $satu, true, 340, 230],
                ['Arm Power', 'Medicine ball throw', 'm', $satu, true, 7, 6],
                ['Anaerobic Endurance', 'RAST', 'watt', $satu, true, 3000, 2500],
                ['Aerobic Endurance', 'Multi-stage fitness test', self::VO2, $satu, true, 65, 51],
            ],
            'voli_pasir' => [
                ['Flexibility', 'Sit and reach', 'cm', $satu, true, 27, 30],
                ['Speed', 'Sprint 20 m', 'detik', $satu, false, 2.8, 3],
                ['Agility', 'Shuttle run 4 × 5 m', 'detik', $satu, false, 5, 6.3],
                ['Leg Power', 'Vertical jump', 'cm', $satu, true, 85, 60],
                ['Arm Power', 'Medicine ball throw', 'm', $satu, true, 6, 5],
                ['Muscle Endurance', 'Push up', 'repetisi', $satu, true, 60, 50],
                ['Muscle Endurance', 'Sit up', 'repetisi', $satu, true, 105, 105],
                ['Muscle Endurance', 'Squat', 'repetisi', $satu, true, 70, 60],
                ['Core Stability', 'Plank', 'detik', $satu, true, 360, 360],
                ['Anaerobic Endurance', 'RAST peak power', 'watt', $satu, true, 1024, 774],
                ['Aerobic Endurance', 'Bleep test', self::VO2, $bleep, true, 58, 53],
            ],
            'karate' => [
                ['Flexibility', 'V-sit and reach', 'cm', $satu, true, 28, 30],
                ['Speed', 'Sprint 30 m', 'detik', $satu, false, 4, 4.5],
                ['Agility', 'T Test', 'detik', $satu, false, 10, 11, 'kata'],
                ['Agility', 'Y-Shape Test', 'detik', $satu, false, 1.5, 2, 'kumite'],
                ['Balance', 'Standing stork blind', 'detik', $dua, true, 60, 60, 'kata'],
                ['Core Stability', 'Plank 8 level', 'level', $satu, true, 8, 8, 'kata'],
                ['Core Stability', 'Plank 6 menit', 'detik', $satu, true, 360, 360, 'kumite'],
                ['Muscle Endurance', 'Push up 1 menit', 'repetisi', $satu, true, 50, 45],
                ['Muscle Endurance', 'Sit up 2 menit', 'repetisi', $satu, true, 96, 86],
                ['Muscle Endurance', 'Single leg pistol squat 1 menit', 'repetisi', $dua, true, 54, 42],
                ['Leg Power', 'Vertical jump', 'cm', $satu, true, 70, 60, 'kata'],
                ['Leg Power', '3 hop jump', 'm', $dua, true, 7.5, 6.5, 'kumite'],
                ['Arm Power', 'Medicine ball throw', 'm', $satu, true, 7, 6],
                ['Anaerobic Endurance', 'RAST (kata)', 'watt', $satu, true, 500, 500, 'kata'],
                ['Anaerobic Endurance', 'RAST (kumite)', 'watt', $satu, true, 700, 500, 'kumite'],
                ['Aerobic Endurance', 'Bleep test', self::VO2, $bleep, true, 55, 49],
            ],
            'taekwondo' => [
                // Berkas menilai kecepatan 60 dibagi waktu terhadap 9 dan 7,5 m/detik; di sini waktunya.
                ['Speed', 'Sprint 60 m', 'detik', $satu, false, 6.67, 8],
                ['Leg Power', '3 hop kanan', 'm', $satu, true, 10.6, 8.3],
                ['Leg Power', '3 hop kiri', 'm', $satu, true, 10.2, 7.9],
                ['Aerobic Endurance', 'Maximal aerobic speed (MAS)', 'm/detik', $satu, true, 4.5, 3.8],
                ['Upper Muscle Endurance', 'Push up', 'repetisi', $satu, true, 60, 50],
                ['Abdominal Endurance', 'Sit up', 'repetisi', $satu, true, 100, 90],
                ['Lower Muscle Endurance', 'Single leg squat', 'repetisi', $dua, true, 42, 36],
            ],
            'panahan' => [
                ['Muscle Endurance', 'Sit up 2 menit', 'repetisi', $satu, true, 99, 89],
                ['Muscle Endurance', 'Push up 1 menit', 'repetisi', $satu, true, 50, 45],
                ['Muscle Endurance', 'Wall squat', 'detik', $satu, true, 102, 102],
                ['Stability', '8 stages plank', 'poin', $satu, true, 8, 8],
                ['Pull Strength', 'Pull dynamometer', 'kg', $dua, true, 55, 40],
                ['Flexibility', 'Sit and reach', 'cm', $satu, true, 28, 30],
                ['Aerobic Endurance', 'Balke test', self::VO2, $satu, true, 46, 50],
            ],
            'gulat' => [
                ['Flexibility', 'Sit and reach', 'cm', $satu, true, 28, 30],
                ['Speed', 'Sprint 20 m', 'detik', $satu, false, 2.8, 3],
                ['Agility', 'Shuttle run', 'detik', $satu, false, 10.6, 12],
                ['Arm Power', 'Shocken (lempar bola medis)', 'm', $satu, true, 8, 6],
                ['Leg Power', '3 hop', 'm', $dua, true, 9, 8],
                ['Muscle Endurance', 'Push up', 'repetisi', $satu, true, 75, 60],
                ['Muscle Endurance', 'Sit up', 'repetisi', $satu, true, 99, 79],
                ['Muscle Endurance', 'Pull up', 'repetisi', $satu, true, 31, 25],
                ['Core Stability', 'Core stability 12 level', 'level', $satu, true, 12, 12],
                ['Aerobic Endurance', 'Bleep test', self::VO2, $bleep, true, 55, 50],
            ],
            // Berkas wushu hanya menyebut komponennya, bukan nama tesnya; targetnya satu untuk semua atlet.
            'wushu' => [
                ['Aerobic Endurance', 'Aerobic', self::VO2, $satu, true, 60, 60],
                ['Speed', 'Speed', 'detik', $satu, false, 2.7, 2.7],
                ['Agility', 'Agility', 'detik', $satu, false, 10.6, 10.6],
                ['Core Stability', 'Core stability', 'level', $satu, true, 12, 12],
                ['Arm Power', 'Power lengan', 'm', $satu, true, 6, 6],
                ['Leg Power', 'Power tungkai', 'm', $satu, true, 9, 9],
                ['Muscle Endurance', 'Daya tahan otot lengan', 'repetisi', $satu, true, 75, 75],
                ['Muscle Endurance', 'Daya tahan otot perut', 'repetisi', $satu, true, 85, 85],
                ['Muscle Endurance', 'Daya tahan otot tungkai', 'repetisi', $satu, true, 80, 80],
                ['Flexibility', 'Flexibility', 'cm', $satu, true, 30, 30],
                ['Power Endurance', 'Power endurance lengan', 'repetisi', $satu, true, null, null],
                ['Power Endurance', 'Power endurance tungkai', 'repetisi', $satu, true, null, null],
            ],
            'tarung_derajat' => [
                ['Flexibility', 'Sit and reach', 'cm', $satu, true, null, null],
                ['Speed', 'Sprint 20 m', 'detik', $satu, false, null, null],
                ['Agility', 'Shuttle run', 'detik', $satu, false, null, null],
                ['Core Stability', 'Core stability 12 level', 'level', $satu, true, null, null],
                ['Muscle Endurance', 'Push up', 'repetisi', $satu, true, null, null],
                ['Muscle Endurance', 'Sit up', 'repetisi', $satu, true, null, null],
                ['Muscle Endurance', 'One leg squat', 'repetisi', $dua, true, null, null],
                ['Leg Power', 'Single leg triple hop', 'm', $dua, true, null, null],
                ['Arm Power', 'Medicine ball chest throw', 'm', $satu, true, null, null],
                ['Aerobic Endurance', 'Multi-stage fitness test', self::VO2, $bleep, true, null, null],
            ],
            'pencak_silat' => [
                ['Flexibility', 'Sit and reach', 'cm', $satu, true, null, null],
                ['Speed', 'Sprint 20 m', 'detik', $satu, false, null, null],
                ['Agility', 'T Test', 'detik', $satu, false, null, null],
                ['Core Stability', 'Core stability 12 level', 'level', $satu, true, null, null],
                ['Muscle Endurance', 'Push up 1 menit', 'repetisi', $satu, true, null, null],
                ['Muscle Endurance', 'Sit up 1 menit', 'repetisi', $satu, true, null, null],
                ['Muscle Endurance', 'Pull up 1 menit', 'repetisi', $satu, true, null, null],
                ['Leg Power', '3 hop jump', 'm', $dua, true, null, null],
                ['Arm Power', 'Medicine ball throw', 'm', $satu, true, null, null],
                ['Anaerobic Endurance', 'RAST 6 × 35 m', 'watt', CalcType::Rast, true, null, null],
                ['Aerobic Endurance', 'Bleep test', self::VO2, $bleep, true, null, null],
            ],
            default => [],
        };
    }
}
