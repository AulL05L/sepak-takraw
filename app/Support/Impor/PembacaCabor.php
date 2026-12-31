<?php

namespace App\Support\Impor;

use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * Membaca berkas tes tiap cabor menjadi satu bentuk yang sama. Tiap pelatih
 * menata berkasnya sendiri, jadi yang ditulis di sini hanya letak selnya.
 *
 * Hasil: ['tes' => jumlah atau daftar tanggal, 'atlet' => daftar atlet dengan
 * 'hasil'[nomor tes][nama item][sisi] => masukan]. Sel yang bukan angka tidak
 * ditebak; alamatnya masuk catatan, tanpa nama atlet dan tanpa isi selnya.
 */
final class PembacaCabor
{
    /** @var array<string, XlsxPembacaLembar> */
    private array $lembar = [];

    /** @var list<string> */
    public array $catatan = [];

    private int $nol = 0;

    /** @var array<string, string> judul lembar yang berupa nama atlet => sebutan netral untuk catatan */
    private array $samaran = [];

    public function __construct(private XlsxPembaca $buku) {}

    /** @return array{tes: int|list<string>, atlet: list<array<string, mixed>>} */
    public function baca(string $cabor): array
    {
        $hasil = match ($cabor) {
            'bulu_tangkis' => $this->buluTangkis(),
            'voli_pasir' => $this->voliPasir(),
            'karate' => $this->karate(),
            'taekwondo' => $this->taekwondo(),
            'panahan' => $this->panahan(),
            'gulat' => $this->gulat(),
            'wushu' => $this->wushu(),
            'tarung_derajat' => $this->tarungDerajat(),
            'pencak_silat' => $this->pencakSilat(),
            default => throw new RuntimeException("Belum ada pembaca berkas untuk cabor \"{$cabor}\"."),
        };

        if ($this->nol > 0) {
            $this->catatan[] = "{$this->nol} sel berisi 0 dianggap tidak dites, bukan hasil nol.";
        }

        return $hasil;
    }

    /** Satu lembar per atlet; tiap tes satu blok berjudul "Flexibility" di kolom B. */
    private function buluTangkis(): array
    {
        $item = ['Sit and reach', 'Sprint 20 m', 'Court agility', 'Push up 1 menit', 'Sit up 2 menit',
            'Standing broad jump', 'Medicine ball throw', 'RAST', 'Multi-stage fitness test'];
        $bulan = [1 => 0, 4 => 1, 10 => 2];
        $atlet = [];

        foreach ($this->buku->namaLembar() as $n => $lembar) {
            // Judul lembarnya nama atlet, jadi catatan hanya menyebut nomor lembarnya.
            $this->samaran[$lembar] = 'lembar '.($n + 1);
            $a = null;
            for ($r = 9; $r <= 70; $r++) {
                if ($this->isi($lembar, "B{$r}") !== 'Flexibility' || ! is_string($this->isi($lembar, 'D'.($r - 8)))) {
                    continue;
                }
                $tes = $bulan[$this->tanggal($lembar, 'G'.($r - 6))?->month] ?? null;
                if ($tes === null) {
                    $this->catatan[] = $this->sebut($lembar).': tanggal tes di baris '.($r - 6).' tidak dikenali, blok dilewati.';

                    continue;
                }
                $a ??= ['nama' => trim($this->isi($lembar, 'D'.($r - 8))), 'gender' => null, 'lahir' => null, 'tinggi' => null];
                // Target putra dan putri berbeda, jadi target di lembar atlet menunjukkan kelompoknya.
                $a['gender'] ??= ['27' => 'L', '38' => 'P'][(string) $this->isi($lembar, "F{$r}")] ?? null;
                // Blok tes yang profilnya kosong tidak menghapus isi blok sebelumnya.
                $a['lahir'] = $this->tanggal($lembar, 'D'.($r - 6)) ?? $a['lahir'];
                $a['tinggi'] = $this->angka($lembar, 'D'.($r - 5)) ?? $a['tinggi'];
                $a['berat'][$tes] = $this->angka($lembar, 'D'.($r - 4));
                foreach ($item as $i => $nama) {
                    $this->tunggal($a, $tes, $nama, '', $lembar, 'D'.($r + $i));
                }
            }
            if ($a !== null) {
                if ($a['gender'] === null) {
                    $this->catatan[] = $this->sebut($lembar).': target kelenturan bukan 27 (putra) atau 38 (putri), putra/putri dikosongkan.';
                }
                $atlet[] = $a;
            }
        }

        return ['tes' => ['2026-01-30', '2026-04-14', '2026-10-09'], 'atlet' => $atlet];
    }

