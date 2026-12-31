<?php

namespace App\Support\Impor;

use App\Models\Anthropometric;
use App\Models\Athlete;
use App\Models\TestItem;
use App\Models\TestResult;
use App\Models\TestSession;
use App\Support\Cabor\Cabor;
use App\Support\Tests\CalculatorFactory;
use App\Support\Tests\IsianTes;
use App\Support\Tests\SesiTes;
use RuntimeException;

/**
 * Memasukkan satu cabor: item tes dan targetnya sendiri (ItemCabor), lalu
 * atlet, sesi, berat badan, dan hasil dari berkas pelatihnya (PembacaCabor).
 *
 * Sejak cabor kedua masuk, daftar item awal (tanpa cabor) menjadi milik sepak
 * takraw: isinya memang daftar tes takraw, dan target takraw tidak boleh
 * dipakai menilai atlet cabor lain.
 */
final class ImporCabor
{
    /** Tanggal perkiraan, terakhir sekitar Oktober (Ka Naufal, 26 Desember 2026). */
    private const PERKIRAAN = ['2026-01-15', '2026-04-15', '2026-07-15', '2026-10-15'];

    /** @var list<string> */
    private array $catatan = [];

    public function __construct(private string $cabor, private XlsxPembaca $buku) {}

    /**
     * Panggil di dalam transaksi.
     *
     * @return array{atlet: int, sesi: int, item: int, hasil: int, catatan: list<string>}
     */
    public function jalankan(): array
    {
        $daftar = ItemCabor::daftar($this->cabor);
        if ($daftar === [] || ! Cabor::ada($this->cabor)) {
            throw new RuntimeException("Cabor \"{$this->cabor}\" belum punya daftar item tes.");
        }
        if (Athlete::query()->where('sport', $this->cabor)->exists() || TestSession::query()->where('sport', $this->cabor)->exists()) {
            throw new RuntimeException('Cabor ini sudah berisi atlet atau sesi tes. Tidak ada yang diimpor.');
        }

        $pembaca = new PembacaCabor($this->buku);
        $data = $pembaca->baca($this->cabor);
        if ($data['atlet'] === []) {
            throw new RuntimeException('Tidak ada atlet yang terbaca. Tata letak berkasnya mungkin berubah.');
        }

        $this->pisahkanItemAwal();
        $item = $this->buatItem($daftar);
        $sesi = $this->buatSesi($data['tes']);
        $nomor = (int) Athlete::query()->pluck('code')->map(fn ($k) => (int) substr($k, 1))->max();
        $jumlah = 0;

        foreach ($data['atlet'] as $a) {
            $kode = sprintf('A%02d', ++$nomor);
            $atlet = Athlete::create([
                'code' => $kode,
                'name' => $a['nama'],
                'sport' => $this->cabor,
                'gender' => $a['gender'] ?? null,
                'birth_date' => $a['lahir'] ?? null,
                'position' => $a['posisi'] ?? null,
                'height_cm' => $this->tinggi($a['tinggi'] ?? null, $kode),
                'is_active' => true,
            ]);
            $berat = $this->simpanBerat($atlet, $sesi, $a['berat'] ?? []);
            foreach ($a['hasil'] ?? [] as $tes => $perItem) {
                foreach ($perItem as $nama => $perSisi) {
                    foreach ($perSisi as $sisi => $h) {
                        $jumlah += $this->simpan($atlet, $sesi[$tes], $item[$nama], $sisi, $h, $berat[$tes] ?? null);
                    }
                }
            }
        }

        return [
            'atlet' => count($data['atlet']), 'sesi' => count($sesi), 'item' => count($item), 'hasil' => $jumlah,
            'catatan' => [...$pembaca->catatan, ...$this->catatan],
        ];
    }

    private function pisahkanItemAwal(): void
    {
        $umum = TestItem::query()->whereNull('sport')->pluck('id');
        $dipakaiLain = TestResult::query()->whereIn('test_item_id', $umum)
            ->whereHas('athlete', fn ($q) => $q->where('sport', '!=', Cabor::BAWAAN))->exists();
        if ($dipakaiLain) {
            throw new RuntimeException('Database ini memakai daftar item bersama untuk beberapa cabor (data contoh). Pakai database data asli.');
        }

        TestItem::query()->whereIn('id', $umum)->update(['sport' => Cabor::BAWAAN]);
        // Item contoh cabor ini diganti item dari berkasnya; dinonaktifkan supaya seeder tidak membuatnya lagi.
        TestItem::query()->where('sport', $this->cabor)->update(['is_active' => false]);
    }

