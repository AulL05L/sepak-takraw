<?php

namespace App\Http\Controllers\Dashboard;

use App\Enums\CalcType;
use App\Http\Controllers\Controller;
use App\Models\Athlete;
use App\Models\TestItem;
use App\Models\TestResult;
use App\Support\Benchmark\Persentase;
use App\Support\Benchmark\KonteksSesi;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Halaman kekuatan: layar yang dipakai pelatih di ruang angkat. Ia menjawab dua
 * pertanyaan, dan keduanya tidak boleh saling merusak:
 *
 * 1. Siapa yang kuat untuk berat badannya (peringkat kekuatan relatif, 9.5-9.6).
 * 2. Berapa kilo yang harus diangkat tiap atlet hari ini (beban = 1RM x persen,
 *    9.7), pengganti lembar kalkulator persen di Excel klien.
 *
 * Keputusan yang sengaja diambil di sini, dan alasannya:
 *
 * - Kekuatan relatif memakai berat badan dari SESI YANG SAMA (K-17, seperti
 *   RAST). Berat dari sesi lain menghasilkan angka yang tampak benar dan salah,
 *   dan kesalahannya tidak terlihat lagi setelah ada di layar. Tanpa berat sesi
 *   itu angkanya TIDAK dihitung dan barisnya ditandai.
 * - Atlet tanpa berat sesi itu tetap ada di tabel beban (D-39): beban tidak
 *   butuh berat, dan menyembunyikannya menghilangkan atlet dari layar yang
 *   dipakai melatih. Ia hanya tidak diperingkat, ditulis di bawah baris
 *   berperingkat, dan tidak masuk n (n = berapa yang benar-benar diperingkat).
 * - Beban tidak dibulatkan ke kelipatan piringan. Itu keputusan melatih, bukan
 *   keputusan sistem, dan angkanya dikutip di naskah.
 * - Persen adalah parameter query yang divalidasi terhadap daftar, bukan
 *   dihitung JavaScript: CSP melarang pengendali inline, dan tautannya bisa
 *   dibagikan. Nilai di luar daftar jatuh ke bawaan, tidak ke 422, seperti
 *   penyaring sesi di KonteksSesi.
 * - Peringkat per posisi dihitung DI DALAM posisi, bukan dipotong dari peringkat
 *   keseluruhan. Agregat per posisi aman justru karena manajemen menerima 403
 *   (peringatan dari BiomotorController::perPosisi()); jangan buka halaman ini
 *   untuk manajemen sebelum penindasan saling melengkapi dibangun.
 * - Leg Extension dua sisi: Kanan dan Kiri masing-masing satu kolom dan satu
 *   peringkat, tidak dirata-rata, karena asimetri itulah yang ingin terlihat.
 *
 * Data dimuat dalam lima query (sesi, atlet, item, hasil, antropometri), berapa
 * pun banyaknya atlet dan gerakan; selebihnya dikerjakan di PHP.
 */
class StrengthController extends Controller
{
    /** Sama dengan kolom Y sampai AK sheet "1 RM" klien. Dipakai juga oleh Task 6. */
    public const PERSEN = [95, 90, 85, 80, 75, 70, 65, 60, 55, 50];

    public const PERSEN_BAWAAN = 70;

    /** Persen yang tampil sebagai tombol. Persen lain dari PERSEN tetap sah lewat URL. */
    public const PERSEN_TOMBOL = [60, 70, 80, 90];

    /** Pembulatan beban ke kelipatan piringan (kg). 0 = tanpa pembulatan. */
    public const PEMBULATAN = ['0' => 0.0, '2.5' => 2.5, '5' => 5.0];

    /** Selisih kanan-kiri (persen dari sisi yang lebih kuat) yang ditandai. Sementara. */
    public const AMBANG_ASIMETRI = 10;

    /** Bar kekuatan relatif penuh pada 2,5 x berat badan. */
    public const RELATIF_PENUH = 2.5;

    private const SISI_KAKI = ['kanan', 'kiri'];

