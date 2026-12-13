<?php

namespace App\Modules\DataExports\Support;

use RuntimeException;
use ZipArchive;

/**
 * M26.07 A small streaming Excel (.xlsx) writer for the data export
 * (FR-M26.07-07, BR-M26.07-07). Added by hand; same package layout as
 * Reports\Support\ReportExport::xlsx, but with many sheets and rows written
 * to temporary files as they come, so a large business does not have to
 * fit in memory.
 *
 *     $x = new XlsxWriter(fn (int $n) => ' ('.$n.')');
 *     $x->sheet('লেনদেন', ['number', 'total']);
 *     $x->row(['SL-26-0001', XlsxWriter::money('27766.00')]);
 *     $x->save('/tmp/file.xlsx');
 *
 * A cell is a string or number (written as text), null (empty), or
 * ['money' => '27766.00'] (a number cell with the format #,##0.00, so it can
 * be added up in Excel), ['number' => '12.500'] (a plain number cell) or
 * ['bold' => 'text']. A sheet that reaches $maxRows data rows goes on in a
 * new sheet named "<name> (২)" (the suffix comes from the caller).
 */
final class XlsxWriter
{
    /** @var list<array{name: string, path: string, rows: int}> */
    private array $sheets = [];

    private ?int $current = null;

    /** @var list<string> headings of the current sheet, repeated on its continuation */
    private array $headers = [];

    private string $baseName = '';

    private int $continuation = 1;

    /** @var resource|null */
    private $handle = null;

    /** @param callable(int): string $suffix */
    public function __construct(private $suffix, private int $maxRows = 1000000) {}

    public static function money(?string $value): ?array
    {
        return $value === null ? null : ['money' => $value];
    }

    public static function number(?string $value): ?array
    {
        return $value === null ? null : ['number' => $value];
    }

    /** Start a new sheet with a heading row. */
    public function sheet(string $name, array $headers): void
    {
        $this->baseName = $name;
        $this->continuation = 1;
        $this->headers = $headers;
        $this->open($name);
    }

    /** One data row on the current sheet. */
    public function row(array $cells): void
    {
        if ($this->current === null) {
            throw new RuntimeException('No sheet started.');
        }

        if ($this->sheets[$this->current]['rows'] >= $this->maxRows) {
            $this->continuation++;
            $this->open($this->baseName.($this->suffix)($this->continuation));
        }

        $this->write($cells);
        $this->sheets[$this->current]['rows']++;
    }

    /** A row that does not count as data (a note line on the summary sheet). */
    public function line(array $cells): void
    {
        $this->write($cells);
    }

    /** Make the sheet being written the first one (the summary, written last because it needs the counts). */
    public function moveCurrentToFront(): void
    {
        if ($this->current === null || $this->current === 0) {
            return;
        }

        $sheet = $this->sheets[$this->current];
        unset($this->sheets[$this->current]);
        $this->sheets = [$sheet, ...array_values($this->sheets)];
        $this->current = 0;
    }

    /** @return list<array{name: string, rows: int}> */
    public function sheets(): array
    {
        return array_map(fn ($s) => ['name' => $s['name'], 'rows' => $s['rows']], $this->sheets);
    }

    public function save(string $path): void
    {
        $this->closeHandle();

        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Cannot write the Excel file.');
        }

        $overrides = '';
        $sheetsXml = '';
        $rels = '';

        foreach ($this->sheets as $i => $sheet) {
            $n = $i + 1;
            $overrides .= '<Override PartName="/xl/worksheets/sheet'.$n.'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
            $sheetsXml .= '<sheet name="'.self::xml($sheet['name']).'" sheetId="'.$n.'" r:id="rId'.$n.'"/>';
            $rels .= '<Relationship Id="rId'.$n.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet'.$n.'.xml"/>';

            $body = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'
                .(string) file_get_contents($sheet['path'])
                .'</sheetData></worksheet>';
            $zip->addFromString('xl/worksheets/sheet'.$n.'.xml', $body);
        }

        $styles = count($this->sheets) + 1;
        $rels .= '<Relationship Id="rId'.$styles.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';

        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .$overrides
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .'</Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets>'.$sheetsXml.'</sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.$rels.'</Relationships>');
        // Styles: 0 plain, 1 #,##0.00 (numFmtId 4), 2 bold, 3 plain number.
        $zip->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
            .'<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
            .'<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="4">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="4" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            .'<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .'</cellXfs></styleSheet>');
        $zip->close();

        $this->cleanup();
    }

    /** Remove the temporary sheet files (save() does it too). */
    public function cleanup(): void
    {
        $this->closeHandle();

        foreach ($this->sheets as $sheet) {
            if (is_file($sheet['path'])) {
                @unlink($sheet['path']);
            }
        }

        $this->sheets = [];
        $this->current = null;
    }

    private function open(string $name): void
    {
        $this->closeHandle();

        $path = tempnam(sys_get_temp_dir(), 'hdxs');
        $this->handle = fopen($path, 'w');
        $this->sheets[] = ['name' => $this->uniqueName($name), 'path' => $path, 'rows' => 0];
        $this->current = array_key_last($this->sheets);

        $this->write(array_map(fn ($h) => ['bold' => (string) $h], $this->headers));
    }

    private function write(array $cells): void
    {
        $xml = '<row>';

        foreach ($cells as $cell) {
            $xml .= self::cell($cell);
        }

        fwrite($this->handle, $xml.'</row>');
    }

    private static function cell(mixed $cell): string
    {
        if ($cell === null || $cell === '') {
            return '<c/>';
        }

        if (is_array($cell)) {
            if (array_key_exists('money', $cell) && is_numeric($cell['money'])) {
                return '<c s="1"><v>'.$cell['money'].'</v></c>';
            }

            if (array_key_exists('number', $cell) && is_numeric($cell['number'])) {
                return '<c s="3"><v>'.$cell['number'].'</v></c>';
            }

            if (array_key_exists('bold', $cell)) {
                return '<c s="2" t="inlineStr"><is><t xml:space="preserve">'.self::xml((string) $cell['bold']).'</t></is></c>';
            }

            $cell = (string) json_encode($cell, JSON_UNESCAPED_UNICODE);
        }

        if (is_bool($cell)) {
            $cell = $cell ? 'true' : 'false';
        }

        return '<c t="inlineStr"><is><t xml:space="preserve">'.self::xml(mb_substr((string) $cell, 0, 32000)).'</t></is></c>';
    }

    private function uniqueName(string $name): string
    {
        $name = trim(preg_replace('/[\\\\\/\?\*\[\]:]/u', ' ', $name) ?? '') ?: 'Sheet';
        $name = mb_substr($name, 0, 31);
        $taken = array_map(fn ($s) => mb_strtolower($s['name']), $this->sheets);
        $try = $name;
        $i = 2;

        while (in_array(mb_strtolower($try), $taken, true)) {
            $try = mb_substr($name, 0, 27).' '.$i++;
        }

        return $try;
    }

    private function closeHandle(): void
    {
        if (is_resource($this->handle)) {
            fclose($this->handle);
        }

        $this->handle = null;
    }

    public static function xml(string $value): string
    {
        $value = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}]/u', '', $value) ?? '';

        return htmlspecialchars($value, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    public function __destruct()
    {
        $this->cleanup();
    }
}
