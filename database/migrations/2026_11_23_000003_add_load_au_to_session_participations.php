<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('session_participations', function (Blueprint $table) {
            // Beban sesi atlet ini dalam satuan arbitrer (AU) = durasi menit x RPE.
            // Null bila tidak hadir atau RPE belum tercatat. Diisi oleh model,
            // bukan oleh request; rumusnya hanya satu, di LoadCalculator::sessionLoad.
            $table->unsignedInteger('load_au')->nullable()->after('rpe');
        });
    }

    public function down(): void
    {
        Schema::table('session_participations', function (Blueprint $table) {
            $table->dropColumn('load_au');
        });
    }
};
