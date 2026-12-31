<?php

namespace Tests\Feature\Load;

use App\Enums\Attendance;
use App\Enums\Role;
use App\Models\Athlete;
use App\Models\AuditLog;
use App\Models\SessionParticipation;
use App\Models\TrainingSession;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use RuntimeException;
use Tests\TestCase;

/**
 * Layar sesi latihan: satu POST menyimpan sesi beserta kehadiran dan RPE
 * seluruh skuad, dan load_au selalu mengikuti durasi dan RPE terkini.
 */
class TrainingSessionTest extends TestCase
{
    use RefreshDatabase;

    private User $pelatih;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-11-23 08:00 Asia/Jakarta');

        $this->pelatih = User::factory()->role(Role::PelatihFisik)->create();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /**
     * @param  Collection<int, Athlete>  $atlet
     * @param  array<int, array{attendance?: Attendance, rpe?: int|null}>  $baris  satu entri per atlet, berurutan
     * @param  array<string, mixed>  $sesi  menimpa isian sesi
     * @return array<string, mixed>
     */
    private function isian($atlet, array $baris = [], array $sesi = []): array
    {
        return array_merge([
            'session_date' => '2026-11-23',
            'duration_minutes' => 90,
            'label' => 'fisik',
            'notes' => null,
            'participations' => $atlet->values()->map(fn (Athlete $a, int $i) => [
                'athlete_id' => $a->id,
                'attendance' => ($baris[$i]['attendance'] ?? Attendance::Hadir)->value,
                'rpe' => array_key_exists('rpe', $baris[$i] ?? []) ? $baris[$i]['rpe'] : 7,
            ])->all(),
        ], $sesi);
    }

    public function test_pelatih_fisik_membuat_sesi_dengan_kehadiran(): void
    {
        $skuad = Athlete::factory()->count(24)->create();

        $this->actingAs($this->pelatih)
            ->post('/latihan', $this->isian($skuad, [], ['notes' => 'Latihan pagi']))
            ->assertRedirect();

        $sesi = TrainingSession::query()->sole();
        $this->assertSame('2026-11-23', $sesi->session_date->toDateString());
        $this->assertSame(90, $sesi->duration_minutes);
        $this->assertSame('fisik', $sesi->label);
        $this->assertSame('Latihan pagi', $sesi->notes);
        $this->assertSame(24, SessionParticipation::query()->where('training_session_id', $sesi->id)->count());
        $this->assertSame(1, AuditLog::query()->where('action', 'latihan.dibuat')->count());
    }

    public function test_beban_tersimpan_untuk_yang_hadir(): void
    {
        $atlet = Athlete::factory()->create();

        $this->actingAs($this->pelatih)
            ->post('/latihan', $this->isian(collect([$atlet]), [['rpe' => 7]]))
            ->assertRedirect();

        $baris = SessionParticipation::query()->sole();
        $this->assertSame(7, $baris->rpe);
        $this->assertSame(630, $baris->load_au);
    }

    public function test_rpe_tidak_disimpan_untuk_yang_tidak_hadir(): void
    {
        $atlet = Athlete::factory()->create();

        // RPE dikirim bersama status Sakit: server harus membuangnya.
        $this->actingAs($this->pelatih)
            ->post('/latihan', $this->isian(collect([$atlet]), [['attendance' => Attendance::Sakit, 'rpe' => 8]]))
            ->assertRedirect();

        $baris = SessionParticipation::query()->sole();
        $this->assertSame(Attendance::Sakit, $baris->attendance);
        $this->assertNull($baris->rpe);
        $this->assertNull($baris->load_au);
    }

    public function test_hadir_tanpa_rpe_menyimpan_beban_kosong(): void
    {
        $atlet = Athlete::factory()->create();

        $this->actingAs($this->pelatih)
            ->post('/latihan', $this->isian(collect([$atlet]), [['rpe' => null]]))
            ->assertRedirect();

        $baris = SessionParticipation::query()->sole();
        $this->assertNull($baris->rpe);
        $this->assertNull($baris->load_au);
    }

