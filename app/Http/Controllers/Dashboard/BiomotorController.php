<?php

namespace App\Http\Controllers\Dashboard;

use App\Enums\CalcType;
use App\Http\Controllers\Controller;
use App\Models\Athlete;
use App\Models\TestItem;
use App\Models\TestResult;
use App\Support\Benchmark\Persentase;
use App\Support\Benchmark\PetaTarget;
use App\Support\Biomotor\Sparkline;
use App\Support\Cabor\Cabor;
use App\Support\Tests\PresisiNilai;
use App\Support\Tests\SesiTes;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Dasbor Biomotor: untuk tiap item tes, rerata tim pada sesi terakhir, selisihnya
 * dari sesi sebelumnya, dan tren lintas sesi.
 *
 * Sengaja TIDAK ada di layar ini: peringkat atlet (kode atlet pun tidak muncul,
 * hanya agregat), dan skor gabungan lintas item. Tiap item berdiri sendiri
 * (K-18): squat dalam kilogram dan sprint dalam detik tidak berbagi sumbu.
 *
 * Nilai kosong adalah jeda, bukan nol. Hanya baris dengan value tidak null dari
 * atlet aktif yang dibaca; atlet yang tidak ikut suatu sesi tidak punya baris,
 * jadi ia tidak masuk rerata sesi itu. Seluruh data dimuat dalam tiga query
 * (item, hasil, dan jumlah atlet aktif), berapa pun jumlah atlet, sesi, dan item.
 */
class BiomotorController extends Controller
{
    private const SISI_KAKI = ['kanan', 'kiri'];

    /**
     * Perubahan di bawah ambang ini (persen dari nilai pembanding) disebut
     * stabil: selisih sekecil itu belum tentu berarti. Sementara, belum
     * dikonfirmasi pelatih.
     */
    public const AMBANG_STABIL = 2.0;

    /** Selisih kanan-kiri yang ditandai, sama dengan halaman Kekuatan. */
    public const AMBANG_ASIMETRI = 10.0;

    public function __invoke(Request $request): View
    {
        // Otorisasi sebelum satu baris pun dimuat.
        $this->authorize('viewTeam', TestResult::class);

        // Penyaring: posisi dan gender mempersempit atlet; banding memilih sesi pembanding.
        $posisi = $request->query('posisi');
        $posisi = is_string($posisi) && in_array($posisi, Cabor::posisiAktif(), true) ? $posisi : null;
        $gender = $request->query('gender');
        $gender = is_string($gender) && in_array($gender, ['L', 'P'], true) ? $gender : null;
        $banding = $request->query('banding') === 'awal' ? 'awal' : 'sebelumnya';

        $item = TestItem::query()->untukCabor(Cabor::aktif())->orderByDesc('is_active')->orderBy('order')->get();

        $baris = DB::table('test_results as r')
            ->join('test_sessions as s', 's.id', '=', 'r.test_session_id')
            ->join('athletes as a', 'a.id', '=', 'r.athlete_id')
            ->where('a.is_active', true)
            ->when(Cabor::aktif() !== null, fn ($q) => $q->where('a.sport', Cabor::aktif()))
            ->when($posisi !== null, fn ($q) => $q->where('a.position', $posisi))
            ->when($gender !== null, fn ($q) => $q->where('a.gender', $gender))
            ->whereNotNull('r.value')
            ->orderBy('s.test_date')
            ->orderBy('s.id')
            ->get([
                'r.test_item_id', 'r.side', 'r.value', 'r.athlete_id', 'r.test_session_id',
                's.test_date', 's.label', 'a.position', 'a.gender',
            ])
            ->each(SesiTes::rapikan(...));

        // Sesi yang punya data atlet aktif, berurutan menurut tanggal.
        $sesi = [];
        foreach ($baris as $b) {
            $sesi[$b->test_session_id] ??= [
                'id' => (int) $b->test_session_id,
                'tanggal' => Carbon::parse($b->test_date),
                'label' => $b->label,
                'perkiraan' => $b->perkiraan,
            ];
        }
        $sesi = array_values($sesi);

        $perItem = $baris->groupBy('test_item_id');

        $kartu = [];
        foreach ($item as $i) {
            $data = $perItem->get($i->id);

            // Item lama hanya tampil bila punya riwayat.
            if (! $i->is_active && $data === null) {
                continue;
            }

            $kartu[] = $this->kartu($i, $data?->all() ?? [], $sesi, $banding);
        }

        // Kelompok biomotor yang benar-benar ada di tabel, urut seperti tabelnya.
        // Chip penyaring untuk kelompok tanpa baris tidak pernah dibuat.
        $kelompok = array_values(array_unique(array_map(
            fn (array $k) => $k['biomotor'],
            array_filter($kartu, fn (array $k) => $k['aktif']),
        )));

        // Cakupan sesi terakhir dan sesi pembanding, untuk kalimat di bawah judul.
        $sesiAkhir = $sesi === [] ? null : $sesi[count($sesi) - 1];
        $sesiBanding = count($sesi) < 2 ? null : ($banding === 'awal' ? $sesi[0] : $sesi[count($sesi) - 2]);
        $atletDi = fn (?array $s) => $s === null ? [] : $baris->where('test_session_id', $s['id'])->pluck('athlete_id')->unique()->all();

        return view('dasbor.biomotor', [
            'kartu' => $kartu,
            'peta' => $this->peta($kartu),
            'ringkas' => $this->ringkas($kartu),
            'status' => $this->ringkasStatus($kartu),
            'posisi' => $posisi,
            'gender' => $gender,
            'banding' => $banding,
            'sesiAkhir' => $sesiAkhir,
            'sesiBanding' => $sesiBanding,
            'nAkhir' => count($atletDi($sesiAkhir)),
            'nKedua' => count(array_intersect($atletDi($sesiAkhir), $atletDi($sesiBanding))),
            'ambangStabil' => self::AMBANG_STABIL,
            'ambangAsimetri' => self::AMBANG_ASIMETRI,
            'kelompok' => $kelompok,
            'sesi' => $sesi,
            'jumlahAtlet' => Cabor::terapkan(Athlete::query())->where('is_active', true)
                ->when($posisi !== null, fn ($q) => $q->where('position', $posisi))
                ->when($gender !== null, fn ($q) => $q->where('gender', $gender))
                ->count(),
            'ambang' => ManagementController::AMBANG_KELOMPOK,
        ]);
    }

