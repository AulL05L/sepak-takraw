<?php

namespace App\Support\Laporan;

/**
 * Satu lembar di XlsxBuku. Semua alamat memakai gaya Excel (A1, BC4).
 */
final class XlsxLembar
{
    public function __construct(private XlsxBuku $buku, private string $nama) {}

    /** Nilai biasa: angka, teks, atau null (sel kosong yang tetap bergaya). */
    public function isi(string $ref, mixed $nilai, array $gaya = []): self
    {
        $d = &$this->buku->dataLembar($this->nama);
        $d['sel'][$ref] = [$nilai, $this->buku->idGaya($gaya), 'nilai'];

        return $this;
    }

    /**
     * Rumus Excel, dihitung Excel saat berkas dibuka. $simpanan adalah hasil
     * yang ditulis di samping rumus, untuk pembaca yang tidak menghitung
     * (pratinjau di HP, Protected View). Teks kosong berarti "hasilnya kosong".
     */
    public function rumus(string $ref, string $rumus, array $gaya = [], int|float|string|null $simpanan = null): self
    {
        $d = &$this->buku->dataLembar($this->nama);
        $d['sel'][$ref] = [$rumus, $this->buku->idGaya($gaya), 'rumus', $simpanan];

        return $this;
    }

    /** Isi satu sel; untuk rumus, nilai tersimpannya. null bila sel belum diisi. */
    public function nilai(string $ref): mixed
    {
        return $this->buku->nilaiSel($this->nama, $ref);
    }

    /**
     * Grafik dari sel di lembar ini, menempati rentang sel $rentang.
     *
     * @param  'kolom'|'batang'  $jenis  kolom tegak atau batang mendatar
     * @param  list<array{nama: string, nilai: string, warna: string}>  $seri  nama = sel judul seri, nilai = rentang angka
     * @param  array{format?: string, sumbu?: string, label?: bool, acuan?: array{nama: string, nilai: string}}  $opsi  sumbu = format angka sumbu bila berbeda; acuan = garis putus-putus (target), hanya untuk kolom
     */
    public function grafik(string $rentang, string $jenis, string $judul, string $kategori, array $seri, array $opsi = []): self
    {
        $d = &$this->buku->dataLembar($this->nama);
        $d['grafik'][] = compact('rentang', 'jenis', 'judul', 'kategori', 'seri', 'opsi');

        return $this;
    }

    /** Cetak pas satu halaman A4, tanpa garis kisi. */
    public function cetakSatuHalaman(bool $mendatar = false): self
    {
        $d = &$this->buku->dataLembar($this->nama);
        $d['cetak'] = $mendatar ? 'landscape' : 'portrait';

        return $this;
    }

    /** Gabungkan sel; sel di dalamnya diberi gaya yang sama supaya garisnya utuh. */
    public function gabung(string $rentang, mixed $nilai = null, array $gaya = []): self
    {
        [$a, $b] = explode(':', $rentang);
        preg_match('/^([A-Z]+)(\d+)$/', $a, $m1);
        preg_match('/^([A-Z]+)(\d+)$/', $b, $m2);
        for ($r = (int) $m1[2]; $r <= (int) $m2[2]; $r++) {
            for ($c = XlsxBuku::indeksKolom($m1[1]); $c <= XlsxBuku::indeksKolom($m2[1]); $c++) {
                $this->isi(XlsxBuku::kolom($c).$r, null, $gaya);
            }
        }
        $this->isi($a, $nilai, $gaya);
        if ($a !== $b) {
            $d = &$this->buku->dataLembar($this->nama);
            $d['gabung'][] = $rentang;
        }

        return $this;
    }

    public function lebar(string $kolom, float $lebar): self
    {
        $d = &$this->buku->dataLembar($this->nama);
        $d['lebar'][XlsxBuku::indeksKolom($kolom)] = $lebar;

        return $this;
    }

    public function tinggi(int $baris, float $tinggi): self
    {
        $d = &$this->buku->dataLembar($this->nama);
        $d['tinggi'][$baris] = $tinggi;

        return $this;
    }

    /**
     * @param  list<string>  $warna  tiga warna ARGB: rendah, tengah, tinggi
     * @param  list<float>|null  $titik  tiga angka tetap untuk warnanya; null = terendah, tengah, dan tertinggi di rentang
     */
    public function skalaWarna(string $rentang, array $warna = ['FFF8696B', 'FFFFEB84', 'FF63BE7B'], ?array $titik = null): self
    {
        $d = &$this->buku->dataLembar($this->nama);
        $d['skala'][] = [$rentang, $warna, $titik];

        return $this;
    }

    public function bekukan(string $ref): self
    {
        $d = &$this->buku->dataLembar($this->nama);
        $d['beku'] = $ref;

        return $this;
    }
}