    public function test_rpe_di_luar_satu_sampai_sepuluh_ditolak(): void
    {
        $atlet = Athlete::factory()->create();

        foreach ([0, 11] as $rpe) {
            $this->actingAs($this->pelatih)
                ->post('/latihan', $this->isian(collect([$atlet]), [['rpe' => $rpe]]))
                ->assertSessionHasErrors('participations.0.rpe');
        }

        $this->assertSame(0, TrainingSession::query()->count());
    }

    public function test_tanggal_sesi_tidak_boleh_di_masa_depan(): void
    {
        $atlet = Athlete::factory()->create();

        $this->actingAs($this->pelatih)
            ->post('/latihan', $this->isian(collect([$atlet]), [], ['session_date' => '2026-11-24']))
            ->assertSessionHasErrors('session_date');
    }

    public function test_atlet_yang_sama_dua_kali_ditolak(): void
    {
        $atlet = Athlete::factory()->create();

        $this->actingAs($this->pelatih)
            ->post('/latihan', $this->isian(collect([$atlet, $atlet])))
            ->assertSessionHasErrors('participations.0.athlete_id');
    }

    public function test_sesi_dan_kehadiran_disimpan_dalam_satu_transaksi(): void
    {
        $skuad = Athlete::factory()->count(3)->create();
        $dibuat = 0;

        // Baris ketiga gagal di tengah jalan: tidak boleh ada sesi setengah jadi.
        SessionParticipation::creating(function () use (&$dibuat): void {
            if (++$dibuat === 3) {
                throw new RuntimeException('gagal menyimpan baris ketiga');
            }
        });

        $this->withoutExceptionHandling();

        try {
            $this->actingAs($this->pelatih)->post('/latihan', $this->isian($skuad));
            $this->fail('Penyimpanan seharusnya gagal.');
        } catch (RuntimeException) {
            // yang diperiksa justru keadaan database setelahnya
        }

        $this->assertSame(0, TrainingSession::query()->count());
        $this->assertSame(0, SessionParticipation::query()->count());
    }

    public function test_mengubah_durasi_menghitung_ulang_beban_semua_baris(): void
    {
        $sesi = TrainingSession::factory()->create(['session_date' => '2026-11-20', 'duration_minutes' => 90]);
        $hadir = SessionParticipation::factory()->create(['training_session_id' => $sesi->id, 'rpe' => 6]);
        $sakit = SessionParticipation::factory()->create([
            'training_session_id' => $sesi->id, 'attendance' => Attendance::Sakit, 'rpe' => null,
        ]);
        $this->assertSame(540, $hadir->fresh()->load_au);

        $this->actingAs($this->pelatih)
            ->put("/latihan/{$sesi->id}", $this->isian(
                collect([$hadir->athlete, $sakit->athlete]),
                [['rpe' => 6], ['attendance' => Attendance::Sakit, 'rpe' => null]],
                ['session_date' => '2026-11-20', 'duration_minutes' => 60],
            ))
            ->assertRedirect("/latihan/{$sesi->id}");

        $this->assertSame(360, $hadir->fresh()->load_au);
        $this->assertNull($sakit->fresh()->load_au);
        $this->assertSame(1, AuditLog::query()->where('action', 'latihan.diubah')->count());
    }

    public function test_mengubah_kehadiran_dari_hadir_ke_alfa_mengosongkan_rpe_dan_beban(): void
    {
        $sesi = TrainingSession::factory()->create(['session_date' => '2026-11-20']);
        $baris = SessionParticipation::factory()->create(['training_session_id' => $sesi->id, 'rpe' => 6]);

        $this->actingAs($this->pelatih)
            ->put("/latihan/{$sesi->id}", $this->isian(
                collect([$baris->athlete]),
                [['attendance' => Attendance::Alfa, 'rpe' => 6]],
                ['session_date' => '2026-11-20'],
            ))
            ->assertRedirect();

        $baru = $baris->fresh();
        $this->assertSame(Attendance::Alfa, $baru->attendance);
        $this->assertNull($baru->rpe);
        $this->assertNull($baru->load_au);
        $this->assertSame(1, SessionParticipation::query()->count());
    }

