<?php

namespace App\Support\Laporan;

/**
 * Penulis XML grafik Excel (DrawingML) untuk XlsxBuku.
 *
 * Grafik menunjuk sel, bukan menyalin angka, jadi ikut berubah saat pelatih
 * mengubah isi sel. Salinan nilainya tetap ditulis sebagai simpanan, supaya
 * pembaca yang tidak menghitung (pratinjau di HP, Protected View) tetap
 * menampilkan grafik.
 *
 * Hanya kolom dan batang, tanpa grafik garis: rumus yang hasilnya kosong
 * dibaca Excel sebagai nol, dan pada garis itu terlihat seperti anjlok ke nol.
 */
final class XlsxGrafik
{
    private const TEKS = '595959';

    private const KISI = 'E3E3E3';

    private const POLOS = '<a:noFill/><a:ln><a:noFill/></a:ln>';

    /**
     * @param  array{jenis: string, judul: string, kategori: string, seri: list<array{nama: string, nilai: string, warna: string}>, opsi: array<string, mixed>}  $g
     * @param  callable(string): mixed  $nilai  nilai tersimpan satu sel
     */
    public static function xml(array $g, string $lembar, callable $nilai): string
    {
        $mendatar = $g['jenis'] === 'batang';
        $format = $g['opsi']['format'] ?? 'General';
        $acuan = $g['opsi']['acuan'] ?? null;
        $label = (bool) ($g['opsi']['label'] ?? false);
        $kategori = '<c:cat>'.self::rujukan('str', $g['kategori'], $lembar, $nilai).'</c:cat>';

        $seri = '';
        foreach ($g['seri'] as $i => $s) {
            $seri .= '<c:ser>'.self::kepalaSeri($i, $s['nama'], $lembar, $nilai)
                .'<c:spPr><a:solidFill><a:srgbClr val="'.$s['warna'].'"/></a:solidFill></c:spPr><c:invertIfNegative val="0"/>'
                .($label ? self::label($format) : '')
                .$kategori.'<c:val>'.self::rujukan('num', $s['nilai'], $lembar, $nilai, $format).'</c:val></c:ser>';
        }

        $garisAcuan = '';
        if ($acuan !== null) {
            $garisAcuan = '<c:lineChart><c:grouping val="standard"/><c:varyColors val="0"/><c:ser>'
                .self::kepalaSeri(count($g['seri']), $acuan['nama'], $lembar, $nilai)
                .'<c:spPr><a:ln w="19050" cap="flat"><a:solidFill><a:srgbClr val="'.self::TEKS.'"/></a:solidFill><a:prstDash val="dash"/></a:ln></c:spPr>'
                .'<c:marker><c:symbol val="none"/></c:marker>'
                .$kategori.'<c:val>'.self::rujukan('num', $acuan['nilai'], $lembar, $nilai, $format).'</c:val><c:smooth val="0"/></c:ser>'
                .'<c:marker val="1"/><c:axId val="111"/><c:axId val="222"/></c:lineChart>';
        }

        $banyak = count($g['seri']) + ($acuan === null ? 0 : 1) > 1;

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<c:chartSpace xmlns:c="http://schemas.openxmlformats.org/drawingml/2006/chart" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main"'
            .' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><c:roundedCorners val="0"/><c:chart>'
            .'<c:title><c:tx><c:rich><a:bodyPr/><a:p><a:pPr><a:defRPr sz="1200" b="1"/></a:pPr><a:r><a:rPr lang="id-ID" sz="1200" b="1">'
            .'<a:solidFill><a:srgbClr val="262626"/></a:solidFill></a:rPr><a:t>'.XlsxBuku::esc($g['judul']).'</a:t></a:r></a:p></c:rich></c:tx><c:overlay val="0"/></c:title>'
            .'<c:autoTitleDeleted val="0"/><c:plotArea><c:layout/>'
            .'<c:barChart><c:barDir val="'.($mendatar ? 'bar' : 'col').'"/><c:grouping val="clustered"/><c:varyColors val="0"/>'.$seri
            .'<c:gapWidth val="'.(count($g['seri']) > 1 ? 60 : 80).'"/><c:overlap val="'.(count($g['seri']) > 1 ? -8 : 0).'"/><c:axId val="111"/><c:axId val="222"/></c:barChart>'
            .$garisAcuan
            // Batang mendatar: urutan dibalik supaya baris pertama tabel ada paling atas.
            .'<c:catAx><c:axId val="111"/><c:scaling><c:orientation val="'.($mendatar ? 'maxMin' : 'minMax').'"/></c:scaling><c:delete val="0"/>'
            .'<c:axPos val="'.($mendatar ? 'l' : 'b').'"/><c:numFmt formatCode="General" sourceLinked="0"/><c:majorTickMark val="none"/><c:minorTickMark val="none"/><c:tickLblPos val="low"/>'
            .'<c:spPr><a:ln w="9525"><a:solidFill><a:srgbClr val="BFBFBF"/></a:solidFill></a:ln></c:spPr>'.self::teks()
            .'<c:crossAx val="222"/><c:crosses val="autoZero"/><c:auto val="0"/><c:lblAlgn val="ctr"/><c:lblOffset val="100"/><c:noMultiLvlLbl val="1"/></c:catAx>'
            .'<c:valAx><c:axId val="222"/><c:scaling><c:orientation val="minMax"/><c:min val="0"/></c:scaling><c:delete val="0"/>'
            .'<c:axPos val="'.($mendatar ? 'b' : 'l').'"/><c:majorGridlines><c:spPr><a:ln w="6350"><a:solidFill><a:srgbClr val="'.self::KISI.'"/></a:solidFill></a:ln></c:spPr></c:majorGridlines>'
            .'<c:numFmt formatCode="'.XlsxBuku::esc($g['opsi']['sumbu'] ?? $format).'" sourceLinked="0"/><c:majorTickMark val="none"/><c:minorTickMark val="none"/><c:tickLblPos val="nextTo"/>'
            .'<c:spPr>'.self::POLOS.'</c:spPr>'.self::teks()
            .'<c:crossAx val="111"/><c:crosses val="'.($mendatar ? 'max' : 'autoZero').'"/><c:crossBetween val="between"/></c:valAx>'
            .'<c:spPr>'.self::POLOS.'</c:spPr></c:plotArea>'
            .($banyak ? '<c:legend><c:legendPos val="b"/><c:overlay val="0"/>'.self::teks().'</c:legend>' : '')
            .'<c:plotVisOnly val="1"/><c:dispBlanksAs val="gap"/></c:chart>'
            .'<c:spPr><a:solidFill><a:srgbClr val="FFFFFF"/></a:solidFill><a:ln w="6350"><a:solidFill><a:srgbClr val="D9D9D9"/></a:solidFill></a:ln></c:spPr>'
            .'</c:chartSpace>';
    }

