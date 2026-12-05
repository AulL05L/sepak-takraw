<?php

namespace App\Models;

use App\Enums\QuestionnaireStatus;
use Database\Factories\ReadinessQuestionnaireFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Satu versi kuesioner readiness.
 *
 * Entri harian menyimpan questionnaire_id versi yang dipakai saat mengisi,
 * sehingga perubahan pertanyaan tidak pernah menimpa data lama, dan baseline
 * tiap atlet dihitung per pasangan (atlet, versi). Lihat K-2 di
 * docs/desain-p4-readiness.md.
 */
#[Fillable(['title'])]
class ReadinessQuestionnaire extends Model
{
    /** @use HasFactory<ReadinessQuestionnaireFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'activated_at' => 'datetime',
            'locked_at' => 'datetime',
        ];
    }

    /** @return HasMany<ReadinessQuestion, $this> */
    public function questions(): HasMany
    {
        return $this->hasMany(ReadinessQuestion::class, 'questionnaire_id')->orderBy('order');
    }

    public function status(): QuestionnaireStatus
    {
        return match (true) {
            $this->locked_at !== null => QuestionnaireStatus::Terkunci,
            $this->is_active => QuestionnaireStatus::Aktif,
            $this->activated_at !== null => QuestionnaireStatus::Arsip,
            default => QuestionnaireStatus::Draft,
        };
    }

    /**
     * Kuesioner tanpa pertanyaan tidak bisa dipakai sama sekali.
     *
     * Skor adalah rata-rata jawaban; tanpa pertanyaan tidak ada jawaban, tidak
     * ada skor, dan tidak ada batas bawah-atas yang bisa dipakai menggambar
     * batang readiness. Draft kosong seperti ini mudah tertinggal di basis data
     * (dibuat lalu ditinggalkan), jadi penjagaannya ada di SINI, di satu tempat,
     * bukan di tiap pemakai: active() tidak pernah mengembalikannya dan
     * publish() menolak menerbitkannya. Dengan begitu tidak ada entri harian
     * yang bisa menunjuk kuesioner kosong, dan jalur hitung di hilir
     * (ReadinessScorer, batang di halaman detail atlet) tidak perlu lagi
     * menebak-nebak rentang skor.
     */
    public function hasQuestions(): bool
    {
        return $this->relationLoaded('questions')
            ? $this->questions->isNotEmpty()
            : $this->questions()->exists();
    }

    /**
     * Kuesioner aktif yang BISA diisi. Baris aktif tanpa pertanyaan dianggap
     * tidak ada; lihat hasQuestions().
     */
    public static function active(): ?self
    {
        return static::query()->where('is_active', true)->whereHas('questions')->first();
    }

    public static function nextVersion(): int
    {
        return (int) static::query()->max('version') + 1;
    }

    /**
     * Menerbitkan versi ini dan mengarsipkan versi yang sebelumnya aktif.
     *
     * Dibungkus transaksi supaya invarian "paling banyak satu kuesioner aktif"
     * tidak pernah terlanggar, bahkan kalau dua permintaan datang bersamaan.
     */
    public function publish(): void
    {
        if (! $this->hasQuestions()) {
            throw new RuntimeException('Kuesioner tanpa pertanyaan tidak bisa diterbitkan.');
        }

        DB::transaction(function (): void {
            static::query()
                ->where('is_active', true)
                ->whereKeyNot($this->getKey())
                ->update(['is_active' => false]);

            $this->forceFill([
                'is_active' => true,
                'activated_at' => $this->activated_at ?? now(),
            ])->save();
        });
    }

    public function lock(): void
    {
        $this->forceFill(['locked_at' => now()])->save();
    }

    /**
     * Menyalin pertanyaan versi ini ke draft baru. Versi ini tidak disentuh.
     */
    public function duplicateAsDraft(?User $creator = null): self
    {
        return DB::transaction(function () use ($creator): self {
            $draft = new self(['title' => $this->title]);
            $draft->version = self::nextVersion();
            $draft->created_by = $creator?->id;
            $draft->save();

            foreach ($this->questions as $question) {
                $draft->questions()->create([
                    'order' => $question->order,
                    'text' => $question->text,
                    'scale_min' => $question->scale_min,
                    'scale_max' => $question->scale_max,
                    'label_min' => $question->label_min,
                    'label_max' => $question->label_max,
                    'higher_is_better' => $question->higher_is_better,
                ]);
            }

            return $draft;
        });
    }

    /**
     * Mengganti seluruh pertanyaan. Hanya dipanggil untuk draft.
     *
     * @param  list<array{text: string, scale_min: int, scale_max: int, higher_is_better: bool}>  $questions
     */
    public function replaceQuestions(array $questions): void
    {
        DB::transaction(function () use ($questions): void {
            $this->questions()->delete();

            foreach (array_values($questions) as $index => $question) {
                $this->questions()->create([
                    'order' => $index + 1,
                    'text' => $question['text'],
                    'scale_min' => $question['scale_min'],
                    'scale_max' => $question['scale_max'],
                    // Label boleh kosong: kuesioner buatan pelatih tidak wajib memakainya.
                    'label_min' => blank($question['label_min'] ?? null) ? null : $question['label_min'],
                    'label_max' => blank($question['label_max'] ?? null) ? null : $question['label_max'],
                    'higher_is_better' => (bool) $question['higher_is_better'],
                ]);
            }

            $this->unsetRelation('questions');
        });
    }
}
