<?php

namespace Tests\Feature\Tests;

use App\Enums\Role;
use App\Models\Anthropometric;
use App\Models\Athlete;
use App\Models\AuditLog;
use App\Models\TestItem;
use App\Models\TestResult;
use App\Models\TestSession;
use App\Models\User;
use App\Support\Cabor\Cabor;
use App\Support\Impor\ItemCabor;
use App\Support\Laporan\ExcelCabor;
use App\Support\Laporan\HasilMentah;
use App\Support\Laporan\LaporanAtlet;
use App\Support\Laporan\LaporanSesiTes;
use App\Support\Laporan\XlsxBuku;
use App\Support\Tests\SesiTes;
use Database\Seeders\TestItemBenchmarkSeeder;
use Database\Seeders\TestItemSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * tes:impor-cabor: tiap cabor memakai item dan target dari berkasnya sendiri.
 * Nama dan angka di sini karangan; hanya tata letak selnya yang sama.
 */
class ImporCaborTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<string> */
    private array $sementara = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([TestItemSeeder::class, TestItemBenchmarkSeeder::class]);
    }

    protected function tearDown(): void
    {
        array_map(fn ($b) => @unlink($b), $this->sementara);

        parent::tearDown();
    }

    /** @param  array<string, array<string, mixed>>  $lembar */
    private function berkas(array $lembar): string
    {
        $buku = new XlsxBuku;
        foreach ($lembar as $nama => $sel) {
            $l = $buku->lembar($nama);
            foreach ($sel as $ref => $nilai) {
                $l->isi($ref, $nilai);
            }
        }

        return $this->sementara[] = $buku->simpan(tempnam(sys_get_temp_dir(), 'cabor'));
    }

    private function voli(): string
    {
        return $this->berkas(['Hasil Tes' => [
            'A4' => 'Budi Karangan', 'B4' => 'L', 'C4' => 38000, 'D4' => 180, 'E4' => 70, 'G4' => 27, 'H4' => 3.5, 'I4' => 5.5,
            'J4' => 60, 'K4' => 6, 'L4' => 30, 'M4' => 0, 'N4' => 'cedera', 'O4' => 180, 'V4' => 512, 'W4' => 8, 'X4' => 6,
            'A5' => 'Sari Karangan', 'B5' => 'P', 'G5' => 30,
        ]]);
    }

    private function impor(string $cabor, string $berkas, array $opsi = []): int
    {
        return Artisan::call('tes:impor-cabor', ['cabor' => $cabor, 'berkas' => $berkas] + $opsi);
    }

    public function test_cabor_memakai_item_dan_target_sendiri(): void
    {
        $this->assertSame(0, $this->impor('voli_pasir', $this->voli()), Artisan::output());

        $daftar = TestItem::query()->active()->untukCabor('voli_pasir')->get();
        $this->assertSame(array_column(ItemCabor::daftar('voli_pasir'), 1), $daftar->pluck('name')->all());
        $this->assertSame(27.0, (float) $daftar->firstWhere('name', 'Sit and reach')->target_l);
        $this->assertSame(30.0, (float) $daftar->firstWhere('name', 'Sit and reach')->target_p);

        // Item awal kini milik sepak takraw dan tidak terlihat cabor lain.
        $this->assertSame(0, TestItem::query()->whereNull('sport')->count());
        $this->assertTrue(TestItem::query()->active()->untukCabor('sepak_takraw')->where('name', 'like', 'Sit%')->exists());
    }

    public function test_hasil_berat_dan_sesi_masuk_tanpa_menebak(): void
    {
        $this->impor('voli_pasir', $this->voli());
        $keluar = Artisan::output();

        $budi = Athlete::query()->where('name', 'Budi Karangan')->sole();
        $this->assertSame(['L', 180, 'voli_pasir'], [$budi->gender, $budi->height_cm, $budi->sport]);
        $this->assertSame(70.0, (float) Anthropometric::query()->sole()->weight_kg);
        $this->assertTrue(TestSession::query()->sole()->tanggal_perkiraan);

        $nilai = TestResult::query()->where('athlete_id', $budi->id)->with('testItem')->get()
            ->mapWithKeys(fn ($r) => [$r->testItem->name => (float) $r->value]);
        $this->assertSame(3.5, $nilai['Sprint 20 m']);
        $this->assertSame(41.86, $nilai['Bleep test']);
        // Nol berarti tidak dites, teks bukan angka: keduanya tidak disimpan.
        $this->assertArrayNotHasKey('Sit up', $nilai);
        $this->assertArrayNotHasKey('Squat', $nilai);
        $this->assertStringContainsString('Hasil Tes N4', $keluar);
        $this->assertStringNotContainsString('Karangan', $keluar);
        $this->assertStringNotContainsString('cedera', $keluar);
        $this->assertSame(1, AuditLog::query()->where('action', 'tes.impor_cabor')->count());
    }

    public function test_dry_run_dan_impor_kedua_tidak_menulis(): void
    {
        $berkas = $this->voli();
        $this->impor('voli_pasir', $berkas, ['--dry-run' => true]);
        $this->assertSame(0, Athlete::query()->count());
        $this->assertSame(0, TestItem::query()->where('sport', 'voli_pasir')->count());

        $this->impor('voli_pasir', $berkas);
        $this->assertSame(1, $this->impor('voli_pasir', $berkas));
        $this->assertSame(2, Athlete::query()->count());
    }

    public function test_database_dengan_item_bersama_ditolak(): void
    {
        $atlet = Athlete::factory()->create(['sport' => 'pencak_silat']);
        $sesi = new TestSession(['test_date' => '2026-10-01', 'label' => 'Tes 1']);
        $sesi->sport = 'pencak_silat';
        $sesi->save();
        TestResult::create(['test_session_id' => $sesi->id, 'athlete_id' => $atlet->id, 'side' => '', 'inputs' => ['value' => 1], 'value' => 1,
            'test_item_id' => TestItem::query()->whereNull('sport')->value('id')]);

        $this->assertSame(1, $this->impor('voli_pasir', $this->voli()));
        $this->assertSame(0, TestItem::query()->where('sport', 'voli_pasir')->count());
    }

    public function test_karate_kata_dan_kumite_punya_tes_berbeda(): void
    {
        $isi = fn (string $nama) => ['A4' => $nama, 'B4' => 'L', 'D4' => 38000, 'E4' => 170, 'F4' => 60, 'H4' => 20, 'I4' => 4.2, 'J4' => 9, 'K4' => 5, 'L4' => 0];
        $this->impor('karate', $this->berkas(['Kata' => $isi('Kata Karangan'), 'Kumite' => ['J4' => 1.8, 'K4' => 300] + $isi('Kumite Karangan')]));

        $item = fn (string $posisi) => TestItem::query()->active()->untukAtlet(Athlete::query()->where('position', $posisi)->sole())->pluck('name');
        $this->assertTrue($item('kata')->contains('T Test'));
        $this->assertFalse($item('kata')->contains('Y-Shape Test'));
        $this->assertTrue($item('kumite')->contains('Y-Shape Test'));
        $this->assertFalse($item('kumite')->contains('T Test'));
        $this->assertTrue($item('kumite')->contains('V-sit and reach'));

        // Formulir isian mengikuti nomor atletnya.
        $pelatih = User::factory()->role(Role::PelatihFisik)->create();
        $this->actingAs($pelatih)
            ->get(route('tes.hasil.show', [TestSession::query()->firstOrFail(), Athlete::query()->where('position', 'kumite')->sole()]))
            ->assertOk()->assertSee('Y-Shape Test')->assertDontSee('T Test');
    }

    public function test_baris_rata_rata_di_berkas_bukan_atlet(): void
    {
        $this->impor('wushu', $this->berkas(['DATA BASE (2)' => ['B7' => 'Budi Karangan', 'C7' => '170 CM', 'D7' => '60 KG', 'G7' => 50, 'B8' => 'average', 'G8' => 50]]));

        $this->assertSame(['Budi Karangan'], Athlete::query()->pluck('name')->all());
        $this->assertSame([170, 60.0], [Athlete::query()->sole()->height_cm, (float) Anthropometric::query()->sole()->weight_kg]);
    }

    public function test_semua_nama_cabor_di_daftar_item_dikenal_dan_unik(): void
    {
        foreach (array_keys(config('cabor.daftar', config('cabor'))) as $cabor) {
            $nama = array_column(ItemCabor::daftar((string) $cabor), 1);
            $this->assertSame($nama, array_unique($nama), (string) $cabor);
        }
        $this->assertCount(16, ItemCabor::daftar('karate'));
    }

    public function test_layar_dan_unduhan_mengikuti_tes_cabor(): void
    {
        $this->impor('voli_pasir', $this->voli());
        $this->actingAs(User::factory()->role(Role::PelatihFisik)->create())->withSession(['cabor_pilihan' => 'voli_pasir']);
        Cabor::pilih('voli_pasir');

        $this->get('/dasbor/biomotor')->assertOk()->assertSee('Shuttle run 4 × 5 m')->assertDontSee('1 Leg Balance');
        $this->get('/dasbor/ringkasan-tim')->assertOk()->assertDontSee('1 Leg Balance')->assertDontSee('Kekuatan (1RM)');
        $this->get('/dasbor/kekuatan')->assertOk()->assertSee('tidak punya tes 1RM');
        $this->get('/laporan')->assertOk();
        $this->get('/laporan/excel')->assertOk();

        $buku = (new ExcelCabor)->buat();
        // Target putra 27, hasil 27; sprint makin kecil makin baik: 2,8 dibagi 3,5.
        $this->assertSame(27.0, (float) $buku->nilaiSel('Hasil Tes', 'E4'));
        $this->assertSame(1.0, (float) $buku->nilaiSel('Hasil Tes', 'G4'));
        $this->assertEqualsWithDelta(0.8, $buku->nilaiSel('Hasil Tes', 'J4'), 0.0001);
        $this->assertSame('', $buku->nilaiSel('Hasil Tes', 'J5'));
    }

    public function test_cabor_tanpa_target_menampilkan_hasil_asli(): void
    {
        $baris = fn (int $r, string $nama, float $a, float $b) => ["A{$r}" => $nama, "B{$r}" => $a, "M{$r}" => $b];
        $this->impor('tarung_derajat', $this->berkas([
            'test 1' => $baris(4, 'Budi Karangan', 20, 3.5) + $baris(5, 'Andi Karangan', 22, 3.1),
            'Test 2' => $baris(5, 'Budi Karangan', 25, 3.2) + $baris(6, 'Andi Karangan', 15, 3.12),
            'test 3 ' => ['A6' => 'Budi Karangan'],
        ]));
        $this->actingAs(User::factory()->role(Role::PelatihFisik)->create());
        Cabor::pilih('tarung_derajat');

        // Budi membaik di dua tes, Andi menurun di satu tes; sprint makin kecil makin baik.
        $atlet = Athlete::query()->where('sport', 'tarung_derajat')->get();
        [$satu, $dua] = TestSession::query()->orderBy('test_date')->pluck('id')->all();
        $m = HasilMentah::buat($atlet, TestItem::query()->untukCabor('tarung_derajat')->get(), $dua, $satu);
        $this->assertSame([2, 1, 2], [$m['membaik'], $m['menurun'], count($m['kolom'])]);

        $this->get('/dasbor/ringkasan-tim?sesi='.$dua)->assertOk()->assertSee('belum punya target')->assertSee('25,0')->assertDontSee('belum diuji');
        $this->get('/laporan')->assertOk()->assertSee('Hasil tes semua atlet')->assertSee('2/2')->assertDontSee('Rata-rata tim');
        $this->get(route('athletes.detail', $atlet->first()))->assertOk()->assertSee('tes tercatat')->assertDontSee('Kalkulator beban');
        $this->get(route('laporan.atlet', $atlet->first()))->assertOk()->assertDontSee('Kekuatan maksimal (1RM)');
    }

    public function test_peringkat_laporan_atlet_memakai_cabor_atletnya(): void
    {
        $this->impor('voli_pasir', $this->voli());
        $atlet = Athlete::query()->where('name', 'Budi Karangan')->sole();
        // Cabor yang dipilih di menu tetap sepak takraw.
        $this->actingAs(User::factory()->role(Role::PelatihFisik)->create());

        $tes = LaporanAtlet::buat($atlet, false)['tes'];
        $this->assertSame([2, 2], [$tes['peringkat'], $tes['jumlahPeringkat']]);
    }

    /** @return array<string, mixed> satu blok tes badminton yang "Flexibility"-nya di baris $r */
    private function blokBadminton(int $r, int $tanggal, array $isi): array
    {
        return ['D'.($r - 8) => 'Rahasia Karangan', 'G'.($r - 6) => $tanggal, "B{$r}" => 'Flexibility', "D{$r}" => 20] + $isi;
    }

    public function test_badminton_tidak_menebak_gender_dan_tidak_menghapus_profil(): void
    {
        // 30 Januari dan 14 April 2026. Blok kedua tidak memuat profil.
        $lengkap = fn (array $target) => $this->blokBadminton(9, 46052, ['D3' => 39000, 'D4' => 171, 'D5' => 60, 'D10' => 'kosong'] + $target)
            + $this->blokBadminton(29, 46126, ['D25' => 61]);
        $this->impor('bulu_tangkis', $this->berkas(['Satu Rahasia' => $lengkap(['F9' => 27]), 'Dua Rahasia' => $lengkap(['F9' => 38]), 'Tiga Rahasia' => $lengkap([])]));
        $keluar = Artisan::output();

        $atlet = Athlete::query()->orderBy('code')->get();
        $this->assertSame(['L', 'P', null], $atlet->pluck('gender')->all(), $keluar);
        $this->assertSame([171, 171, 171], $atlet->pluck('height_cm')->all());
        $this->assertNotNull($atlet[0]->birth_date);
        $this->assertSame(6, Anthropometric::query()->count());
        // Judul lembar adalah nama atlet, jadi catatan hanya menyebut nomornya.
        $this->assertStringContainsString('lembar 1 D10', $keluar);
        $this->assertStringContainsString('lembar 3: target kelenturan', $keluar);
        $this->assertStringNotContainsString('Rahasia', $keluar);
    }

    public function test_tinggi_dan_berat_di_luar_batas_dikosongkan(): void
    {
        $this->impor('voli_pasir', $this->berkas(['Hasil Tes' => [
            'A4' => 'Budi Karangan', 'B4' => 'L', 'D4' => 1.72, 'E4' => 60, 'G4' => 27,
            'A5' => 'Sari Karangan', 'B5' => 'P', 'D5' => 165, 'E5' => 600, 'G5' => 30,
        ]]));
        $keluar = Artisan::output();

        $this->assertSame([null, 165], Athlete::query()->orderBy('code')->pluck('height_cm')->all());
        $this->assertSame(0, Anthropometric::query()->count());
        $this->assertStringContainsString('Tinggi A01 di luar batas wajar', $keluar);
        $this->assertStringContainsString('Berat A02 di luar batas wajar', $keluar);
    }

    public function test_tes_nomor_lain_tidak_bisa_diisi_dan_tidak_disebut_belum_dites(): void
    {
        $isi = fn (string $nama) => ['A4' => $nama, 'B4' => 'L', 'H4' => 20];
        $this->impor('karate', $this->berkas(['Kata' => $isi('Kata Karangan'), 'Kumite' => $isi('Kumite Karangan')]));
        $kata = Athlete::query()->where('position', 'kata')->sole();
        $sesi = TestSession::query()->orderBy('test_date')->firstOrFail();
        [$y, $t] = array_map(fn ($n) => TestItem::query()->where('sport', 'karate')->where('name', $n)->sole(), ['Y-Shape Test', 'T Test']);
        $this->actingAs(User::factory()->role(Role::PelatihFisik)->create());
        Cabor::pilih('karate');

        $this->get("/tes/{$sesi->id}/isi-tabel")->assertOk()->assertSee('Bukan tes untuk kata');
        $kirim = fn (TestItem $i) => $this->post("/tes/{$sesi->id}/isi-tabel", ['hasil' => [$kata->id => [$i->id => ['value' => '9']]], '_akhir' => '1']);
        $kirim($y)->assertSessionHasErrorsIn('hasil_tes');
        $this->assertSame(0, TestResult::query()->where('test_item_id', $y->id)->count());
        $kirim($t)->assertSessionHasNoErrors();
        $this->assertSame(1, TestResult::query()->where('test_item_id', $t->id)->count());

        $baris = collect($this->get('/dasbor/ringkasan-tim?sesi='.$sesi->id)->assertOk()->assertSee('bukan tesnya')->viewData('baris'))
            ->first(fn ($b) => $b['atlet']->is($kata));
        $this->assertSame('tidak_berlaku', $baris['sel'][$y->id.'-']['status']);
        $this->assertNotContains('Y-Shape Test', $baris['rinci']['belum']);
        $this->assertContains('Sprint 30 m', $baris['rinci']['belum']);
    }

    public function test_atlet_tanpa_gender_diminta_mengisi_gender(): void
    {
        $this->impor('voli_pasir', $this->berkas(['Hasil Tes' => ['A4' => 'Budi Karangan', 'G4' => 27]]));
        $this->actingAs(User::factory()->role(Role::PelatihFisik)->create());

        $this->get(route('athletes.detail', Athlete::query()->sole()))->assertOk()
            ->assertSee('Putra atau putri belum diisi')->assertDontSee('Targetnya belum ada');
    }

    public function test_judul_tab_sheets_menyebut_cabor(): void
    {
        $sesi = array_map(fn ($c) => TestSession::factory()->create(['label' => 'Tes 1'.SesiTes::TANDA, 'sport' => $c]), ['sepak_takraw', 'karate']);

        $this->assertSame(['Sepak Takraw · Tes 1', 'Karate · Tes 1'], array_map(LaporanSesiTes::judulTab(...), $sesi));
    }

    public function test_migrasi_menolak_dibatalkan_sebelum_menyentuh_indeks(): void
    {
        $this->impor('voli_pasir', $this->voli());
        $migrasi = require database_path('migrations/2026_12_28_000001_item_tes_milik_cabor.php');

        try {
            $migrasi->down();
            $this->fail('Seharusnya ditolak.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('tidak bisa dibatalkan', $e->getMessage());
        }
        $this->assertTrue(Schema::hasIndex('test_items', ['name', 'sport'], 'unique'));
        $this->assertTrue(Schema::hasColumn('test_items', 'position'));
    }
}
