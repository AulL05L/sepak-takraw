<?php

namespace Tests\Feature\Dashboard;

use App\Enums\ReadinessStatus;
use App\Enums\Role;
use App\Http\Controllers\Dashboard\RecoveryController;
use App\Models\Athlete;
use App\Models\ReadinessEntry;
use App\Models\Setting;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Rekap pemulihan tim dan halaman Dasar ilmiah.
 */
class RecoveryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-23 06:00 Asia/Jakarta');
        Setting::flushMemo();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Setting::flushMemo();
        parent::tearDown();
    }

    private function entri(Athlete $atlet, ReadinessStatus $status, ?ReadinessStatus $tanpaKeluhan = null, array $atribut = []): ReadinessEntry
    {
        return ReadinessEntry::factory()->create(array_merge([
            'athlete_id' => $atlet->id,
            'entry_date' => '2026-11-23',
            'status' => $status,
            'status_tanpa_keluhan' => $tanpaKeluhan ?? $status,
        ], $atribut));
    }

    /** @return array<string, array{Role, int}> */
    public static function peran(): array
    {
        return [
            'pelatih fisik' => [Role::PelatihFisik, 200],
            'pelatih teknik' => [Role::PelatihTeknik, 200],
            'atlet' => [Role::Atlet, 403],
        ];
    }

    #[DataProvider('peran')]
    public function test_akses_rekap_sesuai_peran(Role $peran, int $status): void
    {
        $this->actingAs(User::factory()->role($peran)->create())->get('/dasbor/pemulihan')->assertStatus($status);
    }

    public function test_menghitung_arah_hari_ini_dan_mendaftar_tindak_lanjut(): void
    {
        $merah = Athlete::factory()->create(['code' => 'A01']);
        $kuning = Athlete::factory()->create(['code' => 'A02']);
        Athlete::factory()->create(['code' => 'A03']);
        $this->entri($merah, ReadinessStatus::Merah);
        $this->entri($kuning, ReadinessStatus::Kuning);

        $r = $this->actingAs(User::factory()->role(Role::PelatihFisik)->create())->get('/dasbor/pemulihan');

        $r->assertOk()->assertSee('2 dari 3 atlet sudah mengisi');
        $r->assertSeeInOrder(['Perlu ditindaklanjuti', 'A01', 'Pemulihan dulu', 'A02', 'Kurangi beban']);
        $r->assertSee('Saran untuk sesi tim hari ini');
    }

    public function test_pelatih_teknik_menerima_arah_tanpa_keluhan(): void
    {
        $a = Athlete::factory()->create(['code' => 'A01']);
        // Merah hanya karena keluhan bercatatan; tanpa keluhan ia hijau.
        $this->entri($a, ReadinessStatus::Merah, ReadinessStatus::Hijau, ['complaint' => true, 'complaint_note' => 'Nyeri lutut']);

        $teknik = $this->actingAs(User::factory()->role(Role::PelatihTeknik)->create())->get('/dasbor/pemulihan');
        $teknik->assertOk()->assertDontSee('Nyeri lutut')->assertSee('Tidak ada atlet yang perlu beban dikurangi');

        $fisik = $this->actingAs(User::factory()->role(Role::PelatihFisik)->create())->get('/dasbor/pemulihan');
        $fisik->assertSeeInOrder(['Perlu ditindaklanjuti', 'A01', 'Pemulihan dulu']);
    }

    public function test_mengikuti_cabor_aktif(): void
    {
        $this->entri(Athlete::factory()->create(['code' => 'A01']), ReadinessStatus::Merah);
        $this->entri(Athlete::factory()->create(['code' => 'A02', 'sport' => 'pencak_silat', 'position' => 'seni']), ReadinessStatus::Merah);
        // Sejak 20 Desember 2026 hanya Pengelola yang memilih cabor; pelatih terkunci.
        $fisik = User::factory()->role(Role::Pengelola)->create();

        $this->actingAs($fisik)->post('/cabor-aktif', ['cabor' => 'pencak_silat']);

        $this->actingAs($fisik)->get('/dasbor/pemulihan')
            ->assertSee('Pencak Silat')->assertSee('A02')->assertDontSee('>A01<', false);
    }

    public function test_saran_tim_muncul_hanya_bila_cukup_banyak_atlet(): void
    {
        $hitung = ['pulihkan' => 0, 'kurangi' => 1, 'lanjut' => 9, 'belum' => 0, 'belum_isi' => 0];
        $this->assertSame([], RecoveryController::saranTim($hitung, 10, ['tidur' => 2]));

        $hitung = ['pulihkan' => 1, 'kurangi' => 3, 'lanjut' => 6, 'belum' => 0, 'belum_isi' => 0];
        $saran = RecoveryController::saranTim($hitung, 10, ['tidur' => 5]);
        $this->assertCount(3, $saran);
        $this->assertSame('4 dari 10', $saran[0]['angka']);
        $this->assertSame('5 atlet', $saran[2]['angka']);
        $this->assertStringContainsString('tidur', $saran[2]['siapa']);
    }

    public function test_dasar_ilmiah_terbuka_dan_memakai_ambang_mesin(): void
    {
        $this->actingAs(User::factory()->role(Role::PelatihTeknik)->create())->get('/dasar-ilmiah')
            ->assertOk()
            ->assertSee('Keputusan pelatih')
            ->assertSee('Di atas 1,5 berarti beban naik terlalu cepat')
            ->assertSee('Gabbett, T. J. (2016)');
    }

    public function test_slider_fakta_dasar_ilmiah_memakai_ambang_mesin(): void
    {
        $this->actingAs(User::factory()->role(Role::PelatihTeknik)->create())->get('/dasar-ilmiah')
            ->assertOk()
            ->assertSee('aria-roledescription="carousel"', false)
            ->assertSee('ACWR &gt; 1,5', false)
            ->assertSee('Fakta berikutnya')
            ->assertSee('Hentikan geser otomatis');
    }
}
