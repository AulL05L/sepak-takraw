<?php

namespace Tests\Feature\Dashboard;

use App\Enums\Role;
use App\Models\Anthropometric;
use App\Models\Athlete;
use App\Models\TestItem;
use App\Models\TestResult;
use App\Models\TestSession;
use App\Models\User;
use App\Support\Benchmark\KonteksSesi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Ringkasan tim: heatmap %Performance. Yang dijaga di sini adalah hal-hal yang
 * membuat layar ini menyesatkan bila salah: BMI yang berbeda kategori dari layar
 * antropometri, sel kosong yang terbaca nol, dan rerata yang ditarik turun oleh
 * atlet yang tidak ikut tes.
 */
class TeamSummaryTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, array{0: TestItem, 1: float}> nama => [item, benchmark putra] */
    private array $item = [];

    /**
     * Sepuluh item berbenchmark, dua di antaranya bilateral: 12 nilai.
     * Benchmark memakai angka bulat supaya persennya mudah dihitung di kepala.
     */
    private function sepuluhItem(): void
    {
        $daftar = [
            ['Flexibility', 'Sit and reach', 'cm', true, false, 28.0, 28.0],
            ['Balance', '1 Leg Balance', 'detik', true, true, 60.0, 60.0],
            ['Leg Power', 'Vertical jump', 'cm', true, false, 70.0, 70.0],
            ['Speed', 'Sprint 20 m', 'detik', false, false, 2.8, 2.8],
            ['Agility', 'T Test', 'detik', false, false, 10.0, 11.0],
            ['Muscle Endurance', 'Push up 1 menit', 'repetisi', true, false, 60.0, 60.0],
            ['Muscle Endurance', 'Sit up 2 menit', 'repetisi', true, false, 105.0, 105.0],
            ['Muscle Endurance', '1 Leg Squat 1 menit', 'repetisi', true, true, 30.0, 30.0],
            ['Anaerobic Endurance', 'RAST 6 × 35 m', 'watt', true, false, 700.0, 700.0],
            ['Aerobic Endurance', 'Bleep test', 'ml/kg/menit', true, false, 55.0, 55.0],
        ];

        foreach ($daftar as [$biomotor, $nama, $satuan, $tinggiBaik, $bilateral, $putra, $putri]) {
            $item = TestItem::factory()->create([
                'biomotor' => $biomotor, 'name' => $nama, 'unit' => $satuan,
                'higher_is_better' => $tinggiBaik, 'is_bilateral' => $bilateral,
                'target_l' => $putra, 'target_p' => $putri,
            ]);
            $this->item[$nama] = [$item, $putra];
        }
    }

    private function sesi(string $tanggal, ?string $label = null): TestSession
    {
        return TestSession::factory()->create(['test_date' => $tanggal, 'label' => $label ?? 'Tes '.$tanggal]);
    }

    private function atlet(string $kode, string $posisi = 'smash', ?string $gender = 'L'): Athlete
    {
        return Athlete::factory()->create(['code' => $kode, 'position' => $posisi, 'gender' => $gender]);
    }

    private function hasil(TestSession $sesi, Athlete $atlet, string $nama, float $nilai, string $sisi = ''): void
    {
        TestResult::factory()->create([
            'test_session_id' => $sesi->id,
            'athlete_id' => $atlet->id,
            'test_item_id' => $this->item[$nama][0]->id,
            'side' => $sisi,
            'value' => $nilai,
        ]);
    }

    /**
     * Mengisi seluruh dua belas nilai tepat di benchmark (100%), kecuali yang
     * ditimpa. Kunci timpaan: nama item, atau "nama:kanan" / "nama:kiri".
     *
     * @param  array<string, float>  $timpa
     */
    private function isiSemua(TestSession $sesi, Athlete $atlet, array $timpa = []): void
    {
        foreach ($this->item as $nama => [$item, $putra]) {
            foreach ($item->isBilateral() ? ['kanan', 'kiri'] : [''] as $sisi) {
                $kunci = $sisi === '' ? $nama : "{$nama}:{$sisi}";
                $this->hasil($sesi, $atlet, $nama, $timpa[$kunci] ?? $putra, $sisi);
            }
        }
    }

    private function bmi(TestSession $sesi, Athlete $atlet, float $bmi): void
    {
        $baris = Anthropometric::factory()->create(['test_session_id' => $sesi->id, 'athlete_id' => $atlet->id]);
        // BMI dihitung model dari berat dan tinggi; menimpanya langsung supaya nilai tepi (23,85) bisa diuji.
        DB::table('anthropometrics')->where('id', $baris->id)->update(['bmi' => $bmi]);
    }

    private function buka(array $query = [], Role $peran = Role::PelatihFisik)
    {
        return $this->actingAs(User::factory()->role($peran)->create())
            ->get(route('dasbor.ringkasan-tim', $query));
    }

    /** @return array<string, mixed> */
    private function barisAtlet($respons, string $kode): array
    {
        $baris = collect($respons->viewData('baris'))->first(fn (array $b) => $b['atlet']->code === $kode);
        $this->assertNotNull($baris, "Baris {$kode} tidak ada.");

        return $baris;
    }

    private function kunci(string $nama, string $sisi = ''): string
    {
        return $this->item[$nama][0]->id.'-'.$sisi;
    }

    // ---- Hak akses (D-37, CB-4) ----

    /** @return array<string, array{Role}> */
    public static function peranBerhak(): array
    {
        return ['pelatih fisik' => [Role::PelatihFisik], 'pelatih teknik' => [Role::PelatihTeknik]];
    }

    #[DataProvider('peranBerhak')]
    public function test_pelatih_fisik_dan_pelatih_teknik_boleh_membuka(Role $peran): void
    {
        $this->buka([], $peran)->assertOk();
    }

    /** @return array<string, array{Role}> */
    public static function peranTertolak(): array
    {
        return ['manajemen' => [Role::Manajemen], 'atlet' => [Role::Atlet]];
    }

    /**
     * Query string sengaja tidak sah: bila otorisasi terlambat dan validasi
     * lebih dulu berjalan, kebocoran muncul sebagai 422 dan terlihat di sini.
     */
    #[DataProvider('peranTertolak')]
    public function test_manajemen_dan_atlet_menerima_403(Role $peran): void
    {
        $this->buka(['sesi' => 'bukan-angka', 'posisi' => 'x', 'gender' => ['a']], $peran)->assertForbidden();
    }

    public function test_tamu_diarahkan_ke_masuk(): void
    {
        $this->get(route('dasbor.ringkasan-tim'))->assertRedirect();
    }

    public function test_butir_nav_hanya_untuk_peran_yang_berhak(): void
    {
        $this->buka()->assertSee('href="/dasbor/ringkasan-tim"', false);

        $this->actingAs(User::factory()->role(Role::Manajemen)->create())
            ->get('/ringkasan')
            ->assertOk()
            ->assertDontSee('href="/dasbor/ringkasan-tim"', false);
    }

    // ---- Isi layar ----

    public function test_heatmap_punya_tiga_belas_kolom(): void
    {
        $this->sepuluhItem();
        $this->isiSemua($sesi = $this->sesi('2026-10-01'), $this->atlet('A01'));

        $respons = $this->buka()->assertOk();

        $kolom = $respons->viewData('kolom');
        $this->assertCount(12, $kolom);

        // Kanan lalu Kiri, berdampingan, untuk dua item bilateral saja.
        $nama = array_column($kolom, 'nama');
        $this->assertSame(['1 Leg Balance Kanan', '1 Leg Balance Kiri'], array_slice($nama, 1, 2));
        $this->assertSame(['1 Leg Squat 1 menit Kanan', '1 Leg Squat 1 menit Kiri'], array_slice($nama, 8, 2));

        // Kolom ketiga belas: BMI.
        $respons->assertSee('BMI');
        $this->assertSame(4, substr_count($respons->getContent(), '>Kanan</th>') + substr_count($respons->getContent(), '>Kiri</th>'));
    }

    public function test_urutan_kolom_mengikuti_urutan_item(): void
    {
        $this->sepuluhItem();
        $this->isiSemua($this->sesi('2026-10-01'), $this->atlet('A01'));

        $item = array_values(array_unique(array_column($this->buka()->viewData('kolom'), 'item')));

        $this->assertSame(array_keys($this->item), $item);
    }

    public function test_kartu_rerata_menyebut_dua_belas_nilai_dari_sepuluh_item(): void
    {
        $this->sepuluhItem();
        $this->isiSemua($this->sesi('2026-10-01'), $this->atlet('A01'));

        $respons = $this->buka()->assertOk()->assertSee('Dihitung dari 1 atlet.');
        $this->assertSame(12, $respons->viewData('kartu')['jumlah_nilai']);
        $this->assertSame(10, $respons->viewData('kartu')['jumlah_item']);
    }

    public function test_atlet_yang_tidak_ikut_sesi_tetap_punya_baris_bertanda_belum_diuji(): void
    {
        $this->sepuluhItem();
        $sesi = $this->sesi('2026-10-01');
        $this->isiSemua($sesi, $this->atlet('A01'));
        $this->atlet('A02');

        $respons = $this->buka()->assertOk()->assertSee('A02');
        $baris = $this->barisAtlet($respons, 'A02');

        $this->assertFalse($baris['diuji']);
        $this->assertNull($baris['rerata']);
        foreach ($baris['sel'] as $sel) {
            $this->assertSame('belum_diuji', $sel['status']);
        }
        $this->assertSame('belum_diuji', $baris['bmi']['status']);
        $respons->assertSee('belum diuji');
    }

    public function test_penyebut_kartu_hanya_atlet_yang_punya_nilai_dan_berbeda_dari_jumlah_baris(): void
    {
        $this->sepuluhItem();
        $sesi = $this->sesi('2026-10-01');
        $this->isiSemua($sesi, $this->atlet('A01'));
        $this->isiSemua($sesi, $this->atlet('A02'), ['Vertical jump' => 35.0]);
        $this->atlet('A03');
        $this->atlet('A04');

        $respons = $this->buka()->assertOk();
        $kartu = $respons->viewData('kartu');

        $this->assertCount(4, $respons->viewData('baris'));
        $this->assertSame(2, $kartu['jumlah_atlet']);
        // Atlet yang tidak ikut tes tidak menarik rerata ke bawah.
        $a02 = 100 * 11 / 12 + 50 / 12;
        $this->assertEqualsWithDelta((100 + $a02) / 2, $kartu['rerata_tim'], 0.0001);
        $respons->assertSee('2 atlet');
        $respons->assertSee('dari 2 atlet');
    }

    public function test_atlet_dengan_satu_sel_merah_terhitung_merah_meski_reratanya_aman(): void
    {
        $this->sepuluhItem();
        $this->isiSemua($this->sesi('2026-10-01'), $this->atlet('A01'), ['Vertical jump' => 35.0]);

        $respons = $this->buka()->assertOk();
        $baris = $this->barisAtlet($respons, 'A01');

        // 11 nilai di 100% dan satu di 50%: rerata 95,8% (hijau), sel terburuk 50% (merah).
        $this->assertEqualsWithDelta(1150 / 12, $baris['rerata'], 0.0001);
        $this->assertSame('merah', $baris['terburuk']);
        $kartu = $respons->viewData('kartu');
        $this->assertSame(1, $kartu['sel_merah']);
        $this->assertSame([['A01', 1]], array_map(fn (array $t) => [$t['atlet']->code, $t['merah']], $kartu['teratas']));
        $respons->assertSee('◆ 1 dari 12 tes di bawah 75%');
        $respons->assertSee('1 dari 12 hasil tes tim di bawah 75%');
    }

    /**
     * Mengisi dua belas nilai menurut persen yang diminta, urut kolom. Sprint dan
     * T Test (urutan 4 dan 5) selalu 100% di sini: nilainya benchmark / persen
     * tidak selalu pas dua desimal, dan pembulatan penyimpanan akan mengotori
     * rerata yang diharapkan. Persen item lain pas dua desimal.
     *
     * @param  list<int>  $persen  sepuluh persen untuk kolom selain Sprint dan T Test
     */
    private function isiPersen(TestSession $sesi, Athlete $atlet, array $persen): void
    {
        $semua = [];
        foreach ($this->item as $nama => [$item, $acuan]) {
            foreach ($item->isBilateral() ? ['kanan', 'kiri'] : [''] as $sisi) {
                $semua[] = [$nama, $sisi, $acuan];
            }
        }

        $antrean = $persen;
        foreach ($semua as $i => [$nama, $sisi, $acuan]) {
            $p = in_array($i, [4, 5], true) ? 100 : array_shift($antrean);
            $this->hasil($sesi, $atlet, $nama, $acuan * $p / 100, $sisi);
        }
    }

    /**
     * Sebaran yang realistis, bukan semua di 100%. Dengan dua belas nilai per
     * atlet, "punya setidaknya satu sel merah" benar untuk hampir semua orang,
     * jadi kartu yang mencacahnya tidak membedakan siapa pun. Kartu "perlu
     * perhatian" memperingkat atlet menurut BANYAKNYA sel merah (tiga teratas,
     * seri ikut tampil) dan menyebut total sel merah dari seluruh sel bernilai,
     * supaya atlet keempat tidak tersembunyi oleh peringkatnya.
     *
     * Sel merah per atlet: A01 0, A02 1, A03 2, A04 4, A05 4, A06 6, A07 3, A08 5.
     * Total 25 dari 96 sel. Tiga teratas A06 (6), A08 (5), lalu A04 dan A05 seri (4).
     */
    public function test_ketiga_kartu_terbaca_bersama_pada_sebaran_yang_realistis(): void
    {
        $this->sepuluhItem();
        $sesi = $this->sesi('2026-10-01');
        $sebaran = [
            'A01' => [100, 100, 100, 100, 100, 100, 100, 100, 100, 100],
            'A02' => [60, 95, 95, 95, 95, 95, 95, 95, 95, 95],
            'A03' => [60, 70, 90, 90, 90, 90, 90, 90, 90, 90],
            'A04' => [60, 65, 70, 72, 88, 88, 88, 88, 88, 88],
            'A05' => [50, 55, 60, 65, 110, 110, 110, 110, 110, 110],
            'A06' => [40, 45, 50, 55, 60, 65, 80, 80, 80, 80],
            'A07' => [60, 65, 70, 85, 85, 85, 85, 85, 85, 85],
            'A08' => [60, 62, 64, 66, 68, 92, 92, 92, 92, 92],
        ];
        foreach ($sebaran as $kode => $persen) {
            $this->isiPersen($sesi, $this->atlet($kode), $persen);
        }

        $respons = $this->buka()->assertOk();
        $kartu = $respons->viewData('kartu');

        // Kartu 1: rerata atlet, lalu rerata atlet-atlet itu; semua 96 nilai terisi dari 8 atlet.
        $rerata = array_map(fn (array $p) => (array_sum($p) + 200) / 12, $sebaran);
        $this->assertEqualsWithDelta(array_sum($rerata) / 8, $kartu['rerata_tim'], 0.0001);
        $respons->assertSee('Dihitung dari 8 atlet.');
        $this->assertSame(96, $kartu['nilai_terisi']);

        // Kartu 2: hanya A01 (tepat 100%); A05 punya sel 110% tetapi reratanya 90,8%.
        $this->assertSame(1, $kartu['di_atas']);
        $respons->assertSee('1 dari 8 atlet');

        // Kartu 3: bukan "8 atlet merah", melainkan peringkat jumlah sel merah dan totalnya.
        $respons->assertDontSee('8 atlet merah');
        $respons->assertSee('25 dari 96 hasil tes tim di bawah 75%');
        $this->assertSame(25, $kartu['sel_merah']);
        $this->assertSame(96, $kartu['nilai_terisi']);
        $this->assertSame(
            [['A06', 6], ['A08', 5], ['A04', 4], ['A05', 4]],
            array_map(fn (array $t) => [$t['atlet']->code, $t['merah']], $kartu['teratas']),
        );

        preg_match('/aria-labelledby="kartu-perlu-dicek".*?<\/section>/s', $respons->getContent(), $bagian);
        $teks = $bagian[0] ?? '';
        $this->assertSame(1, preg_match_all('/A06.*A08.*A04.*A05/s', $teks), 'Urutan peringkat di kartu salah.');
        foreach (['A01', 'A02', 'A03', 'A07'] as $tidak) {
            $this->assertStringNotContainsString($tidak, $teks);
        }
    }

    public function test_kartu_perhatian_menyebut_tidak_ada_sel_merah_bila_memang_tidak_ada(): void
    {
        $this->sepuluhItem();
        $this->isiSemua($this->sesi('2026-10-01'), $this->atlet('A01'));

        $respons = $this->buka()->assertOk();

        $this->assertSame([], $respons->viewData('kartu')['teratas']);
        $respons->assertSee('Tidak ada tes di bawah 75%');
    }

    public function test_kartu_rerata_menyebut_nilai_yang_benar_benar_terisi(): void
    {
        $this->sepuluhItem();
        $sesi = $this->sesi('2026-10-01');
        $satu = $this->atlet('A01');
        $this->hasil($sesi, $satu, 'Vertical jump', 70);
        $this->hasil($sesi, $satu, 'Sit and reach', 28);
        $this->atlet('A02');

        $respons = $this->buka()->assertOk();

        // Struktur tetap "12 nilai dari 10 item", tetapi rerata hanya memakai dua nilai dari satu atlet.
        $respons->assertSee('Dihitung dari 1 atlet.')->assertSee('1 atlet belum punya data.');
        $this->assertSame(2, $respons->viewData('kartu')['nilai_terisi']);
    }

    public function test_waktu_nol_pada_item_rendah_baik_bertanda_tidak_dihitung_bukan_tanpa_acuan(): void
    {
        $this->sepuluhItem();
        $this->isiSemua($this->sesi('2026-10-01'), $this->atlet('A01'), ['Sprint 20 m' => 0.0]);

        $respons = $this->buka()->assertOk();
        $sel = $this->barisAtlet($respons, 'A01')['sel'][$this->kunci('Sprint 20 m')];

        // Benchmark ada; nilainya yang tidak bisa dihitung. Bukan 0% dan bukan "belum ada acuan".
        $this->assertSame('tidak_dihitung', $sel['status']);
        $this->assertNull($sel['persen']);

        preg_match('/<td class="sp-sel"[^>]*data-status="tidak_dihitung"[^>]*>(.*?)<\/td>/s', $respons->getContent(), $td);
        $teks = trim(preg_replace('/\s+/', ' ', strip_tags($td[1] ?? '')));
        $this->assertStringContainsString('tidak dihitung', $teks);
        $this->assertStringNotContainsString('tanpa acuan', $teks);
        $this->assertStringNotContainsString('belum ada acuan', $teks);
    }

    public function test_penyaring_memancarkan_isian_tersembunyi_dan_opsi_posisi_dari_konstanta(): void
    {
        $html = view('dasbor._penyaring', [
            'aksi' => 'dasbor.ringkasan-tim',
            'sesiTersedia' => [['id' => 7, 'label' => 'Tes 7', 'nomor' => 1]],
            'sesiId' => 7,
            'posisi' => null,
            'gender' => null,
            'sembunyi' => ['persen' => '80'],
        ])->render();

        // Halaman lain memakai ini untuk mempertahankan pilihannya sendiri saat penyaring diganti.
        $this->assertStringContainsString('<input type="hidden" name="persen" value="80">', $html);
        foreach (Athlete::POSITIONS as $posisi) {
            $this->assertStringContainsString('<option value="'.$posisi.'"', $html);
        }
    }

    public function test_kartu_di_atas_benchmark_mencacah_atlet_dengan_rerata_100_atau_lebih(): void
    {
        $this->sepuluhItem();
        $sesi = $this->sesi('2026-10-01');
        $this->isiSemua($sesi, $this->atlet('A01'));
        $this->isiSemua($sesi, $this->atlet('A02'), ['Vertical jump' => 69.0]);

        $kartu = $this->buka()->viewData('kartu');

        // A01 tepat 100% dihitung; A02 sedikit di bawahnya tidak, walau tampil 100,0%.
        $this->assertSame(1, $kartu['di_atas']);
    }

    public function test_bmi_tidak_masuk_ketiga_kartu(): void
    {
        $this->sepuluhItem();
        $sesi = $this->sesi('2026-10-01');
        $atlet = $this->atlet('A01');
        $this->isiSemua($sesi, $atlet);
        $this->bmi($sesi, $atlet, 31.0);

        $respons = $this->buka()->assertOk();
        $kartu = $respons->viewData('kartu');

        $this->assertSame('merah', $this->barisAtlet($respons, 'A01')['bmi']['warna']);
        $this->assertEqualsWithDelta(100.0, $kartu['rerata_tim'], 0.0001);
        $this->assertSame(0, $kartu['sel_merah']);
        $this->assertSame([], $kartu['teratas']);
        $this->assertSame(1, $kartu['di_atas']);
        $respons->assertSee('BMI hanya informasi dan tidak masuk rata-rata');
    }

    public function test_atlet_yang_hanya_punya_bmi_tidak_dihitung_di_penyebut_kartu(): void
    {
        $this->sepuluhItem();
        $sesi = $this->sesi('2026-10-01');
        $this->bmi($sesi, $this->atlet('A01'), 21.0);

        $respons = $this->buka()->assertOk();
        $baris = $this->barisAtlet($respons, 'A01');

        $this->assertTrue($baris['diuji']);
        $this->assertSame(0, $respons->viewData('kartu')['jumlah_atlet']);
        $respons->assertSee('belum ada data');
    }

    /** @return array<string, array{float, string}> */
    public static function bmiTepi(): array
    {
        return [
            '23,85 normal' => [23.85, 'hijau'],
            '23,89 normal' => [23.89, 'hijau'],
            '23,90 tinggi' => [23.90, 'merah'],
            '18,70 normal' => [18.70, 'hijau'],
            '18,69 rendah' => [18.69, 'merah'],
        ];
    }

    /**
     * D-41: kategori datang dari Bmi::category, satu-satunya penentu. Bila halaman
     * ini punya ambangnya sendiri (naskah awal menulis 23,8), 23,85 jadi merah
     * di sini dan NORMAL di layar antropometri, atas angka tersimpan yang sama.
     */
    #[DataProvider('bmiTepi')]
    public function test_bmi_di_heatmap_sama_dengan_layar_antropometri(float $nilai, string $warna): void
    {
        $this->sepuluhItem();
        $sesi = $this->sesi('2026-10-01');
        $atlet = $this->atlet('A01');
        $this->isiSemua($sesi, $atlet);
        $this->bmi($sesi, $atlet, $nilai);

        $sel = $this->barisAtlet($this->buka()->assertOk(), 'A01')['bmi'];

        $this->assertSame($warna, $sel['warna']);
        // Kategori yang dipakai layar antropometri untuk baris tersimpan yang sama.
        $this->assertSame(Anthropometric::query()->first()->bmiCategory(), $sel['kategori']);
        $this->assertSame($warna === 'hijau', $sel['kategori'] === 'NORMAL');
    }

    public function test_item_bilateral_tidak_dirata_rata_jadi_satu_sel(): void
    {
        $this->sepuluhItem();
        $this->isiSemua($this->sesi('2026-10-01'), $this->atlet('A01'), [
            '1 Leg Balance:kanan' => 54.0,
            '1 Leg Balance:kiri' => 36.0,
        ]);

        $respons = $this->buka()->assertOk();
        $sel = $this->barisAtlet($respons, 'A01')['sel'];

        $kanan = $sel[$this->kunci('1 Leg Balance', 'kanan')];
        $kiri = $sel[$this->kunci('1 Leg Balance', 'kiri')];
        $this->assertEqualsWithDelta(90.0, $kanan['persen'], 0.0001);
        $this->assertSame('hijau', $kanan['warna']);
        $this->assertEqualsWithDelta(60.0, $kiri['persen'], 0.0001);
        $this->assertSame('merah', $kiri['warna']);
        $respons->assertSee('90,0%')->assertSee('60,0%');
        // Tidak ada sel rata-rata (75,0%) di mana pun.
        $respons->assertDontSee('75,0%');
    }

    public function test_item_rendah_baik_dibalik_agar_persen_besar_berarti_lebih_baik(): void
    {
        $this->sepuluhItem();
        // Sprint 3,3 detik pada benchmark 2,8: lebih lambat, jadi di bawah 100%.
        $this->isiSemua($this->sesi('2026-10-01'), $this->atlet('A01'), ['Sprint 20 m' => 3.3]);

        $sel = $this->barisAtlet($this->buka(), 'A01')['sel'][$this->kunci('Sprint 20 m')];

        $this->assertEqualsWithDelta(2.8 / 3.3 * 100, $sel['persen'], 0.0001);
        $this->assertSame('kuning', $sel['warna']);
    }

    public function test_nilai_nol_tercatat_dihitung_nol_persen_bukan_kosong(): void
    {
        $this->sepuluhItem();
        $this->isiSemua($this->sesi('2026-10-01'), $this->atlet('A01'), ['Push up 1 menit' => 0.0]);

        $respons = $this->buka();
        $sel = $this->barisAtlet($respons, 'A01')['sel'][$this->kunci('Push up 1 menit')];

        $this->assertSame('nilai', $sel['status']);
        $this->assertSame(0.0, $sel['persen']);
        $this->assertSame('merah', $sel['warna']);
        $respons->assertSee('0,0%');
    }

    // ---- Pemilihan sesi ----

    /** @return array<string, array{string}> */
    public static function sesiTidakSah(): array
    {
        return ['tidak ada' => ['999999'], 'bukan angka' => ['abc'], 'negatif' => ['-1'], 'angka berekor' => ['2abc'], 'ilmiah' => ['1e3']];
    }

    #[DataProvider('sesiTidakSah')]
    public function test_sesi_tidak_sah_kembali_ke_sesi_terakhir(string $sesi): void
    {
        $this->sepuluhItem();
        $atlet = $this->atlet('A01');
        $this->isiSemua($this->sesi('2026-09-01', 'Tes Awal'), $atlet);
        $this->isiSemua($this->sesi('2026-10-01', 'Tes Akhir'), $atlet);

        $respons = $this->buka(['sesi' => $sesi])->assertOk();

        $this->assertSame(
            TestSession::query()->where('label', 'Tes Akhir')->value('id'),
            $respons->viewData('konteks')->sesiId,
        );
        $respons->assertSee('Tes Akhir');
    }

    public function test_sesi_yang_sah_dipakai_dan_nilainya_dari_sesi_itu(): void
    {
        $this->sepuluhItem();
        $atlet = $this->atlet('A01');
        $awal = $this->sesi('2026-09-01', 'Tes Awal');
        $this->isiSemua($awal, $atlet, ['Vertical jump' => 35.0]);
        $this->isiSemua($this->sesi('2026-10-01', 'Tes Akhir'), $atlet);

        $respons = $this->buka(['sesi' => $awal->id])->assertOk();

        $this->assertSame($awal->id, $respons->viewData('konteks')->sesiId);
        $this->assertSame('merah', $this->barisAtlet($respons, 'A01')['terburuk']);
    }

    public function test_tanpa_satu_sesi_pun_layar_tetap_terbuka(): void
    {
        $this->sepuluhItem();
        $this->atlet('A01');

        $respons = $this->buka()->assertOk();

        $this->assertNull($respons->viewData('konteks')->sesiId);
        $respons->assertSee('Belum ada sesi tes');
    }

    public function test_tanpa_satu_nilai_pun_kartu_menulis_belum_ada_data(): void
    {
        $this->sepuluhItem();
        $this->sesi('2026-10-01');
        $this->atlet('A01');

        $this->buka()->assertOk()
            ->assertSee('belum ada data')
            ->assertDontSee('0,0%')
            ->assertDontSee('NaN');
    }

    // ---- Penyaring ----

    public function test_filter_posisi_mengubah_angka_kartu_bukan_tabel_saja(): void
    {
        $this->sepuluhItem();
        $sesi = $this->sesi('2026-10-01');
        $this->isiSemua($sesi, $this->atlet('A01', 'smash'));
        $this->isiSemua($sesi, $this->atlet('A02', 'umpan'), ['Vertical jump' => 35.0]);

        $semua = $this->buka()->viewData('kartu');
        $umpan = $this->buka(['posisi' => 'umpan'])->assertOk();

        $this->assertSame(2, $semua['jumlah_atlet']);
        $this->assertSame(1, $semua['sel_merah']);
        $this->assertSame(1, $umpan->viewData('kartu')['jumlah_atlet']);
        $this->assertSame(1, $umpan->viewData('kartu')['sel_merah']);
        $this->assertSame(0, $umpan->viewData('kartu')['di_atas']);
        $this->assertEqualsWithDelta(1150 / 12, $umpan->viewData('kartu')['rerata_tim'], 0.0001);
        $umpan->assertDontSee('A01');
    }

    public function test_filter_gender_menyaring_baris_dan_kartu(): void
    {
        $this->sepuluhItem();
        $sesi = $this->sesi('2026-10-01');
        $this->isiSemua($sesi, $this->atlet('A01', 'smash', 'L'));
        $this->isiSemua($sesi, $this->atlet('A02', 'smash', 'P'));

        $respons = $this->buka(['gender' => 'P'])->assertOk();

        $this->assertSame(['A02'], array_map(fn (array $b) => $b['atlet']->code, $respons->viewData('baris')));
        $this->assertSame(1, $respons->viewData('kartu')['jumlah_atlet']);
    }

    public function test_posisi_dan_gender_tidak_sah_dianggap_semua(): void
    {
        $this->sepuluhItem();
        $sesi = $this->sesi('2026-10-01');
        $this->isiSemua($sesi, $this->atlet('A01'));

        $respons = $this->buka(['posisi' => 'kiper', 'gender' => 'X'])->assertOk();

        $this->assertNull($respons->viewData('konteks')->posisi);
        $this->assertNull($respons->viewData('konteks')->gender);
        $this->assertCount(1, $respons->viewData('baris'));
    }

    public function test_penyaring_adalah_formulir_get_tanpa_skrip(): void
    {
        $this->sepuluhItem();
        $this->isiSemua($this->sesi('2026-10-01', 'Tes Akhir'), $this->atlet('A01'));

        $html = $this->buka(['posisi' => 'smash'])->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<form[^>]*method="get"[^>]*action="[^"]*\/dasbor\/ringkasan-tim"/i', $html);
        $this->assertStringContainsString('name="sesi"', $html);
        $this->assertStringContainsString('name="posisi"', $html);
        $this->assertStringContainsString('name="gender"', $html);
        $this->assertMatchesRegularExpression('/<option value="smash" selected/', $html);
        $this->assertDoesNotMatchRegularExpression('/\bon[a-z]+\s*=/i', $html);
    }

    // ---- Siapa yang boleh dilihat ----

    public function test_atlet_nonaktif_tidak_pernah_masuk_html(): void
    {
        $this->sepuluhItem();
        $sesi = $this->sesi('2026-10-01');
        $this->isiSemua($sesi, $this->atlet('A01'));
        $tersembunyi = Athlete::factory()->inactive()->create(['code' => 'ZZ99']);
        $this->isiSemua($sesi, $tersembunyi);

        $this->buka()->assertOk()->assertDontSee('ZZ99');
    }

    public function test_daftar_atlet_disaring_policy_di_konteks_bukan_di_blade(): void
    {
        $milik = $this->atlet('A01');
        $this->atlet('A02');
        $akun = User::factory()->forAthlete($milik)->create();

        $konteks = KonteksSesi::dariPermintaan(Request::create('/dasbor/ringkasan-tim'), $akun);

        $this->assertSame(['A01'], array_map(fn (Athlete $a) => $a->code, $konteks->atlet));
    }

    public function test_konteks_membawa_sesi_terbaru_lebih_dulu_dengan_nomor_urut(): void
    {
        $lama = $this->sesi('2026-09-01', 'Tes 1');
        $baru = $this->sesi('2026-10-01', 'Tes 2');
        $akun = User::factory()->role(Role::PelatihFisik)->create();

        $konteks = KonteksSesi::dariPermintaan(Request::create('/x'), $akun);

        $this->assertSame([$baru->id, $lama->id], array_column($konteks->sesiTersedia, 'id'));
        $this->assertSame([2, 1], array_column($konteks->sesiTersedia, 'nomor'));
        $this->assertSame($baru->id, $konteks->sesiId);
    }

    // ---- Jumlah query (spesifikasi 12) ----

    public function test_jumlah_query_tetap_berapa_pun_data(): void
    {
        $this->sepuluhItem();
        $akun = User::factory()->role(Role::PelatihFisik)->create();

        $hitung = function () use ($akun): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($akun)->get(route('dasbor.ringkasan-tim'))->assertOk();
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };

        $sesi = $this->sesi('2026-10-01');
        $satu = $this->atlet('A01');
        $this->hasil($sesi, $satu, 'Vertical jump', 70);
        // Dua sesi sejak awal: sesi terbaru selalu punya sesi pembanding, jadi
        // kedua pengukuran memakai jalur query yang sama.
        $sesiLain = $this->sesi('2026-11-01');
        $this->hasil($sesiLain, $satu, 'Vertical jump', 72);
        $dasar = $hitung();

        foreach (range(2, 25) as $n) {
            $atlet = $this->atlet('A'.str_pad((string) $n, 2, '0', STR_PAD_LEFT), $n % 2 ? 'umpan' : 'tekong', $n % 3 === 0 ? null : 'P');
            $this->isiSemua($sesi, $atlet);
            $this->isiSemua($sesiLain, $atlet);
            $this->bmi($sesiLain, $atlet, 20 + $n / 10);
        }

        // Yang menjaga dari N+1 adalah baris di atas: jumlahnya sama persis untuk
        // satu atlet berdata sedikit dan dua puluh lima atlet berdata penuh di dua
        // sesi. Plafon di bawah hanya mencegah jumlahnya merayap naik tanpa
        // disadari. Terukur 5 pada 27 November 2026, tepat sebanyak yang dijanjikan
        // spesifikasi 12: sesi, atlet (sudah tersaring Policy), item, hasil tes
        // sesi itu, dan antropometri sesi itu. Tidak ada query pengguna: actingAs
        // memasang pengguna tanpa membaca basis data.
        $this->assertSame($dasar, $hitung());
        // Revisi tampilan menambah dua query tetap untuk sesi sebelumnya
        // (hasil tes dan antropometri), demi kalimat "dibanding Tes N".
        $this->assertLessThanOrEqual(7, $dasar);
    }

    // ---- Warna bukan satu-satunya pembawa makna (anti-goal 5) ----

    public function test_tiap_sel_punya_teks_bukan_hanya_warna(): void
    {
        $this->sepuluhItem();
        $sesi = $this->sesi('2026-10-01');
        $this->isiSemua($sesi, $this->atlet('A01'), ['Vertical jump' => 35.0, 'Sit and reach' => 24.0]);
        $this->isiSemua($sesi, $this->atlet('A02', 'smash', null));
        $this->atlet('A03');
        $this->bmi($sesi, Athlete::query()->where('code', 'A01')->first(), 21.0);

        $html = $this->buka()->assertOk()->getContent();

        preg_match_all('/<td class="sp-sel"[^>]*>(.*?)<\/td>/s', $html, $sel);
        // 3 atlet x 12 kolom. BMI kini kolom info tersendiri, bukan sel berwarna.
        $this->assertCount(36, $sel[1]);

        foreach ($sel[1] as $isi) {
            $teks = trim(preg_replace('/\s+/', ' ', strip_tags($isi)));
            $this->assertNotSame('', $teks, 'Sel tanpa teks: '.$isi);
            // Pembaca layar dan buta warna menerima kata, bukan hanya warna.
            $this->assertMatchesRegularExpression(
                '/class="sp-sel-baca">[^<]*(hijau|kuning|merah|belum diuji|belum ada acuan|tidak dihitung|normal|rendah|tinggi)/i',
                $isi,
                'Sel tanpa label bacaan: '.$isi,
            );
        }

        // Ketiga warna dan ketiga keadaan kosong tampil sebagai kata.
        $this->assertStringContainsString('hijau', $html);
        $this->assertStringContainsString('kuning', $html);
        $this->assertStringContainsString('merah', $html);
    }

    // ---- Penanda di layar ----

    public function test_menandai_ambang_belum_berujukan(): void
    {
        $this->sepuluhItem();
        $this->isiSemua($this->sesi('2026-10-01'), $this->atlet('A01'));

        $this->buka()->assertOk()
            ->assertSee('Batas masih sementara')
            ->assertSee('90%')
            ->assertSee('75%');
    }

    public function test_menyebut_tujuh_item_1rm_belum_ada_acuan(): void
    {
        $this->sepuluhItem();
        foreach (['Squat', 'Deadlift', 'Hip Thrust', 'Leg Extension', 'Leg Curl', 'Bench Press', 'Lat Pull Down'] as $n) {
            TestItem::factory()->create(['biomotor' => 'Strength', 'name' => '1RM '.$n, 'unit' => 'kg']);
        }
        $this->isiSemua($this->sesi('2026-10-01'), $this->atlet('A01'));

        $respons = $this->buka()->assertOk();

        $respons->assertSee('7 item 1RM');
        $respons->assertSee('belum punya target');
        $respons->assertSee('1RM Squat');
        // Tidak menjadi kolom: kolomnya tetap dua belas.
        $this->assertCount(12, $respons->viewData('kolom'));
    }

    public function test_item_nonaktif_tidak_jadi_kolom_dan_tidak_disebut_1rm(): void
    {
        $this->sepuluhItem();
        TestItem::factory()->inactive()->create(['name' => 'Y-Shaped Test', 'target_l' => 2, 'target_p' => 2]);
        $this->isiSemua($this->sesi('2026-10-01'), $this->atlet('A01'));

        $respons = $this->buka()->assertOk()->assertDontSee('Y-Shaped Test');

        $this->assertCount(12, $respons->viewData('kolom'));
    }

    public function test_menjelaskan_bahwa_acuan_dipisah_putra_dan_putri(): void
    {
        $this->sepuluhItem();
        $this->isiSemua($this->sesi('2026-10-01'), $this->atlet('A01'));

        $this->buka()->assertOk()->assertSee('Target putra dan putri dipisah')
            ->assertDontSee('tidak dipisah putra dan putri');
    }

    // ---- D-36: gender kosong ----

    public function test_atlet_tanpa_gender_dapat_belum_ada_acuan_di_kolom_t_test(): void
    {
        $this->sepuluhItem();
        $this->isiSemua($this->sesi('2026-10-01'), $this->atlet('A01', 'smash', null));

        $respons = $this->buka()->assertOk();
        $baris = $this->barisAtlet($respons, 'A01');
        $sel = $baris['sel'][$this->kunci('T Test')];

        $this->assertSame('belum_ada_acuan', $sel['status']);
        $this->assertNull($sel['persen']);
        $this->assertNull($sel['warna']);
        // Sebelas nilai sisanya tepat 100%; T Test tidak ikut menarik rerata.
        $this->assertEqualsWithDelta(100.0, $baris['rerata'], 0.0001);
        $respons->assertSee('belum ada acuan');
    }

    /** @return array<string, array{string}> */
    public static function genderTakTerduga(): array
    {
        return ['kosong' => [''], 'huruf kecil' => ['l'], 'tak dikenal' => ['X']];
    }

    /**
     * Nilai gender di luar L dan P tidak boleh jatuh ke salah satu benchmark:
     * jalurnya sama dengan gender null.
     */
    #[DataProvider('genderTakTerduga')]
    public function test_gender_tak_terduga_dapat_belum_ada_acuan_seperti_null(string $gender): void
    {
        $this->sepuluhItem();
        $this->isiSemua($this->sesi('2026-10-01'), $this->atlet('A01', 'smash', $gender));

        $sel = $this->barisAtlet($this->buka()->assertOk(), 'A01')['sel'][$this->kunci('T Test')];

        $this->assertSame('belum_ada_acuan', $sel['status']);
        $this->assertNull($sel['persen']);
    }

    public function test_gender_putra_dan_putri_memakai_acuan_t_test_masing_masing(): void
    {
        $this->sepuluhItem();
        $sesi = $this->sesi('2026-10-01');
        $this->isiSemua($sesi, $this->atlet('A01', 'smash', 'L'), ['T Test' => 11.0]);
        $this->isiSemua($sesi, $this->atlet('A02', 'smash', 'P'), ['T Test' => 11.0]);

        $respons = $this->buka();

        $this->assertEqualsWithDelta(10 / 11 * 100, $this->barisAtlet($respons, 'A01')['sel'][$this->kunci('T Test')]['persen'], 0.0001);
        $this->assertEqualsWithDelta(100.0, $this->barisAtlet($respons, 'A02')['sel'][$this->kunci('T Test')]['persen'], 0.0001);
    }

    // ---- Fix 5: cacah baris disebut menurut cakupannya ----

    public function test_cacah_atlet_menyebut_penyaring_bukan_skuad_aktif_saat_tersaring(): void
    {
        $this->sepuluhItem();
        $sesi = $this->sesi('2026-10-01');
        foreach ([['A01', 'smash'], ['A02', 'smash'], ['A03', 'umpan']] as [$kode, $posisi]) {
            $this->hasil($sesi, $this->atlet($kode, $posisi), 'Vertical jump', 70.0);
        }

        $tanpa = preg_replace('/\s+/', ' ', strip_tags($this->buka()->assertOk()->getContent()));
        $this->assertStringContainsString('3 atlet aktif &middot;', $tanpa);
        $this->assertStringNotContainsString('cocok dengan penyaring', $tanpa);

        $dengan = preg_replace('/\s+/', ' ', strip_tags($this->buka(['posisi' => 'smash'])->assertOk()->getContent()));
        $this->assertStringContainsString('2 atlet cocok dengan penyaring (Smash) &middot;', $dengan);
        $this->assertStringNotContainsString('2 atlet aktif', $dengan);
    }

    // ---- Penyaring baris di peramban ----

    /**
     * Penanda baris tidak saling meniadakan. Atlet bisa sekaligus di atas
     * benchmark dan punya sel merah, dan memang harus terbaca begitu: rerata
     * yang bagus tidak menghapus satu item yang jeblok.
     */
    public function test_penanda_baris_menggabungkan_di_atas_benchmark_dan_sel_merah(): void
    {
        $this->sepuluhItem();
        $sesi = $this->sesi('2026-10-01');

        // Semua tepat di benchmark: rerata 100%, tidak ada sel merah.
        $this->isiSemua($sesi, $this->atlet('A01'));

        // Satu item jauh di atas (210 dari 70 = 300%) dan satu jauh di bawah
        // (5 dari 28 = 17,9%, merah). Reratanya tetap di atas 100%.
        $this->isiSemua($sesi, $this->atlet('A02'), ['Vertical jump' => 210.0, 'Sit and reach' => 5.0]);

        // Tidak ikut tes sama sekali.
        $this->atlet('A03');

        $respons = $this->buka()->assertOk();

        $this->assertSame(['di-atas'], $this->barisAtlet($respons, 'A01')['tanda']);
        $this->assertSame(['di-atas', 'merah'], $this->barisAtlet($respons, 'A02')['tanda']);
        $this->assertSame(['belum-diuji'], $this->barisAtlet($respons, 'A03')['tanda']);
        $respons->assertSee('data-tanda="di-atas|merah"', false);
    }

    /**
     * Chip hanya dibuat untuk penanda yang punya minimal satu atlet. Chip yang
     * menyaring nol baris tidak berguna.
     */
    public function test_chip_penyaring_hanya_untuk_penanda_yang_ada(): void
    {
        $this->sepuluhItem();
        $sesi = $this->sesi('2026-10-01');
        $this->isiSemua($sesi, $this->atlet('A01'));

        $respons = $this->buka()->assertOk();

        // Tidak ada tes di bawah ambang: tombol "Perlu dikejar" tidak dibuat.
        $respons->assertDontSee('data-nilai="merah"', false)
            ->assertDontSee('data-nilai="belum-diuji"', false);
    }

    public function test_kartu_perlu_dicek_paling_banyak_lima_nama_saat_banyak_yang_seri(): void
    {
        $this->sepuluhItem();
        $sesi = $this->sesi('2026-10-01');
        foreach (range(1, 8) as $n) {
            $this->isiPersen($sesi, $this->atlet('A0'.$n), [60, 95, 95, 95, 95, 95, 95, 95, 95, 95]);
        }

        $respons = $this->buka()->assertOk()->assertSee('dan 3 atlet lain dengan jumlah yang sama.');
        $kartu = explode('</ol>', explode('id="kartu-perlu-dicek"', $respons->getContent())[1])[0];
        $this->assertSame(5, substr_count($kartu, 'sp-pil-merah'));
    }
}
