<?php

namespace Tests\Feature\Laporan;

use App\Models\Anthropometric;
use App\Models\Athlete;
use App\Models\AuditLog;
use App\Models\TestItem;
use App\Models\TestResult;
use App\Models\TestSession;
use App\Support\Benchmark\DasborHasilTes;
use App\Support\Impor\XlsxPembaca;
use App\Support\Impor\XlsxPembacaLembar;
use App\Support\Laporan\ExcelBiomotor;
use App\Support\Laporan\LaporanTim;
use App\Support\Tests\CalculatorFactory;
use Database\Seeders\TestItemBenchmarkSeeder;
use Database\Seeders\TestItemSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use ZipArchive;

/**
 * Lembar per atlet dan lembar Grafik Tim di Excel Biomotor. Nama dan angkanya
 * karangan. Angka di lembar grafik harus sama dengan layar aplikasi.
 */
class ExcelGrafikTest extends TestCase
{
    use RefreshDatabase;

    /** Aplikasi menyimpan hasil dibulatkan dua desimal, Excel menghitung dari angka utuh. */
    private const SELISIH = 0.0002;

    private Athlete $putra;

    private Athlete $putri;

    private Athlete $tanpaGender;

    /** @var list<TestSession> */
    private array $sesi;

    /** @var list<string> */
    private array $sementara = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-26 10:00:00');
        $this->seed(TestItemSeeder::class);
        $this->seed(TestItemBenchmarkSeeder::class);

        $this->putra = Athlete::factory()->create(['code' => 'A01', 'name' => "Contoh Satu D'Uji", 'gender' => 'L', 'height_cm' => 170]);
        $this->putri = Athlete::factory()->create(['code' => 'A02', 'name' => null, 'gender' => 'P', 'height_cm' => 160]);
        $this->tanpaGender = Athlete::factory()->create(['code' => 'A03', 'name' => 'Contoh Tiga', 'gender' => null, 'height_cm' => 165]);

        $this->sesi = [
            TestSession::factory()->create(['label' => 'Tes A', 'test_date' => '2026-04-01']),
            TestSession::factory()->create(['label' => 'Tes B', 'test_date' => '2026-10-01']),
        ];

        $this->berat($this->putra, 0, 60);
        $this->berat($this->putra, 1, 62);
        $this->berat($this->putri, 1, 51.5);

        $this->tes($this->putra, 0, 'Sit and reach', ['value' => '21']);
        $this->tes($this->putra, 1, 'Sit and reach', ['value' => '24.5']);
        $this->tes($this->putra, 1, 'Sprint 20 m', ['value' => '3.1']);
        $this->tes($this->putra, 1, 'Push up 1 menit', ['value' => '40']);
        $this->tes($this->putra, 1, 'Sit up 2 menit', ['value' => '70']);
        // Kanan dan kiri sengaja jauh berbeda: rata-ratanya harus dihitung sebagai satu item.
        $this->tes($this->putra, 1, '1 Leg Squat 1 menit', ['value' => '30'], 'kanan');
        $this->tes($this->putra, 1, '1 Leg Squat 1 menit', ['value' => '12'], 'kiri');
        $this->tes($this->putra, 1, '1 Leg Balance', ['value' => '45'], 'kanan');
        $this->tes($this->putra, 1, 'RAST 6 × 35 m', ['times' => ['5.4', '5.6', '5.8', '6.0', '6.2', '6.4']]);
        $this->tes($this->putra, 1, 'Bleep test', ['level' => '8', 'shuttle' => '5']);
        $this->tes($this->putra, 1, '1RM Squat', ['load' => '80', 'reps' => '6']);
        $this->tes($this->putra, 1, '1RM Leg Extension', ['load' => '40', 'reps' => '10'], 'kiri');

        $this->tes($this->putri, 1, 'Sit and reach', ['value' => '29']);
        $this->tes($this->putri, 1, 'Vertical jump', ['value' => '52']);

