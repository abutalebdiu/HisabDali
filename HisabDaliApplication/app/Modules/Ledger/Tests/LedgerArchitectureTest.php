<?php

namespace App\Modules\Ledger\Tests;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

/**
 * BR-POST-01 / FR-M13.11-01: only the posting service writes the ledger.
 * No file outside app/Modules/Ledger and app/Models may name the ledger
 * tables or create journal rows. Written by hand in batch 2; not run yet.
 */
class LedgerArchitectureTest extends TestCase
{
    public function test_no_module_writes_the_ledger_tables_directly(): void
    {
        $app = realpath(__DIR__.'/../../..');
        $allowed = [$app.'/Modules/Ledger/', $app.'/Models/JournalEntry.php', $app.'/Models/JournalLine.php'];
        $bad = [];

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($app)) as $file) {
            $path = $file->getPathname();

            if (! str_ends_with($path, '.php') || array_filter($allowed, fn ($a) => str_starts_with($path, $a))) {
                continue;
            }

            $code = (string) file_get_contents($path);

            if (preg_match("/table\\(\\s*['\"]ledger_(entries|lines)|(JournalEntry|JournalLine)::(create|insert|query\\(\\)->(insert|update|delete))|new\\s+(JournalEntry|JournalLine)\\b/", $code)) {
                $bad[] = substr($path, strlen($app) + 1);
            }
        }

        $this->assertSame([], $bad, 'Write the ledger only through App\Modules\Ledger\Support\Posting');
    }
}