    /**
     * @param  list<object>  $data  baris hasil item ini, urut menurut sesi
     * @param  list<array{id: int, tanggal: Carbon, label: string}>  $sesi
     * @return array<string, mixed>
     */
    private function kartu(TestItem $item, array $data, array $sesi, string $banding = 'sebelumnya'): array
    {
        $sisi = $item->isBilateral() ? self::SISI_KAKI : [''];
        $desimal = PresisiNilai::desimal($item->unit);

        // [sisi][sesi] => daftar nilai; rerata dihitung dari nilai nyata saja.
        $nilai = [];
        $perAtlet = [];
        foreach ($data as $d) {
            if (in_array($d->side, $sisi, true)) {
                $nilai[$d->side][$d->test_session_id][] = (float) $d->value;
                $perAtlet[$d->side][$d->test_session_id][$d->athlete_id] = (float) $d->value;
            }
        }

        // Rerata per sesi per sisi: null berarti tidak ada pengukuran, bukan nol.
        $perSesi = [];
        $nSesi = [];
        foreach ($sesi as $s) {
            foreach ($sisi as $k) {
                $v = $nilai[$k][$s['id']] ?? [];
                $perSesi[$s['id']][$k] = $v === [] ? null : array_sum($v) / count($v);
                $nSesi[$s['id']][$k] = count($v);
            }
        }

        $sesiItem = array_values(array_filter(
            $sesi,
            fn (array $s) => count(array_filter($perSesi[$s['id']], fn ($v) => $v !== null)) > 0,
        ));

        $kartu = [
            'id' => $item->id,
            'nama' => $item->name,
            'biomotor' => $item->biomotor,
            'satuan' => $item->unit,
            'aktif' => $item->is_active,
            'tinggi_baik' => $item->higher_is_better,
            // 1RM dihitung dari beban dan repetisi (Epley): estimasi, bukan pengukuran langsung.
            'estimasi' => $item->calc_type === CalcType::Epley,
            'bilateral' => $item->isBilateral(),
            'sisi' => $sisi,
            'desimal' => $desimal,
            'ada_data' => $sesiItem !== [],
            'satu_sesi' => count($sesiItem) === 1,
            'rerata' => array_fill_keys($sisi, null),
            'jumlah' => 0,
            'terakhir' => null,
            'perubahan' => null,
            'arah_item' => null,
            'status_item' => null,
            'target' => null,
            'target_lalu' => null,
            'asimetri' => null,
            'pasang' => array_fill_keys($sisi, 0),
            'posisi' => [],
            'grafik' => $this->grafik($item, $sisi, $sesi, $perSesi),
            'per_sesi' => $perSesi,
            'n_sesi' => $nSesi,
        ];

        if ($sesiItem === []) {
            return $kartu;
        }

        $terakhir = $sesiItem[count($sesiItem) - 1];
        $kartu['terakhir'] = $terakhir;
        $kartu['rerata'] = $perSesi[$terakhir['id']];

        $nilaiTerakhir = array_values(array_filter(
            $data,
            fn ($d) => (int) $d->test_session_id === $terakhir['id'] && in_array($d->side, $sisi, true),
        ));
        $kartu['jumlah'] = count(array_unique(array_map(fn ($d) => $d->athlete_id, $nilaiTerakhir)));
        $kartu['posisi'] = $this->perPosisi($nilaiTerakhir, $sisi);

        $kartu['target'] = $this->persenTarget($item, $nilaiTerakhir, $sisi);

        if ($item->isBilateral() && $kartu['rerata']['kanan'] !== null && $kartu['rerata']['kiri'] !== null) {
            $lebihBesar = max($kartu['rerata']['kanan'], $kartu['rerata']['kiri']);
            $kartu['asimetri'] = $lebihBesar > 0 ? abs($kartu['rerata']['kanan'] - $kartu['rerata']['kiri']) / $lebihBesar * 100 : null;
        }

        if (count($sesiItem) >= 2) {
            $sebelumnya = $banding === 'awal' ? $sesiItem[0] : $sesiItem[count($sesiItem) - 2];
            $kartu['sebelumnya'] = $sebelumnya;
            [$kartu['perubahan'], $kartu['pasang']] = $this->perubahan(
                $item,
                $sisi,
                $desimal,
                array_map(fn ($k) => $perAtlet[$k][$sebelumnya['id']] ?? [], array_combine($sisi, $sisi)),
                array_map(fn ($k) => $perAtlet[$k][$terakhir['id']] ?? [], array_combine($sisi, $sisi)),
            );
            $kartu['arah_item'] = $this->arahItem($kartu['perubahan']);
            $kartu['status_item'] = $this->statusItem($kartu['perubahan']);

            foreach ($kartu['target'] ?? [] as $k => $kini) {
                $kartu['target_lalu'][$k] = $this->persenSebelumnya($item, $kini, $kartu['perubahan'][$k]['persen'] ?? null);
            }
        }

        return $kartu;
    }

