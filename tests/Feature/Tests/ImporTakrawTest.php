<?php

namespace Tests\Feature\Tests;

use App\Models\Anthropometric;
use App\Models\Athlete;
use App\Models\AuditLog;
use App\Models\TestItem;
use App\Models\TestResult;
use App\Models\TestSession;
use App\Support\Laporan\XlsxBuku;
use App\Support\Laporan\XlsxLembar;
use Database\Seeders\TestItemSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/**
 * tes:impor-takraw: memindahkan data awal sepak takraw dari Excel klien ke
 * database. Berkas ujinya dirakit di sini dengan tata letak yang sama; nama dan
 * angkanya karangan, bukan data atlet.
 */
class ImporTakrawTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<string> */
    private array $sementara = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-26 10:00:00');
        $this->seed(TestItemSeeder::class);
    }

    protected function tearDown(): void
    {
        foreach ($this->sementara as $berkas) {
            @unlink($berkas);
        }

        parent::tearDown();
    }

    /** @param  \Closure(XlsxLembar, XlsxLembar): void|null  $ubah */
    private function berkas(?\Closure $ubah = null): string
    {
        $buku = new XlsxBuku;
        $b = $buku->lembar('BMI & Biomotor');
        $k = $buku->lembar('1 RM');

        $judul = [
            'B1' => 'Name', 'C1' => 'L/P', 'D1' => 'Tanggal lahir', 'F1' => 'Position', 'G1' => 'Height (cm)', 'H1' => 'Weight (kg)',
            'T2' => 'Sit and reach', 'AC3' => '1 Leg Balance R', 'AD3' => '1 Leg Balance L', 'AT2' => 'Vertical Jump',
            'BC2' => 'Sprint 20 Meters', 'BL2' => 'Y-Shaped Test', 'BU2' => 'Push Up 1 Minute', 'CD2' => 'Sit Up 2 Minutes',
            'CM3' => "1 Leg Squat 1 Minutes\nR", 'CN3' => "1 Leg Squat 1 Minutes\nL",
            'DD2' => 'RAST (Test 1)', 'DV2' => 'RAST (Test 2)', 'EN2' => 'RAST (Test 3)', 'FF2' => 'RAST (Test 4)',
            'FX2' => 'Bleep Test (Test 1)', 'GA2' => 'Bleep Test (Test 2)', 'GD2' => 'Bleep Test (Test 3)', 'GG2' => 'Bleep Test (Test 4)',
        ];
        foreach ($judul as $ref => $teks) {
            $b->isi($ref, $teks);
        }

        // 38718 = 1 Januari 2006 di Excel.
        foreach (['B' => 'Contoh Satu Panjang', 'C' => 'L', 'D' => 38718, 'F' => 'Smash', 'G' => 170, 'H' => 60, 'K' => 62.44] as $kol => $isi) {
            $b->isi("{$kol}4", $isi);
        }
        $b->isi('B5', 'Dua')->isi('B6', 'Contoh Tiga')->isi('G6', 165);

        // Baris ringkasan di bawah daftar atlet, seperti berkas klien.
        $b->isi('B8', 'AVERAGE')->isi('T8', 30)->isi('B9', 'LOW')->isi('T9', 20);

        if ($ubah !== null) {
            $ubah($b, $k);
        }

        $jalur = $buku->simpan(tempnam(sys_get_temp_dir(), 'uji-takraw'));
        $this->sementara[] = $jalur;

        return $jalur;
    }

    private function tabel1Rm(XlsxLembar $k, int $baris, string $nama): void
    {
        foreach (['Squat', 'Deadlift', 'Hip Thrust', "Leg Extension\nR", "Leg Extension\nL", 'Leg Curl', 'Bench press', 'Lat Pull Down'] as $i => $gerak) {
            $k->isi(XlsxBuku::kolom(10 + $i).($baris - 1), $gerak);
        }
        $k->isi('I'.($baris - 1), $nama)->isi("I{$baris}", 1)->isi('I'.($baris + 1), 0.95);
    }

    private function impor(string $berkas, array $opsi = []): string
    {
        $kode = Artisan::call('tes:impor-takraw', ['berkas' => $berkas] + $opsi);
        // output() mengosongkan penampungnya, jadi hanya boleh dibaca sekali.
        $keluaran = Artisan::output();
        $this->assertSame(0, $kode, $keluaran);

        return $keluaran;
    }

    private function hasil(string $item, string $kode = 'A01', int $tes = 1, string $sisi = ''): ?TestResult
    {
        return TestResult::query()
            ->where('test_item_id', TestItem::query()->where('name', $item)->sole()->id)
            ->where('athlete_id', Athlete::query()->where('code', $kode)->sole()->id)
            ->where('test_session_id', TestSession::query()->orderBy('test_date')->skip($tes - 1)->firstOrFail()->id)
            ->where('side', $sisi)
            ->first();
    }

    public function test_atlet_masuk_berurutan_dan_baris_ringkasan_tidak_ikut(): void
    {
        $this->impor($this->berkas());

        $this->assertSame(['A01', 'A02', 'A03'], Athlete::query()->orderBy('code')->pluck('code')->all());

        $a = Athlete::query()->where('code', 'A01')->sole();
        $this->assertSame('Contoh Satu Panjang', $a->name);
        $this->assertSame('sepak_takraw', $a->sport);
        $this->assertSame('L', $a->gender);
        $this->assertSame('2006-01-01', $a->birth_date->toDateString());
        $this->assertSame('smash', $a->position);
        $this->assertSame(170, $a->height_cm);
        $this->assertTrue($a->fresh()->is_active);
    }

    public function test_profil_yang_kosong_dibiarkan_kosong(): void
    {
        $this->impor($this->berkas());

        $a = Athlete::query()->where('code', 'A02')->sole();
        $this->assertNull($a->gender);
        $this->assertNull($a->birth_date);
        $this->assertNull($a->position);
        $this->assertNull($a->height_cm);
    }

    public function test_empat_sesi_takraw_dengan_tanggal_perkiraan(): void
    {
        $this->impor($this->berkas());

        $sesi = TestSession::query()->orderBy('test_date')->get();
        $this->assertSame(['2026-01-15', '2026-04-15', '2026-07-15', '2026-10-15'], $sesi->map(fn ($s) => $s->test_date->toDateString())->all());
        $this->assertSame(['Tes 1', true], [$sesi[0]->label, $sesi[0]->tanggal_perkiraan]);
        $this->assertSame(['sepak_takraw'], $sesi->pluck('sport')->unique()->all());
    }

    public function test_tanggal_asli_bisa_diberikan(): void
    {
        $this->impor($this->berkas(), ['--tanggal' => '2026-02-01,2026-04-20,2026-08-01,2026-10-30']);

        $sesi = TestSession::query()->orderBy('test_date')->get();
        $this->assertSame('2026-02-01', $sesi[0]->test_date->toDateString());
        $this->assertSame('Tes 1', $sesi[0]->label);
    }

    public function test_tanggal_yang_salah_ditolak(): void
    {
        foreach (['2026-01-01', '2026-01-01,x,2026-07-01,2026-10-01', '2026-04-01,2026-01-01,2026-07-01,2026-10-01', '2026-01-01,2026-04-01,2026-07-01,2027-10-01'] as $tanggal) {
            $this->assertSame(1, Artisan::call('tes:impor-takraw', ['berkas' => $this->berkas(), '--tanggal' => $tanggal]), $tanggal);
        }
        $this->assertSame(0, Athlete::query()->count());
    }

    public function test_hasil_tiap_tes_masuk_ke_sesinya(): void
    {
        $this->impor($this->berkas(fn (XlsxLembar $b) => $b->isi('T4', 25)->isi('W4', 28.5)->isi('BF4', 3.1)->isi('AV4', 60)));

        $this->assertSame('25.00', $this->hasil('Sit and reach', tes: 1)->value);
        $this->assertSame('28.50', $this->hasil('Sit and reach', tes: 4)->value);
        $this->assertNull($this->hasil('Sit and reach', tes: 2), 'sel kosong tidak menjadi hasil');
        $this->assertSame('3.10', $this->hasil('Sprint 20 m', tes: 4)->value);
        $this->assertSame('60.00', $this->hasil('Vertical jump', tes: 3)->value);
        $this->assertSame(['value' => '25'], $this->hasil('Sit and reach', tes: 1)->inputs);
    }

    public function test_balance_diubah_dari_menit_ke_detik_per_sisi(): void
    {
        $this->impor($this->berkas(fn (XlsxLembar $b) => $b->isi('AC4', 0.36)->isi('AD4', 1)));

        $this->assertSame('21.60', $this->hasil('1 Leg Balance', sisi: 'kanan')->value);
        $this->assertSame('60.00', $this->hasil('1 Leg Balance', sisi: 'kiri')->value);
    }

    public function test_y_shaped_masuk_ke_itemnya_sendiri_bukan_t_test(): void
    {
        $this->impor($this->berkas(fn (XlsxLembar $b) => $b->isi('BL4', 2.4)));

        $this->assertSame('2.40', $this->hasil('Y-Shaped Test')->value);
        $this->assertNull($this->hasil('T Test'));
    }

    public function test_nol_repetisi_disimpan_tetapi_nol_detik_dilaporkan(): void
    {
        $keluaran = $this->impor($this->berkas(fn (XlsxLembar $b) => $b->isi('CM4', 0)->isi('CN4', 12)->isi('AC4', 0)));

        $this->assertSame('0.00', $this->hasil('1 Leg Squat 1 menit', sisi: 'kanan')->value);
        $this->assertSame('12.00', $this->hasil('1 Leg Squat 1 menit', sisi: 'kiri')->value);
        $this->assertNull($this->hasil('1 Leg Balance', sisi: 'kanan'));
        $this->assertStringContainsString('AC4', $keluaran);
    }

    public function test_berat_tersimpan_dan_dipakai_menghitung_rast(): void
    {
        $this->impor($this->berkas(function (XlsxLembar $b): void {
            foreach (['DD', 'DE', 'DF', 'DG', 'DH', 'DI'] as $kol) {
                $b->isi("{$kol}4", 5);
            }
        }));

        $berat = Anthropometric::query()->orderBy('test_session_id')->get();
        $this->assertSame(['60.0', '62.4'], $berat->pluck('weight_kg')->all());
        // 60 kg x 35^2 / 5^3 = 588 watt.
        $this->assertSame('588.00', $this->hasil('RAST 6 × 35 m')->value);
        $this->assertCount(6, $this->hasil('RAST 6 × 35 m')->inputs['times']);
    }

    public function test_angka_yang_diketik_sebagai_teks_berkoma_tetap_terbaca(): void
    {
        $this->impor($this->berkas(function (XlsxLembar $b): void {
            foreach (['FF' => 5, 'FG' => '5,62', 'FH' => 5, 'FI' => 5, 'FJ' => 5, 'FK' => 5] as $kol => $isi) {
                $b->isi("{$kol}4", $isi);
            }
        }));

        $this->assertSame('5.62', $this->hasil('RAST 6 × 35 m', tes: 4)->inputs['times'][1]);
    }

    public function test_rast_tanpa_berat_tersimpan_kosong_dan_yang_tidak_lengkap_dilewati(): void
    {
        $keluaran = $this->impor($this->berkas(function (XlsxLembar $b): void {
            foreach (['DD', 'DE', 'DF', 'DG', 'DH', 'DI'] as $kol) {
                $b->isi("{$kol}5", 5);
            }
            $b->isi('DD6', 5);
        }));

        $this->assertNull($this->hasil('RAST 6 × 35 m', 'A02')->value);
        $this->assertSame('berat_belum_diisi', $this->hasil('RAST 6 × 35 m', 'A02')->extra['alasan']);
        $this->assertNull($this->hasil('RAST 6 × 35 m', 'A03'));
        $this->assertStringContainsString('DD6', $keluaran);
    }

    public function test_berat_tanpa_tinggi_dilaporkan_karena_tidak_bisa_disimpan(): void
    {
        $keluaran = $this->impor($this->berkas(fn (XlsxLembar $b) => $b->isi('K5', 58)));

        $this->assertSame(0, Anthropometric::query()->where('athlete_id', Athlete::query()->where('code', 'A02')->sole()->id)->count());
        $this->assertStringContainsString('K5', $keluaran);
    }

    public function test_bleep_dihitung_dari_level_dan_shuttle(): void
    {
        $this->impor($this->berkas(fn (XlsxLembar $b) => $b->isi('GG4', 9)->isi('GH4', 5)));

        $this->assertSame(['level' => '9', 'shuttle' => '5'], $this->hasil('Bleep test', tes: 4)->inputs);
        // 3,46 x (9 + 5 / (9 x 0,4325 + 7,0048)) + 12,2
        $this->assertSame('44.93', $this->hasil('Bleep test', tes: 4)->value);
    }

    public function test_1rm_masuk_dari_beban_dan_repetisi_ke_tes_terakhir(): void
    {
        $this->impor($this->berkas(function (XlsxLembar $b, XlsxLembar $k): void {
            $this->tabel1Rm($k, 4, 'SATU');
            $k->rumus('J4', '=80*(1+0.0333*2)')->isi('K4', 0)->rumus('M4', '=32.5*(1+0.0333*5)')->rumus('N4', '=32*(1+0.0333*6)');
            $k->rumus('J5', '=J4*I5');
        }));

        $squat = $this->hasil('1RM Squat', tes: 4);
        $this->assertSame(['load' => '80', 'reps' => '2'], $squat->inputs);
        $this->assertSame('85.33', $squat->value);
        $this->assertSame('32.5', $this->hasil('1RM Leg Extension', tes: 4, sisi: 'kanan')->inputs['load']);
        $this->assertSame('32', $this->hasil('1RM Leg Extension', tes: 4, sisi: 'kiri')->inputs['load']);
        $this->assertNull($this->hasil('1RM Deadlift', tes: 4), 'nol berarti gerakan itu tidak dites');
        $this->assertSame(3, TestResult::query()->count(), 'baris beban latihan 95 persen ke bawah bukan hasil tes');
    }

    public function test_1rm_yang_namanya_ragu_ditahan_sampai_dipasangkan(): void
    {
        $isi = function (XlsxLembar $b, XlsxLembar $k): void {
            $this->tabel1Rm($k, 4, 'CONTOH');   // cocok dengan dua atlet
            $k->rumus('J4', '=80*(1+0.0333*2)');
            $this->tabel1Rm($k, 19, 'JULUKAN'); // tidak cocok dengan siapa pun
            $k->rumus('J19', '=90*(1+0.0333*1)');
        };

        $keluaran = $this->impor($this->berkas($isi), ['--dry-run' => true]);
        $this->assertStringContainsString('I3', $keluaran);
        $this->assertStringContainsString('I18', $keluaran);

        $this->impor($this->berkas($isi), ['--pasangkan' => ['I18:A02']]);
        $this->assertSame('90', $this->hasil('1RM Squat', 'A02', 4)->inputs['load']);
        $this->assertNull($this->hasil('1RM Squat', 'A01', 4));
        $this->assertNull($this->hasil('1RM Squat', 'A03', 4));
    }

    public function test_pasangan_yang_salah_ditolak(): void
    {
        $isi = fn (XlsxLembar $b, XlsxLembar $k) => $this->tabel1Rm($k, 4, 'SATU');

        foreach (['I3', 'I3:A99', 'I77:A01'] as $pasangan) {
            $this->assertSame(1, Artisan::call('tes:impor-takraw', ['berkas' => $this->berkas($isi), '--pasangkan' => [$pasangan]]), $pasangan);
        }
        $this->assertSame(0, Athlete::query()->count());
    }

    public function test_dua_tabel_1rm_untuk_atlet_yang_sama_tidak_saling_menimpa(): void
    {
        $keluaran = $this->impor($this->berkas(function (XlsxLembar $b, XlsxLembar $k): void {
            $this->tabel1Rm($k, 4, 'SATU');
            $k->rumus('J4', '=80*(1+0.0333*2)');
            $this->tabel1Rm($k, 19, 'SATU');
            $k->rumus('J19', '=90*(1+0.0333*1)');
        }));

        $this->assertSame('80', $this->hasil('1RM Squat', tes: 4)->inputs['load']);
        $this->assertStringContainsString('I18', $keluaran);
    }

    public function test_dry_run_tidak_menulis_apa_pun(): void
    {
        $keluaran = $this->impor($this->berkas(fn (XlsxLembar $b) => $b->isi('T4', 25)), ['--dry-run' => true]);

        $this->assertStringContainsString('dry-run', $keluaran);
        $this->assertSame(0, Athlete::query()->count() + TestSession::query()->count() + TestResult::query()->count() + AuditLog::query()->count());
    }

    public function test_menolak_database_yang_sudah_berisi(): void
    {
        Athlete::factory()->create();

        $this->assertSame(1, Artisan::call('tes:impor-takraw', ['berkas' => $this->berkas()]));
        $this->assertStringContainsString('sudah berisi', Artisan::output());
        $this->assertSame(1, Athlete::query()->count());
    }

    public function test_menolak_berkas_yang_kolomnya_bergeser(): void
    {
        $this->assertSame(1, Artisan::call('tes:impor-takraw', ['berkas' => $this->berkas(fn (XlsxLembar $b) => $b->isi('BC2', 'Vertical Jump'))]));
        $this->assertStringContainsString('BC2', Artisan::output());
        $this->assertSame(0, Athlete::query()->count());
    }

    public function test_nama_atlet_tidak_pernah_dicetak_atau_masuk_catatan_audit(): void
    {
        $keluaran = $this->impor($this->berkas(function (XlsxLembar $b, XlsxLembar $k): void {
            $this->tabel1Rm($k, 4, 'JULUKAN');
            $b->isi('K5', 58)->isi('T4', 'Contoh teks');
        }));

        $this->assertStringContainsString('T4', $keluaran);
        $jejak = $keluaran.AuditLog::query()->get()->toJson();
        foreach (['Contoh', 'Panjang', 'JULUKAN'] as $nama) {
            $this->assertStringNotContainsStringIgnoringCase($nama, $jejak);
        }
        $this->assertSame(1, AuditLog::query()->where('action', 'tes.impor_takraw')->count());
    }
}
