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
 * Hasil tes satu atlet pada satu sesi tes: banyak butir sekaligus.
 *
 * Bentuk isian: hasil[idButir][kunci] untuk butir biasa dan
 * hasil[idButir][kanan|kiri][kunci] untuk butir bilateral. Kunci per tipe hitung:
 * tunggal/bilateral 'value'; rast 'times' (enam angka); bleep 'level' dan
 * 'shuttle'; epley 'load' dan 'reps'. Butir yang seluruh isiannya kosong
 * dilewati; butir yang setengah terisi ditolak.
 *
 * Bentuk kotak dan batas angkanya ada di IsianTes, dipakai bersama isi model
 * tabel (StoreTestTableRequest).
 *
 * Aturan atlet nonaktif (sama dengan StoreAnthropometricRequest): MEMBUAT hasil
 * baru untuk atlet nonaktif ditolak; MENYUNTING hasil yang sudah ada tetap boleh.
 */
class StoreTestResultRequest extends FormRequest
{
    /** Galat hasil tes hanya tampil di bagian hasil tes (lihat ItemButirTes). */
    protected $errorBag = 'hasil_tes';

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

            foreach (IsianTes::sisi($item) as $sisi) {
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
        ['inputs' => $inputs, 'galat' => $galat] = IsianTes::periksa($item, $data);

        if ($galat !== null) {
            $nama = $item->name.($sisi === '' ? '' : " ({$sisi})");
            $validator->errors()->add('hasil', "{$nama}: {$galat}");
        } elseif ($inputs !== null) {
            $this->terisi[] = ['item' => $item, 'side' => $sisi, 'inputs' => $inputs];
        }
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
