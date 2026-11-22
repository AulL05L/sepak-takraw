<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('readiness_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('athlete_id')->constrained('athletes')->cascadeOnDelete();
            $table->date('entry_date');

            // Versi kuesioner yang dipakai saat mengisi. Baseline dihitung per
            // pasangan (atlet, versi), jadi kolom ini tidak boleh berubah.
            $table->foreignId('questionnaire_id')->constrained('readiness_questionnaires');

            $table->boolean('complaint')->default(false);
            $table->text('complaint_note')->nullable();
            $table->decimal('score', 4, 2);

            $table->decimal('baseline_mean', 4, 2)->nullable();
            $table->decimal('baseline_sd', 4, 2)->nullable();
            $table->unsignedInteger('baseline_n')->default(0);
            $table->decimal('z_score', 5, 2)->nullable();

            // Dua status (D-1). status memuat sinyal keluhan; status_tanpa_keluhan
            // hanya dari z dan pertanyaan terendah. Nilainya string biasa supaya
            // portabel di SQLite; enum PHP ReadinessStatus yang menjaganya.
            $table->string('status', 30);
            $table->string('status_tanpa_keluhan', 30);

            // Cerminan rule_versions.version, bukan foreign key: hitung ulang
            // riwayat tidak boleh ikut terhapus bila riwayat aturan dibersihkan.
            $table->unsignedInteger('rule_version');

            $table->foreignId('filled_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('filled_by_self')->default(true);
            $table->timestamps();

            $table->unique(['athlete_id', 'entry_date']);
            $table->index(['athlete_id', 'questionnaire_id', 'entry_date']);
            $table->index(['entry_date', 'status']);
        });

        Schema::create('readiness_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entry_id')->constrained('readiness_entries')->cascadeOnDelete();
            $table->foreignId('question_id')->constrained('readiness_questions');
            $table->integer('value');
            $table->timestamps();

            $table->unique(['entry_id', 'question_id']);
        });

        Schema::create('rule_versions', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('version')->unique();

            // Snapshot seluruh kunci readiness.* saat versi ini dibuat.
            $table->json('settings');
            $table->string('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rule_versions');
        Schema::dropIfExists('readiness_answers');
        Schema::dropIfExists('readiness_entries');
    }
};
