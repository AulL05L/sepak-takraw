<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Keputusan pelatih atas arah pemulihan atlet, satu per atlet per hari.
 * Kolom arah menyimpan arah yang dilihat pelatih saat memutuskan, supaya
 * evaluasinya tetap bisa dibaca walau ambang berubah kemudian.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recovery_decisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('athlete_id')->constrained()->cascadeOnDelete();
            $table->date('decided_for');
            $table->string('arah', 20);
            $table->string('keputusan', 20);
            $table->string('catatan', 200)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->unique(['athlete_id', 'decided_for']);
            $table->index('decided_for');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recovery_decisions');
    }
};