    public function test_atlet_hanya_bisa_mengisi_rpe_miliknya(): void
    {
        $sesi = TrainingSession::factory()->create(['duration_minutes' => 80]);
        $milikku = SessionParticipation::factory()->create(['training_session_id' => $sesi->id, 'rpe' => null]);
        $milikLain = SessionParticipation::factory()->create(['training_session_id' => $sesi->id, 'rpe' => null]);
        $atlet = User::factory()->forAthlete($milikku->athlete)->create();

        // Badan kosong: kebocoran aturan validasi akan tampil sebagai 422.
        $this->actingAs($atlet)
            ->put("/latihan/{$sesi->id}/partisipasi/{$milikLain->id}", [])
            ->assertForbidden();
        $this->assertNull($milikLain->fresh()->rpe);

        // Mengirim attendance tidak boleh mengubahnya; hanya rpe yang dibaca.
        $this->actingAs($atlet)
            ->put("/latihan/{$sesi->id}/partisipasi/{$milikku->id}", ['rpe' => 5, 'attendance' => 'alfa'])
            ->assertRedirect("/latihan/{$sesi->id}");

        $baru = $milikku->fresh();
        $this->assertSame(5, $baru->rpe);
        $this->assertSame(400, $baru->load_au);
        $this->assertSame(Attendance::Hadir, $baru->attendance);
    }

    public function test_atlet_tidak_bisa_mengisi_rpe_di_luar_satu_sampai_sepuluh(): void
    {
        $baris = SessionParticipation::factory()->create(['rpe' => null]);
        $atlet = User::factory()->forAthlete($baris->athlete)->create();

        $this->actingAs($atlet)
            ->put("/latihan/{$baris->training_session_id}/partisipasi/{$baris->id}", ['rpe' => 11])
            ->assertSessionHasErrors('rpe');
        $this->assertNull($baris->fresh()->rpe);
    }

    public function test_atlet_yang_tidak_hadir_tidak_bisa_mengisi_rpe(): void
    {
        $baris = SessionParticipation::factory()->create(['attendance' => Attendance::Izin, 'rpe' => null]);
        $atlet = User::factory()->forAthlete($baris->athlete)->create();

        $this->actingAs($atlet)
            ->put("/latihan/{$baris->training_session_id}/partisipasi/{$baris->id}", ['rpe' => 5])
            ->assertSessionHasErrors('rpe');

        $baris = $baris->fresh();
        $this->assertNull($baris->rpe);
        $this->assertNull($baris->load_au);
    }

    public function test_partisipasi_dari_sesi_lain_tidak_cocok_dengan_alamatnya(): void
    {
        $baris = SessionParticipation::factory()->create(['rpe' => null]);
        $sesiLain = TrainingSession::factory()->create();
        $atlet = User::factory()->forAthlete($baris->athlete)->create();

        $this->actingAs($atlet)
            ->put("/latihan/{$sesiLain->id}/partisipasi/{$baris->id}", ['rpe' => 5])
            ->assertNotFound();
    }

    public function test_atlet_tidak_bisa_membuat_atau_mengubah_sesi(): void
    {
        $baris = SessionParticipation::factory()->create();
        $atlet = User::factory()->forAthlete($baris->athlete)->create();

        $this->actingAs($atlet)->post('/latihan', [])->assertForbidden();
        $this->actingAs($atlet)->put("/latihan/{$baris->training_session_id}", [])->assertForbidden();
        $this->actingAs($atlet)->get('/latihan/create')->assertForbidden();
    }

    public function test_atlet_hanya_melihat_sesi_miliknya(): void
    {
        $milikku = SessionParticipation::factory()->create();
        $sesiLain = SessionParticipation::factory()->create();
        $milikku->session->update(['label' => 'sesi-diikuti']);
        $sesiLain->session->update(['label' => 'sesi-asing']);
        $atlet = User::factory()->forAthlete($milikku->athlete)->create();

        $this->actingAs($atlet)->get("/latihan/{$milikku->training_session_id}")
            ->assertOk()
            ->assertDontSee($sesiLain->athlete->code);
        $this->actingAs($atlet)->get("/latihan/{$sesiLain->training_session_id}")->assertForbidden();
        $this->actingAs($atlet)->get('/latihan')
            ->assertOk()
            ->assertSee('sesi-diikuti')
            ->assertDontSee('sesi-asing');
    }

