<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('readiness_questionnaires', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('version')->unique();
            $table->string('title');
            $table->boolean('is_active')->default(false);

            // activated_at membedakan draft (belum pernah terbit) dari arsip
            // (pernah terbit, lalu digantikan). Tanpa kolom ini keduanya sama
            // sama is_active = false dan tidak bisa dibedakan.
            $table->timestamp('activated_at')->nullable();

            // Dikunci selama pengambilan data. Sekali terisi tidak pernah dikosongkan.
            $table->timestamp('locked_at')->nullable();

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('is_active');
        });

        Schema::create('readiness_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('questionnaire_id')
                ->constrained('readiness_questionnaires')
                ->cascadeOnDelete();
            $table->unsignedSmallInteger('order');
            $table->string('text', 255);
            $table->unsignedTinyInteger('scale_min')->default(1);
            $table->unsignedTinyInteger('scale_max')->default(5);

            // Arah skala per pertanyaan. "Nyeri otot" makin tinggi makin buruk,
            // "kualitas tidur" makin tinggi makin baik. Jawaban yang arahnya
            // terbalik dinormalkan saat menghitung skor.
            $table->boolean('higher_is_better')->default(true);
            $table->timestamps();

            $table->unique(['questionnaire_id', 'order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('readiness_questions');
        Schema::dropIfExists('readiness_questionnaires');
    }
};