    /**
     * Rata-rata persen tiap atlet terhadap target GENDERNYA sendiri, per sisi.
     * Dihitung per atlet dulu, sama seperti "Nilai per atlet": satu rata-rata
     * campuran putra dan putri tidak punya target yang bisa dibandingkan.
     *
     * @param  list<object>  $data  baris sesi terakhir
     * @param  list<string>  $sisi
     * @return array<string, float|null>|null null bila tidak seorang pun punya target
     */
    private function persenTarget(TestItem $item, array $data, array $sisi): ?array
    {
        $persen = array_fill_keys($sisi, []);
        foreach ($data as $d) {
            $p = Persentase::banding((float) $d->value, Persentase::benchmark($item, $d->gender), $item->higher_is_better);
            if ($p !== null) {
                $persen[$d->side][] = $p;
            }
        }

        $rerata = array_map(fn (array $v) => $v === [] ? null : array_sum($v) / count($v), $persen);

        return array_filter($rerata, fn ($v) => $v !== null) === [] ? null : $rerata;
    }

    /**
     * Posisi tim terhadap target pada sesi pembanding, ditarik mundur dari
     * perubahan berpasangan yang tertulis di layar. Menghitungnya dari semua
     * atlet sesi lama bisa menunjukkan arah yang berlawanan dengan statusnya,
     * hanya karena siapa yang hadir berbeda.
     */
    private function persenSebelumnya(TestItem $item, ?float $kini, ?float $perubahan): ?float
    {
        if ($kini === null || $perubahan === null || $perubahan <= -100.0) {
            return null;
        }

        $faktor = 1 + $perubahan / 100;

        // Item makin kecil makin baik: persennya target / nilai, jadi arahnya terbalik.
        return $item->higher_is_better ? $kini / $faktor : $kini * $faktor;
    }