    public function __invoke(Request $request): View
    {
        // Otorisasi sebelum satu baris pun dimuat: peran yang tidak berhak berhenti dengan 403, apa pun isi query-nya.
        $this->authorize('viewTeam', TestResult::class);

        $konteks = KonteksSesi::dariPermintaan($request, $request->user());
        $persen = self::persenDariPermintaan($request);

        $item = TestItem::query()
            ->where('is_active', true)
            ->where('calc_type', CalcType::Epley)
            ->orderBy('order')
            ->orderBy('id')
            ->get();

        $kolom = $this->kolom($item->all());

        $nilai = [];
        $berat = [];
        if ($konteks->sesiId !== null && $konteks->atlet !== []) {
            $idAtlet = array_map(fn (Athlete $a) => $a->id, $konteks->atlet);

            foreach (DB::table('test_results')
                ->where('test_session_id', $konteks->sesiId)
                ->whereIn('athlete_id', $idAtlet)
                ->whereIn('test_item_id', $item->modelKeys())
                ->whereNotNull('value')
                ->get(['athlete_id', 'test_item_id', 'side', 'value']) as $r) {
                $nilai[$r->athlete_id][$r->test_item_id][$r->side] = (float) $r->value;
            }

            // Berat sesi INI saja. Tidak ada jalan mundur ke sesi lain (K-17).
            foreach (DB::table('anthropometrics')
                ->where('test_session_id', $konteks->sesiId)
                ->whereIn('athlete_id', $idAtlet)
                ->whereNotNull('weight_kg')
                ->get(['athlete_id', 'weight_kg']) as $a) {
                $berat[$a->athlete_id] = (float) $a->weight_kg;
            }
        }

        $bulat = self::bulatDariPermintaan($request);

        $beban = [];
        foreach ($konteks->atlet as $atlet) {
            $beban[] = $this->barisBeban($atlet, $kolom, $nilai[$atlet->id] ?? [], $persen, $bulat);
        }

        /*
         * Mode tampilan. Tautan lama yang membawa ?gerakan= tanpa ?tampilkan=
         * adalah tautan ke peringkat, jadi dibuka di mode relatif.
         */
        $gerakan = $this->gerakanDariPermintaan($request, $kolom);
        $tampilkan = $request->query('tampilkan');
        $tampilkan = in_array($tampilkan, ['beban', 'relatif', 'persen'], true)
            ? $tampilkan
            : ($gerakan !== null ? 'relatif' : 'beban');

        // Kekuatan relatif putra dan putri tidak dibandingkan langsung: satu kelompok per tampilan.
        $adaGender = array_values(array_unique(array_map(fn (Athlete $a) => $a->gender ?? '', $konteks->atlet)));
        $kelompokTersedia = array_values(array_filter(['L', 'P', ''], fn ($g) => in_array($g, $adaGender, true)));
        $kelompok = $request->query('kelompok') === 'tanpa' ? '' : $request->query('kelompok');
        $kelompok = $konteks->gender
            ?? (is_string($kelompok) && in_array($kelompok, $kelompokTersedia, true) ? $kelompok : ($kelompokTersedia[0] ?? 'L'));

        $relatif = null;
        $peringkat = [];
        if ($tampilkan === 'relatif' && $kolom !== []) {
            $urutKolom = collect($kolom)->firstWhere('kunci', $gerakan) ?? $kolom[0];
            $atletKelompok = array_values(array_filter($konteks->atlet, fn (Athlete $a) => ($a->gender ?? '') === $kelompok));
            $relatif = $this->relatif($kolom, $urutKolom, $atletKelompok, $nilai, $berat);
            $peringkat = [$this->peringkat($urutKolom, $atletKelompok, $nilai, $berat)];
            $gerakan = $urutKolom['kunci'];
        }

        return view('dasbor.kekuatan', [
            'konteks' => $konteks,
            'sesiAktif' => collect($konteks->sesiTersedia)->firstWhere('id', $konteks->sesiId),
            'persen' => $persen,
            'daftarPersen' => self::PERSEN,
            'persenTombol' => array_values(array_unique([...self::PERSEN_TOMBOL, $persen])),
            'bulat' => $bulat,
            'tampilkan' => $tampilkan,
            'kelompok' => $kelompok,
            'kelompokTersedia' => $kelompokTersedia,
            'relatif' => $relatif,
            'kolom' => $kolom,
            'grup' => $this->grup($kolom),
            'beban' => $beban,
            // Cacah per penanda, untuk label tombol penyaring baris.
            'tandaHitung' => [
                'ada-kosong' => count(array_filter($beban, fn (array $b) => $b['tanda'] === ['ada-kosong'])),
                'lengkap' => count(array_filter($beban, fn (array $b) => $b['tanda'] === ['lengkap'])),
            ],
            'gerakan' => $gerakan,
            'peringkat' => $peringkat,
            'ambangAsimetri' => self::AMBANG_ASIMETRI,
            'relatifPenuh' => self::RELATIF_PENUH,
            'persenBaris' => $tampilkan === 'persen' ? $this->persen($kolom, $konteks->atlet, $nilai) : [],
            'itemTarget' => $item->map(fn (TestItem $i) => [
                'id' => $i->id, 'nama' => $i->name, 'target_l' => $i->target_l, 'target_p' => $i->target_p,
            ])->all(),
            'adaTarget' => $item->contains(fn (TestItem $i) => $i->target_l !== null || $i->target_p !== null),
            'bolehAturTarget' => $request->user()->role->managesAthletes(),
        ]);
    }

