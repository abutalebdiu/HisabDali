<?php

namespace App\Modules\DriverLedger\Tests;

use App\Modules\DailyDeposits\Support\DayBook;
use App\Modules\DailyDeposits\Support\Deposits;
use App\Modules\DriverLedger\Support\DriverBook;
use App\Modules\DriverLedger\Support\DriverDues;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M38.06 The account of one driver and the dues of all by age: the sums are those of the books. Added by hand (batch 24). */
class DriverBookTest extends TestCase
{
    use DriverLedgerTestSetup;
    use RefreshDatabase;

    public function test_every_entry_in_order_with_what_stands_after_it(): void
    {
        [, $business, $driver, $duty] = $this->ready();
        $this->target($business, $duty, 700, '2026-12-23');
        $this->openDay($business);
        $this->oldMoney($business, $driver, 500, self::DAY);
        $this->letOff($business, $driver, 50);
        $this->clockAt('2026-12-24 21:00');
        $this->openDay($business, '2026-12-24');
        $this->letOff($business, $driver, 100, 'write_off');

        $book = DriverBook::statement($business->fresh(), $driver->party, '2026-12-01', '2026-12-24');
        $this->assertSame(['due', 'deposit', 'waiver', 'due', 'write_off'], array_column($book['rows'], 'kind'));
        $this->assertSame([70000, 20000, 15000, 85000, 75000], array_column($book['rows'], 'running'));
        $this->assertSame(['due' => 140000, 'deposit' => 50000, 'income' => 0, 'let' => 15000, 'share' => 0, 'up' => 0, 'down' => 0], $book['sums']);
        $this->assertSame([0, 75000], [$book['opening'], $book['closing']]);
        $this->assertSame($this->owes($business, $driver), $book['closing']);
        $this->assertStringContainsString('১১-১১১১', $book['rows'][0]['vehicle']);

        // A later span begins with what stood.
        $late = DriverBook::statement($business->fresh(), $driver->party, '2026-12-24', '2026-12-24');
        $this->assertSame([15000, 75000, 2], [$late['opening'], $late['closing'], count($late['rows'])]);
    }

    public function test_an_entry_and_what_took_it_back_are_folded_away_also_across_the_first_day(): void
    {
        [$user, $business, $driver] = $this->ready();
        $this->openDay($business);
        $deposit = $this->oldMoney($business, $driver, 500, self::DAY);

        $this->clockAt('2026-12-24 21:00');
        $this->openDay($business, '2026-12-24');
        Deposits::reverse($business->fresh(), $deposit, 'ভুল চালকের নামে লেখা', (string) $user->getKey());

        $book = DriverBook::statement($business->fresh(), $driver->party, '2026-12-24', '2026-12-24');
        $this->assertSame(['due'], array_column($book['rows'], 'kind'));
        $this->assertSame([70000, 140000], [$book['opening'], $book['closing']]);
        $this->assertSame($this->owes($business, $driver), $book['closing']);
        $this->assertCount(1, $whole = DriverBook::statement($business->fresh(), $driver->party, '2026-12-01', '2026-12-24')['folded']);
        $this->assertSame(['deposit', 50000, self::DAY], [$whole[0]['kind'], $whole[0]['amount'], $whole[0]['day']]);
    }

    public function test_what_he_brings_is_shown_but_moves_no_balance(): void
    {
        [, $business, $driver, $duty] = $this->ready();
        $this->target($business, $duty, null, self::DAY, ['mode' => 'variable']);
        $this->openDay($business);
        $this->pay($this->row($business), '৪৫০');

        $book = DriverBook::statement($business->fresh(), $driver->party, self::DAY, self::DAY);
        $this->assertSame([['brought', 45000, 0]], array_map(fn ($r) => [$r['kind'], $r['income'], $r['running']], $book['rows']));
        $this->assertSame([45000, 0], [$book['sums']['income'], $book['closing']]);
    }

    public function test_dues_by_age_add_up_and_full_days_are_counted(): void
    {
        $this->clockAt('2026-12-10 09:00');
        [, $business] = $this->owner();
        $rahim = $this->driver($business, 'রহিম');
        $karim = $this->driver($business, 'করিম');
        $duty = $this->duty($business, $this->vehicle($business), $rahim);
        $other = $this->duty($business, $this->vehicle($business, 'ঢাকা থ ২২-২২২২'), $karim);
        $this->target($business, $duty, 100, '2026-12-10');
        $this->target($business, $other, 200, '2026-12-22');
        $this->days($business, '2026-12-10');
        // Rahim: the due of four days; money pays the oldest first. Karim: more than his due.
        $this->oldMoney($business, $rahim, 400, '2026-12-20');
        $this->oldMoney($business, $karim, 500, '2026-12-22');

        $rows = collect(DriverDues::rows($business->fresh()))->keyBy('name');
        $this->assertSame(100000, $rows['রহিম']['due']);
        // 14 and 15 December are 9 and 8 days old, the rest up to 7.
        $this->assertSame([80000, 20000, 0, 0], $rows['রহিম']['ages']);
        $this->assertSame(array_sum($rows['রহিম']['ages']), $this->owes($business, $rahim));
        $this->assertSame(['2026-12-20', 40000], [$rows['রহিম']['last_day'], $rows['রহিম']['last']]);
        // On the 20th he handed in more than that day's due; today is not counted.
        $this->assertSame([1, 13], [$rows['রহিম']['full'], $rows['রহিম']['days']]);
        $this->assertSame([-10000, [0, 0, 0, 0], 1, 1], [$rows['করিম']['due'], $rows['করিম']['ages'], $rows['করিম']['full'], $rows['করিম']['days']]);
        $this->assertStringContainsString('২২-২২২২', $rows['করিম']['vehicle']);

        $all = DriverDues::rows($business->fresh());
        $this->assertSame(['রহিম'], array_column(DriverDues::only($all, 'owes', ''), 'name'));
        $this->assertSame(['করিম'], array_column(DriverDues::only($all, 'ahead', ''), 'name'));
        $this->assertSame(['করিম'], array_column(DriverDues::only($all, 'all', '২২২২'), 'name'));
        $this->assertSame([], DriverDues::only($all, 'old', ''));
        $this->assertSame(['due' => 100000, 'ages' => [80000, 20000, 0, 0], 'ahead' => 10000, 'owing' => 1], DriverDues::sums($all));
    }

    public function test_a_day_the_vehicle_stood_or_was_let_off_is_not_counted(): void
    {
        $this->clockAt('2026-12-20 09:00');
        [$user, $business] = $this->owner();
        $driver = $this->driver($business);
        $this->target($business, $this->duty($business, $this->vehicle($business), $driver), 100, '2026-12-20');
        $this->days($business, '2026-12-20');
        DayBook::stood($business->fresh(), $this->row($business, '2026-12-20'), 'repair', null, (string) $user->getKey(), 'পরে');
        $this->letOff($business, $driver, 100, 'waiver', (string) $this->row($business, '2026-12-21')->getKey());

        $row = DriverDues::rows($business->fresh())[0];
        $this->assertSame([0, 1], [$row['full'], $row['days']]);
        $this->assertSame(20000, $row['due']);
    }

    public function test_the_ages_at_their_edges(): void
    {
        $this->clockAt(self::DAY.' 09:00');
        $part = fn (int $days) => ['day' => CarbonImmutable::parse(self::DAY)->subDays($days)->toDateString(), 'left' => 1];
        $this->assertSame([2, 2, 2, 1], DriverDues::ages(array_map($part, [0, 7, 8, 30, 31, 90, 91])));
    }
}
