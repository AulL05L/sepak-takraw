<?php

namespace Tests\Feature\Dashboard;

use App\Enums\CalcType;
use App\Enums\Role;
use App\Http\Controllers\Dashboard\StrengthController;
use App\Models\Anthropometric;
use App\Models\Athlete;
use App\Models\TestItem;
use App\Models\TestResult;
use App\Models\TestSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Halaman kekuatan: peringkat kekuatan relatif dan beban latihan menurut %1RM.
 * Yang dijaga adalah hal yang tampak benar di layar padahal salah: berat dari
 * sesi lain, atlet tanpa berat yang hilang dari layar latihan, dan beban yang
 * dibulatkan diam-diam.
 */
class StrengthTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, TestItem> */
    private array $item = [];

    /** Tujuh gerakan 1RM, Leg Extension dua sisi, urutan sama dengan seeder. */
    private function tujuhGerakan(): void
    {
        foreach (['1RM Squat', '1RM Deadlift', '1RM Hip Thrust', '1RM Leg Extension', '1RM Leg Curl', '1RM Bench Press', '1RM Lat Pull Down'] as $nama) {
            $this->item[$nama] = TestItem::factory()->create([
                'biomotor' => 'Strength', 'name' => $nama, 'unit' => 'kg',
                'calc_type' => CalcType::Epley, 'is_bilateral' => $nama === '1RM Leg Extension',
            ]);
        }
    }

    private function sesi(string $tanggal, ?string $label = null): TestSession
    {
        return TestSession::factory()->create(['test_date' => $tanggal, 'label' => $label ?? 'Tes '.$tanggal]);
    }

    private function atlet(string $kode, ?string $posisi = 'smash', ?string $gender = 'L'): Athlete
    {
        return Athlete::factory()->create(['code' => $kode, 'position' => $posisi, 'gender' => $gender]);
    }

    private function hasil(TestSession $sesi, Athlete $atlet, string $nama, float $nilai, string $sisi = ''): void
    {
        TestResult::factory()->create([
            'test_session_id' => $sesi->id, 'athlete_id' => $atlet->id,
            'test_item_id' => $this->item[$nama]->id, 'side' => $sisi, 'value' => $nilai,
        ]);
    }

    private function berat(TestSession $sesi, Athlete $atlet, float $kg): void
    {
        Anthropometric::factory()->create(['test_session_id' => $sesi->id, 'athlete_id' => $atlet->id, 'weight_kg' => $kg]);
    }

    private function buka(array $query = [], Role $peran = Role::PelatihFisik)
    {
        return $this->actingAs(User::factory()->role($peran)->create())
            ->get(route('dasbor.kekuatan', $query));
    }

    /**
     * Kunci kolom seperti yang dipakai query string `?gerakan=`.
     *
     * Peringkat hanya dihitung untuk gerakan yang dipilih, jadi test yang
     * memeriksa peringkat harus memintanya — sama seperti pelatih yang
     * mengkliknya. Bentuk kuncinya "{id item}-{sisi}".
     */
    private function kunci(string $namaItem, string $sisi = ''): string
    {
        return $this->item[$namaItem]->id.'-'.$sisi;
    }

    /** @return array<string, mixed> */
    private function peringkat($respons, string $namaKolom): array
    {
        $p = collect($respons->viewData('peringkat'))->first(fn (array $x) => $x['kolom']['nama'] === $namaKolom);
        $this->assertNotNull($p, "Peringkat {$namaKolom} tidak ada.");

        return $p;
    }

    /** @return array<string, mixed> */
    private function barisBeban($respons, string $kode): array
    {
        $b = collect($respons->viewData('beban'))->first(fn (array $x) => $x['atlet']->code === $kode);
        $this->assertNotNull($b, "Baris beban {$kode} tidak ada.");

        return $b;
    }

    // ---- Hak akses (D-37) ----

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

    /** Query string sengaja tidak sah: otorisasi yang terlambat akan muncul sebagai 422. */
    #[DataProvider('peranTertolak')]
    public function test_manajemen_dan_atlet_menerima_403(Role $peran): void
    {
        $this->buka(['tampilkan' => 'beban', 'persen' => '999', 'sesi' => 'abc', 'posisi' => 'x', 'gender' => ['a']], $peran)->assertForbidden();
    }

    public function test_tamu_diarahkan_ke_masuk(): void
    {
        $this->get(route('dasbor.kekuatan'))->assertRedirect();
    }

    public function test_butir_nav_hanya_untuk_peran_yang_berhak(): void
    {
        $this->buka()->assertSee('href="/dasbor/kekuatan"', false);

        $this->actingAs(User::factory()->role(Role::Manajemen)->create())
            ->get('/ringkasan')->assertOk()->assertDontSee('href="/dasbor/kekuatan"', false);
    }

    // ---- D-27 ----

    public function test_memuat_keterangan_bahwa_angka_1rm_adalah_perkiraan_rumus(): void
    {
        $this->tujuhGerakan();
        $sesi = $this->sesi('2026-10-01');
        $a = $this->atlet('A01');
        $this->hasil($sesi, $a, '1RM Squat', 110);
        $this->berat($sesi, $a, 60.5);

        $html = $this->buka()->assertOk()->getContent();
        // Baris Blade membungkus kalimat; yang dibandingkan adalah teksnya, bukan letak pemenggalan baris.
        $teks = preg_replace('/\s+/', ' ', $html);

        $this->assertStringContainsString('Angka 1RM adalah perkiraan, bukan beban maksimal yang dicoba langsung.', $teks);
        $this->assertStringContainsString('rumus Epley dari beban dan repetisi', $teks);
        // Temuan lama "1RM atlet lain turunan persentase satu atlet" salah baca (dicabut 26 Desember 2026).
        $this->assertStringNotContainsString('hanya satu atlet yang tercatat', $teks);
        $this->assertStringNotContainsString('turunan persentase', $teks);

        // Di ATAS tabel pertama, bukan di bawah: penguji harus membacanya sebelum angkanya.
        $posisiKeterangan = strpos($html, 'data-keterangan="satu-rm-perkiraan"');
        $this->assertNotFalse($posisiKeterangan);
        $this->assertLessThan(strpos($html, '<table'), $posisiKeterangan);
    }

    public function test_keterangan_tetap_tampil_walau_belum_ada_sesi(): void
    {
        $this->buka()->assertOk()->assertSee('Angka 1RM adalah perkiraan, bukan beban maksimal yang dicoba langsung.');
    }

    // ---- 9.5 ----

    public function test_kekuatan_relatif_memakai_berat_sesi_itu(): void
    {
        $this->tujuhGerakan();
        $sesi = $this->sesi('2026-10-01');
        $a = $this->atlet('A01');
        $this->hasil($sesi, $a, '1RM Squat', 110);
        $this->berat($sesi, $a, 60.5);

        $respons = $this->buka(['gerakan' => $this->kunci('1RM Squat')])->assertOk();

        $baris = $this->peringkat($respons, '1RM Squat')['diperingkat'][0];
        $this->assertEqualsWithDelta(110 / 60.5, $baris['relatif'], 0.0001);
        $respons->assertSee('1,818 × BB', false);
        $respons->assertSee('110,00 kg');
    }

    public function test_berat_sesi_lain_tidak_pernah_dipakai(): void
    {
        $this->tujuhGerakan();
        $tes1 = $this->sesi('2026-09-01', 'Tes 1');
        $tes2 = $this->sesi('2026-10-01', 'Tes 2');
        $a = $this->atlet('A01');
        $this->berat($tes1, $a, 60.5);
        $this->hasil($tes2, $a, '1RM Squat', 110);

        $respons = $this->buka(['sesi' => $tes2->id, 'gerakan' => $this->kunci('1RM Squat')])->assertOk();

        $p = $this->peringkat($respons, '1RM Squat');
        $this->assertSame([], $p['diperingkat']);
        $this->assertSame(0, $p['n']);
        $this->assertSame(['A01'], array_map(fn ($t) => $t['atlet']->code, $p['tanpa_berat']));
        $respons->assertSee('belum ada berat badan pada sesi ini');
        $respons->assertDontSee('1,818');
    }

    public function test_dua_kekuatan_relatif_yang_beda_di_desimal_ketiga_tidak_tampak_sama(): void
    {
        $this->tujuhGerakan();
        $sesi = $this->sesi('2026-10-01');
        // 87,82 / 60,4 = 1,45397 dan 86,99 / 60,2 = 1,44502: sama pada dua desimal, beda pada tiga.
        foreach ([['A05', 87.82, 60.4], ['A07', 86.99, 60.2]] as [$kode, $nilai, $kg]) {
            $a = $this->atlet($kode);
            $this->hasil($sesi, $a, '1RM Squat', $nilai);
            $this->berat($sesi, $a, $kg);
        }

        $respons = $this->buka(['gerakan' => $this->kunci('1RM Squat')])->assertOk();
        $baris = $this->peringkat($respons, '1RM Squat')['diperingkat'];

        $this->assertSame([['A05', 1], ['A07', 2]], array_map(fn ($b) => [$b['atlet']->code, $b['peringkat']], $baris));
        $respons->assertSee('1,454 × BB', false);
        $respons->assertSee('1,445 × BB', false);
        $this->assertNotSame(number_format($baris[0]['relatif'], 3, ',', '.'), number_format($baris[1]['relatif'], 3, ',', '.'));
    }

    public function test_tidak_ada_peringkat_gabungan_lintas_gerakan(): void
    {
        $this->tujuhGerakan();
        $sesi = $this->sesi('2026-10-01');
        $a = $this->atlet('A01');
        foreach (array_keys($this->item) as $nama) {
            foreach ($nama === '1RM Leg Extension' ? ['kanan', 'kiri'] : [''] as $sisi) {
                $this->hasil($sesi, $a, $nama, 100, $sisi);
            }
        }
        $this->berat($sesi, $a, 50);

        $terlarang = ['%Overall', 'Overall', 'peringkat keseluruhan', 'Peringkat keseluruhan', 'peringkat gabungan', 'skor gabungan'];

        // Tanpa gerakan terpilih: tidak ada satu pun bagian peringkat.
        $awal = $this->buka()->assertOk();
        $teksAwal = preg_replace('/\s+/', ' ', $awal->getContent());
        $this->assertCount(0, $awal->viewData('peringkat'));
        $this->assertSame(0, substr_count($teksAwal, 'class="sp-peringkat-judul"'));
        // Tampilan awal adalah beban latihan; peringkat ada di tab "Kekuatan relatif".
        $this->assertStringContainsString('tampilkan=relatif', $teksAwal);

        // Tiap gerakan dipilih sendiri-sendiri: SATU bagian, tidak pernah lebih.
        // Dulu ini diuji dengan "delapan bagian sekaligus"; sekarang lebih
        // ketat, karena ia membuktikan tiap gerakan berdiri sendiri satu per satu.
        $kolom = $awal->viewData('kolom');
        $this->assertCount(8, $kolom);

        foreach ($kolom as $k) {
            $respons = $this->buka(['gerakan' => $k['kunci']])->assertOk();
            $teks = preg_replace('/\s+/', ' ', $respons->getContent());

            $this->assertCount(1, $respons->viewData('peringkat'), "Gerakan {$k['nama']}");
            $this->assertSame(1, substr_count($teks, 'class="sp-peringkat-judul"'), "Gerakan {$k['nama']}");
            $this->assertStringContainsString('Semua posisi', $teks);

            foreach ($terlarang as $kata) {
                $this->assertStringNotContainsString($kata, $teks, "Gerakan {$k['nama']}");
            }
            $this->assertArrayNotHasKey('gabungan', $respons->viewData());
            $this->assertArrayNotHasKey('overall', $respons->viewData());
        }

        // Kata terlarang juga tidak boleh muncul di tampilan awal.
        foreach ($terlarang as $kata) {
            $this->assertStringNotContainsString($kata, $teksAwal);
        }
    }

    // ---- D-39 ----

    public function test_atlet_tanpa_berat_sesi_itu_tetap_muncul_di_tabel_beban_tetapi_tidak_diperingkat(): void
    {
        $this->tujuhGerakan();
        $sesi = $this->sesi('2026-10-01');
        $ada = $this->atlet('A01');
        $tanpa = $this->atlet('A02');
        $this->hasil($sesi, $ada, '1RM Squat', 100);
        $this->hasil($sesi, $tanpa, '1RM Squat', 110);
        $this->berat($sesi, $ada, 50);

        $respons = $this->buka(['gerakan' => $this->kunci('1RM Squat')])->assertOk();

        // Beban = 1RM x persen; berat tidak relevan.
        $kolom = $respons->viewData('kolom')[0]['kunci'];
        $this->assertEqualsWithDelta(77.0, $this->barisBeban($respons, 'A02')['sel'][$kolom]['beban'], 0.0001);

        $p = $this->peringkat($respons, '1RM Squat');
        $this->assertSame(['A01'], array_map(fn ($b) => $b['atlet']->code, $p['diperingkat']));
        $this->assertSame(1, $p['n'], 'n hanya menghitung yang benar-benar diperingkat.');
        $this->assertSame(['A02'], array_map(fn ($t) => $t['atlet']->code, $p['tanpa_berat']));
    }

    public function test_atlet_tanpa_posisi_masuk_keranjang_tanpa_posisi(): void
    {
        $this->tujuhGerakan();
        $sesi = $this->sesi('2026-10-01');
        $a = $this->atlet('A01', 'smash');
        $b = $this->atlet('A02', null);
        foreach ([$a, $b] as $x) {
            $this->hasil($sesi, $x, '1RM Squat', 100);
            $this->berat($sesi, $x, 50);
        }

        $respons = $this->buka(['gerakan' => $this->kunci('1RM Squat')])->assertOk();

        $posisi = $this->peringkat($respons, '1RM Squat')['per_posisi'];
        $this->assertSame(['Smash', 'Tanpa posisi'], array_column($posisi, 'label'));
        $this->assertSame(['A02'], array_map(fn ($r) => $r['atlet']->code, $posisi[1]['baris']));
    }

    public function test_peringkat_sama_melompat_dan_dihitung_di_dalam_posisi(): void
    {
        $this->tujuhGerakan();
        $sesi = $this->sesi('2026-10-01');
        // Relatif: A01 2,0; A02 1,5; A03 1,5; A04 1,0 (umpan).
        foreach ([['A01', 'smash', 100], ['A02', 'smash', 75], ['A03', 'umpan', 75], ['A04', 'umpan', 50]] as [$kode, $pos, $nilai]) {
            $a = $this->atlet($kode, $pos);
            $this->hasil($sesi, $a, '1RM Squat', $nilai);
            $this->berat($sesi, $a, 50);
        }

        $p = $this->peringkat($this->buka(['gerakan' => $this->kunci('1RM Squat')])->assertOk(), '1RM Squat');

        $this->assertSame([['A01', 1], ['A02', 2], ['A03', 2], ['A04', 4]], array_map(fn ($b) => [$b['atlet']->code, $b['peringkat']], $p['diperingkat']));
        $this->assertSame(4, $p['n']);

        // Di dalam posisi, bukan dipotong dari peringkat keseluruhan: A03 juara umpan walau ke-2 secara keseluruhan.
        $umpan = collect($p['per_posisi'])->firstWhere('label', 'Umpan');
        $this->assertSame([['A03', 1], ['A04', 2]], array_map(fn ($b) => [$b['atlet']->code, $b['peringkat']], $umpan['baris']));
        $this->assertSame(2, $umpan['n']);
    }

    // ---- 9.7 ----

    public function test_kalkulator_beban_adalah_satu_rm_dikali_persen(): void
    {
        $this->tujuhGerakan();
        $sesi = $this->sesi('2026-10-01');
        $this->hasil($sesi, $this->atlet('A01'), '1RM Squat', 110);

        // 110 x 70% = 77,0 dan 110 x 85% = 93,5, keduanya di baris yang sama.
        $this->buka(['tampilkan' => 'kalkulator', 'gerakan' => $this->kunci('1RM Squat')])->assertOk()
            ->assertSee('77,0')->assertSee('93,5');
    }

    public function test_persen_bawaan_tujuh_puluh(): void
    {
        $this->tujuhGerakan();
        $this->sesi('2026-10-01');

        $this->assertSame(70, $this->buka()->assertOk()->viewData('persen'));
        $this->assertSame(70, StrengthController::PERSEN_BAWAAN);
        $this->assertSame([95, 90, 85, 80, 75, 70, 65, 60, 55, 50], StrengthController::PERSEN);
    }

    /** @return array<string, array{string}> */
    public static function persenTidakSah(): array
    {
        return ['terlalu besar' => ['999'], 'nol' => ['0'], 'huruf' => ['abc'], 'tidak di daftar' => ['72'], 'angka berekor' => ['70abc']];
    }

    #[DataProvider('persenTidakSah')]
    public function test_persen_tidak_sah_kembali_ke_tujuh_puluh(string $persen): void
    {
        $this->tujuhGerakan();
        $this->sesi('2026-10-01');

        $this->assertSame(70, $this->buka(['tampilkan' => 'beban', 'persen' => $persen])->assertOk()->viewData('persen'));
    }

    public function test_persen_berbentuk_larik_juga_kembali_ke_tujuh_puluh(): void
    {
        $this->tujuhGerakan();
        $this->sesi('2026-10-01');

        $this->assertSame(70, $this->buka(['tampilkan' => 'beban', 'persen' => ['85']])->assertOk()->viewData('persen'));
    }

    public function test_pilihan_kalkulator_bisa_ditautkan_dan_tanpa_javascript(): void
    {
        $this->tujuhGerakan();
        $sesi = $this->sesi('2026-10-01');
        $this->hasil($sesi, $this->atlet('A01'), '1RM Squat', 100);

        $html = $this->buka(['tampilkan' => 'kalkulator', 'bulat' => '5', 'posisi' => 'smash'])->assertOk()->getContent();

        // Pembulatan dipilih lewat tautan biasa yang membawa penyaring lain.
        $this->assertMatchesRegularExpression('/href="[^"]*bulat=2.5[^"]*posisi=smash|href="[^"]*posisi=smash[^"]*bulat=2.5/', $html);
        $this->assertMatchesRegularExpression('/aria-current="page"[^>]*>5 kg</', $html);
        $this->assertDoesNotMatchRegularExpression('/\bon[a-z]+\s*=/i', $html);
        // Mengganti posisi tidak boleh mengembalikan pilihan halaman ke bawaan.
        $this->assertMatchesRegularExpression('/<input type="hidden" name="tampilkan" value="kalkulator">/', $html);
        $this->assertMatchesRegularExpression('/<input type="hidden" name="bulat" value="5">/', $html);
    }

    public function test_alamat_mode_lama_diarahkan_ke_tampilan_pengganti(): void
    {
        $this->tujuhGerakan();
        $this->sesi('2026-10-01');

        // "Persen (semua gerakan)" dilebur ke kalkulator; "% Performance" kini dibaca di Ringkasan tim.
        $this->assertSame('kalkulator', $this->buka(['tampilkan' => 'beban'])->assertOk()->viewData('tampilkan'));
        $persen = $this->buka(['tampilkan' => 'persen'])->assertOk();
        $this->assertSame('1rm', $persen->viewData('tampilkan'));
        $this->assertTrue($persen->viewData('bukaTarget'));
    }

    public function test_kalkulator_tanpa_pilihan_tidak_dibulatkan_ke_kelipatan_piringan(): void
    {
        $this->tujuhGerakan();
        $sesi = $this->sesi('2026-10-01');
        $this->hasil($sesi, $this->atlet('A01'), '1RM Squat', 103.2);

        $respons = $this->buka(['tampilkan' => 'kalkulator'])->assertOk();

        // 103,2 x 70% = 72,24: satu desimal, bukan 72,5.
        $respons->assertSee('72,2');
        $respons->assertDontSee('72,5');
    }

    public function test_tujuh_gerakan_dan_leg_extension_dua_sisi(): void
    {
        $this->tujuhGerakan();
        $this->sesi('2026-10-01');

        $kolom = $this->buka()->assertOk()->viewData('kolom');

        $this->assertSame(
            ['1RM Squat', '1RM Deadlift', '1RM Hip Thrust', '1RM Leg Extension Kanan', '1RM Leg Extension Kiri', '1RM Leg Curl', '1RM Bench Press', '1RM Lat Pull Down'],
            array_column($kolom, 'nama'),
        );
    }

    public function test_item_non_epley_tidak_ikut(): void
    {
        $this->tujuhGerakan();
        TestItem::factory()->create(['name' => 'Vertical jump', 'unit' => 'cm']);
        $this->sesi('2026-10-01');

        $this->buka()->assertOk()->assertDontSee('Vertical jump');
    }

    public function test_nilai_1rm_yang_belum_ada_bukan_nol(): void
    {
        $this->tujuhGerakan();
        $sesi = $this->sesi('2026-10-01');
        $a = $this->atlet('A01');
        $this->hasil($sesi, $a, '1RM Squat', 100);

        $respons = $this->buka()->assertOk();

        $sel = $this->barisBeban($respons, 'A01')['sel'];
        $kunci = array_keys($sel);
        $this->assertNull($sel[$kunci[1]]['beban']);
        $this->assertNull($sel[$kunci[1]]['nilai']);
        $respons->assertSee('belum diuji');
    }

    /** Satu nama di antara deretan "belum diuji" sulit dicari; yang belum dites dikumpulkan di bawah tabel. */
    public function test_atlet_yang_belum_dites_dikumpulkan_di_bawah_tabel(): void
    {
        $this->tujuhGerakan();
        $sesi = $this->sesi('2026-10-01', 'Tes 1');
        $this->hasil($sesi, $this->atlet('A01'), '1RM Squat', 100);
        $this->hasil($sesi, $this->atlet('A02'), '1RM Bench Press', 60);
        $kosong = $this->atlet('A03');

        $baca = function (array $query): array {
            $dom = new \DOMDocument;
            @$dom->loadHTML('<?xml encoding="utf-8"?>'.$this->buka($query)->assertOk()->getContent());
            $x = new \DOMXPath($dom);
            $kode = fn (string $cari) => array_map(fn ($n) => trim($n->textContent), iterator_to_array($x->query($cari)));

            return [
                'tabel' => $kode('//table[contains(@class, "sp-beban")]/tbody//th[@scope="row"]/a'),
                'bawah' => $kode('//*[@data-belum-dites]//a'),
                'judul' => implode('', $kode('//*[@data-belum-dites]/h3')),
                'alamat' => array_map(fn ($n) => $n->getAttribute('href'), iterator_to_array($x->query('//*[@data-belum-dites]//a'))),
            ];
        };

        $satuRm = $baca([]);
        $this->assertSame(['A01', 'A02'], $satuRm['tabel']);
        $this->assertSame(['A03'], $satuRm['bawah']);
        $this->assertSame('Belum dites 1RM di Tes 1: 1 atlet', $satuRm['judul']);
        $this->assertSame([route('athletes.detail', $kosong)], $satuRm['alamat']);

        // Kalkulator menampilkan satu gerakan, jadi yang belum dites dihitung untuk gerakan itu.
        $kalkulator = $baca(['tampilkan' => 'kalkulator', 'gerakan' => $this->kunci('1RM Squat')]);
        $this->assertSame(['A01'], $kalkulator['tabel']);
        $this->assertSame(['A02', 'A03'], $kalkulator['bawah']);
        $this->assertSame('Belum dites 1RM Squat di Tes 1: 2 atlet', $kalkulator['judul']);
    }

    public function test_sesi_tanpa_1rm_tidak_menampilkan_tabel_kosong(): void
    {
        $this->tujuhGerakan();
        $this->sesi('2026-10-01', 'Tes 1');
        $this->atlet('A01');

        foreach (['1rm', 'kalkulator'] as $tampilan) {
            $this->buka(['tampilkan' => $tampilan])->assertOk()
                ->assertSee('Belum ada hasil 1RM')->assertSee('A01')
                ->assertDontSee('<table class="sp-beban', false);
        }
    }

    public function test_atlet_yang_tidak_boleh_dilihat_tidak_pernah_masuk_html(): void
    {
        $this->tujuhGerakan();
        $sesi = $this->sesi('2026-10-01');
        $a = $this->atlet('A01');
        $this->hasil($sesi, $a, '1RM Squat', 100);
        $this->berat($sesi, $a, 50);
        $nonaktif = Athlete::factory()->inactive()->create(['code' => 'ZZ99']);
        $this->hasil($sesi, $nonaktif, '1RM Squat', 100);
        $this->berat($sesi, $nonaktif, 50);

        $this->buka()->assertOk()->assertDontSee('ZZ99');
    }

    public function test_jumlah_query_tetap_berapa_pun_data(): void
    {
        $this->tujuhGerakan();
        $akun = User::factory()->role(Role::PelatihFisik)->create();

        $hitung = function (array $query = []) use ($akun): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($akun)->get(route('dasbor.kekuatan', $query))->assertOk();
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };

        $sesi = $this->sesi('2026-10-01');
        $satu = $this->atlet('A01');
        $this->hasil($sesi, $satu, '1RM Squat', 100);
        $dasar = $hitung();
        $dasarPeringkat = $hitung(['gerakan' => $this->kunci('1RM Squat')]);

        $lain = $this->sesi('2026-11-01');
        foreach (range(2, 25) as $n) {
            $atlet = $this->atlet('A'.str_pad((string) $n, 2, '0', STR_PAD_LEFT), $n % 2 ? 'umpan' : null, $n % 3 === 0 ? null : 'P');
            foreach ([$sesi, $lain] as $s) {
                foreach (array_keys($this->item) as $nama) {
                    foreach ($nama === '1RM Leg Extension' ? ['kanan', 'kiri'] : [''] as $sisi) {
                        $this->hasil($s, $atlet, $nama, 60 + $n, $sisi);
                    }
                }
                if ($n % 4 !== 0) {
                    $this->berat($s, $atlet, 55 + $n / 2);
                }
            }
        }

        // Yang menjaga dari N+1 adalah kesamaan di bawah; plafon hanya mencegah jumlahnya merayap naik.
        // Terukur 5: sesi, atlet, item, hasil tes sesi itu, antropometri sesi itu (spesifikasi 12).
        $this->assertSame($dasar, $hitung());
        $this->assertLessThanOrEqual(5, $dasar);

        // Keadaan kedua: satu gerakan dibuka, jadi blok peringkat dirender.
        // peringkat() bekerja dari larik di memori; ia tidak boleh menambah query.
        $this->assertSame($dasar, $dasarPeringkat, 'Membuka peringkat tidak menambah query.');
        $this->assertSame($dasarPeringkat, $hitung(['gerakan' => $this->kunci('1RM Squat')]));
        $this->assertLessThanOrEqual(5, $dasarPeringkat);
    }

    // ---- Fix 4: penyebut kekuatan relatif harus terbaca di halaman yang mencetak rasionya ----

    public function test_berat_badan_tercetak_di_baris_yang_sama_dengan_rasio_dan_1rm(): void
    {
        $this->tujuhGerakan();
        $sesi = $this->sesi('2026-10-01');
        $a = $this->atlet('A01');
        $this->hasil($sesi, $a, '1RM Squat', 100.0);
        $this->berat($sesi, $a, 68.8);

        $respons = $this->buka(['gerakan' => $this->kunci('1RM Squat')])->assertOk();

        // 100,0 / 68,8 = 1,4534883..., tiga desimal "1,453". Tiga angka itu harus bisa dicek satu sama lain.
        $this->assertEqualsWithDelta(100.0 / 68.8, $this->peringkat($respons, '1RM Squat')['diperingkat'][0]['relatif'], 0.000001);
        $teks = preg_replace('/\s+/', ' ', strip_tags(str_replace('</td>', ' </td>', $respons->getContent())));
        $this->assertMatchesRegularExpression('/A01 1,453 × BB 100,00 kg 68,8 kg/', $teks);
        // Kepala kolom BB ada, dan bagian per posisi mencetak BB di samping rasionya juga.
        $respons->assertSee('<th scope="col">BB</th>', false);
        $this->assertGreaterThanOrEqual(2, substr_count($respons->getContent(), 'data-berat>68,8 kg'));
    }

    // ---- Fix 5: cakupan yang ditulis halaman harus cocok dengan cakupan yang ditampilkan ----

    public function test_tanpa_penyaring_halaman_menyebut_semua_posisi_dan_atlet_aktif(): void
    {
        $this->tujuhGerakan();
        $sesi = $this->sesi('2026-10-01');
        foreach ([['A01', 'smash'], ['A02', 'umpan']] as [$kode, $posisi]) {
            $a = $this->atlet($kode, $posisi);
            $this->hasil($sesi, $a, '1RM Squat', 100.0);
            $this->berat($sesi, $a, 70.0);
        }

        $teks = preg_replace('/\s+/', ' ', strip_tags($this->buka(['gerakan' => $this->kunci('1RM Squat')])->assertOk()->getContent()));

        $this->assertStringContainsString('2 atlet aktif', $teks);
        $this->assertStringContainsString('Semua posisi n = 2', $teks);
        $this->assertStringNotContainsString('cocok dengan penyaring', $teks);
        $this->assertStringNotContainsString('dalam penyaring ini', $teks);
    }

    public function test_dengan_penyaring_posisi_judul_dan_cacah_menyebut_himpunan_yang_tersaring(): void
    {
        $this->tujuhGerakan();
        $sesi = $this->sesi('2026-10-01');
        foreach ([['A01', 'smash'], ['A02', 'smash'], ['A03', 'umpan']] as [$kode, $posisi]) {
            $a = $this->atlet($kode, $posisi);
            $this->hasil($sesi, $a, '1RM Squat', 100.0);
            $this->berat($sesi, $a, 70.0);
        }

        $isi = $this->buka(['posisi' => 'smash', 'gerakan' => $this->kunci('1RM Squat')])->assertOk()->getContent();
        $teks = preg_replace('/\s+/', ' ', strip_tags($isi));

        // Dua atlet smash, bukan tiga atlet skuad; peringkatnya sendiri tidak berubah.
        $this->assertStringContainsString('2 atlet cocok dengan penyaring (Smash)', $teks);
        $this->assertStringNotContainsString('2 atlet aktif', $teks);
        $this->assertStringContainsString('Semua posisi dalam penyaring ini (Smash) n = 2', $teks);
        // Tidak ada lagi judul "Semua posisi" polos yang mengaku mencakup seluruh posisi.
        $this->assertStringNotContainsString('Semua posisi n =', $teks);
        $this->assertStringNotContainsString('A03', $teks);
    }

    public function test_dengan_penyaring_gender_judul_menyebut_gendernya(): void
    {
        $this->tujuhGerakan();
        $sesi = $this->sesi('2026-10-01');
        foreach ([['A01', 'L'], ['A02', 'P']] as [$kode, $gender]) {
            $a = $this->atlet($kode, 'smash', $gender);
            $this->hasil($sesi, $a, '1RM Squat', 100.0);
            $this->berat($sesi, $a, 70.0);
        }

        $teks = preg_replace('/\s+/', ' ', strip_tags($this->buka(['gender' => 'P', 'gerakan' => $this->kunci('1RM Squat')])->assertOk()->getContent()));

        $this->assertStringContainsString('1 atlet cocok dengan penyaring (Putri)', $teks);
        $this->assertStringContainsString('Semua posisi dalam penyaring ini (Putri) n = 1', $teks);
    }

    public function test_rasio_tercetak_sama_dengan_1rm_dibagi_bb_yang_tercetak_untuk_setiap_baris(): void
    {
        $this->tujuhGerakan();
        $sesi = $this->sesi('2026-10-01');
        // Desimal kedua 1RM bukan nol: dengan satu desimal, 124,65 / 70,5 dan 124,7 / 70,5 berbeda di digit ketiga.
        $data = [['A01', 124.65, 70.5], ['A02', 98.15, 61.0], ['A03', 128.98, 71.1], ['A04', 107.23, 69.7]];
        foreach ($data as [$kode, $rm, $bb]) {
            $a = $this->atlet($kode);
            $this->hasil($sesi, $a, '1RM Squat', $rm);
            $this->berat($sesi, $a, $bb);
        }

        $isi = $this->buka(['gerakan' => $this->kunci('1RM Squat')])->assertOk()->getContent();
        preg_match('/<section[^>]*aria-labelledby="peringkat-[^"]*"[^>]*>.*?<\/section>/s', $isi, $bagian);
        preg_match_all('/<tr>\s*<td>\d+<\/td>\s*<th scope="row"><a[^>]*>(A\d+)<\/a><\/th>\s*<td>([\d.,]+) × BB<\/td>\s*<td[^>]*data-satu-rm>([\d.,]+) kg<\/td>\s*<td[^>]*data-berat>([\d.,]+) kg<\/td>/s', $bagian[0], $m, PREG_SET_ORDER);
        $this->assertCount(4, $m);

        $angka = fn (string $t): float => (float) str_replace(',', '.', str_replace('.', '', $t));
        foreach ($m as [, $kode, $rasio, $rm, $bb]) {
            // 1RM tercetak dua desimal: persis nilai simpanan, jadi pembagian tercetak = rasio tercetak.
            $this->assertMatchesRegularExpression('/^\d+,\d{2}$/', $rm, $kode);
            $this->assertSame($rasio, number_format($angka($rm) / $angka($bb), 3, ',', '.'), "Rasio {$kode} tidak bisa dihitung ulang dari angka di halaman.");
        }
    }

    // ---- Pemilih gerakan ----

    /**
     * Kunci karangan berarti "belum memilih", bukan halaman kosong tanpa
     * penjelasan dan bukan galat. Pelatih yang menerima tautan rusak harus
     * mendarat di tampilan awal yang masih berguna.
     *
     * @return array<string, array{string}>
     */
    public static function gerakanTakSah(): array
    {
        return [
            'kunci karangan' => ['99-'],
            'bukan kunci' => ['squat'],
            'kosong' => [''],
            'sisi yang tidak ada' => ['1-tengah'],
        ];
    }

    #[DataProvider('gerakanTakSah')]
    public function test_gerakan_tak_sah_dianggap_belum_memilih(string $gerakan): void
    {
        $this->tujuhGerakan();
        $sesi = $this->sesi('2026-10-01');
        $a = $this->atlet('A01');
        $this->hasil($sesi, $a, '1RM Squat', 100);
        $this->berat($sesi, $a, 50);

        $respons = $this->buka(['gerakan' => $gerakan])->assertOk();

        $this->assertNull($respons->viewData('gerakan'));
        $this->assertCount(0, $respons->viewData('peringkat'));
        // Gerakan karangan berarti belum memilih: halaman jatuh ke tampilan bawaan, tabel 1RM ala Excel.
        $this->assertSame('1rm', $respons->viewData('tampilkan'));
        $respons->assertSee('1RM per gerakan (kg)');
    }

    public function test_gerakan_berbentuk_larik_tidak_meledakkan_halaman(): void
    {
        $this->tujuhGerakan();
        $this->sesi('2026-10-01');

        $respons = $this->buka(['gerakan' => ['1-']])->assertOk();

        $this->assertNull($respons->viewData('gerakan'));
    }

    /**
     * Memilih gerakan tidak boleh diam-diam mengembalikan penyaring lain ke
     * keadaan awal. Pelatih yang sudah menyetel sesi, posisi, dan persen lalu
     * mengklik satu gerakan akan kehilangan ketiganya kalau tautannya polos.
     */
    public function test_tautan_pemilih_membawa_serta_penyaring_lain(): void
    {
        $this->tujuhGerakan();
        $sesi = $this->sesi('2026-10-01');
        $a = $this->atlet('A01', 'smash');
        $this->hasil($sesi, $a, '1RM Squat', 100);
        $this->berat($sesi, $a, 50);

        $isi = $this->buka(['tampilkan' => 'beban', 'persen' => '85', 'posisi' => 'smash', 'gender' => 'L'])->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/href="[^"]*persen=85[^"]*"/', $isi);
        $this->assertMatchesRegularExpression('/href="[^"]*posisi=smash[^"]*"/', $isi);
        $this->assertMatchesRegularExpression('/href="[^"]*gender=L[^"]*"/', $isi);
        $this->assertMatchesRegularExpression('/href="[^"]*tampilkan=relatif[^"]*"/', $isi);

        // Di tampilan relatif, pengurut gerakan membawa penyaring lain sebagai isian tersembunyi.
        $relatif = $this->buka(['tampilkan' => 'beban', 'persen' => '85', 'posisi' => 'smash', 'gender' => 'L', 'tampilkan' => 'relatif'])->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<input type="hidden" name="persen" value="85">/', $relatif);
        $this->assertMatchesRegularExpression('/<option value="'.preg_quote($this->kunci('1RM Squat'), '/').'" selected/', $relatif);
    }

    public function test_peringkat_hanya_ada_di_tampilan_relatif(): void
    {
        $this->tujuhGerakan();
        // Tanpa gerakan terpilih bagian peringkat tidak dirender; tombol tutup
        // hanya punya arti sesudah satu gerakan dibuka.
        $sesi = $this->sesi('2026-10-01');
        $a = $this->atlet('A01');
        $this->hasil($sesi, $a, '1RM Squat', 100);
        $this->berat($sesi, $a, 50);

        // Peringkat hanya dirender di tampilan relatif; tampilan beban tidak memuatnya.
        $this->assertCount(0, $this->buka()->assertOk()->viewData('peringkat'));
        $this->assertCount(1, $this->buka(['tampilkan' => 'relatif'])->assertOk()->viewData('peringkat'));
    }

    /** Keterangan cara baca ikut dilipat; tampilan awal tidak perlu menjelaskan tabel yang belum ada. */
    public function test_keterangan_cara_baca_hanya_muncul_bersama_tabelnya(): void
    {
        $this->tujuhGerakan();
        // Tanpa gerakan terpilih tabel peringkat tidak dirender, jadi
        // keterangan cara bacanya pun tidak boleh ada.
        $sesi = $this->sesi('2026-10-01');
        $a = $this->atlet('A01');
        $this->hasil($sesi, $a, '1RM Squat', 100);
        $this->berat($sesi, $a, 50);

        $this->buka()->assertOk()->assertDontSee('Kekuatan relatif = 1RM ÷ berat badan');
        $this->buka(['gerakan' => $this->kunci('1RM Squat')])->assertOk()->assertSee('Kekuatan relatif = 1RM ÷ berat badan');
    }

    // ---- Tampilan utama mengikuti sheet "1 RM" Excel ----

    public function test_bawaan_adalah_tabel_1rm_seperti_excel(): void
    {
        $this->tujuhGerakan();
        $sesi = $this->sesi('2026-10-01');
        $this->hasil($sesi, $this->atlet('A01'), '1RM Squat', 124.7);

        $respons = $this->buka()->assertOk();

        $this->assertSame('1rm', $respons->viewData('tampilkan'));
        $respons->assertSee('1RM per gerakan (kg)')->assertSee('124,7')
            // Analisis di luar Excel tetap ada, tetapi dilipat.
            ->assertSee('Analisis tambahan (tidak ada di Excel)')
            ->assertSee('tampilkan=relatif', false)->assertDontSee('tampilkan=persen', false);
        $this->assertCount(0, $respons->viewData('peringkat'));
    }

    public function test_kalkulator_satu_gerakan_95_sampai_50_persen(): void
    {
        $this->tujuhGerakan();
        $sesi = $this->sesi('2026-10-01');
        $this->hasil($sesi, $this->atlet('A01'), '1RM Squat', 100);

        $respons = $this->buka(['tampilkan' => 'kalkulator', 'gerakan' => $this->kunci('1RM Squat')])->assertOk();

        $this->assertSame($this->kunci('1RM Squat'), $respons->viewData('kalkulator')['kunci']);
        // Sepuluh kolom persen, sama dengan kolom Y sampai AK Excel.
        $respons->assertSeeInOrder(['95%', '90%', '85%', '80%', '75%', '70%', '65%', '60%', '55%', '50%'])
            ->assertSeeInOrder(['95,0', '90,0', '85,0', '80,0', '75,0', '70,0', '65,0', '60,0', '55,0', '50,0']);
    }

    public function test_kalkulator_tanpa_gerakan_memakai_gerakan_pertama_dan_bisa_dibulatkan(): void
    {
        $this->tujuhGerakan();
        $sesi = $this->sesi('2026-10-01');
        $this->hasil($sesi, $this->atlet('A01'), '1RM Squat', 103.2);

        $respons = $this->buka(['tampilkan' => 'kalkulator', 'bulat' => '2.5'])->assertOk();

        $this->assertSame('1RM Squat', $respons->viewData('kalkulator')['nama']);
        // 103,2 x 95% = 98,04 -> kelipatan 2,5 terdekat 97,5.
        // Yang tampil di sel 97,5; 98,0 hanya ada sebagai angka "sebelum dibulatkan".
        $respons->assertSee('97,5')->assertSee('Sebelum dibulatkan: 98,0 kg');
        $this->assertDoesNotMatchRegularExpression('/sp-beban-nilai">\s*(<span[^>]*>.<\/span>)?\s*98,0/', $respons->getContent());
    }

    public function test_pembulatan_diberi_warna_menurut_arahnya(): void
    {
        $this->tujuhGerakan();
        $sesi = $this->sesi('2026-10-01');
        // 100 kg, kelipatan 5: 95% = 95 (tepat), 85% = 85 (tepat)...
        // 103 kg: 95% = 97,85 -> 100 (naik); 90% = 92,7 -> 95 (naik); 80% = 82,4 -> 80 (turun).
        $this->hasil($sesi, $this->atlet('A01'), '1RM Squat', 103);

        $isi = $this->buka(['tampilkan' => 'kalkulator', 'bulat' => '5'])->assertOk()->getContent();

        $this->assertStringContainsString('dibulatkan naik', $isi);
        $this->assertMatchesRegularExpression('/data-bulat="naik" title="Sebelum dibulatkan: 97,9 kg"/', $isi);
        $this->assertMatchesRegularExpression('/data-bulat="turun" title="Sebelum dibulatkan: 82,4 kg"/', $isi);
        // Tanpa pembulatan tidak ada warna arah, karena memang tidak ada yang dibulatkan.
        $this->assertStringNotContainsString('data-bulat=', $this->buka(['tampilkan' => 'kalkulator'])->getContent());
    }
}