    /**
     * %Performance 1RM terhadap target kg pelatih, per atlet per gerakan.
     * Aturan persen dan warnanya SAMA dengan Ringkasan tim (Persentase), jadi
     * angka di sini dan di heatmap tidak pernah berselisih.
     *
     * @param  list<array<string, mixed>>  $kolom
     * @param  list<Athlete>  $atlet
     * @param  array<int, array<int, array<string, float>>>  $nilai
     * @return list<array<string, mixed>>
     */
    private function persen(array $kolom, array $atlet, array $nilai): array
    {
        $baris = [];
        foreach ($atlet as $a) {
            $sel = [];
            $semua = [];
            foreach ($kolom as $k) {
                $v = $nilai[$a->id][$k['item_id']][$k['sisi']] ?? null;
                $target = Persentase::benchmark($k['model'], $a->gender);
                $p = Persentase::banding($v, $target, true);
                $sel[$k['kunci']] = [
                    'nilai' => $v,
                    'target' => $target,
                    'persen' => $p,
                    'warna' => $p === null ? null : Persentase::warna($p),
                    'status' => match (true) {
                        $v === null => 'belum_diuji',
                        $target === null => 'belum_ada_acuan',
                        default => 'nilai',
                    },
                ];
                if ($p !== null) {
                    $semua[] = $p;
                }
            }

            $baris[] = [
                'atlet' => $a,
                'sel' => $sel,
                'rerata' => $semua === [] ? null : array_sum($semua) / count($semua),
                'merah' => count(array_filter($semua, fn ($p) => Persentase::warna($p) === 'merah')),
                'n' => count($semua),
            ];
        }

        return $baris;
    }

    /** Pembulatan yang sah, atau tanpa pembulatan. */
    private static function bulatDariPermintaan(Request $request): float
    {
        $diminta = $request->query('bulat');

        return is_string($diminta) && array_key_exists($diminta, self::PEMBULATAN)
            ? self::PEMBULATAN[$diminta]
            : 0.0;
    }

