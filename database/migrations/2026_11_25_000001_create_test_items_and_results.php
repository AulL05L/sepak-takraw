<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('test_items', function (Blueprint $table) {
            $table->id();

            // Kelompok biomotor menurut Excel klien, misalnya "Muscle Endurance".
            $table->string('biomotor', 50);

            // Nama persis seperti di Excel klien. Unik: seeder mencari berdasarkan nama.
            $table->string('name', 100)->unique();
            $table->string('unit', 20);

            // Nilai CalcType, disimpan sebagai string supaya tipe baru tidak
            // butuh migrasi.
            $table->string('calc_type', 20);

            // Item epley yang diukur per sisi (1RM Leg Extension) tidak bisa
            // ditandai lewat calc_type saja.
            $table->boolean('is_bilateral')->default(false);

            // false untuk waktu tempuh: makin kecil makin baik.
            $table->boolean('higher_is_better');

            // Sasaran opsional putra (L) dan putri (P). Disimpan, tidak ditampilkan (K-5).
            $table->decimal('target_l', 8, 2)->nullable();
            $table->decimal('target_p', 8, 2)->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('order');
            $table->timestamps();

            $table->index(['is_active', 'order']);
        });

        Schema::create('test_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('test_session_id')->constrained('test_sessions')->cascadeOnDelete();
            $table->foreignId('athlete_id')->constrained('athletes')->cascadeOnDelete();
            $table->foreignId('test_item_id')->constrained('test_items')->cascadeOnDelete();

            // 'kanan', 'kiri', atau '' untuk item non-bilateral. SENGAJA string
            // kosong, bukan NULL: dua NULL dianggap berbeda oleh kunci unik,
            // sehingga item non-bilateral akan menerima dua hasil yang bentrok.
            $table->string('side', 10)->default('');

            // Masukan mentah (misalnya beban dan repetisi), bentuknya tergantung calc_type.
            $table->json('inputs');

            // Nilai akhir hasil perhitungan, yang digambar di grafik progres.
            $table->decimal('value', 8, 2)->nullable();

            // Keluaran tambahan perhitungan, misalnya indeks kelelahan RAST.
            $table->json('extra')->nullable();
            $table->timestamps();

            // Bentuk keunikan ini dipakai semua item tes: satu hasil per sesi,
            // atlet, item, dan sisi. Item baru memakai tabel ini dan wajib
            // mempertahankan side sebagai string, bukan NULL.
            $table->unique(['test_session_id', 'athlete_id', 'test_item_id', 'side'], 'test_results_unique');
            $table->index('athlete_id');
            $table->index('test_item_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('test_results');
        Schema::dropIfExists('test_items');
    }
};
