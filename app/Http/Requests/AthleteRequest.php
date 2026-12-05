<?php

namespace App\Http\Requests;

use App\Models\Athlete;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Dipakai untuk tambah dan ubah atlet. Hak akses tetap diputuskan AthletePolicy.
 */
class AthleteRequest extends FormRequest
{
    /**
     * Otorisasi dijalankan di sini, bukan hanya di controller, karena validasi
     * FormRequest berjalan LEBIH DULU daripada badan controller. Tanpa ini,
     * peran yang tidak berhak mengirim data tidak valid akan menerima 422 dan
     * ikut membaca pesan validasi, padahal seharusnya 403 tanpa informasi apa pun.
     */
    public function authorize(): bool
    {
        $athlete = $this->route('athlete');

        return $athlete instanceof Athlete
            ? ($this->user()?->can('update', $athlete) ?? false)
            : ($this->user()?->can('create', Athlete::class) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $athlete = $this->route('athlete');

        return [
            'code' => [
                'required', 'string', 'max:10', 'regex:/^A\d{2,3}$/',
                Rule::unique('athletes', 'code')->ignore($athlete?->id),
            ],
            'name' => ['nullable', 'string', 'max:100'],
            'gender' => ['nullable', Rule::in(Athlete::GENDERS)],
            'birth_date' => ['nullable', 'date', 'before:today'],
            'position' => ['nullable', Rule::in(Athlete::POSITIONS)],
            'height_cm' => ['nullable', 'integer', 'min:100', 'max:250'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'code.regex' => 'Kode atlet memakai format A01 sampai A999.',
        ];
    }
}
