<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Catatan waktu proses untuk uji efektivitas website dibanding cara manual:
 * berapa detik pengguna mengisi tiap formulir, dan berapa lama laporan
 * dibuat. Tidak menyimpan isi formulir.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('process_timings', function (Blueprint $table) {
            $table->id();
            $table->string('jenis', 30)->index();
            $table->decimal('durasi_detik', 9, 2);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('process_timings');
    }
};
