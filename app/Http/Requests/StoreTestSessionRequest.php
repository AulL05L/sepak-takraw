<?php

namespace App\Http\Requests;

use App\Models\TestSession;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Dipakai untuk membuat dan mengubah sesi tes. Hak akses diputuskan
 * TestSessionPolicy.
 */
class StoreTestSessionRequest extends FormRequest
{
    /**
     * Otorisasi di sini supaya peran yang tidak berhak mendapat 403 sebelum
     * validasi berjalan; tanpa ini mereka menerima 422 dan membaca aturannya.
     */
    public function authorize(): bool
    {
        $sesi = $this->route('tes');

        return $sesi instanceof TestSession
            ? ($this->user()?->can('update', $sesi) ?? false)
            : ($this->user()?->can('create', TestSession::class) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // 'today' mengikuti zona waktu aplikasi (WIB).
            'test_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'label' => ['required', 'string', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'test_date.required' => 'Tanggal tes wajib diisi.',
            'test_date.date_format' => 'Tanggal tes tidak valid.',
            'test_date.before_or_equal' => 'Tanggal tes tidak boleh di masa depan.',
            'label.required' => 'Nama sesi tes wajib diisi.',
            'label.max' => 'Nama sesi tes paling banyak 100 karakter.',
        ];
    }
}
