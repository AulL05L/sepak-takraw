<?php

namespace App\Support\Laporan;

use App\Actions\Readiness\RecordReadinessEntry;
use App\Enums\Attendance;
use App\Models\Athlete;
use App\Models\AuditLog;
use App\Models\TestItem;
use App\Models\TestSession;
use App\Support\Benchmark\Persentase;
use App\Support\Cabor\Cabor;
use App\Support\Tests\Calculators\EpleyCalculator;
use App\Support\Tests\SesiTes;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Excel audit tim yang meniru workbook pelatih ("Biomotor PPLM Sepak Takraw"):
 * nama lembar, tata letak kolom, judul bertingkat, gaya, dan rumusnya sama,
 * supaya pelatih bisa memeriksa angka sistem dengan cara yang biasa ia pakai.
 *
 * Yang diisi sistem hanya MASUKAN (berat, hasil mentah tiap tes, waktu RAST,
 * level dan balikan bleep, beban dan repetisi 1RM, benchmark, kehadiran).
 * Semua angka turunan (IMT, kategori, daya RAST, VO2max, %Performance, %Overall,
 * peringkat, 1RM Epley, persentase beban) adalah RUMUS Excel yang dihitung
 * Excel sendiri. Bila hasil rumus berbeda dari layar aplikasi, di situlah
 * auditnya.
 *
 * Disesuaikan dengan sistem final, berbeda dari workbook asli di hal berikut:
 * - Kolom Name memakai nama lengkap atlet, atau kode bila nama belum diisi.
 * - Agility memakai T Test, bukan Y-Shaped Test (keputusan klien 21 Nov 2026).
 * - Test 1 sampai 4 = empat sesi tes terakhir di sistem; lembar Keterangan
 *   menulis sesi mana yang menjadi Test berapa.
 * - Rumus %Performance diberi IF supaya sel kosong tetap kosong, bukan 0% atau
 *   #DIV/0!, dan %Overall merata-ratakan SEMUA item tes yang sama di setiap
 *   baris (di workbook asli daftarnya berbeda-beda per baris). Kanan dan kiri
 *   dihitung sebagai satu item, sama dengan layar aplikasi (lihat Rerata).
 * - Vertical Jump Test 4 dibagi benchmark (di workbook asli dibagi Test 3).
 * - Peringkat memakai seluruh baris atlet, bukan baris 4 sampai 10 saja.
 * - Batas kategori IMT mengikuti sistem: TINGGI mulai 23,9.
 * - Epley ditulis beban x (1 + 0,0333 x rep), sama dengan perhitungan sistem.
 *
 * Setiap rumus juga membawa hasilnya, untuk pembaca yang tidak menghitung
 * (pratinjau di HP, Protected View). Excel tetap menghitung ulang saat dibuka.
 *
 * Tambahan di luar workbook asli: lembar Grafik Tim dan satu lembar per atlet
 * (lihat LembarGrafik).
 */
final class ExcelBiomotor
{
    public const LEMBAR = 'BMI & Biomotor';

    public const BARIS_AWAL = 4;

    public const TES = 4;

    /** Skala warna persen target: merah 50% ke bawah, kuning 75%, hijau 100% ke atas. */
    public const TITIK_PERSEN = [0.5, 0.75, 1];

    private const KEPALA = ['tebal' => true, 'rata' => 'center', 'bungkus' => true, 'garis' => true];

    private const KEPALA_TIPIS = ['rata' => 'center', 'bungkus' => true, 'garis' => true];

    private const SEL = ['rata' => 'center', 'garis' => true];

    private const BENCH = ['rata' => 'center', 'garis' => true, 'isi' => 'FFFFFF00'];

    private const PERSEN = ['rata' => 'center', 'garis' => true, 'format' => '0%'];

    /** Item biasa: [kolom awal, judul kelompok, judul item, nama item di sistem, tinggi baik]. */
    private const ITEM = [
        ['T', 'Flexibility', 'Sit and reach', 'Sit and reach', true],
        ['AT', 'Leg Power', 'Vertical Jump', 'Vertical jump', true],
        ['BC', 'Speed', 'Sprint 20 Meters', 'Sprint 20 m', false],
        ['BL', 'Agility', 'T Test', 'T Test', false],
        ['BU', 'Muscle Endurance', 'Push Up 1 Minute', 'Push up 1 menit', true],
        ['CD', 'Muscle Endurance', 'Sit Up 2 Minutes', 'Sit up 2 menit', true],
    ];

    /** Item kanan-kiri: [kolom awal, judul kelompok, judul sub, nama item di sistem]. */
    private const BILATERAL = [
        ['AC', 'Balance', '1 Leg Balance', '1 Leg Balance'],
        ['CM', 'Muscle Endurance', '1 Leg Squat 1 Minutes', '1 Leg Squat 1 menit'],
    ];

    /** @var array<string, TestItem> */
    private array $item;

    /** @var list<TestSession> */
    private array $sesi;

    /** @var Collection<int, Athlete> */
    private Collection $atlet;

