<?php

namespace Tests\Feature\Readiness;

use App\Actions\Readiness\RecordReadinessEntry;
use App\Models\Athlete;
use App\Models\ReadinessEntry;
use App\Models\ReadinessQuestionnaire;
use App\Models\User;
use App\Support\Pemulihan\ArahPemulihan;
use App\Support\Readiness\ReadinessScorer;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Tujuh butir wellness harus persis Tabel 2.3 pada naskah klien (Formulir
 * Monitoring Harian Atlet PPLM DKI Jakarta, 2026).
 *
 * Yang dijaga bukan hanya teksnya, tetapi arah skalanya. Pernah tiga butir
 * (kelelahan, nyeri otot, stres) berarah terbalik di sini, sementara tabel
 * menulis nilai 5 sebagai kondisi paling baik untuk SEMUA butir. Akibatnya
 * atlet yang menjawab 5 di tiap butir, yang menurut tabel berarti kondisi
 * terbaik, hanya memperoleh 3,29 dari 5. Selisih itu tidak terlihat di layar
 * mana pun, jadi hanya tes yang bisa menahannya kembali.
 */
class ButirWellnessTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Teks, urutan, dan label kedua ujung skala, apa adanya dari Tabel 2.3.
     *
     * @var list<array{string, string, string}>
     */
    private const TABEL_2_3 = [
        ['Kualitas tidur', 'Sangat sulit tidur', 'Sangat nyenyak'],
        ['Kelelahan', 'Sangat lelah', 'Sangat segar'],
        ['Nyeri otot', 'Sangat nyeri', 'Tidak nyeri'],
        ['Stres', 'Sangat stres', 'Sangat santai'],
        ['Motivasi dan antusias latihan', 'Tidak ada', 'Sangat antusias'],
        ['Kesehatan', 'Sakit berat', 'Sangat sehat'],
        ['Suasana hati (mood)', 'Sangat buruk', 'Sangat baik'],
    ];

    private function terbitkan(): ReadinessQuestionnaire
    {
        $this->seed(DemoDataSeeder::class);

        $kuesioner = ReadinessQuestionnaire::active();
        $this->assertNotNull($kuesioner, 'Seeder demo harus menerbitkan satu kuesioner aktif.');

        return $kuesioner;
    }

    public function test_tujuh_butir_persis_tabel_2_3(): void
    {
        $butir = $this->terbitkan()->questions()->orderBy('order')->get();

        $this->assertCount(7, $butir, 'Butir kedelapan formulir asli memang tidak dipakai.');

        foreach (self::TABEL_2_3 as $i => [$teks, $labelMin, $labelMaks]) {
            $this->assertSame($i + 1, $butir[$i]->order);
            $this->assertSame($teks, $butir[$i]->text);
            $this->assertSame($labelMin, $butir[$i]->label_min);
            $this->assertSame($labelMaks, $butir[$i]->label_max);
            $this->assertSame(1, $butir[$i]->scale_min);
            $this->assertSame(5, $butir[$i]->scale_max);
        }
    }

    public function test_nilai_lima_selalu_kondisi_paling_baik(): void
    {
        $butir = $this->terbitkan()->questions()->orderBy('order')->get();

        foreach ($butir as $p) {
            $this->assertTrue(
                $p->higher_is_better,
                "Butir \"{$p->text}\" berarah terbalik; Tabel 2.3 menulis 5 sebagai kondisi paling baik."
            );
        }
    }

    /**
     * Pembuktian ujung ke ujung, bukan lewat kolom arah: skor benar-benar
     * mencapai batas atas dan batas bawah skalanya.
     */
    public function test_jawaban_lima_semua_menghasilkan_skor_penuh(): void
    {
        $butir = $this->terbitkan()->questions()->orderBy('order')->get();

        $this->assertSame(5.0, ReadinessScorer::score($butir->map(fn ($p): array => [$p, 5])));
        $this->assertSame(1.0, ReadinessScorer::score($butir->map(fn ($p): array => [$p, 1])));
        $this->assertSame(3.0, ReadinessScorer::score($butir->map(fn ($p): array => [$p, 3])));
    }

    /**
     * Saran arah pemulihan dicocokkan dari KATA KUNCI teks pertanyaan, bukan
     * nomor urut, jadi penggantian nama butir bisa diam-diam membuat satu
     * butir tak bertema. Itu yang terjadi pada "Kesehatan", yang menggantikan
     * "Nafsu makan": ia sempat jatuh ke keranjang 'lain'.
     */
    public function test_setiap_butir_punya_tema_arah_pemulihan(): void
    {
        $butir = $this->terbitkan()->questions()->orderBy('order')->get();

        foreach ($butir as $p) {
            $this->assertNotSame(
                'lain',
                ArahPemulihan::tema($p->text),
                "Butir \"{$p->text}\" tidak dikenali ArahPemulihan::tema(), sarannya akan jadi umum."
            );
        }

        $this->assertSame('kesehatan', ArahPemulihan::tema('Kesehatan'));
        $this->assertSame('lelah', ArahPemulihan::tema('Kelelahan'));
        $this->assertSame('semangat', ArahPemulihan::tema('Motivasi dan antusias latihan'));
        $this->assertSame('suasana', ArahPemulihan::tema('Suasana hati (mood)'));
    }

    /** Menyalin kuesioner jadi draft tidak boleh menjatuhkan label ujung skala. */
    public function test_salinan_draft_membawa_label(): void
    {
        $asal = $this->terbitkan();
        $draft = $asal->duplicateAsDraft();

        $this->assertSame(
            $asal->questions()->orderBy('order')->pluck('label_max')->all(),
            $draft->questions()->orderBy('order')->pluck('label_max')->all(),
        );
    }

    /**
     * Label itu alasan seluruh perubahan ini: tanpa kata di ujung skala, atlet
     * tidak bisa tahu 5 pada butir nyeri berarti sangat nyeri atau tidak nyeri.
     */
    public function test_formulir_atlet_menampilkan_label_kedua_ujung(): void
    {
        $this->terbitkan();

        $atlet = Athlete::query()->where('is_active', true)->orderBy('code')->firstOrFail();
        $pengguna = User::query()->where('athlete_id', $atlet->id)->firstOrFail();

        // Akun demo dibuat dengan sandi awal, dan selama belum diganti setiap
        // layar mengalihkan ke /ganti-sandi.
        $pengguna->forceFill(['must_change_password' => false])->save();

        // Seeder sudah mengisikan kesiapan hari ini, dan layar itu mengalihkan
        // atlet yang sudah mengisi. Yang diuji di sini formulir kosongnya.
        ReadinessEntry::query()
            ->where('athlete_id', $atlet->id)
            ->whereDate('entry_date', RecordReadinessEntry::hariIni()->toDateString())
            ->delete();

        $respons = $this->actingAs($pengguna)->get('/readiness');

        $respons->assertOk();
        $respons->assertSee('1 = Sangat nyeri');
        $respons->assertSee('5 = Tidak nyeri');
        $respons->assertSee('1 = Sangat lelah');
        $respons->assertSee('5 = Sangat segar');
        $respons->assertDontSee('= terendah');
        $respons->assertDontSee('= tertinggi');
    }
}
