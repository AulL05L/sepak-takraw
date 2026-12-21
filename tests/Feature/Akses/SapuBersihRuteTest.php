<?php

namespace Tests\Feature\Akses;

use App\Enums\Role;
use App\Models\Anthropometric;
use App\Models\Athlete;
use App\Models\Competition;
use App\Models\SessionParticipation;
use App\Models\TestSession;
use App\Models\TrainingPhase;
use App\Models\TrainingSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;
use Tests\TestCase;

/**
 * Sapu bersih: setiap rute yang menerima satu data bercabor menolak pelatih
 * cabor lain (sakelar kunci nyala). Daftar rute diambil dari router, jadi rute
 * baru dengan parameter yang belum dikenal membuat tes ini gagal, alih-alih
 * lolos diam-diam.
 */
class SapuBersihRuteTest extends TestCase
{
    use RefreshDatabase;

    /** Parameter data global (bukan milik satu cabor) dan rute khusus. */
    private const BUKAN_CABOR = ['questionnaire', 'role'];

    /** latihan.rpe: khusus atlet untuk barisnya sendiri, pelatih selalu 403. */
    private const DIKECUALIKAN = ['latihan.rpe'];

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.kunci_cabor_pelatih' => true]);
    }

    public function test_setiap_rute_berparameter_data_menolak_pelatih_cabor_lain(): void
    {
        $atlet = Athlete::factory()->create(['code' => 'A80', 'sport' => 'panahan']);
        $latihan = TrainingSession::factory()->create(['sport' => 'panahan']);
        $tes = TestSession::factory()->create(['sport' => 'panahan']);

        $data = [
            'athlete' => $atlet,
            'latihan' => $latihan,
            'partisipasi' => SessionParticipation::factory()->create(['training_session_id' => $latihan->id, 'athlete_id' => $atlet->id]),
            'tes' => $tes,
            'antropometri' => Anthropometric::factory()->create(['test_session_id' => $tes->id, 'athlete_id' => $atlet->id]),
            'fase' => TrainingPhase::query()->create(['sport' => 'panahan', 'phase' => 'persiapan_umum', 'start_date' => '2027-01-01', 'end_date' => '2027-01-31']),
            'pertandingan' => Competition::query()->create(['sport' => 'panahan', 'match_date' => '2027-02-01', 'name' => 'Kejurnas']),
        ];

        $pelatih = User::factory()->role(Role::PelatihFisik)->cabor('taekwondo')->create();
        $diperiksa = 0;
        $lolos = [];

        /** @var Route $rute */
        foreach (Router::getRoutes() as $rute) {
            $param = $rute->parameterNames();
            if ($param === [] || in_array($rute->getName(), self::DIKECUALIKAN, true)
                || array_intersect($param, self::BUKAN_CABOR) !== []) {
                continue;
            }

            $tidakDikenal = array_diff($param, array_keys($data));
            $this->assertSame([], array_values($tidakDikenal),
                "Rute {$rute->getName()} punya parameter yang belum dikenal tes sapu bersih: ".implode(', ', $tidakDikenal));

            $url = route($rute->getName(), array_intersect_key($data, array_flip($param)));
            foreach (array_diff($rute->methods(), ['HEAD']) as $method) {
                $status = $this->actingAs($pelatih)->call($method, $url)->getStatusCode();
                $diperiksa++;
                if ($status !== 403) {
                    $lolos[] = "{$method} {$rute->getName()} → {$status}";
                }
            }
        }

        $this->assertSame([], $lolos, 'Rute yang tidak menolak pelatih cabor lain');
        $this->assertGreaterThanOrEqual(25, $diperiksa);
    }
}
