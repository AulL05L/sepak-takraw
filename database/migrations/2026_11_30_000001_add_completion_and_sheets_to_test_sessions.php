<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sesi tes bisa ditandai selesai, dan saat itu hasilnya dikirim ke laporan
 * Google Sheets. Tiga kolom nullable, tanpa nilai bawaan: sesi lama tetap
 * "belum selesai" dan "belum terkirim", tidak ada yang diubah diam-diam.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('test_sessions', function (Blueprint $table) {
            // Kapan pelatih menandai sesi selesai. Bukan kunci: hasil tetap bisa
            // dibetulkan sesudahnya, lalu laporan dikirim ulang.
            $table->timestamp('completed_at')->nullable();

            // Pengiriman terakhir yang BERHASIL ke Google Sheets.
            $table->timestamp('sheets_sent_at')->nullable();

            // Pesan galat pengiriman terakhir; null bila yang terakhir berhasil.
            $table->string('sheets_error', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('test_sessions', function (Blueprint $table) {
            $table->dropColumn(['completed_at', 'sheets_sent_at', 'sheets_error']);
        });
    }
};
