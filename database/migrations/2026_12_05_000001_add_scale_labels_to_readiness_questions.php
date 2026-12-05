<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Label kata di kedua ujung skala, seperti Tabel 2.3 pada naskah klien:
     * "Nyeri otot" berjalan dari "Sangat nyeri" ke "Tidak nyeri".
     *
     * Sebelum ini formulir atlet hanya menulis "1 = terendah, 5 = tertinggi",
     * sehingga atlet tidak punya cara tahu apakah 5 pada butir nyeri berarti
     * sangat nyeri atau tidak nyeri sama sekali. Arah skala tersimpan di
     * higher_is_better, tetapi itu dipakai mesin, bukan dibaca atlet.
     *
     * Nullable: kuesioner lama dan kuesioner buatan pelatih boleh tanpa label,
     * dan formulir jatuh kembali ke "terendah/tertinggi" bila kosong.
     */
    public function up(): void
    {
        Schema::table('readiness_questions', function (Blueprint $table) {
            $table->string('label_min', 60)->nullable()->after('scale_max');
            $table->string('label_max', 60)->nullable()->after('label_min');
        });
    }

    public function down(): void
    {
        Schema::table('readiness_questions', function (Blueprint $table) {
            $table->dropColumn(['label_min', 'label_max']);
        });
    }
};
