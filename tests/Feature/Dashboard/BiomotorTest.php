<?php

namespace Tests\Feature\Dashboard;

use App\Enums\Role;
use App\Http\Controllers\Dashboard\ManagementController;
use App\Models\Athlete;
use App\Models\TestItem;
use App\Models\TestResult;
use App\Models\TestSession;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Dasbor Biomotor: rerata tim per item tes, arah perubahannya, dan grafik tren.
 * Arah adalah hal tersulit di layar ini: Sprint dan T Test membaik bila angkanya
 * turun, item lain membaik bila naik.
 */
class BiomotorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-11-23 06:00 Asia/Jakarta');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function item(string $nama, bool $tinggiBaik = true, array $atribut = []): TestItem
    {
        return TestItem::factory()->create(['name' => $nama, 'higher_is_better' => $tinggiBaik] + $atribut);
    }

    private function sesi(string $tanggal): TestSession
    {
        return TestSession::factory()->create(['test_date' => $tanggal, 'label' => 'Tes '.$tanggal]);
    }

    private function atlet(string $kode, string $posisi = 'smash', array $atribut = []): Athlete
    {
        return Athlete::factory()->create(['code' => $kode, 'position' => $posisi] + $atribut);
    }

    private function hasil(TestSession $sesi, Athlete $atlet, TestItem $item, ?float $nilai, string $sisi = ''): TestResult
    {
        return TestResult::factory()->create([
            'test_session_id' => $sesi->id,
            'athlete_id' => $atlet->id,
            'test_item_id' => $item->id,
            'side' => $sisi,
            'value' => $nilai,
            'extra' => $nilai === null ? ['alasan' => 'masukan tidak lengkap'] : null,
        ]);
    }

    private function buka(Role $peran = Role::PelatihFisik)
    {
        return $this->actingAs(User::factory()->role($peran)->create())->get('/dasbor/biomotor');
    }

    /** @return array<string, mixed> */
    private function kartu($respons, string $nama): array
    {
        $kartu = collect($respons->viewData('kartu'))->firstWhere('nama', $nama);
        $this->assertNotNull($kartu, "Kartu {$nama} tidak ada.");

        return $kartu;
    }

    public function test_rerata_tim_per_item(): void
    {
        $item = $this->item('Vertical jump');
        $sesi = $this->sesi('2026-10-01');
        foreach ([68, 70, 72] as $i => $nilai) {
            $this->hasil($sesi, $this->atlet('A0'.($i + 1)), $item, $nilai);
        }

        $respons = $this->buka()->assertOk();

        $this->assertSame(70.0, $this->kartu($respons, 'Vertical jump')['rerata']['']);
        $respons->assertSee('70,0', false);
    }

    public function test_arah_perubahan_memakai_kata_bukan_hanya_warna(): void
    {
        $sprint = $this->item('Sprint 20 m', false, ['unit' => 'detik']);
        $lompat = $this->item('Vertical jump');
        $awal = $this->sesi('2026-09-01');
        $akhir = $this->sesi('2026-10-01');
        $a = $this->atlet('A01');
        $this->hasil($awal, $a, $sprint, 3.30);
        $this->hasil($akhir, $a, $sprint, 3.27);
        $this->hasil($awal, $a, $lompat, 70);
        $this->hasil($akhir, $a, $lompat, 66);
        $b = $this->atlet('A02');
        $this->hasil($awal, $b, $sprint, 3.30);
        $this->hasil($akhir, $b, $sprint, 3.27);
        $this->hasil($awal, $b, $lompat, 70);
        $this->hasil($akhir, $b, $lompat, 66);

        $respons = $this->buka()->assertOk();

        // Sprint turun = membaik; lompat turun = memburuk. Menukar tanda menggagalkan keduanya.
        $this->assertSame('membaik', $this->kartu($respons, 'Sprint 20 m')['perubahan']['']['arah']);
        $this->assertSame('memburuk', $this->kartu($respons, 'Vertical jump')['perubahan']['']['arah']);
        $respons->assertSee('membaik')->assertSee('memburuk');
        $respons->assertSee('3,27', false)->assertSee('−0,03', false);
    }

    public function test_perubahan_dihitung_berpasangan_bukan_dari_komposisi_atlet(): void
    {
        $sprint = $this->item('Sprint 20 m', false, ['unit' => 'detik']);
        $awal = $this->sesi('2026-09-01');
        $akhir = $this->sesi('2026-10-01');
        $a = $this->atlet('A01');
        $b = $this->atlet('A02');
        $c = $this->atlet('A03');
        foreach ([[$a, 3.30], [$b, 3.40], [$c, 3.50]] as [$atlet, $nilai]) {
            $this->hasil($awal, $atlet, $sprint, $nilai);
        }
        // Atlet paling lambat absen; dua yang tersisa persis sama seperti sebelumnya.
        $this->hasil($akhir, $a, $sprint, 3.30);
        $this->hasil($akhir, $b, $sprint, 3.40);

        $respons = $this->buka()->assertOk();
        $kartu = $this->kartu($respons, 'Sprint 20 m');

        // Rerata tim turun dari 3,40 ke 3,35 hanya karena komposisi, dan itu tetap angka yang tampil.
        $this->assertEqualsWithDelta(3.35, $kartu['rerata'][''], 0.0001);
        $this->assertSame(2, $kartu['jumlah']);
        $this->assertSame('tetap', $kartu['perubahan']['']['arah']);
        $this->assertSame(0.0, $kartu['perubahan']['']['selisih']);
        $this->assertSame(2, $kartu['pasang']['']);
        $respons->assertDontSee('membaik');
    }

    public function test_jumlah_orang_rerata_dan_perbandingan_tampil_berbeda(): void
    {
        $lompat = $this->item('Vertical jump');
        $awal = $this->sesi('2026-09-01');
        $akhir = $this->sesi('2026-10-01');
        $atlet = [$this->atlet('A01'), $this->atlet('A02'), $this->atlet('A03')];
        foreach ($atlet as $a) {
            $this->hasil($awal, $a, $lompat, 60);
        }
        $this->hasil($akhir, $atlet[0], $lompat, 62);
        $this->hasil($akhir, $atlet[1], $lompat, 64);
        $this->hasil($akhir, $this->atlet('A04'), $lompat, 80); // baru ikut, tidak punya pembanding

        $respons = $this->buka()->assertOk();

        $this->assertSame(3, $respons->viewData('kartu')[0]['jumlah']);
        $this->assertSame(2, $respons->viewData('kartu')[0]['pasang']['']);
        $this->assertSame(3.0, $respons->viewData('kartu')[0]['perubahan']['']['selisih']);
        $respons->assertSee('dari 3 atlet')
            ->assertSee('dihitung dari 2 atlet yang ikut kedua sesi')
            ->assertSee('hanya dari atlet yang mengikuti kedua sesi');
    }

    public function test_pasangan_kurang_dari_dua_tidak_memunculkan_chip(): void
    {
        $lompat = $this->item('Vertical jump');
        $awal = $this->sesi('2026-09-01');
        $akhir = $this->sesi('2026-10-01');
        $a = $this->atlet('A01');
        $b = $this->atlet('A02');
        $this->hasil($awal, $a, $lompat, 60);
        $this->hasil($akhir, $a, $lompat, 70);
        $this->hasil($akhir, $b, $lompat, 72); // tidak ikut sesi awal

        $respons = $this->buka()->assertOk();
        $kartu = $this->kartu($respons, 'Vertical jump');

        $this->assertNull($kartu['perubahan']);
        $this->assertSame(1, $kartu['pasang']['']);
        $respons->assertDontSee('data-perubahan=', false)
            ->assertDontSee('membaik')->assertDontSee('memburuk')
            ->assertSee('hanya 1 atlet yang ikut kedua sesi');
    }

    public function test_hanya_sprint_membaik_tidak_memunculkan_kata_memburuk(): void
    {
        $sprint = $this->item('Sprint 20 m', false, ['unit' => 'detik']);
        $awal = $this->sesi('2026-09-01');
        $akhir = $this->sesi('2026-10-01');
        foreach (['A01', 'A02'] as $kode) {
            $a = $this->atlet($kode);
            $this->hasil($awal, $a, $sprint, 3.30);
            $this->hasil($akhir, $a, $sprint, 3.27);
        }

        $this->buka()->assertOk()->assertSee('membaik')->assertDontSee('memburuk');
    }

    public function test_tidak_berubah_berarti_tetap_bukan_membaik(): void
    {
        $lompat = $this->item('Vertical jump');
        $awal = $this->sesi('2026-09-01');
        $akhir = $this->sesi('2026-10-01');
        foreach (['A01', 'A02'] as $kode) {
            $a = $this->atlet($kode);
            $this->hasil($awal, $a, $lompat, 70);
            $this->hasil($akhir, $a, $lompat, 70);
        }

        $respons = $this->buka()->assertOk()->assertDontSee('memburuk')->assertDontSee('membaik');
        $this->assertSame('tetap', $this->kartu($respons, 'Vertical jump')['perubahan']['']['arah']);
    }

    public function test_tinggi_titik_grafik_berarti_lebih_baik_untuk_item_rendah_baik(): void
    {
        $sprint = $this->item('Sprint 20 m', false, ['unit' => 'detik']);
        $lompat = $this->item('Vertical jump');
        $a = $this->atlet('A01');
        foreach (['2026-09-01' => [3.30, 60], '2026-10-01' => [3.27, 66]] as $tgl => [$s, $l]) {
            $sesi = $this->sesi($tgl);
            $this->hasil($sesi, $a, $sprint, $s);
            $this->hasil($sesi, $a, $lompat, $l);
        }

        $respons = $this->buka()->assertOk();

        // Sprint turun (lebih cepat) dan lompat naik: keduanya lebih baik, jadi keduanya naik di layar.
        foreach (['Sprint 20 m', 'Vertical jump'] as $nama) {
            $titik = $this->kartu($respons, $nama)['grafik']['garis'][''];
            $this->assertSame(1.0, $titik[1]['baik'], $nama.' sesi terbaik harus di puncak');
            $this->assertSame(0.0, $titik[0]['baik'], $nama.' sesi terburuk harus di dasar');
            $this->assertLessThan($titik[0]['y'], $titik[1]['y'], $nama.': y lebih kecil berarti lebih tinggi di layar');
        }
    }

    public function test_atlet_nonaktif_tidak_ikut_rerata_dan_hitungan(): void
    {
        $item = $this->item('Vertical jump');
        $awal = $this->sesi('2026-09-01');
        $akhir = $this->sesi('2026-10-01');
        $aktif = $this->atlet('A01');
        $keluar = $this->atlet('A02', 'smash', ['is_active' => false]);
        $this->hasil($awal, $aktif, $item, 60);
        $this->hasil($akhir, $aktif, $item, 70);
        $this->hasil($awal, $keluar, $item, 20);
        $this->hasil($akhir, $keluar, $item, 10);
        $aktif2 = $this->atlet('A03');
        $this->hasil($awal, $aktif2, $item, 60);
        $this->hasil($akhir, $aktif2, $item, 70);

        $respons = $this->buka()->assertOk();
        $kartu = $this->kartu($respons, 'Vertical jump');

        $this->assertSame(70.0, $kartu['rerata']['']);
        $this->assertSame(2, $kartu['jumlah']);
        $this->assertSame(2, $kartu['posisi'][0]['jumlah']);
        $this->assertSame(2, $kartu['pasang']['']);
        $this->assertSame('membaik', $kartu['perubahan']['']['arah']);
        $this->assertSame(10.0, $kartu['perubahan']['']['selisih']);
        $respons->assertDontSee('A02');
    }

    public function test_item_baru_satu_sesi_tidak_dibandingkan(): void
    {
        $tTest = $this->item('T Test', false, ['unit' => 'detik']);
        $lompat = $this->item('Vertical jump');
        $awal = $this->sesi('2026-09-01');
        $akhir = $this->sesi('2026-10-01');
        $a = $this->atlet('A01');
        $this->hasil($awal, $a, $lompat, 60);
        $this->hasil($akhir, $a, $lompat, 61);
        $b = $this->atlet('A02');
        $this->hasil($awal, $b, $lompat, 62);
        $this->hasil($akhir, $b, $lompat, 63);
        $this->hasil($akhir, $a, $tTest, 10.1);

        $respons = $this->buka()->assertOk();
        $kartu = $this->kartu($respons, 'T Test');

        $this->assertTrue($kartu['satu_sesi']);
        $this->assertNull($kartu['perubahan']);
        $respons->assertSee('baru satu sesi');
        // Hanya Vertical jump yang punya chip perubahan.
        $this->assertSame(1, substr_count($respons->getContent(), 'data-perubahan='));
    }

    public function test_tidak_ada_peringkat_di_mana_pun(): void
    {
        $item = $this->item('Vertical jump');
        $sesi = $this->sesi('2026-10-01');
        $this->hasil($sesi, $this->atlet('A01'), $item, 70);
        $this->hasil($sesi, $this->atlet('A02'), $item, 60);

        $this->buka()->assertOk()->assertDontSee('Peringkat')->assertDontSee('%Performance')
            ->assertDontSee('peringkat')->assertDontSee('A01')->assertDontSee('A02');
    }

    public function test_rerata_per_posisi_mencantumkan_jumlah_orang(): void
    {
        $item = $this->item('Vertical jump');
        $sesi = $this->sesi('2026-10-01');
        foreach ([60, 66, 69] as $i => $nilai) {
            $this->hasil($sesi, $this->atlet('T0'.$i, 'tekong'), $item, $nilai);
        }
        foreach ([50, 52] as $i => $nilai) {
            $this->hasil($sesi, $this->atlet('S0'.$i, 'smash'), $item, $nilai);
        }

        $respons = $this->buka()->assertOk();
        $posisi = collect($this->kartu($respons, 'Vertical jump')['posisi'])->keyBy('posisi');

        $this->assertSame(3, $posisi['tekong']['jumlah']);
        $this->assertSame(65.0, $posisi['tekong']['rerata']['']);
        $this->assertSame(2, $posisi['smash']['jumlah']);
        $respons->assertSeeInOrder(['Tekong', '3 orang', '65,0'], false);
    }

    /**
     * Ambang kelompok kecil, konstanta yang sama dengan ringkasan manajemen.
     * Layar ini masih 403 bagi manajemen, tetapi bagian 10 spesifikasi
     * menjanjikan mereka akses; ambangnya harus sudah terpasang sebelum itu.
     */
    public function test_posisi_dengan_kurang_dari_tiga_atlet_tidak_menampilkan_rerata(): void
    {
        $item = $this->item('Vertical jump');
        $sesi = $this->sesi('2026-10-01');
        foreach ([60, 66, 69] as $i => $nilai) {
            $this->hasil($sesi, $this->atlet('T0'.$i, 'tekong'), $item, $nilai);
        }
        // Dua umpan: rerata 51,5 adalah hampir nilai keduanya.
        foreach ([51, 52] as $i => $nilai) {
            $this->hasil($sesi, $this->atlet('U0'.$i, 'umpan'), $item, $nilai);
        }

        $respons = $this->buka()->assertOk();
        $posisi = collect($this->kartu($respons, 'Vertical jump')['posisi'])->keyBy('posisi');

        $this->assertSame(ManagementController::AMBANG_KELOMPOK, 3);
        $this->assertFalse($posisi['umpan']['cukup']);
        $this->assertNull($posisi['umpan']['rerata']['']);
        $this->assertTrue($posisi['tekong']['cukup']);
        $this->assertSame(65.0, $posisi['tekong']['rerata']['']);

        $isi = $respons->getContent();
        foreach (['51,5', '51,0', '52,0'] as $angka) {
            $this->assertStringNotContainsString($angka, $isi);
        }
        $respons->assertSee('terlalu sedikit untuk ditampilkan');
    }

    public function test_nilai_kosong_dan_atlet_absen_tidak_dihitung_nol(): void
    {
        $item = $this->item('Vertical jump');
        $awal = $this->sesi('2026-09-01');
        $akhir = $this->sesi('2026-10-01');
        $a = $this->atlet('A01');
        $b = $this->atlet('A02');
        $c = $this->atlet('A03');
        $this->hasil($awal, $a, $item, 60);
        $this->hasil($awal, $b, $item, 70);
        // A03 absen di sesi awal (tanpa baris). Di sesi akhir A02 punya baris tetapi nilainya null.
        $this->hasil($akhir, $a, $item, 66);
        $this->hasil($akhir, $b, $item, null);
        $this->hasil($akhir, $c, $item, 70);
        $d = $this->atlet('A04');
        $this->hasil($awal, $d, $item, 64);
        $this->hasil($akhir, $d, $item, 68);

        $respons = $this->buka()->assertOk();
        $kartu = $this->kartu($respons, 'Vertical jump');

        // Rerata: A01 66, A03 70, A04 68 (A02 null tidak dihitung nol). Pasangan: A01 dan A04 saja.
        $this->assertSame(68.0, $kartu['rerata']['']);
        $this->assertSame(3, $kartu['jumlah']);
        $this->assertSame(2, $kartu['pasang']['']);
        $this->assertSame(62.0, $kartu['perubahan']['']['sebelumnya']);
        $this->assertSame(5.0, $kartu['perubahan']['']['selisih']);
    }

    public function test_sesi_tanpa_data_item_menjadi_jeda_di_grafik_bukan_nol(): void
    {
        $item = $this->item('Vertical jump');
        $lain = $this->item('Sit and reach');
        $a = $this->atlet('A01');
        $s1 = $this->sesi('2026-08-01');
        $s2 = $this->sesi('2026-09-01');
        $s3 = $this->sesi('2026-10-01');
        $this->hasil($s1, $a, $item, 60);
        $this->hasil($s2, $a, $lain, 30); // sesi tengah ada, tetapi tanpa Vertical jump
        $this->hasil($s3, $a, $item, 64);

        $respons = $this->buka()->assertOk();
        $garis = $this->kartu($respons, 'Vertical jump')['grafik']['garis'][''];

        $this->assertCount(3, $garis);
        $this->assertNull($garis[1]['nilai']);
        $this->assertNull($garis[1]['y']);
        $respons->assertSee('tidak diuji');
    }

    public function test_item_bilateral_digambar_dua_garis_tidak_dirata_ratakan(): void
    {
        $item = $this->item('1 Leg Balance', true, ['unit' => 'detik', 'is_bilateral' => true]);
        $sesiTes = ['2026-09-01' => $this->sesi('2026-09-01'), '2026-10-01' => $this->sesi('2026-10-01')];
        foreach (['A01', 'A02'] as $kode) {
            $a = $this->atlet($kode);
            foreach (['2026-09-01' => [30, 40], '2026-10-01' => [32, 50]] as $tgl => [$kanan, $kiri]) {
                $sesi = $sesiTes[$tgl];
                $this->hasil($sesi, $a, $item, $kanan, 'kanan');
                $this->hasil($sesi, $a, $item, $kiri, 'kiri');
            }
        }

        $respons = $this->buka()->assertOk();
        $kartu = $this->kartu($respons, '1 Leg Balance');

        $this->assertSame(['kanan', 'kiri'], array_keys($kartu['grafik']['garis']));
        $this->assertSame(32.0, $kartu['rerata']['kanan']);
        $this->assertSame(50.0, $kartu['rerata']['kiri']);
        $this->assertArrayNotHasKey('', $kartu['rerata']);
        // Dua kali masing-masing: sparkline di tabel ringkas dan grafik di kartu,
        // keduanya dari koordinat yang sama. Yang dijaga tetap sama: kanan dan
        // kiri punya garisnya sendiri dan tidak pernah dirata-ratakan jadi satu.
        $this->assertSame(2, substr_count($respons->getContent(), '<polyline data-sisi="kanan"'));
        $this->assertSame(2, substr_count($respons->getContent(), '<polyline data-sisi="kiri"'));
        $this->assertSame('membaik', $kartu['perubahan']['kiri']['arah']);
    }

    public function test_item_nonaktif_tampil_terpisah_dan_tidak_digabung_dengan_t_test(): void
    {
        $lama = $this->item('Y-Shaped Test', false, ['unit' => 'detik', 'is_active' => false]);
        $baru = $this->item('T Test', false, ['unit' => 'detik']);
        $a = $this->atlet('A01');
        $this->hasil($this->sesi('2026-08-01'), $a, $lama, 2.2);
        $this->hasil($this->sesi('2026-10-01'), $a, $baru, 10.0);

        $respons = $this->buka()->assertOk();

        $this->assertSame(2.2, $this->kartu($respons, 'Y-Shaped Test')['rerata']['']);
        $this->assertFalse($this->kartu($respons, 'Y-Shaped Test')['aktif']);
        $this->assertSame(10.0, $this->kartu($respons, 'T Test')['rerata']['']);
        $this->assertTrue($this->kartu($respons, 'T Test')['satu_sesi']);
        $respons->assertSeeInOrder(['T Test', 'Item lama', 'Y-Shaped Test']);
    }

    public function test_item_nonaktif_tanpa_hasil_disembunyikan(): void
    {
        $this->item('Y-Shaped Test', false, ['is_active' => false]);
        $this->item('Vertical jump');

        $this->buka()->assertOk()->assertDontSee('Y-Shaped Test');
    }

    public function test_grafik_punya_teks_pengganti_dan_angkanya_tersedia_sebagai_teks(): void
    {
        $item = $this->item('Vertical jump');
        $a = $this->atlet('A01');
        $this->hasil($this->sesi('2026-09-01'), $a, $item, 60);
        $this->hasil($this->sesi('2026-10-01'), $a, $item, 66);

        $this->buka()->assertOk()
            ->assertSee('role="img"', false)
            ->assertSee('<title', false)
            ->assertSee('Nilai per sesi')
            ->assertSee('60,0', false)
            ->assertSee('66,0', false);
    }

    public function test_arah_perbaikan_ditulis_di_tiap_kartu(): void
    {
        $this->item('Sprint 20 m', false, ['unit' => 'detik']);
        $this->item('Vertical jump');
        $sesi = $this->sesi('2026-10-01');
        $a = $this->atlet('A01');
        foreach (TestItem::all() as $i) {
            $this->hasil($sesi, $a, $i, 5);
        }

        $this->buka()->assertOk()->assertSee('Makin kecil makin baik')->assertSee('Makin besar makin baik');
    }

    public function test_pelatih_fisik_dan_teknik_boleh_membuka(): void
    {
        $this->buka(Role::PelatihFisik)->assertOk();
        $this->buka(Role::PelatihTeknik)->assertOk();
    }

    public function test_atlet_dan_manajemen_mendapat_403(): void
    {
        $this->buka(Role::Atlet)->assertForbidden();
        $this->buka(Role::Manajemen)->assertForbidden();
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        $this->get('/dasbor/biomotor')->assertRedirect('/login');
    }

    public function test_tanpa_data_menampilkan_pesan_kosong(): void
    {
        $this->buka()->assertOk()->assertSee('Belum ada hasil tes');
    }

    public function test_n_per_sesi_tampil_di_daftar_dan_di_judul_svg_dan_ikut_berubah(): void
    {
        $sprint = $this->item('Sprint 20 m', false, ['unit' => 'detik']);
        $awal = $this->sesi('2026-09-01');
        $akhir = $this->sesi('2026-10-01');
        $atlet = [$this->atlet('A01'), $this->atlet('A02'), $this->atlet('A03')];
        foreach ([3.30, 3.40, 3.50] as $i => $nilai) {
            $this->hasil($awal, $atlet[$i], $sprint, $nilai);
        }
        $this->hasil($akhir, $atlet[0], $sprint, 3.30);
        $this->hasil($akhir, $atlet[1], $sprint, 3.40);

        $isi = $this->buka()->assertOk()->getContent();

        // Muncul di daftar teks (3 atlet lalu 2 atlet) dan di judul SVG; dua kemunculan tiap angka.
        $this->assertSame(2, substr_count($isi, '(3 atlet)'));
        $this->assertSame(2, substr_count($isi, '(2 atlet)'));
        // Kalimat ini dulu diulang di tiap kartu; sejak 27 November 2026 ia
        // ditulis sekali di keterangan atas layar, karena ia fakta tingkat
        // halaman. Klaimnya tidak berubah: garis memakai semua atlet yang
        // hadir, perubahan hanya yang ikut kedua sesi.
        $this->assertStringContainsString('memakai semua atlet yang hadir di tiap sesi', $isi);
        $this->assertStringContainsString('perubahan hanya', $isi);
        $this->assertMatchesRegularExpression('/<title[^>]*>[^<]*\(3 atlet\)[^<]*\(2 atlet\)/', $isi);
    }

    public function test_pasangan_bilateral_tampil_per_sisi_dan_sisi_asimetris_dijelaskan(): void
    {
        $item = $this->item('1 Leg Balance', true, ['unit' => 'detik', 'is_bilateral' => true]);
        $awal = $this->sesi('2026-09-01');
        $akhir = $this->sesi('2026-10-01');
        foreach (['A01' => 30, 'A02' => 34] as $kode => $kanan) {
            $a = $this->atlet($kode);
            // Kanan diukur di kedua sesi; kiri hanya di sesi terakhir.
            $this->hasil($awal, $a, $item, $kanan, 'kanan');
            $this->hasil($akhir, $a, $item, $kanan + 2, 'kanan');
            $this->hasil($akhir, $a, $item, 40, 'kiri');
        }

        $respons = $this->buka()->assertOk();
        $kartu = $this->kartu($respons, '1 Leg Balance');

        $this->assertSame(['kanan' => 2, 'kiri' => 0], $kartu['pasang']);
        $this->assertSame(['kanan'], array_keys($kartu['perubahan']));
        $respons->assertSee('Kanan: Perubahan dibanding', false)
            ->assertSee('dihitung dari 2 atlet yang ikut kedua sesi')
            ->assertSee('Kiri: Tanpa perubahan: tidak ada atlet yang ikut kedua sesi')
            ->assertDontSee('dari 0 atlet');
        $this->assertSame(1, substr_count($respons->getContent(), 'data-perubahan='));
    }

    /**
     * Mengisi satu item untuk sekumpulan atlet dan sesi. Atlet pertama selalu
     * mendapat nilai null pada sesi pertama (jeda, bukan nol).
     */
    private function isiItem(TestItem $item, array $atlet, array $sesi): void
    {
        foreach ($sesi as $n => $s) {
            foreach ($atlet as $i => $a) {
                foreach ($item->isBilateral() ? ['kanan', 'kiri'] : [''] as $sisi) {
                    $this->hasil($s, $a, $item, $n === 0 && $i === 0 ? null : 50 + $i + $n, $sisi);
                }
            }
        }
    }

    public function test_jumlah_query_mutlak_tiga_dan_tidak_tumbuh_dengan_item_atlet_atau_sesi(): void
    {
        $biasa = $this->item('Item biasa');
        $bilateral = $this->item('Item bilateral', true, ['is_bilateral' => true]);
        $lama = $this->item('Item lama', false, ['is_active' => false]);
        $atlet = [$this->atlet('Q1'), $this->atlet('Q2', 'tekong'), $this->atlet('Q3', 'umpan', ['is_active' => false])];
        $sesi = [$this->sesi('2026-08-01'), $this->sesi('2026-09-01')];
        foreach ([$biasa, $bilateral, $lama] as $i) {
            $this->isiItem($i, $atlet, $sesi);
        }

        // Tiga query: item, hasil (digabung dengan sesi dan atlet aktif), dan jumlah atlet aktif.
        $this->assertSame(3, $this->hitungQuery());

        // Tambah item (biasa dan bilateral), atlet, dan sesi: tetap tiga.
        $tambahan = [$this->item('Item biasa 2'), $this->item('Item bilateral 2', true, ['is_bilateral' => true]), $this->item('Item biasa 3')];
        $atlet = array_merge($atlet, [$this->atlet('Q4'), $this->atlet('Q5', 'tekong'), $this->atlet('Q6', 'smash')]);
        $sesi = array_merge($sesi, [$this->sesi('2026-10-01'), $this->sesi('2026-11-01')]);
        foreach (array_merge([$biasa, $bilateral], $tambahan) as $i) {
            foreach ($sesi as $n => $s) {
                foreach ($atlet as $k => $a) {
                    foreach ($i->isBilateral() ? ['kanan', 'kiri'] : [''] as $sisi) {
                        TestResult::query()->firstOrCreate(
                            ['test_session_id' => $s->id, 'athlete_id' => $a->id, 'test_item_id' => $i->id, 'side' => $sisi],
                            ['value' => 50 + $k + $n, 'inputs' => ['nilai' => 1]],
                        );
                    }
                }
            }
        }
        $this->assertSame(3, $this->hitungQuery());
    }

    /**
     * Kartu ringkas di atas tabel. Angkanya harus bisa dihitung ulang dengan
     * tangan: hitung saja kata berwarna di kolom "Sejak sesi sebelumnya".
     */
    public function test_kartu_ringkas_menghitung_item_menurut_arahnya(): void
    {
        $lompat = $this->item('Vertical jump');
        $sprint = $this->item('Sprint 20 m', false, ['unit' => 'detik']);
        $pushup = $this->item('Push up 1 menit', true, ['unit' => 'repetisi']);
        $belum = $this->item('Bleep test', true, ['unit' => 'ml/kg/menit']);
        $awal = $this->sesi('2026-09-01');
        $akhir = $this->sesi('2026-10-01');

        foreach (['A01', 'A02'] as $kode) {
            $a = $this->atlet($kode);
            $this->hasil($awal, $a, $lompat, 60);
            $this->hasil($akhir, $a, $lompat, 70);
            $this->hasil($awal, $a, $sprint, 3.30);
            $this->hasil($akhir, $a, $sprint, 3.20);
            $this->hasil($awal, $a, $pushup, 50);
            $this->hasil($akhir, $a, $pushup, 40);
            // Hanya ada di sesi terakhir: tidak punya pembanding.
            $this->hasil($akhir, $a, $belum, 51);
        }

        $respons = $this->buka()->assertOk();

        $this->assertSame(
            ['membaik' => 2, 'memburuk' => 1, 'tetap' => 0, 'tanpa_pembanding' => 1],
            $respons->viewData('ringkas'),
        );
        // Kartu memakai ambang stabil 2%: lompat +16,7% dan sprint -3% membaik, push up -20% menurun.
        $status = $respons->viewData('status');
        $this->assertSame(['membaik' => 2, 'stabil' => 0, 'menurun' => 1, 'tanpa_pembanding' => 1], array_map('count', $status));
        $respons->assertSee('↑ 2 item')->assertSee('↓ 1 item')
            ->assertSee('1 item belum punya pembanding');
    }

    /**
     * Item dua sisi: sisi terburuk yang menentukan. Kanan membaik dan kiri
     * memburuk berarti item itu memburuk, supaya penyaring "memburuk" tidak
     * pernah menyembunyikan sisi yang perlu dilihat pelatih.
     */
    public function test_item_dua_sisi_dihitung_memburuk_bila_satu_sisinya_memburuk(): void
    {
        $item = $this->item('1 Leg Balance', true, ['unit' => 'detik', 'is_bilateral' => true]);
        $awal = $this->sesi('2026-09-01');
        $akhir = $this->sesi('2026-10-01');

        foreach (['A01', 'A02'] as $kode) {
            $a = $this->atlet($kode);
            $this->hasil($awal, $a, $item, 30, 'kanan');
            $this->hasil($akhir, $a, $item, 38, 'kanan');
            $this->hasil($awal, $a, $item, 30, 'kiri');
            $this->hasil($akhir, $a, $item, 22, 'kiri');
        }

        $respons = $this->buka()->assertOk();

        $this->assertSame('membaik', $this->kartu($respons, '1 Leg Balance')['perubahan']['kanan']['arah']);
        $this->assertSame('memburuk', $this->kartu($respons, '1 Leg Balance')['perubahan']['kiri']['arah']);
        $this->assertSame('memburuk', $this->kartu($respons, '1 Leg Balance')['arah_item']);
        $this->assertSame(1, $respons->viewData('ringkas')['memburuk']);
        $this->assertSame(0, $respons->viewData('ringkas')['membaik']);
    }

    /**
     * Penyaring bekerja di peramban dengan menyembunyikan baris, jadi tiap baris
     * harus membawa kelompok biomotor dan arahnya sendiri.
     */
    public function test_baris_tabel_membawa_penanda_kelompok_dan_arah(): void
    {
        $squat = $this->item('1RM Squat', true, ['unit' => 'kg', 'biomotor' => 'Strength']);
        $lompat = $this->item('Vertical jump', true, ['biomotor' => 'Leg Power']);
        $awal = $this->sesi('2026-09-01');
        $akhir = $this->sesi('2026-10-01');
        foreach (['A01', 'A02'] as $kode) {
            $a = $this->atlet($kode);
            $this->hasil($awal, $a, $squat, 88);
            $this->hasil($akhir, $a, $squat, 92);
            $this->hasil($awal, $a, $lompat, 60);
            $this->hasil($akhir, $a, $lompat, 70);
        }

        $respons = $this->buka()->assertOk();

        $respons->assertSee('data-kelompok="Strength"', false)
            ->assertSee('data-arah="membaik"', false)
            ->assertSee('data-nilai="Strength"', false)
            ->assertSee('data-nilai="Leg Power"', false)
            ->assertSee('data-saring="status"', false);
        $this->assertSame(['Strength', 'Leg Power'], $respons->viewData('kelompok'));
    }

    /**
     * Sparkline di tiap baris memakai geometri yang sama persis dengan grafik
     * kartunya: satu perhitungan, dua tempat tampil, tidak ada angka baru.
     */
    public function test_tiap_baris_tabel_punya_sparkline_tren(): void
    {
        $item = $this->item('Vertical jump');
        foreach (['2026-09-01', '2026-10-01'] as $n => $tanggal) {
            $sesi = $this->sesi($tanggal);
            foreach (['A01', 'A02'] as $kode) {
                $this->hasil($sesi, $this->atlet($kode.$n), $item, 60 + $n * 10);
            }
        }

        $respons = $this->buka()->assertOk();

        $kartu = $this->kartu($respons, 'Vertical jump');
        $ruas = $kartu['grafik']['ruas'][''][0];
        // Ruas yang sama muncul dua kali: sekali di tabel, sekali di kartu.
        $respons->assertSee('sp-sparkline', false)
            ->assertSeeInOrder(['sp-sparkline', $ruas], false);
    }

    /**
     * Kartu ringkas dan chip hanya ada untuk arah yang benar-benar ada di tabel.
     * Chip yang menyaring nol baris tidak berguna, dan kata "memburuk" di layar
     * saat tidak ada satu pun item memburuk membuat pelatih mencari-cari.
     */
    public function test_kartu_ringkas_hanya_untuk_arah_yang_ada(): void
    {
        $item = $this->item('Vertical jump');
        $awal = $this->sesi('2026-09-01');
        $akhir = $this->sesi('2026-10-01');
        foreach (['A01', 'A02'] as $kode) {
            $a = $this->atlet($kode);
            $this->hasil($awal, $a, $item, 60);
            $this->hasil($akhir, $a, $item, 70);
        }

        $this->buka()->assertOk()
            // Kartu "Menurun" tetap tampil dengan 0 item tetapi tidak bisa ditekan.
            ->assertSee('data-nilai="naik"', false)
            ->assertSee('data-nilai="turun" aria-pressed="false" disabled', false)
            ->assertDontSee('memburuk');
    }

    private function hitungQuery(): int
    {
        $this->actingAs(User::factory()->role(Role::PelatihFisik)->create());
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get('/dasbor/biomotor')->assertOk();
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $n;
    }
}
