<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Item tes per cabor. Kosong berarti item umum yang dipakai semua cabor
 * (seluruh item biomotor yang sudah ada); terisi berarti khusus satu cabor.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('test_items', function (Blueprint $table) {
            $table->string('sport', 30)->nullable()->after('biomotor')->index();
        });
    }

    public function down(): void
    {
        Schema::table('test_items', function (Blueprint $table) {
            $table->dropIndex(['sport']);
            $table->dropColumn('sport');
        });
    }
};
