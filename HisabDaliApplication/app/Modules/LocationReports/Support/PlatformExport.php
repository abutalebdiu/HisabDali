<?php

namespace App\Modules\LocationReports\Support;

use App\Modules\Reports\Support\ReportExport;
use Symfony\Component\HttpFoundation\Response;
use ZipArchive;

/**
 * M23.04 CSV and XLSX of the platform report (FR-M23.04-09). Added by hand.
 * The registry's ReportExport is built for one business (it takes a
 * Business and writes a business audit event), and the platform report has
 * none, so this small writer makes the same two plain formats for the
 * admin page. Cells are the strings shown, with "<5" for hidden cells.
 */
final class PlatformExport
{
    /**
     * @param  list<string>  $header
     * @param  list<list<string>>  $rows
     */
    public static function respond(string $format, string $name, array $header, array $rows): Response
    {
        return $format === 'xlsx' ? self::xlsx($name, $header, $rows) : self::csv($name, $header, $rows);
    }

    private static function csv(string $name, array $header, array $rows): Response
    {
        $out = fopen('php://temp', 'r+');
        fwrite($out, "\xEF\xBB\xBF");
        \App\Support\Csv::put($out, $header, ',', '"', '\\');
        foreach ($rows as $row) {
            // M26.05 (batch 18): names typed by businesses stay a text in the admin's spreadsheet.
            \App\Support\Csv::put($out, array_map(fn ($v) => ReportExport::safeCell((string) $v), $row), ',', '"', '\\');
        }
        rewind($out);
        $body = (string) stream_get_contents($out);
        fclose($out);

        return response($body, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$name.'.csv"',
        ]);
    }

    private static function xlsx(string $name, array $header, array $rows): Response
    {
        $path = tempnam(sys_get_temp_dir(), 'loc');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'</Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets><sheet name="Report" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            .'</Relationships>');

        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>';
        foreach (array_merge([$header], $rows) as $r => $row) {
            $xml .= '<row r="'.($r + 1).'">';
            foreach (array_values($row) as $cell) {
                $cell = (string) $cell;
                // Numbers as numeric cells, everything else (names, "<5") as inline text.
                $xml .= preg_match('/^-?\d+(\.\d+)?$/', $cell)
                    ? '<c><v>'.$cell.'</v></c>'
                    : '<c t="inlineStr"><is><t>'.htmlspecialchars($cell, ENT_XML1 | ENT_QUOTES, 'UTF-8').'</t></is></c>';
            }
            $xml .= '</row>';
        }
        $xml .= '</sheetData></worksheet>';
        $zip->addFromString('xl/worksheets/sheet1.xml', $xml);
        $zip->close();

        $body = (string) file_get_contents($path);
        @unlink($path);

        return response($body, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.$name.'.xlsx"',
        ]);
    }
}
