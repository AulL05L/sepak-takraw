<?php

namespace App\Http\Requests;

use App\Models\ReadinessQuestionnaire;
use Illuminate\Foundation\Http\FormRequest;

class ReadinessQuestionnaireRequest extends FormRequest
{
    /**
     * Otorisasi di sini, bukan hanya di controller, karena validasi berjalan
     * lebih dulu. Peran tak berhak harus menerima 403, bukan 422.
     */
    public function authorize(): bool
    {
        $questionnaire = $this->route('questionnaire');

        return $questionnaire instanceof ReadinessQuestionnaire
            ? ($this->user()?->can('update', $questionnaire) ?? false)
            : ($this->user()?->can('create', ReadinessQuestionnaire::class) ?? false);
    }

    /**
     * Form admin selalu mengirim beberapa baris kosong supaya pelatih bisa
     * menambah pertanyaan tanpa JavaScript. Baris tanpa teks dibuang di sini,
     * sebelum validasi, bukan diloloskan sebagai pertanyaan kosong.
     */
    protected function prepareForValidation(): void
    {
        $questions = $this->input('questions');

        if (! is_array($questions)) {
            return;
        }

        $this->merge([
            'questions' => array_values(array_filter(
                $questions,
                fn (mixed $question): bool => is_array($question) && filled($question['text'] ?? null),
            )),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'questions' => ['required', 'array', 'min:1', 'max:20'],
            'questions.*.text' => ['required', 'string', 'max:255'],
            'questions.*.scale_min' => ['required', 'integer', 'min:0', 'max:9'],
            'questions.*.scale_max' => ['required', 'integer', 'max:10', 'gt:questions.*.scale_min'],
            'questions.*.label_min' => ['nullable', 'string', 'max:60'],
            'questions.*.label_max' => ['nullable', 'string', 'max:60'],
            'questions.*.higher_is_better' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'questions.required' => 'Kuesioner harus punya minimal satu pertanyaan.',
            'questions.*.scale_max.gt' => 'Nilai tertinggi harus lebih besar dari nilai terendah.',
        ];
    }

    /**
     * @return list<array{text: string, scale_min: int, scale_max: int, label_min: ?string, label_max: ?string, higher_is_better: bool}>
     */
    public function questions(): array
    {
        /** @var list<array{text: string, scale_min: int, scale_max: int, label_min: ?string, label_max: ?string, higher_is_better: bool}> */
        return $this->validated('questions');
    }
}