    private function voliPasir(): array
    {
        $l = 'Hasil Tes';
        $kolom = ['G' => 'Sit and reach', 'H' => 'Sprint 20 m', 'I' => 'Shuttle run 4 × 5 m', 'J' => 'Vertical jump', 'K' => 'Medicine ball throw',
            'L' => 'Push up', 'M' => 'Sit up', 'N' => 'Squat', 'O' => 'Plank', 'V' => 'RAST peak power'];
        $atlet = [];
        foreach ($this->baris($l, 'A', 4) as $r) {
            $a = $this->profil($l, $r, nama: 'A', gender: 'B', lahir: 'C', tinggi: 'D');
            $a['berat'][0] = $this->angka($l, "E{$r}");
            foreach ($kolom as $k => $item) {
                $this->tunggal($a, 0, $item, '', $l, $k.$r);
            }
            $this->bleep($a, 0, 'Bleep test', $l, "W{$r}", "X{$r}");
            $atlet[] = $a;
        }

        return ['tes' => 1, 'atlet' => $atlet];
    }

    /** Empat baris per atlet: tes 1, 2, 3, lalu target. Angka nol di kartu karate adalah hasil nyata. */
    private function karate(): array
    {
        $sama = ['H' => ['V-sit and reach', ''], 'I' => ['Sprint 30 m', ''], 'L' => ['Push up 1 menit', ''], 'M' => ['Sit up 2 menit', ''],
            'N' => ['Single leg pistol squat 1 menit', 'kanan'], 'O' => ['Single leg pistol squat 1 menit', 'kiri']];
        $lembar = [
            'Kata' => [$sama + ['J' => ['T Test', ''], 'K' => ['Plank 8 level', ''], 'P' => ['Vertical jump', ''], 'Q' => ['Medicine ball throw', ''],
                'R' => ['Standing stork blind', 'kanan'], 'S' => ['Standing stork blind', 'kiri'], 'T' => ['RAST (kata)', '']], 'U', 'V'],
            'Kumite' => [$sama + ['J' => ['Y-Shape Test', ''], 'K' => ['Plank 6 menit', ''], 'P' => ['Medicine ball throw', ''],
                'Q' => ['3 hop jump', 'kanan'], 'R' => ['3 hop jump', 'kiri'], 'S' => ['RAST (kumite)', '']], 'T', 'U'],
        ];
        $atlet = [];
        foreach ($lembar as $l => [$kolom, $level, $shuttle]) {
            for ($r = 4; is_string($this->isi($l, "A{$r}")); $r += 4) {
                $a = $this->profil($l, $r, nama: 'A', gender: 'B', lahir: 'D', tinggi: 'E') + ['posisi' => strtolower($l)];
                for ($t = 0; $t < 3; $t++) {
                    foreach ($kolom as $k => [$item, $sisi]) {
                        $this->tunggal($a, $t, $item, $sisi, $l, $k.($r + $t), nolSah: true);
                    }
                    $this->bleep($a, $t, 'Bleep test', $l, $level.($r + $t), $shuttle.($r + $t));
                }
                $this->beratTesTerakhir($a, $this->angka($l, "F{$r}"));
                $atlet[] = $a;
            }
        }

        return ['tes' => 3, 'atlet' => $atlet];
    }

    private function taekwondo(): array
    {
        $l = 'Sheet1';
        $kolom = [
            ['Sprint 60 m', '', ['D', 'F', 'H', 'J'], 1], ['3 hop kanan', '', ['L', 'P', 'T', 'X'], 0.01], ['3 hop kiri', '', ['N', 'R', 'V', 'Z'], 0.01],
            ['Maximal aerobic speed (MAS)', '', ['AB', 'AD', 'AF'], 1], ['Push up', '', ['AH', 'AJ', 'AL', 'AN'], 1], ['Sit up', '', ['AP', 'AR', 'AT', 'AV'], 1],
            ['Single leg squat', 'kanan', ['AX', 'BB', 'BF', 'BJ'], 1], ['Single leg squat', 'kiri', ['AZ', 'BD', 'BH', 'BL'], 1],
        ];
        $atlet = [];
        foreach ($this->baris($l, 'B', 3) as $r) {
            // Persen sprint dihitung berkas terhadap 9 m/detik (putra) atau 7,5 (putri).
            [$waktu, $persen] = [$this->isi($l, "D{$r}"), $this->isi($l, "E{$r}")];
            $acuan = is_float($waktu) && is_float($persen) && $waktu > 0 && $persen > 0 ? round(60 / $waktu / $persen, 1) : null;
            $a = ['nama' => trim($this->isi($l, "B{$r}")), 'gender' => [90 => 'L', 75 => 'P'][(int) round(($acuan ?? 0) * 10)] ?? null];
            foreach ($kolom as [$item, $sisi, $perTes, $kali]) {
                foreach ($perTes as $t => $k) {
                    $this->tunggal($a, $t, $item, $sisi, $l, $k.$r, $kali);
                }
            }
            $atlet[] = $a;
        }

        return ['tes' => 4, 'atlet' => $atlet];
    }

