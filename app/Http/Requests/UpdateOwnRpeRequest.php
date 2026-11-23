<?php

namespace App\Http\Requests;

use App\Models\SessionParticipation;
use App\Models\TrainingSession;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Atlet mengisi RPE barisnya sendiri. Hanya rpe yang divalidasi dan dibaca;
 * kehadiran tidak pernah lewat sini.
 */
class UpdateOwnRpeRequest extends FormRequest
{
    public function authorize(): bool
    {
        $baris = $this->route('partisipasi');

        return $baris instanceof SessionParticipation
            && ($this->user()?->can('updateRpe', [TrainingSession::class, $baris]) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'rpe' => ['required', 'integer', 'between:1,10'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'rpe.required' => 'RPE wajib diisi.',
            'rpe.integer' => 'RPE harus berupa bilangan bulat.',
            'rpe.between' => 'RPE harus antara 1 dan 10.',
        ];
    }
}
