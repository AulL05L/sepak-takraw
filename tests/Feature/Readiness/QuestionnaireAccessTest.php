<?php

namespace Tests\Feature\Readiness;

use App\Enums\Role;
use App\Models\ReadinessQuestionnaire;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Hanya pelatih fisik yang boleh mengatur kuesioner readiness.
 */
class QuestionnaireAccessTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{Role, int}> */
    public static function peran(): array
    {
        return [
            'pelatih fisik' => [Role::PelatihFisik, 200],
            'pelatih teknik' => [Role::PelatihTeknik, 403],
            'atlet' => [Role::Atlet, 403],
            'manajemen' => [Role::Manajemen, 403],
        ];
    }

    #[DataProvider('peran')]
    public function test_akses_daftar_kuesioner(Role $role, int $status): void
    {
        $user = User::factory()->role($role)->create();

        $this->actingAs($user)->get('/kuesioner')->assertStatus($status);
    }

    #[DataProvider('peran')]
    public function test_membuat_kuesioner(Role $role, int $status): void
    {
        $user = User::factory()->role($role)->create();

        $response = $this->actingAs($user)->post('/kuesioner', [
            'title' => 'Readiness Harian',
            'questions' => [
                ['text' => 'Kualitas tidur', 'scale_min' => 1, 'scale_max' => 5, 'higher_is_better' => 1],
            ],
        ]);

        if ($status === 200) {
            $response->assertRedirect();
            $this->assertDatabaseCount('readiness_questionnaires', 1);
        } else {
            $response->assertStatus(403);
            $this->assertDatabaseCount('readiness_questionnaires', 0);
        }
    }

    #[DataProvider('peran')]
    public function test_mengunci_kuesioner(Role $role, int $status): void
    {
        $user = User::factory()->role($role)->create();
        $kuesioner = ReadinessQuestionnaire::factory()->active()->create();

        $response = $this->actingAs($user)->post("/kuesioner/{$kuesioner->id}/kunci");

        if ($status === 200) {
            $response->assertRedirect();
            $this->assertNotNull($kuesioner->refresh()->locked_at);
        } else {
            $response->assertStatus(403);
            $this->assertNull($kuesioner->refresh()->locked_at);
        }
    }
}
