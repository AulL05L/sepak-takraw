<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('training_sessions', function (Blueprint $table) {
            $table->id();

            // Hari kalender WIB. Sengaja tidak unik: satu hari boleh punya
            // lebih dari satu sesi (misalnya pagi dan sore).
            $table->date('session_date');

            // Durasi menit penuh; tanpa durasi, beban sesi tidak bisa dihitung.
            $table->unsignedSmallInteger('duration_minutes');

            // Jenis sesi singkat, misalnya "teknik" atau "fisik".
            $table->string('label', 50);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index('session_date');
        });

        Schema::create('session_participations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('training_session_id')->constrained('training_sessions')->cascadeOnDelete();
            $table->foreignId('athlete_id')->constrained('athletes')->cascadeOnDelete();

            // String biasa supaya portabel di SQLite; enum Attendance yang menjaganya.
            $table->string('attendance', 10);

            // Skala RPE 1 sampai 10 (Foster). Kosong bila atlet tidak hadir.
            // Rentangnya divalidasi di FormRequest, bukan di database.
            $table->unsignedTinyInteger('rpe')->nullable();
            $table->timestamps();

            $table->unique(['training_session_id', 'athlete_id']);
            $table->index('athlete_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('session_participations');
        Schema::dropIfExists('training_sessions');
    }
};
