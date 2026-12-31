<?php

namespace App\Support\Impor;

use App\Enums\CalcType;
use App\Models\Anthropometric;
use App\Models\Athlete;
use App\Models\TestItem;
use App\Models\TestResult;
use App\Models\TestSession;
use App\Support\Cabor\Cabor;
use App\Support\Laporan\XlsxBuku;
use App\Support\Tests\CalculatorFactory;
use App\Support\Tests\IsianTes;
use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * Memindahkan data awal sepak takraw dari Excel klien ("BMI & Biomotor" dan
 * "1 RM") ke tabel atlet, sesi tes, berat badan, dan hasil tes.
 *
 * Yang disalin hanya angka mentah (waktu, level, beban, repetisi). Nilai
 * turunannya dihitung ulang oleh kalkulator sistem, sama seperti isian form.
 * Sel yang tidak bisa dipakai tidak ditebak: alamat selnya dicatat di laporan.
 * Laporan tidak pernah memuat nama atlet atau isi selnya.
 *
 * Tata letak berkas dan alasan aturannya: docs/temuan-excel-klien.md.
 */
class ImporTakraw
{
    private const BARIS_ATLET = 4;

    private const JUMLAH_TES = 4;

    /** Kolom berat badan tes 1 sampai 4. */
    private const BERAT = ['H', 'I', 'J', 'K'];

    /** Butir satu angka: item => sisi => kolom tes 1 sampai 4. */
    private const TUNGGAL = [
        'Sit and reach' => ['' => ['T', 'U', 'V', 'W']],
        '1 Leg Balance' => ['kanan' => ['AC', 'AE', 'AG', 'AI'], 'kiri' => ['AD', 'AF', 'AH', 'AJ']],
        'Vertical jump' => ['' => ['AT', 'AU', 'AV', 'AW']],
        'Sprint 20 m' => ['' => ['BC', 'BD', 'BE', 'BF']],
        'Y-Shaped Test' => ['' => ['BL', 'BM', 'BN', 'BO']],
        'Push up 1 menit' => ['' => ['BU', 'BV', 'BW', 'BX']],
        'Sit up 2 menit' => ['' => ['CD', 'CE', 'CF', 'CG']],
        '1 Leg Squat 1 menit' => ['kanan' => ['CM', 'CO', 'CQ', 'CS'], 'kiri' => ['CN', 'CP', 'CR', 'CT']],
    ];

    /** Excel mencatat balance dalam menit, sistem dalam detik. */
    private const PENGALI = ['1 Leg Balance' => 60];

    /** Kolom pertama dari enam waktu sprint, tes 1 sampai 4. */
    private const RAST = ['DD', 'DV', 'EN', 'FF'];

    /** Kolom level; shuttle tepat di kanannya. */
    private const BLEEP = ['FX', 'GA', 'GD', 'GG'];

    /** Gerakan di tabel 1 RM, kolom J sampai Q: [judul Excel, item, sisi]. */
    private const GERAKAN = [
        ['Squat', '1RM Squat', ''],
        ['Deadlift', '1RM Deadlift', ''],
        ['Hip Thrust', '1RM Hip Thrust', ''],
        ['Leg Extension R', '1RM Leg Extension', 'kanan'],
        ['Leg Extension L', '1RM Leg Extension', 'kiri'],
        ['Leg Curl', '1RM Leg Curl', ''],
        ['Bench press', '1RM Bench Press', ''],
        ['Lat Pull Down', '1RM Lat Pull Down', ''],
    ];

    /** Judul yang harus ada, supaya kolom yang bergeser ketahuan sebelum menulis. */
    private const JUDUL = [
        'B1' => 'Name', 'C1' => 'L/P', 'D1' => 'Tanggal lahir', 'F1' => 'Position', 'G1' => 'Height (cm)', 'H1' => 'Weight (kg)',
        'T2' => 'Sit and reach', 'AC3' => '1 Leg Balance R', 'AD3' => '1 Leg Balance L', 'AT2' => 'Vertical Jump',
        'BC2' => 'Sprint 20 Meters', 'BL2' => 'Y-Shaped Test', 'BU2' => 'Push Up 1 Minute', 'CD2' => 'Sit Up 2 Minutes',
        'CM3' => '1 Leg Squat 1 Minutes R', 'CN3' => '1 Leg Squat 1 Minutes L',
        'DD2' => 'RAST (Test 1)', 'DV2' => 'RAST (Test 2)', 'EN2' => 'RAST (Test 3)', 'FF2' => 'RAST (Test 4)',
        'FX2' => 'Bleep Test (Test 1)', 'GA2' => 'Bleep Test (Test 2)', 'GD2' => 'Bleep Test (Test 3)', 'GG2' => 'Bleep Test (Test 4)',
    ];

    private XlsxPembacaLembar $biomotor;

