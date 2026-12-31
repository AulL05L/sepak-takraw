<?php

namespace App\Http\Requests;

use App\Models\Athlete;
use App\Models\TestItem;
use App\Models\TestResult;
use App\Models\TestSession;
use App\Support\Tests\IsianTes;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Hasil tes banyak atlet sekaligus, dari layar isi model tabel.
 *
 * Bentuk isian: hasil[idAtlet][idItem][kunci], atau [kanan|kiri][kunci] untuk
 * item dua sisi. app.js hanya mengirim sel yang berubah; tanpa JavaScript
 * seluruh tabel terkirim, dan sel kosong yang memang belum ada hasilnya dilewati.
 *
 * Galat diberi kunci per sel (atlet.item.sisi) supaya layar bisa menandainya.
 */
class StoreTestTableRequest extends FormRequest
{
    protected $errorBag = 'hasil_tes';

    /** @var array<int, array{atlet: Athlete, hasil: list<array{item: TestItem, side: string, inputs: array<string, mixed>}>}> */
    private array $terisi = [];

    public function authorize(): bool
    {
        $sesi = $this->route('tes');

        return $sesi instanceof TestSession
            && ($this->user()?->can('create', [TestResult::class, $sesi]) ?? false);
    }

    /**
     * _akhir adalah bidang terakhir formulir. PHP memotong isian di atas
     * max_input_vars TANPA galat; bila penanda ini tidak sampai, sebagian angka
     * juga tidak sampai, dan menyimpan sisanya akan terlihat seolah berhasil.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['hasil' => ['nullable', 'array'], '_akhir' => ['required']];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'hasil.array' => 'Isian hasil tes tidak terbaca. Muat ulang halaman lalu coba lagi.',
            '_akhir.required' => 'Isian terlalu banyak untuk sekali simpan, jadi belum ada yang disimpan. Isi beberapa atlet dulu, simpan, lalu lanjutkan.',
        ];
    }

    /**
     * @return array<int, \Closure(Validator): void>
     */
    public function after(): array
    {
        return [fn (Validator $validator) => $this->periksaHasil($validator)];
    }

    /**
     * Isian yang lolos, per atlet, siap dihitung dan disimpan.
     *
     * @return array<int, array{atlet: Athlete, hasil: list<array{item: TestItem, side: string, inputs: array<string, mixed>}>}>
     */
    public function perAtlet(): array
    {
        return $this->terisi;
    }

    private function periksaHasil(Validator $validator): void
    {
        if ($validator->errors()->isNotEmpty()) {
            return;
        }

        /** @var TestSession $sesi */
        $sesi = $this->route('tes');
        $kiriman = (array) $this->input('hasil', []);

        $atlet = Athlete::query()->where('sport', $sesi->sport)->whereIn('id', array_keys($kiriman))->get()->keyBy('id');
        $aktif = TestItem::query()->active()->untukCabor($sesi->sport)->get()->keyBy('id');
        $ada = $sesi->testResults()->whereIn('athlete_id', $atlet->keys())->get(['athlete_id', 'test_item_id', 'side'])
            ->mapWithKeys(fn (TestResult $r) => ["{$r->athlete_id}.{$r->test_item_id}.{$r->side}" => true]);

        foreach ($kiriman as $idAtlet => $baris) {
            $a = $atlet->get($idAtlet);

            if ($a === null || ! is_array($baris)) {
                $validator->errors()->add('hasil', 'Ada atlet yang bukan bagian dari sesi tes ini. Muat ulang halaman lalu coba lagi.');

                continue;
            }

            foreach ($baris as $idItem => $isian) {
                $item = $aktif->get($idItem);

                if ($item === null || ! is_array($isian)) {
                    $validator->errors()->add('hasil', 'Ada item tes yang tidak dikenal atau sudah nonaktif. Muat ulang halaman lalu coba lagi.');

                    continue;
                }

                foreach (IsianTes::sisi($item) as $sisi) {
                    $data = $sisi === '' ? $isian : ($isian[$sisi] ?? null);

                    // Sisi yang tidak dikirim tidak berubah; beda dengan sisi yang dikirim kosong.
                    if (is_array($data)) {
                        $this->periksaSel($validator, $a, $item, $sisi, $data, $ada->has("{$a->id}.{$item->id}.{$sisi}"));
                    }
                }
            }
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function periksaSel(Validator $validator, Athlete $atlet, TestItem $item, string $sisi, array $data, bool $sudahAda): void
    {
        ['inputs' => $inputs, 'galat' => $galat] = IsianTes::periksa($item, $data);

        if ($inputs === null && $galat === null) {
            if (! $sudahAda) {
                return;
            }
            $galat = 'hasil yang sudah tersimpan tidak bisa dikosongkan. Ketik angka penggantinya.';
        } elseif ($galat === null && ! $sudahAda && ! $atlet->is_active) {
            $galat = 'atlet ini nonaktif, jadi hasil baru tidak bisa ditambahkan.';
        }

        if (! $item->berlakuUntuk($atlet->sport, $atlet->position)) {
            $galat = "tes ini bukan untuk {$atlet->position}.";
        }

        if ($galat !== null) {
            $nama = $item->name.($sisi === '' ? '' : " ({$sisi})");
            $validator->errors()->add("{$atlet->id}.{$item->id}.{$sisi}", "{$atlet->label}, {$nama}: {$galat}");

            return;
        }

        $this->terisi[$atlet->id] ??= ['atlet' => $atlet, 'hasil' => []];
        $this->terisi[$atlet->id]['hasil'][] = ['item' => $item, 'side' => $sisi, 'inputs' => $inputs];
    }
}
