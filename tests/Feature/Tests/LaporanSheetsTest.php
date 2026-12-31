<?php

namespace Tests\Feature\Tests;

use App\Enums\Role;
use App\Models\Athlete;
use App\Models\AuditLog;
use App\Models\TestItem;
use App\Models\TestResult;
use App\Models\TestSession;
use App\Models\User;
use App\Support\Laporan\GoogleSheetsClient;
use App\Support\Laporan\LaporanSesiTes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Tandai selesai sesi tes dan kirim laporannya ke Google Sheets.
 *
 * Google tidak pernah dihubungi: Http::fake menangkap ketiga panggilan
 * (token, metadata spreadsheet, tulis nilai). Kunci service account dibuat
 * sekali pakai di sini, jadi tidak ada rahasia di repo.
 */
class LaporanSheetsTest extends TestCase
{
    use RefreshDatabase;

    private User $pelatih;

    private TestSession $sesi;

    private string $kunci;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        $this->pelatih = User::factory()->role(Role::PelatihFisik)->create();
        $this->sesi = TestSession::factory()->create(['test_date' => '2026-11-23', 'label' => 'Tes 5']);

        // PHP Windows tidak menemukan openssl.cnf sendiri; pakai yang dibawa PHP bila ada.
        $cnf = dirname(PHP_BINARY).'/extras/ssl/openssl.cnf';
        $opsi = ['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA] + (is_file($cnf) ? ['config' => $cnf] : []);
        $rsa = openssl_pkey_new($opsi);
        openssl_pkey_export($rsa, $privat, null, is_file($cnf) ? ['config' => $cnf] : []);
        $this->kunci = tempnam(sys_get_temp_dir(), 'gsa');
        file_put_contents($this->kunci, json_encode([
            'type' => 'service_account',
            'client_email' => 'laporan@contoh-proyek.iam.gserviceaccount.com',
            'private_key' => $privat,
            'token_uri' => 'https://oauth2.googleapis.com/token',
        ]));

        config([
            'services.google_sheets.credentials' => $this->kunci,
            'services.google_sheets.spreadsheet_id' => 'SPREADSHEET-UJI',
        ]);
    }

    protected function tearDown(): void
    {
        @unlink($this->kunci);

        parent::tearDown();
    }

