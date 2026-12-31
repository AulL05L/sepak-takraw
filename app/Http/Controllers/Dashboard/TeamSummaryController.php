<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Athlete;
use App\Models\TestItem;
use App\Models\TestResult;
use App\Support\Benchmark\KonteksSesi;
use App\Support\Benchmark\Persentase;
use App\Support\Benchmark\PetaTarget;
use App\Support\Cabor\Cabor;
use App\Support\Laporan\HasilMentah;
use App\Support\Tampilan\WarnaKategori;
use App\Support\Tests\Bmi;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Ringkasan tim: satu layar yang menjawab "siapa merah di item mana" pada satu
 * sesi tes. Baris adalah atlet, kolom adalah NILAI (bukan kelompok biomotor,
 * D-25), dan tiap sel berwarna menurut %Performance terhadap benchmark.
 *
 * Tiga hal yang sengaja diputuskan di sini, dan alasannya:
 *
 * - Item bilateral jadi dua kolom, Kanan lalu Kiri, tidak dirata-rata (D-33):
 *   asimetri justru yang ingin ditangkap. Hasilnya 13 kolom: 12 nilai dari
 *   10 item, plus BMI.
 * - Nilai yang tidak ada BUKAN nol (D-31). Sel kosong bertanda "belum diuji";
 *   nilai nol yang tercatat tetap dihitung 0%. Beda lagi dengan "belum ada
 *   acuan": nilainya ada, patokannya yang tidak (T Test untuk atlet tanpa
 *   gender, D-36). Ketiganya tidak boleh tampak sama.
 * - Kartu mencacah ATLET, bukan sel (D-34): pelatih memanggil orang. Warna
 *   atlet adalah warna sel terburuknya (preseden K-11), supaya atlet yang
 *   reratanya aman tapi satu itemnya merah tetap muncul. BMI tidak masuk
 *   rerata maupun cacahan karena ia tidak punya %Performance (D-29).
 *
 * Kategori BMI TIDAK dihitung di sini: Bmi::category() satu-satunya penentu
 * (D-41). Menulis ambang sendiri membuat angka tersimpan yang sama berkategori
 * lain di layar antropometri, dan itu merusak klaim pokok instrumen.
 *
 * Seluruh data dimuat dalam lima query (sesi, atlet, item, hasil, antropometri),
 * berapa pun banyaknya atlet dan item. Agregasi dikerjakan di PHP atas data
 * yang sudah ada di memori.
 */
class TeamSummaryController extends Controller
{
    private const SISI_KAKI = ['kanan', 'kiri'];