    /** @var array<int, array<int, array<string, array<string, mixed>>>> atlet => sesi => "item|sisi" => baris */
    private array $hasil = [];

    /** @var array<int, array<int, array{tinggi: int, berat: float}>> */
    private array $ukur = [];

    /** @var array<int, array{baris: int, tes: ?int}> */
    private array $satuRm = [];

    public function buat(): XlsxBuku
    {
        $this->muat();
        $buku = new XlsxBuku;
        $this->lembarBiomotor($buku->lembar(self::LEMBAR));
        $this->lembar1rm($buku->lembar('1 RM'));

        // Tab Grafik Tim dan Keterangan di depan; isinya mengambil dari lembar atlet, jadi ditulis sesudahnya.
        [$tim, $keterangan] = [$buku->lembar('Grafik Tim'), $buku->lembar('Keterangan')];
        $grafik = new LembarGrafik($buku, $this->atlet, $this->sesi, $this->satuRm);
        $grafik->perAtlet();
        $grafik->tim($tim);
        $this->lembarKeterangan($keterangan);

        return $buku;
    }

    private function muat(): void
    {
        $this->atlet = Cabor::terapkan(Athlete::query())->where('is_active', true)->orderBy('code')->get();
        $this->item = TestItem::query()->untukCabor(Cabor::aktif())->get()->keyBy('name')->all();
        $this->sesi = Cabor::terapkan(TestSession::query())->orderByDesc('test_date')->orderByDesc('id')->limit(self::TES)->get()->reverse()->values()->all();

        $idSesi = array_map(fn ($s) => $s->id, $this->sesi);
        if ($idSesi === []) {
            return;
        }

        foreach (DB::table('test_results')->whereIn('test_session_id', $idSesi)->whereIn('athlete_id', $this->atlet->modelKeys())
            ->get(['athlete_id', 'test_session_id', 'test_item_id', 'side', 'inputs', 'value']) as $r) {
            $this->hasil[$r->athlete_id][$r->test_session_id][$r->test_item_id.'|'.$r->side] = [
                'nilai' => $r->value === null ? null : (float) $r->value,
                'masukan' => json_decode((string) $r->inputs, true) ?: [],
            ];
        }

        foreach (DB::table('anthropometrics')->whereIn('test_session_id', $idSesi)->whereIn('athlete_id', $this->atlet->modelKeys())
            ->get(['athlete_id', 'test_session_id', 'height_cm', 'weight_kg']) as $u) {
            $this->ukur[$u->athlete_id][$u->test_session_id] = ['tinggi' => (int) $u->height_cm, 'berat' => (float) $u->weight_kg];
        }
    }

    /** @return array<string, mixed>|null */
    private function baris(Athlete $a, int $t, string $namaItem, string $sisi = ''): ?array
    {
        $item = $this->item[$namaItem] ?? null;
        $sesi = $this->sesi[$t] ?? null;
        if ($item === null || $sesi === null) {
            return null;
        }

        return $this->hasil[$a->id][$sesi->id][$item->id.'|'.$sisi] ?? null;
    }

    private function bench(Athlete $a, string $namaItem): ?float
    {
        $item = $this->item[$namaItem] ?? null;

        return $item === null ? null : Persentase::benchmark($item, $a->gender);
    }

    private static function k(string $awal, int $geser): string
    {
        return XlsxBuku::kolom(XlsxBuku::indeksKolom($awal) + $geser);
    }

    // ------------------------------------------------------------------
    // Lembar BMI & Biomotor
    // ------------------------------------------------------------------