    private XlsxPembacaLembar $kekuatan;

    /** @var array<string, TestItem> */
    private array $item = [];

    /** @var list<TestSession> */
    private array $sesi = [];

    /** @var array<int, Athlete> nomor baris Excel => atlet */
    private array $atlet = [];

    /** @var array<int, array<int, float>> id atlet => nomor tes => berat */
    private array $berat = [];

    private int $hasil = 0;

    /** @var list<string> */
    private array $catatan = [];

    /**
     * @param  list<array{tanggal: string, label: string}>  $tes  empat sesi, urut dari yang pertama
     * @param  array<string, string>  $pasangan  sel nama tabel 1RM => kode atlet
     */
    public function __construct(XlsxPembaca $buku, private array $tes, private array $pasangan = [])
    {
        $this->biomotor = $buku->lembar('BMI & Biomotor');
        $this->kekuatan = $buku->lembar('1 RM');
    }

    /**
     * Panggil di dalam transaksi: kegagalan di tengah jalan melempar exception.
     *
     * @return array{atlet: int, sesi: int, berat: int, hasil: int, catatan: list<string>}
     */
    public function jalankan(): array
    {
        $this->periksaJudul();
        $this->item = TestItem::query()->untukCabor(Cabor::BAWAAN)->get()->keyBy('name')->all();

        $this->buatAtlet();
        $this->buatSesi();

        foreach ($this->atlet as $baris => $atlet) {
            $this->simpanBerat($baris, $atlet);
            $this->simpanTunggal($baris, $atlet);
            $this->simpanRast($baris, $atlet);
            $this->simpanBleep($baris, $atlet);
        }

        $this->simpanKekuatan();

        return [
            'atlet' => count($this->atlet),
            'sesi' => count($this->sesi),
            'berat' => array_sum(array_map(count(...), $this->berat)),
            'hasil' => $this->hasil,
            'catatan' => $this->catatan,
        ];
    }

    private function periksaJudul(): void
    {
        foreach (self::JUDUL as $ref => $harapan) {
            if (! $this->sama($this->biomotor->nilai($ref), $harapan)) {
                throw new RuntimeException("Tata letak berkas berbeda: sel {$ref} seharusnya berjudul \"{$harapan}\". Tidak ada yang diimpor.");
            }
        }
    }

    private function buatAtlet(): void
    {
        // Daftar atlet berakhir di baris kosong pertama; di bawahnya ada baris rata-rata.
        for ($baris = self::BARIS_ATLET; ($nama = $this->teks("B{$baris}")) !== null; $baris++) {
            $gender = $this->teks("C{$baris}");
            $posisi = strtolower((string) $this->teks("F{$baris}"));
            $lahir = $this->biomotor->nilai("D{$baris}");
            $tinggi = $this->biomotor->nilai("G{$baris}");

            $this->atlet[$baris] = Athlete::create([
                'code' => sprintf('A%02d', $baris - self::BARIS_ATLET + 1),
                'name' => $nama,
                'sport' => Cabor::BAWAAN,
                'gender' => in_array($gender, Athlete::GENDERS, true) ? $gender : null,
                // Excel menyimpan tanggal sebagai jumlah hari sejak 30 Desember 1899.
                'birth_date' => is_float($lahir) ? Carbon::create(1899, 12, 30)->addDays((int) $lahir) : null,
                'position' => in_array($posisi, Athlete::POSITIONS, true) ? $posisi : null,
                'height_cm' => is_float($tinggi) ? (int) round($tinggi) : null,
                'is_active' => true,
            ]);
        }
    }

    private function buatSesi(): void
    {
        foreach ($this->tes as $tes) {
            $sesi = new TestSession(['test_date' => $tes['tanggal'], 'label' => $tes['label']]);
            $sesi->sport = Cabor::BAWAAN;
            $sesi->save();
            $this->sesi[] = $sesi;
        }
    }

    private function simpanBerat(int $baris, Athlete $atlet): void
    {
        foreach (self::BERAT as $tes => $kolom) {
            $berat = $this->angka($this->biomotor, $kolom.$baris);

            if ($berat === null) {
                continue;
            }

            if ($atlet->height_cm === null) {
                $this->catatan[] = "{$kolom}{$baris}: berat {$atlet->code} tidak disimpan karena tinggi badannya kosong.";

                continue;
            }

            $tersimpan = Anthropometric::create([
                'test_session_id' => $this->sesi[$tes]->id,
                'athlete_id' => $atlet->id,
                'height_cm' => $atlet->height_cm,
                'weight_kg' => round($berat, 1),
            ]);
            $this->berat[$atlet->id][$tes] = (float) $tersimpan->weight_kg;
        }
    }