    /** Delapan baris per atlet, satu baris per item. Semua kotak tes 1 terisi, jadi nol adalah hasil nyata. */
    private function panahan(): array
    {
        $l = 'Hasil Tes Fisik';
        $item = [['Sit up 2 menit', ''], ['Push up 1 menit', ''], ['Wall squat', ''], ['8 stages plank', ''],
            ['Pull dynamometer', 'kanan'], ['Pull dynamometer', 'kiri'], ['Sit and reach', ''], ['Balke test', '']];
        $atlet = [];
        for ($r = 9; is_string($this->isi($l, "B{$r}")); $r += 8) {
            $kategori = strtolower((string) $this->isi($l, "C{$r}"));
            $a = [
                'nama' => trim($this->isi($l, "B{$r}")),
                // Dari target di barisnya sendiri: dinamometer 55 kg putra, 40 kg putri.
                'gender' => ['55' => 'L', '40' => 'P'][(string) $this->isi($l, 'G'.($r + 4))] ?? null,
                'posisi' => match (true) {
                    str_contains($kategori, 'compound') => 'compound',
                    str_contains($kategori, 'recurve') => 'recurve',
                    default => null,
                },
            ];
            foreach ($item as $i => [$nama, $sisi]) {
                foreach (['H', 'I'] as $t => $k) {
                    $this->tunggal($a, $t, $nama, $sisi, $l, $k.($r + $i), nolSah: true);
                }
            }
            $atlet[] = $a;
        }

        return ['tes' => 2, 'atlet' => $atlet];
    }

    private function gulat(): array
    {
        $l = 'Sheet1';
        $kolom = [
            ['Sit and reach', '', ['M', 'N', 'O', 'P']], ['Sprint 20 m', '', ['Q', 'R', 'S', 'T']], ['Shocken (lempar bola medis)', '', ['U', 'V', 'W', 'X']],
            ['3 hop', 'kanan', ['Y', 'AA', 'AC', 'AE']], ['3 hop', 'kiri', ['Z', 'AB', 'AD', 'AF']], ['Shuttle run', '', ['AG', 'AH', 'AI', 'AJ']],
            ['Push up', '', ['AK', 'AL', 'AM', 'AN']], ['Sit up', '', ['AO', 'AP', 'AQ', 'AR']], ['Pull up', '', ['AS', 'AT', 'AU', 'AV']],
            ['Core stability 12 level', '', ['AW', 'AX', 'AY', 'AZ']],
        ];
        $atlet = [];
        foreach ($this->baris($l, 'E', 8) as $r) {
            $a = $this->profil($l, $r, nama: 'E', gender: 'I', lahir: 'G', tinggi: 'L');
            foreach ($kolom as [$item, $sisi, $perTes]) {
                foreach ($perTes as $t => $k) {
                    $this->tunggal($a, $t, $item, $sisi, $l, $k.$r);
                }
            }
            foreach ([['BA', 'BB'], ['BC', 'BD'], ['BE', 'BF'], ['BG', 'BH']] as $t => [$level, $shuttle]) {
                $this->bleep($a, $t, 'Bleep test', $l, $level.$r, $shuttle.$r);
            }
            $this->beratTesTerakhir($a, $this->angka($l, "K{$r}"));
            $atlet[] = $a;
        }

        return ['tes' => 4, 'atlet' => $atlet];
    }

