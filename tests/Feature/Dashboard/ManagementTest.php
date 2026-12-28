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
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Ringkasan manajemen: hitungan dan rerata tingkat skuad, tanpa data per individu (CB-4).
 */
class ManagementTest extends TestCase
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

    private function atlet(string $kode, string $posisi = 'tekong', array $atribut = []): Athlete
    {
        return Athlete::factory()->create(['code' => $kode, 'position' => $posisi] + $atribut);
    }

    private function entri(Athlete $atlet, ReadinessStatus $status, string $skor = '3.00', string $tanggal = '2026-11-23', array $atribut = []): ReadinessEntry
    {
        return ReadinessEntry::factory()->create(array_merge([
            'athlete_id' => $atlet->id,
            'entry_date' => $tanggal,
            'status' => $status,
            'status_tanpa_keluhan' => $status,
            'score' => $skor,
        ], $atribut));
    }

    private function buka(Role $peran, string $url = '/ringkasan')
    {
        return $this->actingAs(User::factory()->role($peran)->create())->get($url);
    }

    /** Token CSRF acak bisa kebetulan memuat pola A01..A24; buang sebelum memindai kode. */
    private function tanpaToken(string $html): string
    {
        $html = preg_replace('/<meta[^>]*csrf-token[^>]*>/i', '', $html);

        return preg_replace('/<input[^>]*name="_token"[^>]*>/i', '', $html);
    }

    public function test_manajemen_melihat_hitungan_tim(): void
    {
        $this->entri($this->atlet('A01'), ReadinessStatus::Merah);
        $this->entri($this->atlet('A02'), ReadinessStatus::Kuning);
        $this->entri($this->atlet('A03'), ReadinessStatus::Kuning);
        $this->entri($this->atlet('A04'), ReadinessStatus::Hijau);
        $this->entri($this->atlet('A05'), ReadinessStatus::BelumAdaBaseline);
        $this->atlet('A06'); // belum mengisi

        $respons = $this->buka(Role::Manajemen)->assertOk();

        $this->assertSame(
            ['merah' => 1, 'kuning' => 2, 'hijau' => 1, 'belum_ada_baseline' => 1, 'belum_isi' => 1, 'semua' => 6],
            $respons->viewData('total'),
        );
        $respons->assertSee('Belum ada data awal')->assertSee('Belum mengisi');
        $respons->assertSee('Batas warna masih uji coba');
    }

    public function test_hitungan_memakai_status_tanpa_keluhan_dan_catatan_tidak_bocor(): void
    {
        $a = $this->atlet('A01');
        // Keluhan berkatatan menjadikan status lengkap merah; manajemen hanya boleh melihat yang tanpa keluhan.
        $this->entri($a, ReadinessStatus::Merah, '3.00', '2026-11-23', [
            'status_tanpa_keluhan' => ReadinessStatus::Hijau,
            'complaint' => true,
            'complaint_note' => self::CATATAN,
        ]);
        $this->entri($this->atlet('A02'), ReadinessStatus::Hijau);
        $this->entri($this->atlet('A03'), ReadinessStatus::Hijau);

        foreach ([Role::Manajemen, Role::PelatihFisik] as $peran) {
            $respons = $this->buka($peran)->assertOk();

            $this->assertSame(0, $respons->viewData('total')['merah']);
            $this->assertSame(3, $respons->viewData('total')['hijau']);
            $respons->assertDontSee(self::CATATAN);
            $respons->assertDontSee('keluhan', false);
        }
    }

    public function test_tidak_ada_kode_atlet_di_respons(): void
    {
        foreach (range(1, 24) as $n) {
            $atlet = $this->atlet(sprintf('A%02d', $n), Athlete::POSITIONS[$n % 3]);
            $this->entri($atlet, ReadinessStatus::Hijau);
        }

        foreach ([Role::Manajemen, Role::PelatihFisik] as $peran) {
            $isi = $this->tanpaToken($this->buka($peran)->assertOk()->getContent());

            foreach (range(1, 24) as $n) {
                $this->assertStringNotContainsString(sprintf('A%02d', $n), $isi, "Kode atlet bocor untuk {$peran->value}");
            }
        }
    }

    public function test_tidak_ada_id_atau_tautan_ke_halaman_per_atlet(): void
    {
        foreach (range(1, 4) as $n) {
            $this->entri($this->atlet(sprintf('A%02d', $n)), ReadinessStatus::Hijau);
        }

        $isi = $this->buka(Role::Manajemen)->assertOk()->getContent();

        $this->assertStringNotContainsString('/atlet', $isi);
        $this->assertDoesNotMatchRegularExpression('/data-(id|athlete|atlet)/i', $isi);
    }

    public function test_rerata_per_posisi_dengan_jumlah_orang(): void
    {
        foreach (['A01' => '2.00', 'A02' => '3.00', 'A03' => '4.50'] as $kode => $skor) {
            $this->entri($this->atlet($kode, 'tekong'), ReadinessStatus::Hijau, $skor);
        }

        $respons = $this->buka(Role::Manajemen)->assertOk();

        $respons->assertSee('Tekong')->assertSee('3,17');
        $tekong = collect($respons->viewData('posisi'))->firstWhere('posisi', 'tekong');
        $this->assertSame(3, $tekong['aktif']);
        $this->assertSame(3, $tekong['mengisi']);
        $this->assertEqualsWithDelta(3.1667, $tekong['rerata'], 0.001);
    }

    /**
     * Satu orang: rerata adalah nilai orang itu. Dua orang hampir sama bocornya.
     *
     * Sejak penutupan saling melengkapi, posisi yang cukup besar pun ikut
     * ditahan pada hari yang punya kelompok kecil; lihat
     * test_satu_posisi_kecil_menahan_seluruh_rerata_posisi_hari_itu.
     */
    public function test_posisi_dengan_satu_atau_dua_atlet_tidak_menampilkan_rerata(): void
    {
        $this->entri($this->atlet('A01', 'smash'), ReadinessStatus::Hijau, '4.77');
        $this->entri($this->atlet('A02', 'umpan'), ReadinessStatus::Hijau, '2.11');
        $this->entri($this->atlet('A03', 'umpan'), ReadinessStatus::Hijau, '2.13');
        foreach (['A04', 'A05', 'A06'] as $kode) {
            $this->entri($this->atlet($kode, 'tekong'), ReadinessStatus::Hijau, '3.00');
        }

        $respons = $this->buka(Role::Manajemen)->assertOk();
        $posisi = collect($respons->viewData('posisi'))->keyBy('posisi');

        $this->assertNull($posisi['smash']['rerata']);
        $this->assertNull($posisi['umpan']['rerata']);

        $isi = $respons->getContent();
        foreach (['4,77', '2,11', '2,13', '2,12'] as $angka) {
            $this->assertStringNotContainsString($angka, $isi);
        }
        $respons->assertSee('terlalu sedikit untuk ditampilkan')->assertSee('minimal 3 atlet');
    }

    /**
     * Pengurangan lintas hari. Hari ini layar menerbitkan rerata per posisi
     * beserta jumlah pengisinya; besok tren menerbitkan rerata skuad hari ini
     * beserta n-nya. Selama satu posisi saja tertutup, jumlah(posisi yang
     * tampil) dikurangkan dari jumlah(skuad) memulihkan total kelompok yang
     * tertutup, dan dengan satu pengisi itu skor satu anak. Maka tidak boleh ada
     * SATU pun rerata posisi yang terbit pada hari seperti itu.
     */
    public function test_satu_posisi_kecil_menahan_seluruh_rerata_posisi_hari_itu(): void
    {
        // Smash: satu pengisi (kecil). Umpan dan tekong: tiga pengisi, biasanya tampil.
        $this->entri($this->atlet('A01', 'smash'), ReadinessStatus::Hijau, '4.77');
        foreach (['A02', 'A03', 'A04'] as $kode) {
            $this->entri($this->atlet($kode, 'umpan'), ReadinessStatus::Hijau, '3.50');
        }
        foreach (['A05', 'A06', 'A07'] as $kode) {
            $this->entri($this->atlet($kode, 'tekong'), ReadinessStatus::Hijau, '2.25');
        }

        $respons = $this->buka(Role::Manajemen)->assertOk();
        $posisi = collect($respons->viewData('posisi'));

        $this->assertTrue($respons->viewData('posisiDitahan'));
        foreach ($posisi as $p) {
            $this->assertNull($p['rerata'], "rerata posisi {$p['posisi']} seharusnya ditahan");
        }

        // Hitungan pengisi tetap ada: tanpa satu pun rerata ia tidak mengungkap skor.
        $this->assertSame(1, $posisi->firstWhere('posisi', 'smash')['mengisi']);
        $this->assertSame(3, $posisi->firstWhere('posisi', 'umpan')['mengisi']);

        $isi = $respons->getContent();
        foreach (['4,77', '3,50', '2,25'] as $angka) {
            $this->assertStringNotContainsString($angka, $isi);
        }
        $respons->assertSee('Rata-rata seluruh posisi hari ini terlalu sedikit untuk ditampilkan', false);
    }

    /** Batas persis: tiga pengisi di tiap posisi, tidak ada yang ditahan. */
    public function test_tiga_pengisi_di_setiap_posisi_menampilkan_rerata(): void
    {
        foreach (['A01', 'A02', 'A03'] as $kode) {
            $this->entri($this->atlet($kode, 'smash'), ReadinessStatus::Hijau, '4.00');
        }
        foreach (['A04', 'A05', 'A06'] as $kode) {
            $this->entri($this->atlet($kode, 'umpan'), ReadinessStatus::Hijau, '3.00');
        }
        foreach (['A07', 'A08', 'A09'] as $kode) {
            $this->entri($this->atlet($kode, 'tekong'), ReadinessStatus::Hijau, '2.00');
        }

        $respons = $this->buka(Role::Manajemen)->assertOk();
        $posisi = collect($respons->viewData('posisi'))->keyBy('posisi');

        $this->assertFalse($respons->viewData('posisiDitahan'));
        $this->assertSame(4.0, $posisi['smash']['rerata']);
        $this->assertSame(3.0, $posisi['umpan']['rerata']);
        $this->assertSame(2.0, $posisi['tekong']['rerata']);
        $respons->assertSee('4,00')->assertSee('3,00')->assertSee('2,00');
    }

    public function test_ambang_dihitung_dari_yang_mengisi_bukan_dari_yang_terdaftar(): void
    {
        // Tiga atlet tekong, hanya dua yang mengisi: rerata dua orang tetap ditutup.
        $this->entri($this->atlet('A01', 'tekong'), ReadinessStatus::Hijau, '4.00');
        $this->entri($this->atlet('A02', 'tekong'), ReadinessStatus::Hijau, '2.00');
        $this->atlet('A03', 'tekong');

        $tekong = collect($this->buka(Role::Manajemen)->viewData('posisi'))->firstWhere('posisi', 'tekong');

        $this->assertSame(3, $tekong['aktif']);
        $this->assertSame(2, $tekong['mengisi']);
        $this->assertNull($tekong['rerata']);
    }

    public function test_skuad_kurang_dari_tiga_atlet_menyembunyikan_hitungan_dan_tren(): void
    {
        $this->entri($this->atlet('A01'), ReadinessStatus::Merah, '1.23');

        $respons = $this->buka(Role::Manajemen)->assertOk();

        $this->assertNull($respons->viewData('total'));
        $this->assertNull($respons->viewData('tren'));
        $respons->assertDontSee('1,23')->assertSee('terlalu sedikit untuk ditampilkan');
    }

    public function test_atlet_nonaktif_tidak_ikut_hitungan_dan_rerata(): void
    {
        foreach (['A01', 'A02', 'A03'] as $kode) {
            $this->entri($this->atlet($kode, 'tekong'), ReadinessStatus::Hijau, '3.00');
        }
        $this->entri($this->atlet('A04', 'tekong', ['is_active' => false]), ReadinessStatus::Merah, '1.00');

        $respons = $this->buka(Role::Manajemen)->assertOk();

        $this->assertSame(3, $respons->viewData('total')['semua']);
        $this->assertSame(0, $respons->viewData('total')['merah']);
        $tekong = collect($respons->viewData('posisi'))->firstWhere('posisi', 'tekong');
        $this->assertSame(3, $tekong['aktif']);
        $this->assertSame(3.0, $tekong['rerata']);
    }

    public function test_tren_menutup_hari_dengan_kurang_dari_tiga_entri(): void
    {
        $a = [$this->atlet('A01'), $this->atlet('A02'), $this->atlet('A03')];

        // 22 November: tiga entri; 21 November: dua entri (ditutup); 20 November: tanpa entri.
        foreach ($a as $x) {
            $this->entri($x, ReadinessStatus::Hijau, '4.00', '2026-11-22');
        }
        $this->entri($a[0], ReadinessStatus::Hijau, '1.11', '2026-11-21');
        $this->entri($a[1], ReadinessStatus::Hijau, '1.13', '2026-11-21');

        $respons = $this->buka(Role::Manajemen)->assertOk();
        $hari = collect($respons->viewData('tren')['hari'])->keyBy('tanggal');

        $this->assertCount(14, $respons->viewData('tren')['hari']);
        $this->assertSame(4.0, $hari['2026-11-22']['rerata']);
        $this->assertNull($hari['2026-11-21']['rerata']);
        $this->assertSame(2, $hari['2026-11-21']['n']);
        $this->assertNull($hari['2026-11-20']['rerata']);
        $respons->assertDontSee('1,12')->assertDontSee('1,11');
        $this->assertStringContainsString('role="img"', $respons->getContent());
    }

    public function test_rerata_skuad_hari_ini_tidak_diterbitkan_sehingga_posisi_tertutup_tak_bisa_dipulihkan(): void
    {
        // Smash: satu atlet (ditutup). Umpan dan tekong: tiga atlet (tampil).
        $this->entri($this->atlet('A01', 'smash'), ReadinessStatus::Hijau, '4.77');
        foreach (['A02', 'A03', 'A04'] as $kode) {
            $this->entri($this->atlet($kode, 'umpan'), ReadinessStatus::Hijau, '3.00');
        }
        foreach (['A05', 'A06', 'A07'] as $kode) {
            $this->entri($this->atlet($kode, 'tekong'), ReadinessStatus::Hijau, '2.00');
        }
        // Rerata skuad hari ini = (4,77 + 9 + 6) / 7 = 2,81. Tidak boleh ada di respons.

        $respons = $this->buka(Role::Manajemen)->assertOk();
        $hari = $respons->viewData('tren')['hari'];

        $this->assertSame('2026-11-22', end($hari)['tanggal']);
        $this->assertNotContains('2026-11-23', array_column($hari, 'tanggal'));
        $respons->assertDontSee('2,81')->assertDontSee('4,77');
    }

    public function test_hitungan_status_tertutup_bila_yang_mengisi_kurang_dari_tiga(): void
    {
        foreach (range(1, 6) as $n) {
            $atlet = $this->atlet(sprintf('A%02d', $n));
            if ($n <= 2) {
                $this->entri($atlet, $n === 1 ? ReadinessStatus::Merah : ReadinessStatus::Hijau);
            }
        }

        $respons = $this->buka(Role::Manajemen)->assertOk();

        $this->assertNull($respons->viewData('total'));
        $respons->assertSee('terlalu sedikit untuk ditampilkan');
    }

    public function test_pelatih_fisik_boleh_membuka_ringkasan(): void
    {
        $this->buka(Role::PelatihFisik)->assertOk();
    }

    public function test_peran_lain_selain_manajemen_dan_pelatih_fisik_ditolak(): void
    {
        $this->atlet('A01');

        $this->buka(Role::PelatihTeknik)->assertForbidden();
        $this->buka(Role::Atlet)->assertForbidden();
    }

    public function test_otorisasi_dicek_sebelum_data_dimuat(): void
    {
        $this->atlet('A01');
        $this->actingAs(User::factory()->role(Role::PelatihTeknik)->create());

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get('/ringkasan')->assertForbidden();

        $tabelData = collect(DB::getQueryLog())->pluck('query')
            ->filter(fn (string $q) => str_contains($q, 'readiness_entries') || str_contains($q, 'athletes'));
        $this->assertCount(0, $tabelData);
    }

    public function test_manajemen_tetap_403_di_master_atlet(): void
    {
        $atlet = $this->atlet('A01');
        $this->entri($atlet, ReadinessStatus::Hijau);

        foreach (['/atlet', "/atlet/{$atlet->id}", "/atlet/{$atlet->id}/detail", '/dasbor', '/dasbor/biomotor'] as $url) {
            $this->buka(Role::Manajemen, $url)->assertForbidden();
        }
    }

    public function test_jumlah_query_tetap_berapa_pun_jumlah_atlet(): void
    {
        $this->entri($this->atlet('A01'), ReadinessStatus::Hijau);
        $this->actingAs(User::factory()->role(Role::Manajemen)->create());

        $hitung = function (): int {
            Setting::flushMemo();
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get('/ringkasan')->assertOk();

            return count(DB::getQueryLog());
        };

        $sedikit = $hitung();

        foreach (range(2, 15) as $n) {
            $atlet = $this->atlet(sprintf('A%02d', $n), Athlete::POSITIONS[$n % 3]);
            $this->entri($atlet, ReadinessStatus::Hijau, '3.00', '2026-11-22');
            $this->entri($atlet, ReadinessStatus::Kuning);
        }

        $this->assertSame($sedikit, $hitung());
    }
}
