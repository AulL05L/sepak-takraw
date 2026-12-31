<?php

namespace App\Support\Laporan;

use App\Models\Athlete;
use App\Models\TestItem;
use App\Models\TestSession;
use App\Support\Benchmark\Persentase;
use App\Support\Cabor\Cabor;
use App\Support\Tests\SesiTes;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Excel hasil tes untuk cabor yang daftar tesnya berbeda dari workbook sepak
 * takraw (ExcelBiomotor). Kolomnya mengikuti item cabor itu sendiri: target,
 * hasil tiap tes, lalu persen dari target pada tes terakhir yang ada hasilnya.
 *
 * Item tanpa target hanya memuat hasilnya. Persen ditulis sebagai rumus.
 */
final class ExcelCabor
{
    private const LEMBAR = 'Hasil Tes';

    private const AWAL = 4;

    private const TES = 4;

    private const KEPALA = ['tebal' => true, 'rata' => 'center', 'bungkus' => true, 'garis' => true];

    private const SEL = ['rata' => 'center', 'garis' => true];

    private const PERSEN = ['rata' => 'center', 'garis' => true, 'format' => '0%'];

    /** @var Collection<int, Athlete> */
    private Collection $atlet;

    /** @var list<TestSession> */
    private array $sesi;

    /** @var Collection<int, TestItem> */
    private Collection $item;

    /** @var array<int, array<int, array<string, float>>> atlet => sesi => "item|sisi" => nilai */
    private array $nilai = [];

    /** Workbook takraw hanya cocok untuk cabor yang punya tes 1RM di daftarnya. */
    public static function cocok(?string $cabor): bool
    {
        return ! TestItem::adaSatuRm($cabor);
    }

    public function buat(): XlsxBuku
    {
        $this->muat();
        $buku = new XlsxBuku;
        $kolomPersen = $this->lembarHasil($buku->lembar(self::LEMBAR));
        if ($kolomPersen !== [] && $this->atlet->isNotEmpty()) {
            $this->lembarGrafik($buku, $kolomPersen);
        }

        return $buku;
    }

    private function muat(): void
    {
        $this->atlet = Cabor::terapkan(Athlete::query())->where('is_active', true)->orderBy('code')->get();
        $this->sesi = Cabor::terapkan(TestSession::query())->orderByDesc('test_date')->orderByDesc('id')->limit(self::TES)->get()->reverse()->values()->all();
        $this->item = TestItem::query()->active()->untukCabor(Cabor::aktif())->get();

        foreach (DB::table('test_results')
            ->whereIn('test_session_id', array_map(fn ($s) => $s->id, $this->sesi))
            ->whereIn('athlete_id', $this->atlet->modelKeys())
            ->whereNotNull('value')
            ->get(['athlete_id', 'test_session_id', 'test_item_id', 'side', 'value']) as $r) {
            $this->nilai[$r->athlete_id][$r->test_session_id][$r->test_item_id.'|'.$r->side] = (float) $r->value;
        }
    }