    public function test_layar_membuat_sesi_tidak_memilih_kehadiran_siapa_pun(): void
    {
        Athlete::factory()->count(3)->create();

        $html = $this->actingAs($this->pelatih)->get('/latihan/create')->assertOk()->getContent();

        $this->assertSame(12, preg_match_all('/type="radio"/', $html));
        $this->assertSame(0, preg_match('/type="radio"[^>]*checked/', $html));
    }

    public function test_membuat_sesi_menolak_atlet_tanpa_kehadiran(): void
    {
        $atlet = Athlete::factory()->create();
        $data = $this->isian(collect([$atlet]));
        unset($data['participations'][0]['attendance']);

        $this->actingAs($this->pelatih)->post('/latihan', $data)
            ->assertSessionHasErrors('participations.0.attendance');
        $this->assertSame(0, TrainingSession::query()->count());
    }

    public function test_mengedit_durasi_tidak_mengarang_kehadiran_atlet_baru(): void
    {
        $sesi = TrainingSession::factory()->create(['session_date' => '2026-11-20', 'duration_minutes' => 90]);
        $lama = SessionParticipation::factory()->create(['training_session_id' => $sesi->id, 'rpe' => 6]);
        // Atlet aktif yang baru diaktifkan setelah sesi itu berlangsung.
        $baru = Athlete::factory()->create();

        $layar = $this->actingAs($this->pelatih)->get("/latihan/{$sesi->id}/edit")->assertOk();
        $layar->assertSee('Belum dicatat');
        $this->assertSame(1, preg_match_all('/type="radio"[^>]*checked/', $layar->getContent()));

        // Persis yang dikirim peramban: radio atlet baru tidak terpilih, jadi tanpa attendance.
        $this->actingAs($this->pelatih)
            ->put("/latihan/{$sesi->id}", [
                'session_date' => '2026-11-20',
                'duration_minutes' => 60,
                'label' => 'fisik',
                'participations' => [
                    ['athlete_id' => $lama->athlete_id, 'attendance' => 'hadir', 'rpe' => 6],
                    ['athlete_id' => $baru->id, 'rpe' => ''],
                ],
            ])
            ->assertRedirect();

        $this->assertDatabaseMissing('session_participations', ['athlete_id' => $baru->id]);
        $this->assertSame(360, $lama->fresh()->load_au);
    }

    public function test_rpe_tanpa_kehadiran_ditolak(): void
    {
        $sesi = TrainingSession::factory()->create(['session_date' => '2026-11-20']);
        $baru = Athlete::factory()->create();

        $this->actingAs($this->pelatih)
            ->put("/latihan/{$sesi->id}", [
                'session_date' => '2026-11-20',
                'duration_minutes' => 90,
                'label' => 'fisik',
                'participations' => [['athlete_id' => $baru->id, 'rpe' => 7]],
            ])
            ->assertSessionHasErrors('participations.0.rpe');
        $this->assertDatabaseMissing('session_participations', ['athlete_id' => $baru->id]);
    }

    public function test_hook_sesi_menghitung_ulang_beban_tanpa_lewat_http(): void
    {
        $sesi = TrainingSession::factory()->create(['duration_minutes' => 90]);
        $hadir = SessionParticipation::factory()->create(['training_session_id' => $sesi->id, 'rpe' => 6]);
        $sakit = SessionParticipation::factory()->create([
            'training_session_id' => $sesi->id, 'attendance' => Attendance::Sakit, 'rpe' => null,
        ]);
        $this->assertSame(540, $hadir->fresh()->load_au);

        // Instance yang sama dengan yang baru dibuat: update() tetap harus memicu hitung ulang.
        $sesi->update(['duration_minutes' => 60]);

        $this->assertSame(360, $hadir->fresh()->load_au);
        $this->assertNull($sakit->fresh()->load_au);
    }

