<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cabor atlet (revisi sempro: lebih dari satu cabor PPLM). Atlet yang sudah
 * ada menjadi Sepak Takraw lewat nilai bawaan. Daftar cabor di config/cabor.php.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('athletes', function (Blueprint $table) {
            $table->string('sport', 30)->default('sepak_takraw')->after('name');
            $table->index('sport');
        });
    }

    public function down(): void
    {
        Schema::table('athletes', function (Blueprint $table) {
            $table->dropIndex(['sport']);
            $table->dropColumn('sport');
        });
    }
};