    private function lembarBiomotor(XlsxLembar $l): void
    {
        $akhir = self::BARIS_AWAL + max($this->atlet->count(), 1) - 1;

        // --- Judul kolom profil ---
        foreach (['A' => '', 'B' => 'Name', 'C' => 'L/P', 'D' => 'Tanggal lahir', 'E' => 'Usia', 'F' => 'Position', 'G' => 'Height (cm)'] as $k => $j) {
            $l->gabung($k.'1:'.$k.'3', $j, self::KEPALA);
        }
        $l->gabung('H1:K2', 'Weight (kg)', self::KEPALA)->gabung('L1:O2', 'Body Mass Index', self::KEPALA);
        foreach (['P', 'Q', 'R', 'S'] as $n => $k) {
            $l->gabung($k.'1:'.$k.'3', 'Category '.($n + 1), self::KEPALA);
        }
        for ($t = 0; $t < self::TES; $t++) {
            $l->isi(self::k('H', $t).'3', 'Test '.($t + 1), self::KEPALA_TIPIS);
            $l->isi(self::k('L', $t).'3', 'Test '.($t + 1), self::KEPALA_TIPIS);
        }

        // --- Item biasa ---
        foreach (self::ITEM as [$awal, $kelompok, $judul]) {
            $l->gabung($awal.'1:'.self::k($awal, 8).'1', $kelompok, self::KEPALA);
            $l->gabung($awal.'2:'.self::k($awal, 3).'2', $judul, self::KEPALA_TIPIS);
            $l->gabung(self::k($awal, 4).'2:'.self::k($awal, 4).'3', 'Benchmark', self::BENCH + ['bungkus' => true]);
            $l->gabung(self::k($awal, 5).'2:'.self::k($awal, 8).'2', '%Performance', self::KEPALA);
            for ($t = 0; $t < self::TES; $t++) {
                $l->isi(self::k($awal, $t).'3', 'Test '.($t + 1), self::KEPALA_TIPIS);
                $l->isi(self::k($awal, 5 + $t).'3', 'Test '.($t + 1), self::KEPALA_TIPIS);
            }
        }

        // --- Item kanan-kiri ---
        foreach (self::BILATERAL as [$awal, $kelompok, $judul]) {
            $l->gabung($awal.'1:'.self::k($awal, 16).'1', $kelompok, self::KEPALA);
            for ($t = 0; $t < self::TES; $t++) {
                $l->gabung(self::k($awal, 2 * $t).'2:'.self::k($awal, 2 * $t + 1).'2', 'Test '.($t + 1), self::KEPALA_TIPIS);
                $l->isi(self::k($awal, 2 * $t).'3', $judul.' R', self::KEPALA_TIPIS);
                $l->isi(self::k($awal, 2 * $t + 1).'3', $judul.' L', self::KEPALA_TIPIS);
                $l->isi(self::k($awal, 9 + 2 * $t).'3', 'Test '.($t + 1)."\nR", self::KEPALA_TIPIS);
                $l->isi(self::k($awal, 10 + 2 * $t).'3', 'Test '.($t + 1)."\nL", self::KEPALA_TIPIS);
            }
            $l->gabung(self::k($awal, 8).'2:'.self::k($awal, 8).'3', 'Benchmark', self::BENCH + ['bungkus' => true]);
            $l->gabung(self::k($awal, 9).'2:'.self::k($awal, 16).'2', '%Performance', self::KEPALA);
        }

        // --- RAST: empat blok 18 kolom (DD sampai FW) ---
        $l->gabung('DD1:FW1', 'Anerobic Endurance', self::KEPALA);
        for ($t = 0; $t < self::TES; $t++) {
            $a = self::k('DD', 18 * $t);
            $l->gabung($a.'2:'.self::k($a, 5).'2', 'RAST (Test '.($t + 1).')', self::KEPALA_TIPIS);
            $l->gabung(self::k($a, 6).'2:'.self::k($a, 11).'2', 'Power From RAST TEST', self::KEPALA_TIPIS);
            for ($i = 0; $i < 6; $i++) {
                $l->isi(self::k($a, $i).'3', 'TIME '.($i + 1), self::KEPALA_TIPIS);
                $l->isi(self::k($a, 6 + $i).'3', $i + 1, self::KEPALA_TIPIS);
            }
            foreach (['Maximum Power', 'Minimum Power', 'Average Power', 'Fatigue Index'] as $n => $j) {
                $l->gabung(self::k($a, 12 + $n).'2:'.self::k($a, 12 + $n).'3', $j, self::KEPALA_TIPIS);
            }
            $l->gabung(self::k($a, 16).'2:'.self::k($a, 16).'3', 'Benchmark', self::BENCH + ['bungkus' => true]);
            $l->gabung(self::k($a, 17).'2:'.self::k($a, 17).'3', '%Performance', self::KEPALA);
        }

        // --- Bleep: FX sampai GN ---
        $l->gabung('FX1:GN1', 'Aerobic Endurance', self::KEPALA);
        for ($t = 0; $t < self::TES; $t++) {
            $a = self::k('FX', 3 * $t);
            $l->gabung($a.'2:'.self::k($a, 2).'2', 'Bleep Test (Test '.($t + 1).')', self::KEPALA_TIPIS);
            foreach (['Level', 'Shuttle', 'VO2Max'] as $n => $j) {
                $l->isi(self::k($a, $n).'3', $j, self::KEPALA_TIPIS);
            }
            $l->isi(self::k('GK', $t).'3', 'Test '.($t + 1), self::KEPALA_TIPIS);
            $l->isi(self::k('GO', $t).'3', 'Test '.($t + 1), self::KEPALA_TIPIS);
            $l->isi(self::k('GT', $t).'3', 'tes '.($t + 1), self::KEPALA_TIPIS);
        }
        $l->gabung('GJ2:GJ3', 'Benchmark', self::BENCH + ['bungkus' => true])->gabung('GK2:GN2', '%Performance', self::KEPALA);
        $l->gabung('GO1:GR2', '%Overall Performance', self::KEPALA)->gabung('GS1:GS3', 'Foto', self::KEPALA);
        $l->gabung('GT2:GW2', 'Peringkat', self::KEPALA_TIPIS);

        // --- Absensi: tiga bulan rinci dan enam bulan persentase ---
        $bulan = $this->bulanAbsensi(6);
        $l->gabung('GY1:HN1', 'Absensi', self::KEPALA)->gabung('GY2:GY3', 'NAMA ATLET', self::KEPALA);
        foreach (array_slice($bulan, -3) as $n => $b) {
            $a = self::k('GZ', 5 * $n);
            foreach (['SAKIT', 'IZIN', 'ALFA', 'HADIR', 'PERSENTASE KEHADIRAN'] as $i => $j) {
                $l->isi(self::k($a, $i).'2', $j, self::KEPALA);
                $l->isi(self::k($a, $i).'3', mb_strtoupper($b->translatedFormat('F Y')), self::KEPALA_TIPIS);
            }
        }
        foreach ($bulan as $n => $b) {
            $l->isi(self::k('HO', $n).'2', 'KEHADIRAN', self::KEPALA_TIPIS);
            $l->isi(self::k('HO', $n).'3', mb_strtoupper($b->translatedFormat('F')), self::KEPALA_TIPIS);
        }

        $l->tinggi(2, 58)->tinggi(3, 43.5);
        foreach (['A' => 4, 'B' => 12, 'C' => 4, 'D' => 12, 'E' => 5, 'F' => 9, 'G' => 8, 'GY' => 12] as $k => $w) {
            $l->lebar($k, $w);
        }
        $l->bekukan('C4');

        $absensi = $this->absensi($bulan);

        // --- Satu baris per atlet ---
        foreach ($this->atlet->values() as $n => $a) {
            $r = self::BARIS_AWAL + $n;
            $this->barisAtlet($l, $a, $r, $absensi[$a->id] ?? []);
        }

        // --- Peringkat, setelah %Overall semua atlet terisi ---
        for ($t = 0; $t < self::TES; $t++) {
            $o = self::k('GO', $t);
            $kolom = '$'.$o.'$'.self::BARIS_AWAL.':$'.$o.'$'.$akhir;
            $semua = array_filter(array_map(fn ($r) => $l->nilai($o.$r), range(self::BARIS_AWAL, $akhir)), 'is_numeric');
            foreach ($this->atlet->values() as $n => $a) {
                $r = self::BARIS_AWAL + $n;
                $nilai = $l->nilai($o.$r);
                $l->rumus(self::k('GT', $t).$r, "=IF({$o}{$r}=\"\",\"\",RANK({$o}{$r},{$kolom},0))", ['tebal' => true, 'rata' => 'center', 'garis' => true, 'isi' => 'FFDDEBF7'],
                    $nilai === '' ? '' : 1 + count(array_filter($semua, fn ($v) => $v > $nilai)));
            }
        }

        // --- Skala warna seperti workbook asli ---
        $persen = ['Y', 'AL', 'AY', 'BH', 'BQ', 'BZ', 'CI', 'CV'];
        foreach ($persen as $awal) {
            $lebar = in_array($awal, ['AL', 'CV'], true) ? 7 : 3;
            $l->skalaWarna($awal.self::BARIS_AWAL.':'.self::k($awal, $lebar).$akhir);
        }
        for ($t = 0; $t < self::TES; $t++) {
            $l->skalaWarna(self::k('DU', 18 * $t).self::BARIS_AWAL.':'.self::k('DU', 18 * $t).$akhir);
        }
        $l->skalaWarna('GK'.self::BARIS_AWAL.':GR'.$akhir);
    }

