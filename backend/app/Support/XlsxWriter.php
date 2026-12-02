<?php

namespace App\Support;

use ZipArchive;

/**
 * Membuat file Excel (.xlsx) satu lembar tanpa package tambahan.
 * File .xlsx adalah zip berisi beberapa file XML; ZipArchive bawaan PHP sudah cukup.
 *
 * Tampilan dibuat seperti laporan resmi: kop (instansi, judul, periode), kepala tabel, baris berselang warna,
 * baris total, keterangan, dan siap cetak (A4 mendatar, kepala tabel diulang tiap halaman, nomor halaman).
 * Kolom jam disimpan sebagai waktu Excel (bisa dijumlah), tampil "6 jam 30 menit"; minus berwarna merah.
 * Workbook memakai sistem tanggal 1904 supaya selisih jam yang minus tetap tampil (bukan ####).
 */
class XlsxWriter
{
    /**
     * @param  array{
     *     sheet: string, org: string, title: string, subtitle: string, printed: string, note: string,
     *     columns: array<int, array{0: string, 1: int, 2: string}>,
     *     rows: array<int, array<int, string|int|float|null>>,
     *     total: array<int, string|int|float|null>|null
     * }  $doc  columns: [judul kolom, lebar karakter, jenis 'text' | 'int' | 'time' (nilai dalam menit)]
     * @return string path file sementara
     */
    public static function make(array $doc): string
    {
        $columns = $doc['columns'];
        $last = self::col(count($columns) - 1);
        $xml = [];
        $merges = [];
        $r = 1;

        // Kop laporan.
        foreach ([[$doc['org'], 1, 18], [$doc['title'], 2, 26], [$doc['subtitle'], 3, 18]] as [$text, $style, $height]) {
            $xml[] = '<row r="'.$r.'" ht="'.$height.'" customHeight="1">'.self::cell('A'.$r, $text, $style).'</row>';
            $merges[] = 'A'.$r.':'.$last.$r;
            $r++;
        }
        $xml[] = '<row r="'.$r.'" ht="8" customHeight="1"/>';
        $r++;

        $headerRow = $r;
        $cells = '';
        foreach ($columns as $i => [$name, , $type]) {
            $cells .= self::cell(self::col($i).$r, $name, $type === 'text' ? 4 : 15);
        }
        $xml[] = '<row r="'.$r.'" ht="30" customHeight="1">'.$cells.'</row>';
        $r++;

        foreach ($doc['rows'] as $k => $row) {
            $zebra = $k % 2 === 1;
            $xml[] = '<row r="'.$r.'" ht="20" customHeight="1">'.self::cells($columns, $row, $r, $zebra ? [6, 8, 10] : [5, 7, 9]).'</row>';
            $r++;
        }
        if ($doc['total']) {
            $xml[] = '<row r="'.$r.'" ht="22" customHeight="1">'.self::cells($columns, $doc['total'], $r, [11, 14, 12]).'</row>';
            $r++;
        }

        if ($doc['note'] !== '') {
            $r++;
            $xml[] = '<row r="'.$r.'" ht="42" customHeight="1">'.self::cell('A'.$r, $doc['note'], 13).'</row>';
            $merges[] = 'A'.$r.':'.$last.$r;
        }

        $cols = '';
        foreach ($columns as $i => [, $w]) {
            $cols .= '<col min="'.($i + 1).'" max="'.($i + 1).'" width="'.$w.'" customWidth="1"/>';
        }
        $mergeXml = '<mergeCells count="'.count($merges).'">'.implode('', array_map(fn ($m) => '<mergeCell ref="'.$m.'"/>', $merges)).'</mergeCells>';
        $footer = '&amp;L&amp;8'.self::esc($doc['printed']).'&amp;R&amp;8Halaman &amp;P dari &amp;N';

        $sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<sheetPr><pageSetUpPr fitToPage="1"/></sheetPr>'
            .'<sheetViews><sheetView workbookViewId="0" showGridLines="0">'
            .'<pane ySplit="'.$headerRow.'" topLeftCell="A'.($headerRow + 1).'" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            .'<sheetFormatPr defaultRowHeight="18"/>'
            .'<cols>'.$cols.'</cols><sheetData>'.implode('', $xml).'</sheetData>'.$mergeXml
            .'<printOptions horizontalCentered="1"/>'
            .'<pageMargins left="0.4" right="0.4" top="0.5" bottom="0.6" header="0.3" footer="0.3"/>'
            .'<pageSetup orientation="landscape" paperSize="9" fitToWidth="1" fitToHeight="0"/>'
            .'<headerFooter><oddFooter>'.$footer.'</oddFooter></headerFooter></worksheet>';

        $sheetName = self::esc(mb_substr($doc['sheet'], 0, 31));
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .'</Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<workbookPr date1904="1"/>'
            .'<sheets><sheet name="'.$sheetName.'" sheetId="1" r:id="rId1"/></sheets>'
            // Kepala tabel diulang di setiap halaman cetak.
            .'<definedNames><definedName name="_xlnm.Print_Titles" localSheetId="0">\''.$sheetName.'\'!$'.$headerRow.':$'.$headerRow.'</definedName></definedNames>'
            .'</workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            .'</Relationships>');
        $zip->addFromString('xl/styles.xml', self::styles());
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheet);
        $zip->close();

