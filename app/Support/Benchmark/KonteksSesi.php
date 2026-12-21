<?php

namespace App\Support\Benchmark;

use App\Models\Athlete;
use App\Models\TestSession;
use App\Models\User;
use App\Support\Cabor\Cabor;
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

    /** Apakah ?posisi= atau ?gender= yang sah sedang membatasi daftar atlet. */
    public function tersaring(): bool
    {
        return $this->posisi !== null || $this->gender !== null;
    }

    /** Penyaring yang aktif, ditulis untuk pembaca: "Smash, Putra". Kosong bila tidak ada. */
    public function namaPenyaring(): string
    {
        $bagian = [];
        if ($this->posisi !== null) {
            $bagian[] = ucfirst($this->posisi);
        }
        if ($this->gender !== null) {
            $bagian[] = $this->gender === 'L' ? 'Putra' : 'Putri';
        }

        return implode(', ', $bagian);
    }

    /**
     * Cacah atlet yang tampil, dengan cakupan yang jujur. Daftar atlet sudah
     * dipersempit penyaring, jadi tanpa penyaring angkanya memang skuad aktif,
     * tetapi dengan penyaring ia hanya atlet yang cocok. Kalimat ini satu-satunya
     * tempat kedua halaman menyebut cakupan itu, supaya "atlet aktif" tidak
     * kembali dipakai untuk himpunan yang sudah disaring.
     */
    public function teksCacahAtlet(int $n): string
    {
        return $this->tersaring()
            ? $n.' atlet cocok dengan penyaring ('.$this->namaPenyaring().')'
            : $n.' atlet aktif';
    }

    /** Judul tabel peringkat gabungan; hanya "Semua posisi" bila tidak ada penyaring. */
    public function judulSemuaPosisi(): string
    {
        return $this->tersaring()
            ? 'Semua posisi dalam penyaring ini ('.$this->namaPenyaring().')'
            : 'Semua posisi';
    }

    /** Sesi terakhir bila ?sesi= tidak sah; atlet sudah tersaring Policy view. */
    public static function dariPermintaan(Request $request, User $pengguna): self
    {
        // Dua query tetap, berapa pun banyaknya sesi dan atlet.
        $sesi = Cabor::terapkan(TestSession::query())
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
        $posisi = is_string($posisi) && in_array($posisi, Cabor::posisiAktif(), true) ? $posisi : null;

        $gender = $request->query('gender');
        $gender = is_string($gender) && in_array($gender, ['L', 'P'], true) ? $gender : null;

        $atlet = Cabor::terapkan(Athlete::query())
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