    public function test_rpe_yang_diisi_atlet_tidak_tertimpa_formulir_pelatih_yang_basi(): void
    {
        $sesi = TrainingSession::factory()->create(['session_date' => '2026-11-20', 'duration_minutes' => 90]);
        $baris = SessionParticipation::factory()->create(['training_session_id' => $sesi->id, 'rpe' => null]);

        // Atlet mengisi RPE sementara formulir pelatih (yang dimuat saat RPE masih kosong) terbuka.
        $baris->update(['rpe' => 8]);

        $this->actingAs($this->pelatih)
            ->put("/latihan/{$sesi->id}", $this->isian(
                collect([$baris->athlete]),
                [['rpe' => null]],
                ['session_date' => '2026-11-20'],
            ))
            ->assertRedirect();

        $baru = $baris->fresh();
        $this->assertSame(8, $baru->rpe);
        $this->assertSame(720, $baru->load_au);
    }

    /**
     * Hitungan "hadir dari total" di daftar sesi mencakup seluruh skuad. Atlet
     * hanya melihat sesinya sendiri, tetapi tidak boleh melihat angka tentang
     * atlet lain di sesi itu: layar detail sudah menahannya, dan daftar tidak
     * boleh membocorkannya satu klik sebelumnya.
     */
    public function test_atlet_tidak_melihat_hitungan_skuad_di_daftar_sesi(): void
    {
        $sesi = TrainingSession::factory()->create(['session_date' => '2026-11-23']);
        $milikku = SessionParticipation::factory()->create([
            'training_session_id' => $sesi->id,
            'athlete_id' => Athlete::factory()->create()->id,
            'attendance' => Attendance::Hadir,
        ]);
        foreach (range(1, 3) as $_) {
            SessionParticipation::factory()->create([
                'training_session_id' => $sesi->id,
                'athlete_id' => Athlete::factory()->create()->id,
                'attendance' => Attendance::Hadir,
            ]);
        }

        $saya = User::factory()->role(Role::Atlet)->create(['athlete_id' => $milikku->athlete_id]);
        $atlet = $this->actingAs($saya)->get('/latihan')->assertOk();
        $atlet->assertDontSee('4 dari 4')->assertDontSee('dari 4');

        /*
         * Kolomnya hilang, bukan diisi tanda hubung. Satu kolom yang isinya
         * "—" di setiap baris tetap memberi tahu bahwa ada yang disembunyikan,
         * sambil memakan lebar yang berharga di ponsel.
         */
        $atlet->assertDontSee('>Hadir <span', false);
        $atlet->assertDontSee('Intensitas (RPE) rata-rata');
        // Tiga kolom supaya muat di ponsel; RPE dan kehadiran hanya miliknya.
        $this->assertSame(
            3,
            substr_count(preg_split('/<tbody/', $atlet->getContent())[0], '<th scope="col">'),
            'Daftar sesi untuk atlet: latihan, RPE kamu, hadir.',
        );
        $atlet->assertSee('<th scope="col">Hadir</th>', false)->assertSee('RPE kamu');

        // Pelatih tetap melihat keduanya.
        $pelatih = $this->actingAs(User::factory()->role(Role::PelatihFisik)->create())->get('/latihan')->assertOk();
        $pelatih->assertSee('4 dari 4');
        $pelatih->assertSee('>Hadir <span', false);
    }

    public function test_pelatih_teknik_hanya_melihat(): void
    {
        $sesi = TrainingSession::factory()->create();
        $teknik = User::factory()->role(Role::PelatihTeknik)->create();

        $this->actingAs($teknik)->get('/latihan')->assertOk();
        $this->actingAs($teknik)->get("/latihan/{$sesi->id}")->assertOk();

        // Badan kosong: kebocoran aturan validasi akan tampil sebagai 422.
        $this->actingAs($teknik)->post('/latihan', [])->assertForbidden();
        $this->actingAs($teknik)->put("/latihan/{$sesi->id}", [])->assertForbidden();
        $this->actingAs($teknik)->get('/latihan/create')->assertForbidden();
        $this->actingAs($teknik)->get("/latihan/{$sesi->id}/edit")->assertForbidden();
        $this->assertSame(1, TrainingSession::query()->count());
    }

    public function test_manajemen_tidak_bisa_membuka_daftar_sesi(): void
    {
        $sesi = TrainingSession::factory()->create();
        $manajemen = User::factory()->role(Role::Manajemen)->create();

        $this->actingAs($manajemen)->get('/latihan')->assertForbidden();
        $this->actingAs($manajemen)->get("/latihan/{$sesi->id}")->assertForbidden();
        $this->actingAs($manajemen)->post('/latihan', [])->assertForbidden();
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        $this->get('/latihan')->assertRedirect('/login');
    }

