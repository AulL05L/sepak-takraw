<?php

namespace Tests\Feature\Tests;

use Database\Seeders\TestItemSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * tes:verifikasi-excel: hitung ulang nilai turunan dari CSV hasil ekspor Excel
 * dengan kalkulator sistem, lalu cetak berapa yang cocok. Hanya mencetak.
 *
 * Berkas contoh memakai angka dan kode karangan; kolom "nama"-nya berisi
 * penanda palsu untuk membuktikan perintah tidak pernah mencetaknya.
 */
class VerifyCommandTest extends TestCase
{
    use RefreshDatabase;

    private const PENANDA_NAMA = 'NAMA-FIKTIF-UJI';

    /** @var list<string> */
    private array $sementara = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TestItemSeeder::class);
    }

    protected function tearDown(): void
    {
        foreach ($this->sementara as $berkas) {
            @unlink($berkas);
        }

        parent::tearDown();
    }

    private function contoh(): string
    {
        return base_path('tests/fixtures/verifikasi-excel-contoh.csv');
    }

    private function berkasSementara(string $isi): string
    {
        $jalur = tempnam(sys_get_temp_dir(), 'vrf');
        file_put_contents($jalur, $isi);
        $this->sementara[] = $jalur;

        return $jalur;
    }

    /** @param  list<string>  $baris */
    private function csv(array $baris, string $header = 'kode_atlet,sesi,item,berat_kg,m1,m2,m3,m4,m5,m6,nilai_excel'): string
    {
        return $this->berkasSementara(implode("\n", [$header, ...$baris])."\n");
    }

    /**
     * @param  array<string, mixed>  $opsi
     * @return array{int, string}
     */
    private function jalankan(string $jalur, array $opsi = []): array
    {
        $kode = Artisan::call('tes:verifikasi-excel', ['path' => $jalur] + $opsi);

        return [$kode, Artisan::output()];
    }

    public function test_berhenti_rapi_kalau_berkas_tidak_ada(): void
    {
        $this->artisan('tes:verifikasi-excel', ['path' => base_path('tests/fixtures/tidak-ada.csv')])
            ->expectsOutputToContain('tidak ditemukan')
            ->assertExitCode(1);
    }

    public function test_berhenti_rapi_kalau_berkas_kosong(): void
    {
        $this->artisan('tes:verifikasi-excel', ['path' => $this->berkasSementara('')])
            ->expectsOutputToContain('kosong')
            ->assertExitCode(1);
    }

    public function test_berhenti_rapi_kalau_path_bukan_berkas(): void
    {
        $this->artisan('tes:verifikasi-excel', ['path' => base_path('tests/fixtures')])
            ->expectsOutputToContain('tidak ditemukan')
            ->assertExitCode(1);
    }

    public function test_berhenti_rapi_kalau_kolom_wajib_hilang(): void
    {
        $jalur = $this->csv(['A01,1,Sit and reach,25'], 'kode_atlet,sesi,item,m1');

        $this->artisan('tes:verifikasi-excel', ['path' => $jalur])
            ->expectsOutputToContain('nilai_excel')
            ->assertExitCode(1);
    }

    public function test_berhenti_rapi_kalau_hanya_ada_header(): void
    {
        $this->artisan('tes:verifikasi-excel', ['path' => $this->csv([])])
            ->expectsOutputToContain('tidak ada baris data')
            ->assertExitCode(1);
    }

    public function test_toleransi_tidak_sah_ditolak(): void
    {
        $this->artisan('tes:verifikasi-excel', ['path' => $this->contoh(), '--toleransi' => 'abc'])
            ->expectsOutputToContain('toleransi')
            ->assertExitCode(1);
    }

    public function test_tidak_menyimpan_apa_pun(): void
    {
        $tabel = array_column(Schema::getTables(), 'name');
        foreach (['test_results', 'test_sessions', 'anthropometrics', 'audit_logs', 'settings'] as $perlu) {
            $this->assertContains($perlu, $tabel);
        }

        $sebelum = [];
        foreach ($tabel as $nama) {
            $sebelum[$nama] = DB::table($nama)->count();
        }

        $this->artisan('tes:verifikasi-excel', ['path' => $this->contoh()])->assertExitCode(0);

        foreach ($tabel as $nama) {
            $this->assertSame($sebelum[$nama], DB::table($nama)->count(), "Tabel {$nama} berubah");
        }
        foreach (['test_results', 'test_sessions', 'anthropometrics', 'athletes', 'audit_logs', 'settings', 'rule_versions', 'readiness_entries', 'session_participations'] as $nama) {
            $this->assertSame(0, DB::table($nama)->count(), "Tabel {$nama} seharusnya kosong");
        }
    }

    public function test_melaporkan_lulus_dan_gagal_per_item(): void
    {
        [$kode, $keluaran] = $this->jalankan($this->contoh());

        $this->assertSame(0, $kode);
        $this->assertStringContainsString('Vertical jump: dibandingkan 2, cocok 1, beda 1', $keluaran);
        $this->assertStringContainsString('Sit and reach: dibandingkan 1, cocok 1, beda 0', $keluaran);
        $this->assertStringContainsString('RAST 6 × 35 m: dibandingkan 2, cocok 2, beda 0', $keluaran);
        $this->assertStringContainsString('Y-Shaped Test: dibandingkan 1, cocok 1', $keluaran);
        $this->assertStringContainsString('Bleep test: dibandingkan 1, cocok 1', $keluaran);
        $this->assertStringContainsString('1RM Squat: dibandingkan 1, cocok 1', $keluaran);
        $this->assertStringContainsString('BMI: dibandingkan 1, cocok 1', $keluaran);
        $this->assertStringContainsString('Total: dibandingkan 10, cocok 9, beda 1', $keluaran);
    }

    public function test_rincian_selisih_memuat_baris_kode_dan_angka_tanpa_nama(): void
    {
        [, $keluaran] = $this->jalankan($this->contoh());

        // Baris 5 berkas contoh: A02, Vertical jump, kita 50, Excel 49.
        $this->assertStringContainsString('baris 5', $keluaran);
        $this->assertStringContainsString('A02', $keluaran);
        $this->assertStringContainsString('kita 50', $keluaran);
        $this->assertStringContainsString('Excel 49', $keluaran);
        $this->assertStringContainsString('selisih -1', $keluaran);
        $this->assertStringNotContainsString(self::PENANDA_NAMA, $keluaran);
    }

    public function test_nilai_null_dari_kalkulator_dihitung_terpisah_dengan_alasan(): void
    {
        [, $keluaran] = $this->jalankan($this->contoh());

        $this->assertStringContainsString('RAST 6 × 35 m: dibandingkan 2, cocok 2, beda 0, tidak dihitung 1', $keluaran);
        $this->assertStringContainsString('berat_belum_diisi', $keluaran);
        $this->assertStringContainsString('Total: dibandingkan 10, cocok 9, beda 1, tidak dihitung 1, dilewati 1', $keluaran);
    }

    public function test_baris_tanpa_nilai_excel_dilewati_bukan_gagal(): void
    {
        [, $keluaran] = $this->jalankan($this->contoh());

        $this->assertStringContainsString('Sit and reach: dibandingkan 1, cocok 1, beda 0, tidak dihitung 0, dilewati 1', $keluaran);
    }

    public function test_item_di_luar_master_ditolak_tanpa_mencetak_isinya(): void
    {
        $jalur = $this->csv([
            'A01,1,'.self::PENANDA_NAMA.',,25,,,,,,25',
            'A01,1,Sit and reach,,25,,,,,,25',
        ]);

        [$kode, $keluaran] = $this->jalankan($jalur);

        $this->assertSame(1, $kode);
        $this->assertStringContainsString('baris 2', $keluaran);
        $this->assertStringContainsString('tidak ada di daftar master', $keluaran);
        $this->assertStringNotContainsString(self::PENANDA_NAMA, $keluaran);
        // Baris yang sah tetap diproses.
        $this->assertStringContainsString('Sit and reach: dibandingkan 1, cocok 1', $keluaran);
    }

    public function test_kolom_kode_dan_sesi_yang_bukan_pola_tidak_dicetak(): void
    {
        $jalur = $this->csv(['Nama Lengkap Palsu,Sesi Palsu,Sit and reach,,25,,,,,,30']);

        [, $keluaran] = $this->jalankan($jalur);

        $this->assertStringContainsString('selisih 5', $keluaran);
        $this->assertStringNotContainsString('Palsu', $keluaran);
    }

    public function test_balance_dikali_enam_puluh_dari_menit_ke_detik(): void
    {
        $jalur = $this->csv(['A01,1,1 Leg Balance,,0.5,,,,,,0.6']);

        [, $keluaran] = $this->jalankan($jalur);

        $this->assertStringContainsString('1 Leg Balance: dibandingkan 1, cocok 0, beda 1', $keluaran);
        $this->assertStringContainsString('kita 30', $keluaran);
        $this->assertStringContainsString('Excel 36', $keluaran);
        $this->assertStringContainsString('menit', $keluaran);
    }

    public function test_toleransi_bisa_dilonggarkan(): void
    {
        $jalur = $this->csv(['A01,1,Vertical jump,,50,,,,,,49.95']);

        [, $ketat] = $this->jalankan($jalur);
        [, $longgar] = $this->jalankan($jalur, ['--toleransi' => '0.1']);

        $this->assertStringContainsString('cocok 0, beda 1', $ketat);
        $this->assertStringContainsString('cocok 1, beda 0', $longgar);
    }

    public function test_pemisah_titik_koma_dan_koma_desimal_dibaca(): void
    {
        $jalur = $this->berkasSementara(
            "\xEF\xBB\xBFkode_atlet;sesi;item;berat_kg;m1;m2;m3;m4;m5;m6;nilai_excel\nA01;1;Sit and reach;;25,5;;;;;;25,5\n"
        );

        [$kode, $keluaran] = $this->jalankan($jalur);

        $this->assertSame(0, $kode);
        $this->assertStringContainsString('Sit and reach: dibandingkan 1, cocok 1', $keluaran);
    }

    public function test_ringkasan_menyebut_apa_yang_tidak_diverifikasi(): void
    {
        [, $keluaran] = $this->jalankan($this->contoh());

        $this->assertStringContainsString('beban latihan', $keluaran);
        $this->assertStringContainsString('readiness', $keluaran);
    }
}
