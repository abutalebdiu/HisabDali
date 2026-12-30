<?php

namespace App\Modules\Ledger\Tests;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

/**
 * BR-POST-01 / FR-M13.11-01: only the posting service writes the ledger.
 * No file outside app/Modules/Ledger and app/Models may write the ledger
 * tables or create journal rows; reports and tests read them. Written by hand in batch 2; not run yet.
 */
class LedgerArchitectureTest extends TestCase
{
    public function test_no_module_writes_the_ledger_tables_directly(): void
    {
        $app = realpath(__DIR__.'/../../..');
        $allowed = [$app.'/Modules/Ledger/', $app.'/Models/JournalEntry.php', $app.'/Models/JournalLine.php',
            // A broken book made on purpose: the restore test has to see it, and Posting refuses to write one (batch 49).
            $app.'/Modules/SystemHealth/Tests/ServerBackupTest.php'];
        $bad = [];

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($app)) as $file) {
            $path = $file->getPathname();

            if (! str_ends_with($path, '.php') || array_filter($allowed, fn ($a) => str_starts_with($path, $a))) {
                continue;
            }

            $code = (string) file_get_contents($path);

            if (self::writesTheLedger($code)) {
                $bad[] = substr($path, strlen($app) + 1);
            }
        }

        $this->assertSame([], $bad, 'Write the ledger only through App\Modules\Ledger\Support\Posting');
    }

    /** The check itself: every way of writing is caught, reading is not. */
    public function test_the_check_tells_a_write_from_a_read(): void
    {
        $writes = [
            "DB::table('ledger_lines')->insert(['debit' => 1]);",
            "DB::table('ledger_entries')\n->where('id', \$id)->update(['memo' => null]);",
            "\$q = DB::table('ledger_lines'); \$q->where('id', 1); \$q->delete();",
            "DB::statement('DELETE FROM ledger_lines');",
            "DB::update(\"update ledger_entries set memo = ''\");",
            'JournalEntry::create([]);',
            "JournalLine::query()->where('id', 1)->delete();",
            'new JournalEntry;',
        ];
        $reads = [
            "\$n = DB::table('ledger_lines')->where('business_id', \$id)->sum('debit'); \$other->delete();",
            "JournalEntry::query()->where('id', 1)->first();",
        ];

        foreach ($writes as $code) {
            $this->assertTrue(self::writesTheLedger($code), $code);
        }
        foreach ($reads as $code) {
            $this->assertFalse(self::writesTheLedger($code), $code);
        }
    }

    /** Reports, lists and tests read the ledger tables; only a write breaks the rule. */
    private static function writesTheLedger(string $code): bool
    {
        $write = '(?:insert\w*|update\w*|upsert|delete|truncate|increment\w*|decrement\w*)\s*\(';
        $table = "table\\(\\s*['\"]ledger_(?:entries|lines)\\b";

        if (preg_match("/{$table}[^;]*->\\s*{$write}/i", $code)
            || preg_match('/\b(?:insert\s+into|update|delete\s+from|truncate(?:\s+table)?)\s+"?ledger_(?:entries|lines)\b/i', $code)
            || preg_match("/\\b(?:JournalEntry|JournalLine)::(?:create|forceCreate|{$write}|(?:query|where\\w*|with\\w*)\\([^;]*->\\s*(?:create|forceCreate|{$write}))/i", $code)
            || preg_match('/new\s+(?:JournalEntry|JournalLine)\b/', $code)) {
            return true;
        }

        // A query kept in a variable and written to later.
        preg_match_all("/\\$(\\w+)\\s*=[^;]*{$table}/i", $code, $kept);

        foreach (array_unique($kept[1]) as $name) {
            if (preg_match('/\$'.$name.'(?:\(\))?\s*->(?:[^;]*->)?\s*'.$write.'/i', $code)) {
                return true;
            }
        }

        return false;
    }
}
