<?php

namespace App\Support;

use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipArchive;

class TabularExport
{
    /**
     * @param  array<int, array{label:string, type?:string}>  $columns
     * @param  array<int, array<int, mixed>>  $rows
     * @param  array<int, int|float>  $totals  Map indeks kolom (0-based) => nilai total
     */
    public static function download(
        string $format,
        string $filenameBase,
        string $sheetName,
        string $title,
        string $subtitle,
        array $columns,
        array $rows,
        array $totals = [],
        string $csvDelimiter = ';',
    ): StreamedResponse {
        if (strtolower($format) === 'xlsx' && class_exists(ZipArchive::class)) {
            return self::downloadXlsx($filenameBase, $sheetName, $title, $subtitle, $columns, $rows, $totals);
        }

        return self::downloadCsv($filenameBase, $columns, $rows, $totals, $csvDelimiter);
    }

    /**
     * @param  array<int, array{label:string, type?:string}>  $columns
     * @param  array<int, array<int, mixed>>  $rows
     * @param  array<int, int|float>  $totals
     */
    private static function downloadCsv(
        string $filenameBase,
        array $columns,
        array $rows,
        array $totals,
        string $delimiter,
    ): StreamedResponse {
        $sep = $delimiter === 'comma' || $delimiter === ',' ? ',' : ';';

        return response()->streamDownload(function () use ($columns, $rows, $totals, $sep) {
            $out = fopen('php://output', 'w');
            // UTF-8 BOM agar Microsoft Excel membaca karakter UTF-8 & langsung memecah kolom dengan rapi
            fwrite($out, "\xEF\xBB\xBF");

            fputcsv($out, array_map(fn (array $c) => $c['label'], $columns), $sep);

            foreach ($rows as $row) {
                fputcsv($out, $row, $sep);
            }

            if ($totals !== []) {
                $colCount = count($columns);
                $firstTotalIdx = min(array_keys($totals));
                $labelIdx = max(0, $firstTotalIdx - 1);
                $totalRow = array_fill(0, $colCount, '');
                $totalRow[$labelIdx] = 'TOTAL';
                foreach ($totals as $idx => $sum) {
                    $totalRow[$idx] = $sum;
                }
                fputcsv($out, $totalRow, $sep);
            }

            fclose($out);
        }, $filenameBase.'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * @param  array<int, array{label:string, type?:string}>  $columns
     * @param  array<int, array<int, mixed>>  $rows
     * @param  array<int, int|float>  $totals
     */
    private static function downloadXlsx(
        string $filenameBase,
        string $sheetName,
        string $title,
        string $subtitle,
        array $columns,
        array $rows,
        array $totals,
    ): StreamedResponse {
        $dir = storage_path('framework/cache');
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $tmpFile = $dir.DIRECTORY_SEPARATOR.'xlsx_'.uniqid('', true).'.xlsx';

        $zip = new ZipArchive();
        if ($zip->open($tmpFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Gagal membuat arsip Excel (.xlsx).');
        }

        $safeSheet = mb_substr(preg_replace('/[\\\\\\/?*\\[\\]:]/', ' ', $sheetName) ?: 'Laporan', 0, 31);

        $zip->addFromString('[Content_Types].xml', self::contentTypesXml());
        $zip->addFromString('_rels/.rels', self::rootRelsXml());
        $zip->addFromString('xl/workbook.xml', self::workbookXml($safeSheet));
        $zip->addFromString('xl/_rels/workbook.xml.rels', self::workbookRelsXml());
        $zip->addFromString('xl/styles.xml', self::stylesXml());
        $zip->addFromString('xl/worksheets/sheet1.xml', self::sheetXml($title, $subtitle, $columns, $rows, $totals));
        $zip->close();

        $bytes = file_get_contents($tmpFile);
        @unlink($tmpFile);
        if ($bytes === false) {
            throw new RuntimeException('Gagal membaca berkas Excel (.xlsx).');
        }

        return response()->streamDownload(function () use ($bytes) {
            echo $bytes;
        }, $filenameBase.'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * @param  array<int, array{label:string, type?:string}>  $columns
     * @param  array<int, array<int, mixed>>  $rows
     * @param  array<int, int|float>  $totals
     */
    private static function sheetXml(
        string $title,
        string $subtitle,
        array $columns,
        array $rows,
        array $totals,
    ): string {
        $colCount = count($columns);
        $lastColLetter = self::colLetter(max(0, $colCount - 1));

        // Hitung lebar tiap kolom otomatis berdasarkan header & isi terpanjang
        $widths = [];
        foreach ($columns as $i => $col) {
            $widths[$i] = mb_strlen($col['label']) + 4;
        }
        foreach ($rows as $row) {
            foreach ($columns as $i => $col) {
                $val = $row[$i] ?? '';
                $type = $col['type'] ?? 'text';
                $displayLen = $type === 'currency'
                    ? strlen('Rp '.number_format((float) $val, 0, ',', '.')) + 3
                    : mb_strlen((string) $val) + 3;
                if ($displayLen > $widths[$i]) {
                    $widths[$i] = $displayLen;
                }
            }
        }
        foreach ($totals as $i => $sum) {
            $len = strlen('Rp '.number_format((float) $sum, 0, ',', '.')) + 4;
            if (isset($widths[$i]) && $len > $widths[$i]) {
                $widths[$i] = $len;
            }
        }

        $colsXml = '<cols>';
        foreach ($widths as $i => $w) {
            $colNum = $i + 1;
            $clamped = max(6, min(46, $w));
            $colsXml .= sprintf('<col min="%d" max="%d" width="%d" customWidth="1"/>', $colNum, $colNum, $clamped);
        }
        $colsXml .= '</cols>';

        $sheetData = '<sheetData>';
        // Baris 1: Judul Laporan
        $sheetData .= '<row r="1" ht="24" customHeight="1">'
            .self::strCell('A1', $title, 1)
            .'</row>';
        // Baris 2: Subjudul / Info Periode
        $sheetData .= '<row r="2" ht="18" customHeight="1">'
            .self::strCell('A2', $subtitle, 2)
            .'</row>';
        // Baris 3: Spasi
        $sheetData .= '<row r="3" ht="8" customHeight="1"/>';

        // Baris 4: Header Tabel
        $sheetData .= '<row r="4" ht="26" customHeight="1">';
        foreach ($columns as $i => $col) {
            $ref = self::colLetter($i).'4';
            $sheetData .= self::strCell($ref, $col['label'], 3);
        }
        $sheetData .= '</row>';

        // Baris 5..N: Data Tabel dengan garis border & zebra striping
        $rowNum = 5;
        foreach ($rows as $rIdx => $row) {
            $odd = ($rIdx % 2) === 1;
            $sheetData .= sprintf('<row r="%d" ht="20" customHeight="1">', $rowNum);
            foreach ($columns as $cIdx => $col) {
                $ref = self::colLetter($cIdx).$rowNum;
                $type = $col['type'] ?? 'text';
                $val = $row[$cIdx] ?? '';

                if ($type === 'currency' && is_numeric($val)) {
                    $sheetData .= self::numCell($ref, $val, $odd ? 11 : 10);
                } elseif ($type === 'int' && is_numeric($val)) {
                    $sheetData .= self::numCell($ref, $val, $odd ? 9 : 8);
                } elseif ($type === 'center') {
                    $sheetData .= self::strCell($ref, (string) $val, $odd ? 7 : 6);
                } else {
                    $sheetData .= self::strCell($ref, (string) $val, $odd ? 5 : 4);
                }
            }
            $sheetData .= '</row>';
            $rowNum++;
        }

        $lastDataRow = max(4, $rowNum - 1);

        // Baris TOTAL di akhir tabel
        if ($totals !== [] && count($rows) > 0) {
            $firstTotalIdx = min(array_keys($totals));
            $labelIdx = max(0, $firstTotalIdx - 1);
            $sheetData .= sprintf('<row r="%d" ht="24" customHeight="1">', $rowNum);
            foreach ($columns as $cIdx => $col) {
                $ref = self::colLetter($cIdx).$rowNum;
                if (array_key_exists($cIdx, $totals)) {
                    $type = $col['type'] ?? 'currency';
                    $style = $type === 'int' ? 14 : 13;
                    $colLet = self::colLetter($cIdx);
                    $formula = sprintf('SUM(%s5:%s%d)', $colLet, $colLet, $lastDataRow);
                    $sheetData .= sprintf('<c r="%s" s="%d" t="n"><f>%s</f><v>%s</v></c>', $ref, $style, $formula, $totals[$cIdx]);
                } elseif ($cIdx === $labelIdx) {
                    $sheetData .= self::strCell($ref, 'TOTAL KESELURUHAN', 12);
                } else {
                    $sheetData .= self::strCell($ref, '', 12);
                }
            }
            $sheetData .= '</row>';
        }

        $sheetData .= '</sheetData>';
        $autoFilter = sprintf('<autoFilter ref="A4:%s%d"/>', $lastColLetter, $lastDataRow);

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<sheetViews><sheetView workbookViewId="0"><pane ySplit="4" topLeftCell="A5" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            .$colsXml
            .$sheetData
            .$autoFilter
            .'</worksheet>';
    }

    private static function strCell(string $ref, string $val, int $style): string
    {
        return sprintf(
            '<c r="%s" s="%d" t="inlineStr"><is><t xml:space="preserve">%s</t></is></c>',
            $ref,
            $style,
            self::xmlEscape($val),
        );
    }

    private static function numCell(string $ref, int|float|string $val, int $style): string
    {
        return sprintf('<c r="%s" s="%d" t="n"><v>%s</v></c>', $ref, $style, $val);
    }

    private static function colLetter(int $index): string
    {
        $letter = '';
        $n = $index + 1;
        while ($n > 0) {
            $rem = ($n - 1) % 26;
            $letter = chr(65 + $rem).$letter;
            $n = intdiv($n - 1, 26);
        }

        return $letter;
    }

    private static function xmlEscape(string $value): string
    {
        $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $value) ?? '';

        return htmlspecialchars($clean, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private static function contentTypesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .'</Types>';
    }

    private static function rootRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>';
    }

    private static function workbookXml(string $sheetName): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets><sheet name="'.self::xmlEscape($sheetName).'" sheetId="1" r:id="rId1"/></sheets>'
            .'</workbook>';
    }

    private static function workbookRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            .'</Relationships>';
    }

    private static function stylesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<numFmts count="1"><numFmt numFmtId="164" formatCode="&quot;Rp &quot;#,##0"/></numFmts>'
            .'<fonts count="5">'
            .'<font><sz val="10"/><color rgb="FF1E293B"/><name val="Segoe UI"/></font>'
            .'<font><b/><sz val="10"/><color rgb="FFFFFFFF"/><name val="Segoe UI"/></font>'
            .'<font><b/><sz val="13"/><color rgb="FF1F3520"/><name val="Segoe UI"/></font>'
            .'<font><sz val="10"/><color rgb="FF64748B"/><name val="Segoe UI"/></font>'
            .'<font><b/><sz val="10"/><color rgb="FF1F3520"/><name val="Segoe UI"/></font>'
            .'</fonts>'
            .'<fills count="5">'
            .'<fill><patternFill patternType="none"/></fill>'
            .'<fill><patternFill patternType="gray125"/></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FF1F3520"/><bgColor indexed="64"/></patternFill></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFF8FAFC"/><bgColor indexed="64"/></patternFill></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFECFDF5"/><bgColor indexed="64"/></patternFill></fill>'
            .'</fills>'
            .'<borders count="3">'
            .'<border><left/><right/><top/><bottom/><diagonal/></border>'
            .'<border>'
            .'<left style="thin"><color rgb="FFCBD5E1"/></left>'
            .'<right style="thin"><color rgb="FFCBD5E1"/></right>'
            .'<top style="thin"><color rgb="FFCBD5E1"/></top>'
            .'<bottom style="thin"><color rgb="FFCBD5E1"/></bottom>'
            .'<diagonal/>'
            .'</border>'
            .'<border>'
            .'<left style="thin"><color rgb="FFCBD5E1"/></left>'
            .'<right style="thin"><color rgb="FFCBD5E1"/></right>'
            .'<top style="medium"><color rgb="FF1F3520"/></top>'
            .'<bottom style="medium"><color rgb="FF1F3520"/></bottom>'
            .'<diagonal/>'
            .'</border>'
            .'</borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="15">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment vertical="center"/></xf>'
            .'<xf numFmtId="0" fontId="3" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment vertical="center"/></xf>'
            .'<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf>'
            .'<xf numFmtId="0" fontId="0" fillId="3" borderId="1" xfId="0" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf>'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            .'<xf numFmtId="0" fontId="0" fillId="3" borderId="1" xfId="0" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            .'<xf numFmtId="3" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            .'<xf numFmtId="3" fontId="0" fillId="3" borderId="1" xfId="0" applyNumberFormat="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            .'<xf numFmtId="164" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            .'<xf numFmtId="164" fontId="0" fillId="3" borderId="1" xfId="0" applyNumberFormat="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            .'<xf numFmtId="0" fontId="4" fillId="4" borderId="2" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            .'<xf numFmtId="164" fontId="4" fillId="4" borderId="2" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            .'<xf numFmtId="3" fontId="4" fillId="4" borderId="2" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            .'</cellXfs>'
            .'<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            .'</styleSheet>';
    }
}