    /** @return array<string, list<string>> biomotor => kolom persen */
    private function lembarHasil(XlsxLembar $l): array
    {
        $akhir = self::AWAL + max(1, $this->atlet->count()) - 1;
        foreach (['A' => ['No', 5], 'B' => ['Nama', 26], 'C' => ['L/P', 6], 'D' => ['Nomor / posisi', 14]] as $k => [$judul, $lebar]) {
            $l->gabung("{$k}1:{$k}3", $judul, self::KEPALA)->lebar($k, $lebar);
        }
        foreach ($this->atlet as $i => $a) {
            $r = self::AWAL + $i;
            $l->isi("A{$r}", $i + 1, self::SEL)->isi("B{$r}", $a->label, ['garis' => true])
                ->isi("C{$r}", $a->gender ?? '', self::SEL)->isi("D{$r}", $a->position ? ucfirst($a->position) : '', self::SEL);
        }

        $persen = [];
        $k = 5;
        $n = count($this->sesi);
        foreach ($this->item as $i) {
            $bertarget = $i->target_l !== null || $i->target_p !== null;
            foreach ($i->isBilateral() ? ['kanan', 'kiri'] : [''] as $sisi) {
                $lebar = $n + ($bertarget ? 2 : 0);
                if ($lebar === 0) {
                    continue;
                }
                $ujung = XlsxBuku::kolom($k + $lebar - 1);
                $awal = XlsxBuku::kolom($k);
                $l->gabung("{$awal}1:{$ujung}1", $i->biomotor, self::KEPALA)
                    ->gabung("{$awal}2:{$ujung}2", trim("{$i->name} {$sisi}")." ({$i->unit})", self::KEPALA);

                $kolomTarget = $bertarget ? XlsxBuku::kolom($k++) : null;
                if ($kolomTarget !== null) {
                    $l->isi($kolomTarget.'3', 'Target', self::KEPALA);
                }
                $kolomTes = [];
                foreach ($this->sesi as $s) {
                    $kolomTes[$s->id] = XlsxBuku::kolom($k++);
                    $l->isi($kolomTes[$s->id].'3', SesiTes::sebut($s), self::KEPALA)->lebar($kolomTes[$s->id], 11);
                }
                $kolomPersen = $bertarget ? XlsxBuku::kolom($k++) : null;
                if ($kolomPersen !== null) {
                    $l->isi($kolomPersen.'3', '% target (tes terakhir)', self::KEPALA)->lebar($kolomPersen, 12);
                    $persen[$i->biomotor][] = $kolomPersen;
                }

                foreach ($this->atlet as $b => $a) {
                    $r = self::AWAL + $b;
                    $target = Persentase::benchmark($i, $a->gender);
                    $terakhir = null;
                    foreach ($this->sesi as $s) {
                        $v = $this->nilai[$a->id][$s->id][$i->id.'|'.$sisi] ?? null;
                        $l->isi($kolomTes[$s->id].$r, $v ?? '', self::SEL);
                        $terakhir = $v === null ? $terakhir : [$kolomTes[$s->id].$r, $v];
                    }
                    if ($kolomTarget === null) {
                        continue;
                    }
                    $l->isi($kolomTarget.$r, $target ?? '', ['isi' => 'FFFFFF00'] + self::SEL);
                    $p = $terakhir === null ? null : Persentase::banding($terakhir[1], $target, $i->higher_is_better);
                    $p === null
                        ? $l->isi($kolomPersen.$r, '', self::PERSEN)
                        : $l->rumus($kolomPersen.$r, $i->higher_is_better ? "{$terakhir[0]}/{$kolomTarget}{$r}" : "{$kolomTarget}{$r}/{$terakhir[0]}", self::PERSEN, $p / 100);
                }
                if ($kolomPersen !== null) {
                    $l->skalaWarna("{$kolomPersen}".self::AWAL.":{$kolomPersen}{$akhir}", titik: ExcelBiomotor::TITIK_PERSEN);
                }
            }
        }
        $l->tinggi(2, 32)->tinggi(3, 45)->bekukan('E'.self::AWAL);

        return $persen;
    }

    /** @param  array<string, list<string>>  $kolomPersen */
    private function lembarGrafik(XlsxBuku $buku, array $kolomPersen): void
    {
        $l = $buku->lembar('Grafik Tim');
        $akhir = self::AWAL + $this->atlet->count() - 1;
        $l->isi('A1', 'Rata-rata tim per komponen, dari tes terakhir tiap atlet', ['tebal' => true, 'ukuran' => 14])
            ->isi('A3', 'Komponen', self::KEPALA)->isi('B3', '% target', self::KEPALA)->isi('C3', 'Target', self::KEPALA)->lebar('A', 26);
        $r = 4;
        foreach ($kolomPersen as $komponen => $kolom) {
            $isi = [];
            foreach ($kolom as $k) {
                for ($b = self::AWAL; $b <= $akhir; $b++) {
                    $v = $buku->nilaiSel(self::LEMBAR, $k.$b);
                    $isi = is_numeric($v) ? [...$isi, (float) $v] : $isi;
                }
            }
            if ($isi === []) {
                continue;
            }
            $rentang = implode(',', array_map(fn ($k) => XlsxBuku::rujuk(self::LEMBAR, $k.self::AWAL.':'.$k.$akhir), $kolom));
            $l->isi("A{$r}", $komponen, ['garis' => true])
                ->rumus("B{$r}", "AVERAGE({$rentang})", self::PERSEN, array_sum($isi) / count($isi))
                ->isi("C{$r}", 1, self::PERSEN);
            $r++;
        }
        if ($r > 4) {
            $l->grafik('E3:P24', 'kolom', 'Persen dari target per komponen', 'A4:A'.($r - 1),
                [['nama' => 'B3', 'nilai' => 'B4:B'.($r - 1), 'warna' => 'E8791A']],
                ['format' => '0%', 'label' => true, 'acuan' => ['nama' => 'C3', 'nilai' => 'C4:C'.($r - 1)]]);
        }
    }
}