    private function wushu(): array
    {
        $l = 'DATA BASE (2)';
        $kolom = ['Aerobic' => ['G', 'H'], 'Speed' => ['L', 'M'], 'Agility' => ['Q', 'R'], 'Core stability' => ['V', 'W'], 'Power lengan' => ['AA', 'AB'],
            'Power tungkai' => ['AF', 'AG'], 'Daya tahan otot lengan' => ['AK', 'AL'], 'Daya tahan otot perut' => ['AP', 'AQ'],
            'Daya tahan otot tungkai' => ['AU', 'AV'], 'Flexibility' => ['AZ', 'BA'], 'Power endurance lengan' => ['BE', 'BF'], 'Power endurance tungkai' => ['BH', 'BI']];
        $atlet = [];
        foreach ($this->baris($l, 'B', 7) as $r) {
            // Kolom cedera di berkas ini sengaja tidak dibaca: itu data kesehatan.
            $a = ['nama' => trim($this->isi($l, "B{$r}")), 'tinggi' => $this->angka($l, "C{$r}")];
            foreach ($kolom as $item => $perTes) {
                foreach ($perTes as $t => $k) {
                    $this->tunggal($a, $t, $item, '', $l, $k.$r);
                }
            }
            $this->beratTesTerakhir($a, $this->angka($l, "D{$r}"));
            $atlet[] = $a;
        }

        return ['tes' => 2, 'atlet' => $atlet];
    }

    private function tarungDerajat(): array
    {
        $kolom = ['B' => ['Sit and reach', ''], 'C' => ['Core stability 12 level', ''], 'D' => ['Push up', ''], 'E' => ['Sit up', ''],
            'F' => ['One leg squat', 'kanan'], 'G' => ['One leg squat', 'kiri'], 'I' => ['Single leg triple hop', 'kanan'], 'J' => ['Single leg triple hop', 'kiri'],
            'L' => ['Medicine ball chest throw', ''], 'M' => ['Sprint 20 m', ''], 'N' => ['Shuttle run', '']];
        $atlet = [];
        foreach ([['test 1', 4], ['Test 2', 5], ['test 3 ', 6]] as $t => [$l, $awal]) {
            foreach ($this->baris($l, 'A', $awal) as $r) {
                $nama = trim($this->isi($l, "A{$r}"));
                $a = $atlet[mb_strtolower($nama)] ?? ['nama' => $nama];
                if (is_string($this->isi($l, "B{$r}"))) {
                    $this->catatan[] = "{$l} B{$r}: atlet ini belum ikut tes, barisnya dilewati.";
                } else {
                    foreach ($kolom as $k => [$item, $sisi]) {
                        $this->tunggal($a, $t, $item, $sisi, $l, $k.$r);
                    }
                    $this->bleep($a, $t, 'Multi-stage fitness test', $l, "O{$r}", "P{$r}");
                }
                $atlet[mb_strtolower($nama)] = $a;
            }
        }

        return ['tes' => 3, 'atlet' => array_values($atlet)];
    }

    private function pencakSilat(): array
    {
        $l = 'test 123';
        $kolom = [
            ['Sprint 20 m', '', ['C', 'D', 'E'], 1], ['T Test', '', ['F', 'G', 'H'], 1], ['Sit and reach', '', ['I', 'J', 'K'], 1], ['Push up 1 menit', '', ['L', 'M', 'N'], 1],
            ['Sit up 1 menit', '', ['O', 'P', 'Q'], 1], ['Pull up 1 menit', '', ['R', 'S', 'T'], 1], ['3 hop jump', 'kanan', ['U', 'W', 'Y'], 0.01],
            ['3 hop jump', 'kiri', ['V', 'X', 'Z'], 0.01], ['Medicine ball throw', '', ['AA', 'AB', 'AC'], 1], ['Core stability 12 level', '', ['AD', 'AE', 'AF'], 1],
        ];
        $rast = [['AG', 'AH', 'AI', 'AJ', 'AK', 'AL'], ['AM', 'AN', 'AO', 'AP', 'AQ', 'AR'], ['AS', 'AT', 'AU', 'AV', 'AW', 'AX']];
        $atlet = [];
        foreach ($this->baris($l, 'B', 5) as $r) {
            $a = ['nama' => trim($this->isi($l, "B{$r}"))];
            foreach ($kolom as [$item, $sisi, $perTes, $kali]) {
                foreach ($perTes as $t => $k) {
                    $this->tunggal($a, $t, $item, $sisi, $l, $k.$r, $kali);
                }
            }
            foreach ([['AY', 'AZ'], ['BA', 'BB'], ['BC', 'BD']] as $t => [$level, $shuttle]) {
                $this->bleep($a, $t, 'Bleep test', $l, $level.$r, $shuttle.$r);
            }
            foreach ($rast as $t => $enam) {
                // Atlet tanpa satu pun hasil pada tes itu tidak ikut; waktu RAST-nya salinan tes berikutnya.
                if (! isset($a['hasil'][$t])) {
                    continue;
                }
                $waktu = array_map(fn ($k) => $this->angka($l, $k.$r), $enam);
                if (! in_array(null, $waktu, true)) {
                    $a['hasil'][$t]['RAST 6 × 35 m'][''] = ['isi' => ['times' => array_map(strval(...), $waktu)], 'sel' => "{$l} {$enam[0]}{$r}"];
                }
            }
            $atlet[] = $a;
        }

        return ['tes' => 3, 'atlet' => $atlet];
    }

