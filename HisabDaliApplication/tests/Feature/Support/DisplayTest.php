<?php

namespace Tests\Feature\Support;

use App\Support\Display;
use Carbon\CarbonImmutable;
use Tests\TestCase;

/** How codes and days are written on every page (batch 51). Added by hand. */
class DisplayTest extends TestCase
{
    /** A code with an English letter stays as it was typed, whatever the language of the page. */
    public function test_a_code_with_letters_stays_as_typed(): void
    {
        app()->setLocale('bn');
        $this->assertSame(['A2', 'B-12', 'A2', 'T 11'], array_map(Display::code(...), ['A2', 'B-12', 'A২', 'T ১1']));
        $this->assertSame(['২০৩', 'ক-১১', 'টেবিল ৪', ''], array_map(Display::code(...), ['203', 'ক-11', 'টেবিল 4', null]));
        // Several in one line: the letter of one does not turn the digits of the others.
        $this->assertSame('M, ৩৮, ৪০', Display::codes('M, 38, 40'));
        $this->assertSame('MDF, ৫ ফুট × ৭ ফুট', Display::codes('MDF, 5 ফুট × 7 ফুট'));
        $this->assertSame('A-12 · লাল · ৩৮', Display::codes('A-12 · লাল · 38', ' · '));
        app()->setLocale('en');
        $this->assertSame(['A2', '203'], array_map(Display::code(...), ['A2', '203']));
    }

    /** 2 at night in Dhaka is the evening before in UTC: the page says the Dhaka day. */
    public function test_a_moment_has_the_day_of_dhaka(): void
    {
        app()->setLocale('en');
        $this->assertSame('02-01-2027', Display::day(CarbonImmutable::parse('2027-01-01 20:00', 'UTC')));
        $this->assertSame('01-01-2027', Display::day(CarbonImmutable::parse('2027-01-01 17:59', 'UTC')));
        $this->assertSame('', Display::day(null));
    }

    /** No page writes a moment as a plain day, and no form asks the server's own day (UTC). */
    public function test_nothing_takes_the_day_of_utc(): void
    {
        $bad = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path(), \FilesystemIterator::SKIP_DOTS)) as $file) {
            if (! str_ends_with((string) $file, '.php') || str_contains((string) $file, '/Tests/')) {
                continue;
            }

            $text = (string) file_get_contents((string) $file);
            if (preg_match('/Display::date\(\$[\w\[\]\'>?\-]*_at\)|(before|after)(_or_equal)?:(today|tomorrow|yesterday)\b/', $text, $m) === 1) {
                $bad[] = str_replace(app_path().'/', '', (string) $file).': '.$m[0];
            }
        }

        $this->assertSame([], $bad);
    }
}