    private function barisAtlet(XlsxLembar $l, Athlete $a, int $r, array $absen): void
    {
        $ukur = fn (int $t) => isset($this->sesi[$t]) ? ($this->ukur[$a->id][$this->sesi[$t]->id] ?? null) : null;
        $tinggi = null;
        for ($t = self::TES - 1; $t >= 0 && $tinggi === null; $t--) {
            $tinggi = $ukur($t)['tinggi'] ?? null;
        }

        $l->isi('A'.$r, $r - self::BARIS_AWAL + 1, self::SEL);
        $l->isi('B'.$r, $a->label, ['garis' => true]);
        $l->isi('C'.$r, $a->gender, self::SEL);
        $l->isi('D'.$r, $a->birth_date === null ? null : self::tanggalExcel($a->birth_date), self::SEL + ['format' => 'd mmmm yyyy']);
        $l->rumus('E'.$r, "=IF(D{$r}=\"\",\"\",DATEDIF(D{$r},TODAY(),\"y\"))", self::SEL, $a->ageOn(today()) ?? '');
        $l->isi('F'.$r, $a->position ? ucfirst($a->position) : null, self::SEL);
        $l->isi('G'.$r, $tinggi ?? $a->height_cm, self::SEL);

        for ($t = 0; $t < self::TES; $t++) {
            $h = self::k('H', $t);
            $bmi = self::k('L', $t);
            $l->isi($h.$r, $ukur($t)['berat'] ?? null, self::SEL);
            [$kg, $cm] = [$l->nilai($h.$r), $l->nilai('G'.$r)];
            $imt = $kg === null || $cm === null ? '' : $kg / (($cm / 100) ** 2);
            $l->rumus($bmi.$r, "=IF(OR({$h}{$r}=\"\",\$G{$r}=\"\"),\"\",{$h}{$r}/((\$G{$r}/100)*(\$G{$r}/100)))", self::SEL + ['format' => '0.0'], $imt);
            $l->rumus(self::k('P', $t).$r, "=IF({$bmi}{$r}=\"\",\"\",IF({$bmi}{$r}<18.7,\"RENDAH\",IF({$bmi}{$r}>=23.9,\"TINGGI\",\"NORMAL\")))",
                self::SEL + ['tebal' => true], $imt === '' ? '' : ($imt < 18.7 ? 'RENDAH' : ($imt >= 23.9 ? 'TINGGI' : 'NORMAL')));
        }

        // Sel persen per tes: item biasa, dan item kanan-kiri sebagai pasangan.
        $persenTes = array_fill(0, self::TES, []);
        $persenSisi = array_fill(0, self::TES, []);
        $bagi = function (string $atas, string $bawah) use ($l): float|string {
            [$x, $y] = [$l->nilai($atas), $l->nilai($bawah)];

            return is_numeric($x) && is_numeric($y) && (float) $y !== 0.0 ? $x / $y : '';
        };

        foreach (self::ITEM as [$awal, , , $nama, $tinggiBaik]) {
            $b = self::k($awal, 4);
            $l->isi($b.$r, $this->bench($a, $nama), self::BENCH);
            for ($t = 0; $t < self::TES; $t++) {
                $v = self::k($awal, $t);
                $p = self::k($awal, 5 + $t);
                $l->isi($v.$r, $this->baris($a, $t, $nama)['nilai'] ?? null, self::SEL);
                $rumus = $tinggiBaik ? "{$v}{$r}/\${$b}{$r}" : "\${$b}{$r}/{$v}{$r}";
                $l->rumus($p.$r, "=IF(OR({$v}{$r}=\"\",\${$b}{$r}=\"\"),\"\",{$rumus})", self::PERSEN,
                    $tinggiBaik ? $bagi($v.$r, $b.$r) : $bagi($b.$r, $v.$r));
                $persenTes[$t][] = $p.$r;
            }
        }

        foreach (self::BILATERAL as [$awal, , , $nama]) {
            $b = self::k($awal, 8);
            $l->isi($b.$r, $this->bench($a, $nama), self::BENCH);
            for ($t = 0; $t < self::TES; $t++) {
                foreach (['kanan' => 0, 'kiri' => 1] as $sisi => $geser) {
                    $v = self::k($awal, 2 * $t + $geser);
                    $p = self::k($awal, 9 + 2 * $t + $geser);
                    $l->isi($v.$r, $this->baris($a, $t, $nama, $sisi)['nilai'] ?? null, self::SEL);
                    $l->rumus($p.$r, "=IF(OR({$v}{$r}=\"\",\${$b}{$r}=\"\"),\"\",{$v}{$r}/\${$b}{$r})", self::PERSEN, $bagi($v.$r, $b.$r));
                    $persenSisi[$t][$nama][] = $p.$r;
                }
            }
        }

        // RAST: daya tiap sprint = berat sesi itu x 35 x 35 / waktu^3.
        for ($t = 0; $t < self::TES; $t++) {
            $a0 = self::k('DD', 18 * $t);
            $berat = self::k('H', $t);
            $waktu = $this->baris($a, $t, 'RAST 6 × 35 m')['masukan']['times'] ?? [];
            $sel = [];
            $daya = [];
            $kg = $l->nilai($berat.$r);
            for ($i = 0; $i < 6; $i++) {
                $w = self::k($a0, $i);
                $d = self::k($a0, 6 + $i);
                $l->isi($w.$r, isset($waktu[$i]) ? (float) $waktu[$i] : null, self::SEL + ['format' => '0.00']);
                $l->rumus($d.$r, "=IF(OR({$w}{$r}=\"\",\${$berat}{$r}=\"\"),\"\",\${$berat}{$r}*35*35/({$w}{$r}*{$w}{$r}*{$w}{$r}))", self::SEL + ['format' => '0'],
                    $kg === null || empty($waktu[$i]) ? '' : $daya[] = $kg * 35 * 35 / ((float) $waktu[$i]) ** 3);
                $sel[] = $w.$r;
            }
            $dari = self::k($a0, 6).$r.':'.self::k($a0, 11).$r;
            [$mx, $mn, $av, $fi, $bn, $pr] = array_map(fn ($g) => self::k($a0, $g).$r, [12, 13, 14, 15, 16, 17]);
            $l->rumus($mx, "=IF(COUNT({$dari})=0,\"\",MAX({$dari}))", self::SEL + ['format' => '0'], $daya === [] ? '' : max($daya));
            $l->rumus($mn, "=IF(COUNT({$dari})=0,\"\",MIN({$dari}))", self::SEL + ['format' => '0'], $daya === [] ? '' : min($daya));
            $l->rumus($av, "=IF(COUNT({$dari})=0,\"\",AVERAGE({$dari}))", self::SEL + ['format' => '0'], $daya === [] ? '' : array_sum($daya) / count($daya));
            $l->rumus($fi, "=IF(COUNT({$dari})=0,\"\",({$mx}-{$mn})/(".implode('+', $sel).'))', self::SEL + ['format' => '0.000'],
                $daya === [] ? '' : (max($daya) - min($daya)) / array_sum(array_map('floatval', $waktu)));
            $l->isi($bn, $this->bench($a, 'RAST 6 × 35 m'), self::BENCH);
            $l->rumus($pr, "=IF(OR({$av}=\"\",{$bn}=\"\"),\"\",{$av}/{$bn})", self::PERSEN, $bagi($av, $bn));
            $persenTes[$t][] = $pr;
        }

        // Bleep: VO2max = 3,46 x (Level + Shuttle / (Level x 0,4325 + 7,0048)) + 12,2.
        $l->isi('GJ'.$r, $this->bench($a, 'Bleep test'), self::BENCH);
        for ($t = 0; $t < self::TES; $t++) {
            $a0 = self::k('FX', 3 * $t);
            $masukan = $this->baris($a, $t, 'Bleep test')['masukan'] ?? [];
            $vo2 = isset($masukan['level'], $masukan['shuttle'])
                ? 3.46 * ($masukan['level'] + $masukan['shuttle'] / ($masukan['level'] * 0.4325 + 7.0048)) + 12.2 : '';
            [$lv, $sh, $vo] = [self::k($a0, 0).$r, self::k($a0, 1).$r, self::k($a0, 2).$r];
            $l->isi($lv, isset($masukan['level']) ? (float) $masukan['level'] : null, self::SEL);
            $l->isi($sh, isset($masukan['shuttle']) ? (float) $masukan['shuttle'] : null, self::SEL);
            $l->rumus($vo, "=IF(OR({$lv}=\"\",{$sh}=\"\"),\"\",3.46*({$lv}+{$sh}/({$lv}*0.4325+7.0048))+12.2)", self::SEL + ['format' => '0.00', 'isi' => 'FFFFE699'], $vo2);
            $p = self::k('GK', $t).$r;
            $l->rumus($p, "=IF(OR({$vo}=\"\",\$GJ{$r}=\"\"),\"\",{$vo}/\$GJ{$r})", self::PERSEN, $bagi($vo, 'GJ'.$r));
            $persenTes[$t][] = $p;
        }

        // %Overall; peringkatnya ditulis setelah semua baris terisi.
        for ($t = 0; $t < self::TES; $t++) {
            Rerata::tulis($l, self::k('GO', $t).$r, $persenTes[$t], array_values($persenSisi[$t]), self::PERSEN);
        }
        $l->isi('GS'.$r, null, ['garis' => true]);

        // Absensi.
        $l->isi('GY'.$r, $a->label, ['garis' => true]);
        $tiga = array_slice($absen, -3, 3, true);
        $n = 0;
        foreach ($tiga as $hitung) {
            $a0 = self::k('GZ', 5 * $n++);
            foreach (['sakit', 'izin', 'alfa', 'hadir'] as $i => $kunci) {
                $l->isi(self::k($a0, $i).$r, $hitung[$kunci], self::SEL);
            }
            $s = self::k($a0, 0).$r.':'.self::k($a0, 3).$r;
            $l->rumus(self::k($a0, 4).$r, "=IF(SUM({$s})=0,\"\",".self::k($a0, 3).$r."/SUM({$s}))", self::PERSEN,
                array_sum($hitung) === 0 ? '' : $hitung['hadir'] / array_sum($hitung));
        }
        $n = 0;
        foreach ($absen as $hitung) {
            $total = array_sum($hitung);
            $l->isi(self::k('HO', $n++).$r, $total === 0 ? null : $hitung['hadir'] / $total, self::PERSEN);
        }
    }