    public function __invoke(Request $request): View
    {
        // Otorisasi sebelum satu baris pun dimuat. Peran yang tidak berhak berhenti di sini
        // dengan 403, tidak pernah 422, apa pun isi query string-nya.
        $this->authorize('viewTeam', TestResult::class);

        $konteks = KonteksSesi::dariPermintaan($request, $request->user());

        $item = TestItem::query()->where('is_active', true)->untukCabor(Cabor::aktif())->orderBy('order')->orderBy('id')->get();

        // Hanya item yang punya benchmark jadi kolom; sisanya disebut di bawah tabel (D-26).
        [$berbenchmark, $tanpaAcuan] = $item->partition(fn (TestItem $i) => $i->target_l !== null || $i->target_p !== null);
        $berbenchmark = $berbenchmark->values();

        $kolom = $this->kolom($berbenchmark->all());

        $perId = $berbenchmark->keyBy('id')->all();
        $baris = $this->barisSesi($konteks->sesiId, $konteks->atlet, $kolom, $berbenchmark, $perId);

        // Sesi sebelumnya (lebih tua satu langkah) untuk "dibanding Tes N".
        // Dihitung dengan cara yang sama persis dari atlet yang sama, jadi
        // selisihnya membandingkan apel dengan apel. Dua query tetap.
        $posisiSesi = array_search($konteks->sesiId, array_column($konteks->sesiTersedia, 'id'), true);
        $sesiLalu = $posisiSesi === false ? null : ($konteks->sesiTersedia[$posisiSesi + 1] ?? null);
        $rerataLalu = null;
        $barisLalu = [];
        if ($sesiLalu !== null) {
            $barisLalu = $this->barisSesi($sesiLalu['id'], $konteks->atlet, $kolom, $berbenchmark, $perId);
            $rerataLalu = $this->kartu($barisLalu, count($kolom), $berbenchmark->count())['rerata_tim'];
        }

        // Isi pop-up tiap atlet, dari baris yang sudah dimuat; tanpa query tambahan.
        foreach ($baris as $n => $b) {
            if ($b['rerata'] !== null) {
                $baris[$n]['rinci'] = $this->rinci($b['sel'], $barisLalu[$n]['sel'] ?? [], $kolom, $perId);
            }
        }

        return view('dasbor.ringkasan-tim', [
            'konteks' => $konteks,
            'sesiAktif' => collect($konteks->sesiTersedia)->firstWhere('id', $konteks->sesiId),
            'kolom' => $kolom,
            'grup' => $this->grup($kolom),
            'baris' => $baris,
            'kartu' => $this->kartu($baris, count($kolom), $berbenchmark->count()),
            'tanpaAcuan' => $tanpaAcuan->pluck('name')->values()->all(),
            'tanpaAcuanSatuRm' => $tanpaAcuan->every(fn (TestItem $i) => $i->biomotor === 'Strength'),
            // Cabor tanpa satu target pun: angka asli, bukan layar "belum ada data".
            'mentah' => $berbenchmark->isEmpty() ? HasilMentah::buat($konteks->atlet, $item, $konteks->sesiId, $sesiLalu['id'] ?? null) : null,
            'sesiLalu' => $sesiLalu,
            'rerataLalu' => $rerataLalu,
            'ambangHijau' => Persentase::AMBANG_HIJAU,
            'ambangKuning' => Persentase::AMBANG_KUNING,
        ]);
    }

    /**
     * Baris heatmap seluruh atlet pada satu sesi. Dua query tetap: hasil tes
     * dan antropometri, berapa pun banyaknya atlet.
     *
     * @param  list<Athlete>  $atlet
     * @param  list<array<string, mixed>>  $kolom
     * @param  array<int, TestItem>  $perId
     * @return list<array<string, mixed>>
     */
    private function barisSesi(?int $sesiId, array $atlet, array $kolom, $berbenchmark, array $perId): array
    {
        $hasil = [];
        $bmi = [];
        if ($sesiId !== null && $atlet !== []) {
            $idAtlet = array_map(fn (Athlete $a) => $a->id, $atlet);

            foreach (DB::table('test_results')
                ->where('test_session_id', $sesiId)
                ->whereIn('athlete_id', $idAtlet)
                ->whereIn('test_item_id', $berbenchmark->modelKeys())
                ->whereNotNull('value')
                ->get(['athlete_id', 'test_item_id', 'side', 'value']) as $r) {
                $hasil[$r->athlete_id][$r->test_item_id][$r->side] = (float) $r->value;
            }

            foreach (DB::table('anthropometrics')
                ->where('test_session_id', $sesiId)
                ->whereIn('athlete_id', $idAtlet)
                ->get(['athlete_id', 'bmi']) as $a) {
                $bmi[$a->athlete_id] = (float) $a->bmi;
            }
        }

        $baris = [];
        foreach ($atlet as $a) {
            $baris[] = $this->baris($a, $kolom, $perId, $hasil[$a->id] ?? [], $bmi[$a->id] ?? null);
        }

        return $baris;
    }

