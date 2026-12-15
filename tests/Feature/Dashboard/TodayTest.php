<?php

namespace Tests\Feature\Dashboard;

use App\Enums\ReadinessStatus;
use App\Enums\Role;
use App\Models\Athlete;
use App\Models\ReadinessEntry;
use App\Models\SessionParticipation;
use App\Models\Setting;
use App\Models\TrainingSession;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\ReadinessSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Dasbor Hari Ini: kesiapan seluruh skuad, urut dari yang paling perlu perhatian.
 */
class TodayTest extends TestCase
{
    use RefreshDatabase;

    private const CATATAN = 'Nyeri lutut kanan sejak latihan Selasa';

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

    private function atlet(string $kode, array $atribut = []): Athlete
    {
        return Athlete::factory()->create(['code' => $kode] + $atribut);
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

    private function buka(Role $peran)
    {
        return $this->actingAs(User::factory()->role($peran)->create())->get('/dasbor');
    }

    public function test_urutan_merah_kuning_belum_isi_hijau(): void
    {
        // Dibuat sengaja tidak berurutan dengan kode, supaya urutan datang dari status.
        $this->entri($this->atlet('A01'), ReadinessStatus::Hijau);
        $this->atlet('A02'); // belum mengisi hari ini
        $this->entri($this->atlet('A03'), ReadinessStatus::Kuning);
        $this->entri($this->atlet('A04'), ReadinessStatus::Merah);

        $respons = $this->buka(Role::PelatihFisik)->assertOk();

        $respons->assertSeeInOrder(['A04', 'A03', 'A02', 'A01']);
        $this->assertSame(['A04', 'A03', 'A02', 'A01'], collect($respons->viewData('baris'))->pluck('kode')->all());
    }

    public function test_belum_ada_baseline_berada_di_atas_hijau_dan_di_bawah_belum_isi(): void
    {
        $this->entri($this->atlet('A01'), ReadinessStatus::Hijau);
        $this->entri($this->atlet('A02'), ReadinessStatus::BelumAdaBaseline, null, ['baseline_n' => 9]);
        $this->atlet('A03');

        $kode = collect($this->buka(Role::PelatihFisik)->viewData('baris'))->pluck('kode')->all();

        $this->assertSame(['A03', 'A02', 'A01'], $kode);
    }

    public function test_dalam_satu_kelompok_urut_menurut_kode_atlet(): void
    {
        $this->entri($this->atlet('A09'), ReadinessStatus::Merah);
        $this->entri($this->atlet('A02'), ReadinessStatus::Merah);
        $this->entri($this->atlet('A05'), ReadinessStatus::Merah);

        $kode = collect($this->buka(Role::PelatihFisik)->viewData('baris'))->pluck('kode')->all();

        $this->assertSame(['A02', 'A05', 'A09'], $kode);
    }

    public function test_belum_ada_baseline_tampil_abu_bukan_hijau(): void
    {
        $atlet = $this->atlet('A07');
        $this->entri($atlet, ReadinessStatus::BelumAdaBaseline, null, ['baseline_n' => 9]);

        $respons = $this->buka(Role::PelatihFisik)->assertOk();

        // Teks harus ada di dalam baris atletnya, bukan di kartu ringkasan yang selalu memuatnya.
        $this->assertMatchesRegularExpression(
            '/<li[^>]*data-status="belum_ada_baseline".*?A07.*?Belum ada baseline.*?<\/li>/s',
            $respons->getContent()
        );
        $respons->assertDontSee('data-status="hijau"', false);
        // Bukan "belum isi": ia sudah mengisi, baselinenya saja yang belum cukup.
        $respons->assertDontSee('data-status="belum_isi"', false);
    }

    public function test_belum_isi_dan_belum_ada_baseline_adalah_dua_keadaan(): void
    {
        $this->atlet('A01'); // tanpa entri
        $this->entri($this->atlet('A02'), ReadinessStatus::BelumAdaBaseline, null, ['baseline_n' => 3]);

        $respons = $this->buka(Role::PelatihFisik)->assertOk();

        $html = $respons->getContent();
        $this->assertMatchesRegularExpression('/<li[^>]*data-status="belum_isi".*?A01.*?Belum mengisi.*?<\/li>/s', $html);
        $this->assertMatchesRegularExpression('/<li[^>]*data-status="belum_ada_baseline".*?A02.*?Belum ada baseline.*?<\/li>/s', $html);
        $this->assertSame(
            ['A01' => 'Belum mengisi', 'A02' => 'Belum ada baseline'],
            collect($respons->viewData('baris'))->pluck('label', 'kode')->sortKeys()->all()
        );
    }

    public function test_urutan_lengkap_lima_kelompok(): void
    {
        // Kode sengaja dibalik terhadap urutan yang benar.
        $this->entri($this->atlet('A01'), ReadinessStatus::Hijau);
        $this->entri($this->atlet('A02'), ReadinessStatus::BelumAdaBaseline, null, ['baseline_n' => 5]);
        $this->atlet('A03'); // belum isi
        $this->entri($this->atlet('A04'), ReadinessStatus::Kuning);
        $this->entri($this->atlet('A05'), ReadinessStatus::Merah);

        $respons = $this->buka(Role::PelatihFisik)->assertOk();

        $this->assertSame(
            ['A05:merah', 'A04:kuning', 'A03:belum_isi', 'A02:belum_ada_baseline', 'A01:hijau'],
            collect($respons->viewData('baris'))->map(fn ($b) => $b['kode'].':'.$b['status'])->all()
        );
    }

    public function test_atlet_nonaktif_tidak_muncul_dan_tidak_ikut_hitungan(): void
    {
        $this->entri($this->atlet('A01'), ReadinessStatus::Hijau);
        $this->entri($this->atlet('A98', ['is_active' => false]), ReadinessStatus::Hijau);
        $this->entri($this->atlet('A99', ['is_active' => false]), ReadinessStatus::Merah);

        $respons = $this->buka(Role::PelatihFisik)->assertOk();

        $respons->assertSee('A01');
        $respons->assertDontSee('A98');
        $respons->assertDontSee('A99');

        $total = $respons->viewData('total');
        $this->assertSame(1, $total['semua']);
        $this->assertSame(1, $total[ReadinessStatus::Hijau->value]);
        $this->assertSame(0, $total[ReadinessStatus::Merah->value]);
        $this->assertSame(0, $total['belum_isi']);
        $this->assertCount(1, $respons->viewData('baris'));
    }

    public function test_atlet_nonaktif_tanpa_entri_tidak_dihitung_belum_isi(): void
    {
        $this->entri($this->atlet('A01'), ReadinessStatus::Hijau);
        $this->atlet('A98', ['is_active' => false]);

        $total = $this->buka(Role::PelatihFisik)->assertOk()->viewData('total');

        $this->assertSame(0, $total['belum_isi']);
        $this->assertSame(1, $total['semua']);
    }

    public function test_entri_kemarin_tidak_dihitung_sebagai_hari_ini(): void
    {
        $atlet = $this->atlet('A01');
        $this->entri($atlet, ReadinessStatus::Hijau, null, ['entry_date' => '2026-11-22']);

        $respons = $this->buka(Role::PelatihFisik)->assertOk();

        $respons->assertSee('data-status="belum_isi"', false);
        $this->assertSame(0, $respons->viewData('total')[ReadinessStatus::Hijau->value]);
    }

    public function test_pukul_enam_wib_menampilkan_hari_ini_bukan_kemarin(): void
    {
        // 06.00 WIB = 23.00 UTC hari sebelumnya; entri hari ini harus tetap terbaca.
        Carbon::setTestNow('2026-11-22 23:00 UTC');
        $this->entri($this->atlet('A01'), ReadinessStatus::Merah);

        $this->buka(Role::PelatihFisik)->assertOk()->assertSee('data-status="merah"', false);
    }

    public function test_pelatih_teknik_tidak_melihat_kolom_keluhan(): void
    {
        $this->entri($this->atlet('A01'), ReadinessStatus::Merah, ReadinessStatus::Hijau, [
            'complaint' => true,
            'complaint_note' => self::CATATAN,
        ]);

        $respons = $this->buka(Role::PelatihTeknik)->assertOk();

        $respons->assertDontSee(self::CATATAN);
        $respons->assertDontSee('Nyeri lutut');
        $respons->assertDontSee('keluhan', false);
        $respons->assertDontSee('Keluhan', false);
        $respons->assertDontSee('complaint', false);
    }

    public function test_pelatih_fisik_melihat_keluhan(): void
    {
        $this->entri($this->atlet('A01'), ReadinessStatus::Merah, ReadinessStatus::Hijau, [
            'complaint' => true,
            'complaint_note' => self::CATATAN,
        ]);

        $this->buka(Role::PelatihFisik)->assertOk()->assertSee(self::CATATAN);
    }

    public function test_pelatih_teknik_melihat_status_tanpa_keluhan(): void
    {
        $this->entri($this->atlet('A01'), ReadinessStatus::Merah, ReadinessStatus::Hijau, [
            'complaint' => true,
            'complaint_note' => self::CATATAN,
        ]);

        $teknik = $this->buka(Role::PelatihTeknik)->assertOk();
        $teknik->assertSee('data-status="hijau"', false);
        $teknik->assertDontSee('data-status="merah"', false);
        $this->assertSame(1, $teknik->viewData('total')[ReadinessStatus::Hijau->value]);
        $this->assertSame(0, $teknik->viewData('total')[ReadinessStatus::Merah->value]);

        // Pelatih fisik pada data yang sama melihat merah.
        $fisik = $this->buka(Role::PelatihFisik)->assertOk();
        $fisik->assertSee('data-status="merah"', false);
        $fisik->assertDontSee('data-status="hijau"', false);
    }

    public function test_urutan_pelatih_teknik_mengikuti_status_tanpa_keluhan(): void
    {
        // A01 merah karena keluhan, tapi bagi pelatih teknik ia hijau dan harus
        // turun di bawah A02 yang kuning; kalau tidak, posisinya membocorkan keluhan.
        $this->entri($this->atlet('A01'), ReadinessStatus::Merah, ReadinessStatus::Hijau, ['complaint' => true]);
        $this->entri($this->atlet('A02'), ReadinessStatus::Kuning);

        $teknik = collect($this->buka(Role::PelatihTeknik)->viewData('baris'))->pluck('kode')->all();
        $fisik = collect($this->buka(Role::PelatihFisik)->viewData('baris'))->pluck('kode')->all();

        $this->assertSame(['A02', 'A01'], $teknik);
        $this->assertSame(['A01', 'A02'], $fisik);
    }

    public function test_atlet_tidak_bisa_membuka_dasbor_tim(): void
    {
        $atlet = $this->atlet('A01');
        $akun = User::factory()->forAthlete($atlet)->create();

        $this->actingAs($akun)->get('/dasbor')->assertForbidden();
    }

    public function test_manajemen_tidak_bisa_membuka_dasbor_per_atlet(): void
    {
        $this->buka(Role::Manajemen)->assertForbidden();
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        $this->get('/dasbor')->assertRedirect('/login');
    }

    public function test_kolom_beban_tujuh_hari_menjumlahkan_beban_dan_nol_bila_kosong(): void
    {
        $a = $this->atlet('A01');
        $this->atlet('A02');

        // 90 menit x RPE 7 = 630 hari ini, 90 x 5 = 450 enam hari lalu (masih dalam jendela).
        $hariIni = TrainingSession::factory()->create(['session_date' => '2026-11-23', 'duration_minutes' => 90]);
        $enamLalu = TrainingSession::factory()->create(['session_date' => '2026-11-17', 'duration_minutes' => 90]);
        // Tujuh hari lalu sudah di luar jendela.
        $diLuar = TrainingSession::factory()->create(['session_date' => '2026-11-16', 'duration_minutes' => 90]);

        SessionParticipation::factory()->create(['training_session_id' => $hariIni->id, 'athlete_id' => $a->id, 'rpe' => 7]);
        SessionParticipation::factory()->create(['training_session_id' => $enamLalu->id, 'athlete_id' => $a->id, 'rpe' => 5]);
        SessionParticipation::factory()->create(['training_session_id' => $diLuar->id, 'athlete_id' => $a->id, 'rpe' => 10]);

        $respons = $this->buka(Role::PelatihFisik)->assertOk();

        $beban = collect($respons->viewData('baris'))->pluck('beban', 'kode');
        $this->assertSame(1080, $beban['A01']);
        $this->assertSame(0, $beban['A02']);
    }

    public function test_penanda_ambang_sementara_tampil_sampai_berujukan(): void
    {
        $this->seed(ReadinessSettingsSeeder::class);
        Setting::flushMemo();

        $this->buka(Role::PelatihFisik)->assertOk()->assertSee('Ambang warna masih sementara');

        Setting::put('readiness.ambang_berujukan', true);

        $this->buka(Role::PelatihFisik)->assertOk()->assertDontSee('Ambang warna masih sementara');
    }

    public function test_hero_menghitung_yang_sudah_mengisi_dan_tombol_ingatkan(): void
    {
        $this->entri($this->atlet('A01'), ReadinessStatus::Merah);
        $this->entri($this->atlet('A02'), ReadinessStatus::Hijau);
        $this->atlet('A03');

        $respons = $this->buka(Role::PelatihFisik)->assertOk();

        $respons->assertSee('2 dari 3 atlet Sepak Takraw sudah mengisi hari ini');
        // Jumlah merah ada di lencana dan kartu; kalimat hero tidak mengulangnya.
        $respons->assertSee('1 atlet perlu dicek');
        $respons->assertDontSee('atlet berstatus merah');
        $respons->assertSee('1 atlet belum mengisi, jadi statusnya belum diketahui.');
        $respons->assertSee('Ingatkan 1 atlet');
        $respons->assertSee('data-salin="Pengingat kesiapan harian: A03 belum mengisi', false);
        // Kartu hitungan yang tidak nol membawa ke kelompoknya; kartu nol bukan tautan.
        $respons->assertSee('href="#perlu-dilihat"', false)
            ->assertSee('href="#belum-mengisi"', false)
            ->assertSee('href="#hijau"', false)
            ->assertDontSee('href="#belum-ada-baseline"', false);
    }

    public function test_tanpa_isian_hero_menunggu_data(): void
    {
        $this->atlet('A01');

        $respons = $this->buka(Role::PelatihFisik)->assertOk();

        $respons->assertSee('Menunggu data');
        $respons->assertSee('0 dari 1 atlet Sepak Takraw sudah mengisi hari ini');
        $respons->assertSee('href="#belum-mengisi"', false);
        $respons->assertDontSee('id="perlu-dilihat"', false);
    }

    public function test_kartu_perhatian_menyebut_selisih_skor_dari_kemarin(): void
    {
        $a = $this->atlet('A01');
        $this->entri($a, ReadinessStatus::Hijau, null, ['entry_date' => '2026-11-22', 'score' => 4.20]);
        $this->entri($a, ReadinessStatus::Merah, null, ['score' => 3.40]);

        $this->buka(Role::PelatihFisik)->assertOk()
            ->assertSee('Skor turun 0,80 poin dari kemarin.')
            ->assertSee('Buka profil A01');
    }

    public function test_tanpa_perhatian_beban_yang_menonjol_ditandai(): void
    {
        $tinggi = $this->atlet('A01');
        $this->atlet('A02');
        $this->atlet('A03');

        $sesi = TrainingSession::factory()->create(['session_date' => '2026-11-23', 'duration_minutes' => 100]);
        SessionParticipation::factory()->create(['training_session_id' => $sesi->id, 'athlete_id' => $tinggi->id, 'rpe' => 9]);

        $this->buka(Role::PelatihFisik)->assertOk()
            ->assertSee('Beban latihan 7 hari')
            ->assertSee('Beban tinggi')
            ->assertSee('Beban rendah');
    }

    /**
     * Skuad dengan beban latihan dan keluhan, supaya N+1 pada beban (sesi),
     * pada entri, atau pada pengecekan hak keluhan per atlet ikut terhitung.
     */
    private function isiSkuad(int $jumlah): void
    {
        Athlete::query()->delete();
        TrainingSession::query()->delete();

        $sesi = [
            TrainingSession::factory()->create(['session_date' => '2026-11-23']),
            TrainingSession::factory()->create(['session_date' => '2026-11-21']),
            TrainingSession::factory()->create(['session_date' => '2026-11-18']),
        ];

        foreach (range(1, $jumlah) as $i) {
            $atlet = $this->atlet(sprintf('B%02d', $i));
            $this->entri($atlet, ReadinessStatus::Merah, ReadinessStatus::Hijau, [
                'complaint' => $i % 2 === 0,
                'complaint_note' => $i % 2 === 0 ? self::CATATAN : null,
            ]);
            foreach ($sesi as $s) {
                SessionParticipation::factory()->create([
                    'training_session_id' => $s->id,
                    'athlete_id' => $atlet->id,
                    'rpe' => 6,
                ]);
            }
        }
    }

    private function hitungQuery(Role $peran): int
    {
        $user = User::factory()->role($peran)->create();

        // Memo Setting hidup antar permintaan; tanpa ini hitungan pertama ikut membayar query-nya.
        Setting::flushMemo();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($user)->get('/dasbor')->assertOk();
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $n;
    }

    public function test_jumlah_query_tidak_tumbuh_bersama_jumlah_atlet(): void
    {
        foreach ([Role::PelatihFisik, Role::PelatihTeknik] as $peran) {
            $this->isiSkuad(3);
            $kecil = $this->hitungQuery($peran);

            $this->isiSkuad(24);
            $besar = $this->hitungQuery($peran);

            $this->assertSame($kecil, $besar, "Query tumbuh bersama jumlah atlet untuk {$peran->value}.");
        }
    }
}