    public function test_formulir_membuat_sesi_memakai_hari_wib_dan_menampilkan_atlet_aktif(): void
    {
        // 01:00 WIB tanggal 23 masih tanggal 22 di UTC.
        Carbon::setTestNow('2026-11-23 01:00 Asia/Jakarta');
        $aktif = Athlete::factory()->create();
        $nonaktif = Athlete::factory()->inactive()->create();

        $this->actingAs($this->pelatih)->get('/latihan/create')
            ->assertOk()
            ->assertSee('value="2026-11-23"', false)
            ->assertSee($aktif->code)
            ->assertDontSee($nonaktif->code);
    }

    /**
     * Atlet nonaktif: hanya baris yang sudah ada yang boleh disunting. Aturan
     * yang sama dijaga StoreAnthropometricRequest dan StoreTestResultRequest.
     * Tanpa penjagaan ini, kehadiran dan load_au bisa dibuat untuk atlet
     * nonaktif: tak terlihat di /dasbor yang menyaring is_active, tetapi tetap
     * terhitung di halaman detail atletnya.
     */
    public function test_atlet_nonaktif_tidak_bisa_dibuatkan_kehadiran_baru(): void
    {
        $nonaktif = Athlete::factory()->inactive()->create();

        $this->actingAs($this->pelatih)
            ->post('/latihan', $this->isian(collect([$nonaktif])))
            ->assertSessionHasErrors(['participations.0.athlete_id']);

        $this->assertSame(0, SessionParticipation::count());
        $this->assertSame(0, TrainingSession::count());
    }

    public function test_atlet_yang_dinonaktifkan_kemudian_tetap_bisa_disunting(): void
    {
        $atlet = Athlete::factory()->create();

        $this->actingAs($this->pelatih)
            ->post('/latihan', $this->isian(collect([$atlet])))
            ->assertRedirect();

        $sesi = TrainingSession::query()->firstOrFail();
        $atlet->update(['is_active' => false]);

        // Barisnya sudah ada, jadi koreksi RPE dan durasi tetap boleh.
        $this->actingAs($this->pelatih)
            ->put("/latihan/{$sesi->id}", $this->isian(collect([$atlet]), [['attendance' => Attendance::Hadir, 'rpe' => 5]]))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame(5, SessionParticipation::query()->firstOrFail()->rpe);
    }

    public function test_halaman_sesi_menampilkan_beban_per_atlet(): void
    {
        $sesi = TrainingSession::factory()->create(['duration_minutes' => 90]);
        SessionParticipation::factory()->create(['training_session_id' => $sesi->id, 'rpe' => 7]);

        $this->actingAs($this->pelatih)->get("/latihan/{$sesi->id}")
            ->assertOk()
            ->assertSee('630');
    }

    public function test_atlet_mengisi_rpe_lewat_tombol_angka_tanpa_tabel(): void
    {
        $baris = SessionParticipation::factory()->create(['rpe' => 7]);
        $atlet = User::factory()->forAthlete($baris->athlete)->create();

        $isi = $this->actingAs($atlet)->get("/latihan/{$baris->training_session_id}")->assertOk()->getContent();

        $this->assertSame(10, preg_match_all('/<input type="radio"[^>]*name="rpe"/', $isi));
        $this->assertSame(1, preg_match('/<input type="radio"[^>]*value="7"[^>]*\bchecked\b/', $isi));
        $this->assertStringNotContainsString('<table', $isi);
    }

    public function test_atlet_yang_tidak_hadir_tidak_melihat_tombol_rpe(): void
    {
        $baris = SessionParticipation::factory()->create(['attendance' => Attendance::Izin, 'rpe' => null]);
        $atlet = User::factory()->forAthlete($baris->athlete)->create();

        $this->actingAs($atlet)->get("/latihan/{$baris->training_session_id}")
            ->assertOk()
            ->assertDontSee('name="rpe"', false)
            ->assertSee('RPE hanya diisi untuk sesi yang kamu hadiri.');
    }
}
