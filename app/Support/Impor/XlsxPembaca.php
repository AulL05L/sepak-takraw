<?php

namespace App\Support\Impor;

use RuntimeException;
use SimpleXMLElement;
use ZipArchive;

/**
 * Pembaca berkas .xlsx seperlunya, untuk impor data klien.
 *
 * Yang dibaca hanya isi sel (nilai tersimpan dan teks rumusnya). Gaya, gambar,
 * dan sel gabungan diabaikan, jadi tidak perlu pustaka spreadsheet tambahan.
 * Pasangannya untuk menulis adalah App\Support\Laporan\XlsxBuku.
 */
class XlsxPembaca
{
    private const NS_RELASI = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    /**
     * @param  array<string, string>  $berkasLembar  nama lembar => jalur di dalam zip
     * @param  list<string>  $teks
     */
    private function __construct(private ZipArchive $zip, private array $berkasLembar, private array $teks) {}

    public static function buka(string $jalur): self
    {
        $zip = new ZipArchive;

        if (! is_file($jalur) || $zip->open($jalur, ZipArchive::RDONLY) !== true || $zip->locateName('xl/workbook.xml') === false) {
            throw new RuntimeException('Berkas tidak ditemukan atau bukan berkas Excel (.xlsx).');
        }

        $tujuan = [];
        foreach (self::xml($zip, 'xl/_rels/workbook.xml.rels')->Relationship as $relasi) {
            $target = (string) $relasi['Target'];
            $tujuan[(string) $relasi['Id']] = str_starts_with($target, '/') ? ltrim($target, '/') : 'xl/'.$target;
        }

        $lembar = [];
        foreach (self::xml($zip, 'xl/workbook.xml')->sheets->sheet as $s) {
            $lembar[(string) $s['name']] = $tujuan[(string) $s->attributes(self::NS_RELASI)['id']] ?? '';
        }

        $teks = [];
        if ($zip->locateName('xl/sharedStrings.xml') !== false) {
            foreach (self::xml($zip, 'xl/sharedStrings.xml')->si as $si) {
                $teks[] = self::teksDari($si);
            }
        }

        return new self($zip, $lembar, $teks);
    }

    /** @return list<string> */
    public function namaLembar(): array
    {
        return array_map(strval(...), array_keys($this->berkasLembar));
    }

    public function lembar(string $nama): XlsxPembacaLembar
    {
        if (! isset($this->berkasLembar[$nama])) {
            throw new RuntimeException("Lembar \"{$nama}\" tidak ada di berkas ini.");
        }

        $nilai = [];
        $rumus = [];

        foreach (self::xml($this->zip, $this->berkasLembar[$nama])->sheetData->row as $baris) {
            foreach ($baris->c as $sel) {
                $ref = (string) $sel['r'];

                if ((string) $sel->f !== '') {
                    $rumus[$ref] = (string) $sel->f;
                }

                $isi = match ((string) $sel['t']) {
                    's' => $this->teks[(int) $sel->v] ?? null,
                    'inlineStr' => self::teksDari($sel->is),
                    'str' => (string) $sel->v,
                    // Galat Excel (#NAME?, #DIV/0!) bukan data.
                    'e' => null,
                    default => isset($sel->v) && is_numeric((string) $sel->v) ? (float) $sel->v : null,
                };

                if ($isi !== null && $isi !== '') {
                    $nilai[$ref] = $isi;
                }
            }
        }

        return new XlsxPembacaLembar($nilai, $rumus);
    }

    /** Teks sel; teks berformat campuran terpotong dalam beberapa bagian (r). */
    private static function teksDari(SimpleXMLElement $si): string
    {
        $teks = (string) $si->t;

        foreach ($si->r as $bagian) {
            $teks .= (string) $bagian->t;
        }

        return $teks;
    }

    private static function xml(ZipArchive $zip, string $nama): SimpleXMLElement
    {
        $isi = $zip->getFromName($nama);
        $xml = $isi === false ? false : simplexml_load_string($isi, SimpleXMLElement::class, LIBXML_NONET);

        if ($xml === false) {
            throw new RuntimeException("Bagian {$nama} di berkas Excel tidak terbaca.");
        }

        return $xml;
    }
}
