<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cabor pelatih (akses per cabor, 20 Desember 2026). Tiap pelatih fisik dan
 * pelatih teknik terikat tepat satu cabor dan hanya melihat cabor itu.
 * Pengelola, Manajemen, dan Atlet kosong. Pelatih yang sudah ada menjadi
 * Sepak Takraw, cabor seluruh data sebelum perubahan ini.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('sport', 30)->nullable()->after('role');
            $table->index('sport');
        });

        DB::table('users')
            ->whereIn('role', ['pelatih_fisik', 'pelatih_teknik'])
            ->update(['sport' => 'sepak_takraw']);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['sport']);
            $table->dropColumn('sport');
        });
    }
};
