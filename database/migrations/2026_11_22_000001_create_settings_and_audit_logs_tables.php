<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Ambang readiness, jendela baseline, dan lantai simpangan baku.
        // Disimpan di basis data supaya bisa diubah tanpa deploy, dan supaya
        // perubahannya terlacak lewat audit_logs.
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->json('value');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Jejak audit, hanya boleh ditambah. Tidak ada updated_at karena baris
        // tidak pernah berubah.
        //
        // PENTING: keluhan dan catatan keluhan atlet TIDAK PERNAH masuk ke
        // kolom context. Jejak audit menyimpan siapa melakukan apa, bukan isi
        // data kesehatannya.
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 64);
            $table->string('auditable_type')->nullable();
            $table->unsignedBigInteger('auditable_id')->nullable();
            $table->json('context')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['auditable_type', 'auditable_id']);
            $table->index(['action', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('settings');
    }
};
