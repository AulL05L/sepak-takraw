<?php

namespace Tests\Feature\Platform;

use App\Enums\Attendance;
use App\Enums\Role;
use App\Models\Anthropometric;
use App\Models\Athlete;
use App\Models\SessionParticipation;
use App\Models\TestItem;
use App\Models\TestResult;
use App\Models\TestSession;
use App\Models\TrainingSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Menu untuk pemakai awam (permintaan Aulia, 26 Desember 2026): enam butir
 * harian, sisanya di grup tertutup "Riset & pengaturan". Pengaturan global
 * hanya untuk Aulia dan Ka Naufal (EMAIL_PENGATURAN), keputusan 20 Desember.
 */
class MenuSederhanaTest extends TestCase
{
    use RefreshDatabase;

    private const HARIAN = ['Hari ini', 'Atlet', 'Catat latihan', 'Tes fisik', 'Jadwal latihan', 'Laporan'];

    private const RISET = ['Kuesioner', 'Dasar ilmiah', 'Batas warna', 'Uji efektivitas'];

    private function sebagai(Role $peran, string $email = 'pelatih@contoh.test'): User
    {
        return User::factory()->role($peran)->create(['email' => $email]);
    }

    /** @return list<string> */
    private function butir(string $html, string $pola = '/<nav id="nav-utama".*?<\/nav>/s'): array
    {
        preg_match($pola, $html, $nav);
        preg_match_all('/<a [^>]*class="sp-nav-item"[^>]*>(.*?)<\/a>/s', $nav[0] ?? '', $m);

        return array_map(fn ($t) => trim(html_entity_decode(strip_tags($t))), $m[1]);
    }

    public function test_pelatih_fisik_melihat_enam_menu_harian_dan_grup_riset_tertutup(): void
    {
        config(['app.email_pengaturan' => ['aulia@contoh.test']]);
        $html = $this->actingAs($this->sebagai(Role::PelatihFisik, 'Aulia@contoh.test'))->get('/dasbor')->assertOk()->getContent();

        $this->assertSame([...self::HARIAN, ...self::RISET], $this->butir($html));
        $this->assertSame(self::RISET, $this->butir($html, '/<details class="sp-nav-lipat".*?<\/details>/s'));
        $this->assertStringContainsString('Riset &amp; pengaturan', $html);
        $this->assertDoesNotMatchRegularExpression('/<details class="sp-nav-lipat"[^>]*\bopen\b/', $html);
    }

    public function test_grup_riset_terbuka_saat_salah_satu_layarnya_dibuka(): void
    {
        $html = $this->actingAs($this->sebagai(Role::PelatihFisik))->get('/dasar-ilmiah')->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<details class="sp-nav-lipat"[^>]*\bopen\b/', $html);
    }

    public function test_pelatih_yang_bukan_pemegang_pengaturan_tidak_melihat_grup_riset(): void
    {
        config(['app.email_pengaturan' => ['aulia@contoh.test']]);

        $this->assertSame(self::HARIAN, $this->butir($this->actingAs($this->sebagai(Role::PelatihFisik))->get('/dasbor')->getContent()));
        $teknik = $this->butir($this->actingAs($this->sebagai(Role::PelatihTeknik, 'aulia@contoh.test'))->get('/dasbor')->getContent());
        // Pelatih teknik hanya membaca, jadi butirnya "Latihan", bukan "Catat latihan".
        $this->assertSame(['Hari ini', 'Atlet', 'Latihan', 'Tes fisik', 'Jadwal latihan', 'Laporan'], $teknik);
    }

    /** @return array<string, array{string, string, list<string>, string}> */
    public static function layarBertab(): array
    {
        $hari = ['Kesiapan', 'Pemulihan'];
        $tes = ['Sesi tes', 'Nilai per atlet', 'Perkembangan tim', 'Kekuatan (1RM)'];

        return [
            'hari ini' => ['/dasbor', 'Hari ini', $hari, 'Kesiapan'],
            'pemulihan' => ['/dasbor/pemulihan', 'Hari ini', $hari, 'Pemulihan'],
            'sesi tes' => ['/tes', 'Tes fisik', $tes, 'Sesi tes'],
            'nilai' => ['/dasbor/ringkasan-tim', 'Tes fisik', $tes, 'Nilai per atlet'],
            'perkembangan' => ['/dasbor/biomotor', 'Tes fisik', $tes, 'Perkembangan tim'],
            'kekuatan' => ['/dasbor/kekuatan', 'Tes fisik', $tes, 'Kekuatan (1RM)'],
        ];
    }

    /** @param list<string> $tab */
    #[DataProvider('layarBertab')]
    public function test_layar_yang_digabung_dijangkau_lewat_tab(string $jalur, string $menu, array $tab, string $aktif): void
    {
        foreach ([Role::PelatihFisik, Role::PelatihTeknik] as $peran) {
            $html = $this->actingAs($this->sebagai($peran, $peran->value.'@contoh.test'))->get($jalur)->assertOk()->getContent();

            $this->assertMatchesRegularExpression('/class="sp-nav-item"[^>]*aria-current="page"[^>]*>\s*'.preg_quote($menu, '/').'\s*</', $html);
            preg_match('/<nav class="sp-tab-layar".*?<\/nav>/s', $html, $nav);
            preg_match_all('/<a [^>]*>(.*?)<\/a>/s', $nav[0] ?? '', $m);
            $this->assertSame($tab, array_map(fn ($t) => trim(html_entity_decode(strip_tags($t))), $m[1]), "$jalur untuk {$peran->value}");
            $this->assertMatchesRegularExpression('/aria-current="page"[^>]*>\s*'.preg_quote($aktif, '/').'\s*</', $nav[0]);
        }
    }

