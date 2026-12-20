<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Akses per cabor (20 Desember 2026): sesi latihan tanpa cabor tidak terlihat
 * oleh pelatih mana pun. Sesi lama yang kosong cabornya dibuat sebelum
 * multi-cabor atau saat "Semua cabor" dipilih, dan seluruhnya data Sepak
 * Takraw, jadi diisi sepak_takraw. Sesi baru selalu punya cabor.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('training_sessions')->whereNull('sport')->update(['sport' => 'sepak_takraw']);
    }

    public function down(): void
    {
        // Tidak dibalik: tidak bisa dibedakan mana yang semula kosong.
    }
};