    /** @return list<Carbon> bulan pertama tiap bulan, tertua lebih dulu */
    private function bulanAbsensi(int $jumlah): array
    {
        $kini = RecordReadinessEntry::hariIni()->copy()->startOfMonth();
        $bulan = [];
        for ($i = $jumlah - 1; $i >= 0; $i--) {
            $bulan[] = $kini->copy()->subMonthsNoOverflow($i);
        }

        return $bulan;
    }

    /**
     * @param  list<Carbon>  $bulan
     * @return array<int, array<string, array{sakit: int, izin: int, alfa: int, hadir: int}>>
     */
    private function absensi(array $bulan): array
    {
        $kosong = ['sakit' => 0, 'izin' => 0, 'alfa' => 0, 'hadir' => 0];
        $hasil = [];
        foreach ($this->atlet as $a) {
            foreach ($bulan as $b) {
                $hasil[$a->id][$b->format('Y-m')] = $kosong;
            }
        }

        $baris = DB::table('session_participations as p')
            ->join('training_sessions as s', 's.id', '=', 'p.training_session_id')
            ->whereIn('p.athlete_id', $this->atlet->modelKeys())
            ->whereDate('s.session_date', '>=', $bulan[0]->toDateString())
            ->get(['p.athlete_id', 'p.attendance', 's.session_date']);

        foreach ($baris as $b) {
            $kunci = substr((string) $b->session_date, 0, 7);
            $jenis = Attendance::from($b->attendance)->value;
            if (isset($hasil[$b->athlete_id][$kunci][$jenis])) {
                $hasil[$b->athlete_id][$kunci][$jenis]++;
            }
        }

        return $hasil;
    }

