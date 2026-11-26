<?php

namespace Database\Seeders;

use App\Models\Setting;
use Illuminate\Database\Seeder;

/**
 * Ambang dan parameter perhitungan readiness.
 *
 * PERINGATAN: angka z_yellow dan z_red di bawah adalah USULAN developer, belum
 * ada rujukan literatur dan belum dikonfirmasi klien (T-2 di
 * docs/desain-p4-readiness.md). Angka ini masuk ke naskah tesis, jadi harus
 * diganti dengan angka yang punya rujukan sebelum pengambilan data dimulai.
 */
class ReadinessSettingsSeeder extends Seeder
{
    /** @var array<string, int|float|bool> */
    private const DEFAULTS = [
        // Jendela baseline: [D-28, D-1], tidak termasuk hari ini (K-3).
        'readiness.baseline_window_days' => 28,

        // Di bawah ini tidak ada status warna, statusnya belum_ada_baseline.
        'readiness.baseline_min_entries' => 14,

        // Lantai simpangan baku, mencegah pembagian dengan nol saat atlet
        // menjawab sama persis berhari-hari (K-4).
        'readiness.sd_floor' => 0.1,

        // USULAN, belum ada rujukan. Lihat peringatan di atas.
        'readiness.z_yellow' => -1.0,
        'readiness.z_red' => -1.5,

        // Dinaikkan tiap kali aturan perhitungan berubah, supaya status lama
        // tetap bisa dijelaskan dengan aturan yang berlaku saat itu (K-1).
        'readiness.rule_version' => 1,

        // Selama false, layar readiness memberi tanda bahwa ambang warna masih
        // sementara (K-14). Ubah ke true hanya setelah ambang punya rujukan.
        'readiness.ambang_berujukan' => false,
    ];

    public function run(): void
    {
        foreach (self::DEFAULTS as $key => $value) {
            if (Setting::query()->where('key', $key)->doesntExist()) {
                Setting::put($key, $value);
            }
        }
    }
}
