<?php

namespace App\Http\Requests;

use App\Models\Anthropometric;
use App\Models\Athlete;
use App\Models\TestSession;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Dipakai untuk mengisi dan mengubah tinggi dan berat satu atlet pada satu
 * sesi tes. Atlet hanya dipilih saat mengisi; saat mengubah, barisnya sudah
 * menentukan atletnya. bmi tidak pernah datang dari request.
 *
 * Aturan atlet nonaktif (berlaku untuk setiap butir tes): MEMBUAT baris baru
 * untuk atlet nonaktif ditolak, sebab hampir pasti salah pilih. MENYUNTING baris
 * yang sudah ada tetap boleh bila atletnya belakangan dinonaktifkan, karena
 * keluar skuad tidak membatalkan pengukuran yang sudah sah.
 */
class StoreAnthropometricRequest extends FormRequest
{
    /** Galat antropometri hanya tampil di bagian antropometri (lihat ItemButirTes). */
    protected $errorBag = 'antropometri';

    /**
     * Otorisasi di sini supaya peran yang tidak berhak mendapat 403 sebelum
     * validasi berjalan; tanpa ini mereka menerima 422 dan membaca aturannya.
     */
    public function authorize(): bool
    {
        $baris = $this->route('antropometri');
        $sesi = $this->route('tes');

        if ($baris instanceof Anthropometric) {
            return $this->user()?->can('update', $baris) ?? false;
        }

        return $sesi instanceof TestSession
            && ($this->user()?->can('create', [Anthropometric::class, $sesi]) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $edit = $this->route('antropometri') instanceof Anthropometric;

        return [
            'athlete_id' => $edit ? ['prohibited'] : [
                'bail', 'required', 'integer', 'exists:athletes,id',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (Athlete::query()->whereKey($value)->where('is_active', false)->exists()) {
                        $fail('Atlet ini nonaktif, jadi tidak bisa diukur pada sesi tes baru.');
                    }
                    // Sesi tes milik satu cabor: hanya atlet cabor itu yang diukur.
                    $sesi = $this->route('tes');
                    if ($sesi !== null && Athlete::query()->whereKey($value)->where('sport', '!=', $sesi->sport)->exists()) {
                        $fail('Atlet ini bukan atlet cabor sesi tes ini.');
                    }
                },
            ],
            'height_cm' => ['required', 'integer', 'between:'.implode(',', Anthropometric::BATAS_TINGGI)],
            'weight_kg' => ['required', 'numeric', 'between:'.implode(',', Anthropometric::BATAS_BERAT), 'decimal:0,1'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'athlete_id.required' => 'Atlet wajib dipilih.',
            'athlete_id.exists' => 'Atlet tidak ditemukan.',
            'athlete_id.prohibited' => 'Atlet pada baris yang sudah ada tidak bisa diganti.',
            'height_cm.required' => 'Tinggi badan wajib diisi.',
            'height_cm.integer' => 'Tinggi badan harus berupa bilangan bulat dalam cm.',
            'height_cm.between' => 'Tinggi badan harus antara 120 dan 230 cm.',
            'weight_kg.required' => 'Berat badan wajib diisi.',
            'weight_kg.numeric' => 'Berat badan harus berupa angka dalam kg.',
            'weight_kg.between' => 'Berat badan harus antara 30 dan 200 kg.',
            'weight_kg.decimal' => 'Berat badan paling banyak satu angka desimal, misalnya 67,8.',
        ];
    }
}