    /**
     * Isi pop-up satu atlet: batang per tes, ditambah nama tes yang tidak bisa
     * jadi batang. Tes dua sisi yang kedua sisinya sama-sama kosong disebut
     * sekali saja, tanpa "Kanan" dan "Kiri".
     *
     * @param  array<string, array<string, mixed>>  $sel
     * @param  array<string, array<string, mixed>>  $selLalu
     * @param  list<array<string, mixed>>  $kolom
     * @param  array<int, TestItem>  $perId
     * @return array{peta: array<string, mixed>, belum: list<string>, tak_terbanding: list<string>}
     */
    private function rinci(array $sel, array $selLalu, array $kolom, array $perId): array
    {
        $baris = [];
        $kosong = ['belum' => [], 'tak_terbanding' => []];

        foreach (collect($kolom)->groupBy('item_id') as $id => $sisiSisi) {
            $sisi = [];
            $tanpa = ['belum' => [], 'tak_terbanding' => []];
            foreach ($sisiSisi as $k) {
                $kini = $sel[$k['kunci']];
                if ($kini['status'] === 'tidak_berlaku') {
                    continue;
                }
                if ($kini['persen'] === null) {
                    $tanpa[$kini['status'] === 'belum_diuji' ? 'belum' : 'tak_terbanding'][] = $k['nama'];

                    continue;
                }
                $lalu = $selLalu[$k['kunci']] ?? null;
                $ubah = PetaTarget::ubah($lalu['nilai'] ?? null, $kini['nilai'], $perId[$id]->higher_is_better);
                $sisi[$k['sisi']] = PetaTarget::sisi($kini['persen'], $lalu['persen'] ?? null, $ubah['status'], $ubah['persen']);
            }

            foreach ($tanpa as $jenis => $nama) {
                $kosong[$jenis] = [...$kosong[$jenis], ...(count($nama) === count($sisiSisi) ? array_slice([$perId[$id]->name], 0, count($nama)) : $nama)];
            }
            if ($sisi !== []) {
                $baris[] = ['id' => $id, 'nama' => $perId[$id]->name, 'sisi' => $sisi];
            }
        }

        return ['peta' => PetaTarget::susun($baris)] + $kosong;
    }

    /**
     * Satu entri per NILAI: item bilateral dua entri, Kanan lalu Kiri.
     *
     * @param  list<TestItem>  $item
     * @return list<array<string, mixed>>
     */
    private function kolom(array $item): array
    {
        $kolom = [];
        foreach ($item as $i) {
            foreach ($i->isBilateral() ? self::SISI_KAKI : [''] as $sisi) {
                $sebelum = $kolom[count($kolom) - 1]['biomotor'] ?? null;
                $kolom[] = [
                    'kategori' => WarnaKategori::nomor($i->biomotor),
                    // Kolom pertama tiap kategori diberi garis pemisah berwarna.
                    'awal' => $sebelum !== $i->biomotor,
                    'kunci' => $i->id.'-'.$sisi,
                    'item_id' => $i->id,
                    'item' => $i->name,
                    'biomotor' => $i->biomotor,
                    'sisi' => $sisi,
                    'sisi_label' => ucfirst($sisi),
                    'nama' => $i->name.($sisi === '' ? '' : ' '.ucfirst($sisi)),
                    'satuan' => $i->unit,
                ];
            }
        }

        return $kolom;
    }

    /**
     * Judul bertingkat: biomotor di atas, item di bawahnya. Hanya untuk dibaca;
     * tiap kolom tetap satu nilai (D-25).
     *
     * @param  list<array<string, mixed>>  $kolom
     * @return array{biomotor: list<array{nama: string, kategori: int, lebar: int}>, item: list<array{id: int, nama: string, kategori: int, awal: bool, lebar: int}>}
     */
    private function grup(array $kolom): array
    {
        $biomotor = [];
        $item = [];
        foreach ($kolom as $k) {
            $b = count($biomotor) - 1;
            if ($b >= 0 && $biomotor[$b]['nama'] === $k['biomotor']) {
                $biomotor[$b]['lebar']++;
            } else {
                $biomotor[] = ['nama' => $k['biomotor'], 'kategori' => $k['kategori'], 'lebar' => 1];
            }

            $i = count($item) - 1;
            if ($i >= 0 && $item[$i]['id'] === $k['item_id']) {
                $item[$i]['lebar']++;
            } else {
                $item[] = ['id' => $k['item_id'], 'nama' => $k['item'], 'kategori' => $k['kategori'], 'awal' => $k['awal'], 'lebar' => 1];
            }
        }

        return ['biomotor' => $biomotor, 'item' => $item];
    }