    // ------------------------------------------------------------------
    // Lembar 1 RM: profil di atas, lalu satu blok Epley per atlet.
    // ------------------------------------------------------------------

    private function lembar1rm(XlsxLembar $l): void
    {
        $gerakan = [
            ['J', 'Squat', '1RM Squat', ''], ['K', 'Deadlift', '1RM Deadlift', ''], ['L', 'Hip Thrust', '1RM Hip Thrust', ''],
            ['M', "Leg Extension\nR", '1RM Leg Extension', 'kanan'], ['N', "Leg Extension\nL", '1RM Leg Extension', 'kiri'],
            ['O', 'Leg Curl', '1RM Leg Curl', ''], ['P', 'Bench press', '1RM Bench Press', ''], ['Q', 'Lat Pull Down', '1RM Lat Pull Down', ''],
        ];

        foreach (['A' => 'Name', 'B' => 'L/P', 'C' => 'Tanggal lahir', 'D' => 'Usia', 'E' => 'Position', 'F' => 'Height (cm)', 'G' => 'Weight (kg)'] as $k => $j) {
            $l->gabung($k.'1:'.$k.'3', $j, self::KEPALA);
        }
        $l->gabung('I2:Q2', '1 RM (Epley: beban x (1 + 0,0333 x repetisi))', self::KEPALA + ['isi' => 'FFFFFF00']);
        foreach (['A' => 12, 'C' => 12, 'I' => 12, 'J' => 9, 'K' => 9, 'L' => 10, 'M' => 10, 'N' => 10, 'O' => 9, 'P' => 10, 'Q' => 10] as $k => $w) {
            $l->lebar($k, $w);
        }

        $r = 4;
        $blok = 4 + $this->atlet->count() + 1;
        foreach ($this->atlet as $a) {
            // Profil di baris atas.
            $tes = $this->sesiTerakhirDengan($a, array_column($gerakan, 2));
            $this->satuRm[$a->id] = ['baris' => $blok + 1, 'tes' => $tes];
            $ukur = $tes === null ? null : ($this->ukur[$a->id][$this->sesi[$tes]->id] ?? null);
            $l->isi('A'.$r, $a->label, ['garis' => true]);
            $l->isi('B'.$r, $a->gender, self::SEL);
            $l->isi('C'.$r, $a->birth_date === null ? null : self::tanggalExcel($a->birth_date), self::SEL + ['format' => 'd mmmm yyyy']);
            $l->rumus('D'.$r, "=IF(C{$r}=\"\",\"\",DATEDIF(C{$r},TODAY(),\"y\"))", self::SEL, $a->ageOn(today()) ?? '');
            $l->isi('E'.$r, $a->position ? ucfirst($a->position) : null, self::SEL);
            $l->isi('F'.$r, $ukur['tinggi'] ?? $a->height_cm, self::SEL);
            $l->isi('G'.$r, $ukur['berat'] ?? null, self::SEL);
            $r++;

            // Blok Epley: judul, baris 1RM (100%), lalu 95% sampai 40%.
            $l->gabung('I'.($blok - 1).':Q'.($blok - 1), '1 RM '.($tes === null ? '' : '· '.$this->sesi[$tes]->label), ['tebal' => true]);
            $l->isi('I'.$blok, $a->label, self::KEPALA);
            foreach ($gerakan as [$k, $judul]) {
                $l->isi($k.$blok, $judul, self::KEPALA_TIPIS);
            }
            $l->isi('I'.($blok + 1), 1, self::PERSEN + ['tebal' => true]);
            foreach ($gerakan as [$k, , $nama, $sisi]) {
                $m = $tes === null ? [] : ($this->baris($a, $tes, $nama, $sisi)['masukan'] ?? []);
                if (isset($m['load'], $m['reps'])) {
                    $l->rumus($k.($blok + 1), '='.self::angkaRumus((float) $m['load']).'*(1+'.EpleyCalculator::KONSTANTA.'*'.self::angkaRumus((float) $m['reps']).')', self::SEL + ['format' => '0.0', 'tebal' => true],
                        $m['load'] * (1 + EpleyCalculator::KONSTANTA * $m['reps']));
                } else {
                    $l->isi($k.($blok + 1), null, self::SEL);
                }
            }
            for ($i = 1; $i <= 12; $i++) {
                $baris = $blok + 1 + $i;
                $l->isi('I'.$baris, round(1 - 0.05 * $i, 2), self::PERSEN);
                foreach ($gerakan as [$k]) {
                    $l->rumus($k.$baris, "=IF({$k}".($blok + 1)."=\"\",\"\",{$k}\$".($blok + 1)."*\$I{$baris})", self::SEL + ['format' => '0.0'],
                        $l->nilai($k.($blok + 1)) === null ? '' : $l->nilai($k.($blok + 1)) * round(1 - 0.05 * $i, 2));
                }
            }
            $blok += 16;
        }
    }

