<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tiap cabor punya daftar item dan target sendiri, jadi "Sit and reach" boleh
 * ada di beberapa cabor. Kolom position: item yang hanya berlaku untuk satu
 * nomor (karate kata dan kumite memakai tes berbeda); kosong berarti semua.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('test_items', function (Blueprint $table) {
            $table->dropUnique(['name']);
            $table->unique(['name', 'sport']);
            $table->string('position', 30)->nullable()->after('sport');
        });
    }

    public function down(): void
    {
        // Diperiksa sebelum indeks disentuh. Item ganda tidak dihapus di sini: hasil tes atlet menempel padanya.
        if (DB::table('test_items')->select('name')->groupBy('name')->havingRaw('count(*) > 1')->exists()) {
            throw new RuntimeException('Migrasi ini tidak bisa dibatalkan: ada nama item tes yang dipakai beberapa cabor. Pulihkan salinan database dari sebelum impor cabor.');
        }

        Schema::table('test_items', function (Blueprint $table) {
            $table->dropUnique(['name', 'sport']);
            $table->unique('name');
            $table->dropColumn('position');
        });
    }
};