    /**
     * Isi grafik "Sejauh apa tim dari target": item aktif yang bertarget. Urutan
     * dan sumbunya dari PetaTarget, sama dengan profil atlet.
     *
     * @param  list<array<string, mixed>>  $kartu
     * @return array{baris: list<array<string, mixed>>, tanpa_target: list<int>, skala: int}
     */
    private function peta(array $kartu): array
    {
        $baris = [];
        $tanpa = [];

        foreach ($kartu as $k) {
            if (! $k['aktif'] || ! $k['ada_data']) {
                continue;
            }
            if ($k['target'] === null) {
                $tanpa[] = $k['id'];

                continue;
            }

            $sisi = [];
            foreach (array_filter($k['target'], fn ($v) => $v !== null) as $s => $kini) {
                $sisi[$s] = PetaTarget::sisi(
                    $kini,
                    $k['target_lalu'][$s] ?? null,
                    $k['perubahan'][$s]['status'] ?? null,
                    $k['perubahan'][$s]['persen'] ?? null,
                );
            }

            $baris[] = ['id' => $k['id'], 'nama' => $k['nama'], 'sisi' => $sisi];
        }

        return PetaTarget::susun($baris) + ['tanpa_target' => $tanpa];
    }

    /**
     * Satu arah untuk seluruh item, dipakai kartu ringkas dan penyaring.
     *
     * Pada item dua sisi, SISI TERBURUK yang menang: kanan membaik dan kiri
     * memburuk dihitung memburuk. Alasannya praktis, bukan statistik — penyaring
     * "memburuk" gunanya menemukan yang perlu ditangani, dan kaki kiri yang
     * mundur tetap perlu ditangani walau kanannya maju. Aturan sebaliknya akan
     * menyembunyikannya.
     *
     * Ini BUKAN skor gabungan lintas item (K-18): tidak ada nilai dari dua item
     * berbeda yang pernah dijumlahkan atau dirata-ratakan di sini, hanya kata
     * arah milik satu item yang sama.
     *
     * @param  array<string, array<string, mixed>>|null  $perubahan
     */
    private function arahItem(?array $perubahan): ?string
    {
        if ($perubahan === null || $perubahan === []) {
            return null;
        }

        $arah = array_column($perubahan, 'arah');

        return match (true) {
            in_array('memburuk', $arah, true) => 'memburuk',
            in_array('membaik', $arah, true) => 'membaik',
            default => 'tetap',
        };
    }

    /**
     * Status satu item dengan ambang stabil: menurun bila ada sisi yang turun
     * melewati ambang (sisi terburuk menang, seperti arahItem), membaik bila
     * ada sisi yang naik melewati ambang, selain itu stabil.
     *
     * @param  array<string, array<string, mixed>>|null  $perubahan
     */
    private function statusItem(?array $perubahan): ?string
    {
        if ($perubahan === null || $perubahan === []) {
            return null;
        }

        $status = array_column($perubahan, 'status');

        return match (true) {
            in_array('menurun', $status, true) => 'menurun',
            in_array('membaik', $status, true) => 'membaik',
            default => 'stabil',
        };
    }

    /**
     * Cacah item aktif per status (ambang stabil), plus nama item yang stabil
     * untuk kalimat di kartunya.
     *
     * @param  list<array<string, mixed>>  $kartu
     * @return array<string, mixed>
     */
    private function ringkasStatus(array $kartu): array
    {
        $hitung = ['membaik' => [], 'stabil' => [], 'menurun' => [], 'tanpa_pembanding' => []];

        foreach ($kartu as $k) {
            if ($k['aktif']) {
                $hitung[$k['status_item'] ?? 'tanpa_pembanding'][] = $k['nama'];
            }
        }

        return $hitung;
    }

