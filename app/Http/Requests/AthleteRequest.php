<?php

namespace App\Http\Requests;

use App\Models\Athlete;
use App\Support\Cabor\Cabor;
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
            // Boleh tidak dikirim: atlet baru menjadi cabor bawaan, atlet lama tetap cabornya.
            'sport' => ['sometimes', 'required', Rule::in(array_keys(Cabor::daftar()))],
            // Posisi harus milik cabor atlet itu, bukan sembarang posisi cabor lain.
            'position' => ['nullable', Rule::in(Cabor::posisi($this->caborTujuan($athlete)))],
            'height_cm' => ['nullable', 'integer', 'min:100', 'max:250'],
        ];
    }

    /**
     * Pelatih hanya menambah dan mengubah atlet cabornya sendiri: isian cabor
     * dari formulir diganti cabor akunnya, jadi atlet tidak bisa dipindah ke
     * cabor lain dan atlet baru selalu masuk cabornya.
     */
    protected function prepareForValidation(): void
    {
        if (Cabor::terkunci()) {
            $this->merge(['sport' => Cabor::aktif()]);
        }
    }

    private function caborTujuan(?Athlete $athlete): string
    {
        $diminta = $this->input('sport');

        return match (true) {
            is_string($diminta) && Cabor::ada($diminta) => $diminta,
            $athlete !== null && Cabor::ada($athlete->sport) => $athlete->sport,
            default => Cabor::BAWAAN,
        };
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['sport' => 'cabor'];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'code.regex' => 'Kode atlet memakai format A01 sampai A999.',
            'position.in' => 'Posisi ini bukan posisi cabor yang dipilih.',
        ];
    }
}
