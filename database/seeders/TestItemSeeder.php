<?php

namespace Database\Seeders;

use App\Enums\CalcType;
use App\Models\TestItem;
use Illuminate\Database\Seeder;

/**
 * Daftar item tes fisik klien: 17 aktif dan Y-Shaped Test yang dinonaktifkan.
 *
 * Sumber: docs/desain-rilis-sempro.md bagian 8.1, dari Excel klien. Nama dan
 * satuan dipakai apa adanya.
 *
 * 1 Leg Balance disimpan dalam DETIK (target 60 detik). Excel klien
 * menyimpannya dalam MENIT (0,02 sampai 1,00), jadi impor data historis wajib
 * mengalikan 60; tanpa itu 0,02 masuk sebagai 0,02 detik dan merusak seri balance.
 *
 * Data acuan, bukan data contoh: seeder ini sengaja tanpa penjagaan produksi
 * supaya deploy baru tidak punya master item kosong.
 *
 * Idempoten: baris dicari berdasarkan nama dan hanya dibuat bila belum ada.
 * Baris yang sudah ada tidak disentuh, jadi perubahan operator (misalnya
 * mengaktifkan lagi Y-Shaped atau mengisi target) tidak tertimpa.
 */
class TestItemSeeder extends Seeder
{
    /**
     * [biomotor, nama, satuan, tipe hitung, bilateral, tinggi baik, target L, target P, aktif]
     *
     * @return list<array{string, string, string, CalcType, bool, bool, float|null, float|null, bool}>
     */
    private function items(): array
    {
        return [
            ['Flexibility', 'Sit and reach', 'cm', CalcType::Single, false, true, null, null, true],
            ['Balance', '1 Leg Balance', 'detik', CalcType::Bilateral, true, true, null, null, true],
            ['Leg Power', 'Vertical jump', 'cm', CalcType::Single, false, true, null, null, true],
            ['Speed', 'Sprint 20 m', 'detik', CalcType::Single, false, false, null, null, true],
            // K-3: target 10 detik putra, 11 detik putri.
            ['Agility', 'T Test', 'detik', CalcType::Single, false, false, 10, 11, true],
            ['Muscle Endurance', 'Push up 1 menit', 'repetisi', CalcType::Single, false, true, null, null, true],
            ['Muscle Endurance', 'Sit up 2 menit', 'repetisi', CalcType::Single, false, true, null, null, true],
            ['Muscle Endurance', '1 Leg Squat 1 menit', 'repetisi', CalcType::Bilateral, true, true, null, null, true],
            ['Anaerobic Endurance', 'RAST 6 × 35 m', 'watt', CalcType::Rast, false, true, null, null, true],
            ['Aerobic Endurance', 'Bleep test', 'ml/kg/menit', CalcType::Bleep, false, true, null, null, true],
            ['Strength', '1RM Squat', 'kg', CalcType::Epley, false, true, null, null, true],
            ['Strength', '1RM Deadlift', 'kg', CalcType::Epley, false, true, null, null, true],
            ['Strength', '1RM Hip Thrust', 'kg', CalcType::Epley, false, true, null, null, true],
            ['Strength', '1RM Leg Extension', 'kg', CalcType::Epley, true, true, null, null, true],
            ['Strength', '1RM Leg Curl', 'kg', CalcType::Epley, false, true, null, null, true],
            ['Strength', '1RM Bench Press', 'kg', CalcType::Epley, false, true, null, null, true],
            ['Strength', '1RM Lat Pull Down', 'kg', CalcType::Epley, false, true, null, null, true],
            // K-6: item lama, dipisah dari T Test dan dinonaktifkan.
            ['Agility', 'Y-Shaped Test', 'detik', CalcType::Single, false, false, null, null, false],
        ];
    }

    public function run(): void
    {
        foreach ($this->items() as $urutan => [$biomotor, $nama, $satuan, $tipe, $bilateral, $tinggiBaik, $targetL, $targetP, $aktif]) {
            if (TestItem::query()->where('name', $nama)->exists()) {
                continue;
            }

            TestItem::create([
                'biomotor' => $biomotor,
                'name' => $nama,
                'unit' => $satuan,
                'calc_type' => $tipe,
                'is_bilateral' => $bilateral,
                'higher_is_better' => $tinggiBaik,
                'target_l' => $targetL,
                'target_p' => $targetP,
                'is_active' => $aktif,
                'order' => $urutan + 1,
            ]);
        }
    }
}