    /**
     * Berapa item yang membaik, memburuk, tetap, dan belum punya pembanding.
     *
     * Hanya item aktif, karena hanya item aktif yang masuk tabel; angka di kartu
     * ringkas harus bisa dihitung ulang dengan tangan dari baris yang terlihat.
     * Item dihitung satu kali, bukan satu kali per sisi.
     *
     * @param  list<array<string, mixed>>  $kartu
     * @return array{membaik: int, memburuk: int, tetap: int, tanpa_pembanding: int}
     */
    private function ringkas(array $kartu): array
    {
        $hitung = ['membaik' => 0, 'memburuk' => 0, 'tetap' => 0, 'tanpa_pembanding' => 0];

        foreach ($kartu as $k) {
            if (! $k['aktif']) {
                continue;
            }

            $hitung[$k['arah_item'] ?? 'tanpa_pembanding']++;
        }

        return $hitung;
    }

    /**
     * Selisih BERPASANGAN: hanya atlet yang punya nilai di kedua sesi. Rerata tim
     * pada dua sesi bisa berbeda semata karena siapa yang hadir; kalau dua atlet
     * tercepat absen, rerata sprint naik padahal tak seorang pun melambat. Selisih
     * berpasangan menjawab "atlet yang sama berubah berapa".
     *
     * Kurang dari dua atlet berpasangan: tidak ada chip (satu orang bukan
     * perubahan tim); jumlah pasangan tetap dikembalikan untuk penjelasan di layar.
     *
     * Selisih dihitung dari angka yang dibulatkan ke presisi tampilan, supaya
     * angka dan kata tidak bertentangan: tampil 0,00 selalu berarti "tetap".
     * Arah dibaca dari higher_is_better: turun bagi item rendah-baik adalah
     * membaik, turun bagi item tinggi-baik adalah memburuk.
     *
     * @param  list<string>  $sisi
     * @param  array<string, array<int, float>>  $sebelum  [sisi][atlet] => nilai
     * @param  array<string, array<int, float>>  $kini
     * @return array{0: array<string, array<string, mixed>>|null, 1: array<string, int>}
     */
    private function perubahan(TestItem $item, array $sisi, int $desimal, array $sebelum, array $kini): array
    {
        $hasil = [];
        $pasang = [];
        foreach ($sisi as $k) {
            $sama = array_intersect_key($kini[$k], $sebelum[$k]);
            $pasang[$k] = count($sama);

            if ($pasang[$k] < 2) {
                continue;
            }

            $nilaiKini = array_sum($sama) / count($sama);
            $nilaiLalu = array_sum(array_intersect_key($sebelum[$k], $sama)) / count($sama);

            $lalu = round($nilaiLalu, $desimal);
            $selisih = round(round($nilaiKini, $desimal) - $lalu, $desimal);

            $arah = match (true) {
                $selisih == 0.0 => 'tetap',
                ($selisih > 0) === $item->higher_is_better => 'membaik',
                default => 'memburuk',
            };

            // Persen dari nilai pembanding, untuk ambang stabil 2%. Pembanding nol tidak punya persen.
            $persen = $lalu == 0.0 ? null : $selisih / abs($lalu) * 100;
            $status = match (true) {
                $arah === 'tetap' || ($persen !== null && abs($persen) < self::AMBANG_STABIL) => 'stabil',
                $arah === 'membaik' => 'membaik',
                default => 'menurun',
            };

            $hasil[$k] = [
                'sebelumnya' => $lalu, 'selisih' => $selisih, 'naik' => $selisih > 0, 'arah' => $arah,
                'pasang' => $pasang[$k], 'persen' => $persen, 'status' => $status,
            ];
        }

        return [$hasil === [] ? null : $hasil, $pasang];
    }