    public function test_atlet_dan_layar_lain_tidak_mendapat_tab(): void
    {
        $atlet = User::factory()->forAthlete(Athlete::factory()->create())->create();

        $this->actingAs($atlet)->get('/tes')->assertOk()->assertDontSee('sp-tab-layar', false)->assertDontSee('Riset', false);
        $this->actingAs($this->sebagai(Role::PelatihFisik))->get('/atlet')->assertOk()->assertDontSee('sp-tab-layar', false);
    }

    public function test_pengaturan_global_hanya_untuk_pemegangnya(): void
    {
        config(['app.email_pengaturan' => ['aulia@contoh.test']]);
        $biasa = $this->sebagai(Role::PelatihFisik);
        $pemegang = $this->sebagai(Role::PelatihFisik, 'aulia@contoh.test');

        foreach (['/pengaturan/ambang', '/kuesioner', '/kuesioner/create'] as $jalur) {
            $this->actingAs($biasa)->get($jalur)->assertForbidden();
            $this->actingAs($pemegang)->get($jalur)->assertOk();
        }
        $this->actingAs($biasa)->put('/pengaturan/ambang', [])->assertForbidden();
        $this->actingAs($biasa)->put('/efektivitas', ['manual' => ['isi_kesiapan' => 4]])->assertForbidden();
        $this->actingAs($pemegang)->put('/efektivitas', ['manual' => ['isi_kesiapan' => 4]])->assertRedirect('/efektivitas');
    }

    public function test_tanpa_daftar_email_tidak_ada_pelatih_yang_memegang_pengaturan(): void
    {
        config(['app.email_pengaturan' => []]);

        $this->assertFalse($this->sebagai(Role::PelatihFisik)->bolehAturSistem());
        $this->assertTrue($this->sebagai(Role::Pengelola, 'pengelola@contoh.test')->bolehAturSistem());

        config(['app.email_pengaturan' => ['*']]);
        $this->assertTrue($this->sebagai(Role::PelatihFisik, 'b@contoh.test')->bolehAturSistem());
        $this->assertFalse($this->sebagai(Role::PelatihTeknik, 'c@contoh.test')->bolehAturSistem());
        $this->assertFalse($this->sebagai(Role::Manajemen, 'd@contoh.test')->bolehAturSistem());
    }

    public function test_hitungan_daftar_sesi_tes_hanya_atlet_aktif(): void
    {
        $sesi = TestSession::factory()->create(['sport' => 'sepak_takraw']);
        $item = TestItem::factory()->create();
        $atlet = Athlete::factory()->count(3)->create(['sport' => 'sepak_takraw']);
        foreach ($atlet as $a) {
            Anthropometric::factory()->for($sesi, 'testSession')->create(['athlete_id' => $a->id]);
            TestResult::factory()->create(['test_session_id' => $sesi->id, 'athlete_id' => $a->id, 'test_item_id' => $item->id]);
        }
        $atlet[0]->update(['is_active' => false]);

        // Dulu tertulis "3 dari 2": atlet nonaktif terhitung, padahal penyebutnya atlet aktif.
        $this->actingAs($this->sebagai(Role::PelatihFisik))->get('/tes')->assertOk()
            ->assertSee('2 dari 2')->assertDontSee('3 dari 2');
    }

    public function test_pelatih_teknik_diberi_tahu_kenapa_angkanya_bisa_berbeda(): void
    {
        $kalimat = 'Jawaban soal kesehatan hanya dibaca pelatih fisik';
        Athlete::factory()->create();

        // Selalu tampil, juga saat angkanya sama: catatan yang muncul hanya saat
        // berbeda justru membocorkan bahwa hari itu ada atlet yang mengeluh.
        foreach (['/dasbor', '/dasbor/pemulihan'] as $jalur) {
            $this->actingAs($this->sebagai(Role::PelatihTeknik, uniqid().'@contoh.test'))->get($jalur)->assertOk()->assertSee($kalimat);
            $this->actingAs($this->sebagai(Role::PelatihFisik, uniqid().'@contoh.test'))->get($jalur)->assertOk()->assertDontSee($kalimat);
        }
    }

    public function test_daftar_latihan_atlet_muat_di_ponsel(): void
    {
        $atlet = User::factory()->forAthlete(Athlete::factory()->create())->create();
        $sesi = TrainingSession::factory()->create(['label' => 'fisik', 'duration_minutes' => 95, 'session_date' => now()]);
        SessionParticipation::factory()->create([
            'training_session_id' => $sesi->id, 'athlete_id' => $atlet->athlete_id, 'attendance' => Attendance::Hadir, 'rpe' => null,
        ]);

        $html = $this->actingAs($atlet)->get('/latihan')->assertOk()->getContent();
        preg_match_all('/<th scope="col">(.*?)<\/th>/s', $html, $m);

        // Jenis dan durasi menyatu dengan tanggalnya, supaya RPE tidak terdorong keluar layar.
        $this->assertSame(['Latihan', 'RPE kamu', 'Hadir'], array_map('trim', $m[1]));
        $this->assertMatchesRegularExpression('/Fisik, 95 menit/', $html);
        $this->assertStringContainsString('Isi RPE', $html);
    }

    public function test_ganti_sandi_ada_di_samping_tombol_keluar_untuk_semua_peran(): void
    {
        $atlet = User::factory()->forAthlete(Athlete::factory()->create())->create();

        foreach ([$atlet, $this->sebagai(Role::PelatihFisik)] as $u) {
            $html = $this->actingAs($u)->get('/ganti-sandi')->assertOk()->getContent();
            $this->assertMatchesRegularExpression('/<div class="sp-nav-pengguna">.*?<a href="\/ganti-sandi"[^>]*>\s*Ganti sandi\s*<\/a>.*?Keluar/s', $html);
        }
    }
}
