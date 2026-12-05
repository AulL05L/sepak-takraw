<?php

namespace Tests\Feature\Dashboard;

use App\Enums\ReadinessStatus;
use App\Enums\Role;
use App\Models\Athlete;
use App\Models\ReadinessEntry;
use App\Models\Setting;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Strip tren kesiapan 14 hari di dasbor Hari ini.
 *
 * Layar ini sudah menampilkan potret pagi ini; strip menambahkan sumbu waktu,
 * yang tanpa itu z-score terhadap kebiasaan atlet tidak bisa dibaca sebagai
 * pola. Yang diuji di sini: jendelanya tepat 14 hari dan berujung hari ini,
 * hitungan tiap hari benar, penyebutnya atlet aktif, dan batas keluhan (D-1)
 * ikut berlaku pada agregat.
 */
class TrenKesiapanTest extends TestCase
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

    private function entri(Athlete $atlet, string $tanggal, ReadinessStatus $status, ?ReadinessStatus $tanpaKeluhan = null): void
    {
        ReadinessEntry::factory()->create([
            'athlete_id' => $atlet->id,
            'entry_date' => $tanggal,
            'status' => $status,
            'status_tanpa_keluhan' => $tanpaKeluhan ?? $status,
        ]);
    }

    /** @return list<array<string, mixed>> */
    private function tren(Role $peran): array
    {
        return $this->actingAs(User::factory()->role($peran)->create())
            ->get('/dasbor')->assertOk()->viewData('tren');
    }

    public function test_jendela_tepat_empat_belas_hari_dan_berakhir_hari_ini(): void
    {
        Athlete::factory()->create(['code' => 'A01']);

        $tren = $this->tren(Role::PelatihFisik);

        $this->assertCount(14, $tren);
        $this->assertSame('2026-11-10', $tren[0]['tanggal']->toDateString());
        $this->assertSame('2026-11-23', $tren[13]['tanggal']->toDateString());
        $this->assertTrue($tren[13]['hari_ini']);
        $this->assertFalse($tren[12]['hari_ini']);
    }

    public function test_hitungan_per_hari_dipisah_menurut_status(): void
    {
        $a = Athlete::factory()->create(['code' => 'A01']);
        $b = Athlete::factory()->create(['code' => 'A02']);
        $c = Athlete::factory()->create(['code' => 'A03']);

        $this->entri($a, '2026-11-20', ReadinessStatus::Merah);
        $this->entri($b, '2026-11-20', ReadinessStatus::Kuning);
        // A03 tidak mengisi pada 20 November.
        $this->entri($a, '2026-11-23', ReadinessStatus::Hijau);
        $this->entri($b, '2026-11-23', ReadinessStatus::BelumAdaBaseline);
        $this->entri($c, '2026-11-23', ReadinessStatus::Hijau);

        $tren = collect($this->tren(Role::PelatihFisik))->keyBy(fn ($h) => $h['tanggal']->toDateString());

        $sepuluh = $tren['2026-11-20'];
        $this->assertSame([1, 1, 0, 0, 2, 1], [
            $sepuluh['merah'], $sepuluh['kuning'], $sepuluh['hijau'],
            $sepuluh['belum_ada_baseline'], $sepuluh['terisi'], $sepuluh['belum_isi'],
        ]);

        $iniHari = $tren['2026-11-23'];
        $this->assertSame([0, 0, 2, 1, 3, 0], [
            $iniHari['merah'], $iniHari['kuning'], $iniHari['hijau'],
            $iniHari['belum_ada_baseline'], $iniHari['terisi'], $iniHari['belum_isi'],
        ]);

        // Hari tanpa satu pun isian tetap muncul sebagai kolom kosong, bukan hilang.
        $this->assertSame(0, $tren['2026-11-19']['terisi']);
        $this->assertSame(3, $tren['2026-11-19']['belum_isi']);
    }

    public function test_hari_di_luar_jendela_tidak_ikut(): void
    {
        $a = Athlete::factory()->create(['code' => 'A01']);
        $this->entri($a, '2026-11-09', ReadinessStatus::Merah);

        $tren = $this->tren(Role::PelatihFisik);

        $this->assertSame(0, array_sum(array_column($tren, 'terisi')));
        $this->assertSame(0, array_sum(array_column($tren, 'merah')));
    }

    public function test_atlet_nonaktif_tidak_masuk_penyebut_maupun_hitungan(): void
    {
        $aktif = Athlete::factory()->create(['code' => 'A01']);
        $keluar = Athlete::factory()->create(['code' => 'A02', 'is_active' => false]);

        $this->entri($aktif, '2026-11-22', ReadinessStatus::Hijau);
        $this->entri($keluar, '2026-11-22', ReadinessStatus::Merah);

        $tren = collect($this->tren(Role::PelatihFisik))->keyBy(fn ($h) => $h['tanggal']->toDateString());

        $this->assertSame(1, $tren['2026-11-22']['aktif']);
        $this->assertSame(0, $tren['2026-11-22']['merah']);
        $this->assertSame(1, $tren['2026-11-22']['hijau']);
    }

    /**
     * Inti berkas ini. Bila tren memakai status penuh sementara kartu dan
     * hitungan memakai status_tanpa_keluhan, selisih keduanya memberi tahu
     * pelatih teknik bahwa ada atlet yang melapor keluhan hari itu.
     */
    public function test_pelatih_teknik_menerima_tren_tanpa_keluhan(): void
    {
        $a = Athlete::factory()->create(['code' => 'A01']);
        $this->entri($a, '2026-11-21', ReadinessStatus::Merah, ReadinessStatus::Hijau);

        $fisik = collect($this->tren(Role::PelatihFisik))->keyBy(fn ($h) => $h['tanggal']->toDateString());
        $teknik = collect($this->tren(Role::PelatihTeknik))->keyBy(fn ($h) => $h['tanggal']->toDateString());

        $this->assertSame(1, $fisik['2026-11-21']['merah']);
        $this->assertSame(0, $fisik['2026-11-21']['hijau']);

        $this->assertSame(0, $teknik['2026-11-21']['merah']);
        $this->assertSame(1, $teknik['2026-11-21']['hijau']);
    }

    public function test_strip_tampil_dengan_angka_dan_kalimat_bukan_warna_saja(): void
    {
        $a = Athlete::factory()->create(['code' => 'A01']);
        $this->entri($a, '2026-11-23', ReadinessStatus::Merah);

        $respons = $this->actingAs(User::factory()->role(Role::PelatihFisik)->create())
            ->get('/dasbor')->assertOk();

        $respons->assertSee('Tren kesiapan 14 hari');
        // Kalimat sr-only dicetak beberapa baris di HTML, jadi dicocokkan per potongan.
        $respons->assertSee('1 merah, 0 kuning, 0 hijau,');
        $respons->assertSee('0 belum mengisi dari 1 atlet aktif.');
    }

    public function test_tanpa_isian_sama_sekali_strip_diganti_kalimat(): void
    {
        Athlete::factory()->create(['code' => 'A01']);

        $respons = $this->actingAs(User::factory()->role(Role::PelatihFisik)->create())
            ->get('/dasbor')->assertOk();

        $respons->assertSee('Belum ada isian kesiapan dalam 14 hari terakhir.');
        $respons->assertDontSee('sp-tren-kesiapan-kolom', false);
    }
}
