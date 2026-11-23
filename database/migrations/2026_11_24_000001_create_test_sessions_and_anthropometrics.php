<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('test_sessions', function (Blueprint $table) {
            $table->id();

            // Hari kalender WIB tempat pengukuran dilakukan.
            $table->date('test_date');

            // Nama yang dibaca manusia, misalnya "Tes awal, Januari 2026".
            $table->string('label', 100);
            $table->timestamps();

            $table->index('test_date');
        });

        Schema::create('anthropometrics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('test_session_id')->constrained('test_sessions')->cascadeOnDelete();
            $table->foreignId('athlete_id')->constrained('athletes')->cascadeOnDelete();

            // Sentimeter bulat. Rentang wajarnya divalidasi di FormRequest.
            $table->unsignedSmallInteger('height_cm');

            // Kilogram dengan satu desimal, cukup lebar untuk 999.9 sehingga
            // 67.8 tidak terpotong.
            $table->decimal('weight_kg', 4, 1);

            // Snapshot saat tulis (Bmi::value), dua desimal. Kategori tidak
            // disimpan; ia diturunkan dari angka ini.
            $table->decimal('bmi', 5, 2);
            $table->timestamps();

            $table->unique(['test_session_id', 'athlete_id']);
            $table->index('athlete_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('anthropometrics');
        Schema::dropIfExists('test_sessions');
    }
};