    /**
     * @param  list<array<string, mixed>>  $kolom
     * @param  array<int, TestItem>  $item
     * @param  array<int, array<string, float>>  $nilai  [item][sisi] => nilai
     * @return array<string, mixed>
     */
    private function baris(Athlete $atlet, array $kolom, array $item, array $nilai, ?float $bmi): array
    {
        $sel = [];
        $persen = [];
        $punyaNilai = false;

        foreach ($kolom as $k) {
            $v = $nilai[$k['item_id']][$k['sisi']] ?? null;

            if ($v === null) {
                // Tes nomor lain (karate kata dan kumite) bukan tes yang terlewat.
                $berlaku = $item[$k['item_id']]->berlakuUntuk($atlet->sport, $atlet->position);
                $sel[$k['kunci']] = ['status' => $berlaku ? 'belum_diuji' : 'tidak_berlaku', 'nilai' => null, 'persen' => null, 'warna' => null];

                continue;
            }

            $punyaNilai = true;
            $i = $item[$k['item_id']];
            $benchmark = Persentase::benchmark($i, $atlet->gender);
            $p = Persentase::banding($v, $benchmark, $i->higher_is_better);

            if ($p === null) {
                // Patokan tidak ada (D-36) atau tidak bisa dihitung (waktu nol): bukan 0%, dan bukan sel kosong.
                $sel[$k['kunci']] = [
                    'status' => $benchmark === null ? 'belum_ada_acuan' : 'tidak_dihitung',
                    'nilai' => $v, 'persen' => null, 'warna' => null,
                ];

                continue;
            }

            $persen[] = $p;
            $sel[$k['kunci']] = ['status' => 'nilai', 'nilai' => $v, 'persen' => $p, 'warna' => Persentase::warna($p)];
        }

        $kategoriBmi = $bmi === null ? null : Bmi::category($bmi);

        return [
            'atlet' => $atlet,
            'sel' => $sel,
            'bmi' => [
                'status' => $bmi === null ? 'belum_diuji' : 'nilai',
                'nilai' => $bmi,
                'kategori' => $kategoriBmi,
                // Hijau hanya untuk NORMAL; kuning tidak ada pada BMI (D-29).
                'warna' => $kategoriBmi === null ? null : ($kategoriBmi === 'NORMAL' ? 'hijau' : 'merah'),
            ],
            'rerata' => $persen === [] ? null : array_sum($persen) / count($persen),
            'terburuk' => $persen === [] ? null : Persentase::warna(min($persen)),
            'jumlah_persen' => count($persen),
            'jumlah_merah' => count(array_filter($persen, fn (float $p) => Persentase::warna($p) === 'merah')),
            'diuji' => $punyaNilai || $bmi !== null,
            'tanda' => $this->tanda(
                $persen === [] ? null : array_sum($persen) / count($persen),
                count(array_filter($persen, fn (float $p) => Persentase::warna($p) === 'merah')),
                $punyaNilai || $bmi !== null,
            ),
        ];
    }

