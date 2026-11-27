<?php

namespace App\Support\Benchmark;

use App\Models\Athlete;
use App\Models\TestSession;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Pilihan sesi, posisi, dan gender di query string, plus daftar atlet yang
 * boleh dilihat pengguna. Dipakai ringkasan tim dan halaman kekuatan supaya
 * kedua layar menjawab "sesi mana, atlet mana" dengan cara yang sama.
 *
 * Parameter query TIDAK divalidasi dengan FormRequest: tautan yang diketik
 * atau disimpan pelatih tidak boleh berakhir 422. Nilai yang tidak cocok
 * dengan daftar yang sah jatuh ke bawaan: sesi terakhir untuk ?sesi=, "semua"
 * untuk ?posisi= dan ?gender=. Dengan begitu layar selalu terbuka, dan sesi
 * yang tampil selalu tertulis di judulnya.
 *
 * Daftar atlet dibangun di sini, bukan di Blade: baris yang tidak boleh dilihat
 * tidak boleh sampai ke HTML walau disembunyikan CSS. Aturannya diambil dari
 * AthletePolicy::view, satu-satunya tempat yang memutuskan siapa melihat siapa,
 * dan disaring sebelum hasil tes dimuat, jadi data atlet yang tidak boleh
 * dilihat tidak pernah dibaca. Hanya atlet aktif yang masuk (preseden dasbor
 * Biomotor); atlet nonaktif bukan bagian skuad hari ini.
 */
final class KonteksSesi
{
    /**
     * @param  list<array{id: int, label: string, nomor: int}>  $sesiTersedia  terbaru lebih dulu; nomor 1 = sesi tertua
     * @param  list<Athlete>  $atlet  sudah tersaring Policy view, urut menurut kode
     */
    public function __construct(
        public readonly ?int $sesiId,
        public readonly array $sesiTersedia,
        public readonly array $atlet,
        public readonly ?string $posisi,
        public readonly ?string $gender,
    ) {}

    /** Sesi terakhir bila ?sesi= tidak sah; atlet sudah tersaring Policy view. */
    public static function dariPermintaan(Request $request, User $pengguna): self
    {
        // Dua query tetap, berapa pun banyaknya sesi dan atlet.
        $sesi = TestSession::query()
            ->orderBy('test_date')->orderBy('id')
            ->get(['id', 'label', 'test_date']);

        $tersedia = [];
        foreach ($sesi as $n => $s) {
            $tersedia[] = [
                'id' => (int) $s->id,
                'label' => $s->label.' · '.$s->test_date->translatedFormat('j M Y'),
                'nomor' => $n + 1,
            ];
        }
        $tersedia = array_reverse($tersedia);

        $diminta = $request->query('sesi');
        $ids = array_column($tersedia, 'id');
        // Hanya bilangan bulat polos yang dicocokkan; "12abc" atau "1e3" tidak boleh lolos sebagai 12 atau 1000.
        $sesiId = is_string($diminta) && ctype_digit($diminta) && in_array((int) $diminta, $ids, true)
            ? (int) $diminta
            : ($tersedia[0]['id'] ?? null);

        $posisi = $request->query('posisi');
        $posisi = is_string($posisi) && in_array($posisi, Athlete::POSITIONS, true) ? $posisi : null;

        $gender = $request->query('gender');
        $gender = is_string($gender) && in_array($gender, ['L', 'P'], true) ? $gender : null;

        $atlet = Athlete::query()
            ->where('is_active', true)
            ->when($posisi !== null, fn ($q) => $q->where('position', $posisi))
            ->when($gender !== null, fn ($q) => $q->where('gender', $gender))
            ->orderBy('code')
            ->get()
            ->filter(fn (Athlete $a) => $pengguna->can('view', $a))
            ->values()
            ->all();

        return new self($sesiId, $tersedia, $atlet, $posisi, $gender);
    }
}