    /**
     * Tabel kekuatan relatif satu kelompok: satu baris per atlet, satu sel per
     * gerakan, diurutkan dari gerakan $urut. Atlet tanpa berat badan sesi ini
     * tidak diperingkat (K-17) dan dikembalikan terpisah.
     *
     * @param  list<array<string, mixed>>  $kolom
     * @param  array<string, mixed>  $urut
     * @param  list<Athlete>  $atlet
     * @param  array<int, array<int, array<string, float>>>  $nilai
     * @param  array<int, float>  $berat
     * @return array<string, mixed>
     */
    private function relatif(array $kolom, array $urut, array $atlet, array $nilai, array $berat): array
    {
        $baris = [];
        $tanpaBerat = [];
        foreach ($atlet as $a) {
            $kg = $berat[$a->id] ?? null;
            $punya = false;
            $sel = [];
            foreach ($kolom as $k) {
                $v = $nilai[$a->id][$k['item_id']][$k['sisi']] ?? null;
                $punya = $punya || $v !== null;
                $sel[$k['kunci']] = $v === null || $kg === null || $kg <= 0 ? null : $v / $kg;
            }

            if (! $punya) {
                continue;
            }

            if ($kg === null || $kg <= 0) {
                $tanpaBerat[] = $a;

                continue;
            }

            $baris[] = ['atlet' => $a, 'berat' => $kg, 'sel' => $sel];
        }

        $kunci = $urut['kunci'];
        usort($baris, fn ($x, $y) => ($y['sel'][$kunci] ?? -1) <=> ($x['sel'][$kunci] ?? -1)
            ?: strcmp($x['atlet']->code, $y['atlet']->code));

        $rerata = [];
        foreach ($kolom as $k) {
            $isi = array_values(array_filter(array_map(fn ($b) => $b['sel'][$k['kunci']], $baris), fn ($v) => $v !== null));
            $rerata[$k['kunci']] = $isi === [] ? null : array_sum($isi) / count($isi);
        }

        $berUrut = array_values(array_filter($baris, fn ($b) => $b['sel'][$kunci] !== null));
        $terkuat = $berUrut[0] ?? null;
        $terlemah = $berUrut === [] ? null : $berUrut[count($berUrut) - 1];

        // Gerakan lain tempat atlet terlemah juga paling rendah, untuk kalimat di kartu.
        $jugaTerendah = [];
        if ($terlemah !== null && count($berUrut) > 1) {
            foreach ($kolom as $k) {
                if ($k['kunci'] === $kunci) {
                    continue;
                }
                $isi = array_filter($baris, fn ($b) => $b['sel'][$k['kunci']] !== null);
                if ($isi === []) {
                    continue;
                }
                $min = min(array_map(fn ($b) => $b['sel'][$k['kunci']], $isi));
                if ($terlemah['sel'][$k['kunci']] !== null && abs($terlemah['sel'][$k['kunci']] - $min) < 1e-9) {
                    $jugaTerendah[] = $k;
                }
            }
        }

        return [
            'urut' => $urut,
            'baris' => $baris,
            'tanpa_berat' => $tanpaBerat,
            'rerata' => $rerata,
            'terkuat' => $terkuat,
            'terlemah' => count($berUrut) > 1 ? $terlemah : null,
            'juga_terendah' => $jugaTerendah,
        ];
    }

    /**
     * Kunci gerakan yang sah, atau null kalau belum ada yang dipilih.
     *
     * Dicocokkan ke daftar kolom yang benar-benar ada, bukan disaring dengan
     * pola: kunci karangan di query string harus berarti "belum memilih",
     * bukan halaman kosong tanpa penjelasan atau galat.
     *
     * @param  list<array{kunci: string, nama: string}>  $kolom
     */
    private function gerakanDariPermintaan(Request $request, array $kolom): ?string
    {
        $diminta = $request->query('gerakan');

        if (! is_string($diminta)) {
            return null;
        }

        return in_array($diminta, array_column($kolom, 'kunci'), true) ? $diminta : null;
    }

    /**
     * Persen yang sah, atau bawaan. Hanya bilangan bulat polos yang dicocokkan:
     * "70abc" atau "7e1" tidak boleh lolos sebagai 70.
     */
    private static function persenDariPermintaan(Request $request): int
    {
        $diminta = $request->query('persen');

        return is_string($diminta) && ctype_digit($diminta) && in_array((int) $diminta, self::PERSEN, true)
            ? (int) $diminta
            : self::PERSEN_BAWAAN;
    }