    private function simpanTunggal(int $baris, Athlete $atlet): void
    {
        foreach (self::TUNGGAL as $item => $perSisi) {
            [$min, $maks, $bulat] = IsianTes::batas($this->item($item));

            foreach ($perSisi as $sisi => $kolomTes) {
                foreach ($kolomTes as $tes => $kolom) {
                    $nilai = $this->angka($this->biomotor, $kolom.$baris);

                    if ($nilai === null) {
                        continue;
                    }

                    $nilai = round($nilai * (self::PENGALI[$item] ?? 1), 2);

                    if ($nilai < $min || $nilai > $maks || ($bulat && floor($nilai) !== $nilai)) {
                        $this->catatan[] = "{$kolom}{$baris}: {$item} {$atlet->code} di luar batas wajar, dilewati.";

                        continue;
                    }

                    $this->simpan($atlet, $tes, $item, $sisi, ['value' => (string) $nilai]);
                }
            }
        }
    }

    private function simpanRast(int $baris, Athlete $atlet): void
    {
        foreach (self::RAST as $tes => $kolomAwal) {
            $awal = XlsxBuku::indeksKolom($kolomAwal);
            $waktu = [];
            for ($i = 0; $i < 6; $i++) {
                $waktu[] = $this->angka($this->biomotor, XlsxBuku::kolom($awal + $i).$baris);
            }

            $kosong = count(array_filter($waktu, is_null(...)));

            if ($kosong === 6) {
                continue;
            }

            if ($kosong > 0) {
                $this->catatan[] = "{$kolomAwal}{$baris}: RAST {$atlet->code} tidak lengkap enam waktu, dilewati.";

                continue;
            }

            if (! isset($this->berat[$atlet->id][$tes])) {
                $this->catatan[] = "{$kolomAwal}{$baris}: waktu RAST {$atlet->code} tersimpan, dayanya menunggu berat badan.";
            }

            $this->simpan($atlet, $tes, 'RAST 6 × 35 m', '', ['times' => array_map(strval(...), $waktu)]);
        }
    }

    private function simpanBleep(int $baris, Athlete $atlet): void
    {
        foreach (self::BLEEP as $tes => $kolom) {
            $level = $this->angka($this->biomotor, $kolom.$baris);
            $shuttle = $this->angka($this->biomotor, XlsxBuku::kolom(XlsxBuku::indeksKolom($kolom) + 1).$baris);

            if ($level === null && $shuttle === null) {
                continue;
            }

            if ($level === null || $shuttle === null) {
                $this->catatan[] = "{$kolom}{$baris}: bleep test {$atlet->code} tidak lengkap, dilewati.";

                continue;
            }

            $this->simpan($atlet, $tes, 'Bleep test', '', ['level' => (string) $level, 'shuttle' => (string) $shuttle]);
        }
    }

    /**
     * Tabel 1RM di sisi kiri lembar "1 RM": satu tabel per atlet, rumus Epley
     * dengan beban dan repetisi di dalam rumusnya. Hanya baris 100% yang hasil
     * tes; baris 95% ke bawah adalah beban latihan. Lembar itu tidak bertanggal,
     * jadi hasilnya masuk ke tes terakhir (Ka Naufal, 26 Desember 2026: semua
     * disamakan sekitar Oktober).
     */
    private function simpanKekuatan(): void
    {
        $terpakai = [];
        $kanan = 0;
        $pasangan = $this->pasangan;

        for ($baris = 2; $baris <= 400; $baris++) {
            if ($this->kekuatan->nilai("AA{$baris}") === 1.0 && is_string($this->kekuatan->nilai("Y{$baris}"))) {
                $kanan++;
            }

            $selNama = 'I'.($baris - 1);
            $nama = $this->kekuatan->nilai($selNama);

            if ($this->kekuatan->nilai("I{$baris}") !== 1.0 || ! is_string($nama)) {
                continue;
            }

            $this->periksaGerakan($baris - 1);
            $atlet = isset($pasangan[$selNama]) ? $this->atletBerkode($pasangan[$selNama]) : $this->atletBernama($nama);
            unset($pasangan[$selNama]);

            if ($atlet === null) {
                $this->catatan[] = "1 RM {$selNama}: nama di tabel ini belum pasti milik siapa, ditahan. Pasangkan dengan --pasangkan={$selNama}:KODE.";

                continue;
            }

            if (isset($terpakai[$atlet->id])) {
                $this->catatan[] = "1 RM {$selNama}: {$atlet->code} sudah punya tabel di {$terpakai[$atlet->id]}, tabel ini dilewati.";

                continue;
            }

            $terpakai[$atlet->id] = $selNama;
            $this->simpanTabelKekuatan($baris, $atlet);
        }

        if ($pasangan !== []) {
            throw new RuntimeException('Tidak ada tabel 1RM di sel '.implode(', ', array_keys($pasangan)).'.');
        }

        if ($kanan > 0) {
            $this->catatan[] = "1 RM kolom Y: {$kanan} tabel sisi kanan (rumus Brzycki) tidak diimpor, menunggu kepastian apakah itu tes yang berbeda.";
        }
    }

