<?php

namespace Tests\Unit\Support\Impor;

use App\Support\Impor\XlsxPembaca;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use ZipArchive;

/**
 * Pembaca .xlsx sederhana untuk impor data klien. Berkas uji dirakit di sini
 * dengan bentuk yang sama seperti keluaran Microsoft Excel (teks bersama,
 * rumus beserta nilai tersimpannya); semua isinya karangan.
 */
class XlsxPembacaTest extends TestCase
{
    private const NS = 'xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"';

    /** @var list<string> */
    private array $sementara = [];

    protected function tearDown(): void
    {
        foreach ($this->sementara as $berkas) {
            @unlink($berkas);
        }

        parent::tearDown();
    }

    private function berkas(string $sel): string
    {
        $jalur = tempnam(sys_get_temp_dir(), 'uji-xlsx');
        $this->sementara[] = $jalur;

        $zip = new ZipArchive;
        $zip->open($jalur, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        // Urutan relasi sengaja dibalik: lembar dicari lewat r:id, bukan urutan berkas.
        $zip->addFromString('xl/workbook.xml', '<workbook '.self::NS.' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>'
            .'<sheet name="BMI &amp; Biomotor" sheetId="1" r:id="rId7"/><sheet name="1 RM" sheetId="2" r:id="rId3"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId3" Type="x" Target="worksheets/sheet1.xml"/><Relationship Id="rId7" Type="x" Target="worksheets/sheet2.xml"/></Relationships>');
        $zip->addFromString('xl/sharedStrings.xml', '<sst '.self::NS.'><si><t>Teks satu</t></si>'
            .'<si><r><t>Teks </t></r><r><rPr><b/></rPr><t>campuran</t></r></si></sst>');
        $zip->addFromString('xl/worksheets/sheet1.xml', '<worksheet '.self::NS.'><sheetData><row r="1"><c r="A1"><v>99</v></c></row></sheetData></worksheet>');
        $zip->addFromString('xl/worksheets/sheet2.xml', '<worksheet '.self::NS.'><sheetData>'.$sel.'</sheetData></worksheet>');
        $zip->close();

        return $jalur;
    }

    public function test_membaca_angka_teks_bersama_dan_teks_sebaris(): void
    {
        $lembar = XlsxPembaca::buka($this->berkas(
            '<row r="4"><c r="A4"><v>7.5</v></c><c r="B4" t="s"><v>0</v></c><c r="C4" t="s"><v>1</v></c>'
            .'<c r="AA4" t="inlineStr"><is><t>Sebaris</t></is></c><c r="AB4" s="3"/></row>'
        ))->lembar('BMI & Biomotor');

        $this->assertSame(7.5, $lembar->nilai('A4'));
        $this->assertSame('Teks satu', $lembar->nilai('B4'));
        $this->assertSame('Teks campuran', $lembar->nilai('C4'));
        $this->assertSame('Sebaris', $lembar->nilai('AA4'));
        $this->assertNull($lembar->nilai('AB4'), 'sel bergaya tanpa isi adalah kosong');
        $this->assertNull($lembar->nilai('Z99'), 'sel yang tidak ada adalah kosong');
    }

    public function test_membaca_rumus_beserta_nilai_tersimpannya(): void
    {
        $lembar = XlsxPembaca::buka($this->berkas(
            '<row r="4"><c r="J4"><f>80*(1+0.0333*2)</f><v>85.328</v></c><c r="K4" t="str"><f>"a"</f><v>a</v></c><c r="L4"><v>3</v></c></row>'
        ))->lembar('BMI & Biomotor');

        $this->assertSame('80*(1+0.0333*2)', $lembar->rumus('J4'));
        $this->assertSame(85.328, $lembar->nilai('J4'));
        $this->assertSame('a', $lembar->nilai('K4'));
        $this->assertNull($lembar->rumus('L4'));
    }

    public function test_sel_galat_dibaca_kosong(): void
    {
        $lembar = XlsxPembaca::buka($this->berkas('<row r="4"><c r="A4" t="e"><v>#NAME?</v></c></row>'))->lembar('BMI & Biomotor');

        $this->assertNull($lembar->nilai('A4'));
    }

    public function test_lembar_dicari_lewat_namanya(): void
    {
        $buku = XlsxPembaca::buka($this->berkas('<row r="1"><c r="A1"><v>1</v></c></row>'));

        $this->assertSame(1.0, $buku->lembar('BMI & Biomotor')->nilai('A1'));
        $this->assertSame(99.0, $buku->lembar('1 RM')->nilai('A1'));
    }

    public function test_lembar_yang_tidak_ada_ditolak(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Lembar "Lain" tidak ada');

        XlsxPembaca::buka($this->berkas(''))->lembar('Lain');
    }

    public function test_berkas_yang_bukan_xlsx_ditolak(): void
    {
        $jalur = tempnam(sys_get_temp_dir(), 'uji-xlsx');
        $this->sementara[] = $jalur;
        file_put_contents($jalur, 'bukan excel');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('bukan berkas Excel');

        XlsxPembaca::buka($jalur);
    }
}