    /**
     * @param  list<array<int, mixed>>  $daftar
     * @return array<string, TestItem>
     */
    private function buatItem(array $daftar): array
    {
        $urut = (int) TestItem::query()->max('order');
        $item = [];
        foreach ($daftar as $i => $b) {
            $item[$b[1]] = TestItem::create([
                'biomotor' => $b[0], 'sport' => $this->cabor, 'position' => $b[7] ?? null, 'name' => $b[1], 'unit' => $b[2],
                'calc_type' => $b[3], 'is_bilateral' => $b[3]->isBilateral(), 'higher_is_better' => $b[4],
                'target_l' => $b[5], 'target_p' => $b[6], 'is_active' => true, 'order' => $urut + $i + 1,
            ]);
        }

        return $item;
    }

    /**
     * @param  int|list<string>  $tes
     * @return list<TestSession>
     */
    private function buatSesi(int|array $tes): array
    {
        $tanda = is_int($tes) ? SesiTes::TANDA : '';
        $tanggal = is_int($tes) ? array_slice(self::PERKIRAAN, -$tes) : $tes;

        return array_map(function (int $i) use ($tanggal, $tanda) {
            $sesi = new TestSession(['test_date' => $tanggal[$i], 'label' => 'Tes '.($i + 1).$tanda]);
            $sesi->sport = $this->cabor;
            $sesi->save();

            return $sesi;
        }, array_keys($tanggal));
    }

    private function tinggi(?float $cm, string $kode): ?int
    {
        if ($cm === null || $this->wajar(round($cm), Anthropometric::BATAS_TINGGI)) {
            return $cm === null ? null : (int) round($cm);
        }
        $this->catatan[] = "Tinggi {$kode} di luar batas wajar (".implode(' sampai ', Anthropometric::BATAS_TINGGI).' cm), dikosongkan.';

        return null;
    }

    /** @param  array{int, int}  $batas */
    private function wajar(float $angka, array $batas): bool
    {
        return $angka >= $batas[0] && $angka <= $batas[1];
    }

    /**
     * @param  list<TestSession>  $sesi
     * @param  array<int, ?float>  $berat
     * @return array<int, float>
     */
    private function simpanBerat(Athlete $atlet, array $sesi, array $berat): array
    {
        $tersimpan = [];
        foreach (array_filter($berat) as $tes => $kg) {
            if ($atlet->height_cm === null) {
                $this->catatan[] = "Berat {$atlet->code} tidak disimpan karena tinggi badannya tidak ada.";

                continue;
            }
            if (! $this->wajar(round($kg, 1), Anthropometric::BATAS_BERAT)) {
                $this->catatan[] = "Berat {$atlet->code} di luar batas wajar (".implode(' sampai ', Anthropometric::BATAS_BERAT).' kg), tidak disimpan.';

                continue;
            }
            Anthropometric::create([
                'test_session_id' => $sesi[$tes]->id, 'athlete_id' => $atlet->id,
                'height_cm' => $atlet->height_cm, 'weight_kg' => round($kg, 1),
            ]);
            $tersimpan[$tes] = round($kg, 1);
        }

        return $tersimpan;
    }

    /** @param  array{isi: array<string, mixed>, sel: string}  $h */
    private function simpan(Athlete $atlet, TestSession $sesi, TestItem $item, string $sisi, array $h, ?float $berat): int
    {
        // Batas wajar yang sama dengan isian lewat web.
        $periksa = IsianTes::periksa($item, $h['isi']);
        if ($periksa['inputs'] === null) {
            $this->catatan[] = "{$h['sel']}: {$item->name} {$atlet->code} dilewati, {$periksa['galat']}";

            return 0;
        }
        $hitung = CalculatorFactory::for($item->calc_type)->compute($periksa['inputs'], $berat);

        TestResult::create([
            'test_session_id' => $sesi->id, 'athlete_id' => $atlet->id, 'test_item_id' => $item->id, 'side' => $sisi,
            'inputs' => $periksa['inputs'],
            'value' => $hitung['value'] === null ? null : round($hitung['value'], 2),
            'extra' => $hitung['extra'] ?: null,
        ]);

        return 1;
    }
}