        $this->tes($this->tanpaGender, 1, 'Sit and reach', ['value' => '25']);
        $this->tes($this->tanpaGender, 1, 'Sit up 2 menit', ['value' => '60']);
    }

    protected function tearDown(): void
    {
        foreach ($this->sementara as $berkas) {
            @unlink($berkas);
        }

        parent::tearDown();
    }

    private function berat(Athlete $a, int $sesi, float $kg): void
    {
        Anthropometric::query()->create(['athlete_id' => $a->id, 'test_session_id' => $this->sesi[$sesi]->id,
            'height_cm' => $a->height_cm, 'weight_kg' => $kg]);
    }

    private function tes(Athlete $a, int $sesi, string $nama, array $masukan, string $sisi = ''): void
    {
        $item = TestItem::query()->where('name', $nama)->sole();
        $berat = Anthropometric::query()->where(['athlete_id' => $a->id, 'test_session_id' => $this->sesi[$sesi]->id])->value('weight_kg');
        $hitung = CalculatorFactory::for($item->calc_type)->compute($masukan, $berat === null ? null : (float) $berat);
        TestResult::query()->create(['test_session_id' => $this->sesi[$sesi]->id, 'athlete_id' => $a->id, 'test_item_id' => $item->id,
            'side' => $sisi, 'inputs' => $masukan, 'value' => round($hitung['value'], 2), 'extra' => $hitung['extra'] ?: null]);
    }

    private function buat(): string
    {
        $jalur = (new ExcelBiomotor)->buat()->simpan(tempnam(sys_get_temp_dir(), 'uji-excel'));
        $this->sementara[] = $jalur;

        return $jalur;
    }

    private function zip(string $jalur): ZipArchive
    {
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($jalur) === true);

        return $zip;
    }

    /** @return array{0: string, 1: list<string>} isi XML lembar bernama ini dan XML grafik-grafiknya */
    private function lembarDanGrafik(ZipArchive $zip, string $nama): array
    {
        $buku = simplexml_load_string($zip->getFromName('xl/workbook.xml'));
        $urut = 0;
        foreach ($buku->sheets->sheet as $s) {
            $urut++;
            if ((string) $s['name'] === $nama) {
                break;
            }
        }
        $grafik = [];
        $rels = $zip->getFromName("xl/worksheets/_rels/sheet{$urut}.xml.rels");
        if ($rels !== false && preg_match('#drawings/(drawing\d+)\.xml#', $rels, $m)) {
            preg_match_all('#charts/(chart\d+\.xml)#', $zip->getFromName("xl/drawings/_rels/{$m[1]}.xml.rels"), $c);
            $grafik = array_map(fn ($b) => $zip->getFromName('xl/charts/'.$b), $c[1]);
        }

        return [$zip->getFromName("xl/worksheets/sheet{$urut}.xml"), $grafik];
    }

    /** Baris pertama di lembar yang kolom A-nya berisi teks ini. */
    private function baris(XlsxPembacaLembar $l, string $teks, string $kolom = 'A'): int
    {
        for ($r = 1; $r <= 120; $r++) {
            if ($l->nilai($kolom.$r) === $teks) {
                return $r;
            }
        }
        $this->fail("Baris \"{$teks}\" tidak ditemukan.");
    }

    /** @return array<string, mixed> */
    private function dasbor(Athlete $a, int $sesi): array
    {
        return DasborHasilTes::buat($this->sesi[$sesi], $a, TestItem::query()->active()->untukCabor('sepak_takraw')->get(),
            TestResult::query()->where('test_session_id', $this->sesi[$sesi]->id)->where('athlete_id', $a->id)->get()
                ->keyBy(fn (TestResult $r) => $r->test_item_id.'|'.$r->side));
    }

    public function test_ada_lembar_grafik_tim_dan_satu_lembar_per_atlet_aktif(): void
    {
        Athlete::factory()->inactive()->create(['code' => 'A09', 'name' => 'Sudah Keluar']);
        $zip = $this->zip($this->buat());

        preg_match_all('/<sheet name="([^"]+)"/', $zip->getFromName('xl/workbook.xml'), $m);
        $this->assertSame(['BMI & Biomotor', '1 RM', 'Grafik Tim', 'Keterangan', "A01 Contoh Satu D'Uji", 'A02', 'A03 Contoh Tiga'],
            array_map(fn ($s) => html_entity_decode($s, ENT_QUOTES | ENT_XML1), $m[1]));
    }

    public function test_semua_rumus_membawa_nilai_tersimpan(): void
    {
        $zip = $this->zip($this->buat());
        $rumus = 0;
        for ($i = 1; ($xml = $zip->getFromName("xl/worksheets/sheet{$i}.xml")) !== false; $i++) {
            $rumus += substr_count($xml, '<f>');
            $this->assertSame(0, substr_count($xml, '</f></c>'), "Lembar ke-{$i} punya rumus tanpa nilai tersimpan.");
        }
        $this->assertGreaterThan(500, $rumus);
    }

    public function test_persen_di_lembar_atlet_sama_dengan_layar(): void
    {
        $buku = XlsxPembaca::buka($this->buat());
        $l = $buku->lembar("A01 Contoh Satu D'Uji");
        $dasbor = $this->dasbor($this->putra, 1);

        // Tes B adalah Test 2: kolom persennya I. Nama komponen juga ada di tabel hasil tes, jadi dicari per baris komponen.
        foreach ($dasbor['komponen'] as $k) {
            $this->assertEqualsWithDelta($k['persen'] / 100, $l->nilai('I'.$this->baris($l, $k['nama'])), self::SELISIH, $k['nama']);
        }
        $this->assertCount(6, $dasbor['komponen']);
        $rata = $this->baris($l, 'Rata-rata');
        $this->assertEqualsWithDelta($dasbor['ringkas']['rata'] / 100, $l->nilai('I'.$rata), self::SELISIH);
        $this->assertEqualsWithDelta($this->dasbor($this->putra, 0)['ringkas']['rata'] / 100, $l->nilai('H'.$rata), self::SELISIH);
        $this->assertContains($l->nilai('J'.$rata), [null, ''], 'Test 3 belum ada, jadi kosong, bukan nol');

        // Rata-rata dari sedikit item tidak sebanding, jadi jumlah itemnya ikut tampil di label grafik.
        $jumlah = $this->baris($l, 'Jumlah item yang dihitung');
        $this->assertEquals(1, $l->nilai('H'.$jumlah));
        $this->assertEquals($dasbor['ringkas']['diisi'] - 2, $l->nilai('I'.$jumlah), 'dua gerakan 1RM tidak punya target');
        $this->assertSame("Test 2\n8 item", $l->nilai('I'.$this->baris($l, 'Semua item')));

        // Rata-rata di lembar audit memakai aturan yang sama.
        $tim = LaporanTim::persenSesi(Athlete::query()->where('is_active', true)->get(), $this->sesi[1]->id)['perAtlet'];
        $audit = $buku->lembar('BMI & Biomotor');
        foreach ([4 => $this->putra, 5 => $this->putri, 6 => $this->tanpaGender] as $r => $a) {
            $this->assertEqualsWithDelta($tim[$a->id]['rata'] / 100, $audit->nilai('GP'.$r), self::SELISIH);
        }
        $this->assertStringContainsString("'BMI & Biomotor'!GP4", (string) $l->rumus('I'.$rata));
    }

    public function test_hasil_mentah_di_lembar_atlet(): void
    {
        $l = XlsxPembaca::buka($this->buat())->lembar("A01 Contoh Satu D'Uji");

        $this->assertEqualsWithDelta(24.5, $l->nilai('D'.$this->baris($l, 'Sit and reach')), 0.0001);
        $this->assertEqualsWithDelta(12, $l->nilai('D'.$this->baris($l, '1 Leg Squat 1 menit, kiri')), 0.0001);
        $this->assertEqualsWithDelta(62, $l->nilai('D'.$this->baris($l, 'Berat badan')), 0.0001);
        $this->assertSame('NORMAL', $l->nilai('D'.$this->baris($l, 'Kategori IMT')));
        $rast = TestResult::query()->whereRelation('testItem', 'name', 'RAST 6 × 35 m')->sole();
        $this->assertEqualsWithDelta((float) $rast->value, $l->nilai('D'.$this->baris($l, 'RAST 6 × 35 m')), 0.01);
        $bleep = TestResult::query()->whereRelation('testItem', 'name', 'Bleep test')->sole();
        $this->assertEqualsWithDelta((float) $bleep->value, $l->nilai('D'.$this->baris($l, 'Bleep test (VO2max)')), 0.01);
        $this->assertEqualsWithDelta(96, $l->nilai('C'.$this->baris($l, 'Squat')), 0.1);
    }

    public function test_grafik_atlet_hanya_dari_data_yang_ada(): void
    {
        $zip = $this->zip($this->buat());

        [, $putra] = $this->lembarDanGrafik($zip, "A01 Contoh Satu D'Uji");
        $this->assertCount(3, $putra);
        $this->assertStringContainsString('Persen dari target per komponen', $putra[0]);
        $this->assertSame(2, substr_count($putra[0], '<c:invertIfNegative'), 'hanya dua sesi tes, jadi dua seri');
        $this->assertStringContainsString("<c:f>'A01 Contoh Satu D''Uji'!", html_entity_decode($putra[0], ENT_QUOTES | ENT_XML1));
        $this->assertStringContainsString('1RM', $putra[2]);

        [, $putri] = $this->lembarDanGrafik($zip, 'A02');
        $this->assertCount(2, $putri, 'tanpa 1RM tidak ada grafik 1RM');
    }

    public function test_atlet_tanpa_jenis_kelamin_diberi_catatan(): void
    {
        $zip = $this->zip($this->buat());

        [$lembar] = $this->lembarDanGrafik($zip, 'A03 Contoh Tiga');
        $this->assertStringContainsString('Jenis kelamin belum diisi', $lembar);
        [$lembar] = $this->lembarDanGrafik($zip, 'A02');
        $this->assertStringNotContainsString('Jenis kelamin belum diisi', $lembar);
    }

    public function test_grafik_tim_urut_dari_rata_rata_tertinggi(): void
    {
        $jalur = $this->buat();
        $l = XlsxPembaca::buka($jalur)->lembar('Grafik Tim');
        $awal = $this->baris($l, 'Atlet (jumlah item yang dihitung)', 'B') + 1;

        $nama = array_map(fn ($i) => $l->nilai('B'.($awal + $i)), [0, 1, 2]);
        $rata = array_map(fn ($i) => $l->nilai('C'.($awal + $i)), [0, 1, 2]);
        $this->assertSame('A02 (2 item)', $nama[0]);
        $this->assertContains('Contoh Tiga * (1 item)', $nama);
        $urut = $rata;
        rsort($urut);
        $this->assertSame($urut, $rata);

        // Rata-rata tim per komponen: rerata nilai atlet yang ada, sama dengan laporan tim.
        $harap = collect([$this->putra, $this->putri])
            ->avg(fn ($a) => collect($this->dasbor($a, 1)['komponen'])->firstWhere('nama', 'Flexibility')['persen']) / 100;
        $kolom = null;
        foreach (range('D', 'K') as $k) {
            $kolom = $l->nilai($k.($awal - 1)) === 'Flexibility' ? $k : $kolom;
        }
        $this->assertEqualsWithDelta($harap, $l->nilai($kolom.$this->baris($l, 'Rata-rata tim', 'B')), self::SELISIH);

        [, $grafik] = $this->lembarDanGrafik($this->zip($jalur), 'Grafik Tim');
        $this->assertCount(2, $grafik);
    }

    public function test_excel_tetap_jadi_saat_belum_ada_atlet_atau_tes(): void
    {
        TestResult::query()->delete();
        [, $grafik] = $this->lembarDanGrafik($zip = $this->zip($this->buat()), 'Grafik Tim');
        $this->assertSame([], $grafik);
        $this->assertSame([], $this->lembarDanGrafik($zip, 'A02')[1]);

        Anthropometric::query()->delete();
        TestSession::query()->delete();
        Athlete::query()->delete();
        $this->assertStringContainsString('Grafik Tim', $this->zip($this->buat())->getFromName('xl/workbook.xml'));
    }

    public function test_keterangan_tidak_menyebut_data_impor_sebagai_contoh(): void
    {
        $l = XlsxPembaca::buka($this->buat())->lembar('Keterangan');
        $this->assertStringContainsString('data contoh', (string) $l->nilai('A2'));

        AuditLog::record(null, 'tes.impor_takraw', null, []);
        $l = XlsxPembaca::buka($this->buat())->lembar('Keterangan');
        $this->assertStringNotContainsString('data contoh', (string) $l->nilai('A2'));
    }
}
