<?php

namespace App\Modules\Imports\Support;

use App\Modules\Imports\Support\Kinds\ImportKind;
use ZipArchive;

/**
 * M26.10 Template files to fill in (§7.10 "The app gives a template"): the
 * kind's columns as Bangla headers (a required column ends in " *") and two
 * example rows from the language file. CSV is UTF-8 with a BOM, so Excel
 * shows Bangla; the .xlsx is a minimal package written with ZipArchive (no
 * spreadsheet library), every cell text, so a mobile keeps its leading 0.
 * Added by hand.
 */
final class Templates
{
    /** @return list<list<string>> header row and example rows */
    public static function rows(ImportKind $kind): array
    {
        $header = [];

        foreach ($kind->columns() as $column => $required) {
            $header[] = $kind->label($column, 'bn').($required ? ' *' : '');
        }

        $examples = [];
        foreach ((array) __('imports.examples.'.$kind->key(), [], 'bn') as $row) {
            $examples[] = array_map(fn ($c) => (string) $c, array_values((array) $row));
        }

        return [$header, ...$examples];
    }

    public static function fileName(ImportKind $kind, string $format): string
    {
        return 'hisabdali-'.str_replace('_', '-', $kind->key()).'.'.$format;
    }

    /** CSV text with a UTF-8 BOM. */
    public static function csv(ImportKind $kind): string
    {
        $stream = fopen('php://temp', 'r+');
        fwrite($stream, "\xEF\xBB\xBF");

        foreach (self::rows($kind) as $row) {
            \App\Support\Csv::put($stream, $row, ',', '"', '');
        }

        rewind($stream);
        $text = (string) stream_get_contents($stream);
        fclose($stream);

        return $text;
    }

    /** Path of a temporary .xlsx (the caller sends and deletes it). */
    public static function xlsx(ImportKind $kind): string
    {
        $path = tempnam(sys_get_temp_dir(), 'hdtpl');
        $zip = new ZipArchive;

        if ($path === false || $zip->open($path, ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Template could not be written.');
        }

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
            .'<sheets><sheet name="HisabDali" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            .'</Relationships>');
        $zip->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
            .'<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
            .'<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="3"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            .'<xf numFmtId="49" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/></cellXfs>'
            .'</styleSheet>');
        $zip->addFromString('xl/worksheets/sheet1.xml', self::sheetXml(self::rows($kind)));
        $zip->close();

        return $path;
    }

    /** @param  list<list<string>>  $rows */
    private static function sheetXml(array $rows): string
    {
        $width = max(array_map('count', $rows));
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            // Every column starts as text (format 49), so typed mobiles keep their 0.
            .'<cols><col min="1" max="'.$width.'" width="22" style="2" customWidth="1"/></cols><sheetData>';

        foreach ($rows as $r => $row) {
            $xml .= '<row r="'.($r + 1).'">';
            foreach ($row as $c => $value) {
                $style = $r === 0 ? ' s="1"' : ' s="2"';
                $xml .= '<c r="'.self::column($c).($r + 1).'" t="inlineStr"'.$style.'><is><t xml:space="preserve">'
                    .htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8').'</t></is></c>';
            }
            $xml .= '</row>';
        }

        return $xml.'</sheetData></worksheet>';
    }

    /** 0 → A, 26 → AA. */
    private static function column(int $index): string
    {
        $name = '';
        $index++;

        while ($index > 0) {
            $mod = ($index - 1) % 26;
            $name = chr(65 + $mod).$name;
            $index = intdiv($index - 1, 26);
        }

        return $name;
    }
}
