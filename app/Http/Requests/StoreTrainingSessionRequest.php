<?php

namespace App\Http\Requests;

use App\Enums\Attendance;
use App\Models\Athlete;
use App\Models\SessionParticipation;
use App\Models\TrainingSession;
use App\Support\Cabor\Cabor;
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
            // Pilihan tetap; label lama di luar daftar tetap boleh dipertahankan saat mengedit.
            'label' => ['required', 'string', 'max:50', Rule::in(array_filter([
                ...array_keys(TrainingSession::JENIS),
                $edit ? $this->route('latihan')->label : null,
            ]))],
            'notes' => ['nullable', 'string', 'max:2000'],
            'participations' => ['required', 'array', 'min:1', 'max:100'],
            'participations.*.athlete_id' => [
                'bail', 'required', 'integer', 'distinct', 'exists:athletes,id',
                // Atlet nonaktif: hanya baris yang sudah ada yang boleh disunting.
                // Aturan yang sama dijaga StoreAnthropometricRequest dan
                // StoreTestResultRequest. Tanpa ini, kehadiran dan load_au bisa
                // dibuat untuk atlet nonaktif: tak terlihat di /dasbor yang
                // menyaring is_active, tetapi tetap terhitung di halaman
                // detail atletnya.
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $this->tolakAtletNonaktifBaru($value, $fail);
                    $this->tolakAtletCaborLainBaru($value, $fail);
                },
            ],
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
     * Atlet nonaktif boleh tetap punya baris kehadiran yang sudah tersimpan
     * (riwayatnya tidak dihapus dan tetap bisa dikoreksi), tetapi baris BARU
     * tidak boleh dibuat untuknya. "Baru" diputuskan dari ada atau tidaknya
     * baris kehadiran atlet itu pada sesi yang sedang disunting; saat membuat
     * sesi, belum ada sesi, jadi setiap atlet nonaktif ditolak.
     */
    /**
     * Sesi latihan milik satu cabor (akses per cabor): baris BARU hanya untuk
     * atlet cabor sesi itu (saat membuat: cabor aktif). Baris lama tetap boleh
     * disunting, supaya data lama yang tercampur bisa dikoreksi.
     */
    private function tolakAtletCaborLainBaru(mixed $value, \Closure $fail): void
    {
        $sesi = $this->route('latihan');
        $cabor = $sesi instanceof TrainingSession ? $sesi->sport : Cabor::aktif();
        $atlet = Athlete::query()->find($value, ['id', 'sport']);

        if ($cabor === null || $atlet === null || $atlet->sport === $cabor) {
            return;
        }

        $sudahAda = $sesi instanceof TrainingSession && SessionParticipation::query()
            ->where('training_session_id', $sesi->id)
            ->where('athlete_id', $value)
            ->exists();

        if (! $sudahAda) {
            $fail('Atlet ini bukan atlet cabor sesi latihan ini.');
        }
    }

    private function tolakAtletNonaktifBaru(mixed $value, \Closure $fail): void
    {
        if (! Athlete::query()->whereKey($value)->where('is_active', false)->exists()) {
            return;
        }

        $sesi = $this->route('latihan');
        $sudahAda = $sesi instanceof TrainingSession && SessionParticipation::query()
            ->where('training_session_id', $sesi->id)
            ->where('athlete_id', $value)
            ->exists();

        if (! $sudahAda) {
            $fail('Atlet ini nonaktif, jadi kehadiran baru tidak bisa dicatat untuknya. Hanya kehadiran yang sudah tersimpan yang bisa diubah.');
        }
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
            'label.in' => 'Pilih jenis sesi dari daftar.',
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
