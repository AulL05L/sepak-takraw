<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Nama lengkap atlet, atas permintaan klien (5 Desember 2026) untuk data
 * sungguhan. Menggantikan aturan CB-6 lama (hanya kode). Kolom opsional: bila
 * kosong, layar memakai kode atlet. Kode tetap menjadi identitas unik.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('athletes', function (Blueprint $table) {
            $table->string('name', 100)->nullable()->after('code');
        });
    }

    public function down(): void
    {
        Schema::table('athletes', function (Blueprint $table) {
            $table->dropColumn('name');
        });
    }
};