    private function palsukanGoogle(array $tabAda = []): void
    {
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'token-uji', 'expires_in' => 3600]),
            'sheets.googleapis.com/v4/spreadsheets/SPREADSHEET-UJI?*' => Http::response([
                'sheets' => array_map(fn ($t, $i) => ['properties' => ['sheetId' => 100 + $i, 'title' => $t]], $tabAda, array_keys($tabAda)),
            ]),
            'sheets.googleapis.com/v4/spreadsheets/SPREADSHEET-UJI:batchUpdate' => Http::response([
                'replies' => [['addSheet' => ['properties' => ['sheetId' => 777]]]],
            ]),
            'sheets.googleapis.com/*' => Http::response([]),
        ]);
    }

    private function isiHasil(): void
    {
        $lompat = TestItem::factory()->create(['name' => 'Vertical jump', 'unit' => 'cm', 'higher_is_better' => true, 'target_l' => 60, 'target_p' => 50, 'order' => 1]);
        $sprint = TestItem::factory()->create(['name' => 'Sprint 20 m', 'unit' => 'detik', 'higher_is_better' => false, 'target_l' => 3.0, 'target_p' => 3.0, 'order' => 2]);
        $a = Athlete::factory()->create(['code' => 'A01', 'gender' => 'L']);

        foreach ([[$lompat, 54.0], [$sprint, 3.2]] as [$item, $nilai]) {
            TestResult::factory()->create([
                'test_session_id' => $this->sesi->id, 'athlete_id' => $a->id,
                'test_item_id' => $item->id, 'side' => '', 'value' => $nilai,
            ]);
        }
    }

    public function test_tandai_selesai_mengirim_laporan_ke_tab_baru(): void
    {
        $this->isiHasil();
        $this->palsukanGoogle();

        $this->actingAs($this->pelatih)->post("/tes/{$this->sesi->id}/selesai")
            ->assertRedirect("/tes/{$this->sesi->id}")
            ->assertSessionHas('status', 'Sesi tes ditandai selesai. Laporan terkirim ke Google Sheets.');

        $this->sesi->refresh();
        $this->assertNotNull($this->sesi->completed_at);
        $this->assertNotNull($this->sesi->sheets_sent_at);
        $this->assertNull($this->sesi->sheets_error);

        // Tab baru dibuat dengan judul sesi, lalu nilainya ditulis.
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), ':batchUpdate')
            && $r['requests'][0]['addSheet']['properties']['title'] === 'Sepak Takraw · Tes 5 · 2026-11-23');
        Http::assertSent(fn (Request $r) => $r->method() === 'PUT' && $r->hasHeader('Authorization', 'Bearer token-uji'));

        $this->assertDatabaseHas('audit_logs', ['action' => 'tes.sesi_selesai']);
    }

    public function test_persen_performance_sama_dengan_aturan_aplikasi(): void
    {
        $this->isiHasil();

        $baris = LaporanSesiTes::baris($this->sesi);
        $kepala = $baris[3];
        $a01 = $baris[4];
        $kol = fn (string $judul) => $a01[array_search($judul, $kepala, true)];

        $this->assertSame('A01', $a01[0]);
        // Tinggi-baik: nilai ÷ target. 54 / 60 = 90%.
        $this->assertSame(90.0, $kol('% Vertical jump'));
        // Rendah-baik: target ÷ nilai, lebih cepat = lebih tinggi. 3,0 / 3,2 = 93,75% → 93,8.
        $this->assertSame(93.8, $kol('% Sprint 20 m'));
        $this->assertSame(91.9, $kol('Rerata % performance'));
        $this->assertSame('0 dari 2', $kol('Tes di bawah 75%'));
    }

    public function test_kirim_ulang_menimpa_tab_yang_sudah_ada(): void
    {
        $this->isiHasil();
        $this->sesi->forceFill(['completed_at' => now()->subDay()])->save();
        $this->palsukanGoogle(['Sepak Takraw · Tes 5 · 2026-11-23']);

        $this->actingAs($this->pelatih)->post("/tes/{$this->sesi->id}/selesai")
            ->assertSessionHas('status', 'Laporan terkirim ke Google Sheets.');

        Http::assertSent(fn (Request $r) => str_contains($r->url(), ':clear'));
        Http::assertNotSent(fn (Request $r) => str_ends_with($r->url(), ':batchUpdate'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'tes.laporan_dikirim_ulang']);
    }

    public function test_galat_google_disimpan_dan_sesi_tetap_selesai(): void
    {
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'token-uji']),
            'sheets.googleapis.com/*' => Http::response(['error' => ['message' => 'The caller does not have permission']], 403),
        ]);

        $this->actingAs($this->pelatih)->post("/tes/{$this->sesi->id}/selesai")
            ->assertSessionHas('status', fn ($s) => str_contains($s, 'GAGAL'));

        $this->sesi->refresh();
        $this->assertNotNull($this->sesi->completed_at);
        $this->assertNull($this->sesi->sheets_sent_at);
        $this->assertStringContainsString('dibagikan ke email service account', $this->sesi->sheets_error);

        $this->actingAs($this->pelatih)->get("/tes/{$this->sesi->id}")
            ->assertSee('Pengiriman terakhir gagal')
            ->assertSee('Kirim ulang laporan');
    }

    public function test_tanpa_konfigurasi_sesi_tetap_bisa_ditandai_selesai(): void
    {
        config(['services.google_sheets.credentials' => null]);
        Http::fake();

        $this->actingAs($this->pelatih)->post("/tes/{$this->sesi->id}/selesai")
            ->assertSessionHas('status', fn ($s) => str_contains($s, 'belum disetel'));

        $this->assertNotNull($this->sesi->refresh()->completed_at);
        Http::assertNothingSent();
        $this->assertFalse(GoogleSheetsClient::dariKonfigurasi()->siap());
    }

    public function test_pelatih_teknik_tidak_bisa_menandai_selesai(): void
    {
        Http::fake();

        $this->actingAs(User::factory()->role(Role::PelatihTeknik)->create())
            ->post("/tes/{$this->sesi->id}/selesai")->assertForbidden();

        $this->assertNull($this->sesi->refresh()->completed_at);
        Http::assertNothingSent();
        $this->assertSame(0, AuditLog::query()->count());
    }

    public function test_tombol_hanya_untuk_yang_boleh_mengubah(): void
    {
        $this->actingAs($this->pelatih)->get("/tes/{$this->sesi->id}")->assertSee('Tandai selesai &amp; kirim laporan', false);
        $this->actingAs(User::factory()->role(Role::PelatihTeknik)->create())
            ->get("/tes/{$this->sesi->id}")->assertDontSee('Tandai selesai');
    }
}