    private function simpanTabelKekuatan(int $baris, Athlete $atlet): void
    {
        foreach (self::GERAKAN as $i => [, $item, $sisi]) {
            $ref = XlsxBuku::kolom(XlsxBuku::indeksKolom('J') + $i).$baris;

            if (preg_match('/^(\d+(?:\.\d+)?)\*\(1\+0\.0333\*(\d+)\)$/', (string) $this->kekuatan->rumus($ref), $m) === 1) {
                $this->simpan($atlet, self::JUMLAH_TES - 1, $item, $sisi, ['load' => $m[1], 'reps' => $m[2]]);
            } elseif (! in_array($this->kekuatan->nilai($ref), [null, 0.0], true)) {
                // Kosong atau nol berarti gerakan itu tidak dites.
                $this->catatan[] = "1 RM {$ref}: {$item} {$atlet->code} tanpa beban dan repetisi yang terbaca, dilewati.";
            }
        }
    }

    private function periksaGerakan(int $baris): void
    {
        foreach (self::GERAKAN as $i => [$judul]) {
            $ref = XlsxBuku::kolom(XlsxBuku::indeksKolom('J') + $i).$baris;

            if (! $this->sama($this->kekuatan->nilai($ref), $judul)) {
                throw new RuntimeException("Tata letak lembar 1 RM berbeda: sel {$ref} seharusnya berjudul \"{$judul}\". Tidak ada yang diimpor.");
            }
        }
    }

    /** Nama panggilan cocok bila semua katanya ada di nama lengkap tepat satu atlet. */
    private function atletBernama(string $panggilan): ?Athlete
    {
        $kata = fn (string $nama): array => preg_split('/[^\p{L}]+/u', mb_strtolower($nama), -1, PREG_SPLIT_NO_EMPTY);
        $dicari = $kata($panggilan);

        $cocok = array_filter($this->atlet, fn (Athlete $a) => $dicari !== [] && array_diff($dicari, $kata((string) $a->name)) === []);

        return count($cocok) === 1 ? reset($cocok) : null;
    }

    private function atletBerkode(string $kode): Athlete
    {
        foreach ($this->atlet as $atlet) {
            if ($atlet->code === $kode) {
                return $atlet;
            }
        }

        throw new RuntimeException("Kode atlet {$kode} pada --pasangkan tidak ada.");
    }

    /** @param  array<string, mixed>  $masukan */
    private function simpan(Athlete $atlet, int $tes, string $item, string $sisi, array $masukan): void
    {
        $butir = $this->item($item);
        $hitung = CalculatorFactory::for($butir->calc_type)->compute($masukan, $this->berat[$atlet->id][$tes] ?? null);

        // RAST tanpa berat boleh kosong (dihitung saat beratnya masuk); selain itu kosong berarti isiannya salah.
        if ($hitung['value'] === null && $butir->calc_type !== CalcType::Rast) {
            $this->catatan[] = "{$item} {$atlet->code} tes ".($tes + 1).' tidak bisa dihitung, dilewati.';

            return;
        }

        TestResult::create([
            'test_session_id' => $this->sesi[$tes]->id,
            'athlete_id' => $atlet->id,
            'test_item_id' => $butir->id,
            'side' => $sisi,
            'inputs' => $masukan,
            'value' => $hitung['value'] === null ? null : round($hitung['value'], 2),
            'extra' => $hitung['extra'] ?: null,
        ]);
        $this->hasil++;
    }

    private function item(string $nama): TestItem
    {
        return $this->item[$nama] ?? throw new RuntimeException("Item tes \"{$nama}\" belum ada. Jalankan dulu TestItemSeeder.");
    }

    /** Angka di satu sel. Koma desimal yang diketik sebagai teks ("5,62") ikut dibaca. */
    private function angka(XlsxPembacaLembar $lembar, string $ref): ?float
    {
        $isi = $lembar->nilai($ref);

        if (is_string($isi)) {
            $teks = str_replace(',', '.', trim($isi));

            if (! is_numeric($teks)) {
                $this->catatan[] = "{$ref}: berisi teks, bukan angka, dilewati.";

                return null;
            }

            return (float) $teks;
        }

        return $isi;
    }

    private function teks(string $ref): ?string
    {
        $isi = $this->biomotor->nilai($ref);

        return is_string($isi) && trim($isi) !== '' ? trim($isi) : null;
    }

    private function sama(float|string|null $isi, string $harapan): bool
    {
        return is_string($isi) && strcasecmp(trim((string) preg_replace('/\s+/', ' ', $isi)), $harapan) === 0;
    }
}
