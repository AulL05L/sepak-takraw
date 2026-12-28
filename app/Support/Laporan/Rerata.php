<?php

namespace App\Support\Laporan;

/**
 * Rumus rata-rata persen dengan aturan layar aplikasi: kanan dan kiri
 * dirata-rata dulu menjadi SATU item, dan item yang kosong dilewati.
 *
 * AVERAGE biasa menghitung kanan dan kiri sebagai dua item, sehingga item
 * kanan-kiri berbobot dua kali dan hasilnya berbeda dari layar.
 */
final class Rerata
{
    /** Rumus dan hasil jumlah item yang punya angka; kanan-kiri dihitung satu. */
    public static function jumlahItem(XlsxLembar $l, string $ref, array $tunggal, array $pasangan, array $gaya): void
    {
        $banyak = $tunggal === [] ? [] : ['COUNT('.implode(',', $tunggal).')'];
        foreach ($pasangan as $p) {
            $banyak[] = 'IF(COUNT('.implode(',', $p).')=0,0,1)';
        }

        $l->rumus($ref, '='.implode('+', $banyak), $gaya, count(self::nilaiItem($l, $tunggal, $pasangan)));
    }

    /**
     * @param  list<string>  $tunggal  sel item biasa
     * @param  list<list<string>>  $pasangan  sel kanan dan kiri, per item
     */
    public static function tulis(XlsxLembar $l, string $ref, array $tunggal, array $pasangan, array $gaya): void
    {
        $semua = implode(',', array_merge($tunggal, ...$pasangan));
        $jumlah = $tunggal === [] ? [] : ['SUM('.implode(',', $tunggal).')'];
        $banyak = $tunggal === [] ? [] : ['COUNT('.implode(',', $tunggal).')'];
        foreach ($pasangan as $p) {
            $sel = implode(',', $p);
            $jumlah[] = "IF(COUNT({$sel})=0,0,AVERAGE({$sel}))";
            $banyak[] = "IF(COUNT({$sel})=0,0,1)";
        }
        $rumus = '=IF(COUNT('.$semua.')=0,"",('.implode('+', $jumlah).')/('.implode('+', $banyak).'))';

        $isi = self::nilaiItem($l, $tunggal, $pasangan);
        $l->rumus($ref, $rumus, $gaya, $isi === [] ? '' : array_sum($isi) / count($isi));
    }

    /** @return list<float> satu nilai per item yang ada hasilnya */
    private static function nilaiItem(XlsxLembar $l, array $tunggal, array $pasangan): array
    {
        $angka = fn (array $sel) => array_values(array_filter(array_map($l->nilai(...), $sel), fn ($v) => is_int($v) || is_float($v)));
        $isi = $angka($tunggal);
        foreach ($pasangan as $p) {
            $sisi = $angka($p);
            if ($sisi !== []) {
                $isi[] = array_sum($sisi) / count($sisi);
            }
        }

        return $isi;
    }
}
