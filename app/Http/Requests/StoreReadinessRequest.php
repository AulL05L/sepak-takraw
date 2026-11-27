<?php

namespace App\Http\Requests;

use App\Models\ReadinessEntry;
use App\Models\ReadinessQuestionnaire;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validasi pengisian readiness harian oleh atlet.
 */
class StoreReadinessRequest extends FormRequest
{
    private ?ReadinessQuestionnaire $kuesioner = null;

    private bool $kuesionerDimuat = false;

    /**
     * Otorisasi di sini supaya peran lain mendapat 403 sebelum validasi
     * berjalan, bukan 422 yang membocorkan bentuk form.
     */
    public function authorize(): bool
    {
        return $this->user()?->can('create', ReadinessEntry::class) ?? false;
    }

    /**
     * Kuesioner aktif, dimuat sekali per permintaan. Kuesioner terkunci tetap
     * aktif: terkunci berarti beku, bukan mati.
     */
    public function questionnaire(): ?ReadinessQuestionnaire
    {
        if (! $this->kuesionerDimuat) {
            $this->kuesioner = ReadinessQuestionnaire::active()?->load('questions');
            $this->kuesionerDimuat = true;
        }

        return $this->kuesioner;
    }

    /**
     * Tiap jawaban divalidasi terhadap skala pertanyaannya sendiri, bukan satu
     * aturan global, karena skala boleh berbeda antarpertanyaan. ReadinessScorer
     * tidak memeriksa rentang, jadi pemeriksaannya harus di sini.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $kuesioner = $this->questionnaire();

        // Tanpa kuesioner aktif tidak ada yang bisa divalidasi; controller
        // menjawab dengan pesan yang jelas.
        if ($kuesioner === null) {
            return [];
        }

        $rules = [
            'answers' => ['required', 'array'],
            'complaint' => ['nullable', 'boolean'],
            'complaint_note' => ['nullable', 'string', 'max:1000'],

            /*
             * Keduanya opsional: atlet tanpa alat ukur tetap harus bisa
             * mengirim kuesionernya. Batasnya kewajaran manusia, bukan batas
             * teknis — nadi istirahat di bawah 30 atau di atas 120 hampir pasti
             * salah ketik atau salah baca alat, dan tidur lebih dari 16 jam
             * sama saja. Menolaknya di sini lebih baik daripada membiarkannya
             * mencemari baseline atlet itu selama empat minggu ke depan.
             */
            'rhr_bpm' => ['nullable', 'integer', 'between:30,120'],
            'sleep_hours' => ['nullable', 'numeric', 'between:0,16'],
        ];

        foreach ($kuesioner->questions as $pertanyaan) {
            $rules["answers.{$pertanyaan->id}"] = [
                'required', 'integer', "between:{$pertanyaan->scale_min},{$pertanyaan->scale_max}",
            ];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'answers.*.required' => 'Jawab semua pertanyaan.',
            'answers.*.integer' => 'Pilih salah satu angka pada skala.',
            'answers.*.between' => 'Jawaban harus berada dalam skala pertanyaan.',
            'rhr_bpm.integer' => 'Denyut nadi diisi angka bulat, misalnya 52.',
            'rhr_bpm.between' => 'Denyut nadi istirahat yang wajar ada di antara 30 dan 120. Periksa lagi angkanya.',
            'sleep_hours.numeric' => 'Lama tidur diisi angka jam, misalnya 7 atau 7.5.',
            'sleep_hours.between' => 'Lama tidur diisi antara 0 dan 16 jam.',
        ];
    }
}