    /** @param  list<string>  $namaItem */
    private function sesiTerakhirDengan(Athlete $a, array $namaItem): ?int
    {
        for ($t = self::TES - 1; $t >= 0; $t--) {
            foreach ($namaItem as $nama) {
                foreach (['', 'kanan', 'kiri'] as $sisi) {
                    if ($this->baris($a, $t, $nama, $sisi) !== null) {
                        return $t;
                    }
                }
            }
        }

        return null;
    }

    // ------------------------------------------------------------------
    // Lembar Keterangan
    // ------------------------------------------------------------------

    private function lembarKeterangan(XlsxLembar $l): void
    {
        $l->lebar('A', 22)->lebar('B', 70);
        $l->isi('A1', 'Excel audit PeakLab · PPLM DKI Jakarta', ['tebal' => true, 'ukuran' => 14]);
        $l->isi('A2', 'Dibuat '.RecordReadinessEntry::hariIni()->translatedFormat('j F Y').' dari data aplikasi. '
            // Data hasil impor workbook klien adalah data asli, jadi tidak boleh disebut contoh.
            .(AuditLog::query()->where('action', 'tes.impor_takraw')->exists() ? 'Hasil tes dari workbook pelatih.' : 'Versi uji coba: data contoh.'));
        $r = 4;
        $l->isi('A'.$r, 'Test', self::KEPALA)->isi('B'.$r, 'Sesi tes di sistem', self::KEPALA);
        foreach ($this->sesi as $t => $s) {
            $r++;
            $l->isi('A'.$r, 'Test '.($t + 1), self::SEL)->isi('B'.$r, SesiTes::lengkap($s, 'j F Y'), ['garis' => true]);
        }
        $r += 2;
        foreach ([
            'Yang diisi sistem: berat, hasil mentah tiap tes, waktu RAST, level dan balikan bleep, beban dan repetisi 1RM, benchmark, dan kehadiran.',
            'Yang dihitung Excel (rumus): IMT, kategori IMT, daya RAST, VO2max, %Performance, %Overall, peringkat, 1RM Epley, dan persentase beban.',
            'Bila hasil rumus berbeda dari layar aplikasi, laporkan barisnya ke pengembang.',
            'Grafik Tim dan lembar per atlet mengambil angkanya dari lembar BMI & Biomotor dan 1 RM. Ubah angka di sana, grafiknya ikut berubah.',
            '%Overall merata-ratakan semua item yang ada hasilnya. Kanan dan kiri dihitung sebagai satu item, sama dengan layar aplikasi.',
            ...$this->itemDiLuarLembar(),
            'Kolom Name berisi nama lengkap atlet; bila belum diisi, berisi kode atlet.',
            'Agility memakai T Test (target putra 10 detik, putri 11 detik), menggantikan Y-Shaped Test.',
            '%Performance item yang makin kecil makin baik (sprint, T Test) dihitung benchmark / hasil, sehingga persen lebih besar selalu lebih baik.',
            'Kategori IMT: RENDAH di bawah 18,7; NORMAL 18,7 sampai di bawah 23,9; TINGGI mulai 23,9.',
        ] as $n => $teks) {
            $l->isi('A'.$r, $n === 0 ? 'Catatan' : '', ['tebal' => true])->isi('B'.$r, $teks, ['bungkus' => true, 'tegak' => 'top']);
            $r++;
        }
    }

    /** @return list<string> catatan bila cabor ini punya item yang tidak ada kolomnya di workbook pelatih */
    private function itemDiLuarLembar(): array
    {
        $ada = [...array_column(self::ITEM, 3), ...array_column(self::BILATERAL, 3), 'RAST 6 × 35 m', 'Bleep test'];
        $sisa = array_filter($this->item, fn (TestItem $i) => $i->is_active && $i->biomotor !== 'Strength' && ! in_array($i->name, $ada, true));

        return $sisa === [] ? [] : ['Item yang belum ada kolomnya di Excel ini, jadi rata-ratanya bisa berbeda dari layar: '
            .implode(', ', array_keys($sisa)).'.'];
    }

    private static function tanggalExcel(\DateTimeInterface $t): int
    {
        return (int) round((Carbon::instance($t)->startOfDay()->getTimestamp() - Carbon::create(1899, 12, 30, 0, 0, 0, 'UTC')->getTimestamp()) / 86400);
    }

    private static function angkaRumus(float $n): string
    {
        return rtrim(rtrim(number_format($n, 4, '.', ''), '0'), '.');
    }
}
