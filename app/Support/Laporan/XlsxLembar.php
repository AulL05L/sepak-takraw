<?php

namespace App\Support\Laporan;

/**
 * Satu lembar di XlsxBuku. Semua alamat memakai gaya Excel (A1, BC4).
 */
final class XlsxLembar
{
    public function __construct(private XlsxBuku $buku, private string $nama)
    {
    }

    /** Nilai biasa: angka, teks, atau null (sel kosong yang tetap bergaya). */
    public function isi(string $ref, mixed $nilai, array $gaya = []): self
    {
        $d = &$this->buku->dataLembar($this->nama);
        $d['sel'][$ref] = [$nilai, $this->buku->idGaya($gaya), 'nilai'];

        return $this;
    }

    /** Rumus Excel, dihitung Excel saat berkas dibuka. */
    public function rumus(string $ref, string $rumus, array $gaya = []): self
    {
        $d = &$this->buku->dataLembar($this->nama);
        $d['sel'][$ref] = [$rumus, $this->buku->idGaya($gaya), 'rumus'];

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

    /** @param  list<string>  $warna  tiga warna ARGB: rendah, tengah, tinggi */
    public function skalaWarna(string $rentang, array $warna = ['FFF8696B', 'FFFFEB84', 'FF63BE7B']): self
    {
        $d = &$this->buku->dataLembar($this->nama);
        $d['skala'][] = [$rentang, $warna];

        return $this;
    }

    public function bekukan(string $ref): self
    {
        $d = &$this->buku->dataLembar($this->nama);
        $d['beku'] = $ref;

        return $this;
    }
}
