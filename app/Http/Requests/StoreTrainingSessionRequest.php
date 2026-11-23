<?php

namespace App\Http\Requests;

use App\Enums\Attendance;
use App\Models\TrainingSession;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Dipakai untuk membuat dan mengubah sesi latihan beserta kehadiran skuad.
 * Hak akses tetap diputuskan TrainingSessionPolicy.
 */
class StoreTrainingSessionRequest extends FormRequest
{
    /**
     * Otorisasi di sini supaya peran yang tidak berhak mendapat 403 sebelum
     * validasi berjalan; tanpa ini mereka menerima 422 dan membaca aturannya.
     */
    public function authorize(): bool
    {
        $sesi = $this->route('latihan');

        return $sesi instanceof TrainingSession
            ? ($this->user()?->can('update', $sesi) ?? false)
            : ($this->user()?->can('create', TrainingSession::class) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $edit = $this->route('latihan') instanceof TrainingSession;

        return [
            // 'today' mengikuti zona waktu aplikasi (WIB).
            'session_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'duration_minutes' => ['required', 'integer', 'between:1,480'],
            'label' => ['required', 'string', 'max:50'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'participations' => ['required', 'array', 'min:1', 'max:100'],
            'participations.*.athlete_id' => ['required', 'integer', 'distinct', 'exists:athletes,id'],
            // Saat membuat, setiap atlet wajib diputuskan. Saat mengedit, atlet yang belum
            // punya baris boleh dibiarkan kosong: kehadiran tidak boleh dikarang.
            'participations.*.attendance' => [$edit ? 'nullable' : 'required', Rule::enum(Attendance::class)],
            'participations.*.rpe' => ['nullable', 'integer', 'between:1,10', function (string $attribute, mixed $value, \Closure $fail): void {
                $indeks = explode('.', $attribute)[1];

                if ($value !== null && $value !== '' && blank($this->input("participations.{$indeks}.attendance"))) {
                    $fail('RPE tidak boleh diisi tanpa kehadiran.');
                }
            }],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'session_date.required' => 'Tanggal sesi wajib diisi.',
            'session_date.date_format' => 'Tanggal sesi tidak valid.',
            'session_date.before_or_equal' => 'Tanggal sesi tidak boleh di masa depan.',
            'duration_minutes.required' => 'Durasi wajib diisi.',
            'duration_minutes.integer' => 'Durasi harus berupa bilangan bulat menit.',
            'duration_minutes.between' => 'Durasi harus antara 1 dan 480 menit.',
            'label.required' => 'Jenis sesi wajib diisi.',
            'label.max' => 'Jenis sesi paling banyak 50 karakter.',
            'notes.max' => 'Catatan paling banyak 2000 karakter.',
            'participations.required' => 'Kehadiran atlet wajib diisi.',
            'participations.min' => 'Minimal satu atlet harus dicatat.',
            'participations.*.athlete_id.required' => 'Atlet wajib dipilih.',
            'participations.*.athlete_id.distinct' => 'Satu atlet hanya boleh muncul satu kali.',
            'participations.*.athlete_id.exists' => 'Atlet tidak ditemukan.',
            'participations.*.attendance.required' => 'Kehadiran setiap atlet wajib dipilih.',
            'participations.*.attendance.enum' => 'Kehadiran tidak valid.',
            'participations.*.rpe.integer' => 'RPE harus berupa bilangan bulat.',
            'participations.*.rpe.between' => 'RPE harus antara 1 dan 10.',
        ];
    }
}
