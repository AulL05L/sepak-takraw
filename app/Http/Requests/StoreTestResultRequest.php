<?php

namespace App\Http\Requests;

use App\Enums\CalcType;
use App\Models\Athlete;
use App\Models\TestItem;
use App\Models\TestResult;
use App\Models\TestSession;
use App\Support\Tests\Calculators\Masukan;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Hasil tes satu atlet pada satu sesi tes: banyak butir sekaligus.
 *
 * Bentuk isian: hasil[idButir][kunci] untuk butir biasa dan
 * hasil[idButir][kanan|kiri][kunci] untuk butir bilateral. Kunci per tipe hitung:
 * tunggal/bilateral 'value'; rast 'times' (enam angka); bleep 'level' dan
 * 'shuttle'; epley 'load' dan 'reps'. Butir yang seluruh isiannya kosong
 * dilewati; butir yang setengah terisi ditolak.
 *
 * Kalkulator hanya memeriksa kesahihan, jadi kewajaran dijaga di sini. Batas
 * dipilih longgar tetapi menolak salah ketik: waktu sprint 1-30 detik, level
 * bleep 1-21, shuttle 0-16, beban 1RM 1-500 kg, repetisi 1-30; butir tunggal
 * menurut satuannya (lihat BATAS_SATUAN).
 *
 * Aturan atlet nonaktif (sama dengan StoreAnthropometricRequest): MEMBUAT hasil
 * baru untuk atlet nonaktif ditolak; MENYUNTING hasil yang sudah ada tetap boleh.
 */
class StoreTestResultRequest extends FormRequest
{
    /** Galat hasil tes hanya tampil di bagian hasil tes (lihat ItemButirTes). */
    protected $errorBag = 'hasil_tes';

    /** Batas kewajaran butir tunggal per satuan: [min, max, bilangan bulat?]. */
    private const BATAS_SATUAN = [
        'detik' => [0.1, 600, false],
        'cm' => [-50, 300, false],
        'repetisi' => [0, 300, true],
    ];

    private const BATAS_BAWAAN = [0, 1000, false];

    /** @var list<array{item: TestItem, side: string, inputs: array<string, mixed>}> */
    private array $terisi = [];