    /**
     * Rerata sesi terakhir per posisi, dengan jumlah atlet yang menyumbang nilai:
     * rerata tiga orang bukan klaim yang sama dengan rerata dua belas orang.
     *
     * Ambang kelompok kecil berlaku di sini juga, memakai konstanta yang sama
     * dengan ringkasan manajemen (satu angka, satu tempat), karena rerata atas
     * satu atau dua atlet adalah nilai atlet itu.
     *
     * PERINGATAN, jangan percaya ambang ini sebagai kontrol privasi. Layar ini
     * juga menerbitkan rerata tim sesi terakhir beserta jumlah atletnya, jadi
     * total kelompok yang ditahan masih bisa dihitung dalam satu kali muat:
     * rerata_tim x jumlah dikurangi jumlah dari (rerata_posisi x jumlah_posisi).
     * Dengan satu atlet, hasilnya nilai atlet itu persis. Ringkasan manajemen
     * menutup celah yang sama dengan penutupan saling melengkapi: begitu ada
     * satu posisi di bawah ambang, SELURUH rerata posisi hari itu ditahan.
     * Di sini penutupan itu BELUM dikerjakan.
     *
     * Hari ini tidak ada kebocoran nyata: layar ini 403 bagi manajemen, dan
     * pelatih memang berhak melihat nilai tiap atlet. Tetapi bagian 10
     * spesifikasi menjanjikan manajemen akses pada rilis berikutnya, jadi:
     * JANGAN cabut 403 manajemen di layar ini sebelum penutupan saling
     * melengkapi dikerjakan seperti di ManagementController.
     *
     * @param  list<object>  $data
     * @param  list<string>  $sisi
     * @return list<array<string, mixed>>
     */
    private function perPosisi(array $data, array $sisi): array
    {
        $urutan = array_flip(Cabor::posisi());
        $kelompok = [];
        foreach ($data as $d) {
            $kelompok[$d->position ?? ''][] = $d;
        }
        uksort($kelompok, fn ($a, $b) => ($urutan[$a] ?? 99) <=> ($urutan[$b] ?? 99) ?: strcmp((string) $a, (string) $b));

        $hasil = [];
        foreach ($kelompok as $posisi => $baris) {
            $jumlah = count(array_unique(array_map(fn ($d) => $d->athlete_id, $baris)));
            $cukup = $jumlah >= ManagementController::AMBANG_KELOMPOK;

            $rerata = [];
            foreach ($sisi as $k) {
                $v = array_map(fn ($d) => (float) $d->value, array_filter($baris, fn ($d) => $d->side === $k));
                $rerata[$k] = $v === [] || ! $cukup ? null : array_sum($v) / count($v);
            }

            $hasil[] = [
                'posisi' => (string) $posisi,
                'label' => $posisi === '' ? 'Tanpa posisi' : ucfirst($posisi),
                'jumlah' => $jumlah,
                'cukup' => $cukup,
                'rerata' => $rerata,
            ];
        }

        return $hasil;
    }

    /**
     * Titik grafik per sisi pada sumbu sesi yang dipakai bersama seluruh kartu.
     * Sesi tanpa pengukuran menjadi titik kosong (nilai dan y null) yang memutus
     * garis. Skala memakai rentang item itu sendiri; kanan dan kiri berbagi satu
     * skala supaya selisihnya terbaca.
     *
     * @param  list<string>  $sisi
     * @param  list<array{id: int, tanggal: Carbon, label: string}>  $sesi
     * @param  array<int, array<string, float|null>>  $perSesi
     * @return array{garis: array<string, list<array<string, mixed>>>, ruas: array<string, list<string>>}
     */
    private function grafik(TestItem $item, array $sisi, array $sesi, array $perSesi): array
    {
        $semua = [];
        foreach ($perSesi as $perSisi) {
            foreach ($perSisi as $v) {
                if ($v !== null) {
                    $semua[] = $v;
                }
            }
        }
        $min = $semua === [] ? 0.0 : min($semua);
        $maks = $semua === [] ? 0.0 : max($semua);

        $garis = [];
        $ruas = [];
        foreach ($sisi as $k) {
            $garis[$k] = [];

            foreach ($sesi as $n => $s) {
                $v = $perSesi[$s['id']][$k] ?? null;
                $x = Sparkline::x($n, count($sesi));

                if ($v === null) {
                    $garis[$k][] = ['sesi_id' => $s['id'], 'nilai' => null, 'baik' => null, 'x' => $x, 'y' => null];

                    continue;
                }

                $baik = Sparkline::baik($v, $min, $maks, $item->higher_is_better);
                $garis[$k][] = ['sesi_id' => $s['id'], 'nilai' => $v, 'baik' => $baik, 'x' => $x, 'y' => Sparkline::y($baik)];
            }

            $ruas[$k] = Sparkline::ruas($garis[$k]);
        }

        return ['garis' => $garis, 'ruas' => $ruas];
    }
}
