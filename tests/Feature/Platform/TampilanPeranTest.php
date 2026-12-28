<?php

namespace Tests\Feature\Platform;

use App\Enums\Attendance;
use App\Enums\ReadinessStatus;
use App\Enums\Role;
use App\Models\Athlete;
use App\Models\ReadinessEntry;
use App\Models\SessionParticipation;
use App\Models\TrainingSession;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Tampilan per peran: tiap peran mendarat di layar tugasnya, dan menunya
 * mengikuti apa yang memang boleh ia kerjakan.
 */
class TampilanPeranTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-11-30 07:00 Asia/Jakarta');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function akunAtlet(): User
    {
        $atlet = Athlete::factory()->create(['code' => 'A01']);

        return User::factory()->forAthlete($atlet)->create();
    }

    private function menu(User $u): string
    {
        $html = $this->actingAs($u)->get('/ganti-sandi')->getContent();
        preg_match('/<nav id="nav-utama".*?<\/nav>/s', $html, $m);

        return html_entity_decode(preg_replace('/\s+/', ' ', strip_tags($m[0] ?? '')));
    }

    // ---- Atlet ----

    public function test_atlet_mendarat_di_beranda_tugasnya(): void
    {
        $u = $this->akunAtlet();

        $this->assertSame('/saya', $u->homePath());
        $this->actingAs($u)->get('/saya')->assertOk()
            ->assertSee('Kesiapan hari ini belum diisi')
            ->assertSee('Isi kesiapan sekarang')
            ->assertSee('0 dari 7 hari diisi');
    }

    public function test_beranda_atlet_setelah_mengisi_dan_rpe_yang_ditagih(): void
    {
        $u = $this->akunAtlet();
        ReadinessEntry::factory()->create([
            'athlete_id' => $u->athlete_id, 'entry_date' => '2026-11-30',
            'status' => ReadinessStatus::Hijau, 'status_tanpa_keluhan' => ReadinessStatus::Hijau,
        ]);
        $sesi = TrainingSession::factory()->create(['session_date' => '2026-11-28', 'label' => 'fisik']);
        SessionParticipation::factory()->create([
            'training_session_id' => $sesi->id, 'athlete_id' => $u->athlete_id,
            'attendance' => Attendance::Hadir, 'rpe' => null,
        ]);

        $this->actingAs($u)->get('/saya')->assertOk()
            ->assertSee('Kesiapan hari ini sudah diisi')
            ->assertDontSee('Isi kesiapan sekarang')
            ->assertSee('1 sesi menunggu RPE')
            ->assertSee('href="'.route('latihan.show', $sesi).'"', false);
    }

    public function test_beranda_atlet_tidak_memuat_atlet_lain(): void
    {
        $u = $this->akunAtlet();
        $lain = Athlete::factory()->create(['code' => 'A99']);
        ReadinessEntry::factory()->create([
            'athlete_id' => $lain->id, 'entry_date' => '2026-11-30',
            'status' => ReadinessStatus::Merah, 'status_tanpa_keluhan' => ReadinessStatus::Merah,
        ]);

        $this->actingAs($u)->get('/saya')->assertOk()->assertDontSee('A99')->assertSee('0 dari 7 hari diisi');
    }

    public function test_peran_lain_yang_membuka_beranda_atlet_dialihkan_ke_berandanya(): void
    {
        $this->actingAs(User::factory()->role(Role::Manajemen)->create())->get('/saya')->assertRedirect('/ringkasan');
    }

    public function test_menu_atlet_mengikuti_tugasnya(): void
    {
        $menu = $this->menu($this->akunAtlet());

        $this->assertStringContainsString('Hari ini Beranda Isi data Kesiapan harian Latihan & RPE Data saya Profil & grafik Hasil tes', $menu);
        $this->assertStringNotContainsString('Readiness', $menu);
    }

    // ---- Pelatih teknik ----

    public function test_pelatih_teknik_mendarat_di_hari_ini_dan_menunya_hanya_membaca(): void
    {
        $u = User::factory()->role(Role::PelatihTeknik)->create();

        $this->assertSame('/dasbor', $u->homePath());
        $menu = $this->menu($u);
        // Ia hanya membaca: butirnya "Latihan", bukan "Catat latihan", dan tanpa grup riset.
        $this->assertStringContainsString('Hari ini Atlet Latihan Tes fisik Jadwal latihan Laporan', $menu);
        $this->assertStringNotContainsString('Catat', $menu);
        $this->assertStringNotContainsString('Riset', $menu);
    }

    public function test_kolom_akun_atlet_hanya_untuk_pelatih_fisik(): void
    {
        Athlete::factory()->create(['code' => 'A01']);

        $this->actingAs(User::factory()->role(Role::PelatihTeknik)->create())->get('/atlet')->assertOk()
            ->assertDontSee('Akun atlet');
        $this->actingAs(User::factory()->role(Role::PelatihFisik)->create())->get('/atlet')->assertOk()
            ->assertSee('Akun atlet');
    }

    // ---- Manajemen ----

    public function test_manajemen_melihat_jumlah_yang_mengisi_tanpa_kode_atlet(): void
    {
        foreach (['A01', 'A02', 'A03', 'A04'] as $i => $kode) {
            $a = Athlete::factory()->create(['code' => $kode, 'position' => 'smash']);
            if ($i < 3) {
                ReadinessEntry::factory()->create([
                    'athlete_id' => $a->id, 'entry_date' => '2026-11-30',
                    'status' => ReadinessStatus::Hijau, 'status_tanpa_keluhan' => ReadinessStatus::Hijau,
                ]);
            }
        }

        $isi = $this->actingAs(User::factory()->role(Role::Manajemen)->create())->get('/ringkasan')->assertOk();

        $isi->assertSee('3 dari 4 atlet sudah mengisi hari ini')->assertDontSee('A01');
        $this->assertStringContainsString('Ringkasan', $this->menu(User::factory()->role(Role::Manajemen)->create()));
    }
}