    /**
     * Otorisasi di sini supaya peran yang tidak berhak mendapat 403 sebelum
     * validasi berjalan; tanpa ini mereka menerima 422 dan membaca aturannya.
     */
    public function authorize(): bool
    {
        $sesi = $this->route('tes');

        return $sesi instanceof TestSession
            && ($this->user()?->can('create', [TestResult::class, $sesi]) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['hasil' => ['nullable', 'array']];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['hasil.array' => 'Isian hasil tes tidak terbaca. Muat ulang halaman lalu coba lagi.'];
    }

    /**
     * @return array<int, \Closure(Validator): void>
     */
    public function after(): array
    {
        return [fn (Validator $validator) => $this->periksaHasil($validator)];
    }

    /**
     * Isian yang lolos, siap dihitung dan disimpan.
     *
     * @return list<array{item: TestItem, side: string, inputs: array<string, mixed>}>
     */
    public function hasil(): array
    {
        return $this->terisi;
    }

    private function periksaHasil(Validator $validator): void
    {
        if ($validator->errors()->isNotEmpty()) {
            return;
        }

        // Hanya item yang berlaku untuk cabor atlet ini (item umum + item cabornya).
        $aktif = TestItem::query()->active()->untukCabor($this->route('athlete')?->sport)->get()->keyBy('id');
        $this->terisi = [];

        foreach ((array) $this->input('hasil', []) as $id => $isian) {
            $item = $aktif->get($id);

            if ($item === null || ! is_array($isian)) {
                $validator->errors()->add('hasil', 'Ada butir tes yang tidak dikenal atau sudah nonaktif.');

                continue;
            }

            foreach ($item->isBilateral() ? ['kanan', 'kiri'] : [''] as $sisi) {
                $data = $sisi === '' ? $isian : ($isian[$sisi] ?? []);
                $this->periksaSatu($validator, $item, $sisi, is_array($data) ? $data : []);
            }
        }

        $this->periksaAtletNonaktif($validator);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function periksaSatu(Validator $validator, TestItem $item, string $sisi, array $data): void
    {
        $nama = $item->name.($sisi === '' ? '' : " ({$sisi})");
        $tipe = $item->calc_type;

        $mentah = match ($tipe) {
            CalcType::Rast => array_map(
                fn (int $i) => is_array($data['times'] ?? null) ? ($data['times'][$i] ?? null) : null,
                range(0, 5),
            ),
            CalcType::Bleep => ['level' => $data['level'] ?? null, 'shuttle' => $data['shuttle'] ?? null],
            CalcType::Epley => ['load' => $data['load'] ?? null, 'reps' => $data['reps'] ?? null],
            default => ['value' => $data['value'] ?? null],
        };

        $kosong = fn (mixed $n) => $n === null || (is_string($n) && trim($n) === '');
        $jumlahKosong = count(array_filter($mentah, $kosong));

        if ($jumlahKosong === count($mentah)) {
            return;
        }

        if ($jumlahKosong > 0) {
            $validator->errors()->add('hasil', "{$nama}: ".match ($tipe) {
                CalcType::Rast => 'isi keenam waktu sprint, atau kosongkan semuanya.',
                CalcType::Bleep => 'isi level dan shuttle, atau kosongkan keduanya.',
                default => 'isi beban dan repetisi, atau kosongkan keduanya.',
            });

            return;
        }

        $angka = array_map(fn (mixed $n) => Masukan::angka(is_string($n) ? trim($n) : $n), $mentah);

        if (in_array(null, $angka, true)) {
            $validator->errors()->add('hasil', "{$nama}: semua isian harus berupa angka.");

            return;
        }

        $galat = match ($tipe) {
            CalcType::Rast => $this->dalamBatas($angka, 1, 30, false, 'setiap waktu sprint', ' detik'),
            CalcType::Bleep => $this->dalamBatas([$angka['level']], 1, 21, true, 'level')
                ?? $this->dalamBatas([$angka['shuttle']], 0, 16, true, 'shuttle'),
            CalcType::Epley => $this->dalamBatas([$angka['load']], 1, 500, false, 'beban', ' kg')
                ?? $this->dalamBatas([$angka['reps']], 1, 30, true, 'repetisi'),
            default => $this->batasSatuan($item, $angka['value']),
        };

        if ($galat !== null) {
            $validator->errors()->add('hasil', "{$nama}: {$galat}");

            return;
        }

        $teks = array_map(fn (mixed $n) => trim((string) $n), $mentah);

        $this->terisi[] = [
            'item' => $item,
            'side' => $sisi,
            'inputs' => $tipe === CalcType::Rast ? ['times' => $teks] : $teks,
        ];
    }

    /**
     * @param  array<int|string, float>  $angka
     */
    private function dalamBatas(array $angka, float|int $min, float|int $maks, bool $bulat, string $nama, string $satuan = ''): ?string
    {
        foreach ($angka as $n) {
            if ($bulat && floor($n) !== $n) {
                return "{$nama} harus bilangan bulat.";
            }

            if ($n < $min || $n > $maks) {
                return "{$nama} harus antara {$this->tampil($min)} dan {$this->tampil($maks)}{$satuan}.";
            }
        }

        return null;
    }

    private function batasSatuan(TestItem $item, float $nilai): ?string
    {
        [$min, $maks, $bulat] = self::BATAS_SATUAN[$item->unit] ?? self::BATAS_BAWAAN;
        $satuan = $item->unit === '' ? '' : ' '.$item->unit;

        return $this->dalamBatas([$nilai], $min, $maks, $bulat, 'nilai', $satuan);
    }

    private function tampil(float|int $n): string
    {
        return str_replace('.', ',', (string) $n);
    }

    /** Atlet nonaktif: hanya baris yang sudah ada yang boleh disunting. */
    private function periksaAtletNonaktif(Validator $validator): void
    {
        $atlet = $this->route('athlete');
        $sesi = $this->route('tes');

        if (! $atlet instanceof Athlete || ! $sesi instanceof TestSession || $atlet->is_active || $this->terisi === []) {
            return;
        }

        $ada = TestResult::query()
            ->where('test_session_id', $sesi->id)
            ->where('athlete_id', $atlet->id)
            ->get(['test_item_id', 'side'])
            ->map(fn (TestResult $r) => $r->test_item_id.'|'.$r->side)
            ->all();

        foreach ($this->terisi as $baris) {
            if (! in_array($baris['item']->id.'|'.$baris['side'], $ada, true)) {
                $validator->errors()->add('hasil', "{$baris['item']->name}: atlet ini nonaktif, jadi hasil baru tidak bisa ditambahkan. Hanya hasil yang sudah ada yang bisa diubah.");
            }
        }
    }
}