    /** Satu grafik di atas lembar: menempel dari sel pertama sampai tepi sel terakhir. */
    public static function jangkar(string $rentang, int $nomor, string $judul): string
    {
        [$a, $b] = self::sudut($rentang);

        return '<xdr:twoCellAnchor>'
            .'<xdr:from><xdr:col>'.($a[0] - 1).'</xdr:col><xdr:colOff>0</xdr:colOff><xdr:row>'.($a[1] - 1).'</xdr:row><xdr:rowOff>0</xdr:rowOff></xdr:from>'
            .'<xdr:to><xdr:col>'.$b[0].'</xdr:col><xdr:colOff>0</xdr:colOff><xdr:row>'.$b[1].'</xdr:row><xdr:rowOff>0</xdr:rowOff></xdr:to>'
            .'<xdr:graphicFrame macro=""><xdr:nvGraphicFramePr><xdr:cNvPr id="'.($nomor + 1).'" name="Grafik '.$nomor.'" descr="'.XlsxBuku::esc($judul).'"/><xdr:cNvGraphicFramePr/></xdr:nvGraphicFramePr>'
            .'<xdr:xfrm><a:off x="0" y="0"/><a:ext cx="0" cy="0"/></xdr:xfrm>'
            .'<a:graphic><a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/chart">'
            .'<c:chart xmlns:c="http://schemas.openxmlformats.org/drawingml/2006/chart" r:id="rId'.$nomor.'"/></a:graphicData></a:graphic>'
            .'</xdr:graphicFrame><xdr:clientData/></xdr:twoCellAnchor>';
    }

