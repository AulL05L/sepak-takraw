<?php

namespace App\Support\Laporan;

use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use ZipArchive;

/**
 * Penulis workbook Excel (.xlsx) bergaya, tanpa paket tambahan. Dipakai untuk
 * Excel audit tim yang meniru workbook pelatih: gaya sel, sel gabungan, rumus
 * yang dihitung Excel sendiri, lebar kolom, tinggi baris, bekukan panel, skala
 * warna (conditional formatting), dan grafik (lihat XlsxGrafik).
 *
 * Gaya ditulis sebagai array, misalnya
 * ['tebal' => true, 'isi' => 'FFFFFF00', 'format' => '0.00%', 'rata' => 'center', 'bungkus' => true, 'garis' => true],
 * lalu didaftarkan otomatis menjadi satu entri cellXfs.
 */
final class XlsxBuku
{
    /** @var array<string, array<string, mixed>> */
    private array $lembar = [];

    /** @var list<string> */
    private array $gayaKunci = ['{}'];

    /** @var list<array<string, mixed>> */
    private array $gaya = [[]];

    /** @var array<string, int> format angka kustom => id */
    private array $format = [];

    public function lembar(string $nama): XlsxLembar
    {
        $this->lembar[$nama] ??= ['sel' => [], 'gabung' => [], 'lebar' => [], 'tinggi' => [], 'skala' => [], 'beku' => null, 'grafik' => [], 'cetak' => null];

        return new XlsxLembar($this, $nama);
    }

    /** @internal */
    public function &dataLembar(string $nama): array
    {
        return $this->lembar[$nama];
    }

    /** @internal Indeks cellXfs untuk satu gaya. */
    public function idGaya(array $gaya): int
    {
        if ($gaya === []) {
            return 0;
        }
        ksort($gaya);
        $kunci = json_encode($gaya);
        $i = array_search($kunci, $this->gayaKunci, true);
        if ($i === false) {
            $this->gayaKunci[] = $kunci;
            $this->gaya[] = $gaya;
            $i = count($this->gaya) - 1;
        }

        return $i;
    }

    public function unduh(string $namaBerkas): BinaryFileResponse
    {
        $jalur = $this->simpan(tempnam(sys_get_temp_dir(), 'xlsx'));

        return response()->download($jalur, $namaBerkas, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend();
    }

    public function simpan(string $jalur): string
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('Ekstensi PHP zip dibutuhkan untuk membuat berkas Excel.');
        }

        $zip = new ZipArchive;
        $zip->open($jalur, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $nama = array_keys($this->lembar);
        $n = count($nama);

        $over = $this->tulisGrafik($zip);
        for ($i = 1; $i <= $n; $i++) {
            $over .= '<Override PartName="/xl/worksheets/sheet'.$i.'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        }
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .$over.'</Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>');

        $sheets = '';
        $rels = '';
        foreach ($nama as $i => $nm) {
            $sheets .= '<sheet name="'.self::esc($nm).'" sheetId="'.($i + 1).'" r:id="rId'.($i + 1).'"/>';
            $rels .= '<Relationship Id="rId'.($i + 1).'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet'.($i + 1).'.xml"/>';
        }
        $rels .= '<Relationship Id="rId'.($n + 1).'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';
        // fullCalcOnLoad: Excel menghitung semua rumus saat berkas dibuka.
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets>'.$sheets.'</sheets><calcPr calcId="191029" fullCalcOnLoad="1"/></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.$rels.'</Relationships>');

        $isi = [];
        foreach ($nama as $i => $nm) {
            $isi[$i] = $this->xmlLembar($this->lembar[$nm]);
        }
        // Gaya ditulis terakhir: semua sel sudah mendaftarkan gayanya.
        $zip->addFromString('xl/styles.xml', $this->xmlGaya());
        foreach ($isi as $i => $xml) {
            $zip->addFromString('xl/worksheets/sheet'.($i + 1).'.xml', $xml);
        }
        $zip->close();

