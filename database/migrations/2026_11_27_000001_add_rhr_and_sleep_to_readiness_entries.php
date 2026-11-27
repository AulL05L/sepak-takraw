<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Denyut nadi istirahat dan lama tidur, diminta klien pada 27 November 2026.
 *
 * Keduanya TIDAK ditambahkan sebagai pertanyaan kuesioner, melainkan sebagai
 * kolom sendiri. Alasannya: skor readiness adalah rata-rata seluruh jawaban
 * yang sudah dinormalisasi ke skala pertanyaannya, dan jawaban disimpan sebagai
 * bilangan bulat 0..10. Nadi 52 bpm yang ikut dirata-rata bersama "nyeri otot 3"
 * akan menenggelamkan enam pertanyaan lain dan membuat skornya tidak bermakna.
 * Sebagai kolom sendiri, keduanya punya satuan sendiri dan dibandingkan dengan
 * kebiasaan atlet itu sendiri.
 *
 * Hanya nilai mentah yang disimpan, tanpa snapshot baseline seperti pada skor.
 * Snapshot ada pada skor karena status warna adalah keputusan yang harus tetap
 * bisa dijelaskan setelah ambangnya berubah. RHR dan lama tidur tidak
 * menentukan status apa pun, jadi tidak ada keputusan yang perlu direproduksi;
 * pembandingnya dihitung saat ditampilkan, dan analisis tesis menghitung ulang
 * dari nilai mentah ini.
 *
 * Keduanya nullable: atlet yang tidak punya alat ukur tetap harus bisa mengisi
 * kuesionernya. Mewajibkan RHR berarti satu alat yang hilang menghentikan
 * seluruh pengumpulan data hari itu.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('readiness_entries', function (Blueprint $table): void {
            // Denyut per menit. Rentang kewajaran dijaga FormRequest, bukan di sini:
            // batas yang dipaku di skema menolak data lapangan tanpa bisa dijelaskan.
            $table->unsignedSmallInteger('rhr_bpm')->nullable()->after('complaint_note');

            // Disimpan dalam MENIT, bukan jam pecahan. Pelajaran dari satuan
            // 1 Leg Balance: menyimpan satuan yang lebih halus menghindari
            // pembulatan dan memudahkan perbandingan antar hari. Layar tetap
            // meminta dan menampilkan jam.
            $table->unsignedSmallInteger('sleep_minutes')->nullable()->after('rhr_bpm');
        });
    }

    public function down(): void
    {
        Schema::table('readiness_entries', function (Blueprint $table): void {
            $table->dropColumn(['rhr_bpm', 'sleep_minutes']);
        });
    }
};
