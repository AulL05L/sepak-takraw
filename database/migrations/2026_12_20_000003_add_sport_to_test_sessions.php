<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sesi tes milik satu cabor (akses per cabor, 20 Desember 2026), seperti sesi
 * latihan. Tanpa ini pelatih melihat sesi cabor lain dan kiriman Google Sheets
 * memuat atlet cabor lain. Sesi lama seluruhnya data Sepak Takraw.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('test_sessions', function (Blueprint $table) {
            $table->string('sport', 30)->nullable()->after('label')->index();
        });

        DB::table('test_sessions')->whereNull('sport')->update(['sport' => 'sepak_takraw']);
    }

    public function down(): void
    {
        Schema::table('test_sessions', function (Blueprint $table) {
            $table->dropIndex(['sport']);
            $table->dropColumn('sport');
        });
    }
};
