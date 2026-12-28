<?php

namespace Tests\Unit\Support\Laporan;

use App\Support\Laporan\XlsxBuku;
use DOMDocument;
use DOMXPath;
use PHPUnit\Framework\TestCase;
use ZipArchive;

/**
 * Grafik dan nilai tersimpan di XlsxBuku. Nilai tersimpan dipakai pembaca yang
 * tidak menghitung rumus (pratinjau di HP), jadi harus ikut tertulis.
 */
class XlsxBukuGrafikTest extends TestCase
{
    /** @var list<string> */
    private array $sementara = [];

    protected function tearDown(): void
    {
        foreach ($this->sementara as $berkas) {
            @unlink($berkas);
        }

        parent::tearDown();
    }

    private function simpan(XlsxBuku $buku): ZipArchive
    {
        $jalur = $buku->simpan(tempnam(sys_get_temp_dir(), 'uji-grafik'));
        $this->sementara[] = $jalur;
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($jalur) === true);

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $this->assertTrue((new DOMDocument)->loadXML($zip->getFromIndex($i)), $zip->getNameIndex($i).' harus XML yang sah');
        }

        return $zip;
    }

    private function xpath(ZipArchive $zip, string $nama): DOMXPath
    {
        $dok = new DOMDocument;
        $dok->loadXML($zip->getFromName($nama));
        $x = new DOMXPath($dok);
        $x->registerNamespace('c', 'http://schemas.openxmlformats.org/drawingml/2006/chart');
        $x->registerNamespace('a', 'http://schemas.openxmlformats.org/drawingml/2006/main');

        return $x;
    }

    private function contoh(string $jenis = 'kolom', array $opsi = []): XlsxBuku
    {
        $buku = new XlsxBuku;
        $l = $buku->lembar("Contoh d'Uji");
        $l->isi('B1', 'Test 1')->isi('C1', 'Target');
        foreach (['Speed' => 0.9, 'Balance' => null, 'Agility' => 0.75] as $nama => $nilai) {
            $r = ($r ?? 1) + 1;
            $l->isi("A{$r}", $nama)->isi("C{$r}", 1);
            $nilai === null ? $l->isi("B{$r}", null) : $l->rumus("B{$r}", '=1*1', [], $nilai);
        }
        $l->grafik('E2:J15', $jenis, 'Persen & target', 'A2:A4', [
            ['nama' => 'B1', 'nilai' => 'B2:B4', 'warna' => 'E8791A'],
        ], $opsi + ['format' => '0%']);

        return $buku;
    }

    public function test_rumus_bisa_membawa_nilai_tersimpan(): void
    {
        $buku = new XlsxBuku;
        $l = $buku->lembar('Satu');
        $l->rumus('A1', '=1+1', [], 2)->rumus('A2', '="x"', [], 'NORMAL')->rumus('A3', '=1+2')->rumus('A4', '=""', [], '');

        $xml = $this->simpan($buku)->getFromName('xl/worksheets/sheet1.xml');
        $this->assertStringContainsString('<c r="A1"><f>1+1</f><v>2</v></c>', $xml);
        $this->assertStringContainsString('<c r="A2" t="str"><f>&quot;x&quot;</f><v>NORMAL</v></c>', $xml);
        $this->assertStringContainsString('<c r="A3"><f>1+2</f></c>', $xml);
        $this->assertStringContainsString('<c r="A4" t="str"><f>&quot;&quot;</f><v></v></c>', $xml);
        $this->assertSame(2, $l->nilai('A1'));
        $this->assertNull($l->nilai('Z9'));
    }

    public function test_grafik_terhubung_ke_lembarnya(): void
    {
        $zip = $this->simpan($this->contoh());

        $lembar = $zip->getFromName('xl/worksheets/sheet1.xml');
        $this->assertStringContainsString('<drawing r:id="rId1"/>', $lembar);
        $this->assertGreaterThan(strpos($lembar, '</sheetData>'), strpos($lembar, '<drawing'));
        $this->assertStringContainsString('../drawings/drawing1.xml', $zip->getFromName('xl/worksheets/_rels/sheet1.xml.rels'));
        $this->assertStringContainsString('../charts/chart1.xml', $zip->getFromName('xl/drawings/_rels/drawing1.xml.rels'));
        $this->assertStringContainsString('/xl/charts/chart1.xml', $zip->getFromName('[Content_Types].xml'));
        $this->assertStringContainsString('/xl/drawings/drawing1.xml', $zip->getFromName('[Content_Types].xml'));

        // E2:J15 = kolom ke-4 sampai tepi kanan J, baris ke-1 sampai tepi bawah 15 (dihitung dari nol).
        $gambar = $zip->getFromName('xl/drawings/drawing1.xml');
        $this->assertMatchesRegularExpression('#<xdr:from><xdr:col>4</xdr:col>.*?<xdr:row>1</xdr:row>#', $gambar);
        $this->assertMatchesRegularExpression('#<xdr:to><xdr:col>10</xdr:col>.*?<xdr:row>15</xdr:row>#', $gambar);
    }

    public function test_grafik_menunjuk_sel_dan_membawa_nilainya(): void
    {
        $x = $this->xpath($this->simpan($this->contoh()), 'xl/charts/chart1.xml');

        // Tanda petik tunggal di nama lembar digandakan.
        $this->assertSame("'Contoh d''Uji'!\$B\$2:\$B\$4", $x->evaluate('string(//c:val//c:f)'));
        $this->assertSame("'Contoh d''Uji'!\$A\$2:\$A\$4", $x->evaluate('string(//c:cat//c:f)'));
        $this->assertSame('Test 1', $x->evaluate('string(//c:ser/c:tx//c:v)'));
        $this->assertSame('Persen & target', $x->evaluate('string(//c:title//a:t)'));

        // Sel kosong menjadi celah, bukan nol.
        $this->assertSame('3', $x->evaluate('string(//c:val//c:ptCount/@val)'));
        $this->assertSame(2.0, $x->evaluate('count(//c:val//c:pt)'));
        $this->assertSame('0.75', $x->evaluate('string(//c:val//c:pt[@idx="2"]/c:v)'));
        $this->assertSame('gap', $x->evaluate('string(//c:dispBlanksAs/@val)'));
    }

    public function test_jenis_grafik_dan_garis_acuan(): void
    {
        $x = $this->xpath($this->simpan($this->contoh('batang')), 'xl/charts/chart1.xml');
        $this->assertSame('bar', $x->evaluate('string(//c:barDir/@val)'));
        $this->assertSame('maxMin', $x->evaluate('string(//c:catAx//c:orientation/@val)'), 'baris pertama tampil paling atas');

        $this->assertSame(0.0, $x->evaluate('count(//c:legend)'), 'satu seri tidak perlu legenda');
        $this->assertSame(0.0, $x->evaluate('count(//c:dLbls)'));

        // Label ujung: bagian nol di format dikosongkan, karena sel kosong dibaca Excel sebagai nol.
        $x = $this->xpath($this->simpan($this->contoh('kolom', ['label' => true])), 'xl/charts/chart1.xml');
        $this->assertSame('0%;-0%;', $x->evaluate('string(//c:dLbls/c:numFmt/@formatCode)'));

        $x = $this->xpath($this->simpan($this->contoh('kolom', ['acuan' => ['nama' => 'C1', 'nilai' => 'C2:C4']])), 'xl/charts/chart1.xml');
        $this->assertSame('col', $x->evaluate('string(//c:barDir/@val)'));
        $this->assertSame('Target', $x->evaluate('string(//c:lineChart/c:ser/c:tx//c:v)'));
        $this->assertSame('dash', $x->evaluate('string(//c:lineChart//a:prstDash/@val)'));
        $this->assertSame(1.0, $x->evaluate('count(//c:legend)'));
        $this->assertSame(2.0, $x->evaluate('count(//c:ser/c:idx[not(@val=preceding::c:ser/c:idx/@val)])'), 'nomor seri tidak boleh kembar');
    }

    public function test_beberapa_grafik_di_beberapa_lembar_bernomor_unik(): void
    {
        $buku = new XlsxBuku;
        $buku->lembar('Tanpa grafik')->isi('A1', 1);
        foreach (['Dua', 'Tiga'] as $nama) {
            $l = $buku->lembar($nama)->isi('A1', 'x')->isi('B1', 1);
            $l->grafik('D1:H9', 'batang', 'Satu', 'A1:A1', [['nama' => 'A1', 'nilai' => 'B1:B1', 'warna' => 'E8791A']]);
            $l->grafik('D11:H19', 'batang', 'Dua', 'A1:A1', [['nama' => 'A1', 'nilai' => 'B1:B1', 'warna' => 'E8791A']]);
        }
        $zip = $this->simpan($buku);

        $this->assertFalse($zip->locateName('xl/worksheets/_rels/sheet1.xml.rels'));
        $this->assertStringContainsString('drawing2.xml', $zip->getFromName('xl/worksheets/_rels/sheet3.xml.rels'));
        $this->assertStringContainsString('chart4.xml', $zip->getFromName('xl/drawings/_rels/drawing2.xml.rels'));
        $this->assertNotFalse($zip->locateName('xl/charts/chart4.xml'));
        $this->assertFalse($zip->locateName('xl/charts/chart5.xml'));
    }

    public function test_format_bilangan_bulat_ikut_ditulis(): void
    {
        $buku = new XlsxBuku;
        $buku->lembar('Satu')->isi('A1', 454.3355, ['format' => '0']);

        // numFmtId 1 = format bawaan "0" di Excel.
        $this->assertStringContainsString('<xf numFmtId="1"', $this->simpan($buku)->getFromName('xl/styles.xml'));
    }

    public function test_pengaturan_cetak_dan_garis_kisi(): void
    {
        $buku = new XlsxBuku;
        $buku->lembar('Cetak')->isi('A1', 1)->cetakSatuHalaman();
        $xml = $this->simpan($buku)->getFromName('xl/worksheets/sheet1.xml');

        $this->assertStringContainsString('<pageSetUpPr fitToPage="1"/>', $xml);
        $this->assertStringContainsString('showGridLines="0"', $xml);
        $this->assertStringContainsString('paperSize="9"', $xml);
    }

    public function test_nama_lembar_dibersihkan_dan_dipotong_di_batas_kata(): void
    {
        $this->assertSame('A03 Nama Panjang Sekali Untuk', XlsxBuku::namaLembar('A03 Nama Panjang Sekali Untuk Satu Lembar'));
        $this->assertSame('A01 Siti Aisyah', XlsxBuku::namaLembar('A01 Siti/Aisyah'));
        $this->assertSame('A02', XlsxBuku::namaLembar('A02'));
        $this->assertSame(31, mb_strlen(XlsxBuku::namaLembar(str_repeat('a', 50))));
    }
}
