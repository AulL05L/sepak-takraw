<?php

namespace Tests\Feature\Laporan;

use App\Enums\Role;
use App\Models\Athlete;
use App\Models\TestItem;
use App\Models\TestResult;
use App\Models\TestSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Laporan kondisi fisik bisa memakai sesi tes yang dipilih, bukan hanya yang terakhir.
 */
class PilihSesiLaporanTest extends TestCase
{
    use RefreshDatabase;

    public function test_laporan_tim_dan_atlet_memakai_sesi_pilihan(): void
    {
        $a = Athlete::factory()->create();
        $item = TestItem::factory()->create(['is_active' => true]);
        $lama = TestSession::factory()->create(['test_date' => '2026-10-01', 'label' => 'Tes lama']);
        $baru = TestSession::factory()->create(['test_date' => '2026-12-01', 'label' => 'Tes baru']);
        foreach ([$lama, $baru] as $s) {
            TestResult::query()->create(['test_session_id' => $s->id, 'athlete_id' => $a->id, 'test_item_id' => $item->id, 'side' => '', 'inputs' => ['value' => '10'], 'value' => 10]);
        }
        $fisik = User::factory()->role(Role::PelatihFisik)->create();

        $this->actingAs($fisik)->get('/laporan')->assertOk()->assertSee('atlet aktif · Tes baru · 1 Desember 2026');
        $this->actingAs($fisik)->get('/laporan?sesi='.$lama->id)->assertOk()->assertSee('atlet aktif · Tes lama · 1 Oktober 2026');
        $this->actingAs($fisik)->get("/atlet/{$a->id}/laporan?sesi={$lama->id}")->assertOk()->assertSee('name="sesi"', false);
    }
}
