<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kalender periodisasi per cabor (revisi sempro, Dr. Bayu): fase latihan
 * dengan rentang tanggal, dan tanggal pertandingan. Fase satu cabor tidak
 * boleh tumpang tindih; aturan itu dijaga PeriodisasiRequest, bukan basis data.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('training_phases', function (Blueprint $table) {
            $table->id();
            $table->string('sport', 30);
            // Nilai FasePeriodisasi.
            $table->string('phase', 30);
            $table->date('start_date');
            $table->date('end_date');
            $table->string('notes', 200)->nullable();
            $table->timestamps();

            $table->index(['sport', 'start_date']);
        });

        Schema::create('competitions', function (Blueprint $table) {
            $table->id();
            $table->string('sport', 30);
            $table->date('match_date');
            $table->string('name', 100);
            $table->timestamps();

            $table->index(['sport', 'match_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('competitions');
        Schema::dropIfExists('training_phases');
    }
};