        return $jalur;
    }

    /**
     * Tulis semua grafik: lembar menunjuk satu gambar (drawing), gambar menunjuk
     * grafik-grafiknya. Mengembalikan daftar jenis isinya untuk [Content_Types].
     */
    private function tulisGrafik(ZipArchive $zip): string
    {
        $over = '';
        $gambar = 0;
        $nomor = 0;
        $kepala = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $rel = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

        foreach (array_keys($this->lembar) as $i => $nama) {
            if ($this->lembar[$nama]['grafik'] === []) {
                continue;
            }
            $gambar++;
            $jangkar = '';
            $rels = '';
            foreach ($this->lembar[$nama]['grafik'] as $j => $g) {
                $nomor++;
                $zip->addFromString("xl/charts/chart{$nomor}.xml", XlsxGrafik::xml($g, $nama, fn (string $ref) => $this->nilaiSel($nama, $ref)));
                $jangkar .= XlsxGrafik::jangkar($g['rentang'], $j + 1, $g['judul']);
                $rels .= '<Relationship Id="rId'.($j + 1).'" Type="'.$rel.'/chart" Target="../charts/chart'.$nomor.'.xml"/>';
                $over .= '<Override PartName="/xl/charts/chart'.$nomor.'.xml" ContentType="application/vnd.openxmlformats-officedocument.drawingml.chart+xml"/>';
            }
            $zip->addFromString("xl/drawings/drawing{$gambar}.xml", $kepala
                .'<xdr:wsDr xmlns:xdr="http://schemas.openxmlformats.org/drawingml/2006/spreadsheetDrawing" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:r="'.$rel.'">'
                .$jangkar.'</xdr:wsDr>');
            $zip->addFromString("xl/drawings/_rels/drawing{$gambar}.xml.rels", $kepala
                .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.$rels.'</Relationships>');
            $zip->addFromString('xl/worksheets/_rels/sheet'.($i + 1).'.xml.rels', $kepala
                .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                .'<Relationship Id="rId1" Type="'.$rel.'/drawing" Target="../drawings/drawing'.$gambar.'.xml"/></Relationships>');
            $over .= '<Override PartName="/xl/drawings/drawing'.$gambar.'.xml" ContentType="application/vnd.openxmlformats-officedocument.drawing+xml"/>';
        }

        return $over;
    }

    /** @internal Nilai satu sel; untuk rumus, nilai tersimpannya. */
    public function nilaiSel(string $lembar, string $ref): mixed
    {
        $sel = $this->lembar[$lembar]['sel'][$ref] ?? null;

        return match (true) {
            $sel === null => null,
            $sel[2] === 'rumus' => $sel[3],
            default => $sel[0],
        };
    }

    /** Alamat di lembar lain untuk rumus: 'Nama Lembar'!A1. */
    public static function rujuk(string $lembar, string $alamat): string
    {
        return "'".str_replace("'", "''", $lembar)."'!".$alamat;
    }

    /** Nama lembar yang diterima Excel: tanpa []:*?/\\, paling panjang 31 huruf, dipotong di batas kata. */
    public static function namaLembar(string $nama): string
    {
        $bersih = trim(preg_replace('/\s+/u', ' ', preg_replace('/[\[\]:*?\/\\\\]/u', ' ', $nama)), " '");
        if (mb_strlen($bersih) <= 31) {
            return $bersih;
        }
        $potong = mb_substr($bersih, 0, 32);
        $spasi = mb_strrpos($potong, ' ');

        return trim($spasi ? mb_substr($potong, 0, $spasi) : mb_substr($potong, 0, 31), " '");
    }

    private static function xmlRumus(string $atribut, string $rumus, mixed $simpanan): string
    {
        $f = '<f>'.self::esc(ltrim($rumus, '=')).'</f>';

        return match (true) {
            $simpanan === null => '<c'.$atribut.'>'.$f.'</c>',
            is_int($simpanan) || is_float($simpanan) => '<c'.$atribut.'>'.$f.'<v>'.$simpanan.'</v></c>',
            default => '<c'.$atribut.' t="str">'.$f.'<v>'.self::esc((string) $simpanan).'</v></c>',
        };
    }

    private function xmlLembar(array $d): string
    {
        $baris = [];
        foreach ($d['sel'] as $ref => $sel) {
            preg_match('/^([A-Z]+)(\d+)$/', $ref, $m);
            $baris[(int) $m[2]][self::indeksKolom($m[1])] = [$ref, $sel];
        }
        ksort($baris);

        $xml = '';
        foreach ($baris as $r => $sel) {
            ksort($sel);
            $atr = isset($d['tinggi'][$r]) ? ' ht="'.$d['tinggi'][$r].'" customHeight="1"' : '';
            $xml .= '<row r="'.$r.'"'.$atr.'>';
            foreach ($sel as [$ref, $isi]) {
                [$nilai, $gaya, $jenis] = $isi;
                $s = $gaya ? ' s="'.$gaya.'"' : '';
                $xml .= match (true) {
                    $jenis === 'rumus' => self::xmlRumus(' r="'.$ref.'"'.$s, $nilai, $isi[3]),
                    $nilai === null || $nilai === '' => '<c r="'.$ref.'"'.$s.'/>',
                    is_int($nilai) || is_float($nilai) => '<c r="'.$ref.'"'.$s.'><v>'.(is_float($nilai) ? round($nilai, 6) : $nilai).'</v></c>',
                    default => '<c r="'.$ref.'"'.$s.' t="inlineStr"><is><t xml:space="preserve">'.self::esc((string) $nilai).'</t></is></c>',
                };
            }
            $xml .= '</row>';
        }

        $cols = '';
        ksort($d['lebar']);
        foreach ($d['lebar'] as $k => $w) {
            $cols .= '<col min="'.$k.'" max="'.$k.'" width="'.$w.'" customWidth="1"/>';
        }

        $kisi = $d['cetak'] === null ? '' : ' showGridLines="0"';
        $beku = $kisi === '' ? '' : '<sheetViews><sheetView'.$kisi.' workbookViewId="0"/></sheetViews>';
        if ($d['beku']) {
            preg_match('/^([A-Z]+)(\d+)$/', $d['beku'], $m);
            $x = self::indeksKolom($m[1]) - 1;
            $y = (int) $m[2] - 1;
            $beku = '<sheetViews><sheetView'.$kisi.' workbookViewId="0"><pane'.($x ? ' xSplit="'.$x.'"' : '').($y ? ' ySplit="'.$y.'"' : '')
                .' topLeftCell="'.$d['beku'].'" activePane="bottomRight" state="frozen"/></sheetView></sheetViews>';
        }

        $gabung = $d['gabung'] === [] ? '' : '<mergeCells count="'.count($d['gabung']).'">'
            .implode('', array_map(fn ($g) => '<mergeCell ref="'.$g.'"/>', $d['gabung'])).'</mergeCells>';

        $skala = '';
        foreach ($d['skala'] as $p => [$rentang, $warna, $titik]) {
            $skala .= '<conditionalFormatting sqref="'.$rentang.'"><cfRule type="colorScale" priority="'.($p + 1).'"><colorScale>'
                .($titik === null ? '<cfvo type="min"/><cfvo type="percentile" val="50"/><cfvo type="max"/>'
                    : implode('', array_map(fn ($n) => '<cfvo type="num" val="'.$n.'"/>', $titik)))
                .implode('', array_map(fn ($w) => '<color rgb="'.$w.'"/>', $warna))
                .'</colorScale></cfRule></conditionalFormatting>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .($d['cetak'] === null ? '' : '<sheetPr><pageSetUpPr fitToPage="1"/></sheetPr>')
            .$beku.'<sheetFormatPr defaultRowHeight="15"/>'.($cols ? '<cols>'.$cols.'</cols>' : '')
            .'<sheetData>'.$xml.'</sheetData>'.$gabung.$skala
            .($d['cetak'] === null ? '' : '<printOptions horizontalCentered="1"/><pageMargins left="0.4" right="0.4" top="0.5" bottom="0.5" header="0.3" footer="0.3"/>'
                .'<pageSetup paperSize="9" orientation="'.$d['cetak'].'" fitToWidth="1" fitToHeight="1"/>')
            .($d['grafik'] === [] ? '' : '<drawing r:id="rId1"/>').'</worksheet>';
    }

    private function xmlGaya(): string
    {
        $fonts = [];
        $fills = ['<fill><patternFill patternType="none"/></fill>', '<fill><patternFill patternType="gray125"/></fill>'];
        $borders = ['<border><left/><right/><top/><bottom/><diagonal/></border>',
            '<border><left style="thin"><color rgb="FF000000"/></left><right style="thin"><color rgb="FF000000"/></right>'
            .'<top style="thin"><color rgb="FF000000"/></top><bottom style="thin"><color rgb="FF000000"/></bottom><diagonal/></border>'];
        $idFont = [];
        $idFill = [];
        $xfs = [];

        foreach ($this->gaya as $g) {
            $f = sprintf('<font>%s<sz val="%s"/>%s<name val="%s"/></font>',
                ! empty($g['tebal']) ? '<b/>' : '', $g['ukuran'] ?? 11,
                isset($g['warnaHuruf']) ? '<color rgb="'.$g['warnaHuruf'].'"/>' : '', $g['huruf'] ?? 'Aptos Narrow');
            $idFont[$f] ??= count($idFont);
            $fonts[$idFont[$f]] = $f;

            $fillId = 0;
            if (! empty($g['isi'])) {
                $x = '<fill><patternFill patternType="solid"><fgColor rgb="'.$g['isi'].'"/><bgColor indexed="64"/></patternFill></fill>';
                $idFill[$x] ??= count($fills) + count($idFill);
                $fillId = $idFill[$x];
            }

            $numId = 0;
            if (isset($g['format'])) {
                $bawaan = ['0' => 1, '0.00' => 2, '0%' => 9, '0.00%' => 10];
                $numId = $bawaan[$g['format']] ?? ($this->format[$g['format']] ??= 164 + count($this->format));
            }

            $rata = '';
            if (! empty($g['rata']) || ! empty($g['bungkus']) || ! empty($g['tegak'])) {
                $rata = '<alignment'.(! empty($g['rata']) ? ' horizontal="'.$g['rata'].'"' : '')
                    .' vertical="'.($g['tegak'] ?? 'center').'"'.(! empty($g['bungkus']) ? ' wrapText="1"' : '').'/>';
            }

            $xfs[] = '<xf numFmtId="'.$numId.'" fontId="'.$idFont[$f].'" fillId="'.$fillId.'" borderId="'.(! empty($g['garis']) ? 1 : 0).'" xfId="0"'
                .($numId ? ' applyNumberFormat="1"' : '').' applyFont="1"'.($fillId ? ' applyFill="1"' : '')
                .(! empty($g['garis']) ? ' applyBorder="1"' : '').($rata ? ' applyAlignment="1">'.$rata.'</xf>' : '/>');
        }

        foreach ($idFill as $x => $i) {
            $fills[$i] = $x;
        }
        ksort($fills);

        $num = '';
        foreach ($this->format as $kode => $i) {
            $num .= '<numFmt numFmtId="'.$i.'" formatCode="'.self::esc($kode).'"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .($num ? '<numFmts count="'.count($this->format).'">'.$num.'</numFmts>' : '')
            .'<fonts count="'.count($fonts).'">'.implode('', $fonts).'</fonts>'
            .'<fills count="'.count($fills).'">'.implode('', $fills).'</fills>'
            .'<borders count="2">'.implode('', $borders).'</borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="'.count($xfs).'">'.implode('', $xfs).'</cellXfs>'
            .'<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            .'</styleSheet>';
    }

    public static function kolom(int $indeks): string
    {
        $s = '';
        for ($i = $indeks; $i > 0; $i = intdiv($i - 1, 26)) {
            $s = chr(65 + ($i - 1) % 26).$s;
        }

        return $s;
    }

    public static function indeksKolom(string $huruf): int
    {
        $n = 0;
        foreach (str_split($huruf) as $c) {
            $n = $n * 26 + (ord($c) - 64);
        }

        return $n;
    }

    /** @internal */
    public static function esc(string $s): string
    {
        return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