    /**
     * Satu entri per NILAI: Leg Extension dua entri, Kanan lalu Kiri.
     *
     * @param  list<TestItem>  $item
     * @return list<array<string, mixed>>
     */
    private function kolom(array $item): array
    {
        $kolom = [];
        foreach ($item as $i) {
            foreach ($i->isBilateral() ? self::SISI_KAKI : [''] as $sisi) {
                $kolom[] = [
                    'kunci' => $i->id.'-'.$sisi,
                    'item_id' => $i->id,
                    'item' => $i->name,
                    // Judul kolom tidak perlu mengulang "1RM" pada tujuh dari tujuh gerakan.
                    'pendek' => preg_replace('/^1RM\s+/', '', $i->name),
                    'sisi' => $sisi,
                    'sisi_label' => ucfirst($sisi),
                    'nama' => $i->name.($sisi === '' ? '' : ' '.ucfirst($sisi)),
                    'satuan' => $i->unit,
                    'model' => $i,
                ];
            }
        }

        return $kolom;
    }

    /**
     * Judul bertingkat: gerakan di atas, sisi di bawahnya untuk item dua sisi.
     *
     * @param  list<array<string, mixed>>  $kolom
     * @return list<array{nama: string, lebar: int}>
     */
    private function grup(array $kolom): array
    {
        $grup = [];
        foreach ($kolom as $k) {
            $g = count($grup) - 1;
            if ($g >= 0 && $grup[$g]['id'] === $k['item_id']) {
                $grup[$g]['lebar']++;
            } else {
                $grup[] = ['id' => $k['item_id'], 'nama' => $k['pendek'], 'lebar' => 1];
            }
        }

        return $grup;
    }

    /**
     * Satu baris tabel beban. Nilai yang tidak ada BUKAN nol: bebannya null
     * dan tampil sebagai "belum diuji", bukan "0,0".
     *
     * @param  list<array<string, mixed>>  $kolom
     * @param  array<int, array<string, float>>  $nilai  [item][sisi] => 1RM
     * @return array<string, mixed>
     */
    private function barisBeban(Athlete $atlet, array $kolom, array $nilai, int $persen, float $bulat = 0.0): array
    {
        $sel = [];
        $sisi = [];
        foreach ($kolom as $k) {
            $v = $nilai[$k['item_id']][$k['sisi']] ?? null;
            $b = $v === null ? null : $v * $persen / 100;
            // Pembulatan ke kelipatan piringan hanya bila pelatih memilihnya.
            // Tanpa pilihan itu, satu desimal dan hanya saat tampil.
            if ($b !== null && $bulat > 0) {
                $b = round($b / $bulat) * $bulat;
            }
            $sel[$k['kunci']] = ['nilai' => $v, 'beban' => $b];
            if ($k['sisi'] !== '' && $v !== null) {
                $sisi[$k['item_id']][$k['sisi']] = $v;
            }
        }

        // Selisih kanan-kiri item dua sisi, dalam persen dari sisi yang lebih kuat.
        $asimetri = null;
        foreach ($sisi as $pasangan) {
            if (isset($pasangan['kanan'], $pasangan['kiri']) && max($pasangan) > 0) {
                $asimetri = [
                    'persen' => abs($pasangan['kanan'] - $pasangan['kiri']) / max($pasangan) * 100,
                    'lebih_kuat' => $pasangan['kanan'] === $pasangan['kiri'] ? null : ($pasangan['kanan'] > $pasangan['kiri'] ? 'Kanan' : 'Kiri'),
                ];
                break;
            }
        }

        // Penanda baris untuk penyaring di peramban. Yang penting saat menyiapkan
        // sesi angkat adalah siapa yang datanya bolong: barisnya tetap tercetak,
        // tetapi sebagian kotaknya "belum diuji" dan pelatih tidak punya beban
        // untuk diberikan. Penanda ini cuma membaca kotak yang sudah tampil.
        $kosong = count(array_filter($sel, fn (array $x) => $x['beban'] === null));

        return [
            'atlet' => $atlet,
            'sel' => $sel,
            'asimetri' => $asimetri,
            'tanda' => $kosong === 0 ? ['lengkap'] : ['ada-kosong'],
        ];
    }