    /**
     * Penanda baris untuk penyaring di peramban. Bukan pengetahuan baru: tiap
     * penanda membaca angka yang sudah tampil di barisnya sendiri, jadi apa pun
     * yang disaring tetap bisa dicocokkan dengan mata di tabel yang sama.
     *
     * Satu baris boleh memikul lebih dari satu penanda -- atlet bisa sekaligus
     * di atas benchmark dan punya satu sel merah -- dan itu memang maksudnya:
     * rerata yang bagus tidak menghapus satu item yang jeblok.
     *
     * @return list<string>
     */
    private function tanda(?float $rerata, int $jumlahMerah, bool $diuji): array
    {
        $tanda = [];

        if (! $diuji) {
            $tanda[] = 'belum-diuji';
        }

        if ($rerata !== null && $rerata >= Persentase::SETARA) {
            $tanda[] = 'di-atas';
        }

        if ($jumlahMerah > 0) {
            $tanda[] = 'merah';
        }

        return $tanda;
    }

    /**
     * Tiga kartu angka. Penyebutnya hanya atlet yang punya >= 1 %Performance,
     * bukan jumlah baris (D-35): atlet yang tidak ikut sesi tidak boleh menarik
     * rerata ke bawah. Karena itu kartu wajib menyebut angka itu, dan juga
     * berapa NILAI yang benar-benar terisi: "12 nilai dari 10 item" adalah
     * struktur kolom, bukan jumlah yang dipakai rerata.
     *
     * Kartu "perlu perhatian" TIDAK mencacah atlet menurut warna sel terburuknya
     * (D-34 semula): dengan dua belas nilai per atlet, "punya satu sel merah"
     * berlaku hampir bagi semua orang dan kartunya tidak membedakan siapa pun.
     * Gantinya peringkat atlet menurut BANYAKNYA sel merah, tiga teratas dengan
     * seri ikut tampil, plus total sel merah dari seluruh sel bernilai supaya
     * atlet di bawah tiga teratas tidak tersembunyi. Ini urutan atas angka yang
     * sudah ada, bukan ambang baru. Warna terburuk per atlet tetap dihitung di
     * baris untuk keperluan lain.
     *
     * @param  list<array<string, mixed>>  $baris
     * @return array<string, mixed>
     */
    private function kartu(array $baris, int $jumlahNilai, int $jumlahItem): array
    {
        $punya = array_values(array_filter($baris, fn (array $b) => $b['rerata'] !== null));
        $n = count($punya);

        $bermerah = array_values(array_filter($punya, fn (array $b) => $b['jumlah_merah'] > 0));
        usort($bermerah, fn (array $a, array $b) => $b['jumlah_merah'] <=> $a['jumlah_merah']
            ?: strcmp($a['atlet']->code, $b['atlet']->code));

        // Batas peringkat ketiga; yang seri dengannya ikut, jadi daftarnya bisa lebih dari tiga.
        $batas = count($bermerah) >= 3 ? $bermerah[2]['jumlah_merah'] : 0;
        $teratas = array_map(
            fn (array $b) => ['atlet' => $b['atlet'], 'merah' => $b['jumlah_merah']],
            array_values(array_filter($bermerah, fn (array $b) => $b['jumlah_merah'] >= $batas)),
        );

        return [
            'jumlah_atlet' => $n,
            'jumlah_baris' => count($baris),
            'jumlah_nilai' => $jumlahNilai,
            'jumlah_item' => $jumlahItem,
            'nilai_terisi' => array_sum(array_column($punya, 'jumlah_persen')),
            'rerata_tim' => $n === 0 ? null : array_sum(array_column($punya, 'rerata')) / $n,
            'di_atas' => count(array_filter($punya, fn (array $b) => $b['rerata'] >= Persentase::SETARA)),
            'sel_merah' => array_sum(array_column($punya, 'jumlah_merah')),
            'teratas' => $teratas,
            // Cacah per penanda, untuk label chip penyaring. Chip tanpa baris
            // tidak pernah dibuat, jadi angkanya selalu lebih dari nol.
            'bermerah' => count($bermerah),
            'belum_diuji' => count(array_filter($baris, fn (array $b) => ! $b['diuji'])),
        ];
    }
}