        return $path;
    }

    /** Satu baris isi tabel. $styles = [teks, angka bulat, jam]. Jam: menit diubah ke pecahan hari. */
    private static function cells(array $columns, array $row, int $r, array $styles): string
    {
        $out = '';
        foreach ($columns as $i => [, , $type]) {
            $v = $row[$i] ?? '';
            $ref = self::col($i).$r;
            if ($type === 'time' && is_numeric($v)) {
                $out .= '<c r="'.$ref.'" s="'.$styles[2].'"><v>'.round($v / 1440, 10).'</v></c>';
            } elseif ($type === 'int' && is_numeric($v)) {
                $out .= '<c r="'.$ref.'" s="'.$styles[1].'"><v>'.$v.'</v></c>';
            } else {
                $out .= self::cell($ref, (string) $v, $type === 'text' ? $styles[0] : $styles[1]);
            }
        }

        return $out;
    }

    /**
     * Gaya sel (indeks cellXfs):
     * 1 instansi, 2 judul, 3 periode, 4 kepala tabel (kiri), 15 kepala tabel (kanan),
     * 5/6 teks (biasa/berselang), 7/8 angka bulat, 9/10 jam, 11 total teks, 12 total jam, 14 total angka, 13 keterangan.
     */
    private static function styles(): string
    {
        $font = fn (string $attrs, int $size, string $color = 'FF1F2937') => '<font>'.$attrs.'<sz val="'.$size.'"/><color rgb="'.$color.'"/><name val="Arial"/></font>';
        $fill = fn (string $rgb) => '<fill><patternFill patternType="solid"><fgColor rgb="'.$rgb.'"/><bgColor indexed="64"/></patternFill></fill>';
        $xf = fn (int $num, int $font, int $fill, int $border, string $h, bool $wrap = false) => '<xf numFmtId="'.$num.'" fontId="'.$font.'" fillId="'.$fill.'" borderId="'.$border.'" xfId="0"'
            .' applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1">'
            .'<alignment horizontal="'.$h.'" vertical="center"'.($wrap ? ' wrapText="1"' : '').'/></xf>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<numFmts count="1"><numFmt numFmtId="164" formatCode="[h] &quot;jam&quot; m &quot;menit&quot;;[Red]-[h] &quot;jam&quot; m &quot;menit&quot;;&quot;0 menit&quot;"/></numFmts>'
            .'<fonts count="7">'
            .$font('', 10)                          // 0 isi
            .$font('<b/>', 10, 'FF5B6475')          // 1 instansi
            .$font('<b/>', 16, 'FF1B3A8A')          // 2 judul
            .$font('', 10, 'FF5B6475')              // 3 periode
            .$font('<b/>', 10, 'FFFFFFFF')          // 4 kepala tabel
            .$font('<b/>', 10)                      // 5 total
            .$font('<i/>', 9, 'FF6B7280')           // 6 keterangan
            .'</fonts>'
            .'<fills count="5"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
            .$fill('FF1B3A8A').$fill('FFF5F7FB').$fill('FFE8EDF7').'</fills>'
            .'<borders count="3"><border><left/><right/><top/><bottom/><diagonal/></border>'
            .'<border><left/><right/><top/><bottom style="thin"><color rgb="FFE3E8F2"/></bottom><diagonal/></border>'
            .'<border><left/><right/><top style="medium"><color rgb="FF1B3A8A"/></top><bottom style="thin"><color rgb="FF1B3A8A"/></bottom><diagonal/></border>'
            .'</borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="16">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'  // 0
            .$xf(0, 1, 0, 0, 'left')        // 1 instansi
            .$xf(0, 2, 0, 0, 'left')        // 2 judul
            .$xf(0, 3, 0, 0, 'left')        // 3 periode
            .$xf(0, 4, 2, 0, 'left', true)  // 4 kepala tabel kiri
            .$xf(49, 0, 0, 1, 'left')       // 5 teks
            .$xf(49, 0, 3, 1, 'left')       // 6 teks berselang
            .$xf(0, 0, 0, 1, 'center')      // 7 angka
            .$xf(0, 0, 3, 1, 'center')      // 8 angka berselang
            .$xf(164, 0, 0, 1, 'right')     // 9 jam
            .$xf(164, 0, 3, 1, 'right')     // 10 jam berselang
            .$xf(0, 5, 4, 2, 'left')        // 11 total teks
            .$xf(164, 5, 4, 2, 'right')     // 12 total jam
            .$xf(0, 6, 0, 0, 'left', true)  // 13 keterangan
            .$xf(0, 5, 4, 2, 'center')      // 14 total angka
            .$xf(0, 4, 2, 0, 'right', true) // 15 kepala tabel kanan
            .'</cellXfs>'
            .'<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            .'</styleSheet>';
    }

    private static function cell(string $ref, string $text, int $style): string
    {
        return '<c r="'.$ref.'" s="'.$style.'" t="inlineStr"><is><t xml:space="preserve">'.self::esc($text).'</t></is></c>';
    }

    /** 0 => A, 1 => B, ... 26 => AA */
    private static function col(int $i): string
    {
        $s = '';
        for ($i++; $i > 0; $i = intdiv($i - 1, 26)) {
            $s = chr(65 + ($i - 1) % 26).$s;
        }

        return $s;
    }

    private static function esc(string $text): string
    {
        // Karakter kontrol tidak boleh ada di XML.
        return htmlspecialchars(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $text), ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
