<?php

namespace Tests\Feature\Tests;

use App\Enums\Role;
use App\Models\Anthropometric;
use App\Models\Athlete;
use App\Models\TestItem;
use App\Models\TestResult;
use App\Models\TestSession;
use App\Models\User;
use App\Support\Laporan\LaporanSesiTes;
use App\Support\Tests\SesiTes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Tanggal perkiraan dari impor workbook tidak ditampilkan di mana pun; tanggal asli tetap tampil. */
class TanggalPerkiraanTest extends TestCase
{
    use RefreshDatabase;

    private Athlete $atlet;

    /** @var list<TestSession> */
    private array $sesi = [];

    private function siapkan(string $tanda): void
    {
        $this->atlet = Athlete::factory()->create();
        $item = TestItem::factory()->create(['name' => 'Lompat', 'target_l' => 100, 'target_p' => 100]);
        foreach (['2026-03-05', '2026-05-07'] as $n => $tanggal) {
            $s = TestSession::factory()->create(['test_date' => $tanggal, 'label' => 'Tes '.($n + 1).$tanda]);
            TestResult::factory()->create(['test_session_id' => $s->id, 'athlete_id' => $this->atlet->id, 'test_item_id' => $item->id, 'value' => 70 + $n]);
            Anthropometric::factory()->create(['test_session_id' => $s->id, 'athlete_id' => $this->atlet->id]);
            $this->sesi[] = $s;
        }
    }

    /** @return array<string, array{string}> */
    public static function halaman(): array
    {
        return collect([
            '/tes', '/tes/{s}', '/tes/{s}/atlet/{a}', '/tes/{s}/isi-tabel', '/tes/{s}/antropometri/{t}',
            '/dasbor/biomotor', '/dasbor/ringkasan-tim', '/dasbor/kekuatan',
            '/atlet/{a}/detail', '/atlet/{a}/laporan', '/laporan',
        ])->mapWithKeys(fn (string $h) => [$h => [$h]])->all();
    }

    private function isiHalaman(string $halaman): string
    {
        $alamat = strtr($halaman, [
            '{s}' => $this->sesi[1]->id, '{a}' => $this->atlet->id,
            '{t}' => Anthropometric::query()->where('test_session_id', $this->sesi[1]->id)->value('id'),
        ]);

        return $this->actingAs(User::factory()->role(Role::PelatihFisik)->create())->get($alamat)->assertOk()->getContent();
    }

    #[DataProvider('halaman')]
    public function test_tanggal_perkiraan_tidak_tampil(string $halaman): void
    {
        $this->siapkan(SesiTes::TANDA);
        $isi = $this->isiHalaman($halaman);

        $this->assertStringContainsString('Tes 2', $isi);
        $this->assertStringNotContainsString('tanggal perkiraan', $isi);
        // 5 Mar, 7 Mei, dan tebakan tes berikutnya yang dihitung dari keduanya (9 Jul).
        $this->assertDoesNotMatchRegularExpression('/\b(5 Mar|7 Mei|9 Jul)|>(Mar|Mei)</', $isi);
    }

    #[DataProvider('halaman')]
    public function test_tanggal_asli_tetap_tampil(string $halaman): void
    {
        $this->siapkan('');

        $this->assertMatchesRegularExpression('/\b7 Mei|>Mei</', $this->isiHalaman($halaman));
    }

    public function test_kiriman_google_sheets_tidak_memuat_tanggal_perkiraan(): void
    {
        $this->siapkan(SesiTes::TANDA);

        $this->assertSame('Sepak Takraw · Tes 2', LaporanSesiTes::judulTab($this->sesi[1]));
        $this->assertSame(['Laporan Tes 2', 'Tanggal tes belum pasti'], array_slice(LaporanSesiTes::baris($this->sesi[1])[0], 0, 2));
    }

    /** Mengganti nama saja tidak membuat tanggal perkiraan berubah jadi tanggal resmi; mengganti tanggalnya iya. */
    public function test_tanggal_muncul_lagi_setelah_diisi_dengan_yang_asli(): void
    {
        $this->siapkan(SesiTes::TANDA);
        $s = $this->sesi[0];
        $this->actingAs(User::factory()->role(Role::PelatihFisik)->create());

        $this->get("/tes/{$s->id}/edit")->assertOk()
            ->assertSee('value="Tes 1"', false)
            ->assertSee('Tanggal ini masih perkiraan');

        $this->put("/tes/{$s->id}", ['label' => 'Tes awal', 'test_date' => '2026-03-05'])->assertRedirect();
        $this->assertSame(['Tes awal', true], [$s->fresh()->label, $s->fresh()->tanggal_perkiraan]);

        $this->put("/tes/{$s->id}", ['label' => 'Tes awal', 'test_date' => '2026-03-02'])->assertRedirect();
        $this->assertSame(['Tes awal', false], [$s->fresh()->label, $s->fresh()->tanggal_perkiraan]);
        $this->get("/tes/{$s->id}")->assertSee('2 Maret 2026');
    }
}
