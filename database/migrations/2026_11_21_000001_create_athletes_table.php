<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // CB-6: tidak ada kolom nama asli. Identitas atlet hanya kode A01 sampai A24.
        Schema::create('athletes', function (Blueprint $table) {
            $table->id();
            $table->string('code', 10)->unique();
            $table->char('gender', 1)->nullable();
            $table->date('birth_date')->nullable();
            $table->string('position', 20)->nullable();
            $table->unsignedSmallInteger('height_cm')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index('is_active');
        });

        // CB-7: persetujuan wali, wajib hanya untuk atlet di bawah 18 tahun.
        Schema::create('consents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('athlete_id')->unique()->constrained()->cascadeOnDelete();
            $table->boolean('guardian_consent')->default(false);
            $table->date('consent_date')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('consents');
        Schema::dropIfExists('athletes');
    }
};
