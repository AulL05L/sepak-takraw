<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Satu catatan waktu proses (uji efektivitas website dibanding manual).
 */
#[Fillable(['jenis', 'durasi_detik', 'user_id', 'created_at'])]
class ProcessTiming extends Model
{
    public const UPDATED_AT = null;

    /**
     * Jenis proses: [nama, satuan pembanding, waktu manual bawaan dalam detik].
     * Waktu manual adalah CONTOH (keputusan 16 Des 2026) sampai diukur di PPLM,
     * dan bisa diubah pelatih di layar Uji efektivitas.
     */
    public const JENIS = [
        'isi_kesiapan' => ['Isi kesiapan pagi', 'per atlet', 180],
        'isi_sesi_latihan' => ['Catat sesi latihan dan RPE', 'per sesi', 1200],
        'isi_hasil_tes' => ['Isi hasil tes fisik', 'per atlet', 420],
        'buat_laporan' => ['Buat laporan tim atau atlet', 'per laporan', 3600],
    ];

    protected function casts(): array
    {
        return ['durasi_detik' => 'float', 'created_at' => 'datetime'];
    }
}