    private static function kepalaSeri(int $i, string $nama, string $lembar, callable $nilai): string
    {
        return '<c:idx val="'.$i.'"/><c:order val="'.$i.'"/><c:tx>'.self::rujukan('str', $nama, $lembar, $nilai).'</c:tx>';
    }

    /** Rujukan ke sel beserta simpanan nilainya; sel tanpa angka dilewati, jadi celah. */
    private static function rujukan(string $jenis, string $rentang, string $lembar, callable $nilai, string $format = 'General'): string
    {
        [$a, $b] = self::sudut($rentang);
        $titik = '';
        $i = 0;
        for ($r = $a[1]; $r <= $b[1]; $r++) {
            for ($k = $a[0]; $k <= $b[0]; $k++, $i++) {
                $n = $nilai(XlsxBuku::kolom($k).$r);
                if ($jenis === 'num' ? is_int($n) || is_float($n) : $n !== null && $n !== '') {
                    $titik .= '<c:pt idx="'.$i.'"><c:v>'.XlsxBuku::esc((string) (is_float($n) ? round($n, 6) : $n)).'</c:v></c:pt>';
                }
            }
        }
        $alamat = '$'.XlsxBuku::kolom($a[0]).'$'.$a[1].($a === $b ? '' : ':$'.XlsxBuku::kolom($b[0]).'$'.$b[1]);

        return '<c:'.$jenis.'Ref><c:f>'.XlsxBuku::esc(XlsxBuku::rujuk($lembar, $alamat)).'</c:f><c:'.$jenis.'Cache>'
            .($jenis === 'num' ? '<c:formatCode>'.XlsxBuku::esc($format).'</c:formatCode>' : '')
            .'<c:ptCount val="'.$i.'"/>'.$titik.'</c:'.$jenis.'Cache></c:'.$jenis.'Ref>';
    }

    /** Label angka di ujung kolom. Bagian nol dikosongkan: sel kosong dibaca Excel sebagai nol. */
    private static function label(string $format): string
    {
        return '<c:dLbls><c:numFmt formatCode="'.XlsxBuku::esc($format.';-'.$format.';').'" sourceLinked="0"/>'
            // Latar putih: label yang jatuh tepat di garis target tetap terbaca.
            .'<c:spPr><a:solidFill><a:srgbClr val="FFFFFF"/></a:solidFill><a:ln><a:noFill/></a:ln></c:spPr>'.self::teks()
            .'<c:dLblPos val="outEnd"/><c:showLegendKey val="0"/><c:showVal val="1"/><c:showCatName val="0"/><c:showSerName val="0"/><c:showPercent val="0"/><c:showBubbleSize val="0"/></c:dLbls>';
    }

    private static function teks(): string
    {
        return '<c:txPr><a:bodyPr/><a:p><a:pPr><a:defRPr sz="900"><a:solidFill><a:srgbClr val="'.self::TEKS.'"/></a:solidFill></a:defRPr></a:pPr><a:endParaRPr lang="id-ID"/></a:p></c:txPr>';
    }

    /** @return array{array{int, int}, array{int, int}} [kolom, baris] sudut awal dan akhir */
    private static function sudut(string $rentang): array
    {
        $ujung = array_map(function (string $ref): array {
            preg_match('/^([A-Z]+)(\d+)$/', $ref, $m);

            return [XlsxBuku::indeksKolom($m[1]), (int) $m[2]];
        }, explode(':', $rentang));

        return [$ujung[0], $ujung[1] ?? $ujung[0]];
    }
}
