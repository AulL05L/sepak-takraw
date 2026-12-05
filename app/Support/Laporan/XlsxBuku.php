<?php

namespace App\Support\Laporan;

use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use ZipArchive;

/**
 * Penulis workbook Excel (.xlsx) bergaya, tanpa paket tambahan. Dipakai untuk
 * Excel audit tim yang meniru workbook pelatih: gaya sel, sel gabungan, rumus
 * yang dihitung Excel sendiri, lebar kolom, tinggi baris, bekukan panel, dan
 * skala warna (conditional formatting).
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
        $this->lembar[$nama] ??= ['sel' => [], 'gabung' => [], 'lebar' => [], 'tinggi' => [], 'skala' => [], 'beku' => null];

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

        $over = '';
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
            foreach ($sel as [$ref, [$nilai, $gaya, $jenis]]) {
                $s = $gaya ? ' s="'.$gaya.'"' : '';
                $xml .= match (true) {
                    $jenis === 'rumus' => '<c r="'.$ref.'"'.$s.'><f>'.self::esc(ltrim($nilai, '=')).'</f></c>',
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

        $beku = '';
        if ($d['beku']) {
            preg_match('/^([A-Z]+)(\d+)$/', $d['beku'], $m);
            $x = self::indeksKolom($m[1]) - 1;
            $y = (int) $m[2] - 1;
            $beku = '<sheetViews><sheetView workbookViewId="0"><pane'.($x ? ' xSplit="'.$x.'"' : '').($y ? ' ySplit="'.$y.'"' : '')
                .' topLeftCell="'.$d['beku'].'" activePane="bottomRight" state="frozen"/></sheetView></sheetViews>';
        }

        $gabung = $d['gabung'] === [] ? '' : '<mergeCells count="'.count($d['gabung']).'">'
            .implode('', array_map(fn ($g) => '<mergeCell ref="'.$g.'"/>', $d['gabung'])).'</mergeCells>';

        $skala = '';
        foreach ($d['skala'] as $p => [$rentang, $warna]) {
            $skala .= '<conditionalFormatting sqref="'.$rentang.'"><cfRule type="colorScale" priority="'.($p + 1).'"><colorScale>'
                .'<cfvo type="min"/><cfvo type="percentile" val="50"/><cfvo type="max"/>'
                .implode('', array_map(fn ($w) => '<color rgb="'.$w.'"/>', $warna))
                .'</colorScale></cfRule></conditionalFormatting>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .$beku.'<sheetFormatPr defaultRowHeight="15"/>'.($cols ? '<cols>'.$cols.'</cols>' : '')
            .'<sheetData>'.$xml.'</sheetData>'.$gabung.$skala.'</worksheet>';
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
            if (! empty($g['format'])) {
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

    private static function esc(string $s): string
    {
        return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
