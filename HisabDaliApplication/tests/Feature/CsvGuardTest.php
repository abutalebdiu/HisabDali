<?php

namespace Tests\Feature;

use App\Support\Csv;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** Every file for a spreadsheet goes through the guard against formulas, also one that is written next year. Added by hand (batch 51). */
class CsvGuardTest extends TestCase
{
    /** Classes that build an XLSX by hand; typed text stands there in inlineStr cells, never in a formula. */
    private const XLSX = ['Modules/DataExports/Support/XlsxWriter.php', 'Modules/Imports/Support/Templates.php', 'Modules/LocationReports/Support/PlatformExport.php', 'Modules/Reports/Support/ReportExport.php'];

    public function test_every_writer_of_a_spreadsheet_file_uses_the_guard(): void
    {
        $around = $xlsx = [];

        foreach ([app_path(), base_path('routes'), database_path()] as $folder) {
            foreach (File::allFiles($folder) as $file) {
                $path = str_replace('\\', '/', $file->getRelativePathname());
                if ($file->getExtension() !== 'php' || str_contains($path, '/Tests/')) {
                    continue;
                }
                $code = $file->getContents();
                if ($path !== 'Support/Csv.php' && (preg_match('/(?<![\w:>])\\\\?fputcsv\s*\(|->fputcsv\s*\(/', $code) === 1 || (str_contains($code, "'text/csv") && ! str_contains($code, 'Csv::put(') && ! preg_match('/->(?:download|response)\(|fpassthru|readfile|::template\(/', $code)))) {
                    $around[] = $path;
                }
                str_contains($code, '<worksheet xmlns') && $xlsx[] = $path;
                $this->assertDoesNotMatchRegularExpression('/<f>|<f [a-z]/', str_contains($code, '<worksheet xmlns') ? $code : '', $path);
                str_contains($code, '<worksheet xmlns') && $this->assertStringContainsString('inlineStr', $code, $path);
            }
        }

        sort($xlsx);
        $this->assertSame([], $around, 'Write a CSV line with App\Support\Csv::put(), not with fputcsv().');
        $this->assertSame(self::XLSX, $xlsx, 'A new writer of XLSX: write typed text as inlineStr, then add it to the list.');
    }

    public function test_a_formula_becomes_a_text_and_a_number_stays_a_number(): void
    {
        foreach (['=1+1', '@SUM(A1)', '+cmd|calc', '-2+3+cmd|calc', '-1+1', "\t=1", '＝1+1', '-নাম'] as $bad) {
            $this->assertSame("'".$bad, Csv::cell($bad));
        }
        foreach (['-150.50', '-১৫০', '-1,500.00', '+8801711000000', '12%', '-5%', '-', '', 'করিম = রহিম', "'=1", '2026-12-30'] as $good) {
            $this->assertSame($good, Csv::cell($good));
        }
        $this->assertSame([null, 5, -5, true], array_map(Csv::cell(...), [null, 5, -5, true]));

        $out = fopen('php://temp', 'r+');
        Csv::put($out, ['=HYPERLINK("x")', 'চাল', -20]);
        rewind($out);
        $this->assertSame("\"'=HYPERLINK(\"\"x\"\")\",চাল,-20\n", stream_get_contents($out));
    }
}