    /** @return list<int> baris bernama, sampai baris kosong pertama; baris rata-rata bukan atlet */
    private function baris(string $lembar, string $kolom, int $awal): array
    {
        $baris = [];
        for ($r = $awal; is_string($this->isi($lembar, $kolom.$r)) && trim($this->isi($lembar, $kolom.$r)) !== ''; $r++) {
            if (preg_match('/^(average|rata)/i', trim($this->isi($lembar, $kolom.$r))) !== 1) {
                $baris[] = $r;
            }
        }

        return $baris;
    }

    /** @return array<string, mixed> */
    private function profil(string $lembar, int $r, string $nama, string $gender, string $lahir, string $tinggi): array
    {
        return [
            'nama' => trim((string) $this->isi($lembar, $nama.$r)),
            'gender' => ['L' => 'L', 'P' => 'P', 'LAKI-LAKI' => 'L', 'PEREMPUAN' => 'P'][strtoupper(trim((string) $this->isi($lembar, $gender.$r)))] ?? null,
            'lahir' => $this->tanggal($lembar, $lahir.$r),
            'tinggi' => $this->angka($lembar, $tinggi.$r),
        ];
    }

    /** @param  array<string, mixed>  $a */
    private function tunggal(array &$a, int $tes, string $item, string $sisi, string $lembar, string $ref, float $kali = 1, bool $nolSah = false): void
    {
        $nilai = $this->angka($lembar, $ref);
        if ($nilai === 0.0 && ! $nolSah) {
            $this->nol++;

            return;
        }
        if ($nilai !== null) {
            $a['hasil'][$tes][$item][$sisi] = ['isi' => ['value' => (string) round($nilai * $kali, 2)], 'sel' => $this->sebut($lembar).' '.$ref];
        }
    }

    /** @param  array<string, mixed>  $a */
    private function bleep(array &$a, int $tes, string $item, string $lembar, string $level, string $shuttle): void
    {
        [$l, $s] = [$this->angka($lembar, $level), $this->angka($lembar, $shuttle)];
        if ($l === null || $s === null || $l === 0.0) {
            $this->nol += $l === 0.0 ? 1 : 0;

            return;
        }
        $a['hasil'][$tes][$item][''] = ['isi' => ['level' => (string) $l, 'shuttle' => (string) $s], 'sel' => $this->sebut($lembar).' '.$level];
    }

    /** Berkas ini hanya punya satu berat badan per atlet; ditaruh di tes terakhir yang ia ikuti. */
    private function beratTesTerakhir(array &$a, ?float $berat): void
    {
        if ($berat !== null && ($a['hasil'] ?? []) !== []) {
            $a['berat'][max(array_keys($a['hasil']))] = $berat;
        }
    }

    /** Sebutan lembar untuk catatan dan alamat sel; tidak pernah memuat nama atlet. */
    private function sebut(string $lembar): string
    {
        return $this->samaran[$lembar] ?? trim($lembar);
    }

    private function isi(string $lembar, string $ref): float|string|null
    {
        $this->lembar[$lembar] ??= $this->buku->lembar($lembar);

        return $this->lembar[$lembar]->nilai($ref);
    }

    /** Angka satu sel; "7,80" dan "171 CM" ikut terbaca. */
    private function angka(string $lembar, string $ref): ?float
    {
        $isi = $this->isi($lembar, $ref);
        if (! is_string($isi)) {
            return $isi;
        }
        if (preg_match('/^(\d+(?:[.,]\d+)?)\s*(?:cm|kg)?$/i', trim($isi), $m) === 1) {
            return (float) str_replace(',', '.', $m[1]);
        }
        $this->catatan[] = $this->sebut($lembar)." {$ref}: berisi teks, bukan angka, dilewati.";

        return null;
    }

    private function tanggal(string $lembar, string $ref): ?Carbon
    {
        $isi = $this->isi($lembar, $ref);
        if (is_float($isi) && $isi > 1) {
            return Carbon::create(1899, 12, 30)->addDays((int) $isi);
        }
        if ($isi !== null) {
            $this->catatan[] = $this->sebut($lembar)." {$ref}: tanggal tidak terbaca, dikosongkan.";
        }

        return null;
    }
}