    /**
     * Peringkat satu kolom: keseluruhan dan per posisi. Atlet yang punya 1RM
     * tetapi tidak punya berat sesi itu masuk `tanpa_berat`, bukan peringkat dan
     * bukan n (D-39). Atlet tanpa 1RM untuk kolom ini tidak muncul sama sekali.
     *
     * @param  array<string, mixed>  $kolom
     * @param  list<Athlete>  $atletSemua
     * @param  array<int, array<int, array<string, float>>>  $nilai  [atlet][item][sisi]
     * @param  array<int, float>  $berat  [atlet] => kg sesi ini
     * @return array<string, mixed>
     */
    private function peringkat(array $kolom, array $atletSemua, array $nilai, array $berat): array
    {
        $dapat = [];
        $tanpaBerat = [];
        foreach ($atletSemua as $atlet) {
            $v = $nilai[$atlet->id][$kolom['item_id']][$kolom['sisi']] ?? null;
            if ($v === null) {
                continue;
            }

            $kg = $berat[$atlet->id] ?? null;
            // Berat nol tidak bisa jadi pembagi; diperlakukan sama dengan tidak ada.
            if ($kg === null || $kg <= 0) {
                $tanpaBerat[] = ['atlet' => $atlet, 'nilai' => $v];

                continue;
            }

            $dapat[] = ['atlet' => $atlet, 'nilai' => $v, 'berat' => $kg, 'relatif' => $v / $kg];
        }

        $urutan = array_flip(Athlete::POSITIONS);
        $kelompok = [];
        foreach ($dapat as $d) {
            $kelompok[$d['atlet']->position ?? ''][] = $d;
        }
        // Urutan posisi mengikuti Athlete::POSITIONS, "Tanpa posisi" terakhir (BiomotorController::perPosisi).
        uksort($kelompok, fn ($a, $b) => ($urutan[$a] ?? 99) <=> ($urutan[$b] ?? 99) ?: strcmp((string) $a, (string) $b));

        $perPosisi = [];
        foreach ($kelompok as $posisi => $baris) {
            $perPosisi[] = [
                'label' => $posisi === '' ? 'Tanpa posisi' : ucfirst((string) $posisi),
                'n' => count($baris),
                'baris' => $this->beriPeringkat($baris),
            ];
        }

        return [
            'kolom' => $kolom,
            'n' => count($dapat),
            'diperingkat' => $this->beriPeringkat($dapat),
            'tanpa_berat' => $tanpaBerat,
            'per_posisi' => $perPosisi,
        ];
    }

    /**
     * Urut menurun atas kekuatan relatif; nilai sama peringkat sama dan peringkat
     * berikutnya melompat (1, 2, 2, 4). Kode atlet memutus seri hanya untuk urutan
     * tampil yang tetap, bukan untuk peringkatnya.
     *
     * @param  list<array<string, mixed>>  $baris
     * @return list<array<string, mixed>>
     */
    private function beriPeringkat(array $baris): array
    {
        usort($baris, fn (array $a, array $b) => $b['relatif'] <=> $a['relatif'] ?: strcmp($a['atlet']->code, $b['atlet']->code));

        foreach ($baris as $i => $b) {
            // Selisih di bawah sepersejuta dianggap sama: dua pembagian yang secara matematis sama bisa beda di digit terakhir float.
            $sama = $i > 0 && abs($b['relatif'] - $baris[$i - 1]['relatif']) < 1e-9;
            $baris[$i]['peringkat'] = $sama ? $baris[$i - 1]['peringkat'] : $i + 1;
        }

        return $baris;
    }
}
